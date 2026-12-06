'use strict';

/**
 * A5 Package B4: keep the sticky Quick Order footer above the fixed GDPR cookie bar (Moove).
 *
 * The bar is fixed to the viewport bottom and is not part of the page flow, so the sticky footer
 * (`bottom: 16px`) ends up underneath it. This publishes the bar's CURRENT visible height as the
 * CSS custom property `--dp-qo-cookie-offset` on <html>; the footer adds it to its `bottom`.
 * Consent is never touched (read-only observation). Idempotent: a second call is a no-op.
 *
 *  - one ResizeObserver (bar height changes: viewport resize, text wrap, font load);
 *  - one MutationObserver on the bar's class/style (dismiss/show toggles `moove-gdpr-info-bar-hidden`);
 *  - if the bar is injected after load, one body-level childList observer waits for it, then disconnects.
 * No polling, no timers, no global listeners.
 */
const BAR_ID   = 'moove_gdpr_cookie_info_bar';
const VAR_NAME = '--dp-qo-cookie-offset';
let started = false;

export function initCookieBarOffset() {
    if (started) return;
    started = true;

    const root = document.documentElement;
    let bar = null;

    const apply = () => {
        let h = 0;
        if (bar && bar.isConnected) {
            const cs = getComputedStyle(bar);
            const hidden = bar.classList.contains('moove-gdpr-info-bar-hidden') || cs.display === 'none' || cs.visibility === 'hidden';
            if (!hidden) h = Math.ceil(bar.getBoundingClientRect().height);
        }
        if (h > 0) root.style.setProperty(VAR_NAME, `${h}px`);
        else root.style.removeProperty(VAR_NAME);
    };

    const attach = (el) => {
        bar = el;
        new ResizeObserver(apply).observe(bar);
        new MutationObserver(apply).observe(bar, { attributes: true, attributeFilter: ['class', 'style'] });
        apply();
    };

    const existing = document.getElementById(BAR_ID);
    if (existing) { attach(existing); return; }

    const waiter = new MutationObserver(() => {
        const el = document.getElementById(BAR_ID);
        if (!el) return;
        waiter.disconnect();
        attach(el);
    });
    waiter.observe(document.body, { childList: true });
}
