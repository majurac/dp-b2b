/**
 * Reserved Stock Pro countdown — presentation layer (A5 Stage B).
 *
 * Wraps methods of RSP's own `rspController` (countdown.js): countingHtml, startInterval and (client-clock correction) counter, getExpirationFromFragment. No timer, no polling, no request, no storage of
 * expiry: the expiry stays the server timestamp RSP puts into the fragment; this file only formats it.
 *  - countingHtml(): adds "Vrijedi do HH:MM" (Europe/Zagreb), switches to the warning markup at <= dpWarningSeconds.
 *  - startInterval(): clears a stale expired state when RSP restarts the countdown for a genuine new reservation.
 * On the cart / checkout page the expired state ends with one page reload so RSP's native non-AJAX revalidation removes
 * the expired lines and shows its notice (AJAX requests skip that purge).
 * Vendor dependency: global `rspController`, `rspOptions`, event `rspReachedZero` (RSP 1.5.0).
 */
(function () {
	'use strict';

	if (typeof rspController === 'undefined' || typeof rspOptions === 'undefined') {
		return;
	}

	var ctrl = rspController;
	var opt = rspOptions;
	var warnAt = parseInt(opt.dpWarningSeconds, 10) || 600;
	var formatter = null;
	var lastState = '';
	var lastExp = ''; // expiration timestamp (lifecycle key) last shown by the countdown

	/**
	 * Client-clock correction (A5, ADR-007 supplement 2026-12-02).
	 * RSP 1.5.0 compares the server expiration timestamp with the browser clock (`Date.now()`) inside exactly two
	 * methods: counter() and getExpirationFromFragment(). A wrong customer clock therefore shows a valid reservation as
	 * expired (+) or an inflated remaining time (-). Presentation only: the server expiration stays authoritative.
	 *
	 * Time base = server epoch seconds rendered with this response (opt.dpServerNow) + monotonic elapsed time
	 * (performance.now(), anchored at the navigation's responseStart), so later system-clock changes have no effect.
	 * No request, no polling, no storage, no replacement of Date / Date.now (nothing global is modified): the two vendor
	 * methods are replaced on rspController by offset-aware versions that reuse every vendor helper (formatDuration,
	 * setHtml, classes, stopInterval, rspRefreshCart, triggerEvent) and keep RSP's interval, events and fragment flow.
	 * Unreliable input or a missing vendor interface -> the native method runs unchanged (browser clock), never an error.
	 * Staleness guard: the Date header of any wc-ajax response (fragment refreshes RSP/WC already make) re-bases the
	 * clock when it disagrees with the baseline by more than 3 s.
	 * Verified against RSP 1.5.0 only; re-check after any RSP update (docs/operational/a5-*.md).
	 */
	var serverBaseMs = 0;
	var perfAnchor = 0;
	var maxSeconds = parseInt(opt.dpMaxSeconds, 10) || 0;
	var clockReady = false;

	(function initServerClock() {
		var now = parseInt(opt.dpServerNow, 10);
		if (!(now > 1000000000) || !window.performance || typeof window.performance.now !== 'function') {
			return;
		}
		var anchor = window.performance.now();
		try {
			var nav = window.performance.getEntriesByType('navigation')[0];
			if (nav && nav.responseStart > 0 && nav.responseStart <= anchor) {
				anchor = nav.responseStart; // the server time was generated just before the first response byte
			}
		} catch (e) { /* keep script-start anchor */ }
		serverBaseMs = now * 1000;
		perfAnchor = anchor;
		clockReady = true;
	})();

	function serverNowMs() {
		return serverBaseMs + (window.performance.now() - perfAnchor);
	}

	function serverNowSec() {
		return Math.floor(serverNowMs() / 1000);
	}

	// A server-derived remaining time larger than the configured reservation length (+ slack) means the baseline is
	// stale: do not trust it, fall back to native behaviour for that call.
	function reliableFor(expiration) {
		var exp = parseInt(expiration, 10);
		if (!clockReady || !exp) {
			return false;
		}
		return !maxSeconds || (exp - serverNowMs() / 1000) <= maxSeconds + 120;
	}

	var helpers = ['formatDuration', 'setHtml', 'classes', 'stopInterval', 'rspRefreshCart', 'triggerEvent', 'getExpiration'];
	var interfaceOk = typeof ctrl.counter === 'function' && typeof ctrl.getExpirationFromFragment === 'function';
	for (var h = 0; h < helpers.length; h++) {
		interfaceOk = interfaceOk && typeof ctrl[helpers[h]] === 'function';
	}

	if (interfaceOk && !ctrl.dpClockWrapped) {
		var nativeCounter = ctrl.counter;
		var nativeFromFragment = ctrl.getExpirationFromFragment;
		ctrl.dpClockWrapped = true;

		// Mirrors RSP 1.5.0 getExpirationFromFragment() with the server clock.
		ctrl.getExpirationFromFragment = function () {
			var el = document.querySelector('.rsp-countdown-content');
			var raw = el ? el.getAttribute('data-expiration-timestamp') : '';
			if (!reliableFor(raw)) {
				return nativeFromFragment.apply(ctrl, arguments);
			}
			var exp = parseInt(raw, 10);
			return serverNowSec() > exp ? false : exp;
		};

		// Mirrors RSP 1.5.0 counter() (called as setInterval(this.counter, 1000), i.e. without a receiver: use ctrl).
		ctrl.counter = function () {
			var exp = ctrl.getExpiration();
			if (!exp || !reliableFor(exp)) {
				return nativeCounter.apply(ctrl, arguments);
			}
			var duration = ctrl.formatDuration(serverNowSec(), exp);
			if (!duration || duration.isPast === true) {
				ctrl.setHtml('loading');
				ctrl.stopInterval();
				ctrl.classes('add', 'rsp-is-expired');
				window.setTimeout(function () {
					ctrl.rspRefreshCart();
					ctrl.triggerEvent('document', 'rspReachedZero', true);
				}, 3000);
			} else {
				ctrl.setHtml('counting', duration);
			}
		};

		if (window.jQuery) {
			window.jQuery(document).on('ajaxComplete', function (e, xhr, settings) {
				try {
					if (!clockReady || !settings || String(settings.url).indexOf('wc-ajax=') === -1) {
						return;
					}
					var t = Date.parse(xhr.getResponseHeader('Date') || '');
					if (isNaN(t)) {
						return;
					}
					var drift = (t + 500) - serverNowMs(); // header resolution is 1 s
					if (Math.abs(drift) > 3000) {
						serverBaseMs += drift;
					}
				} catch (err) { /* ignore: keep current baseline */ }
			});
		}
	}

	try {
		formatter = new Intl.DateTimeFormat('hr-HR', {
			hour: '2-digit',
			minute: '2-digit',
			hourCycle: 'h23',
			timeZone: opt.dpTimezone || 'Europe/Zagreb'
		});
	} catch (e) {
		formatter = null;
	}

	function until() {
		var ts = ctrl.getExpiration();
		if (!formatter || !ts) {
			return '';
		}
		return formatter.format(new Date(ts * 1000));
	}

	function announce(text) {
		// Several countdown instances can exist (mini-cart + page): announce in one live region only (the first visible).
		var nodes = document.querySelectorAll('.dp-rsp__sr');
		var done = false;
		for (var i = 0; i < nodes.length; i++) {
			var visible = nodes[i].parentElement && nodes[i].parentElement.offsetParent !== null;
			nodes[i].textContent = (!done && visible) ? text : '';
			done = done || (visible && !!text);
		}
	}

	function setState(state) {
		if (state === lastState) {
			return;
		}
		lastState = state;
		ctrl.classes(state === 'warning' ? 'add' : 'remove', 'dp-rsp-warning');
		if (state === 'warning') {
			announce(opt.dpSrWarning || '');
		} else if (state === 'expired') {
			announce(opt.dpSrExpired || '');
		} else {
			announce('');
		}
	}

	ctrl.countingHtml = function (t) {
		lastExp = String(ctrl.getExpiration() || lastExp || '');
		var warn = t.total <= warnAt && !!opt.dpWarningHtml;
		setState(warn ? 'warning' : 'active');
		var html = warn ? opt.dpWarningHtml : opt.countingHtml;
		return html
			.replace('{minutes}', t.minutes)
			.replace('{seconds}', t.seconds)
			.replace('{hours}', t.hours)
			.replace('{days}', t.days)
			.replace('{until}', until());
	};

	var nativeStart = ctrl.startInterval;
	ctrl.startInterval = function () {
		// A genuine new reservation restarts the native countdown: drop the previous expired / warning state.
		ctrl.classes('remove', 'rsp-is-expired');
		lastState = '';
		return nativeStart.apply(ctrl, arguments);
	};

	// State 4 (new valid reservation): when the cart was empty at page load, RSP's own added_to_cart handler runs before
	// the fragment that contains the countdown is in the DOM and returns early. After fragments are applied, re-run
	// RSP's own start logic (loading -> read server timestamp from the fragment -> start) once, only if it is idle.
	function resync() {
		window.setTimeout(function () {
			if (typeof ctrl.getExpirationFromFragment === 'function' && ctrl.isCountdownInDOM() && !ctrl.isCounting() && !ctrl.currentlyProcessing && ctrl.hasItemsInCart() && ctrl.getExpirationFromFragment()) {
				ctrl.maybeExpireCountdown();
			}
		}, 300);
	}
	if (window.jQuery) {
		window.jQuery(document.body).on('added_to_cart wc_fragments_refreshed wc_fragments_loaded updated_wc_div updated_checkout', resync);
		window.jQuery(document.body).on('wc_fragments_refreshed wc_fragments_loaded', checkExpiredInDom);
	}

	/**
	 * Package A - expiry reconciliation outside cart / checkout (Quick Order, shop, PDP ...).
	 * RSP's own 3 s refresh after zero is an AJAX fragment refresh, which does NOT purge expired lines from the WooCommerce
	 * session cart (only a non-AJAX cart load / Store API cart GET does). So: one background same-origin GET of the native
	 * cart URL (native RSP cleanup runs there), then one native fragment refresh. No new endpoint, no reload, no polling.
	 * Coordination: waits for an in-flight Quick Order sync (events dp:submit:start / dp:submit:complete from the QO plugin),
	 * publishes window.dpRspCleanupGate while the GET runs so a QO sync started meanwhile waits (bounded) instead of
	 * racing on the same session, and re-validates the DOM state before/after: a new valid reservation is never touched.
	 * Idempotent per lifecycle key (expiration timestamp); at most 2 attempts (one retry after 10 s), then a notice.
	 */
	var handled = {};
	var cleaning = false;
	var inflight = 0;
	var syncWaiters = [];

	document.addEventListener('dp:submit:start', function () {
		inflight++;
	});
	document.addEventListener('dp:submit:complete', function () {
		inflight = Math.max(0, inflight - 1);
		if (!inflight) {
			var w = syncWaiters.splice(0);
			for (var i = 0; i < w.length; i++) {
				w[i]();
			}
		}
	});

	function domExp() {
		var el = document.querySelector('.rsp-countdown-content');
		return el ? (el.getAttribute('data-expiration-timestamp') || '') : '';
	}

	function nowSec() {
		return clockReady ? serverNowSec() : Math.floor(Date.now() / 1000);
	}

	function onCartOrCheckout() {
		var b = document.body;
		return !!b && (b.classList.contains('woocommerce-cart') || b.classList.contains('woocommerce-checkout'));
	}

	// Page loaded (or fragments restored) with a countdown whose server expiration has already passed.
	function checkExpiredInDom() {
		var raw = domExp();
		var exp = parseInt(raw, 10);
		if (exp && !onCartOrCheckout() && nowSec() > exp + 2) {
			reconcile(raw);
		}
	}

	function sleep(ms) {
		return new Promise(function (resolve) {
			window.setTimeout(resolve, ms);
		});
	}

	// Resolves when no Quick Order sync is in flight (max 30 s), then lets its own fragment refresh land (max 2.5 s).
	function waitForSync() {
		if (!inflight) {
			return Promise.resolve();
		}
		return new Promise(function (resolve) {
			var timer = window.setTimeout(resolve, 30000);
			syncWaiters.push(function () {
				window.clearTimeout(timer);
				resolve();
			});
		}).then(function () {
			return sleep(2500);
		});
	}

	function hasNewValidReservation(oldKey) {
		var raw = domExp();
		return !!raw && raw !== oldKey && parseInt(raw, 10) > nowSec();
	}

	function fetchCart() {
		var ctl = typeof AbortController === 'function' ? new AbortController() : null;
		var timer = window.setTimeout(function () {
			if (ctl) {
				ctl.abort();
			}
		}, 8000);
		var url = String(opt.dpCartUrl) + (String(opt.dpCartUrl).indexOf('?') === -1 ? '?' : '&') + 'dp_rsp_refresh=' + Date.now();
		return window.fetch(url, { method: 'GET', credentials: 'same-origin', cache: 'no-store', redirect: 'follow', signal: ctl ? ctl.signal : undefined })
			.then(function (res) {
				var ok = res.ok;
				try {
					// A redirect away from the cart (login, other page) means the native cleanup did not run for this customer.
					ok = ok && new URL(res.url).pathname === new URL(opt.dpCartUrl, window.location.href).pathname;
				} catch (e) { ok = false; }
				return res.text().then(function () { // drain the body so the server finishes the request normally; never parsed
					return ok;
				});
			})
			.catch(function () { return false; })
			.then(function (ok) {
				window.clearTimeout(timer);
				return ok;
			});
	}

	// Pages where the theme stubs wc-cart-fragments (shop, PDP, ...) have no listener for `wc_fragment_refresh`. There the
	// same native endpoint is requested directly and its JSON {selector: html} map is applied exactly like WooCommerce's
	// cart-fragments does (replaceWith per selector), then `wc_fragments_refreshed` is triggered for the theme's listeners.
	function refreshFragmentsDirect() {
		var ctl = typeof AbortController === 'function' ? new AbortController() : null;
		var timer = window.setTimeout(function () {
			if (ctl) {
				ctl.abort();
			}
		}, 8000);
		return window.fetch(String(opt.dpFragmentsUrl), { method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'time=' + Date.now(), signal: ctl ? ctl.signal : undefined })
			.then(function (res) { return res.ok ? res.json() : null; })
			.then(function (data) {
				window.clearTimeout(timer);
				if (!data || !data.fragments || typeof data.fragments !== 'object') {
					return false;
				}
				var $ = window.jQuery;
				Object.keys(data.fragments).forEach(function (sel) {
					$(sel).replaceWith(data.fragments[sel]);
				});
				$(document.body).trigger('wc_fragments_refreshed');
				return true;
			})
			.catch(function () {
				window.clearTimeout(timer);
				return false;
			});
	}

	function refreshFragments() {
		if (typeof window.wc_cart_fragments_params === 'undefined' && opt.dpFragmentsUrl) {
			return refreshFragmentsDirect();
		}
		return new Promise(function (resolve) {
			var $b = window.jQuery(document.body);
			var done = false;
			var timer;
			function end(v) {
				if (done) {
					return;
				}
				done = true;
				window.clearTimeout(timer);
				$b.off('.dprsp');
				resolve(v);
			}
			$b.on('wc_fragments_refreshed.dprsp', function () { end(true); });
			$b.on('wc_fragments_ajax_error.dprsp', function () { end(false); });
			timer = window.setTimeout(function () { end(false); }, 8000);
			$b.trigger('wc_fragment_refresh');
		});
	}

	function notify(text, isError) {
		if (!text) {
			return;
		}
		announce(text);
		if (typeof Toastify === 'function') {
			try {
				Toastify({
					text: text,
					duration: 7000,
					gravity: 'top', // bottom would cover the sticky Quick Order footer / add button
					position: 'right',
					offset: { x: 16, y: 96 },
					stopOnFocus: true,
					close: true,
					className: isError ? 'is-danger' : 'is-info',
					style: { background: isError ? '#f44336' : '#2196F3' }
				}).showToast();
			} catch (e) { /* the live-region announcement above remains */ }
		}
	}

	// Resolves at the first fragment refresh after which no stale line remains (or a newer valid reservation shows),
	// or after `ms`. Several older fragment responses may arrive before our own one; each is checked, none is trusted.
	function waitRefreshed(ms, key) {
		return new Promise(function (resolve) {
			var $b = window.jQuery(document.body);
			var timer;
			function end() {
				window.clearTimeout(timer);
				$b.off('wc_fragments_refreshed.dprsp2');
				resolve();
			}
			timer = window.setTimeout(end, ms);
			$b.on('wc_fragments_refreshed.dprsp2', function () {
				if (staleLines() === 0 || hasNewValidReservation(key)) {
					end();
				}
			});
		});
	}

	function staleLines() {
		return document.querySelectorAll('.woocommerce-mini-cart-item').length;
	}

	// One attempt: native cart GET, then native fragment refresh. Resolves to 'ok' | 'new' | 'fail'.
	function attempt(key) {
		return fetchCart().then(function (ok) {
			if (!ok) {
				return 'fail';
			}
			return refreshFragments().then(function (fragOk) {
				if (!fragOk) {
					return 'fail';
				}
				if (hasNewValidReservation(key)) {
					return 'new';
				}
				if (staleLines() === 0) {
					return 'ok';
				}
				// An older fragment request (e.g. RSP's own refresh, started before the purge) can answer first and carry the
				// stale lines. Give our own response one more bounded chance to land before declaring failure.
				return waitRefreshed(4000, key).then(function () {
					if (hasNewValidReservation(key)) {
						return 'new';
					}
					return staleLines() === 0 ? 'ok' : 'fail';
				});
			});
		});
	}

	function reconcile(key) {
		if (!opt.dpCartUrl || !window.jQuery || typeof window.fetch !== 'function' || onCartOrCheckout() || handled[key] || cleaning) {
			return;
		}
		if (staleLines() === 0) {
			return; // nothing is presented as reserved (e.g. the line was removed manually): no cleanup, no expiry notice
		}
		handled[key] = true;
		cleaning = true;
		var release;
		window.dpRspCleanupGate = new Promise(function (resolve) { release = resolve; });
		var gate = window.dpRspCleanupGate;

		waitForSync().then(function () {
			if (hasNewValidReservation(key)) {
				return 'new'; // a newer valid reservation exists: never touch it
			}
			if (staleLines() === 0) {
				return 'skip'; // the lines were removed meanwhile (manual removal / other flow)
			}
			return attempt(key).then(function (r) {
				if (r !== 'fail') {
					return r;
				}
				return sleep(10000).then(function () {
					return hasNewValidReservation(key) ? 'new' : attempt(key);
				});
			});
		}).catch(function () {
			return 'fail';
		}).then(function (r) {
			cleaning = false;
			if (window.dpRspCleanupGate === gate) {
				window.dpRspCleanupGate = null;
			}
			release();
			if (r === 'ok') {
				// Quick Order (and any other listener) must drop "added" confirmations: the lines are gone from the cart.
				document.dispatchEvent(new CustomEvent('dp:cart:reservation-expired'));
				notify(opt.dpExpiredNotice, false);
			} else if (r === 'fail') {
				notify(opt.dpRefreshFailedNotice, true);
			}
		});
	}

	document.addEventListener('rspReachedZero', function () {
		setState('expired');
		var body = document.body;
		if (!body || !(body.classList.contains('woocommerce-cart') || body.classList.contains('woocommerce-checkout'))) {
			reconcile(lastExp || domExp() || 'x');
			return;
		}
		// Let RSP's own 3 s refresh finish first, then one reload (guarded against loops). The reload is only needed when
		// that refresh really emptied the cart (server-side expiry). If lines are still shown, the reservation is still valid
		// on the server and only the browser clock is wrong: do not reload.
		window.setTimeout(function () {
			if (document.querySelector('.woocommerce-cart-form__cart-item, .cart_item, .wc-block-components-order-summary-item')) {
				return;
			}
			try {
				var last = parseInt(window.sessionStorage.getItem('dpRspReload') || '0', 10);
				if (Date.now() - last < 30000) {
					return;
				}
				window.sessionStorage.setItem('dpRspReload', String(Date.now()));
			} catch (e) { /* storage unavailable: reload once anyway */ }
			window.location.reload();
		}, 3500);
	});
})();
