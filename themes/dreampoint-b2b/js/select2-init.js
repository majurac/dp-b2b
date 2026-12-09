( function ( $ ) {

    // =========================================================================
    // SELECT2 INICIJALIZACIJA
    // =========================================================================

    const variationOptions = {
        minimumResultsForSearch: 5, // Prikaži pretragu ako ima više od 5 opcija
    };

    /**
     * Inicijalizuje Select2 na zadatom selektoru.
     * Preskače elemente koji su već inicijalizovani.
     *
     * @param {string} selector      - jQuery selektor
     * @param {object} customOptions - Opcione prilagođene Select2 opcije
     */
    function initSelect2( selector, customOptions = {} ) {
        const $elements = $( selector );

        // Select2 library unavailable (blocked / failed to load): keep the native selects as they are.
        if ( ! $elements.length || typeof $.fn.select2 !== 'function' ) return;

        const defaultOptions = {
            dropdownAutoWidth:        true,
            width:                    'auto',
            minimumResultsForSearch:  -1,       // Sakrij polje za pretragu
            theme:                    'default',
        };

        const options = $.extend( {}, defaultOptions, customOptions );

        $elements.each( function () {
            const $select = $( this );

            // Preskoči ako je već inicijalizovan
            if ( $select.hasClass( 'select2-hidden-accessible' ) ) return;

            $select.select2( options );
        } );
    }

    // =========================================================================
    // LABEL CLICK ON ENHANCED SELECTS (theme Select2 and WooCommerce SelectWoo)
    // =========================================================================

    // A <label> forwards its click to the labelled control. For a select that Select2/SelectWoo has hidden
    // (.select2-hidden-accessible) that means a focus + click on the 1x1 native select, which makes the browser open its
    // own native list instead of the enhanced one. One delegated listener covers every page, statically rendered or
    // dynamically replaced fields (WooCommerce address/checkout updates), and both libraries; it is registered once.
    // Only labels whose control is a currently enhanced, enabled select are affected: destroyed/unenhanced selects keep
    // native behaviour, and handlers that already cancelled the click (Quick Order's own label handler) are not repeated.
    document.addEventListener( 'click', function ( event ) {
        if ( event.defaultPrevented ) return;

        const label  = event.target.closest( 'label' );
        const select = label && label.control;

        if ( ! select || select.tagName !== 'SELECT' || select.disabled || ! select.classList.contains( 'select2-hidden-accessible' ) ) return;

        event.preventDefault(); // no activation of the native select
        if ( ! event.target.closest( '.select2-container' ) ) {
            // Focus the visible combobox; it never opens the list (Select2 opens on mousedown / Enter / Space).
            const selection = select.parentElement.querySelector( '.select2-selection' );
            if ( selection ) selection.focus();
        }
    } );

    // =========================================================================
    // INICIJALIZACIJA INSTANCI
    // =========================================================================

    initSelect2( '.form-group select' );
    initSelect2( '.sort-area select' );
    // Quick Order results toolbar (E1): WBW's native Sort By select (#wpfSortProducts, filter view 2). The original select
    // keeps its id/options and WBW's change handler; Select2 only wraps it and fires the same jQuery `change` on pick.
    initSelect2( '.dp-qo-sort select' );

    // Quick Order sort lifecycle. Filtering through the WBW filter 3 view resets this select (view 2) to its first option
    // without a `change` event and drops `orderby` from the URL, while ProductList keeps the last chosen sort. Remember the
    // user's pick (`select2:select` fires only for real picks) and restore it after each WBW AJAX update; only the value
    // and the Select2 display are synced, no `change` is triggered, so WBW does not run another request.
    const $qoSort = $( '.dp-qo-sort select' );
    if ( $qoSort.length ) {
        // Initial state must match ProductList (`#orderBy` defaults to `title` asc, and a valid `orderby` URL param wins; see
        // product-list.js #applyOrderbyParam). WBW renders its first option (`price`) when there is no param, so the control
        // would show "Cijena: niza prema visoj" over a title-sorted list. Only value + Select2 display are set, no `change`.
        const urlSort = new URLSearchParams( window.location.search ).get( 'orderby' );
        const hasOption = ( value ) => $qoSort.find( 'option' ).toArray().some( ( o ) => o.value === value );
        let chosenSort = urlSort && hasOption( urlSort ) ? urlSort : ( hasOption( 'title' ) ? 'title' : $qoSort.val() );
        if ( $qoSort.val() !== chosenSort ) {
            $qoSort.val( chosenSort ).trigger( 'change.select2' );
        }
        $qoSort.on( 'select2:select', function () {
            chosenSort = $qoSort.val();
        } );
        document.addEventListener( 'wpfAjaxSuccess', function () {
            if ( $qoSort.val() !== chosenSort ) {
                $qoSort.val( chosenSort );
            }
            $qoSort.trigger( 'change.select2' );
        } );
    }
    initSelect2( '.variations select', variationOptions );

    // Contact Form 7 selects (Contact page). They sit in .wpcf7-form-control-wrap, not in
    // .form-group, so the generic selector above never matched them. Full width; the empty first
    // option ("Odaberi") becomes the Select2 placeholder. Field name/values stay on the native select.
    $( '.wpcf7 select.wpcf7-select' ).each( function () {
        const $select = $( this );
        const placeholder = $select.find( 'option[value=""]' ).first().text();

        initSelect2( $select, {
            width:            '100%',
            dropdownAutoWidth: false,
            placeholder:      placeholder || undefined,
        } );
    } );

    // CF7 resets the form natively after a successful send; make Select2 re-read the select value.
    document.addEventListener( 'wpcf7reset', function ( event ) {
        $( event.target ).find( 'select.select2-hidden-accessible' ).trigger( 'change.select2' );
    } );

    // WooCommerce (add-to-cart-variation.js, onUpdateAttributes) pri svakoj promeni
    // atributa iznova gradi <option> elemente svakog variation selecta i vraća
    // trenutnu vrednost običnim .val() bez 'change' eventa. Select2 se ne obaveštava
    // o zameni DOM-a, pa njegova lista zadržava zastarelo "selected" stanje i
    // prethodno izabrana opcija (A→B→A) ostaje ne-izabrativa. Ponovna inicijalizacija
    // nakon što WooCommerce završi rebuild resinhronizuje Select2 sa stvarnim stanjem.
    $( document ).on( 'woocommerce_update_variation_values', '.variations_form', function () {
        $( this ).find( '.variations select' ).each( function () {
            const $select = $( this );

            if ( $select.data( 'select2' ) ) {
                $select.select2( 'destroy' );
            }
        } );

        initSelect2( $( this ).find( '.variations select' ), variationOptions );
    } );

} )( jQuery );
