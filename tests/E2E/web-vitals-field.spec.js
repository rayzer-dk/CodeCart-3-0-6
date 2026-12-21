const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../../upload/catalog/view/javascript/codecart/web-vitals');

test('pinned web-vitals reports browser observations with no URL or identifier', async ({ context, page, browserName, baseURL }) => {
    test.skip(browserName !== 'chromium', 'InteractionTiming and layout-shift entries vary by browser');
    const origin = new URL(baseURL).origin;
    const endpoint = origin + '/index.php?route=extension/analytics/codecart_vitals/collect';
    const fixture = origin + '/__cc-vitals-fixture';
    const destination = origin + '/__cc-vitals-destination';
    await context.addCookies([{ name:'CCPCONSENT', value:encodeURIComponent(JSON.stringify({v:1,a:1,m:0})), url:origin }]);
    await context.route(origin + '/catalog/view/javascript/codecart/web-vitals/**', async route => {
        const name = new URL(route.request().url()).pathname.split('/web-vitals/')[1];
        if (!['v5.1.0/web-vitals.iife.js','collector.js'].includes(name)) { await route.abort(); return; }
        await route.fulfill({ contentType:'application/javascript', body:fs.readFileSync(path.join(root,name),'utf8') });
    });
    let sent = [];
    await context.route(endpoint, async route => {
        sent.push({body:route.request().postDataJSON(),headers:route.request().headers()});
        await route.fulfill({contentType:'application/json',body:'{"accepted":true}'});
    });
    await context.route(fixture, route => route.fulfill({ contentType:'text/html', body:`<!doctype html>
<html><head><meta name="viewport" content="width=device-width, initial-scale=1"><base href="${origin}/">
<script>
window.observed={lcp:false,shift:false,click:false};
new PerformanceObserver(list=>{if(list.getEntries().length) observed.lcp=true;}).observe({type:'largest-contentful-paint',buffered:true});
new PerformanceObserver(list=>{if(list.getEntries().some(e=>!e.hadRecentInput && e.value>0)) observed.shift=true;}).observe({type:'layout-shift',buffered:true});
new PerformanceObserver(list=>{if(list.getEntries().some(e=>e.interactionId && e.duration>=40)) observed.click=true;}).observe({type:'event',buffered:true,durationThreshold:16});
</script>
<script defer src="catalog/view/javascript/codecart/web-vitals/v5.1.0/web-vitals.iife.js"></script>
<script defer src="catalog/view/javascript/codecart/web-vitals/collector.js" data-cc-vitals-scope="home"></script></head>
<body><h1 style="font-size:36px">Field metric fixture</h1><p id="shift" style="font-size:23px;background:#dcecff;width:75%;height:90px">Layout shift content visible in the viewport</p>
<button id="interaction" onclick="const end=performance.now()+120;while(performance.now()<end){};this.textContent='Done'">Measure trusted interaction</button></body></html>`}));
    await context.route(destination, route => route.fulfill({contentType:'text/html',body:'<!doctype html><title>Next page</title>Next page'}));
    await page.goto(fixture);
    await page.waitForFunction(() => window.observed.lcp);
    await page.evaluate(() => { document.getElementById('shift').style.transform='none'; document.getElementById('shift').style.marginTop='160px'; });
    await page.waitForFunction(() => window.observed.shift);
    await page.locator('#interaction').click();
    await page.waitForFunction(() => window.observed.click);
    await page.goto(destination);
    await expect.poll(() => sent.length).toBe(1);
    expect(Object.keys(sent[0].body).sort()).toEqual(['metrics','scope']);
    expect(sent[0].body.scope).toBe('home');
    expect(sent[0].body.metrics.LCP).toBeGreaterThan(0);
    expect(sent[0].body.metrics.INP).toBeGreaterThanOrEqual(40);
    expect(sent[0].body.metrics.CLS).toBeGreaterThan(0);
    expect(sent[0].headers.referer).toBeUndefined();
});
