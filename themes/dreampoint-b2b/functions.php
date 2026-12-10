<?php
/**
 * Dreampoint B2B — Theme Functions
 *
 * Stack: LiteSpeed Cache + Redis Object Cache + Cloudflare + Safe SVG + Converter for Media
 *
 * Defer/async strategija:
 *   - Theme-specific skripte: PHP-level wp_script_add_data('strategy','defer')
 *   - Plugin/WooCommerce skripte: prepušteno LSCache JS Defer u admin panelu
 *   - Razlog: LSCache procesira finalni HTML output i pouzdanije obrađuje resurse trećih strana
 *
 * wp_is_mobile() je proširen filterom koji dodaje detekciju iOS desktop moda.
 * dreampoint_b2b_is_below_lg() koristi CF-Device-Type header na stagingu/prod, fallback lokalno.
 *
 * @package Dreampoint_B2B
 */

defined( 'ABSPATH' ) || exit;

// ============================================================================
// KONSTANTE
// ============================================================================

if ( ! defined( '_S_VERSION' ) ) {
    define( '_S_VERSION', (string) max(
        filemtime( get_template_directory() . '/style.css' ),
        filemtime( get_template_directory() . '/js/theme.min.js' )
    ) );
}

/**
 * Cache-bust verzija po fajlu (mtime). _S_VERSION prati samo style.css / theme.min.js,
 * pa direktno enqueue-ovani JS fajlovi koriste ovo da bi izmena odmah dobila novi ?ver=.
 *
 * @param string $relative_path Putanja relativna na temu, npr. 'js/ajax-search.js'.
 */
function dreampoint_b2b_asset_ver( string $relative_path ): string {
    $mtime = @filemtime( get_template_directory() . '/' . ltrim( $relative_path, '/' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- fallback na _S_VERSION ako fajl ne postoji
    return $mtime ? (string) $mtime : _S_VERSION;
}

// ============================================================================
// DEVICE DETECTION
// ============================================================================

/**
 * Proširuje wp_is_mobile() za iOS uređaje u desktop modu.
 *
 * Problem: iPhone/iPad u "Request Desktop Site" modu šalju UA bez "Mobile" stringa,
 * pa ih wp_is_mobile() ne prepoznaje. Ovaj filter to ispravlja i utiče na sve
 * pozive wp_is_mobile() u WP core-u i dodacima.
 */
add_filter( 'wp_is_mobile', function ( bool $is_mobile ): bool {
    if ( $is_mobile ) return true;

    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    return str_contains( $ua, 'iPhone' ) || str_contains( $ua, 'iPad' );
} );

/**
 * Detektuje mobilne i tablet uređaje za server-side uslove.
 *
 * Prioritet:
 *   1. Cloudflare CF-Device-Type header — pouzdan, dostupan na stagingu/produkciji
 *   2. wp_is_mobile() (uključuje iOS ispravku iznad) + prošireni tablet UA regex — rezerva za lokalni razvoj
 *
 * Napomena: Koristiti samo za PHP-side uslove (uslovni enqueue, delovi template-a).
 * Layout odluke rešavati CSS media query-jima.
 */
function dreampoint_b2b_is_below_lg(): bool {
    $cf_device = $_SERVER['HTTP_CF_DEVICE_TYPE'] ?? '';
    if ( $cf_device !== '' ) {
        return in_array( $cf_device, [ 'mobile', 'tablet' ], true );
    }

    if ( wp_is_mobile() ) return true;

    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    return (bool) preg_match( '/iPad|Android(?!.*Mobile)|Tablet|PlayBook|Silk/i', $ua );
}

// ============================================================================
// THEME SETUP
// ============================================================================

add_action( 'after_setup_theme', 'dreampoint_b2b_setup' );
function dreampoint_b2b_setup(): void {
    load_theme_textdomain( 'dreampoint-b2b', get_template_directory() . '/languages' );

    foreach ( [ 'automatic-feed-links', 'title-tag', 'post-thumbnails' ] as $feature ) {
        add_theme_support( $feature );
    }

    add_theme_support( 'html5', [
        'search-form', 'comment-form', 'comment-list',
        'gallery', 'caption', 'style', 'script',
    ] );

    register_nav_menus(
        [
            'menu-1'         => esc_html__( 'Primary', 'dreampoint-b2b' ),
            'footer-primary' => esc_html__( 'Footer primary', 'dreampoint-b2b' ),
        ]
    );

    // Prilagođene veličine slika.
    // Nakon dodavanja nove veličine pokrenuti: wp media regenerate --yes (WP-CLI)
    add_image_size( 'product-loop',    340, 462, true );
    // Product cards (B1.1 Option C): proportional resize, never cropped. Generate with
    // `wp media regenerate <ids> --image_size=card-loop --only-missing` (see docs/decisions.md ADR-038).
    add_image_size( 'card-loop',       500, 500, false );
    add_image_size( 'category-loop',   460, 495, true );
    add_image_size( 'about-photo',     700, 605, true );
    add_image_size( 'gallery_thumb',   400, 300, true );
    add_image_size( 'category-slider', 460, 307, true ); // koristiti u slider template-u
}

add_action( 'after_setup_theme', 'dreampoint_b2b_content_width', 0 );
function dreampoint_b2b_content_width(): void {
    $GLOBALS['content_width'] = apply_filters( 'dreampoint_b2b_content_width', 640 );
}

// ============================================================================
// UKLANJANJE NEPOTREBNIH <head> ELEMENATA
// ============================================================================

/**
 * Uklanja WordPress meta tagove koji nisu potrebni za WooCommerce prodavnicu.
 * Smanjuje veličinu HTML-a i skriva WordPress fingerprint.
 * Svi remove_action pozivi su na najvišem nivou — semantički ispravno.
 */
remove_action( 'wp_head', 'feed_links',              2  );
remove_action( 'wp_head', 'feed_links_extra',        3  );
remove_action( 'wp_head', 'wp_generator'                );
remove_action( 'wp_head', 'wlwmanifest_link'            );
remove_action( 'wp_head', 'rsd_link'                    );
remove_action( 'wp_head', 'rest_output_link_wp_head'    );
remove_action( 'wp_head', 'wp_shortlink_wp_head',   10  );

// Emoji — uklanjamo JS (23 kB) + inline skriptu; nije potrebno na prodavnici
remove_action( 'wp_head',          'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles',  'print_emoji_styles'              );
remove_filter( 'the_content_feed', 'wp_staticize_emoji'               );
remove_filter( 'comment_text_rss', 'wp_staticize_emoji'               );
remove_filter( 'wp_mail',          'wp_staticize_emoji_for_email'     );

// ============================================================================
// INCLUDES
// ============================================================================

require     get_template_directory() . '/inc/template-tags.php';
require     get_template_directory() . '/inc/custom-breadcrumb.php';
require     get_template_directory() . '/inc/faq.php';
require     get_template_directory() . '/inc/my-account.php';
require_once get_template_directory() . '/blocks/products-tabs.php';
require_once get_template_directory() . '/inc/product-inquiry.php';

if ( class_exists( 'WooCommerce' ) ) {
    require get_template_directory() . '/inc/woocommerce.php';
    require get_template_directory() . '/inc/b2b-registration.php';
    require get_template_directory() . '/inc/registration-approval.php';
    require get_template_directory() . '/inc/x4-activation.php';
    require get_template_directory() . '/inc/pending-checkout-guard.php';
    require get_template_directory() . '/inc/erp-export-status.php';
    require get_template_directory() . '/inc/myaccount-komercijalist.php';
    add_filter( 'woocommerce_email_classes', function( array $email_classes ): array {
        require_once get_template_directory() . '/inc/emails.php';
        return $email_classes;
    }, 5 );
    require get_template_directory() . '/inc/visibility.php';
    require get_template_directory() . '/inc/checkout-logic.php';
    require get_template_directory() . '/inc/block-translations.php';
    require get_template_directory() . '/inc/checkout-delivery-location.php';
    require get_template_directory() . '/inc/ajax-handlers.php';
    require get_template_directory() . '/inc/product-search.php';
    require get_template_directory() . '/inc/brand-hero.php';
    require get_template_directory() . '/inc/homepage-segments.php';
    require get_template_directory() . '/inc/wbw-multi-search-compat.php';
    require get_template_directory() . '/inc/wbw-price-indexing-compat.php';
    require get_template_directory() . '/inc/wbw-brand-filter-compat.php';
    require get_template_directory() . '/inc/wbw-category-children-compat.php';
    require get_template_directory() . '/inc/wbw-effective-price-compat.php';
    require get_template_directory() . '/inc/shipping-rules.php';
    require get_template_directory() . '/inc/rsp-compat.php';
    require get_template_directory() . '/inc/rsp-countdown.php';
    require get_template_directory() . '/inc/contact-form.php';
}

// Contact form routing: outside the WooCommerce guard on purpose. Without it the (public) CF7 REST route would fall
// back to the CF7 defaults, so it is always loaded and fails closed (no activation function = every submission rejected).
require get_template_directory() . '/inc/contact-form-routing.php';

require get_template_directory() . '/inc/nav-categories.php';
require get_template_directory() . '/inc/nav-brands.php';
require get_template_directory() . '/inc/footer.php';
require get_template_directory() . '/inc/acf-hidden-fields.php';
require get_template_directory() . '/inc/enqueue-block-styles.php';
require get_template_directory() . '/inc/enqueue-plugin-overrides.php';
require get_template_directory() . '/inc/enqueue-navigation.php';

// ACF Blokovi — učitavamo sve blokove iz /blocks/ osim index.php
if ( class_exists( 'ACF' ) ) {
    add_action( 'after_setup_theme', function (): void {
        foreach ( glob( __DIR__ . '/blocks/*.php' ) as $block_path ) {
            if ( ! str_ends_with( $block_path, 'index.php' ) ) {
                include_once $block_path;
            }
        }
    }, 5 );
}

// Dev tooling — WP-CLI only; zero overhead on web and admin requests.
if ( defined( 'WP_CLI' ) && WP_CLI ) {
    require get_template_directory() . '/inc/dev/dev-tools.php';
}

// ============================================================================
// HELPER FUNKCIJE
// ============================================================================

/**
 * Da li trenutna stranica zahteva Select2?
 * Koristi se za uslovni enqueue Select2 JS i CSS.
 *
 * Shop/archive stranice su uključene jer header-shop-archive.php renderuje
 * .sort-area select (woocommerce_catalog_ordering) koji se inicijalizuje
 * u select2-init.js. is_woocommerce() nije korišten jer bi uključio i
 * ostale WC kontekste bez select elemenata; is_product() je dodat zasebno
 * jer single product stranica ima .variations select (varijabilni proizvodi)
 * i mobilni tabs dropdown (tabs-dropdown.js).
 */
function dreampoint_b2b_needs_select2(): bool {
    return is_product()                      ||
           is_cart()                         ||
           is_checkout()                     ||
           is_account_page()                 ||
           is_wc_endpoint_url()              ||
           is_page_template( 'contact.php' ) ||
           is_shop()                         ||
           is_product_category()             ||
           is_product_tag()                  ||
           is_tax( 'product_brand' )         ||
           is_page( 'quick-order' )          || // E1: WBW sort select in the results toolbar (js/select2-init.js)
           dreampoint_b2b_akcija_page_detected();
}

/**
 * Da li trenutna stranica zahteva FancyBox galeriju?
 * Proizvod, blog post i naslovna — jedini konteksti s prikazom galerije.
 */
function dreampoint_b2b_needs_fancybox(): bool {
    return is_product() || is_singular( 'post' ) || is_front_page();
}

/**
 * Da li trenutna stranica zahteva Toastify toast obaveštenja?
 * Sve stranice s akcijom "dodaj u košaricu".
 */
function dreampoint_b2b_needs_toastify(): bool {
    return is_front_page()            ||
           is_product()               ||
           is_shop()                  ||
           is_product_category()      ||
           is_tax( 'product_brand' )  ||
           is_page( 'quick-order' )   ||
           ( function_exists( 'dreampoint_b2b_rsp_countdown_enabled' ) && dreampoint_b2b_rsp_countdown_enabled() ); // A5: expiry notice on any page.
}

/**
 * Da li trenutna stranica zahteva Slick Slider?
 * Naslovna, blog arhiva, blog post, stranica proizvoda — ili bilo koja
 * singular stranica čiji post_content sadrži ACF blok koji renderuje
 * Slick-slider markup (npr. Segment Landing stranice sa Brands blokom).
 * Block-driven provera koristi isti parse_blocks() mehanizam kao CSS
 * enqueue (inc/enqueue-block-styles.php), umjesto page-ID/template provjere,
 * pa važi za svaku trenutnu i buduću stranicu koja te blokove koristi.
 */
function dreampoint_b2b_needs_slick(): bool {
    if ( is_front_page() || is_singular( 'post' ) || is_home() || is_product() ) {
        return true;
    }

    if ( ! is_singular() ) {
        return false;
    }

    $post = get_queried_object();
    if ( ! $post instanceof WP_Post || empty( $post->post_content ) ) {
        return false;
    }

    // Samo ACF blokovi čiji template renderuje .{slug}-slider markup (js/slick-init.js).
    static $slider_blocks = [
        'acf/hero-section',
        'acf/segments-section',
        'acf/latest-products-section',
        'acf/discounted-products-section',
        'acf/featured-products-section',
        'acf/bestseller-section',
        'acf/brands-section',
        'acf/testimonials-section',
        'acf/gallery-section',
    ];

    $block_names = dreampoint_b2b_collect_block_names( parse_blocks( $post->post_content ) );

    return (bool) array_intersect( $slider_blocks, $block_names );
}

/**
 * Ispisuje ACF link polje kao <a> tag.
 *
 * @param array|null $link       ACF link niz (url, title, target)
 * @param string     $class_name CSS klasa za <a> tag
 */
function the_acf_link( ?array $link = null, string $class_name = '' ): void {
    if ( empty( $link['url'] ) ) return;

    printf(
        '<a class="%s" href="%s" title="%s" target="%s">%s</a>',
        esc_attr( $class_name ),
        esc_url( $link['url'] ),
        esc_attr( $link['title'] ?? '' ),
        esc_attr( $link['target'] ?? '_self' ),
        esc_html( $link['title'] ?? '' )
    );
}

/**
 * Prikazuje poruku uredniku kada je ACF blok prazan.
 * Vidljivo samo korisnicima sa edit_posts pravima.
 *
 * @param array $block ACF blok niz (title, ...)
 */
function empty_block( array $block = [] ): void {
    if ( ! current_user_can( 'edit_posts' ) ) return;

    printf(
        '<p class="empty-block">Block "%s" is empty <small>(only editors see this)</small></p>',
        esc_html( $block['title'] ?? 'unknown' )
    );
}

// ============================================================================
// ENQUEUE — FONT PRELOADS
// ============================================================================

/**
 * Kritični font preloadi — fontovi koji se koriste iznad preloma stranice.
 * rel="preload" govori pregledaču da ih preuzme odmah, bez čekanja na CSS parser.
 * crossorigin je obavezan za woff2 čak i kada je font na istom domenu.
 *
 * ⚠️  Ažurirati listu prema stvarnim fontovima projekta.
 *     Previše preload-ova (>4-5) je kontraproduktivno — pregledač gubi prioritizaciju.
 *     Preloadati samo fontove vidljive u prvom prikazu stranice (body, nav, h1).
 */
add_action( 'wp_head', 'dreampoint_b2b_font_preloads', 2 );
function dreampoint_b2b_font_preloads(): void {
    $uri = get_template_directory_uri();

    $fonts = [
        // Dodati putanje do woff2 fontova projekta, npr:
        // '/fonts/primary-regular.woff2',
        // '/fonts/primary-semibold.woff2',
        // '/fonts/heading-bold.woff2',
    ];

    foreach ( $fonts as $font ) {
        printf(
            '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
            esc_url( $uri . $font )
        );
    }
}

// ============================================================================
// ENQUEUE — SKRIPTE I STILOVI
// ============================================================================

add_action( 'wp_enqueue_scripts', 'dreampoint_b2b_scripts' );
function dreampoint_b2b_scripts(): void {

    // --- CSS ---
    wp_enqueue_style( 'dp-style', get_stylesheet_uri(), [], _S_VERSION );
    wp_style_add_data( 'dp-style', 'rtl', 'replace' );

    // --- CSS: Page-specific styles ---
    if ( is_cart() ) {
        wp_enqueue_style( 'dp-page-cart', get_template_directory_uri() . '/css/pages/cart.css', [ 'dp-style' ], dreampoint_b2b_asset_ver( 'css/pages/cart.css' ) );
    }
    if ( is_checkout() ) {
        wp_enqueue_style( 'dp-page-checkout', get_template_directory_uri() . '/css/pages/checkout.css', [ 'dp-style' ], dreampoint_b2b_asset_ver( 'css/pages/checkout.css' ) );
    }
    if ( is_account_page() || dreampoint_b2b_is_approval_pending_page() ) {
        wp_enqueue_style( 'dp-page-myaccount', get_template_directory_uri() . '/css/pages/myaccount.css', [ 'dp-style' ], dreampoint_b2b_asset_ver( 'css/pages/myaccount.css' ) );
    }
    if ( is_wc_endpoint_url( 'order-received' ) || is_wc_endpoint_url( 'view-order' ) ) {
        wp_enqueue_style( 'dp-page-order-details', get_template_directory_uri() . '/css/pages/order-details.css', [ 'dp-style' ], dreampoint_b2b_asset_ver( 'css/pages/order-details.css' ) );
    }
    if ( is_shop() || is_product_category() || is_product_tag() || is_tax( 'product_brand' ) ) {
        wp_enqueue_style( 'dp-page-shop-archive', get_template_directory_uri() . '/css/pages/shop-archive.css', [ 'dp-style' ], dreampoint_b2b_asset_ver( 'css/pages/shop-archive.css' ) );
        // Translatable label of the active-filter chips row (CSS ::before in shop-archive.scss reads this custom property).
        wp_add_inline_style(
            'dp-page-shop-archive',
            '.products-lhs-filter{--dp-active-filters-label:' . wp_json_encode( __( 'Aktivni filteri', 'dreampoint-b2b' ), JSON_UNESCAPED_UNICODE ) . ';}'
        );
    }
    // Quick Order filter sidebar skin (E1); the page itself and its markup are owned by the dp-b2b-quick-order plugin.
    if ( is_page( 'quick-order' ) ) {
        wp_enqueue_style( 'dp-page-quick-order-filters', get_template_directory_uri() . '/css/pages/quick-order-filters.css', [ 'dp-style' ], dreampoint_b2b_asset_ver( 'css/pages/quick-order-filters.css' ) );
    }
    if ( is_product() ) {
        wp_enqueue_style( 'dp-page-shop-single', get_template_directory_uri() . '/css/pages/shop-single.css', [ 'dp-style' ], dreampoint_b2b_asset_ver( 'css/pages/shop-single.css' ) );
    }
    if ( is_page_template( 'brands.php' ) || is_tax( 'product_brand' ) ) {
        // Versioned by its own mtime: _S_VERSION only tracks style.css / theme.min.js, so a
        // brands.css rebuild alone would keep the old ?ver= and stay cached (max-age 7 days).
        $brands_css_mtime = @filemtime( get_template_directory() . '/css/pages/brands.css' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- falls back to _S_VERSION if missing
        wp_enqueue_style( 'dp-page-brands', get_template_directory_uri() . '/css/pages/brands.css', [ 'dp-style' ], $brands_css_mtime ? (string) $brands_css_mtime : _S_VERSION );
    }
    if ( is_page_template( 'faq.php' ) ) {
        wp_enqueue_style( 'dp-page-faq', get_template_directory_uri() . '/css/pages/faq.css', [ 'dp-style' ], dreampoint_b2b_asset_ver( 'css/pages/faq.css' ) );
    }

    // --- JS: Core ---
    wp_enqueue_script( 'jquery' );

    // Passive touch event override — dozvoljava preventDefault() u swipe handlers
    // (npr. Slick Carousel). passive: false je namerno — passive: true bi pokvarilo
    // swipe geste na touch uređajima.
    wp_add_inline_script( 'jquery', "
        jQuery.event.special.touchstart = {
            setup: function( _, ns, handle ) {
                this.addEventListener( 'touchstart', handle, { passive: false } );
            }
        };
        jQuery.event.special.touchmove = {
            setup: function( _, ns, handle ) {
                this.addEventListener( 'touchmove', handle, { passive: false } );
            }
        };
    " );

    // FancyBox — samo na stranicama gde se galerija koristi
    if ( dreampoint_b2b_needs_fancybox() ) {
        wp_enqueue_style(
            'dreampoint-b2b-fancybox',
            get_template_directory_uri() . '/css/src/fancybox.min.css',
            [],
            _S_VERSION
        );
        wp_enqueue_script(
            'dreampoint-b2b-fancybox',
            get_template_directory_uri() . '/js/fancybox.umd.js',
            [],
            _S_VERSION,
            true
        );
        wp_script_add_data( 'dreampoint-b2b-fancybox', 'strategy', 'defer' );

        wp_enqueue_script(
            'dreampoint-b2b-fancybox-init',
            get_template_directory_uri() . '/js/fancybox-init.js',
            [ 'dreampoint-b2b-fancybox' ],
            _S_VERSION,
            true
        );
        wp_script_add_data( 'dreampoint-b2b-fancybox-init', 'strategy', 'defer' );
    }

    // Glavni theme JS
    wp_enqueue_script(
        'dreampoint-b2b-scripts',
        get_template_directory_uri() . '/js/theme.min.js',
        [ 'jquery' ],
        _S_VERSION,
        true
    );
    wp_script_add_data( 'dreampoint-b2b-scripts', 'strategy', 'defer' );

    // Select2 — samo na stranicama koje koriste dropdown select elemente
    if ( dreampoint_b2b_needs_select2() ) {
        wp_enqueue_style(
            'dreampoint-b2b-select2',
            get_template_directory_uri() . '/css/src/select2.min.css',
            [],
            dreampoint_b2b_asset_ver( 'css/src/select2.min.css' )
        );
        wp_enqueue_script(
            'dreampoint-b2b-select2',
            get_template_directory_uri() . '/js/select2.min.js',
            [ 'jquery' ],
            dreampoint_b2b_asset_ver( 'js/select2.min.js' ),
            true
        );
        wp_script_add_data( 'dreampoint-b2b-select2', 'strategy', 'defer' );

        wp_enqueue_script(
            'dreampoint-b2b-select2-init',
            get_template_directory_uri() . '/js/select2-init.js',
            [ 'dreampoint-b2b-select2' ],
            dreampoint_b2b_asset_ver( 'js/select2-init.js' ),
            true
        );
        wp_script_add_data( 'dreampoint-b2b-select2-init', 'strategy', 'defer' );
    }

    // --- JS: AJAX search ---
    // nonce se prenosi u JS kao dpAjax.nonce
    wp_enqueue_script(
        'dreampoint-b2b-ajax-search',
        get_template_directory_uri() . '/js/ajax-search.js',
        [ 'jquery' ],
        dreampoint_b2b_asset_ver( 'js/ajax-search.js' ),
        true
    );
    wp_script_add_data( 'dreampoint-b2b-ajax-search', 'strategy', 'defer' );
    wp_localize_script( 'dreampoint-b2b-ajax-search', 'dpAjax', [
        'url'   => admin_url( 'admin-ajax.php' ),
        'nonce' => wp_create_nonce( 'dp_search_nonce' ),
        'error' => esc_html__( 'Greška pri pretrazi. Pokušajte ponovo.', 'dreampoint-b2b' ),
        /* translators: %s: recent search term */
        'removeRecent' => esc_html__( 'Ukloni „%s“ iz nedavnih pretraga', 'dreampoint-b2b' ),
    ] );

    // --- CSS/JS: Toastify — obaveštenja za dodavanje u korpu ---
    // Učitava se na stranicama gde korisnik može da dodaje proizvode u korpu
    if ( dreampoint_b2b_needs_toastify() ) {
        wp_enqueue_style(
            'dreampoint-b2b-toastify',
            get_template_directory_uri() . '/css/src/toastify.min.css',
            [],
            _S_VERSION
        );
        wp_enqueue_script(
            'dreampoint-b2b-toastify',
            get_template_directory_uri() . '/js/toastify.min.js',
            [],
            _S_VERSION,
            true
        );
        wp_script_add_data( 'dreampoint-b2b-toastify', 'strategy', 'defer' );
    }

    // --- JS: AJAX dodavanje u korpu ---
    // Ne učitava se na account stranicama za nelogovane korisnike (login/register)
    if ( ! is_account_page() || is_user_logged_in() ) {
        wp_enqueue_script(
            'dreampoint-b2b-ajax-add-to-cart',
            get_template_directory_uri() . '/js/ajax-add-to-cart.js',
            [ 'jquery' ],
            _S_VERSION,
            true
        );
        wp_script_add_data( 'dreampoint-b2b-ajax-add-to-cart', 'strategy', 'defer' );
        wp_localize_script( 'dreampoint-b2b-ajax-add-to-cart', 'dpAddToCart', [
            'added_to_cart' => esc_html__( 'Proizvod dodan u košaricu!', 'dreampoint-b2b' ),
            'close_label'   => esc_html__( 'Zatvori obavijest', 'dreampoint-b2b' ),
        ] );
    }

    // --- JS: Kontrola količine u korpi — samo na stranici korpe ---
    if ( is_cart() ) {
        wp_enqueue_script(
            'dreampoint-b2b-cart-quantity',
            get_template_directory_uri() . '/js/cart-quantity.js',
            [ 'jquery' ],
            _S_VERSION,
            true
        );
        wp_script_add_data( 'dreampoint-b2b-cart-quantity', 'strategy', 'defer' );
        wp_localize_script( 'dreampoint-b2b-cart-quantity', 'dpCartQty', [
            'maxQty' => esc_html__( 'Maksimalna količina:', 'dreampoint-b2b' ),
        ] );

        // E7 A: item selection + bulk removal (native update_cart with quantity 0) and counter / empty-state sync.
        wp_enqueue_script(
            'dreampoint-b2b-cart-selection',
            get_template_directory_uri() . '/js/cart-selection.js',
            [ 'jquery' ],
            dreampoint_b2b_asset_ver( 'js/cart-selection.js' ),
            true
        );
        wp_script_add_data( 'dreampoint-b2b-cart-selection', 'strategy', 'defer' );
        wp_localize_script( 'dreampoint-b2b-cart-selection', 'dpCartSelect', [
            /* translators: %d: number of selected cart lines */
            'selected' => esc_html__( 'Označeno stavki: %d', 'dreampoint-b2b' ),
        ] );

        // E7-C: sticky totals eligibility (fit check); no dependencies.
        wp_enqueue_script(
            'dreampoint-b2b-cart-sticky',
            get_template_directory_uri() . '/js/cart-sticky.js',
            [],
            dreampoint_b2b_asset_ver( 'js/cart-sticky.js' ),
            true
        );
        wp_script_add_data( 'dreampoint-b2b-cart-sticky', 'strategy', 'defer' );
    }

    // --- CSS/JS: Slick Slider ---
    if ( dreampoint_b2b_needs_slick() ) {
        wp_enqueue_style(
            'dreampoint-b2b-slick',
            get_template_directory_uri() . '/css/src/slick.min.css',
            [],
            _S_VERSION
        );
        wp_enqueue_style(
            'dreampoint-b2b-slick-theme',
            get_template_directory_uri() . '/css/vendors/slick.css',
            [ 'dreampoint-b2b-slick' ],
            _S_VERSION
        );
        wp_enqueue_script(
            'dreampoint-b2b-slick',
            get_template_directory_uri() . '/js/slick.min.js',
            [ 'jquery' ],
            _S_VERSION,
            true
        );
        wp_script_add_data( 'dreampoint-b2b-slick', 'strategy', 'defer' );

        wp_enqueue_script(
            'dreampoint-b2b-slick-init',
            get_template_directory_uri() . '/js/slick-init.js',
            [ 'dreampoint-b2b-slick' ],
            dreampoint_b2b_asset_ver( 'js/slick-init.js' ),
            true
        );
        wp_script_add_data( 'dreampoint-b2b-slick-init', 'strategy', 'defer' );
        wp_localize_script( 'dreampoint-b2b-slick-init', 'dpSlick', [
            'sliderLabel' => esc_html__( 'Slider', 'dreampoint-b2b' ),
        ] );
    }

    // --- JS: Storefront no-results (CAT-05) — filter state toggles; isti uslov kao WPF plugin ---
    if ( is_shop() || is_product_taxonomy() || is_search() ) {
        wp_enqueue_script(
            'dreampoint-b2b-no-results',
            get_template_directory_uri() . '/js/no-results.js',
            [],
            dreampoint_b2b_asset_ver( 'js/no-results.js' ),
            true
        );
        wp_script_add_data( 'dreampoint-b2b-no-results', 'strategy', 'defer' );
    }

    // --- JS: Mobilni filteri — isti uslov kao WPF plugin (shop, taksonomije, pretraga) ---
    if ( is_shop() || is_product_taxonomy() || is_search() ) {
        wp_enqueue_script(
            'dreampoint-b2b-mobile-product-filters',
            get_template_directory_uri() . '/js/mobile-product-filters.js',
            [ 'jquery' ],
            _S_VERSION,
            true
        );
        wp_script_add_data( 'dreampoint-b2b-mobile-product-filters', 'strategy', 'defer' );

        // WBW getFilterParam JSON.parse fix (active filter chip x); same cause as ADR-015, archives only (Quick Order ships its own).
        wp_enqueue_script(
            'dreampoint-b2b-wbw-filter-param-fix',
            get_template_directory_uri() . '/js/wbw-filter-param-fix.js',
            [ 'jquery' ],
            dreampoint_b2b_asset_ver( 'js/wbw-filter-param-fix.js' ),
            true
        );
        wp_script_add_data( 'dreampoint-b2b-wbw-filter-param-fix', 'strategy', 'defer' );

        // Count on WBW's native Show More control ("Prikazi vise (N)"); labels come from WBW's translated strings.
        wp_enqueue_script(
            'dreampoint-b2b-wbw-show-more-count',
            get_template_directory_uri() . '/js/wbw-show-more-count.js',
            [],
            dreampoint_b2b_asset_ver( 'js/wbw-show-more-count.js' ),
            true
        );
        wp_script_add_data( 'dreampoint-b2b-wbw-show-more-count', 'strategy', 'defer' );
    }

    // Quick Order filter sidebar (E1): the same Show More count script, rooted at `.dp-qo-filter-area` (see the script),
    // and the Shop/Brands mobile filter panel script (the plugin template uses the same class contract).
    if ( is_page( 'quick-order' ) ) {
        wp_enqueue_script(
            'dreampoint-b2b-mobile-product-filters',
            get_template_directory_uri() . '/js/mobile-product-filters.js',
            [ 'jquery' ],
            dreampoint_b2b_asset_ver( 'js/mobile-product-filters.js' ),
            true
        );
        wp_script_add_data( 'dreampoint-b2b-mobile-product-filters', 'strategy', 'defer' );

        wp_enqueue_script(
            'dreampoint-b2b-wbw-show-more-count',
            get_template_directory_uri() . '/js/wbw-show-more-count.js',
            [],
            dreampoint_b2b_asset_ver( 'js/wbw-show-more-count.js' ),
            true
        );
        wp_script_add_data( 'dreampoint-b2b-wbw-show-more-count', 'strategy', 'defer' );
    }

    // --- JS: B2B registracija — višekorački obrazac, samo za nelogirane na account stranicama ---
    if ( is_account_page() && ! is_user_logged_in() ) {
        wp_enqueue_script(
            'dreampoint-b2b-b2b-registration',
            get_template_directory_uri() . '/js/b2b-registration.js',
            [ 'jquery' ],
            _S_VERSION,
            true
        );
        wp_script_add_data( 'dreampoint-b2b-b2b-registration', 'strategy', 'defer' );
        wp_localize_script( 'dreampoint-b2b-b2b-registration', 'dpB2bRegister', [
            'invalidEmail'    => esc_html__( 'Molimo unesite ispravnu e-mail adresu.', 'dreampoint-b2b' ),
            'postcodeShort'   => esc_html__( 'Poštanski broj mora sadržati točno 5 cifara.', 'dreampoint-b2b' ),
            'postcodePattern' => esc_html__( 'Poštanski broj mora biti 5 cifara (samo brojevi).', 'dreampoint-b2b' ),
            'requiredFields'  => esc_html__( 'Molimo vas da ispravno ispunite sva obavezna polja.', 'dreampoint-b2b' ),
        ] );
    }

    // --- JS: Navigacija naloga — samo na my account stranicama za ulogovane korisnike ---
    if ( is_account_page() && is_user_logged_in() ) {
        wp_enqueue_script(
            'dreampoint-b2b-account-navigation',
            get_template_directory_uri() . '/js/account-navigation.js',
            [ 'jquery' ],
            dreampoint_b2b_asset_ver( 'js/account-navigation.js' ),
            true
        );
        wp_script_add_data( 'dreampoint-b2b-account-navigation', 'strategy', 'defer' );
    }

    // --- JS: Navigacija segmenata na stranici Brands — samo na brands.php template-u ---
    if ( is_page_template( 'brands.php' ) ) {
        wp_enqueue_script(
            'dreampoint-b2b-brands-navigation',
            get_template_directory_uri() . '/js/brands-navigation.js',
            [],
            dreampoint_b2b_asset_ver( 'js/brands-navigation.js' ),
            true
        );
        wp_script_add_data( 'dreampoint-b2b-brands-navigation', 'strategy', 'defer' );
    }

    // --- JS: FAQ accordion — samo na faq.php template-u (vanilla, bez jQuery) ---
    if ( is_page_template( 'faq.php' ) ) {
        wp_enqueue_script(
            'dreampoint-b2b-faq',
            get_template_directory_uri() . '/js/faq.js',
            [],
            dreampoint_b2b_asset_ver( 'js/faq.js' ),
            true
        );
        wp_script_add_data( 'dreampoint-b2b-faq', 'strategy', 'defer' );
    }

    // --- JS: Stranica proizvoda ---
    if ( is_product() ) {
        wp_enqueue_script(
            'dreampoint-b2b-product-single',
            get_template_directory_uri() . '/js/product-single.js',
            [ 'jquery' ],
            dreampoint_b2b_asset_ver( 'js/product-single.js' ),
            true
        );
        wp_script_add_data( 'dreampoint-b2b-product-single', 'strategy', 'defer' );
        wp_localize_script( 'dreampoint-b2b-product-single', 'dpProductSingle', [
            'maxQty' => esc_html__( 'Maksimalna količina:', 'dreampoint-b2b' ),
        ] );

        // Prikaz dostupnosti varijacija — prikazuje in/out stock poruku pri odabiru varijacije
        wp_enqueue_script(
            'dreampoint-b2b-variation-stock',
            get_template_directory_uri() . '/js/variation-stock.js',
            [ 'jquery' ],
            dreampoint_b2b_asset_ver( 'js/variation-stock.js' ),
            true
        );
        wp_script_add_data( 'dreampoint-b2b-variation-stock', 'strategy', 'defer' );
        wp_localize_script( 'dreampoint-b2b-variation-stock', 'stockText', [
            'inStock'  => esc_html__( 'Proizvod na stanju', 'dreampoint-b2b' ),
            'outStock' => esc_html__( 'Proizvod nije na stanju', 'dreampoint-b2b' ),
        ] );

        // WooCommerce tabovi → select dropdown na mobilnim uređajima (< 767px)
        wp_enqueue_script(
            'dreampoint-b2b-tabs-dropdown',
            get_template_directory_uri() . '/js/tabs-dropdown.js',
            [ 'jquery', 'dreampoint-b2b-select2' ],
            dreampoint_b2b_asset_ver( 'js/tabs-dropdown.js' ),
            true
        );
        wp_script_add_data( 'dreampoint-b2b-tabs-dropdown', 'strategy', 'defer' );
    }

    // Komentari
    if ( is_singular() && comments_open() && get_option( 'thread_comments' ) ) {
        wp_enqueue_script( 'comment-reply' );
    }
}

/**
 * Image size for a product card: the uncropped `card-loop` derivative when it exists for the attachment,
 * otherwise the legacy hard-cropped `product-loop` (not-yet-regenerated or too-small originals stay safe).
 */
function dreampoint_b2b_card_image_size( int $attachment_id ): string {
    if ( $attachment_id > 0 ) {
        $meta = wp_get_attachment_metadata( $attachment_id );
        if ( ! empty( $meta['sizes']['card-loop'] ) ) {
            return 'card-loop';
        }
    }
    return 'product-loop';
}

/**
 * LCP optimizacija — fetchpriority="high" + loading="eager" za prvih 4 slike proizvoda
 * na shop/category/brand stranicama (iznad preloma stranice).
 *
 * Pregledač po podrazumevanoj vrednosti lazy-loada sve slike — ovo eksplicitno označava prvih 4
 * kao prioritetne, što direktno poboljšava LCP rezultat.
 * static $count osigurava da se brojač ne resetuje između poziva u istom zahtevu.
 *
 * Primenjuje se samo na 'product-loop' veličinu — ostale slike (npr. baneri)
 * imaju sopstvenu logiku prioriteta.
 */
add_filter( 'wp_get_attachment_image_attributes', function ( array $attr, WP_Post $attachment, $size ): array {
    if ( $size !== 'product-loop' && $size !== 'card-loop' ) return $attr;
    if ( ! is_shop() && ! is_product_category() && ! is_tax( 'product_brand' ) ) return $attr;

    static $count = 0;
    $count++;

    if ( $count <= 4 ) {
        $attr['fetchpriority'] = 'high';
        $attr['loading']       = 'eager';
        // WordPress prefixes `sizes` with "auto," for lazy images; `auto` is invalid for eager ones and the browser
        // would fall back to 100vw (picking the largest candidate). Scoped to the card image sizes handled here.
        if ( ! empty( $attr['sizes'] ) ) {
            $attr['sizes'] = preg_replace( '/^auto,\s*/', '', $attr['sizes'] );
        }
    }

    return $attr;
}, 10, 3 );

// ============================================================================
// WOOCOMMERCE — QUERY OPTIMIZACIJA
// ============================================================================

/**
 * Optimizuje WooCommerce upit na shop/archive stranicama.
 *
 * update_post_meta_cache i update_post_term_cache su uključeni po podrazumevanoj vrednosti i
 * izvršavaju dodatne JOIN upite za svaki post u petlji.
 * Na shop stranicama gde ne koristimo prilagođeni meta u glavnom upitu, možemo
 * ih isključiti — WC objekti proizvoda učitavaju meta po potrebi interno.
 *
 * ⚠️  Revertovati ako koristite prilagođene meta query filtere u glavnom WP upitu
 *     ili ako primetite da atributi/kategorije proizvoda nedostaju.
 */
add_action( 'pre_get_posts', 'dreampoint_b2b_optimize_product_query' );
function dreampoint_b2b_optimize_product_query( WP_Query $query ): void {
    if ( ! is_admin() && $query->is_main_query() && ( is_shop() || is_product_category() || is_product_tag() ) ) {
        $query->set( 'update_post_meta_cache', false );
        $query->set( 'update_post_term_cache', false );
    }
}

// ============================================================================
// SELECT2 ADMIN BAR FIX
// ============================================================================

/**
 * Select2 padajući meni se pozicionira ispod admin bara na WooCommerce stranicama.
 * Inline CSS je opravdan — vezan je za dinamičan WP admin bar (32px/46px).
 */
add_action( 'wp_head', 'dreampoint_b2b_select2_admin_bar_fix' );
function dreampoint_b2b_select2_admin_bar_fix(): void {
    // contact.php: CF7 select sa Select2 (isti ofset panela kao na WooCommerce stranicama)
    if ( ! is_woocommerce() && ! is_cart() && ! is_checkout() && ! is_account_page() && ! is_page_template( 'contact.php' ) && ! is_page( 'quick-order' ) ) return; // quick-order: E1 sort Select2 panel, same offset
    if ( ! is_admin_bar_showing() ) return;

    $type_attr = current_theme_supports( 'html5', 'style' ) ? '' : ' type="text/css"';
    ?>
    <style<?php echo $type_attr; ?> media="screen">
        div#wpadminbar ~ span.select2-container,
        body.admin-bar > span.select2-container {
            padding-top: 32px;
        }
        .woocommerce-edit-account > span.select2-container,
        .woocommerce-edit-address > span.select2-container,
        .woocommerce-cart > span.select2-container,
        .woocommerce-checkout > span.select2-container {
            padding-top: 0 !important;
        }
        @media screen and (max-width: 782px) {
            div#wpadminbar ~ span.select2-container,
            body.admin-bar > span.select2-container {
                padding-top: 46px;
            }
            .woocommerce-cart > span.select2-container,
            .woocommerce-edit-address > span.select2-container {
                padding-top: 0 !important;
            }
        }
    </style>
    <?php
}

// ============================================================================
// WOOCOMMERCE — PRODUCT RIBBON
// ============================================================================

/**
 * Prikazuje oznaku proizvoda (ribbon) po prioritetu:
 *   1. Nema na zalihi (bez oznake; badge "Nema na stanju" prikazuje kartica)
 *   2. Popust (prikazuje % iznos)
 *   3. Izdvojeno
 *   4. Novo (unutar 10 dana)
 *
 * Upotreba: add_action('woocommerce_before_shop_loop_item_title', 'display_new_product_ribbon_and_discount', 5)
 * ili direktno u template-u.
 */
function display_new_product_ribbon_and_discount(): void {
    global $product;

    if ( ! $product instanceof WC_Product ) return;

    // 1. Nema na lageru: no tag (the card shows the OOS stock badge instead); the early return keeps promo tags suppressed
    if ( ! $product->is_in_stock() ) {
        return;
    }

    // 2. Popust
    if ( $product->is_on_sale() ) {
        $regular = $product->is_type( 'variable' )
            ? (float) $product->get_variation_regular_price( 'max' )
            : (float) $product->get_regular_price();

        $sale = $product->is_type( 'variable' )
            ? (float) $product->get_variation_sale_price( 'min' )
            : (float) $product->get_sale_price();

        if ( $regular > 0 && $sale >= 0 ) {
            $discount = (int) round( ( ( $regular - $sale ) / $regular ) * 100 );
            printf( '<span class="tag tag--discount">-%d%%</span>', $discount );
        }
        return;
    }

    // 3. Izdvojeno
    if ( $product->is_featured() ) {
        echo '<span class="tag tag--featured">' . esc_html__( 'Izdvojeno', 'dreampoint-b2b' ) . '</span>';
        return;
    }

    // 4. Novo (unutar 10 dana)
    $created = $product->get_date_created();
    if ( $created ) {
        $days_old = ( time() - $created->getTimestamp() ) / DAY_IN_SECONDS;
        if ( $days_old <= 10 ) {
            echo '<span class="tag tag--new">' . esc_html__( 'Novo', 'dreampoint-b2b' ) . '</span>';
        }
    }
}

add_filter( 'the_content', function( string $content ): string {
    if ( is_checkout() && has_block( 'woocommerce/checkout' ) ) {
        $content = '<div class="container custom-form">' . $content . '</div>';
    }
    return $content;
} );

/**
 * Enqueue i lokalizacija B2B checkout info skripte.
 * Prikazuje readonly podatke tvrtke koje korisnik ne može mijenjati na checkout-u.
 * Labeli se lokalizuju ovdje kako bi bili prevodivi via .po/.mo fajlove.
 */
add_action( 'wp_enqueue_scripts', function(): void {
    if ( ! is_checkout() ) {
        return;
    }

    $user_id = get_current_user_id();

    wp_enqueue_script(
        'dreampoint-b2b-checkout-info',
        get_template_directory_uri() . '/js/checkout-b2b-info.js',
        [],
        dreampoint_b2b_asset_ver( 'js/checkout-b2b-info.js' ),
        true
    );
    wp_script_add_data( 'dreampoint-b2b-checkout-info', 'strategy', 'defer' );

    wp_localize_script(
        'dreampoint-b2b-checkout-info',
        'dpCheckoutB2B',
        [
            'billing_company' => esc_html( get_user_meta( $user_id, 'billing_company', true ) ),
            'company_oib'     => esc_html( get_user_meta( $user_id, 'billing_oib', true ) ),
            'phone'           => esc_html( get_user_meta( $user_id, 'billing_phone', true ) ),
            'billing_address' => esc_html( get_user_meta( $user_id, 'billing_address_1', true ) ),
            'postcode'        => esc_html( get_user_meta( $user_id, 'billing_postcode', true ) ),
            'city'            => esc_html( get_user_meta( $user_id, 'billing_city', true ) ),
            'country'         => esc_html(
                WC()->countries->get_countries()[ get_user_meta( $user_id, 'billing_country', true ) ] ?? ''
            ),
            // Contact person = WooCommerce billing first + last name (owner decision 2026-11-25). Empty when
            // both are empty: no fallback to the account display name. Billing e-mail has no account-e-mail fallback.
            'contact_person'  => esc_html(
                trim(
                    trim( (string) get_user_meta( $user_id, 'billing_first_name', true ) ) . ' ' .
                    trim( (string) get_user_meta( $user_id, 'billing_last_name', true ) )
                )
            ),
            'email'           => esc_html( (string) get_user_meta( $user_id, 'billing_email', true ) ),
            'lock_icon'       => esc_url( get_template_directory_uri() . '/img/ico/lock.svg' ),
            'label_company_section' => esc_html__( 'Podaci tvrtke', 'dreampoint-b2b' ),
            'label_company_name'    => esc_html__( 'Naziv tvrtke', 'dreampoint-b2b' ),
            'label_oib'             => esc_html__( 'OIB', 'dreampoint-b2b' ),
            'label_contact_person'  => esc_html__( 'Kontakt osoba', 'dreampoint-b2b' ),
            'label_phone'           => esc_html__( 'Telefon', 'dreampoint-b2b' ),
            'label_email'           => esc_html__( 'E-mail', 'dreampoint-b2b' ),
            'label_summary_items'   => esc_html__( 'Pregled proizvoda', 'dreampoint-b2b' ),
            'label_proceed'         => esc_html__( 'Kreni na narudžbu', 'dreampoint-b2b' ),
            'label_address'         => esc_html__( 'Adresa', 'dreampoint-b2b' ),
            // Company name, OIB and billing address are the protected ERP master data; phone / e-mail / contact person are not.
            'note_erp'              => esc_html__( 'Naziv tvrtke, OIB i adresa naplate preuzimaju se iz ERP sistema. Za izmjene kontaktirajte svog prodajnog predstavnika ili korisničku podršku.', 'dreampoint-b2b' ),
        ]
    );
} );

// ============================================================================
// SHORTCODE — COMPANY FEATURES
// ============================================================================

/**
 * Prikazuje prednosti kompanije iz ACF opcija.
 * Upotreba: [company_features]
 */
add_shortcode( 'company_features', 'dreampoint_b2b_company_features_shortcode' );
function dreampoint_b2b_company_features_shortcode(): string {
    $features_items = get_field( 'features_items', 'option' );

    if ( empty( $features_items ) || ! is_array( $features_items ) ) return '';

    ob_start();
    ?>
    <div class="features block">
        <div class="container">
            <div class="features-content">
                <?php foreach ( $features_items as $item ) :
                    $item_title       = $item['title'] ?? '';
                    $item_description = $item['text']  ?? '';
                    $item_image       = $item['image']  ?? null;

                    if ( empty( $item_title ) && empty( $item_description ) ) continue;
                ?>
                    <div class="item">
                        <?php if ( ! empty( $item_image['url'] ) ) : ?>
                            <div class="features-icon">
                                <img
                                    src="<?php echo esc_url( $item_image['url'] ); ?>"
                                    alt="<?php echo esc_attr( $item_image['alt'] ?: $item_title ?: __( 'Ikonica', 'dreampoint-b2b' ) ); ?>"
                                    width="<?php echo isset( $item_image['width'] )  ? absint( $item_image['width'] )  : ''; ?>"
                                    height="<?php echo isset( $item_image['height'] ) ? absint( $item_image['height'] ) : ''; ?>"
                                    loading="lazy"
                                >
                            </div>
                        <?php endif; ?>
                        <div class="features-text">
                            <?php if ( ! empty( $item_title ) ) : ?>
                                <div class="features-title"><?php echo esc_html( $item_title ); ?></div>
                            <?php endif; ?>
                            <?php if ( ! empty( $item_description ) ) : ?>
                                <p><?php echo esc_html( $item_description ); ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

// ============================================================================
// SHORTCODE — CONTACT INFO
// ============================================================================

/**
 * Prikazuje kontakt informacije (naslov, tekst, dugme, komercijalist, radno vrijeme,
 * telefon, email) iz ACF opcija (Theme Settings).
 * Upotreba: [contact_info]
 */
/**
 * Canonical Contact page: a published page that uses the `contact.php` template. Preference: the page with the
 * slug `kontakt` (the Croatian one), otherwise the lowest ID. Overridable via `dreampoint_b2b_contact_page_id`.
 */
function dreampoint_b2b_get_contact_page_id(): int {
    $ids = get_posts( [
        'post_type'      => 'page',
        'post_status'    => 'publish',
        'meta_key'       => '_wp_page_template', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        'meta_value'     => 'contact.php',       // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        'orderby'        => 'ID',
        'order'          => 'ASC',
        'posts_per_page' => 10,
        'fields'         => 'ids',
        'no_found_rows'  => true,
    ] );
    $page_id = $ids ? (int) $ids[0] : 0;
    foreach ( $ids as $id ) {
        if ( 'kontakt' === get_post_field( 'post_name', $id ) ) {
            $page_id = (int) $id;
            break;
        }
    }
    return (int) apply_filters( 'dreampoint_b2b_contact_page_id', $page_id );
}

/**
 * Destination of the Contact Info button: the form anchor on the current page when it already renders the contact
 * form (contact.php template), otherwise the canonical Contact page + the same anchor. The anchor id lives in
 * blocks/templates/contact-form.php. Returns '' when no Contact page exists.
 */
function dreampoint_b2b_contact_form_url(): string {
    $anchor = '#contact-form';
    if ( is_page_template( 'contact.php' ) ) {
        return $anchor;
    }
    $page_id = dreampoint_b2b_get_contact_page_id();
    $url     = $page_id ? get_permalink( $page_id ) : '';
    return $url ? $url . $anchor : '';
}

add_shortcode( 'contact_info', 'dreampoint_b2b_contact_info_shortcode' );
function dreampoint_b2b_contact_info_shortcode(): string {
    $company_phone   = get_field( 'company_phone', 'option' );
    $company_email   = get_field( 'company_email', 'option' );
    $company_timings = get_field( 'company_timings', 'option' );
    $contact_title   = get_field( 'contact_info_title', 'option' );
    $contact_text    = get_field( 'contact_info_text', 'option' );
    $contact_button  = get_field( 'contact_info_button', 'option' );

    // Representative of the logged-in partner (existing selection logic, unchanged).
    $current_user_id = get_current_user_id();
    ob_start();
    display_commercialist_contact_info( $current_user_id );
    $commercialist_output = ob_get_clean();

    // Figma CON-01 (Contact page) uses a two-column variant without the intro (title + text); the homepage card
    // keeps the three-column layout. Caption and photo are shared by both.
    $is_page    = is_page_template( 'contact.php' );
    $photo_html = trim( $commercialist_output ) ? dreampoint_b2b_get_commercialist_photo_html( $current_user_id ) : '';

    // ACF Text field: the label only; the destination is resolved from context.
    $contact_label = is_string( $contact_button ) ? trim( $contact_button ) : '';
    $contact_url   = dreampoint_b2b_contact_form_url();
    $button_html   = '';
    if ( '' !== $contact_label && '' !== $contact_url ) {
        $button_html = '<a class="button button--outline button--sm" href="' . esc_url( $contact_url ) . '">' . esc_html( $contact_label ) . '</a>';
    }

    ob_start();
    ?>
    <div class="contact-info block">
        <div class="container">
            <div class="contact-content<?php echo $is_page ? ' contact-content--page' : ''; ?><?php echo '' !== $photo_html ? ' contact-content--has-photo' : ''; ?>">
                <p class="contact-card-label"><?php esc_html_e( 'Vaš prodajni predstavnik', 'dreampoint-b2b' ); ?></p>
                <?php if ( '' !== $photo_html ) : ?>
                    <div class="commercialist-photo"><?php echo $photo_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image() output ?></div>
                <?php endif; ?>
                <div class="commercialist">
                    <?php if ( ! $is_page ) : ?>
                        <?php if ( $contact_title ) : ?>
                            <h2><?php echo esc_html( $contact_title ); ?></h2>
                        <?php endif; ?>
                        <?php if ( $contact_text ) : ?>
                            <p><?php echo wp_kses_post( $contact_text ); ?></p>
                        <?php endif; ?>
                        <?php echo $button_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above ?>
                    <?php endif; ?>
                    <div class="commercialist-contact">
                    <?php
                        // Provjeri da li je prikazan kontakt komercijaliste.
                        if ( trim( $commercialist_output ) ) {
                            // Prikaži kontakt komercijaliste.
                            echo $commercialist_output;
                        } else {
                            // Fallback na opće kontakt podatke ako komercijalist nije dodijeljen.
                            ?>
                            <p><?php esc_html_e( 'Partner nema dodijeljenog komercijalistu', 'dreampoint-b2b' ); ?></p>
                            <?php
                        }
                    ?>
                    </div>
                    <!-- /.commercialist-contact -->
                    <?php if ( $is_page ) : ?>
                        <?php echo $button_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above ?>
                    <?php endif; ?>
                </div>
                <!-- /.commercialist -->
                <div class="contact-details">
                    <div class="item">
                        <p><strong><?php esc_html_e( 'Radno vrijeme', 'dreampoint-b2b' ); ?></strong></p>
                        <p><?php echo wp_kses_post( $company_timings ); ?></p>
                    </div>
                    <div class="item">
                        <p><strong><?php esc_html_e( 'Podrška kupcima', 'dreampoint-b2b' ); ?></strong></p>
                        <p><a href="tel:<?php echo esc_attr( $company_phone ); ?>"><?php echo esc_html( $company_phone ); ?></a></p>
                        <p><a href="mailto:<?php echo esc_attr( $company_email ); ?>"><?php echo esc_html( $company_email ); ?></a></p>
                    </div>
                </div>
                <!-- /.contact-details -->
            </div>
            <!-- /.contact-content -->
        </div>
    </div>
    <?php
    return ob_get_clean();
}
