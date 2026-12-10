<?php
/**
 * CUSTOM OFFER surfaces (variation granularity)
 *
 * Applies the colour rules of the visibility context (Access_Guard / Access_Table) to the native WooCommerce
 * variation surfaces. No parallel visibility logic: every hook only filters what the shared predicate already
 * decided. Users without colour rules (everyone except CUSTOM OFFER customers with rules) pass through untouched,
 * so ERP, imports, administrators and other buckets are unaffected.
 *
 *  - woocommerce_get_children: variation list used by the PDP payload, price range, Store API and REST `variations`.
 *  - woocommerce_available_variation / woocommerce_variation_is_visible: single variation lookup (wc-ajax get_variation).
 *  - woocommerce_get_variation_prices_hash: the cached price range is keyed by the customer's colour rule.
 *  - woocommerce_product_is_in_stock: a hidden in-stock variation must not keep a variable parent "in stock".
 *
 * @package Dreampoint_B2B
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dreampoint_B2B_Offer_Surfaces {

	public function __construct( private readonly Dreampoint_B2B_Access_Guard $guard ) {}

	public function register_hooks(): void {
		add_filter( 'woocommerce_get_children',               [ $this, 'filter_children' ], 10, 3 );
		add_filter( 'woocommerce_available_variation',        [ $this, 'filter_available_variation' ], PHP_INT_MAX, 3 ); // last: later filters expect an array
		add_filter( 'woocommerce_variation_is_visible',       [ $this, 'filter_variation_is_visible' ], 10, 3 );
		add_filter( 'woocommerce_get_variation_prices_hash',  [ $this, 'filter_prices_hash' ], 10, 3 );
		add_filter( 'woocommerce_product_is_in_stock',        [ $this, 'filter_is_in_stock' ], 10, 2 );
		add_filter( 'woocommerce_product_get_gallery_image_ids', [ $this, 'filter_gallery_ids' ], 20, 2 ); // after the importer appends the ACF variation images (priority 10)
		add_filter( 'woocommerce_product_get_image_id',          [ $this, 'filter_main_image_id' ], 20, 2 ); // PDP main slide = parent featured image
		// After WBW (999/9999) and the N-WBW2 compat (10002): the stock filter is a `_stock_status` meta clause.
		add_action( 'pre_get_posts',                          [ $this, 'filter_instock_query' ], 10004 );
		add_filter( 'posts_where',                            [ $this, 'apply_exclusions' ], 10004, 2 );
	}

	/**
	 * Applies the `dp_offer_exclude` query var as SQL. post__not_in is not usable for this: WP_Query ignores it
	 * whenever post__in is set (Store API `include`, WBW).
	 */
	public function apply_exclusions( $where, $query ) {
		$ids = $query instanceof WP_Query ? array_filter( array_map( 'intval', (array) $query->get( 'dp_offer_exclude' ) ) ) : [];
		if ( ! $ids ) {
			return $where;
		}
		global $wpdb;
		return $where . " AND {$wpdb->posts}.ID NOT IN (" . implode( ',', $ids ) . ')';
	}

	/**
	 * "In stock" filter (WBW wpfInStock = `_stock_status` meta clause): a rule parent whose AUTHORISED variations are
	 * all out of stock must not match just because a hidden variation is in stock (shared parent stock status).
	 */
	public function filter_instock_query( $query ): void {
		if ( ! $query instanceof WP_Query || ! $this->rules() || ( is_admin() && ! wp_doing_ajax() ) ) {
			return;
		}
		$values = [];
		$scan   = static function ( $mq ) use ( &$scan, &$values ): void {
			foreach ( (array) $mq as $clause ) {
				if ( ! is_array( $clause ) ) {
					continue;
				}
				if ( '_stock_status' === ( $clause['key'] ?? null ) ) {
					$values = array_merge( $values, (array) ( $clause['value'] ?? [] ) );
				} else {
					$scan( $clause );
				}
			}
		};
		$scan( $query->get( 'meta_query' ) );
		if ( ! in_array( 'instock', $values, true ) || in_array( 'outofstock', $values, true ) ) {
			return;
		}
		$unstocked = $this->guard->get_unstocked_parent_ids( get_current_user_id() );
		if ( $unstocked ) {
			$query->set( 'dp_offer_exclude', array_unique( array_merge( (array) $query->get( 'dp_offer_exclude' ), $unstocked ) ) );
		}
	}

	/** @return array<int, string[]> colour rules of the current customer (empty for everyone else). */
	private function rules(): array {
		return dreampoint_b2b_visibility_engine()->get_context( get_current_user_id() )->variation_rules;
	}

	/** Is this variation excluded by the current customer's colour rule? (Parent-level decisions are not made here.) */
	private function is_hidden( int $variation_id, int $parent_id ): bool {
		$rules = $this->rules();
		if ( ! $rules ) {
			return false;
		}
		if ( isset( $rules[0] ) ) {
			return true; // Unreadable rule store: fail closed.
		}
		return isset( $rules[ $parent_id ] )
			&& ! in_array( (string) get_post_meta( $variation_id, 'attribute_pa_boja', true ), $rules[ $parent_id ], true );
	}

	public function filter_children( $children, $product, $visible_only = false ) {
		if ( ! is_array( $children ) || ! $product instanceof WC_Product_Variable || ! $this->rules() ) {
			return $children;
		}
		$parent_id = $product->get_id();
		return array_values( array_filter( $children, fn ( $id ): bool => ! $this->is_hidden( (int) $id, $parent_id ) ) );
	}

	public function filter_available_variation( $data, $product, $variation ) {
		if ( ! $variation instanceof WC_Product_Variation || ! $this->rules() ) {
			return $data;
		}
		return $this->is_hidden( $variation->get_id(), $variation->get_parent_id() ) ? false : $data;
	}

	public function filter_variation_is_visible( $visible, $variation_id = 0, $parent_id = 0 ) {
		return $visible && $this->rules() && $this->is_hidden( (int) $variation_id, (int) $parent_id ) ? false : $visible;
	}

	public function filter_prices_hash( $hash, $product = null, $for_display = false ) {
		$rules = $this->rules();
		if ( $rules && is_array( $hash ) && $product instanceof WC_Product ) {
			$hash[] = 'dp_offer:' . md5( wp_json_encode( $rules[ $product->get_id() ] ?? ( isset( $rules[0] ) ? 'x' : '' ) ) );
		}
		return $hash;
	}

	/**
	 * PDP gallery: drop the images that the importer's ACF repeater `product_variation_images` (row = variation SKU)
	 * assigns ONLY to colours the customer is not authorised for. Images shared with an authorised variation and images
	 * not owned by any variation row stay untouched (no colour is guessed for them). Runs on the data source, so the
	 * slider, thumbnails, lightbox and the first (main) slide never contain the removed images.
	 */
	public function filter_gallery_ids( $ids, $product ) {
		if ( ! is_array( $ids ) || ! $ids || ! $product instanceof WC_Product_Variable ) {
			return $ids;
		}
		$remove = $this->hidden_gallery_image_ids( $product );
		return $remove ? array_values( array_filter( $ids, static fn ( $id ): bool => ! isset( $remove[ (int) $id ] ) ) ) : $ids;
	}

	/** PDP only: when the parent's featured image (the first slide) belongs to an unauthorised colour, the first remaining gallery image replaces it. */
	public function filter_main_image_id( $image_id, $product ) {
		if ( ! $image_id || ! is_singular( 'product' ) || ! $product instanceof WC_Product_Variable
			|| (int) $product->get_id() !== (int) get_queried_object_id() ) {
			return $image_id;
		}
		$remove = $this->hidden_gallery_image_ids( $product );
		if ( ! isset( $remove[ (int) $image_id ] ) ) {
			return $image_id;
		}
		$rest = $product->get_gallery_image_ids(); // already filtered above
		return $rest ? (int) reset( $rest ) : 0;
	}

	/**
	 * Attachment IDs owned ONLY by rows of unauthorised variations (id => true). Empty for everyone without a colour rule on this parent.
	 *
	 * @return array<int, true>
	 */
	private function hidden_gallery_image_ids( WC_Product_Variable $product ): array {
		if ( ! function_exists( 'get_field' ) || ! $this->rules() ) {
			return [];
		}
		$parent_id = $product->get_id();
		$hidden    = array_values( array_filter(
			$this->guard->get_hidden_variation_ids( get_current_user_id() ),
			static fn ( int $id ): bool => (int) wp_get_post_parent_id( $id ) === $parent_id
		) );
		if ( ! $hidden ) {
			return [];
		}
		$hidden_skus = [];
		foreach ( $hidden as $variation_id ) {
			$sku = trim( (string) get_post_meta( $variation_id, '_sku', true ) );
			if ( '' !== $sku ) {
				$hidden_skus[ $sku ] = true;
			}
		}
		$rows = get_field( 'product_variation_images', $parent_id );
		if ( ! $hidden_skus || ! is_array( $rows ) ) {
			return [];
		}
		$remove = [];
		$keep   = [];
		foreach ( $rows as $row ) {
			$is_hidden = isset( $hidden_skus[ trim( (string) ( $row['variation_sku'] ?? '' ) ) ] );
			foreach ( (array) ( $row['images'] ?? [] ) as $image_row ) {
				$image_id = (int) ( $image_row['image'] ?? 0 );
				if ( $image_id > 0 ) {
					if ( $is_hidden ) { $remove[ $image_id ] = true; } else { $keep[ $image_id ] = true; }
				}
			}
		}
		return array_diff_key( $remove, $keep ); // a shared image stays
	}

	public function filter_is_in_stock( $in_stock, $product ) {
		if ( $in_stock && $product instanceof WC_Product_Variable && $this->rules()
			&& in_array( $product->get_id(), $this->guard->get_unstocked_parent_ids( get_current_user_id() ), true ) ) {
			return false;
		}
		return $in_stock;
	}
}
