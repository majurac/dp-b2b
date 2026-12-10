<?php
/**
 * Query Filter
 *
 * Enforces visibility rules on all WP_Query-based product queries:
 * shop, category archive, search, WooFilter Pro AJAX, WC REST API.
 *
 * Hooks at priority 8 — before WooCommerce core (priority 9-10).
 *
 * PHP 8.2+ note: context is stored in a static class property keyed by
 * spl_object_id($query) rather than as a dynamic WP_Query property, to
 * avoid deprecated dynamic property assignments.
 *
 * @package Dreampoint_B2B
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dreampoint_B2B_Query_Filter {

	/**
	 * Pending contexts indexed by spl_object_id of the WP_Query instance.
	 * Populated in filter_product_query, consumed and cleared in add_access_join.
	 *
	 * @var array<int, Dreampoint_B2B_Visibility_Context>
	 */
	private static array $pending_contexts = [];

	public function __construct( private readonly Dreampoint_B2B_Visibility_Engine $engine ) {}

	public function register_hooks(): void {
		add_action( 'pre_get_posts',      [ $this, 'filter_product_query' ], 8 );
		add_filter( 'posts_clauses',      [ $this, 'add_access_join' ], 10, 2 );
		add_filter( 'rest_product_query', [ $this, 'filter_rest_query' ], 10, 2 );
		add_filter( 'get_terms',          [ $this, 'filter_brand_terms' ], 10, 3 );
	}

	// -------------------------------------------------------------------------
	// Hooks
	// -------------------------------------------------------------------------

	public function filter_product_query( WP_Query $query ): void {
		if ( $this->is_rest_variation_query( $query ) ) {
			$this->restrict_variation_parents( $query );
			return;
		}

		if ( ! $this->should_filter( $query ) ) {
			if ( defined( 'DP_VISIBILITY_DEBUG' ) && DP_VISIBILITY_DEBUG ) {
				error_log( '[dp_visibility] filter_product_query | should_filter=false | query skipped' );
			}
			return;
		}

		$user_id = get_current_user_id();
		$context = $this->engine->get_context( $user_id );

		if ( defined( 'DP_VISIBILITY_DEBUG' ) && DP_VISIBILITY_DEBUG ) {
			error_log( sprintf(
				'[dp_visibility] filter_product_query | user_id=%d | access_type=%s',
				$user_id,
				$context->access_type
			) );
		}

		if ( $context->is_full_access() ) {
			return;
		}

		if ( $context->is_no_access() ) {
			if ( defined( 'DP_VISIBILITY_DEBUG' ) && DP_VISIBILITY_DEBUG ) {
				error_log( '[dp_visibility] filter_product_query | no_access → post__in=[0] + SQL block queued' );
			}
			$query->set( 'post__in', [ 0 ] );
			// Backup: queue SQL-level AND 1=0 via posts_clauses in case post__in
			// is overridden by a later hook (WooCommerce core, WPF, etc.).
			self::$pending_contexts[ spl_object_id( $query ) ] = $context;
			return;
		}

		if ( $context->is_rule_based() ) {
			// posts_clauses (add_access_join) will build the WHERE OR conditions.
			self::$pending_contexts[ spl_object_id( $query ) ] = $context;
			return;
		}

		if ( $context->is_custom_offer() ) {
			// posts_clauses will INNER JOIN on wp_dp_product_access.
			self::$pending_contexts[ spl_object_id( $query ) ] = $context;

			// override_remove: user-level explicit deny, wins over everything.
			if ( ! empty( $context->override_remove ) ) {
				$existing = (array) $query->get( 'post__not_in' );
				$query->set( 'post__not_in', array_unique( array_merge( $existing, $context->override_remove ) ) );
			}
		}
	}

	/**
	 * Handles both custom_offer (INNER JOIN) and rule_based (WHERE OR conditions).
	 *
	 * @param array    $clauses SQL clause array.
	 * @param WP_Query $query   Current WP_Query instance.
	 * @return array
	 */
	public function add_access_join( array $clauses, WP_Query $query ): array {
		$qid = spl_object_id( $query );

		if ( ! isset( self::$pending_contexts[ $qid ] ) ) {
			return $clauses;
		}

		$context = self::$pending_contexts[ $qid ];
		unset( self::$pending_contexts[ $qid ] ); // clean up

		global $wpdb;

		// Absolute SQL block — no_access must survive any post__in override by WC/WPF.
		if ( $context->is_no_access() ) {
			if ( defined( 'DP_VISIBILITY_DEBUG' ) && DP_VISIBILITY_DEBUG ) {
				error_log( '[dp_visibility] add_access_join | no_access → AND 1=0 applied' );
			}
			$clauses['where'] .= ' AND 1=0';
			return $clauses;
		}

		// A14 brand-scoped bucket (rule_based or custom_offer): shared builder keeps one SQL semantics.
		if ( $context->is_scoped() ) {
			$scoped            = $this->build_scoped_clauses( $context, get_current_user_id() );
			$clauses['join']  .= $scoped['join'];
			$clauses['where'] .= $scoped['where'] . $this->offer_exclusion_where( $context, get_current_user_id() );
			return $clauses;
		}

		if ( $context->is_custom_offer() ) {
			$user_id = get_current_user_id();
			$table   = Dreampoint_B2B_Access_Table::get_name();

			$clauses['join']  .= " INNER JOIN {$table} dp_pa ON {$wpdb->posts}.ID = dp_pa.product_id";
			$clauses['where'] .= $wpdb->prepare(
				" AND dp_pa.user_id = %d AND dp_pa.access = 'allow'",
				$user_id
			) . $this->offer_exclusion_where( $context, $user_id );
			return $clauses;
		}

		if ( $context->is_rule_based() ) {
			$clauses['where'] .= $this->build_rule_based_where( $context );
		}

		return $clauses;
	}

	/**
	 * CUSTOM OFFER colour rules (variation granularity): a granted parent whose authorised colours match no
	 * variation is excluded here, before pagination and counts; an unreadable rule store blocks everything.
	 * Evaluated in PHP from the (small) per-user rule set, so the listing SQL gets one NOT IN, no extra join.
	 */
	private function offer_exclusion_where( Dreampoint_B2B_Visibility_Context $ctx, int $user_id ): string {
		if ( ! $ctx->is_custom_offer() || ! $ctx->variation_rules ) {
			return '';
		}
		global $wpdb;
		$guard = dreampoint_b2b_access_guard();
		if ( $guard->offer_rules_unreadable( $user_id ) ) {
			return ' AND 1=0';
		}
		$dead = $guard->get_dead_parent_ids( $user_id );
		return $dead ? " AND {$wpdb->posts}.ID NOT IN (" . implode( ',', array_map( 'intval', $dead ) ) . ')' : '';
	}

	/**
	 * Visibility for REST product queries is handled by pre_get_posts + posts_clauses above
	 * (WP_Query fires these for all query types including REST).
	 * This hook exists to propagate the ERP skip flag; the dp_skip_visibility arg passes
	 * through to WP_Query where should_filter() detects it.
	 */
	public function filter_rest_query( array $args, WP_REST_Request $request ): array {
		return $args;
	}

	/**
	 * Filters product_brand terms to match the current user's visibility context.
	 *
	 * Covers shop brand widgets, WooFilter Pro brand filter UI, and any
	 * get_terms( 'product_brand' ) call on the frontend.
	 *
	 * @param WP_Term[]|int[]|string[] $terms
	 * @param string[]                 $taxonomies
	 * @param array<string, mixed>     $args
	 * @return WP_Term[]|int[]|string[]
	 */
	public function filter_brand_terms( array $terms, array $taxonomies, array $args ): array {
		if ( ! in_array( 'product_brand', (array) $taxonomies, true ) ) {
			return $terms;
		}

		// Skip admin pages; WooFilter Pro AJAX goes through admin-ajax.php and must be filtered.
		if ( is_admin() && ! ( defined( 'DOING_AJAX' ) && DOING_AJAX ) ) {
			return $terms;
		}

		if ( dreampoint_b2b_current_user_is_staff() ) {
			return $terms;
		}

		// Explicit shared-surface opt-in (ADR-009, Phase A) — mirrors the
		// WP_Query check in should_filter(). Only this exact value bypasses
		// customer-specific product_brand filtering; unknown/absent values
		// fail closed. No current caller sets this; dormant until Phase B.
		if ( isset( $args['dp_visibility_context'] ) && 'shared_surface' === $args['dp_visibility_context'] ) {
			return $terms;
		}

		$user_id = get_current_user_id();
		$context = $this->engine->get_context( $user_id );

		if ( defined( 'DP_VISIBILITY_DEBUG' ) && DP_VISIBILITY_DEBUG ) {
			error_log( sprintf(
				'[dp_visibility] filter_brand_terms | user_id=%d | access_type=%s | term_count=%d',
				$user_id,
				$context->access_type,
				count( $terms )
			) );
		}

		if ( $context->is_full_access() ) {
			return $terms;
		}

		// Terms of other taxonomies (product_type, product_cat, …) can be primed in the same
		// get_terms() call and must never be touched. Scalar results (IDs/names) carry no
		// taxonomy identity, so they are filtered only when the query is scoped to product_brand alone.
		$solely_brand = 1 === count( $taxonomies );

		if ( $context->is_no_access() ) {
			return $this->restrict_brand_terms( $terms, [], $solely_brand );
		}

		if ( $context->is_scoped() ) {
			return $this->filter_scoped_brand_terms( $terms, $context, $user_id, $solely_brand );
		}

		if ( $context->is_rule_based() ) {
			// No brand rules → visibility is by category/explicit only; don't filter brand list.
			if ( empty( $context->allowed_brand_ids ) ) {
				return $terms;
			}
			return $this->restrict_brand_terms( $terms, $context->allowed_brand_ids, $solely_brand );
		}

		if ( $context->is_custom_offer() ) {
			return $this->restrict_brand_terms( $terms, $this->get_brand_ids_for_custom_offer( $user_id ), $solely_brand );
		}

		return $terms;
	}

	/**
	 * Keeps only allowed product_brand terms; terms of any other taxonomy pass through unchanged.
	 *
	 * @param WP_Term[]|int[]|string[] $terms
	 * @param int[]                    $allowed      Allowed product_brand term IDs.
	 * @param bool                     $solely_brand True when the query requested product_brand only.
	 * @return WP_Term[]|int[]|string[]
	 */
	private function restrict_brand_terms( array $terms, array $allowed, bool $solely_brand ): array {
		return array_values( array_filter( $terms, static function ( $term ) use ( $allowed, $solely_brand ): bool {
			if ( $term instanceof WP_Term ) {
				if ( 'product_brand' !== $term->taxonomy ) {
					return true;
				}
			} elseif ( ! $solely_brand ) {
				return true;
			}
			return in_array( self::term_id_from( $term ), $allowed, true );
		} ) );
	}

	/**
	 * Brand-scoped bucket: every brand stays listed except the scoped brand, which is dropped when the
	 * bucket grants no product of it at all. Only brand-term LISTS are affected (filters, menus, archives);
	 * product eligibility is decided by build_scoped_clauses() / Access_Guard, never by this list.
	 *
	 * @param WP_Term[]|int[]|string[] $terms
	 * @return WP_Term[]|int[]|string[]
	 */
	private function filter_scoped_brand_terms( array $terms, Dreampoint_B2B_Visibility_Context $context, int $user_id, bool $solely_brand ): array {
		if ( $this->scoped_context_grants_scope_brand( $context, $user_id ) ) {
			return $terms;
		}

		$scope    = $context->scope_brand_id;
		$filtered = array_filter( $terms, static function ( $term ) use ( $scope, $solely_brand ): bool {
			if ( $term instanceof WP_Term ) {
				return ! ( 'product_brand' === $term->taxonomy && (int) $term->term_id === $scope );
			}
			// Scalar results carry no taxonomy identity: decidable only for brand-only queries.
			return ! ( $solely_brand && is_numeric( $term ) && (int) $term === $scope );
		} );

		return array_is_list( $terms ) ? array_values( $filtered ) : $filtered;
	}

	/**
	 * Whether a scoped bucket can show at least one product of the scoped brand.
	 * Cheap structural check (no product query); may say "yes" when the granted categories/products
	 * contain no scoped-brand item, which merely keeps an empty brand term listed.
	 */
	private function scoped_context_grants_scope_brand( Dreampoint_B2B_Visibility_Context $context, int $user_id ): bool {
		if ( ! empty( $context->override_add ) ) {
			return true;
		}

		if ( $context->is_custom_offer() ) {
			return in_array( $context->scope_brand_id, $this->get_brand_ids_for_custom_offer( $user_id ), true );
		}

		return ! empty( $context->allowed_cat_ids ) || ! empty( $context->explicit_include_ids );
	}

	// -------------------------------------------------------------------------
	// SQL builders
	// -------------------------------------------------------------------------

	/**
	 * SQL for a brand-scoped bucket (A14), identical semantics for rule_based and custom_offer.
	 * Must stay equivalent to Access_Guard::is_scoped_product_visible().
	 *
	 * A row is eligible when ALL hold:
	 *   1. it has at least one product_brand assignment (unbranded products are denied, even via category / include);
	 *   2. it is not denied: override_remove, explicit_exclude (minus override_add), or a custom_offer 'deny' row;
	 *   3. it either carries no assignment to the scoped brand (open) or, being a scoped-brand product
	 *      (also when it has another brand too), matches the bucket's allow rules.
	 * Variations resolve to their parent product so brand, category and ID rules are evaluated on the parent.
	 *
	 * @return array{join: string, where: string}
	 */
	private function build_scoped_clauses( Dreampoint_B2B_Visibility_Context $ctx, int $user_id ): array {
		global $wpdb;

		$obj   = "(CASE WHEN {$wpdb->posts}.post_type = 'product_variation' THEN {$wpdb->posts}.post_parent ELSE {$wpdb->posts}.ID END)";
		$scope = (int) $ctx->scope_brand_id;

		$has_brand = "EXISTS (
			SELECT 1 FROM {$wpdb->term_relationships} dp_trb
			INNER JOIN {$wpdb->term_taxonomy} dp_ttb ON dp_trb.term_taxonomy_id = dp_ttb.term_taxonomy_id
			WHERE dp_trb.object_id = {$obj} AND dp_ttb.taxonomy = 'product_brand'
		)";
		$has_scope = "EXISTS (
			SELECT 1 FROM {$wpdb->term_relationships} dp_trs
			INNER JOIN {$wpdb->term_taxonomy} dp_tts ON dp_trs.term_taxonomy_id = dp_tts.term_taxonomy_id
			WHERE dp_trs.object_id = {$obj} AND dp_tts.taxonomy = 'product_brand' AND dp_tts.term_id = {$scope}
		)";

		$add    = array_values( array_unique( array_map( 'intval', $ctx->override_add ) ) );
		$remove = array_values( array_unique( array_map( 'intval', $ctx->override_remove ) ) );
		$join   = '';

		if ( $ctx->is_custom_offer() ) {
			$table = Dreampoint_B2B_Access_Table::get_name();
			$join  = $wpdb->prepare( " LEFT JOIN {$table} dp_pa ON dp_pa.product_id = {$obj} AND dp_pa.user_id = %d", $user_id );

			$open = "(dp_pa.access IS NULL OR dp_pa.access <> 'deny') AND ( NOT {$has_scope} OR dp_pa.access = 'allow' )";
			if ( ! empty( $add ) ) {
				$open = "{$obj} IN (" . implode( ',', $add ) . ") OR ({$open})";
			}

			$deny_ids = $remove;
		} else {
			$allow = [];

			if ( ! empty( $ctx->allowed_cat_ids ) ) {
				$ids     = implode( ',', array_map( 'intval', $ctx->allowed_cat_ids ) );
				$allow[] = "EXISTS (
					SELECT 1 FROM {$wpdb->term_relationships} dp_trc
					INNER JOIN {$wpdb->term_taxonomy} dp_ttc ON dp_trc.term_taxonomy_id = dp_ttc.term_taxonomy_id
					WHERE dp_trc.object_id = {$obj} AND dp_ttc.taxonomy = 'product_cat' AND dp_ttc.term_id IN ({$ids})
				)";
			}

			$explicit = array_values( array_unique( array_merge( array_map( 'intval', $ctx->explicit_include_ids ), $add ) ) );
			if ( ! empty( $explicit ) ) {
				$allow[] = "{$obj} IN (" . implode( ',', $explicit ) . ')';
			}

			// No allow rule → every scoped-brand product is denied (1 = 0), other brands stay open.
			$open = 'NOT ' . $has_scope . ' OR ' . ( $allow ? '(' . implode( ' OR ', $allow ) . ')' : '1 = 0' );

			// override_add beats explicit_exclude; override_remove beats everything.
			$effective_exclude = array_diff( array_map( 'intval', $ctx->explicit_exclude_ids ), $add );
			$deny_ids          = array_values( array_unique( array_merge( $remove, $effective_exclude ) ) );
		}

		$where = " AND {$has_brand} AND ({$open})";
		if ( ! empty( $deny_ids ) ) {
			$where .= " AND {$obj} NOT IN (" . implode( ',', array_map( 'intval', $deny_ids ) ) . ')';
		}

		return [ 'join' => $join, 'where' => $where ];
	}

	/**
	 * Builds the WHERE clause addition for rule_based users.
	 *
	 * Final SQL shape (appended to existing WHERE):
	 *   AND ( <brand EXISTS> OR <cat EXISTS> OR <explicit_allow IN> )
	 *   AND posts.ID NOT IN ( <deny_ids> )          -- only if deny list non-empty
	 */
	private function build_rule_based_where( Dreampoint_B2B_Visibility_Context $ctx ): string {
		global $wpdb;

		$conditions = [];

		if ( ! empty( $ctx->allowed_brand_ids ) ) {
			$ids          = implode( ',', array_map( 'intval', $ctx->allowed_brand_ids ) );
			$conditions[] = "(EXISTS (
				SELECT 1 FROM {$wpdb->term_relationships} dp_tr1
				INNER JOIN {$wpdb->term_taxonomy} dp_tt1 ON dp_tr1.term_taxonomy_id = dp_tt1.term_taxonomy_id
				WHERE dp_tr1.object_id = {$wpdb->posts}.ID
				AND dp_tt1.taxonomy = 'product_brand'
				AND dp_tt1.term_id IN ({$ids})
			))";
		}

		if ( ! empty( $ctx->allowed_cat_ids ) ) {
			$ids          = implode( ',', array_map( 'intval', $ctx->allowed_cat_ids ) );
			$conditions[] = "(EXISTS (
				SELECT 1 FROM {$wpdb->term_relationships} dp_tr2
				INNER JOIN {$wpdb->term_taxonomy} dp_tt2 ON dp_tr2.term_taxonomy_id = dp_tt2.term_taxonomy_id
				WHERE dp_tr2.object_id = {$wpdb->posts}.ID
				AND dp_tt2.taxonomy = 'product_cat'
				AND dp_tt2.term_id IN ({$ids})
			))";
		}

		// explicit_include + override_add: allowed regardless of brand/cat matching.
		$allow_explicit = array_unique( array_merge( $ctx->explicit_include_ids, $ctx->override_add ) );
		if ( ! empty( $allow_explicit ) ) {
			$ids          = implode( ',', array_map( 'intval', $allow_explicit ) );
			$conditions[] = "({$wpdb->posts}.ID IN ({$ids}))";
		}

		// Should not happen (empty bucket → no_access upstream), but fail closed if it does.
		if ( empty( $conditions ) ) {
			return $wpdb->prepare( " AND {$wpdb->posts}.ID = %d", 0 );
		}

		$allow_clause = ' AND (' . implode( ' OR ', $conditions ) . ')';

		// Priority rules:
		// Layer 2 (override_add) beats layer 3 (explicit_exclude) → subtract override_add from deny.
		// Layer 1 (override_remove) beats all → always in deny list.
		$effective_exclude = array_diff( $ctx->explicit_exclude_ids, $ctx->override_add );
		$deny_ids          = array_unique( array_merge( $ctx->override_remove, $effective_exclude ) );

		if ( empty( $deny_ids ) ) {
			return $allow_clause;
		}

		$deny_ids_str = implode( ',', array_map( 'intval', $deny_ids ) );
		return $allow_clause . " AND {$wpdb->posts}.ID NOT IN ({$deny_ids_str})";
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Returns brand term IDs that contain at least one product visible to a
	 * custom_offer user (derived from wp_dp_product_access).
	 *
	 * @return int[]
	 */
	private function get_brand_ids_for_custom_offer( int $user_id ): array {
		global $wpdb;
		$access_table = Dreampoint_B2B_Access_Table::get_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name built from $wpdb->prefix + class constant
		$results = $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT tt.term_id
			 FROM {$wpdb->term_relationships} tr
			 INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
			 INNER JOIN {$access_table} pa ON tr.object_id = pa.product_id
			 WHERE tt.taxonomy = 'product_brand'
			 AND pa.user_id = %d
			 AND pa.access = 'allow'",
			$user_id
		) );

		return $results ? array_map( 'intval', $results ) : [];
	}

	/**
	 * Extracts a term ID from a WP_Term object, integer, or numeric string.
	 * Returns 0 for non-numeric values (names/slugs) so they pass through unfiltered.
	 */
	private static function term_id_from( mixed $term ): int {
		if ( $term instanceof WP_Term ) {
			return (int) $term->term_id;
		}
		if ( is_int( $term ) || is_numeric( $term ) ) {
			return (int) $term;
		}
		return 0; // slug/name queries — cannot match by ID, let them pass
	}

	/**
	 * True when this query must see the unfiltered catalog (admin pages, admins,
	 * ERP flag, explicit shared-surface opt-in).
	 */
	private function is_visibility_bypassed( WP_Query $query ): bool {
		// Skip regular admin pages; allow AJAX (WooFilter Pro AJAX goes through admin-ajax.php).
		if ( is_admin() && ! ( defined( 'DOING_AJAX' ) && DOING_AJAX ) ) {
			return true;
		}

		// Admins and shop managers bypass visibility.
		if ( dreampoint_b2b_current_user_is_staff() ) {
			return true;
		}

		// ERP integration sets this flag to see the full catalog.
		if ( ! empty( $query->get( 'dp_skip_visibility' ) ) ) {
			return true;
		}

		// Explicit shared-surface opt-in (ADR-009, Phase A). Only this exact
		// value bypasses customer-specific visibility — an unknown/invalid
		// value fails closed and normal filtering continues. No current
		// caller sets this; the primitive is dormant until Phase B.
		return 'shared_surface' === $query->get( 'dp_visibility_context' );
	}

	/**
	 * REST queries for product_variation posts only (Store API `type=variation`,
	 * wp/v2 product_variation). Mixed product+variation queries already take the
	 * product path in should_filter().
	 */
	private function is_rest_variation_query( WP_Query $query ): bool {
		return defined( 'REST_REQUEST' ) && REST_REQUEST
			&& [ 'product_variation' ] === (array) $query->get( 'post_type' )
			&& ! $this->is_visibility_bypassed( $query );
	}

	/**
	 * A variation inherits its parent's visibility: restrict the query to variations of
	 * parents the current user can see. The visible-parent set is computed by the regular
	 * product query, so the canonical filters above remain the single source of truth.
	 */
	private function restrict_variation_parents( WP_Query $query ): void {
		if ( $this->engine->get_context( get_current_user_id() )->is_full_access() ) {
			return;
		}

		$visible_parents = ( new WP_Query( [
			'post_type'              => 'product',
			'post_status'            => 'publish',
			'fields'                 => 'ids',
			'posts_per_page'         => -1,
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		] ) )->posts;

		$requested = array_filter( array_map( 'intval', (array) $query->get( 'post_parent__in' ) ) );
		$allowed   = $requested ? array_values( array_intersect( $requested, $visible_parents ) ) : $visible_parents;

		// post_parent 0 never matches a variation → empty result when no parent is visible.
		$query->set( 'post_parent__in', $allowed ?: [ 0 ] );

		// CUSTOM OFFER: variations of unauthorised colours of an otherwise visible parent.
		$user_id = get_current_user_id();
		if ( $this->engine->get_context( $user_id )->variation_rules ) {
			$guard = dreampoint_b2b_access_guard();
			if ( $guard->offer_rules_unreadable( $user_id ) ) {
				$query->set( 'post_parent__in', [ 0 ] );
			} elseif ( $hidden = $guard->get_hidden_variation_ids( $user_id ) ) {
				$query->set( 'dp_offer_exclude', array_unique( array_merge( (array) $query->get( 'dp_offer_exclude' ), $hidden ) ) );
			}
		}
	}

	private function should_filter( WP_Query $query ): bool {
		if ( $this->is_visibility_bypassed( $query ) ) {
			return false;
		}

		$post_type = $query->get( 'post_type' );

		if ( is_array( $post_type ) ) {
			return in_array( 'product', $post_type, true );
		}

		if ( '' !== $post_type ) {
			return 'product' === $post_type;
		}

		// post_type not explicitly set — apply to main query on WC pages
		// (covers shop, category archive, brand archive, search).
		return $query->is_main_query()
			&& function_exists( 'is_woocommerce' )
			&& is_woocommerce();
	}
}
