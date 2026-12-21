(function () {
    'use strict';
    var script = document.currentScript;
    var scope = script && script.getAttribute('data-cc-vitals-scope');
    var api = window.webVitals;
    var metrics = {};
    var stopped = false;
    var sent = false;
    if (['home', 'product', 'listing', 'content'].indexOf(scope) === -1 || !api || !window.fetch) return;

    function consent() {
        try {
            var match = document.cookie.match(/(?:^|;\s*)CCPCONSENT=([^;]*)/);
            var value = match && JSON.parse(decodeURIComponent(match[1]));
            return !!(value && value.v === 1 && value.a === 1);
        } catch (ignored) { return false; }
    }

    if (!consent()) return;
    var endpoint = new URL('index.php?route=extension/analytics/codecart_vitals/collect', document.baseURI);
    if (endpoint.origin !== location.origin) return;
    window.addEventListener('codecart:consent', function () {
        if (!consent()) { stopped = true; metrics = {}; }
    });

    function capture(metric) {
        if (stopped || sent) return;
        if (!consent()) { stopped = true; metrics = {}; return; }
        if (['LCP', 'INP', 'CLS'].indexOf(metric.name) === -1 || !Number.isFinite(metric.value) || metric.value < 0) return;
        metrics[metric.name] = metric.value;
    }

    function flush() {
        if (sent || stopped) return;
        sent = true;
        if (!consent()) { stopped = true; metrics = {}; return; }
        if (!Object.keys(metrics).length) return;
        var body = JSON.stringify({scope: scope, metrics: metrics});
        metrics = {};
        // This payload contains no URL, interaction target, identifier or browser metadata.
        // Suppress referrer; server checks origin and affirmative consent again.
        window.fetch(endpoint.href, {method: 'POST', credentials: 'same-origin', mode: 'same-origin',
            headers: {'Content-Type': 'application/json'}, body: body, keepalive: true,
            cache: 'no-store', referrerPolicy: 'no-referrer'}).catch(function () {});
    }

    // The pinned standard library finalizes records in capture-phase visibility handlers.
    // Report the latest known measurements once, after those handlers, on first hidden.
    // Missing INP (no interaction/unsupported browser) remains absent.
    api.onLCP(capture, {reportAllChanges: true});
    api.onINP(capture, {reportAllChanges: true});
    api.onCLS(capture, {reportAllChanges: true});
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') flush();
    });
    // Chromium can fire pagehide while the document is still visible. The library
    // finalizes pending INP on hidden visibilitychange, so an early pagehide send
    // would discard genuine observations. A missing visibility event drops a sample.
    window.addEventListener('pageshow', function (event) {
        if (event.persisted && !stopped && consent()) { sent = false; metrics = {}; }
    });
}());
