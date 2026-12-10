<?php
/**
 * CUSTOM OFFER set applier
 *
 * Turns a prepared offer set (portable JSON: parent title + colour slugs, optional category scope) into the existing
 * A14 storage for ONE customer: wp_dp_product_access rows + `dp_offer_colours` colour rules. Nothing here is
 * environment specific: product IDs in a set are only a hint that is verified against the title, categories are
 * verified against their name, every colour is intersected with the colours that exist on the target catalogue.
 * Anything that cannot be verified is reported and NOT granted. Only the parents named by the set are touched.
 *
 * @package Dreampoint_B2B
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dreampoint_B2B_Offer_Set_Applier {

	/**
	 * Colours that currently exist on a variable parent (published variations), slug => label.
	 * Empty for simple products and for variations without a colour value.
	 *
	 * @return array<string, string>
	 */
	public static function parent_colours( int $parent_id ): array {
		$ids = get_posts( [
			'post_type' => 'product_variation', 'post_parent' => $parent_id, 'post_status' => 'publish',
			'numberposts' => -1, 'fields' => 'ids', 'suppress_filters' => true, 'dp_skip_visibility' => 1,
		] );
		$out = [];
		foreach ( $ids as $id ) {
			$slug = (string) get_post_meta( (int) $id, 'attribute_pa_boja', true );
			if ( '' === $slug || isset( $out[ $slug ] ) ) {
				continue;
			}
			$term        = get_term_by( 'slug', $slug, 'pa_boja' );
			$out[ $slug ] = $term instanceof WP_Term ? $term->name : $slug;
		}
		ksort( $out );
		return $out;
	}

	public static function is_variable( int $product_id ): bool {
		$product = wc_get_product( $product_id );
		return $product instanceof WC_Product && $product->is_type( 'variable' );
	}

	/** Published product whose title matches; the hinted ID wins only when its title matches too. 0 = not found or ambiguous. */
	private static function resolve_parent( int $hint_id, string $title ): int {
		global $wpdb;
		if ( $hint_id > 0 && 'product' === get_post_type( $hint_id ) && 'publish' === get_post_status( $hint_id ) && get_the_title( $hint_id ) === $title ) {
			return $hint_id;
		}
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' AND post_title = %s", $title ) );
		return 1 === count( $ids ) ? (int) $ids[0] : 0;
	}

	/**
	 * Builds the grant plan without writing anything.
	 *
	 * @param array<string, mixed> $set Decoded set (`parents`, optional `category_scope`).
	 * @return array{grants: array<int, array{title:string, colours:?string[]}>, unresolved: string[]}
	 *         colours = null for a simple product, otherwise the explicit colour slugs to materialise (never empty).
	 */
	public static function plan( array $set ): array {
		$grants     = [];
		$unresolved = [];
		$add        = static function ( int $pid, ?array $colours ) use ( &$grants ): void {
			$title = get_the_title( $pid );
			if ( isset( $grants[ $pid ] ) && null !== $colours ) {
				$colours = array_values( array_unique( array_merge( (array) $grants[ $pid ]['colours'], $colours ) ) );
			}
			$grants[ $pid ] = [ 'title' => $title, 'colours' => $colours ];
		};

		foreach ( (array) ( $set['parents'] ?? [] ) as $hint => $entry ) {
			$title = is_array( $entry ) ? (string) ( $entry['title'] ?? '' ) : '';
			$pid   = '' !== $title ? self::resolve_parent( (int) $hint, $title ) : 0;
			if ( ! $pid ) {
				$unresolved[] = sprintf( 'Proizvod "%s" (ID %d): nije pronađen ili nije jednoznačan.', $title, (int) $hint );
				continue;
			}
			if ( ! self::is_variable( $pid ) ) {
				$add( $pid, null );
				continue;
			}
			$current = array_keys( self::parent_colours( $pid ) );
			$wanted  = array_values( array_filter( array_map( 'sanitize_title', (array) ( $entry['colours'] ?? [] ) ) ) );
			$colours = $wanted ? array_values( array_intersect( $wanted, $current ) ) : $current; // [] in the set = every CURRENT colour, materialised.
			foreach ( array_diff( $wanted, $current ) as $missing ) {
				$unresolved[] = sprintf( 'Boja "%s" ne postoji na proizvodu "%s": nije odobrena.', $missing, $title );
			}
			if ( ! $colours ) {
				$unresolved[] = sprintf( 'Proizvod "%s": nema nijedne važeće boje, nije odobren.', $title );
				continue;
			}
			$add( $pid, $colours );
		}

		foreach ( (array) ( $set['category_scope'] ?? [] ) as $line => $ref ) {
			// A category is either {id, slug} (slug is the verified business mapping) or a bare ID verified by name.
			$term_id = is_array( $ref ) ? (int) ( $ref['id'] ?? 0 ) : (int) $ref;
			$term    = get_term( $term_id, 'product_cat' );
			$matches = $term instanceof WP_Term && ( is_array( $ref )
				? ! empty( $ref['slug'] ) && $term->slug === (string) $ref['slug']
				: 0 === strcasecmp( $term->name, (string) $line ) );
			if ( ! $matches ) {
				$unresolved[] = sprintf( 'Kategorija "%s" (ID %d): ne postoji ili naziv/slug ne odgovara; provjeriti na ciljnom katalogu.', $line, $term_id );
				continue;
			}
			$pids = get_posts( [
				'post_type' => 'product', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids',
				'suppress_filters' => true, 'dp_skip_visibility' => 1,
				'tax_query' => [ [ 'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => [ $term->term_id ], 'include_children' => false ] ],
			] );
			foreach ( $pids as $pid ) {
				$pid = (int) $pid;
				if ( ! self::is_variable( $pid ) ) {
					$add( $pid, null );
				} elseif ( $current = array_keys( self::parent_colours( $pid ) ) ) {
					$add( $pid, $current );
				}
			}
		}

		return [ 'grants' => $grants, 'unresolved' => $unresolved ];
	}

	/** Writes a plan for one customer; only the planned parents are touched. Returns the number of products granted. */
	public static function apply( int $user_id, array $plan ): int {
		$table = new Dreampoint_B2B_Access_Table();
		foreach ( $plan['grants'] as $pid => $grant ) {
			$table->add( $user_id, (int) $pid );
			if ( null !== $grant['colours'] ) {
				Dreampoint_B2B_Access_Table::set_colour_rule( $user_id, (int) $pid, $grant['colours'] );
			} else {
				Dreampoint_B2B_Access_Table::clear_colour_rule( $user_id, (int) $pid );
			}
		}
		return count( $plan['grants'] );
	}
}
