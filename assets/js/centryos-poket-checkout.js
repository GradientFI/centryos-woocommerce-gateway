/**
 * CentryOS — Poket pop-up on the WooCommerce checkout page.
 *
 * When the buyer places the order, the gateway answers with a `#centryos-poket=…` redirect, so
 * WooCommerce (classic or Blocks) stays on this page. This script reads that hand-off and opens
 * Poket over the page with the bundled SDK (assets/js/poket.js). Poket is already loading in the
 * background from the moment this page opened, so it appears at once.
 *
 * - Paid: wait briefly for the webhook to mark the order paid, then go to the order-received page.
 * - Closed without paying: reload, so the checkout form works again (WooCommerce reuses the
 *   pending order).
 * - Poket couldn't load: send the buyer to the hosted payment page, so they can still pay.
 */
(function () {
    'use strict';

    var cfg = window.CentryOSPoket;
    if (!cfg || typeof window.Poket !== 'function') {
        return;
    }

    var PREFIX = '#centryos-poket=';
    var poket;
    try {
        poket = window.Poket(cfg.publishableKey);
    } catch (e) {
        // A setup problem (e.g. a wrong key in the settings); the store's own checkout is untouched.
        if (window.console) {
            console.error('[centryos] ' + (e && e.code ? e.code + ': ' : '') + (e && e.message));
        }
        return;
    }

    function readHandoff() {
        if (window.location.hash.indexOf(PREFIX) !== 0) {
            return null;
        }
        try {
            var b64 = decodeURIComponent(window.location.hash.slice(PREFIX.length))
                .replace(/-/g, '+')
                .replace(/_/g, '/');
            while (b64.length % 4) {
                b64 += '=';
            }
            var data = JSON.parse(window.atob(b64));
            return data && typeof data.s === 'string' && data.s ? data : null;
        } catch (e) {
            return null;
        }
    }

    function clearHash() {
        try {
            window.history.replaceState(null, '', window.location.pathname + window.location.search);
        } catch (e) {
            window.location.hash = '';
        }
    }

    // The hash can be typed by anyone, so only follow links back to this store, and to Poket.
    function sameOrigin(url, origin) {
        try {
            return new URL(url, window.location.href).origin === origin;
        } catch (e) {
            return false;
        }
    }

    function showConfirming() {
        var note = document.createElement('div');
        note.setAttribute('role', 'status');
        note.textContent = cfg.confirmingText || 'Confirming your payment…';
        note.style.cssText =
            'position:fixed;left:50%;top:24px;transform:translateX(-50%);z-index:2147483647;' +
            'padding:12px 18px;border-radius:10px;background:#111318;color:#fff;font:15px/1.4 system-ui,sans-serif;' +
            'box-shadow:0 8px 24px rgba(0,0,0,.25)';
        document.body.appendChild(note);
    }

    // The webhook usually lands within seconds; the order-received page copes if it hasn't yet.
    function waitUntilPaid(handoff, done) {
        var started = Date.now();
        var url =
            cfg.statusEndpoint +
            (cfg.statusEndpoint.indexOf('?') === -1 ? '?' : '&') +
            'action=centryos_check_order_status' +
            '&order_id=' + encodeURIComponent(handoff.o) +
            '&nonce=' + encodeURIComponent(handoff.n);
        (function check() {
            if (Date.now() - started > (cfg.maxWaitMs || 15000)) {
                done();
                return;
            }
            fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                .then(function (res) { return res.ok ? res.json() : null; })
                .then(function (body) {
                    if (body && body.success && body.data && body.data.paid === true) {
                        done();
                    } else {
                        setTimeout(check, cfg.pollIntervalMs || 1500);
                    }
                })
                .catch(function () { setTimeout(check, cfg.pollIntervalMs || 1500); });
        })();
    }

    function start() {
        var handoff = readHandoff();
        if (!handoff) {
            return;
        }
        clearHash();
        if (poket.isOpen()) {
            return;
        }

        var returnUrl = sameOrigin(handoff.r, window.location.origin) ? handoff.r : null;
        var hostedUrl = sameOrigin(handoff.p, poket.poketOrigin) ? handoff.p : null;
        var paid = false;

        function fallBackToHostedPage() {
            if (hostedUrl) {
                window.location.assign(hostedUrl);
            } else {
                window.location.reload();
            }
        }

        try {
            poket.open({
                session: handoff.s,
                onSuccess: function () {
                    paid = true;
                },
                onClose: function (info) {
                    if (paid || info.reason === 'paid') {
                        showConfirming();
                        waitUntilPaid(handoff, function () {
                            if (returnUrl) {
                                window.location.assign(returnUrl);
                            } else {
                                window.location.reload();
                            }
                        });
                    } else if (info.reason === 'failed') {
                        fallBackToHostedPage();
                    } else {
                        window.location.reload();
                    }
                }
            });
        } catch (e) {
            fallBackToHostedPage();
        }
    }

    window.addEventListener('hashchange', start);
    start();
})();
