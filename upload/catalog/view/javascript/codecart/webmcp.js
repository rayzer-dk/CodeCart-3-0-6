(function () {
    'use strict';

    const script = document.currentScript;
    if (!window.isSecureContext || window.top !== window || !script || window.__CodeCartCoreWebMCPRegistration) {
        return;
    }

    // ToolManager is the newer draft registration API; modelContext remains
    // supported by older Chromium origin-trial builds.
    const manager = window.toolManager;
    const modern = manager && typeof manager.registerTool === 'function';
    const context = modern ? manager : document.modelContext;
    if (!context || typeof context.registerTool !== 'function') {
        return;
    }

    let endpoint;
    try {
        const address = new URL(script.src).searchParams.get('endpoint');
        if (!address) return;
        endpoint = new URL(address, window.location.href);
    } catch (error) {
        return;
    }
    if (endpoint.origin !== window.location.origin) {
        return;
    }

    const name = 'codecart_search_public_catalog';
    const description = 'Find publicly listed products in this store and return their names and product page links.';
    const inputSchema = {
        type: 'object',
        properties: {
            query: {
                type: 'string',
                minLength: 2,
                maxLength: 64,
                description: 'A product name or model.'
            }
        },
        required: ['query'],
        additionalProperties: false
    };
    const outputSchema = {
        type: 'object',
        properties: {
            products: {
                type: 'array',
                maxItems: 8,
                items: {
                    type: 'object',
                    properties: { name: { type: 'string' }, url: { type: 'string' } },
                    required: ['name', 'url'],
                    additionalProperties: false
                }
            },
            error: { type: 'string', enum: ['invalid_query', 'rate_limited', 'unavailable'] }
        },
        oneOf: [{ required: ['products'] }, { required: ['error'] }],
        additionalProperties: false
    };

    async function execute(input, { signal } = {}) {
        const query = input && typeof input.query === 'string' ? input.query.trim().replace(/\s+/g, ' ') : '';
        const length = Array.from(query).length;
        if (length < 2 || length > 64 || !/[\p{L}\p{N}]/u.test(query)) {
            return { error: 'invalid_query' };
        }
        const url = new URL(endpoint);
        url.searchParams.set('q', query);
        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                mode: 'same-origin',
                redirect: 'error',
                signal
            });
            if (response.status === 429) return { error: 'rate_limited' };
            if (!response.ok) return { error: 'unavailable' };
            const payload = await response.json();
            if (!payload || !Array.isArray(payload.products)) return { error: 'unavailable' };
            const products = payload.products.slice(0, 8);
            if (products.some(product => !product || typeof product.name !== 'string' || typeof product.url !== 'string')) {
                return { error: 'unavailable' };
            }
            return { products: products.map(product => ({ name: product.name, url: product.url })) };
        } catch (error) {
            if (signal?.aborted || error?.name === 'AbortError') throw error;
            return { error: 'unavailable' };
        }
    }

    const tool = modern ? {
        name,
        naturalLanguageProperties: {
            description,
            inputSchema,
            outputSchema,
            annotations: { effectHint: 'none', outputTrustHint: 'untrusted', audienceHint: 'user' }
        },
        execute
    } : {
        name,
        description,
        inputSchema,
        annotations: { readOnlyHint: true, untrustedContentHint: true },
        execute
    };
    // A policy rejection is terminal for this registration; never register a
    // second copy via a different API after failure.
    const registration = Promise.resolve().then(() => context.registerTool(tool));
    window.__CodeCartCoreWebMCPRegistration = registration;
    registration.catch(() => {});
    if (typeof context.waitForToolsUntil === 'function') {
        try {
            Promise.resolve(context.waitForToolsUntil(registration.catch(() => {}))).catch(() => {});
        } catch (error) {}
    }
})();
