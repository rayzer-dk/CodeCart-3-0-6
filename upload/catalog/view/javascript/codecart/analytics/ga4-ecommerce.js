(function (window, document) {
    'use strict';
    if (window.CodeCartGa4) return;
    var element = document.currentScript;
    var config;
    try { config = JSON.parse(element.getAttribute('data-cc-ga4')); } catch (error) { return; }
    if (!config || !/^G-[A-Z0-9]{4,20}$/.test(config.id)) return;

    var active = false;
    var loaded = false;
    var sent = Object.create(null);
    var initial = Array.isArray(config.events) ? config.events.slice() : [];
    var disableKey = 'ga-disable-' + config.id;
    var storageKey = 'ccp-ga4:' + config.id + ':' + config.store + ':';

    function allowed() {
        try {
            var match = document.cookie.match(/(?:^|; )CCPCONSENT=([^;]*)/);
            var state = match ? JSON.parse(decodeURIComponent(match[1])) : null;
            return !!state && state.v === 1 && (state.a === 1 || state.a === true);
        } catch (error) { return false; }
    }

    function cleanLocation() {
        return window.location.origin + window.location.pathname;
    }

    function cleanReferrer() {
        try { return new URL(document.referrer).origin; } catch (error) { return ''; }
    }

    function purgeStorage() {
        ['localStorage','sessionStorage'].forEach(function (name) {
            try {
                var store = window[name];
                for (var i = store.length - 1; i >= 0; i--) {
                    var item = store.key(i);
                    if (item && item.indexOf(storageKey) === 0) store.removeItem(item);
                }
            } catch (error) { /* Storage can be disabled by the browser. */ }
        });
    }

    function duplicate(key) {
        if (!key) return false;
        if (sent[key]) return true;
        if (key.indexOf('purchase:') === 0 || key.indexOf('checkout:') === 0) {
            var purchase = key.indexOf('purchase:') === 0;
            try {
                var store = purchase ? window.localStorage : window.sessionStorage;
                if (purchase) {
                    var purchaseKeys = [];
                    for (var i = 0; i < store.length; i++) {
                        var storedKey = store.key(i);
                        if (storedKey && storedKey.indexOf(storageKey + 'purchase:') === 0) {
                            purchaseKeys.push([storedKey, Number(store.getItem(storedKey))]);
                        }
                    }
                    purchaseKeys.sort(function (a,b) { return b[1] - a[1]; }).forEach(function (entry,index) {
                        if (index >= 100 || !entry[1] || Date.now() - entry[1] >= 86400000 * 90) store.removeItem(entry[0]);
                    });
                }
                var timestamp = Number(store.getItem(storageKey + key));
                if (timestamp > 0 && Date.now() - timestamp < (purchase ? 86400000 * 90 : 1800000)) return true;
                store.setItem(storageKey + key, String(Date.now()));
            } catch (error) { /* GA4 transaction IDs remain stable when storage is unavailable. */ }
        }
        sent[key] = true;
        return false;
    }

    function emit(event) {
        if (!active || !allowed() || !event || !event.params || !Array.isArray(event.params.items) || !event.params.items.length) return;
        if (['view_item','view_cart','add_to_cart','begin_checkout','purchase'].indexOf(event.event) < 0) return;
        var params = Object.assign({}, event.params);
        var key = event.event === 'purchase' ? 'purchase:' + params.transaction_id :
            event.event === 'begin_checkout' ? 'checkout:' + JSON.stringify([params.currency, params.items.map(function (item) {return [item.item_id,item.quantity,item.price];})]) :
            event.event === 'add_to_cart' ? 'add:' + event.id : '';
        if ((event.event === 'purchase' && !params.transaction_id) || (event.event === 'add_to_cart' && !event.id) || duplicate(key)) return;
        params.send_to = config.id;
        params.page_location = cleanLocation();
        params.page_referrer = cleanReferrer();
        params.page_title = window.location.pathname;
        window.gtag('event', event.event, params);
    }

    function synchronize() {
        if (!allowed()) {
            window[disableKey] = true;
            if (loaded && active) {
                window.gtag('consent','update',{analytics_storage:'denied',ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied'});
                purgeStorage();
            }
            active = false;
            // Do not retain a purchase or successful addition for later tracking.
            initial = initial.filter(function (event) { return event.event !== 'purchase'; });
            return;
        }
        if (active) return;
        if (!loaded) {
            // Existing tags must be removed before enabling native mode.
            if (typeof window.gtag === 'function' || window.google_tag_manager || document.querySelector('script[src*="googletagmanager.com/gtag/js"],script[src*="googletagmanager.com/gtm.js"]')) return;
            window.dataLayer = window.dataLayer || [];
            window.gtag = function () { window.dataLayer.push(arguments); };
            window.gtag('consent','default',{analytics_storage:'denied',ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied'});
            window[disableKey] = false;
            window.gtag('consent','update',{analytics_storage:'granted',ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied'});
            window.gtag('js', new Date());
            window.gtag('config', config.id, {send_page_view:false,allow_google_signals:false,allow_ad_personalization_signals:false,page_location:cleanLocation(),page_referrer:cleanReferrer(),page_title:window.location.pathname});
            var tag = document.createElement('script');
            tag.async = true;
            tag.referrerPolicy = 'no-referrer';
            tag.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(config.id);
            document.head.appendChild(tag);
            loaded = true;
            active = true;
            window.gtag('event','page_view',{send_to:config.id,page_location:cleanLocation(),page_referrer:cleanReferrer(),page_title:window.location.pathname});
        } else {
            window[disableKey] = false;
            window.gtag('consent','update',{analytics_storage:'granted',ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied'});
            active = true;
        }
        initial.splice(0).forEach(emit);
    }

    window.CodeCartGa4 = true;
    window.addEventListener('codecart:consent', synchronize);
    window.addEventListener('pageshow', synchronize);
    window.addEventListener('focus', synchronize);
    document.addEventListener('visibilitychange', synchronize);
    if (window.jQuery) {
        window.jQuery(document).on('ajaxComplete.codecartGa4', function (event, xhr) {
            var response = xhr && xhr.responseJSON;
            if (xhr && xhr.status >= 200 && xhr.status < 300 && response && response.success && !response.error && response.codecart_ga4 && response.codecart_ga4.event === 'add_to_cart') emit(response.codecart_ga4);
        });
    }
    synchronize();
})(window, document);
