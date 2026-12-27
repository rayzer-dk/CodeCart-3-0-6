import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { describe, it, expect, vi } from 'vitest';

const source = readFileSync(new URL('../../upload/catalog/view/javascript/codecart/webmcp.js', import.meta.url), 'utf8');
const registration = () => ({ registerTool: vi.fn(async () => {}), waitForToolsUntil: vi.fn() });
function browser({ current, legacy, secure = true, embedded = false, foreign = false, badEndpoint = false, script = true, fetcher } = {}) {
    const location = new URL('https://shop.example/store/');
    const endpoint = badEndpoint ? 'https://[' : foreign ? 'https://other.example/search' : 'https://shop.example/store/index.php?route=extension/module/codecart_ai_ready';
    const window = { isSecureContext: secure, location, toolManager: current };
    window.top = embedded ? {} : window;
    const document = { modelContext: legacy, currentScript: script ? { src: location.href + 'webmcp.js?endpoint=' + encodeURIComponent(endpoint) } : null };
    const fetch = fetcher || vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ products: [{ name: 'Pump', url: 'https://shop.example/store/pump' }] }) }));
    const launch = () => runInNewContext(source, { window, document, URL, fetch });
    launch();
    return { window, document, fetch, launch, ready: () => window.__CodeCartCoreWebMCPRegistration };
}

describe('WebMCP public catalog registration', () => {
    it('uses the Dec 2026 ToolManager shape and waits on the same manager', async () => {
        const current = registration(), legacy = registration();
        const b = browser({ current, legacy });
        await b.ready();
        expect(current.registerTool).toHaveBeenCalledTimes(1);
        expect(legacy.registerTool).not.toHaveBeenCalled();
        const tool = current.registerTool.mock.calls[0][0];
        expect(tool.name).toBe('codecart_search_public_catalog');
        expect(tool.naturalLanguageProperties.description).toMatch(/publicly listed/);
        expect(tool.naturalLanguageProperties.inputSchema.required).toEqual(['query']);
        expect(tool.naturalLanguageProperties.outputSchema.properties.products.items.required).toEqual(['name', 'url']);
        expect(tool.naturalLanguageProperties.annotations).toEqual({ effectHint: 'none', outputTrustHint: 'untrusted', audienceHint: 'user' });
        expect(current.waitForToolsUntil).toHaveBeenCalledTimes(1);
        expect(legacy.waitForToolsUntil).not.toHaveBeenCalled();
        b.launch();
        await b.ready();
        expect(current.registerTool).toHaveBeenCalledTimes(1);
    });
    it('retains the document.modelContext origin-trial contract', async () => {
        const legacy = registration();
        const b = browser({ legacy });
        await b.ready();
        const tool = legacy.registerTool.mock.calls[0][0];
        expect(tool.description).toMatch(/publicly listed/);
        expect(tool.inputSchema.required).toEqual(['query']);
        expect(tool.annotations).toEqual({ readOnlyHint: true, untrustedContentHint: true });
        expect(legacy.waitForToolsUntil).toHaveBeenCalledTimes(1);
        await expect(tool.execute({ query: 'pump' })).resolves.toEqual({ products: [{ name: 'Pump', url: 'https://shop.example/store/pump' }] });
    });
    it('uses legacy only if the new registration capability is missing', async () => {
        const legacy = registration();
        const b = browser({ current: {}, legacy });
        await b.ready();
        expect(legacy.registerTool).toHaveBeenCalledTimes(1);
    });
    it('does not retry through legacy when the new API rejects registration', async () => {
        const current = registration(), legacy = registration();
        current.registerTool.mockRejectedValue(new Error('registration disallowed'));
        const b = browser({ current, legacy });
        await b.ready().catch(() => {});
        expect(current.registerTool).toHaveBeenCalledTimes(1);
        expect(legacy.registerTool).not.toHaveBeenCalled();
    });
    it.each([{secure:false},{embedded:true},{foreign:true},{badEndpoint:true},{script:false}])('does not expose tools for unsafe/unavailable setup %j', async opts => {
        const current = registration(), legacy = registration();
        const b = browser({ current, legacy, ...opts });
        await b.ready();
        expect(current.registerTool).not.toHaveBeenCalled();
        expect(legacy.registerTool).not.toHaveBeenCalled();
        expect(b.fetch).not.toHaveBeenCalled();
    });
    it('returns bounded schema-compatible results and expected errors', async () => {
        const current = registration();
        const fetcher = vi.fn()
            .mockResolvedValueOnce({ ok: true, status: 200, json: async () => ({ products: Array.from({length: 10}, (_, i) => ({name: 'Product ' + i, url: 'https://shop.example/p/' + i, ignored: true})) }) })
            .mockResolvedValueOnce({ ok:false,status:429 })
            .mockResolvedValueOnce({ ok:true,status:200,json:async()=>({unexpected:true}) })
            .mockRejectedValueOnce(new Error('network'));
        const b = browser({ current, fetcher });
        await b.ready();
        const execute = current.registerTool.mock.calls[0][0].execute;
        await expect(execute({query:'!'})).resolves.toEqual({error:'invalid_query'});
        expect(fetcher).not.toHaveBeenCalled();
        const result = await execute({query:'  test    pump '});
        expect(result.products).toHaveLength(8);
        expect(Object.keys(result.products[0])).toEqual(['name','url']);
        const [url, options] = fetcher.mock.calls[0];
        expect(url.origin).toBe('https://shop.example');
        expect(url.searchParams.get('q')).toBe('test pump');
        expect(options.mode).toBe('same-origin');
        expect(options.redirect).toBe('error');
        await expect(execute({query:'pump'})).resolves.toEqual({error:'rate_limited'});
        await expect(execute({query:'pump'})).resolves.toEqual({error:'unavailable'});
        await expect(execute({query:'pump'})).resolves.toEqual({error:'unavailable'});
    });
    it('forwards browser cancellation rather than hiding an abort', async () => {
        const current = registration(), controller = new AbortController();
        const fetcher = vi.fn(async (_url, {signal}) => { expect(signal).toBe(controller.signal); throw new DOMException('Aborted', 'AbortError'); });
        const b = browser({ current, fetcher });
        await b.ready();
        const execute = current.registerTool.mock.calls[0][0].execute;
        controller.abort();
        await expect(execute({query:'pump'}, {signal:controller.signal})).rejects.toMatchObject({name:'AbortError'});
    });
});
