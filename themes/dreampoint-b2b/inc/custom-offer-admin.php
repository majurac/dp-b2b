<?php
/**
 * Custom Offer Admin UI
 *
 * WooCommerce → Custom Offer Products submenu.
 * Manages wp_dp_product_access assignments for custom_offer users
 * without writing SQL.
 *
 * @package Dreampoint_B2B
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu',            'dreampoint_b2b_custom_offer_menu' );
add_action( 'admin_enqueue_scripts', 'dreampoint_b2b_custom_offer_scripts' );

function dreampoint_b2b_custom_offer_menu(): void {
	add_submenu_page(
		'woocommerce',
		__( 'Custom Offer Products', 'dreampoint-b2b' ),
		__( 'Custom Offer Products', 'dreampoint-b2b' ),
		'manage_woocommerce',
		'dp-custom-offer',
		'dreampoint_b2b_custom_offer_page'
	);
}

function dreampoint_b2b_custom_offer_scripts( string $hook ): void {
	if ( 'woocommerce_page_dp-custom-offer' !== $hook ) {
		return;
	}
	wp_enqueue_style( 'woocommerce_admin_styles' );
	wp_enqueue_script( 'wc-enhanced-select' );
	// wc-product-search (used by wc-enhanced-select) needs this object on non-WC screens.
	wp_localize_script( 'wc-enhanced-select', 'woocommerce_admin', [
		'ajax_url'              => admin_url( 'admin-ajax.php' ),
		'search_products_nonce' => wp_create_nonce( 'search-products' ),
	] );
}

/**
 * Applies one POST action for a CUSTOM OFFER customer. Returns notices only; writes through Access_Table.
 * Never trusts submitted IDs: rows must already be assigned to the user, colours must exist on the product (or
 * already be in its rule), added IDs must be published parent products. An empty colour selection is stored as
 * "no colour" (never as an unrestricted grant).
 *
 * @param array<string, mixed> $post Unslashed POST data.
 * @return array<int, array{0:string,1:string}> [ type, message ]
 */
function dreampoint_b2b_custom_offer_process( int $user_id, array $post ): array {
	$notices = [];
	$table   = new Dreampoint_B2B_Access_Table();
	$action  = (string) ( $post['dp_action'] ?? '' );

	if ( 'save' === $action ) {
		$assigned = $table->get_for_user( $user_id );
		foreach ( (array) ( $post['dp_rows'] ?? [] ) as $pid => $row ) {
			$pid = absint( $pid );
			if ( ! $pid || ! in_array( $pid, $assigned, true ) || ! is_array( $row ) ) {
				continue; // Unrelated ID: ignored, never creates a grant.
			}
			if ( ! empty( $row['remove'] ) ) {
				$table->remove( $user_id, $pid );
				Dreampoint_B2B_Access_Table::clear_colour_rule( $user_id, $pid );
				continue;
			}
			if ( 'product' !== get_post_type( $pid ) || ! Dreampoint_B2B_Offer_Set_Applier::is_variable( $pid ) ) {
				continue;
			}
			$rules    = Dreampoint_B2B_Access_Table::get_colour_rules( $user_id );
			$current  = array_keys( Dreampoint_B2B_Offer_Set_Applier::parent_colours( $pid ) );
			$valid    = array_merge( $current, $rules[ $pid ] ?? [] );
			$picked   = array_values( array_intersect( array_map( 'sanitize_title', (array) ( $row['colours'] ?? [] ) ), $valid ) );
			$has_rule = isset( $rules[ $pid ] );

			if ( ! empty( $row['all'] ) ) {
				$picked = $current; // Explicit all CURRENT colours, materialised (future colours stay unauthorised).
			} elseif ( ! $has_rule && ! $picked ) {
				continue; // Legacy full grant left untouched by an empty selection.
			}
			Dreampoint_B2B_Access_Table::set_colour_rule( $user_id, $pid, $picked );
			if ( ! $picked ) {
				$notices[] = [ 'warning', sprintf( __( 'Proizvod #%d nema odabranu nijednu boju: korisnik ga ne vidi.', 'dreampoint-b2b' ), $pid ) ];
			}
		}
		$notices[] = [ 'success', __( 'Dodjele su sačuvane.', 'dreampoint-b2b' ) ];
	} elseif ( 'add' === $action ) {
		$added = 0;
		foreach ( array_filter( array_map( 'absint', (array) ( $post['dp_product_ids'] ?? [] ) ) ) as $pid ) {
			if ( 'product' !== get_post_type( $pid ) || 'publish' !== get_post_status( $pid ) ) {
				$notices[] = [ 'error', sprintf( __( 'ID %d nije objavljen nadređeni proizvod: preskočeno (varijacije se dodjeljuju kroz boje).', 'dreampoint-b2b' ), $pid ) ];
				continue;
			}
			if ( in_array( $pid, $table->get_for_user( $user_id ), true ) ) {
				continue; // Already assigned: keep its existing colour rule.
			}
			$table->add( $user_id, $pid );
			if ( Dreampoint_B2B_Offer_Set_Applier::is_variable( $pid ) ) {
				$colours = ! empty( $post['dp_add_all'] ) ? array_keys( Dreampoint_B2B_Offer_Set_Applier::parent_colours( $pid ) ) : [];
				Dreampoint_B2B_Access_Table::set_colour_rule( $user_id, $pid, $colours );
				if ( ! $colours ) {
					$notices[] = [ 'warning', sprintf( __( 'Proizvod #%d je dodan bez boja: odaberite boje, do tada ga korisnik ne vidi.', 'dreampoint-b2b' ), $pid ) ];
				}
			}
			++$added;
		}
		$notices[] = [ 'success', sprintf( __( 'Dodano proizvoda: %d.', 'dreampoint-b2b' ), $added ) ];
	} elseif ( 'apply_set' === $action ) {
		$set = json_decode( (string) ( $post['dp_set_json'] ?? '' ), true );
		if ( ! is_array( $set ) || ( empty( $set['parents'] ) && empty( $set['category_scope'] ) ) ) {
			$notices[] = [ 'error', __( 'Set nije valjan JSON (očekuju se "parents" i/ili "category_scope").', 'dreampoint-b2b' ) ];
		} else {
			$plan = Dreampoint_B2B_Offer_Set_Applier::plan( $set );
			foreach ( $plan['unresolved'] as $line ) {
				$notices[] = [ 'warning', $line ];
			}
			if ( ! empty( $post['dp_dry_run'] ) ) {
				$notices[] = [ 'info', sprintf( __( 'Probni prolaz: bilo bi dodijeljeno %d proizvoda (ništa nije spremljeno).', 'dreampoint-b2b' ), count( $plan['grants'] ) ) ];
			} else {
				$notices[] = [ 'success', sprintf( __( 'Set primijenjen: %d proizvoda.', 'dreampoint-b2b' ), Dreampoint_B2B_Offer_Set_Applier::apply( $user_id, $plan ) ) ];
			}
		}
	}

	return $notices;
}

function dreampoint_b2b_custom_offer_page(): void {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'Nemate dozvolu za pristup ovoj stranici.', 'dreampoint-b2b' ) );
	}

	$access_table     = new Dreampoint_B2B_Access_Table();
	$selected_user_id = absint( $_REQUEST['user_id'] ?? $_POST['dp_user_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- selection only; writes are nonce-checked below.
	$notices          = [];

	// CUSTOM OFFER controls are only meaningful for a customer whose bucket is custom_offer.
	$is_offer = $selected_user_id
		&& dreampoint_b2b_visibility_engine()->get_context( $selected_user_id )->is_custom_offer();

	if ( 'POST' === $_SERVER['REQUEST_METHOD'] && $selected_user_id ) {
		check_admin_referer( 'dp_custom_offer_save' );
		if ( ! $is_offer ) {
			$notices[] = [ 'error', __( 'Korisnik nema CUSTOM OFFER bucket (ili nije odobren): ništa nije spremljeno.', 'dreampoint-b2b' ) ];
		} else {
			$notices = dreampoint_b2b_custom_offer_process( $selected_user_id, wp_unslash( $_POST ) );
		}
	}

	$assigned_ids = $selected_user_id ? $access_table->get_for_user( $selected_user_id ) : [];
	$rules        = $selected_user_id ? Dreampoint_B2B_Access_Table::get_colour_rules( $selected_user_id ) : [];
	$customers    = get_users( [ 'role' => 'customer', 'orderby' => 'display_name', 'order' => 'ASC', 'fields' => [ 'ID', 'display_name', 'user_email' ] ] );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Custom Offer Products', 'dreampoint-b2b' ); ?></h1>

		<?php foreach ( $notices as [ $type, $msg ] ) : ?>
			<div class="notice notice-<?php echo esc_attr( $type ); ?>"><p><?php echo esc_html( $msg ); ?></p></div>
		<?php endforeach; ?>
		<?php if ( isset( $rules[0] ) ) : ?>
			<div class="notice notice-error"><p><?php esc_html_e( 'Pohranjena pravila boja su nečitljiva: korisnik trenutno ne vidi nijedan Custom Offer proizvod. Spremite dodjele ponovo.', 'dreampoint-b2b' ); ?></p></div>
		<?php endif; ?>

		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="dp-custom-offer">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="dp_select_user"><?php esc_html_e( 'Korisnik', 'dreampoint-b2b' ); ?></label></th>
					<td>
						<select name="user_id" id="dp_select_user" class="wc-enhanced-select" style="min-width:350px">
							<option value=""><?php esc_html_e( '— Odaberi korisnika —', 'dreampoint-b2b' ); ?></option>
							<?php foreach ( $customers as $customer ) : ?>
								<option value="<?php echo esc_attr( $customer->ID ); ?>" <?php selected( $selected_user_id, (int) $customer->ID ); ?>>
									<?php echo esc_html( $customer->display_name . ' (' . $customer->user_email . ')' ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<?php submit_button( __( 'Učitaj', 'dreampoint-b2b' ), 'secondary', '', false ); ?>
					</td>
				</tr>
			</table>
		</form>

		<?php if ( $selected_user_id && ! $is_offer ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'Ovaj korisnik nema CUSTOM OFFER bucket (ili nije odobren). Custom Offer dodjele se ovdje ne mogu mijenjati.', 'dreampoint-b2b' ); ?></p></div>
		<?php elseif ( $selected_user_id ) : ?>
		<hr>

		<form method="post" id="dp-offer-rows">
			<?php wp_nonce_field( 'dp_custom_offer_save' ); ?>
			<input type="hidden" name="dp_user_id" value="<?php echo esc_attr( $selected_user_id ); ?>">
			<input type="hidden" name="dp_action" value="save">
			<h2><?php esc_html_e( 'Dodijeljeni proizvodi', 'dreampoint-b2b' ); ?></h2>
			<table class="widefat striped" style="max-width:1100px">
				<thead><tr>
					<th><?php esc_html_e( 'Proizvod', 'dreampoint-b2b' ); ?></th>
					<th><?php esc_html_e( 'Boje', 'dreampoint-b2b' ); ?></th>
					<th><?php esc_html_e( 'Ukloni', 'dreampoint-b2b' ); ?></th>
				</tr></thead>
				<tbody>
				<?php if ( ! $assigned_ids ) : ?>
					<tr><td colspan="3"><?php esc_html_e( 'Nema dodijeljenih proizvoda: korisnik ne vidi ništa.', 'dreampoint-b2b' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $assigned_ids as $pid ) :
					$is_product = 'product' === get_post_type( $pid );
					$variable   = $is_product && Dreampoint_B2B_Offer_Set_Applier::is_variable( $pid );
					$current    = $variable ? Dreampoint_B2B_Offer_Set_Applier::parent_colours( $pid ) : [];
					$has_rule   = isset( $rules[ $pid ] );
					$chosen     = $rules[ $pid ] ?? [];
					$all_slugs  = array_unique( array_merge( array_keys( $current ), $chosen ) );
					?>
					<tr>
						<td><?php echo esc_html( sprintf( '[%d] %s', $pid, get_the_title( $pid ) ) ); ?>
							<?php if ( ! $is_product ) : ?><br><em><?php esc_html_e( 'Nije nadređeni proizvod: ne daje pristup, uklonite.', 'dreampoint-b2b' ); ?></em><?php endif; ?></td>
						<td>
						<?php if ( $variable ) : ?>
							<?php if ( ! $has_rule ) : ?>
								<em><?php esc_html_e( 'Bez ograničenja boja (cijeli proizvod, uključujući buduće boje).', 'dreampoint-b2b' ); ?></em><br>
							<?php elseif ( ! $chosen ) : ?>
								<em><?php esc_html_e( 'Nijedna boja nije odabrana: proizvod nije vidljiv.', 'dreampoint-b2b' ); ?></em><br>
							<?php endif; ?>
							<?php foreach ( $all_slugs as $slug ) : ?>
								<label style="margin-right:12px;white-space:nowrap">
									<input type="checkbox" name="dp_rows[<?php echo esc_attr( $pid ); ?>][colours][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $chosen, true ) ); ?>>
									<?php echo esc_html( $current[ $slug ] ?? $slug . ' (' . __( 'trenutno ne postoji', 'dreampoint-b2b' ) . ')' ); ?>
								</label>
							<?php endforeach; ?>
							<br><label><input type="checkbox" name="dp_rows[<?php echo esc_attr( $pid ); ?>][all]" value="1"> <?php esc_html_e( 'Sve trenutne boje (eksplicitno, bez budućih)', 'dreampoint-b2b' ); ?></label>
						<?php elseif ( $is_product ) : ?>
							<?php esc_html_e( 'Jednostavan proizvod', 'dreampoint-b2b' ); ?>
						<?php endif; ?>
						</td>
						<td><input type="hidden" name="dp_rows[<?php echo esc_attr( $pid ); ?>][present]" value="1">
							<input type="checkbox" name="dp_rows[<?php echo esc_attr( $pid ); ?>][remove]" value="1" aria-label="<?php esc_attr_e( 'Ukloni proizvod', 'dreampoint-b2b' ); ?>"></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php submit_button( __( 'Spremi dodjele', 'dreampoint-b2b' ) ); ?>
		</form>

		<hr>
		<form method="post" id="dp-offer-add">
			<?php wp_nonce_field( 'dp_custom_offer_save' ); ?>
			<input type="hidden" name="dp_user_id" value="<?php echo esc_attr( $selected_user_id ); ?>">
			<input type="hidden" name="dp_action" value="add">
			<h2><?php esc_html_e( 'Dodaj proizvode', 'dreampoint-b2b' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Samo nadređeni proizvodi. Varijabilni proizvod se dodaje bez boja (nevidljiv dok ne odaberete boje) ili, uz potvrdu ispod, sa svim trenutnim bojama.', 'dreampoint-b2b' ); ?></p>
			<select name="dp_product_ids[]" id="dp_product_ids" class="wc-product-search" multiple="multiple" style="min-width:500px"
					data-placeholder="<?php esc_attr_e( 'Pretraži proizvode…', 'dreampoint-b2b' ); ?>" data-action="woocommerce_json_search_products"></select>
			<p><label><input type="checkbox" name="dp_add_all" value="1"> <?php esc_html_e( 'Varijabilne proizvode dodaj sa svim trenutnim bojama', 'dreampoint-b2b' ); ?></label></p>
			<?php submit_button( __( 'Dodaj', 'dreampoint-b2b' ), 'secondary' ); ?>
		</form>

		<hr>
		<form method="post" id="dp-offer-set">
			<?php wp_nonce_field( 'dp_custom_offer_save' ); ?>
			<input type="hidden" name="dp_user_id" value="<?php echo esc_attr( $selected_user_id ); ?>">
			<input type="hidden" name="dp_action" value="apply_set">
			<h2><?php esc_html_e( 'Primijeni pripremljeni set', 'dreampoint-b2b' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Zalijepite JSON seta (parents / category_scope). ID-ovi se provjeravaju prema nazivu, boje prema ciljnom katalogu; ništa nepotvrđeno se ne odobrava. Dotiču se samo proizvodi iz seta.', 'dreampoint-b2b' ); ?></p>
			<textarea name="dp_set_json" rows="6" style="width:100%;max-width:1100px;font-family:monospace"></textarea>
			<p><label><input type="checkbox" name="dp_dry_run" value="1" checked> <?php esc_html_e( 'Samo probni prolaz (ne sprema)', 'dreampoint-b2b' ); ?></label></p>
			<?php submit_button( __( 'Primijeni set', 'dreampoint-b2b' ), 'secondary' ); ?>
		</form>
		<?php endif; ?>
	</div>
	<?php
}
