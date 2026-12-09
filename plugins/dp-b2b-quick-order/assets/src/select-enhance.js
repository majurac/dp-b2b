'use strict';

/**
 * Select2 presentation layer for the variation selects (progressive enhancement, Phase C.2).
 *
 * The native `<select class="dp-qo-sel__select">` elements stay the authoritative controls: product-list.js reads
 * and writes their value / disabled state, and RowController locks them. Select2 (the theme's 4.1.0-rc.0, handle
 * `dreampoint-b2b-select2`, already loaded on this page) only renders them. No business logic lives here.
 *
 * When jQuery or Select2 is missing (script absent or failed) every function is a no-op and the native selects keep
 * working unchanged.
 */

const SELECT = '.dp-qo-sel__select';

/** jQuery with the Select2 plugin, or null when the enhancement is unavailable. */
function jq() {
    const $ = globalThis.jQuery;
    return $ && $.fn && $.fn.select2 ? $ : null;
}

/** Label click while Select2 is active: no native-select activation; focus the Select2 control (never opens the list). */
function onLabelClick(e) {
    e.preventDefault();
    if (!e.target.closest('.select2-container')) e.currentTarget.querySelector('.select2-selection')?.focus();
}

/** Enhance every not-yet-enhanced variation select under `root` (must be attached to the document). */
export function enhanceSelects(root) {
    const $ = jq();
    if (!$ || !root || !root.isConnected) return;
    root.querySelectorAll(SELECT).forEach(select => {
        if ($(select).data('select2')) return;
        $(select).select2({
            minimumResultsForSearch: -1, // 1-2 short option lists: no search box
            width:                   '100%',
            dropdownAutoWidth:       false,
            theme:                   'default',
            dropdownCssClass:        'dp-qo-sel-dropdown', // the panel is appended to <body>, outside .dp-quick-order
        });
        // The select sits inside its <label>: a click anywhere on the label (its text included) is forwarded to the
        // hidden native select, which opens the browser's native list and moves focus off Select2. Cancel that default
        // and focus the visible combobox instead (Select2 opens on mousedown, so a click on its box loses nothing).
        select.closest('label')?.addEventListener('click', onLabelClick); // same function reference: never registered twice
        // Select2 names its combobox only by the selected text; keep the native control's name ("<product>: <attribute>")
        // and expose the selected value as the description instead.
        const selection = select.nextElementSibling?.querySelector('.select2-selection');
        const name      = select.getAttribute('aria-label');
        if (selection && name) {
            const rendered = selection.getAttribute('aria-labelledby');
            selection.setAttribute('aria-label', name);
            selection.removeAttribute('aria-labelledby');
            if (rendered) selection.setAttribute('aria-describedby', rendered);
        }
    });
}

/** Re-read value / disabled option / disabled state of the native select(s) after a programmatic change. */
export function refreshSelects(target) {
    const $ = jq();
    if (!$ || !target) return;
    const list = target instanceof Element && target.matches(SELECT) ? [target] : target.querySelectorAll(SELECT);
    list.forEach(select => {
        if (!$(select).data('select2')) return;
        $(select).trigger('change.select2'); // namespaced: Select2 only, no business change
        // Select2 rewrites the value's tooltip on every update: keep the native control's (locked-row explanation).
        const rendered = select.nextElementSibling?.querySelector('.select2-selection__rendered');
        if (rendered && select.title) rendered.title = select.title;
    });
}

/** Destroy the instances under `root` BEFORE their DOM is removed or replaced (no stale instance / open panel). */
export function destroySelects(root) {
    const $ = jq();
    if (!$ || !root) return;
    root.querySelectorAll(SELECT).forEach(select => {
        if (!$(select).data('select2')) return;
        select.closest('label')?.removeEventListener('click', onLabelClick); // native label behaviour is restored
        $(select).select2('destroy');
    });
}

/**
 * Select2 reports a user pick only as a jQuery `change` (no DOM event), but Quick Order listens with
 * addEventListener. Re-dispatch exactly that one event natively. jQuery-triggered events carry no `originalEvent`,
 * so the re-dispatched native event (which has one) is never bridged twice.
 */
export function bridgeSelectChange(container) {
    const $ = jq();
    if (!$ || !container) return;
    $(container).on('change', SELECT, e => {
        if (e.originalEvent) return;
        e.target.dispatchEvent(new Event('change', { bubbles: true }));
    });
}
