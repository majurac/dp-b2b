<?php
/**
 * WBW Product Filter — effective APROS B2B prices for the price slider, the price-range filter and price sorting (N-WBW2).
 *
 * PURPOSE
 * -------
 * WBW 4.1.0 / Pro 4.1.0 read the stored base `_price` (index table `wpf_meta_data`, WooCommerce lookup table) for the
 * slider bounds, the price-range filter and the price sort. APROS prices (country price, partner brand discount) are
 * runtime filters on `get_price()`, so for a customer with an APROS price context the listed prices disagree with the
 * slider, the filter and the sort order. This file applies the same effective price in those three places.
 *
 * DEPENDENCY ON THE AUTHORITATIVE RESOLVER (parity requirement)
 * -------------------------------------------------------------
 * `dreampoint_b2b_wbw_ep_prices()` below is a set-based re-implementation of `apros_resolve_b2b_price()` (protected plugin
 * `apros-pricing`, not modified). Its context comes from the resolver's own functions (`apros_get_current_partner_code()`,
 * `apros_get_current_country_code()`, `apros_get_partner_discount_map()`); only the per-product arithmetic is repeated:
 *  1. country price: `apros_country_prices` row for the customer's country, article id = own `_erp_id` ?: `_ARTICLE_ID`
 *     first, then the parent's (variation first, parent fallback); a row with price 0 is a real price, a missing row is not;
 *  2. brand discount: `apros_brand_discounts` row (partner, `_BRAND_ID` of the product, else of the parent) with
 *     percent > 0 and `_regular_price` > 0 -> round(regular * (1 - percent / 100), wc_get_price_decimals()) (the resolver's own formula);
 *  3. otherwise the stored `_price` (sale aware, exactly what `apros_filter_price()` passes through for source "base").
 * Country price beats brand discount. If the resolver's rules or data model change, change this code in the same commit
 * and re-run the SQL/PHP parity check (docs/active/status.md, N-WBW2). No new data is stored: nothing is persisted or
 * cached per customer, the prices are evaluated per request against the customer's own country/partner.
 *
 * PRICE UNITS (same population as the stored `_price` rows)
 * ---------------------------------------------------------
 * A simple product is one unit; a variable product is its published variations (the parent's own `_price` rows are the
 * variations' prices), or the parent itself when it has none. Filter = a product matches when ANY unit is in range; sort
 * ascending = MIN unit price, descending = MAX unit price (the existing WBW / WooCommerce semantics).
 *
 * INTEGRATION POINTS
 * ------------------
 * The price units are evaluated once per request (`dreampoint_b2b_wbw_ep_prices()`, request-scoped, keyed by the
 * customer's context); WBW runs the main query, the counts and the per-filter list tables several times and all of
 * them reuse that one result.
 *  - Range filter: WBW adds a meta_query element `price_filter` on `_price`. `pre_get_posts` 10002 (after WBW 999/9999,
 *    Quick Order 10000 and the category compat 10001) lifts it out and `posts_where` applies the same bounds to the
 *    effective price (`ID IN (products with a unit in range)`), before pagination/counts. Other meta/tax conditions are untouched.
 *  - Sort: WBW `addPriceOrder*` (posts_clauses 99999) or WooCommerce lookup ordering; `posts_clauses` 100000 replaces
 *    only a leading price ORDER BY term with `FIELD(ID, ...)` ranked by effective MIN (asc) / MAX (desc), then product id;
 *    unranked (no price) products keep the native NULL placement. One row per product, so no duplicates.
 *  - Slider bounds: WBW has no hook for the price source. The `query` filter rewrites ONLY WBW's exact bound statement
 *    (SELECT min/max of `val_dec` from the per-request list table joined to `wpf_meta_data` for the `_price` key) so that
 *    it reads the effective units instead. Any `wpfMinPrice` statement of another shape is left untouched and reported
 *    once per request with `error_log()` ("signature not recognized"): that is an acceptance failure, never a silent
 *    base-price fallback.
 *  - Applies only to non-admin requests (or admin-ajax) of a customer with an APROS price context; everyone else is native.
 *  - B2B visibility (A14) is applied by the query itself / the list table the slider reads, so restricted products never
 *    enter the filter, sort or bounds (the id lists only narrow or rank an already restricted query).
 *
 * WBW UPGRADES
 * ------------
 * After every WBW / WBW Pro update re-check: SRBCG-like customer, slider bounds equal the min/max of the displayed
 * effective prices, range filter and both sort directions follow the displayed prices, and the PHP error log contains no
 * "signature not recognized" line from this file. Remove this file (and its require) if WBW gains a price-source hook.
 *
 * @package Dreampoint_B2B
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pricing context of the current customer, or null when native WBW behaviour must stay.
 *
 * @return array{partner:int,country:string}|null
 */
function dreampoint_b2b_wbw_ep_context(): ?array {
	if ( is_admin() && ! wp_doing_ajax() ) {
		return null;
	}
	// CUSTOM OFFER colour rules (variation granularity): hidden variations are never a price unit, with or without an APROS context.
	$hidden = function_exists( 'dreampoint_b2b_access_guard' ) ? dreampoint_b2b_access_guard()->get_hidden_variation_ids( get_current_user_id() ) : array();

	$partner = 0;
	$country = '';
	if ( function_exists( 'apros_get_current_partner_code' ) && function_exists( 'apros_get_current_country_code' ) && function_exists( 'apros_get_partner_discount_map' ) ) {
		$partner = (int) apros_get_current_partner_code();
		$country = $partner > 0 ? (string) apros_get_current_country_code() : '';
		// Neither a country price list nor a brand discount: effective price == stored price.
		if ( $partner > 0 && '' === $country && ! apros_get_partner_discount_map( $partner ) ) {
			$partner = 0;
		}
	}
	// Nothing to rewrite: no APROS price context and no hidden variations.
	if ( $partner <= 0 && ! $hidden ) {
		return null;
	}
	return array(
		'partner' => $partner,
		'country' => $country,
		'hidden'  => array_fill_keys( array_map( 'intval', $hidden ), true ),
	);
}

/**
 * Effective price units of the current customer, evaluated ONCE per request (WBW runs the main query, the counts and the
 * per-filter list tables several times; all of them reuse this result). Request-scoped: `$GLOBALS` does not outlive the
 * request and is keyed by the customer's pricing context, so nothing is shared between customers and nothing is persisted.
 *
 * Four flat queries (units, the five meta keys the resolver reads through the `meta_key` index, the customer's country
 * price list, the partner's discount map from the resolver itself) and the resolver's own arithmetic in PHP. A wide
 * postmeta join was tried first and cost ~1 s per request on the staging data volume (350k meta rows).
 *
 * @return array{units:array<int,float[]>,min:array<int,float>,max:array<int,float>}
 */
function dreampoint_b2b_wbw_ep_prices( array $ctx ): array {
	$key = $ctx['partner'] . '|' . $ctx['country'] . '|' . md5( implode( ',', array_keys( $ctx['hidden'] ) ) );
	if ( isset( $GLOBALS['dreampoint_b2b_wbw_ep_prices'][ $key ] ) ) {
		return $GLOBALS['dreampoint_b2b_wbw_ep_prices'][ $key ];
	}
	global $wpdb;
	$posts = $wpdb->posts;

	// 1) Price units: published variations, or published products that have no published variation.
	$unit_rows = (array) $wpdb->get_results(
		"SELECT u.ID, u.post_parent, u.post_type FROM {$posts} u WHERE u.post_status = 'publish' AND (u.post_type = 'product_variation'" // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- no user input.
		. " OR (u.post_type = 'product' AND NOT EXISTS (SELECT 1 FROM {$posts} c WHERE c.post_parent = u.ID AND c.post_type = 'product_variation' AND c.post_status = 'publish')))",
		ARRAY_N
	);
	if ( $ctx['hidden'] ) { // CUSTOM OFFER: unauthorised variations are not price units.
		$unit_rows = array_values( array_filter( $unit_rows, static fn ( $r ) => ! isset( $ctx['hidden'][ (int) $r[0] ] ) ) );
	}
	$want = array();
	foreach ( $unit_rows as $r ) {
		$want[ (int) $r[0] ] = true;
		if ( (int) $r[1] > 0 ) {
			$want[ (int) $r[1] ] = true;
		}
	}

	// 2) The meta the resolver reads; the first row per post and key wins (`get_post_meta( $id, $key, true )`).
	$meta  = array();
	$mrows = (array) $wpdb->get_results(
		"SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ('_price','_regular_price','_erp_id','_ARTICLE_ID','_BRAND_ID') ORDER BY meta_id", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- constants only.
		ARRAY_N
	);
	foreach ( $mrows as $r ) {
		$pid = (int) $r[0];
		if ( isset( $want[ $pid ] ) && ! isset( $meta[ $pid ][ $r[1] ] ) ) {
			$meta[ $pid ][ $r[1] ] = $r[2];
		}
	}
	unset( $mrows, $want );
	$mv = static function ( int $id, string $k ) use ( &$meta ): string {
		return isset( $meta[ $id ][ $k ] ) ? (string) $meta[ $id ][ $k ] : '';
	};

	// 3) Country price list of the customer's country: article id => price (unique per article and country).
	$country = array();
	if ( '' !== $ctx['country'] ) {
		$crows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT article_id, price FROM {$wpdb->prefix}apros_country_prices WHERE country_code = %s", $ctx['country'] ), ARRAY_N ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
		foreach ( $crows as $r ) {
			$country[ (int) $r[0] ] = (float) $r[1];
		}
		unset( $crows );
	}
	$discounts = $ctx['partner'] > 0 ? apros_get_partner_discount_map( (int) $ctx['partner'] ) : array(); // brand id => percent (resolver's own map).
	$dec       = max( 0, (int) wc_get_price_decimals() );
	$erp       = static function ( int $id ) use ( $mv ): int {
		return (int) $mv( $id, '_erp_id' ) ?: (int) $mv( $id, '_ARTICLE_ID' );
	};

	$units = array();
	$min   = array();
	$max   = array();
	foreach ( $unit_rows as $r ) {
		$id     = (int) $r[0];
		$parent = (int) $r[1];
		$val    = null;

		// 1. Country price: own article id first, then the parent's (a stored 0 is a real price).
		if ( $country ) {
			$own = $erp( $id );
			$par = $parent > 0 ? $erp( $parent ) : 0;
			if ( $own && isset( $country[ $own ] ) ) {
				$val = $country[ $own ];
			} elseif ( $par && isset( $country[ $par ] ) ) {
				$val = $country[ $par ];
			}
		}
		// 2. Brand discount on the regular price (brand of the unit, else of the parent).
		if ( null === $val ) {
			$brand = (int) $mv( $id, '_BRAND_ID' );
			if ( ! $brand && $parent > 0 ) {
				$brand = (int) $mv( $parent, '_BRAND_ID' );
			}
			$regular = (float) $mv( $id, '_regular_price' );
			$percent = $brand && isset( $discounts[ $brand ] ) ? (float) $discounts[ $brand ] : 0.0;
			if ( $brand && $regular > 0 && $percent > 0 ) {
				$val = round( $regular * ( 1 - $percent / 100 ), $dec );
			}
		}
		// 3. Stored price (sale aware); none = the unit has no price and never matches / ranks.
		if ( null === $val ) {
			$stored = $mv( $id, '_price' );
			$val    = '' === $stored ? null : (float) $stored;
		}
		if ( null === $val ) {
			continue;
		}
		$pid             = 'product_variation' === $r[2] ? $parent : $id;
		$units[ $pid ][] = $val;
		$min[ $pid ]     = isset( $min[ $pid ] ) ? min( $min[ $pid ], $val ) : $val;
		$max[ $pid ]     = isset( $max[ $pid ] ) ? max( $max[ $pid ], $val ) : $val;
	}
	$GLOBALS['dreampoint_b2b_wbw_ep_prices'][ $key ] = array(
		'units' => $units,
		'min'   => $min,
		'max'   => $max,
	);
	return $GLOBALS['dreampoint_b2b_wbw_ep_prices'][ $key ];
}

/** One diagnostic line per request when WBW's slider SQL is not the shape this file was written for. */
function dreampoint_b2b_wbw_ep_report_mismatch( string $what ): void {
	if ( ! empty( $GLOBALS['dreampoint_b2b_wbw_ep_reported'][ $what ] ) ) {
		return;
	}
	$GLOBALS['dreampoint_b2b_wbw_ep_reported'][ $what ] = true;
	error_log( '[dreampoint-b2b] WBW effective-price compat: ' . $what . ' signature not recognized (re-check after WBW update)' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
}

/**
 * Locate (recursively) the WBW `price_filter` meta_query element; remove it and return its bounds.
 *
 * @param array $mq meta_query array (by reference).
 * @return array{0:?float,1:?float}|null [min, max] or null when absent / unrecognised.
 */
function dreampoint_b2b_wbw_ep_extract_price_filter( array &$mq ): ?array {
	foreach ( $mq as $k => &$row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		if ( ! empty( $row['price_filter'] ) && isset( $row['compare'], $row['value'] ) ) {
			$cmp = strtoupper( (string) $row['compare'] );
			$val = $row['value'];
			$out = null;
			if ( 'BETWEEN' === $cmp && is_array( $val ) && 2 === count( $val ) && is_numeric( $val[0] ) && is_numeric( $val[1] ) ) {
				$out = array( (float) $val[0], (float) $val[1] );
			} elseif ( '>=' === $cmp && is_numeric( $val ) ) {
				$out = array( (float) $val, null );
			} elseif ( '<=' === $cmp && is_numeric( $val ) ) {
				$out = array( null, (float) $val );
			}
			if ( null !== $out ) {
				unset( $mq[ $k ] );
				return $out;
			}
			return null;
		}
		if ( isset( $row[0] ) || isset( $row['relation'] ) ) {
			$found = dreampoint_b2b_wbw_ep_extract_price_filter( $row );
			if ( null !== $found ) {
				return $found;
			}
		}
	}
	return null;
}

/** Range filter: lift WBW's base-price condition out of the query and keep the bounds for posts_where. */
function dreampoint_b2b_wbw_ep_pre_get_posts( $query ): void {
	if ( ! $query instanceof WP_Query ) {
		return;
	}
	$mq = $query->get( 'meta_query' );
	if ( ! is_array( $mq ) || ! $mq ) {
		return;
	}
	$probe = $mq;
	if ( null === dreampoint_b2b_wbw_ep_extract_price_filter( $probe ) ) {
		return;
	}
	if ( null === dreampoint_b2b_wbw_ep_context() ) {
		return;
	}
	$range = dreampoint_b2b_wbw_ep_extract_price_filter( $mq );
	$query->set( 'meta_query', $mq );
	$query->set( 'dp_wbw_ep_range', $range );
}
add_action( 'pre_get_posts', 'dreampoint_b2b_wbw_ep_pre_get_posts', 10002 );

/** Range filter: the effective-price condition (any price unit of the product inside the bounds). */
function dreampoint_b2b_wbw_ep_posts_where( $where, $query ) {
	if ( ! $query instanceof WP_Query ) {
		return $where;
	}
	$range = $query->get( 'dp_wbw_ep_range' );
	if ( ! is_array( $range ) ) {
		return $where;
	}
	$ctx = dreampoint_b2b_wbw_ep_context();
	if ( null === $ctx ) {
		return $where;
	}
	global $wpdb;
	$ids = array();
	foreach ( dreampoint_b2b_wbw_ep_prices( $ctx )['units'] as $pid => $vals ) {
		foreach ( $vals as $val ) {
			if ( ( null === $range[0] || $val >= $range[0] ) && ( null === $range[1] || $val <= $range[1] ) ) {
				$ids[] = (int) $pid; // Any price unit in range (variable product: any applicable variation).
				break;
			}
		}
	}
	if ( null === $range[0] && null === $range[1] ) {
		return $where;
	}
	return $where . ( $ids ? " AND {$wpdb->posts}.ID IN (" . implode( ',', $ids ) . ')' : ' AND 1=0' );
}
add_filter( 'posts_where', 'dreampoint_b2b_wbw_ep_posts_where', 10003, 2 );

/** Sort: replace only a leading WBW / WooCommerce price ORDER BY term by the effective MIN (asc) / MAX (desc) rank. */
function dreampoint_b2b_wbw_ep_posts_clauses( $clauses, $query ) {
	if ( ! is_array( $clauses ) || empty( $clauses['orderby'] ) || ! is_string( $clauses['orderby'] ) ) {
		return $clauses;
	}
	$lead = '/^\s*(?:wpf_price_order\.wpf_price|wc_product_meta_lookup\.(?:min|max)_price)\s+(ASC|DESC)\b/i';
	if ( ! preg_match( $lead, $clauses['orderby'], $m ) ) {
		return $clauses;
	}
	$ctx = dreampoint_b2b_wbw_ep_context();
	if ( null === $ctx ) {
		return $clauses;
	}
	global $wpdb;
	$prices = dreampoint_b2b_wbw_ep_prices( $ctx );
	$desc   = 'DESC' === strtoupper( $m[1] );
	$col    = $desc ? $prices['max'] : $prices['min'];
	$ids    = array_keys( $col );
	// Rank = position in the (price, product id) order; products without a price are unranked (FIELD() = 0).
	usort(
		$ids,
		static function ( $a, $b ) use ( $col, $desc ) {
			return ( $desc ? $col[ $b ] <=> $col[ $a ] : $col[ $a ] <=> $col[ $b ] ) ?: ( $a <=> $b );
		}
	);
	if ( ! $ids ) {
		return $clauses;
	}
	$field = "FIELD({$wpdb->posts}.ID," . implode( ',', array_map( 'intval', $ids ) ) . ')';
	// Unranked products: first when ascending, last when descending (native NULL placement).
	$term               = $desc ? "{$field} = 0 ASC, {$field} ASC" : "{$field} ASC";
	$clauses['orderby'] = preg_replace( $lead, ' ' . $term, $clauses['orderby'], 1 );
	return $clauses;
}
add_filter( 'posts_clauses', 'dreampoint_b2b_wbw_ep_posts_clauses', 100000, 2 );

/** Slider bounds: rewrite WBW's exact min/max statement to read the effective price units. */
function dreampoint_b2b_wbw_ep_query( $sql ) {
	if ( ! is_string( $sql ) || false === strpos( $sql, 'wpfMinPrice' ) || ! empty( $GLOBALS['dreampoint_b2b_wbw_ep_busy'] ) ) {
		return $sql;
	}
	$GLOBALS['dreampoint_b2b_wbw_ep_busy'] = true; // Re-entrancy guard: the context helpers run their own queries.
	try {
		$ctx = dreampoint_b2b_wbw_ep_context();
		if ( null === $ctx ) {
			return $sql;
		}
		$head_ok = (bool) preg_match( '/^\s*SELECT min\( (?:FLOOR|ROUND)\( val_dec/', $sql )
			&& false !== strpos( $sql, ' as wpfMinPrice' ) && false !== strpos( $sql, ' as wpfMaxPrice' );
		$tail_ok = (bool) preg_match( '/INNER JOIN (\S+) pm ON \(pm\.product_id=wpf_temp\.ID\)\s+WHERE key_id IN \((\d+)\)\s*$/', $sql, $m );
		$expect  = class_exists( 'WooBeWoo_PF_Db' ) ? WooBeWoo_PF_Db::getTableName( 'meta_data' ) : '';
		$module  = class_exists( 'WooBeWoo_PF_Frame' ) ? WooBeWoo_PF_Frame::_()->getModule( 'woofilters' ) : null;
		$price_k = ( $module && method_exists( $module, 'getMetaKeyId' ) ) ? (int) $module->getMetaKeyId( '_price' ) : 0;
		if ( ! $head_ok || ! $tail_ok || '' === $expect || trim( $m[1], '`' ) !== $expect || $price_k <= 0 || (int) $m[2] !== $price_k ) {
			dreampoint_b2b_wbw_ep_report_mismatch( 'price slider SQL' );
			return $sql;
		}
		$rows = array();
		foreach ( dreampoint_b2b_wbw_ep_prices( $ctx )['units'] as $pid => $vals ) {
			foreach ( $vals as $val ) {
				$rows[] = sprintf( $rows ? 'SELECT %d, %d, %F' : 'SELECT %d AS product_id, %d AS key_id, %F AS val_dec', $pid, $price_k, $val );
			}
		}
		if ( ! $rows ) {
			return $sql;
		}
		$units = implode( ' UNION ALL ', $rows );
		return preg_replace_callback(
			'/INNER JOIN \S+ pm ON \(pm\.product_id=wpf_temp\.ID\)(\s+WHERE key_id IN \(\d+\)\s*)$/',
			static function ( $mm ) use ( $units ) {
				return 'INNER JOIN (' . $units . ') pm ON (pm.product_id=wpf_temp.ID)' . $mm[1];
			},
			$sql,
			1
		);
	} finally {
		$GLOBALS['dreampoint_b2b_wbw_ep_busy'] = false;
	}
}
add_filter( 'query', 'dreampoint_b2b_wbw_ep_query' );
