<?php
/**
 * Reserved Stock Pro — countdown presentation (A5 Stage B, ADR-007).
 *
 * Presentation only. The authoritative expiry is RSP's own (fixed 60 min, see rsp-compat.php); this file never creates,
 * extends or renews a reservation and runs no timer of its own. It:
 *  - moves the native countdown from the site-wide fixed footer bar to the three documented surfaces: Quick Cart
 *    (mini-cart panel), Cart page and Blocks checkout (one element per surface, all fed by the same RSP fragment);
 *  - supplies Croatian strings, the "Vrijedi do HH:MM" (Europe/Zagreb) text and the 10-minute warning text through the
 *    supported `rsp_countdown_options` filter (consumed by js/rsp-countdown.js);
 *  - replaces RSP's English customer notices with Croatian ones that never expose stock / reservation quantities.
 * No-op when RSP or its countdown is disabled.
 *
 * @package dreampoint-b2b
 */

defined( 'ABSPATH' ) || exit;

const DREAMPOINT_B2B_RSP_WARNING_SECONDS = 600; // Owner-approved warning threshold (2026-12-01): 10 minutes.

function dreampoint_b2b_rsp_countdown_enabled(): bool {
	return function_exists( 'dreampoint_b2b_rsp_active' ) && dreampoint_b2b_rsp_active() && 'yes' === get_option( 'reserved_stock_pro_countdown_enable', 'no' );
}

// Vendor CSS off; our scoped CSS (style.css, .dp-rsp) and the placement below replace it.
add_filter( 'rsp_default_countdown_css', '__return_false' );

/**
 * Native footer bar off. `rsp_default_countdown_location` is read while RSP loads (plugins_loaded), before the theme,
 * so the filter cannot be used; instead the vendor's own wp_footer callback is unhooked by matching its class/method
 * (RSP keeps no public handle to its countdown instance). Vendor dependency: Reserved_Stock_Pro_Countdown::footer.
 */
add_action( 'wp', static function (): void {
	global $wp_filter;
	if ( empty( $wp_filter['wp_footer'] ) ) {
		return;
	}
	foreach ( $wp_filter['wp_footer']->callbacks as $priority => $callbacks ) {
		foreach ( $callbacks as $callback ) {
			$fn = $callback['function'] ?? null;
			if ( is_array( $fn ) && is_object( $fn[0] ) && $fn[0] instanceof Reserved_Stock_Pro_Countdown && 'footer' === $fn[1] ) {
				remove_action( 'wp_footer', $fn, $priority );
			}
		}
	}
} );

/**
 * Countdown markup for one surface (native shortcode wrapped in a themed container).
 *
 * @param string $surface 'cart' (printed before the project's .container, so it is wrapped in one), 'checkout'
 *                        (already inside the page .container) or 'mini' (inside the mini-cart <ul>, wrapped in <li>).
 */
function dreampoint_b2b_rsp_countdown_markup( string $surface = 'checkout' ): string {
	if ( ! dreampoint_b2b_rsp_countdown_enabled() || ! shortcode_exists( 'rsp_countdown' ) ) {
		return '';
	}
	$html = '<div class="dp-rsp dp-rsp--' . esc_attr( $surface ) . '" role="timer" aria-label="' . esc_attr__( 'Rezervacija proizvoda u košarici', 'dreampoint-b2b' ) . '">'
		. do_shortcode( '[rsp_countdown]' )
		. '<span class="screen-reader-text dp-rsp__sr" aria-live="polite"></span></div>';

	if ( 'cart' === $surface ) {
		return '<div class="container dp-rsp-surface">' . $html . '</div>';
	}
	if ( 'mini' === $surface ) {
		return '<li class="dp-rsp-li">' . $html . '</li>';
	}
	return $html;
}

// Cart page.
add_action( 'woocommerce_before_cart', static function (): void {
	echo dreampoint_b2b_rsp_countdown_markup( 'cart' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above / vendor shortcode.
} );

// Quick Cart (mini-cart panel; the hook sits inside <ul class="woocommerce-mini-cart">, only rendered for a non-empty cart).
add_action( 'woocommerce_before_mini_cart_contents', static function (): void {
	echo dreampoint_b2b_rsp_countdown_markup( 'mini' ); // phpcs:ignore WordPress.Security.EscapeOutput
} );

// Blocks checkout (server-rendered wrapper; the Blocks app does not touch it).
add_filter( 'render_block_woocommerce/checkout', static function ( $content ) {
	return dreampoint_b2b_rsp_countdown_markup( 'checkout' ) . $content;
} );

/**
 * Banner building blocks (Package C, Figma CART-02/03/04). Icons are decorative CSS backgrounds (img/ico/rsp-*.svg,
 * downloaded from the Figma frames), never inline per-state SVG, so the localized option strings stay small.
 * The same blocks serve every surface; CSS (`.dp-rsp--cart|checkout|mini`) only adapts the layout.
 *
 * @param string $icon  lock|warning
 */
function dreampoint_b2b_rsp_lead_html( string $icon, string $message, string $sub ): string {
	return '<span class="dp-rsp__lead"><span class="dp-rsp__icon dp-rsp__icon--' . esc_attr( $icon ) . '" aria-hidden="true"></span>'
		. '<span class="dp-rsp__text"><span class="dp-rsp__msg">' . esc_html( $message ) . '</span>'
		. '<span class="dp-rsp__sub">' . esc_html( $sub ) . '</span></span></span>';
}

/** Countdown block; {minutes} {seconds} are replaced by RSP countdown.js, {until} by js/rsp-countdown.js. */
function dreampoint_b2b_rsp_clock_html(): string {
	return '<span class="dp-rsp__clock"><span class="dp-rsp__icon dp-rsp__icon--timer" aria-hidden="true"></span>'
		. '<span class="dp-rsp__clocktext"><span class="dp-rsp__label">' . esc_html__( 'Rezervacija vrijedi još:', 'dreampoint-b2b' ) . '</span>'
		. '<span class="dp-rsp__time">{minutes}:{seconds}</span>'
		. '<span class="dp-rsp__until">' . esc_html__( 'Vrijedi do', 'dreampoint-b2b' ) . ' {until}</span></span></span>';
}

/**
 * Transient content RSP shows while it is "loading". The neutral dots stay the default; the "expired" layout (CART-04)
 * is revealed by CSS only while the controller carries `rsp-is-expired`, i.e. between the real zero crossing and the
 * native cart refresh (about 3 s, produced by RSP/js - never an artificial delay). Supported filter, no vendor edit.
 */
add_filter( 'rsp_filter_loading_html', static function ( $html ) {
	// N-RSP1: informational text beside the existing dots; role=status announces it once, RSP replaces the whole
	// content (and with it this text) when the countdown or an empty / terminal state is rendered.
	return '<span class="dp-rsp__loading" role="status">' . $html
		. '<span class="dp-rsp__loading-text">' . esc_html__( 'Učitavanje informacija o rezervaciji proizvoda…', 'dreampoint-b2b' ) . '</span></span>'
		. '<span class="dp-rsp__expiring">'
		. dreampoint_b2b_rsp_lead_html( 'lock', __( 'Rezervacija je istekla.', 'dreampoint-b2b' ), __( 'Provjeravamo stanje košarice. Molimo sačekajte trenutak.', 'dreampoint-b2b' ) )
		. '<span class="dp-rsp__icon dp-rsp__icon--devices" aria-hidden="true"></span></span>';
} );

/**
 * JS strings. Placeholders {minutes} {seconds} are replaced by RSP's countdown.js, {until} by js/rsp-countdown.js.
 */
add_filter( 'rsp_countdown_options', static function ( $options ) {
	$checkout_link = is_checkout() ? '' : '<a class="dp-rsp__link button button--sm" href="' . esc_url( wc_get_checkout_url() ) . '">' . esc_html__( 'Idi na naplatu', 'dreampoint-b2b' ) . '</a>';

	$options['leadingZero']      = true;
	$options['countingHtml']     = dreampoint_b2b_rsp_lead_html( 'lock', __( 'Proizvodi u vašoj košarici su rezervirani.', 'dreampoint-b2b' ), __( 'Završite narudžbu unutar razdoblja rezervacije kako biste zadržali artikle.', 'dreampoint-b2b' ) )
		. dreampoint_b2b_rsp_clock_html();
	$options['dpWarningHtml']    = dreampoint_b2b_rsp_lead_html( 'warning', __( 'Rezervacija uskoro ističe.', 'dreampoint-b2b' ), __( 'Završite narudžbu kako biste zadržali rezervaciju artikala.', 'dreampoint-b2b' ) )
		. dreampoint_b2b_rsp_clock_html()
		. $checkout_link;
	$options['expiredHtml']      = dreampoint_b2b_rsp_lead_html( 'lock', __( 'Rezervacija je istekla.', 'dreampoint-b2b' ), __( 'Dodajte proizvode ponovno ako ih još želite naručiti.', 'dreampoint-b2b' ) );
	$options['dpWarningSeconds'] = DREAMPOINT_B2B_RSP_WARNING_SECONDS;
	$options['dpTimezone']       = 'Europe/Zagreb';
	// Server time reference (UTC epoch seconds, same domain as RSP's expiration timestamp) for the client-clock
	// correction in js/rsp-countdown.js. Generated per response (wp_localize_script runs at render time); the JS
	// ignores it when missing/implausible and falls back to RSP's native browser-clock behaviour.
	$options['dpServerNow']      = time();
	$options['dpMaxSeconds']     = max( 1, (int) get_option( 'reserved_stock_pro_in_cart_minutes', 60 ) ) * MINUTE_IN_SECONDS;
	// Package A: native cart URL for the background expiry cleanup outside cart/checkout (js/rsp-countdown.js).
	$options['dpCartUrl']             = wc_get_cart_url();
	$options['dpFragmentsUrl']       = WC_AJAX::get_endpoint( 'get_refreshed_fragments' ); // used only where wc-cart-fragments is stubbed.
	$options['dpExpiredNotice']       = __( 'Rezervacija je istekla pa su proizvodi uklonjeni iz košarice. Dodajte ih ponovno ako ih još želite naručiti.', 'dreampoint-b2b' );
	$options['dpRefreshFailedNotice'] = __( 'Rezervacija je istekla, ali košaricu trenutno nije moguće osvježiti. Otvorite košaricu kako biste provjerili stanje.', 'dreampoint-b2b' );
	$options['dpSrWarning']      = __( 'Rezervacija uskoro ističe.', 'dreampoint-b2b' );
	$options['dpSrExpired']      = __( 'Rezervacija je istekla.', 'dreampoint-b2b' );
	return $options;
} );

add_action( 'wp_enqueue_scripts', static function (): void {
	if ( ! dreampoint_b2b_rsp_countdown_enabled() || ! wp_script_is( 'rsp-countdown-js', 'enqueued' ) ) {
		return;
	}
	$file = get_template_directory() . '/js/rsp-countdown.js';
	wp_enqueue_script( 'dreampoint-rsp-countdown', get_template_directory_uri() . '/js/rsp-countdown.js', array( 'rsp-countdown-js' ), file_exists( $file ) ? (string) filemtime( $file ) : null, true );
}, 20 );

// ---- Genuine server-side expiry -> expiry-specific empty-cart presentation (cart-empty.php) --------------------------
// Authoritative signal: RSP builds its "removed from cart" notice ONLY inside pre_remove_cart_item_from_session(), i.e.
// when the server found the reservation expired. The filter on that notice (below) records a short-lived marker in the
// WooCommerce session, because the expired lines are usually purged by one request (RSP's native cart refresh) and the
// empty cart is rendered by a later one (our reload), and the notice itself is consumed in between. The marker is only
// a presentation memo: it never creates, extends or restores a reservation, and it is ignored unless the cart is empty.
// It is cleared by any add-to-cart, manual line removal or placed order, and ignored after 30 minutes. The browser
// countdown reaching zero is never used as evidence.

const DREAMPOINT_B2B_RSP_EXPIRED_KEY = 'dreampoint_rsp_expired_at';
const DREAMPOINT_B2B_RSP_EXPIRED_TTL = 1800;

/**
 * Did the server remove expired reservation lines for this customer, and is the cart still empty?
 */
function dreampoint_b2b_rsp_cart_expired(): bool {
	if ( ! function_exists( 'WC' ) || ! WC()->session || ! WC()->cart || ! WC()->cart->is_empty() ) {
		return false;
	}
	$at = (int) WC()->session->get( DREAMPOINT_B2B_RSP_EXPIRED_KEY, 0 );
	return $at > 0 && ( time() - $at ) <= DREAMPOINT_B2B_RSP_EXPIRED_TTL;
}

/**
 * Drop the marker (new shopping activity ends the expiry story).
 */
function dreampoint_b2b_rsp_clear_expired(): void {
	if ( function_exists( 'WC' ) && WC()->session ) {
		WC()->session->set( DREAMPOINT_B2B_RSP_EXPIRED_KEY, null );
	}
}
add_action( 'woocommerce_add_to_cart', 'dreampoint_b2b_rsp_clear_expired', 5 );
add_action( 'woocommerce_cart_item_removed', 'dreampoint_b2b_rsp_clear_expired', 5 ); // manual removal (RSP purges the session cart directly).
add_action( 'woocommerce_checkout_order_processed', 'dreampoint_b2b_rsp_clear_expired', 5 );
add_action( 'woocommerce_store_api_checkout_order_processed', 'dreampoint_b2b_rsp_clear_expired', 5 );

// The generic WooCommerce "Your cart is currently empty." line would contradict the expiry explanation.
add_action( 'woocommerce_cart_is_empty', static function (): void {
	if ( dreampoint_b2b_rsp_cart_expired() ) {
		remove_action( 'woocommerce_cart_is_empty', 'wc_empty_cart_message', 10 );
	}
}, 1 );

// ---- Customer notices: Croatian, no quantities, no other customers' reservation data ----------------------------------

// The countdown already shows the hold; the "you can hold X for N minutes" notice is misleading with a fixed expiry.
add_filter( 'reserved_stock_pro_filter_added_to_cart_notice', '__return_empty_string' );

add_filter( 'reserved_stock_pro_filter_removed_from_cart_notice', static function ( $message, $product_id = 0 ) {
	if ( function_exists( 'WC' ) && WC()->session ) { // RSP only builds this notice when the server removed an expired line.
		WC()->session->set( DREAMPOINT_B2B_RSP_EXPIRED_KEY, time() );
	}
	$product = $product_id ? wc_get_product( $product_id ) : null;
	return sprintf(
		/* translators: %s: product name */
		__( 'Rezervacija je istekla pa je proizvod „%s“ uklonjen iz košarice.', 'dreampoint-b2b' ),
		$product ? $product->get_name() : ''
	);
}, 10, 2 );

add_filter( 'reserved_stock_pro_filter_not_enough_stock_notice', static function () {
	return __( 'Tražena količina trenutno nije dostupna.', 'dreampoint-b2b' );
} );

// Product page / cart-line stock messages would reveal reserved or available quantities (binary stock display, ADR-016).
foreach ( array(
	'reserved_stock_pro_filter_single_has_reserved_stock_message',
	'reserved_stock_pro_filter_single_single_all_stock_available_message',
	'reserved_stock_pro_filter_single_all_stock_reserved_message',
	'reserved_stock_pro_filter_reserved_until_message',
) as $dreampoint_b2b_rsp_hook ) {
	add_filter( $dreampoint_b2b_rsp_hook, '__return_empty_string' );
}
unset( $dreampoint_b2b_rsp_hook );
