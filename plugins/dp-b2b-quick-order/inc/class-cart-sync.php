<?php
defined( 'ABSPATH' ) || exit;

/**
 * Batched, additive WooCommerce cart sync.
 *
 * Per-item result contract (one result per submitted item — never silently dropped):
 *   success: { product_id, variation_id, action: 'added'|'updated'|'removed', quantity? }
 *   no-op:   { product_id, variation_id, action: 'skipped' }   (quantity 0 and no cart line)
 *   failure: { product_id, variation_id, action: 'failed', error: <code> }
 *
 * Public failure codes (stable, non-sensitive — no stock amount is ever returned):
 *   out_of_stock         the product/variation itself is currently not in stock
 *   quantity_unavailable in stock, but the resulting quantity cannot be fulfilled
 *   product_unavailable  missing / unpublished / not purchasable / inaccessible / a variation
 *                        that does not belong to the submitted parent — deliberately ONE code so a
 *                        guessed ID cannot reveal whether a hidden product exists
 *   not_addable          WooCommerce rejected add_to_cart for a reason not classified further
 */
class DP_Quick_Order_Cart_Sync {

	const ERR_OUT_OF_STOCK         = 'out_of_stock';
	const ERR_QUANTITY_UNAVAILABLE = 'quantity_unavailable';
	const ERR_PRODUCT_UNAVAILABLE  = 'product_unavailable';
	const ERR_NOT_ADDABLE          = 'not_addable';

	/**
	 * Sync a batch of items into the WooCommerce cart.
	 * WC cart/session is the single source of truth — no custom persistence.
	 *
	 * @param array<array{product_id: int, variation_id?: int, quantity: int, variation?: array<string,string>}> $items
	 */
	public function sync( array $items ): array {
		$cart    = WC()->cart;
		$results = [];

		// WooCommerce's add_to_cart() queues an error notice in the session for every rejection. Those
		// notices would surface on the next cart/checkout page load, duplicating (or contradicting) the
		// row-level message Quick Order shows. Restore the notice queue to its pre-request state.
		$notices_before = function_exists( 'wc_get_notices' ) ? wc_get_notices() : null;

		// Build cart index keyed by "product_id_variation_id" for O(1) lookups.
		$cart_index = [];
		foreach ( $cart->get_cart() as $key => $cart_item ) {
			$index_key                = $cart_item['product_id'] . '_' . $cart_item['variation_id'];
			$cart_index[ $index_key ] = $key;
		}

		foreach ( $items as $item ) {
			$item            = is_array( $item ) ? $item : [];
			$product_id      = absint( $item['product_id'] ?? 0 );
			$variation_id    = absint( $item['variation_id'] ?? 0 );
			$quantity        = absint( $item['quantity'] ?? 0 );
			// Variation attribute key=>value pairs (e.g. ['attribute_pa_color' => 'red']).
			// Sanitized here; WC resolves and validates them at add_to_cart().
			$variation_attrs = is_array( $item['variation'] ?? null )
				? array_map( 'sanitize_text_field', $item['variation'] )
				: [];

			// Every submitted item gets exactly one result (a missing product_id is simply an
			// unavailable product) so the client can always map result → row.
			$results[] = $this->sync_item(
				$cart,
				$cart_index,
				$product_id,
				$variation_id,
				$quantity,
				$variation_attrs
			);
		}

		$cart->calculate_totals();

		if ( null !== $notices_before && function_exists( 'wc_set_notices' ) ) {
			wc_set_notices( $notices_before );
		}

		return [
			'synced' => $results,
			'total'  => $cart->get_cart_contents_count(),
			'totals' => [
				'subtotal' => (float) $cart->get_subtotal(),
				'total'    => (float) $cart->get_total( 'float' ),
				'currency' => get_woocommerce_currency(),
			],
		];
	}

	/**
	 * Resolve the purchasable unit for a submitted (product_id, variation_id) pair, or null.
	 *
	 * Ownership is verified BEFORE anything stock-related is read: a variation must belong to the
	 * submitted parent, otherwise the caller could pair an accessible parent with a hidden product's
	 * variation and learn that variation's stock state from the response.
	 */
	private function resolve_unit( int $product_id, int $variation_id ): ?WC_Product {
		if ( ! $product_id ) {
			return null;
		}

		$product = wc_get_product( $variation_id ?: $product_id );
		if ( ! $product instanceof WC_Product ) {
			return null;
		}

		if ( $variation_id ) {
			if ( ! $product instanceof WC_Product_Variation || (int) $product->get_parent_id() !== $product_id ) {
				return null;
			}
		} elseif ( $product instanceof WC_Product_Variation ) {
			// A variation ID submitted as a parent product ID.
			return null;
		}

		return $product->is_purchasable() ? $product : null;
	}

	/**
	 * Reserved Stock Pro (A5 / ADR-007) integration.
	 *
	 * WC_Cart::add_to_cart() / set_quantity() do NOT run the woocommerce_add_to_cart_validation filter (only the form
	 * handler, wc-ajax and Store API callers do), so RSP's availability check never runs for this endpoint. RSP then
	 * fails AFTER the mutation (woocommerce_add_to_cart / woocommerce_after_cart_item_quantity_update), leaving an
	 * unreserved line that it later purges. These helpers reuse RSP's own availability/reservation reads:
	 *   - before the mutation: available + own reservation >= resulting quantity (same rule as RSP's update_cart_validation)
	 *   - after the mutation: the customer's reservation covers the resulting quantity (authoritative, atomic in RSP)
	 * No RSP rows are written here; rollback uses WC cart APIs only. No-op when RSP is absent/disabled or the unit is
	 * not stock-reserved. Vendor dependency: Reserved_Stock_Pro_Session (get_stock_amounts, get_reserved_stock_for_session,
	 * should_handle_product_stock, cache_delete_*); re-verify after RSP updates.
	 */
	private function rsp_session(): ?Reserved_Stock_Pro_Session {
		if ( 'yes' !== get_option( 'reserved_stock_pro_enable', 'no' ) || ! class_exists( 'Reserved_Stock_Pro_Session' ) ) {
			return null;
		}
		return new Reserved_Stock_Pro_Session();
	}

	/**
	 * Fresh read of the customer's own reservation for a unit (drops RSP's per-request caches first).
	 */
	private function rsp_own_reserved( Reserved_Stock_Pro_Session $rsp, int $unit_id ): int {
		$rsp->cache_delete_customers_reserved_products( $rsp->get_session_customer_id() );
		$rsp->cache_delete_product_reservation_quantity( $unit_id );
		return (int) $rsp->get_reserved_stock_for_session( $unit_id );
	}

	/**
	 * Can the cart hold $new_total of this unit given other customers' reservations?
	 */
	private function rsp_can_hold( WC_Product $unit, int $new_total ): bool {
		$rsp = $this->rsp_session();
		if ( null === $rsp || ! $rsp->should_handle_product_stock( $unit->get_id() ) ) {
			return true;
		}
		$own = $this->rsp_own_reserved( $rsp, $unit->get_id() );
		return ( (int) $rsp->get_stock_amounts( $unit->get_id(), 'available' ) + $own ) >= $new_total;
	}

	/**
	 * After a mutation: does the customer's reservation actually cover $expected of this unit?
	 */
	private function rsp_reservation_holds( WC_Product $unit, int $expected ): bool {
		$rsp = $this->rsp_session();
		if ( null === $rsp || ! $rsp->should_handle_product_stock( $unit->get_id() ) ) {
			return true;
		}
		return $this->rsp_own_reserved( $rsp, $unit->get_id() ) >= $expected;
	}

	/**
	 * @param array{product_id:int, variation_id:int} $base
	 */
	private function fail( array $base, string $error ): array {
		return array_merge( $base, [ 'action' => 'failed', 'error' => $error ] );
	}

	/**
	 * Sync a single item into the WooCommerce cart.
	 *
	 * One wc_get_product() call per item, no get_available_variations(), no recursive hydration.
	 * WC is authoritative: attribute validation and add_to_cart acceptance happen inside WC.
	 *
	 * @param array<string, string> $cart_index     Map of "pid_vid" => cart_item_key.
	 * @param array<string, string> $variation_attrs WC variation attribute key=>value pairs.
	 */
	private function sync_item(
		WC_Cart $cart,
		array &$cart_index,
		int $product_id,
		int $variation_id,
		int $quantity,
		array $variation_attrs = []
	): array {
		$base = [ 'product_id' => $product_id, 'variation_id' => $variation_id ];

		$product = $this->resolve_unit( $product_id, $variation_id );
		if ( null === $product ) {
			return $this->fail( $base, self::ERR_PRODUCT_UNAVAILABLE );
		}

		$index_key    = $product_id . '_' . $variation_id;
		$existing_key = $cart_index[ $index_key ] ?? null;

		// Removal (quantity 0) is always allowed, so a customer can correct a cart that holds a product
		// they can no longer buy. Any positive quantity (new line OR increase of an existing line) needs
		// access: an existing line is preserved, but it must not be grown. Uses a WP filter contract so the
		// plugin stays decoupled from theme classes; falls back to true (allow) if no filter is attached.
		// The decision is made for the unit itself: a variation is judged by its parent AND its own CUSTOM OFFER
		// colour rule (an authorised parent does not authorise its hidden variations). $variation_id belongs to
		// the verified parent (resolve_unit). Same external code as a nonexistent product — no existence oracle.
		if ( $quantity > 0 && ! (bool) apply_filters( 'dp_b2b_product_accessible', true, $variation_id ?: $product_id, get_current_user_id() ) ) {
			return $this->fail( $base, self::ERR_PRODUCT_UNAVAILABLE );
		}

		if ( null !== $existing_key ) {
			if ( 0 === $quantity ) {
				$cart->remove_cart_item( $existing_key );
				unset( $cart_index[ $index_key ] );
				return array_merge( $base, [ 'action' => 'removed' ] );
			}

			// Quick Order is independent of the WC cart until submit — an existing cart
			// line is a quantity the user already committed to, not a value Quick Order
			// owns. Submitting must therefore ADD the requested quantity on top of
			// whatever is already in the cart, never overwrite it.
			$current_quantity = (int) ( $cart->get_cart_item( $existing_key )['quantity'] ?? 0 );
			$new_quantity     = $current_quantity + $quantity;

			// A line that is already in the cart may have gone out of stock since it was added —
			// that must not let its quantity grow. Typed results only: the stock amount is never
			// returned to the client. (Access is re-checked above for any increase; the existing
			// line itself is never removed or altered here.)
			if ( ! $product->is_in_stock() ) {
				return $this->fail( $base, self::ERR_OUT_OF_STOCK );
			}
			// WooCommerce's own predicate: handles managed stock, parent-managed variations and
			// backorders. Checked against the resulting total, not the requested increment alone.
			if ( ! $product->has_enough_stock( $new_quantity ) ) {
				return $this->fail( $base, self::ERR_QUANTITY_UNAVAILABLE );
			}

			// Sold-individually: WC_Cart::add_to_cart() refuses a second unit, but this set_quantity() path bypassed it.
			if ( $product->is_sold_individually() ) {
				return $this->fail( $base, self::ERR_NOT_ADDABLE );
			}

			// Reservation-aware (RSP): reject before touching the cart, keep the previous valid line + reservation.
			if ( ! $this->rsp_can_hold( $product, $new_quantity ) ) {
				return $this->fail( $base, self::ERR_QUANTITY_UNAVAILABLE );
			}

			$cart->set_quantity( $existing_key, $new_quantity );

			// Race guard: if the atomic RSP reservation failed after the mutation, restore the previous quantity
			// through the cart API (RSP keeps the previous reservation + its expiry untouched on a failed reserve).
			if ( ! $this->rsp_reservation_holds( $product, $new_quantity ) ) {
				$cart->set_quantity( $existing_key, $current_quantity );
				return $this->fail( $base, self::ERR_QUANTITY_UNAVAILABLE );
			}

			return array_merge( $base, [ 'action' => 'updated', 'quantity' => $new_quantity ] );
		}

		if ( $quantity > 0 ) {
			// (Visibility gate for new lines is enforced above, before the existing-line branch.)

			// Stock guards before add_to_cart(): WC's add_to_cart() silently returns false for these
			// cases, which would otherwise collapse into a generic failure.
			if ( ! $product->is_in_stock() ) {
				return $this->fail( $base, self::ERR_OUT_OF_STOCK );
			}
			if ( ! $product->has_enough_stock( $quantity ) ) {
				return $this->fail( $base, self::ERR_QUANTITY_UNAVAILABLE );
			}

			// WC handles attribute→variation resolution and all remaining validation
			// (sold individually, min/max qty, etc.) inside add_to_cart().
			// WC forces a sold-individually line to exactly 1: pre-check, verify and report that quantity, not the request.
			$effective = $product->is_sold_individually() ? 1 : $quantity;

			// Reservation-aware (RSP): WC_Cart::add_to_cart() skips woocommerce_add_to_cart_validation.
			if ( ! $this->rsp_can_hold( $product, $effective ) ) {
				return $this->fail( $base, self::ERR_QUANTITY_UNAVAILABLE );
			}

			$new_key = $cart->add_to_cart( $product_id, $quantity, $variation_id, $variation_attrs );
			if ( $new_key ) {
				// Race guard: no valid reservation for the new line -> remove ONLY this new line (RSP releases its row).
				if ( ! $this->rsp_reservation_holds( $product, $effective ) ) {
					$cart->remove_cart_item( $new_key );
					return $this->fail( $base, self::ERR_QUANTITY_UNAVAILABLE );
				}
				$cart_index[ $index_key ] = $new_key;
				return array_merge( $base, [ 'action' => 'added', 'quantity' => $effective ] );
			}
			return $this->fail( $base, self::ERR_NOT_ADDABLE );
		}

		return array_merge( $base, [ 'action' => 'skipped' ] );
	}
}
