<?php
/**
 * Access Guard
 *
 * Prevents direct access to restricted products via URL and scrubs WC REST responses.
 * Complements the query filter — handles cases that bypass WP_Query.
 *
 * @package Dreampoint_B2B
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dreampoint_B2B_Access_Guard {

	public function __construct( private readonly Dreampoint_B2B_Visibility_Engine $engine ) {}

	public function register_hooks(): void {
		add_action( 'template_redirect', [ $this, 'guard_single_product' ] );
		add_filter( 'woocommerce_rest_prepare_product_object', [ $this, 'scrub_rest_response' ], 10, 3 );
		add_filter( 'woocommerce_rest_prepare_product_variation_object', [ $this, 'scrub_rest_response' ], 10, 3 );
		add_filter( 'rest_request_after_callbacks',           [ $this, 'guard_rest_product_item' ], 10, 3 );

		// Quick Order integration contracts — loosely coupled via WP filters.
		add_filter( 'dp_b2b_product_accessible',          [ $this, 'handle_product_accessible' ], 10, 3 );
		add_filter( 'dp_b2b_quick_order_user_allowed',    [ $this, 'handle_user_allowed' ],        10, 2 );
	}

	// -------------------------------------------------------------------------
	// Hooks
	// -------------------------------------------------------------------------

	public function guard_single_product(): void {
		if ( ! is_product() ) {
			return;
		}
		if ( dreampoint_b2b_current_user_is_staff() ) {
			return;
		}

		$product_id = get_queried_object_id();
		$user_id    = get_current_user_id();

		if ( ! $this->is_product_visible( $product_id, $user_id ) ) {
			wp_safe_redirect( wc_get_page_permalink( 'shop' ) );
			exit;
		}
	}

	public function scrub_rest_response( WP_REST_Response $response, WC_Product $product, WP_REST_Request $request ): WP_REST_Response {
		// ERP bypass: authenticated ERP integration must see all products.
		if ( ! empty( $request->get_param( 'dp_skip_visibility' ) ) ) {
			return $response;
		}
		if ( dreampoint_b2b_current_user_is_staff() ) {
			return $response;
		}

		$user_id = get_current_user_id();
		if ( ! $this->is_product_visible( $product->get_id(), $user_id ) ) {
			return new WP_REST_Response( null, 404 );
		}

		return $response;
	}

	/**
	 * Enforces the canonical product visibility decision on single-item REST reads that
	 * load a product directly (wc_get_product() / get_post()) and therefore never pass
	 * through the WP_Query filters:
	 *  - Store API   GET /wc/store/v1/products/{id}   (ProductsById)
	 *  - Store API   GET /wc/store/v1/products/{slug} (ProductsBySlug, incl. variation slugs)
	 *  - WP REST     GET /wp/v2/product/{id}          (WP_REST_Posts_Controller::get_item)
	 *
	 * Runs after the route has resolved the item (so the ID/slug semantics are WooCommerce's
	 * own) but before the response is serialized. A variation inherits its parent's decision.
	 * Inaccessible items become a 404 with the route's own "invalid id/slug" error code.
	 *
	 * Deliberately does NOT honour the `dp_skip_visibility` request param: these routes are
	 * public, so a client-supplied param must never act as a bypass.
	 *
	 * @param WP_REST_Response|WP_HTTP_Response|WP_Error|mixed $response
	 * @param array<string, mixed>                              $handler
	 * @return WP_REST_Response|WP_HTTP_Response|WP_Error|mixed
	 */
	public function guard_rest_product_item( mixed $response, array $handler, WP_REST_Request $request ): mixed {
		if ( ! $response instanceof WP_REST_Response || $response->is_error() ) {
			return $response;
		}
		if ( ! in_array( $request->get_method(), [ 'GET', 'HEAD' ], true ) ) {
			return $response;
		}

		$error_code = $this->get_guarded_rest_error_code( $handler );
		if ( null === $error_code ) {
			return $response;
		}

		$data = $response->get_data();
		if ( ! is_array( $data ) || empty( $data['id'] ) ) {
			return $response;
		}

		// wp/v2 controllers serve every post type — only product posts are in scope here.
		if ( 'rest_post_invalid_id' === $error_code && ! in_array( $data['type'] ?? '', [ 'product', 'product_variation' ], true ) ) {
			return $response;
		}

		$item_id = (int) $data['id'];

		// The item itself (a variation is judged by its parent AND its colour rule).
		if ( (bool) apply_filters( 'dp_b2b_product_accessible', true, $item_id, get_current_user_id() ) ) {
			return $response;
		}

		return new WP_Error(
			$error_code,
			'rest_post_invalid_id' === $error_code
				? __( 'Invalid post ID.', 'dreampoint-b2b' )
				: __( 'Invalid product.', 'dreampoint-b2b' ),
			[ 'status' => 404 ]
		);
	}

	/**
	 * Maps a matched REST handler to the "not found" error code of the route families
	 * guarded by guard_rest_product_item(), or null when the route is not guarded.
	 *
	 * @param array<string, mixed> $handler
	 */
	private function get_guarded_rest_error_code( array $handler ): ?string {
		$callback = $handler['callback'] ?? null;
		if ( ! is_array( $callback ) || ! is_object( $callback[0] ?? null ) ) {
			return null;
		}

		$controller = $callback[0];

		if ( $controller instanceof \Automattic\WooCommerce\StoreApi\Routes\V1\ProductsById ) {
			return 'woocommerce_rest_product_invalid_id';
		}
		if ( $controller instanceof \Automattic\WooCommerce\StoreApi\Routes\V1\ProductsBySlug ) {
			return 'woocommerce_rest_product_invalid_slug';
		}
		if ( $controller instanceof WP_REST_Posts_Controller && 'get_item' === ( $callback[1] ?? '' ) ) {
			return 'rest_post_invalid_id';
		}

		return null;
	}

	// -------------------------------------------------------------------------
	// Visibility check (per-product, used by guard and scrub)
	// -------------------------------------------------------------------------

	public function handle_product_accessible( bool $default, int $product_id, int $user_id ): bool {
		if ( dreampoint_b2b_current_user_is_staff() ) {
			return true;
		}
		return $this->is_product_visible( $product_id, $user_id );
	}

	public function handle_user_allowed( bool $default, int $user_id ): bool {
		if ( ! $user_id ) {
			return false;
		}
		if ( current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}
		// Approval is an additional necessary condition: a pending user is rejected even with a bucket.
		if ( ! dreampoint_b2b_user_is_activated( $user_id ) ) {
			return false;
		}
		// B2B users are identified by a bucket assignment — lightweight meta lookup.
		return ! empty( get_user_meta( $user_id, 'dp_bucket_id', true ) );
	}

	/**
	 * Canonical visibility of a product OR a variation for a user.
	 *
	 * Parent decision = bucket logic (unchanged). On top, a custom_offer colour rule (A14 / CUSTOM OFFER)
	 * narrows a granted parent to its authorised colours: a variation is visible only for an allowed
	 * colour, a parent only while at least one of its variations is still authorised.
	 */
	public function is_product_visible( int $product_id, int $user_id ): bool {
		$is_variation = 'product_variation' === get_post_type( $product_id );
		$parent_id    = $is_variation ? (int) wp_get_post_parent_id( $product_id ) : $product_id;

		if ( ! $this->is_parent_level_visible( $parent_id, $user_id ) ) {
			return false;
		}

		$rules = $this->engine->get_context( $user_id )->variation_rules;
		if ( ! $rules ) {
			return true;
		}
		if ( isset( $rules[0] ) ) {
			return false; // Unreadable rule store: fail closed.
		}

		if ( $is_variation ) {
			return ! isset( $rules[ $parent_id ] )
				|| in_array( (string) get_post_meta( $product_id, 'attribute_pa_boja', true ), $rules[ $parent_id ], true );
		}

		return ! isset( $rules[ $parent_id ] ) || ! empty( $this->get_visible_variation_ids( $parent_id, $user_id ) );
	}

	/**
	 * Published variations of a parent that the user may see (all of them unless a colour rule applies).
	 * Empty when the parent itself is not visible. A variation without a colour value never matches a rule.
	 *
	 * @return int[]
	 */
	public function get_visible_variation_ids( int $parent_id, int $user_id ): array {
		if ( ! $this->is_parent_level_visible( $parent_id, $user_id ) ) {
			return [];
		}

		$ids = array_map( 'intval', get_posts( [
			'post_type'        => 'product_variation',
			'post_parent'      => $parent_id,
			'post_status'      => 'publish',
			'numberposts'      => -1,
			'fields'           => 'ids',
			'suppress_filters' => true, 'dp_skip_visibility' => 1, // internal: never re-enter the visibility filters
		] ) );

		$rules = $this->engine->get_context( $user_id )->variation_rules;
		if ( isset( $rules[0] ) ) {
			return [];
		}
		$allowed = $rules[ $parent_id ] ?? null;
		if ( null === $allowed ) {
			return $ids;
		}

		return array_values( array_filter( $ids, static fn ( int $id ): bool =>
			in_array( (string) get_post_meta( $id, 'attribute_pa_boja', true ), $allowed, true ) ) );
	}

	/**
	 * Variation IDs hidden from a custom_offer user by a colour rule (published variations of rule parents
	 * whose colour is not authorised). Empty for everyone else. Memoised per request and rule set.
	 *
	 * @return int[]
	 */
	public function get_hidden_variation_ids( int $user_id ): array {
		return $this->offer_sets( $user_id )['hidden'];
	}

	/**
	 * Granted rule parents left with no authorised variation (excluded from listings),.
	 *
	 * @return int[]
	 */
	public function get_dead_parent_ids( int $user_id ): array {
		return $this->offer_sets( $user_id )['dead'];
	}

	/**
	 * Rule parents that still have authorised variations but none in stock (the shared parent stock status
	 * may say "in stock" because of a hidden variation).
	 *
	 * @return int[]
	 */
	public function get_unstocked_parent_ids( int $user_id ): array {
		return $this->offer_sets( $user_id )['unstocked'];
	}

	/** True when the user's rule store is unreadable (deny every offer product). */
	public function offer_rules_unreadable( int $user_id ): bool {
		return isset( $this->engine->get_context( $user_id )->variation_rules[0] );
	}

	/** @return array{hidden:int[],dead:int[],unstocked:int[]} */
	private function offer_sets( int $user_id ): array {
		static $memo = [];
		$rules = $this->engine->get_context( $user_id )->variation_rules;
		$key   = $user_id . '|' . md5( wp_json_encode( $rules ) );
		if ( isset( $memo[ $key ] ) ) {
			return $memo[ $key ];
		}

		$sets = [ 'hidden' => [], 'dead' => [], 'unstocked' => [] ];
		foreach ( array_keys( $rules ) as $parent_id ) {
			if ( $parent_id <= 0 ) {
				continue;
			}
			$all = array_map( 'intval', get_posts( [
				'post_type' => 'product_variation', 'post_parent' => $parent_id, 'post_status' => 'publish',
				'numberposts' => -1, 'fields' => 'ids', 'suppress_filters' => true, 'dp_skip_visibility' => 1, // internal: never re-enter the visibility filters
			] ) );
			$visible = $this->get_visible_variation_ids( $parent_id, $user_id );
			$sets['hidden'] = array_merge( $sets['hidden'], array_diff( $all, $visible ) );
			if ( ! $visible ) {
				$sets['dead'][] = $parent_id;
				continue;
			}
			$in_stock = array_filter( $visible, static fn ( int $id ): bool => 'outofstock' !== get_post_meta( $id, '_stock_status', true ) );
			if ( ! $in_stock ) {
				$sets['unstocked'][] = $parent_id;
			}
		}
		return $memo[ $key ] = $sets;
	}

	/** Bucket-level decision (parent granularity; a variation inherits its parent). */
	private function is_parent_level_visible( int $product_id, int $user_id ): bool {
		$context = $this->engine->get_context( $user_id );

		if ( $context->is_full_access() ) {
			return true;
		}

		if ( $context->is_no_access() ) {
			return false;
		}

		// A14 brand-scoped bucket: separate predicate, kept equivalent to the SQL in Query_Filter.
		if ( $context->is_scoped() ) {
			return $this->is_scoped_product_visible( $product_id, $user_id, $context );
		}

		// Layer 1: override_remove → DENY (highest priority, beats everything).
		if ( in_array( $product_id, $context->override_remove, true ) ) {
			return false;
		}

		// Layer 2: override_add → ALLOW (beats bucket explicit_exclude).
		if ( in_array( $product_id, $context->override_add, true ) ) {
			return true;
		}

		if ( $context->is_custom_offer() ) {
			// custom_offer: allowed set is the access table; override_add/remove already handled above.
			return ( new Dreampoint_B2B_Access_Table() )->user_can_see( $user_id, $product_id );
		}

		// rule_based from here:

		// Layer 3: explicit_exclude → DENY.
		if ( in_array( $product_id, $context->explicit_exclude_ids, true ) ) {
			return false;
		}

		// Layer 4: explicit_include → ALLOW.
		if ( in_array( $product_id, $context->explicit_include_ids, true ) ) {
			return true;
		}

		// Layer 5: brand / category terms → ALLOW (OR logic).
		if ( ! empty( $context->allowed_brand_ids ) || ! empty( $context->allowed_cat_ids ) ) {
			$terms = $this->get_product_term_ids( $product_id );

			if ( ! empty( $context->allowed_brand_ids )
				&& array_intersect( $context->allowed_brand_ids, $terms['brand'] )
			) {
				return true;
			}

			if ( ! empty( $context->allowed_cat_ids )
				&& array_intersect( $context->allowed_cat_ids, $terms['cat'] )
			) {
				return true;
			}
		}

		// Layer 6: default → DENY.
		return false;
	}

	/**
	 * Eligibility of one product for a brand-scoped bucket (A14). Mirrors
	 * Dreampoint_B2B_Query_Filter::build_scoped_clauses() rule for rule:
	 *
	 *  1. override_remove                         → deny
	 *  2. no product_brand assignment at all      → deny (even for explicit include / override_add)
	 *  3. override_add                            → allow
	 *  4. explicit_exclude (rule_based)           → deny
	 *  5. custom_offer 'deny' row                 → deny
	 *  6. no assignment to the scoped brand       → allow (open brand)
	 *  7. scoped-brand product (also with another brand):
	 *     custom_offer → allowed only by an 'allow' row;
	 *     rule_based   → allowed by explicit include or an allowed category.
	 *
	 * A variation is evaluated as its parent product.
	 */
	private function is_scoped_product_visible( int $product_id, int $user_id, Dreampoint_B2B_Visibility_Context $context ): bool {
		if ( 'product_variation' === get_post_type( $product_id ) ) {
			$product_id = (int) wp_get_post_parent_id( $product_id );
		}
		if ( $product_id <= 0 ) {
			return false;
		}

		if ( in_array( $product_id, $context->override_remove, true ) ) {
			return false;
		}

		$brand_ids = $this->get_product_brand_ids_unfiltered( $product_id );
		if ( empty( $brand_ids ) ) {
			return false;
		}

		if ( in_array( $product_id, $context->override_add, true ) ) {
			return true;
		}

		$offer  = $context->is_custom_offer();
		$access = null;

		if ( $offer ) {
			$access = ( new Dreampoint_B2B_Access_Table() )->get_access( $user_id, $product_id );
			if ( 'deny' === $access ) {
				return false;
			}
		} elseif ( in_array( $product_id, $context->explicit_exclude_ids, true ) ) {
			return false;
		}

		if ( ! in_array( $context->scope_brand_id, $brand_ids, true ) ) {
			return true;
		}

		if ( $offer ) {
			return 'allow' === $access;
		}

		if ( in_array( $product_id, $context->explicit_include_ids, true ) ) {
			return true;
		}

		if ( ! empty( $context->allowed_cat_ids ) ) {
			$cat_ids = wp_get_object_terms( $product_id, 'product_cat', [ 'fields' => 'ids' ] );
			if ( ! is_wp_error( $cat_ids ) && array_intersect( $context->allowed_cat_ids, array_map( 'intval', $cat_ids ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * product_brand term IDs read straight from the term tables.
	 *
	 * wp_get_object_terms() cannot be used here: it runs the `get_terms` filter, and
	 * Query_Filter::filter_brand_terms() may hide the scoped brand term from a scoped customer,
	 * which would make a scoped-brand product look "open" (fail-open).
	 *
	 * @return int[]
	 */
	private function get_product_brand_ids_unfiltered( int $product_id ): array {
		global $wpdb;

		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT tt.term_id FROM {$wpdb->term_relationships} tr
			 INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
			 WHERE tr.object_id = %d AND tt.taxonomy = 'product_brand'",
			$product_id
		) );

		return $ids ? array_map( 'intval', $ids ) : [];
	}

	/**
	 * Returns the product's brand and category term IDs.
	 *
	 * @return array{ brand: int[], cat: int[] }
	 */
	private function get_product_term_ids( int $product_id ): array {
		$brand_terms = wp_get_object_terms( $product_id, 'product_brand', [ 'fields' => 'ids' ] );
		$cat_terms   = wp_get_object_terms( $product_id, 'product_cat',   [ 'fields' => 'ids' ] );

		return [
			'brand' => is_wp_error( $brand_terms ) ? [] : array_map( 'intval', $brand_terms ),
			'cat'   => is_wp_error( $cat_terms )   ? [] : array_map( 'intval', $cat_terms ),
		];
	}
}
