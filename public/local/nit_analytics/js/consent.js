/*
 * Cookie choice and tracker loader of local_nit_analytics.
 *
 * Nothing here contacts Google or Meta until the consent cookie says "granted". The page gives its
 * settings in window.nitAnalytics (see \local_nit_analytics\tracker::head_html).
 */
(function (w, d) {
    'use strict';

    var c = w.nitAnalytics;
    if (!c) { return; }

    var SENT = 'nit_analytics_sent';
    // First-party cookies of Google Analytics / Ads, Meta and Clarity.
    var TRACKER_COOKIES = /^(_ga|_gid|_gat|_gac_|_gcl_|_dc_gtm_|_fbp|_fbc|_clck|_clsk)/;
    var loaded = false;

    function choice() {
        var m = d.cookie.match(new RegExp('(?:^|;\\s*)' + c.cookie + '=(granted|denied)(?:;|$)'));
        return m ? m[1] : '';
    }

    function setCookie(name, value, age) {
        d.cookie = name + '=' + encodeURIComponent(value) + ';path=' + c.path + ';max-age=' + age
            + ';SameSite=Lax' + (c.secure ? ';Secure' : '');
    }

    function clearTrackers() {
        var host = w.location.hostname.split('.');
        var domains = [''];
        for (var i = 0; i < host.length; i++) {
            domains.push(';domain=.' + host.slice(i).join('.'));
        }
        d.cookie.split(';').forEach(function (pair) {
            var name = pair.split('=')[0].trim();
            if (!TRACKER_COOKIES.test(name) && name !== c.utmcookie) { return; }
            domains.forEach(function (domain) {
                ['/', c.path].forEach(function (path) {
                    d.cookie = name + '=;path=' + path + domain + ';max-age=0';
                });
            });
        });
        try { w.localStorage.removeItem(SENT); } catch (e) { /* Storage is off. */ }
    }

    function addScript(src) {
        var s = d.createElement('script');
        s.async = true;
        s.src = src;
        d.head.appendChild(s);
    }

    // An event is sent once per browser, even if the browser shows a stored copy of the page again.
    function firstTime(e) {
        if (!e.key) { return true; }
        try {
            var id = e.event + ':' + e.key;
            var sent = JSON.parse(w.localStorage.getItem(SENT) || '[]');
            if (sent.indexOf(id) !== -1) { return false; }
            sent.push(id);
            w.localStorage.setItem(SENT, JSON.stringify(sent.slice(-50)));
        } catch (err) { /* Storage is off: the server hands each event out once anyway. */ }
        return true;
    }

    // Google's ecommerce shape for a sale; the plain fields for the other events.
    function googleData(e) {
        var x = e.data;
        if (x.value === undefined) { return Object.assign({}, x); }
        var out = { value: x.value, currency: x.currency, items: [] };
        if (x.transaction_id) { out.transaction_id = x.transaction_id; }
        if (x.item_id) {
            out.items.push({ item_id: x.item_id, item_name: x.item_name, price: x.value, quantity: 1 });
        }
        return out;
    }

    function load() {
        if (loaded || choice() !== 'granted') { return; }
        loaded = true;

        var granted = { ad_storage: 'granted', ad_user_data: 'granted', ad_personalization: 'granted',
            analytics_storage: 'granted' };
        var layer, gtag, fbq;

        if (c.gtm) {
            layer = w.dataLayer = w.dataLayer || [];
            // Consent Mode signal for the tags in the container (Google tags and Clarity read it).
            (function () { layer.push(arguments); })('consent', 'default', granted);
            layer.push({ 'gtm.start': new Date().getTime(), event: 'gtm.js' });
            addScript('https://www.googletagmanager.com/gtm.js?id=' + c.gtm);
        }
        if (c.ga4) {
            // Its own layer, so a container on the same page does not see these events a second time.
            w.nitGa4Layer = w.nitGa4Layer || [];
            gtag = function () { w.nitGa4Layer.push(arguments); };
            gtag('consent', 'default', granted);
            gtag('js', new Date());
            gtag('config', c.ga4);
            addScript('https://www.googletagmanager.com/gtag/js?id=' + c.ga4 + '&l=nitGa4Layer');
        }
        if (c.pixel) {
            if (!w.fbq) {
                fbq = w.fbq = function () {
                    if (fbq.callMethod) { fbq.callMethod.apply(fbq, arguments); } else { fbq.queue.push(arguments); }
                };
                w._fbq = w._fbq || fbq;
                fbq.push = fbq;
                fbq.loaded = true;
                fbq.version = '2.0';
                fbq.queue = [];
                addScript('https://connect.facebook.net/en_US/fbevents.js');
            }
            w.fbq('init', c.pixel);
            w.fbq('track', 'PageView');
        }

        (c.events || []).filter(firstTime).forEach(function (e) {
            var data = googleData(e);
            if (layer) {
                if (data.items) {
                    layer.push({ ecommerce: null });
                    layer.push({ event: e.event, ecommerce: data, meta_value: e.meta.value, meta_currency: e.meta.currency });
                } else {
                    layer.push(Object.assign({ event: e.event }, data));
                }
            }
            if (gtag) { gtag('event', e.event, data); }
            if (c.pixel) {
                var name = { sign_up: 'CompleteRegistration', begin_checkout: 'InitiateCheckout', purchase: 'Purchase' }[e.event];
                w.fbq(name ? 'track' : 'trackCustom', name || 'LessonComplete', e.meta || {},
                    e.key ? { eventID: e.event + '-' + e.key } : {});
            }
        });
        if (c.utm) { setCookie(c.utmcookie, c.utm, c.utmage); }
    }

    function wire() {
        var box = d.getElementById('nit-consent');
        var open = d.getElementById('nit-consent-open');
        if (!box || !open || w.top !== w.self) { return; } // A page inside a frame: the outer page asks.
        var options = d.getElementById('nit-consent-options');
        var toggle = box.querySelector('[data-consent="choose"]');
        var tick = d.getElementById('nit-consent-analytics');

        function expand(on) {
            options.hidden = !on;
            toggle.setAttribute('aria-expanded', on ? 'true' : 'false');
        }
        function show(on) {
            box.hidden = !on;
            open.hidden = on;
        }
        function save(value) {
            var before = choice();
            setCookie(c.cookie, value, c.age);
            show(false);
            open.focus();
            if (value === 'granted') {
                load();
                return;
            }
            clearTrackers();
            if (before === 'granted') {
                // Scripts already running can only be stopped by a fresh page.
                w.location.assign(w.location.pathname + w.location.search);
            }
        }

        box.addEventListener('click', function (ev) {
            var b = ev.target.closest('[data-consent]');
            if (!b) { return; }
            var what = b.getAttribute('data-consent');
            if (what === 'choose') {
                expand(options.hidden);
            } else if (what === 'save') {
                save(tick.checked ? 'granted' : 'denied');
            } else {
                save(what);
            }
        });
        // Leaves an earlier choice as it is.
        box.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape' && choice()) {
                show(false);
                open.focus();
            }
        });
        open.addEventListener('click', function () {
            tick.checked = choice() === 'granted';
            expand(true);
            show(true);
            box.focus();
        });
        show(!choice());
    }

    if (choice() === 'denied') { clearTrackers(); }
    load();
    if (d.readyState === 'loading') { d.addEventListener('DOMContentLoaded', wire); } else { wire(); }
})(window, document);
