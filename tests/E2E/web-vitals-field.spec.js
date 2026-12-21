const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
const http = require('node:http');
const path = require('node:path');
const root = path.resolve(__dirname, '../../upload/catalog/view/javascript/codecart/web-vitals');

test('pinned web-vitals reports browser observations with no URL or identifier', async ({ page, browserName }) => {
    test.skip(browserName !== 'chromium', 'InteractionTiming and layout-shift entries vary by browser');
    const collectorPath = '/index.php?route=extension/analytics/codecart_vitals/collect';
    const assetPrefix = '/catalog/view/javascript/codecart/web-vitals/';
    const assets = ['v5.1.0/web-vitals.iife.js', 'collector.js'];
    const sent = [];
    // A real loopback server is needed: intercepted navigation can drop an
    // unload/keepalive fetch before it reaches a Playwright route handler.
    const server = http.createServer((request, response) => {
        if (request.method === 'POST' && request.url === collectorPath) {
            let raw = '';
            request.on('data', chunk => {
                raw += chunk.toString();
                if (raw.length > 512) request.destroy();
            });
            request.on('end', () => {
                try {
                    sent.push({body:JSON.parse(raw),headers:request.headers});
                    response.setHeader('Content-Type','application/json');
                    response.end('{"accepted":true}');
                } catch (error) {
                    response.statusCode = 400;
                    response.end('{"accepted":false}');
                }
            });
            return;
        }
        if (request.method !== 'GET') { response.statusCode = 405; response.end(); return; }
        if (request.url.startsWith(assetPrefix)) {
            const name = request.url.slice(assetPrefix.length);
            if (!assets.includes(name)) { response.statusCode = 404; response.end(); return; }
            response.setHeader('Content-Type','application/javascript');
            response.end(fs.readFileSync(path.join(root,name),'utf8'));
            return;
        }
        response.setHeader('Content-Type','text/html');
        if (request.url === '/__cc-vitals-destination') {
            response.end('<!doctype html><title>Next page</title>Next page');
            return;
        }
        if (request.url !== '/__cc-vitals-fixture') { response.statusCode = 404; response.end(); return; }
        response.setHeader('Set-Cookie','CCPCONSENT='+encodeURIComponent(JSON.stringify({v:1,a:1,m:0}))+'; Path=/; SameSite=Lax');
        response.end(`<!doctype html>
<html><head><meta name="viewport" content="width=device-width, initial-scale=1"><base href="/">
<script>
window.observed={lcp:false,shift:false,click:false,viewportChangedAt:performance.now()};
addEventListener('resize',()=>{observed.viewportChangedAt=performance.now();});
if(window.visualViewport) visualViewport.addEventListener('resize',()=>{observed.viewportChangedAt=performance.now();});
new PerformanceObserver(list=>{if(list.getEntries().length) observed.lcp=true;}).observe({type:'largest-contentful-paint',buffered:true});
new PerformanceObserver(list=>{if(list.getEntries().some(e=>!e.hadRecentInput && e.value>0)) observed.shift=true;}).observe({type:'layout-shift',buffered:true});
new PerformanceObserver(list=>{if(list.getEntries().some(e=>e.interactionId && e.duration>=40)) observed.click=true;}).observe({type:'event',buffered:true,durationThreshold:16});
</script>
<script defer src="catalog/view/javascript/codecart/web-vitals/v5.1.0/web-vitals.iife.js"></script>
<script defer src="catalog/view/javascript/codecart/web-vitals/collector.js" data-cc-vitals-scope="home"></script></head>
<body><h1 style="font-size:36px">Field metric fixture</h1><p id="shift" style="font-size:23px;background:#dcecff;width:75%;height:90px">Layout shift content visible in the viewport</p>
<button id="interaction" onclick="const end=performance.now()+120;while(performance.now()<end){};this.textContent='Done'">Measure trusted interaction</button></body></html>`);
    });
    try {
        await new Promise((resolve,reject) => {
            server.once('error',reject);
            server.listen(0,'127.0.0.1',resolve);
        });
        const origin = 'http://127.0.0.1:'+server.address().port;
        await page.goto(origin+'/__cc-vitals-fixture');
        expect(await page.evaluate(() => typeof window.webVitals?.onLCP)).toBe('function');
        await page.waitForFunction(() => window.observed.lcp);
        // Mobile emulation can initially resize the viewport. CLS excludes shifts during
        // the 500ms recent-input window; wait for stable viewport geometry first.
        await page.waitForFunction(() => performance.now()-window.observed.viewportChangedAt>600);
        await page.evaluate(() => { document.getElementById('shift').style.marginTop='160px'; });
        await page.waitForFunction(() => window.observed.shift);
        if (await page.evaluate(() => navigator.maxTouchPoints>0)) await page.locator('#interaction').tap();
        else await page.locator('#interaction').click();
        await page.waitForFunction(() => window.observed.click);
        // Allow the library's queued idle processing to finish the observed interaction.
        await page.evaluate(() => new Promise(resolve => window.requestIdleCallback ? window.requestIdleCallback(resolve,{timeout:1000}) : setTimeout(resolve,0)));
        await page.goto(origin+'/__cc-vitals-destination');
        await expect.poll(() => sent.length).toBe(1);
        expect(Object.keys(sent[0].body).sort()).toEqual(['metrics','scope']);
        expect(sent[0].body.scope).toBe('home');
        expect(sent[0].body.metrics.LCP).toBeGreaterThan(0);
        expect(sent[0].body.metrics.INP).toBeGreaterThanOrEqual(40);
        expect(sent[0].body.metrics.CLS).toBeGreaterThan(0);
        expect(sent[0].headers.origin).toBe(origin);
        expect(sent[0].headers.referer).toBeUndefined();
    } finally {
        if (server.listening) {
            const closed = new Promise(resolve => server.close(resolve));
            server.closeAllConnections();
            await closed;
        }
    }
});
