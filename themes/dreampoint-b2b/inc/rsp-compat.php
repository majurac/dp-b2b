<?php
/**
 * Reserved Stock Pro (RSP) compatibility — A5 (ADR-007).
 *
 * 1. Fixed expiry: the reservation expires 60 min after the FIRST valid reservation; adding products / changing
 *    quantities never restarts it (owner decision 2026-12-01, "Option A"). Uses RSP's own supported filter
 *    `reserved_stock_pro_keep_expiration`; no expiry logic of our own.
 *
 * 2. Blocks checkout quantity fix. WooCommerce Store API derives the per-line maximum from
 *    wc_get_quantity_input_args(). RSP's Reserved_Stock_Pro_Frontend::modify_quantity_args() lowers max_value to
 *    "available" (stock - ALL reservations) and credits the customer's OWN reservation back only when is_cart().
 *    In the Store API (Blocks checkout) the own hold is therefore treated as someone else's, and Store API silently
 *    cuts the cart line (stock 5, own reservation 3 -> checkout shows 2). Reproduced on RSP 1.4.13 and 1.5.0.
 *
 *    Fix: restore ONLY what RSP removed, ONLY in Store API requests, and never above the pre-RSP maximum:
 *      max = min( max_before_RSP, max_after_RSP + own_reserved_in_the_stock_pool )
 *    "max_before_RSP" is captured at priority 9 (RSP hooks at 10), so sold-individually, other max-quantity rules and
 *    the stock-based get_max_purchase_quantity() stay authoritative. Other customers' holds remain excluded because
 *    only the current session's own rows are added back. Authoritative WooCommerce validation is untouched.
 *
 * VENDOR DEPENDENCIES (not documented public API; guarded, verify after every RSP update)
 *   - class Reserved_Stock_Pro_Session: get_reserved_stock_for_session(), get_variations_that_share_stock()
 *   - option reserved_stock_pro_enable, filter reserved_stock_pro_keep_expiration, the woocommerce_quantity_input_args hook of RSP
 *   Without RSP (or with the engine off) every callback is a no-op.
 *
 * @package dreampoint-b2b
 */

defined( 'ABSPATH' ) || exit;

/**
 * Is the Reserved Stock Pro engine loaded and enabled?
 */
function dreampoint_b2b_rsp_active(): bool {
	return 'yes' === get_option( 'reserved_stock_pro_enable', 'no' )
		&& class_exists( 'Reserved_Stock_Pro_Session' )
		&& class_exists( 'Reserved_Stock_Pro_Frontend' );
}

/**
 * Is the quantity limit being computed for the Store API (Blocks cart / checkout)?
 *
 * Two entry points: (a) a real /wc/store/ REST request; (b) the Blocks checkout page itself, which preloads Store API
 * data server-side while rendering (REST_REQUEST is NOT defined there, is_checkout() is true). RSP already credits the
 * own reservation on the classic cart page (is_cart()), so that case is deliberately excluded here.
 */
function dreampoint_b2b_is_store_api_request(): bool {
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? rawurldecode( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only used for a substring test.
		return str_contains( $uri, '/wc/store/' );
	}
	return function_exists( 'is_checkout' ) && is_checkout() && ! is_admin();
}

// Fixed 60-minute expiry from the initial reservation (supported RSP filter).
add_filter( 'reserved_stock_pro_keep_expiration', '__return_true' );

/**
 * Priority 9 (before RSP): remember the maximum as it was before RSP lowered it.
 *
 * @param array $args Quantity input args.
 * @return array
 */
function dreampoint_b2b_rsp_capture_max( $args ) {
	if ( is_array( $args ) && isset( $args['max_value'] ) && dreampoint_b2b_rsp_active() && dreampoint_b2b_is_store_api_request() ) {
		$args['dp_rsp_max_before'] = $args['max_value'];
	}
	return $args;
}
add_filter( 'woocommerce_quantity_input_args', 'dreampoint_b2b_rsp_capture_max', 9 );

/**
 * Priority 20 (after RSP): give the customer's own reservation back to the Store API maximum.
 *
 * @param array           $args    Quantity input args.
 * @param WC_Product|null $product Product (variation for variable products).
 * @return array
 */
function dreampoint_b2b_rsp_restore_own_reservation( $args, $product = null ) {
	if ( ! is_array( $args ) || ! array_key_exists( 'dp_rsp_max_before', $args ) ) {
		return $args;
	}
	$before = $args['dp_rsp_max_before'];
	unset( $args['dp_rsp_max_before'] );

	if ( ! $product instanceof WC_Product || ! isset( $args['max_value'] ) || ! dreampoint_b2b_rsp_active() ) {
		return $args;
	}

	$after = $args['max_value'];
	// RSP did not lower anything (or max is unlimited/-1): nothing to restore.
	if ( ! is_numeric( $after ) || ! is_numeric( $before ) || $after < 0 || ( $before >= 0 && $after >= $before ) ) {
		return $args;
	}

	$rsp = new Reserved_Stock_Pro_Session();
	// Own holds on every unit that draws from the same stock pool (shared parent stock) plus the product itself.
	$ids = array_unique( array_merge( array( $product->get_id() ), (array) $rsp->get_variations_that_share_stock( $product ) ) );
	$own = 0;
	foreach ( $ids as $id ) {
		$own += (int) $rsp->get_reserved_stock_for_session( $id );
	}
	if ( $own <= 0 ) {
		return $args;
	}

	$restored = (float) $after + $own;
	// Never above the pre-RSP maximum (stock based / sold individually / other max rules).
	if ( $before >= 0 ) {
		$restored = min( $restored, (float) $before );
	}
	$args['max_value'] = $restored;

	return $args;
}
add_filter( 'woocommerce_quantity_input_args', 'dreampoint_b2b_rsp_restore_own_reservation', 20, 2 );

/**
 * Store API add-to-cart: verify that the reservation really exists (race on the last units).
 *
 * RSP validates availability BEFORE the add (woocommerce_add_to_cart_validation) and reserves AFTER it
 * (woocommerce_add_to_cart, priority 200, atomic INSERT ... WHERE stock - reserved >= qty). When two customers pass the
 * validation for the same last units simultaneously, one reservation fails: RSP only queues a notice, the request still
 * answers 201 and the line stays in the cart unreserved until the next page load purges it (false success).
 *
 * Runs at priority 201 (right after RSP), Store API REST requests only. If the customer's reservation does not cover the
 * resulting line quantity, the cart mutation is undone through the cart API (new line removed / previous quantity
 * restored - RSP keeps the previous reservation and expiry untouched on a failed reserve) and a RouteException is thrown.
 * WC_Cart::add_to_cart() turns it into a notice + `false`, which CartController answers with a 400 error.
 * No RSP rows are written here. Quick Order has its own equivalent check (class-cart-sync.php).
 *
 * @param string $cart_item_key Cart item key.
 * @param int    $product_id    Parent / simple product ID.
 * @param int    $quantity      Quantity added by this request.
 * @param int    $variation_id  Variation ID (0 if none).
 */
function dreampoint_b2b_rsp_verify_store_api_add( $cart_item_key, $product_id, $quantity, $variation_id = 0 ): void {
	if ( ! dreampoint_b2b_rsp_active() || ! defined( 'REST_REQUEST' ) || ! REST_REQUEST || ! dreampoint_b2b_is_store_api_request() || ! WC()->cart ) {
		return;
	}
	$unit_id = $variation_id ? (int) $variation_id : (int) $product_id;
	$rsp     = new Reserved_Stock_Pro_Session();
	if ( ! $rsp->should_handle_product_stock( $unit_id ) ) {
		return;
	}
	$item = WC()->cart->get_cart_item( $cart_item_key );
	if ( empty( $item['quantity'] ) ) {
		return;
	}
	$total = (int) $item['quantity'];

	// Fresh read: drop RSP's per-request caches first.
	$rsp->cache_delete_customers_reserved_products( $rsp->get_session_customer_id() );
	$rsp->cache_delete_product_reservation_quantity( $unit_id );
	if ( (int) $rsp->get_reserved_stock_for_session( $unit_id ) >= $total ) {
		return;
	}

	$previous = $total - (int) $quantity;
	if ( $previous > 0 ) {
		WC()->cart->set_quantity( $cart_item_key, $previous );
	} else {
		WC()->cart->remove_cart_item( $cart_item_key );
	}

	$message = __( 'Tražena količina više nije dostupna jer je u međuvremenu rezervirana.', 'dreampoint-b2b' );
	if ( class_exists( 'Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
		throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'dreampoint_rsp_reservation_failed', esc_html( $message ), 400 );
	}
	throw new Exception( esc_html( $message ) );
}
add_action( 'woocommerce_add_to_cart', 'dreampoint_b2b_rsp_verify_store_api_add', 201, 4 );

/**
 * Store API quantity INCREASE of an existing line (add-item on an existing line and update-item both end in
 * WC_Cart::set_quantity(), not add_to_cart()): same reservation integrity check as above, hooked after RSP (priority 100).
 * On failure the previous quantity is restored (RSP keeps the previous reservation + expiry) and a RouteException is
 * thrown; the Store API route answers 400 (no try/catch in set_quantity()). Decreases are never touched.
 *
 * @param string $cart_item_key Cart item key.
 * @param int    $quantity      New quantity.
 * @param int    $old_quantity  Previous quantity.
 */
function dreampoint_b2b_rsp_verify_store_api_quantity( $cart_item_key, $quantity, $old_quantity ): void {
	if ( (int) $quantity <= (int) $old_quantity || ! dreampoint_b2b_rsp_active() || ! defined( 'REST_REQUEST' ) || ! REST_REQUEST || ! dreampoint_b2b_is_store_api_request() || ! WC()->cart ) {
		return;
	}
	$item = WC()->cart->get_cart_item( $cart_item_key );
	if ( empty( $item ) ) {
		return;
	}
	$unit_id = ! empty( $item['variation_id'] ) ? (int) $item['variation_id'] : (int) $item['product_id'];
	$rsp     = new Reserved_Stock_Pro_Session();
	if ( ! $rsp->should_handle_product_stock( $unit_id ) ) {
		return;
	}
	$rsp->cache_delete_customers_reserved_products( $rsp->get_session_customer_id() );
	$rsp->cache_delete_product_reservation_quantity( $unit_id );
	if ( (int) $rsp->get_reserved_stock_for_session( $unit_id ) >= (int) $quantity ) {
		return;
	}

	WC()->cart->set_quantity( $cart_item_key, (int) $old_quantity );

	$message = __( 'Tražena količina više nije dostupna jer je u međuvremenu rezervirana.', 'dreampoint-b2b' );
	if ( class_exists( 'Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
		throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'dreampoint_rsp_reservation_failed', esc_html( $message ), 400 );
	}
	throw new Exception( esc_html( $message ) );
}
add_action( 'woocommerce_after_cart_item_quantity_update', 'dreampoint_b2b_rsp_verify_store_api_quantity', 101, 3 );
