const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.join(__dirname, '../upload/catalog/view/javascript');
const script = fs.readFileSync(path.join(root, 'codecart/analytics/ga4-ecommerce.js'), 'utf8');
const jquery = fs.readFileSync(path.join(root, 'jquery/jquery-3.8.0.min.js'), 'utf8');

(async () => {
    const browser = await chromium.launch(process.env.GA4_BROWSER_PATH ? {executablePath:process.env.GA4_BROWSER_PATH,args:['--no-sandbox']} : {});
    try {
        const context = await browser.newContext();
        let tagRequests = 0;
        const tagReferrers = [];
        let mode = 'view';
        let store = 1;
        const event = (name, transaction, id) => ({
            event:name,id,params:{currency:'DKK',value:150,items:[{item_id:'5',quantity:2,price:75}],...(transaction ? {transaction_id:transaction} : {})}
        });
        await context.route('**/*', async route => {
            const url = new URL(route.request().url());
            if (url.hostname === 'www.googletagmanager.com' && url.pathname === '/gtag/js') {
                tagRequests++;
                tagReferrers.push(route.request().headers().referer);
                return route.fulfill({contentType:'application/javascript',body:'/* external tag mocked */'});
            }
            if (url.hostname !== 'ga4.test') return route.abort();
            if (url.pathname === '/ga4.js') return route.fulfill({contentType:'application/javascript',body:script});
            if (url.pathname === '/jquery.js') return route.fulfill({contentType:'application/javascript',body:jquery});
            if (url.pathname === '/add') return route.fulfill({contentType:'application/json',body:JSON.stringify({success:'Added',codecart_ga4:event('add_to_cart',null,'evt1')})});
            if (url.pathname === '/failed-add') return route.fulfill({contentType:'application/json',body:JSON.stringify({error:'Failed',codecart_ga4:event('add_to_cart',null,'evt2')})});
            const config = JSON.stringify({id:'G-TEST12345',store,events:[mode === 'purchase' ? event('purchase','cc-store-'+store+'-123') : event('view_item')]});
            return route.fulfill({contentType:'text/html',body:'<!doctype html><html><head><title>PRIVATE-TITLE</title><script src="/jquery.js"></script><script defer src="/ga4.js" data-cc-ga4=\''+config+'\'></script></head><body></body></html>'});
        });
        const page = await context.newPage();
        const getEvents = () => page.evaluate(() => (window.dataLayer || []).map(x => Array.from(x)).filter(x => x[0] === 'event'));
        const consent = (a,m) => page.evaluate(([a,m]) => {
            document.cookie='CCPCONSENT='+encodeURIComponent(JSON.stringify({v:1,a,m}))+'; path=/; SameSite=Lax';
            window.dispatchEvent(new CustomEvent('codecart:consent'));
        }, [a,m]);
        const add = url => page.evaluate(url => new Promise(resolve => window.jQuery.ajax({url,dataType:'json'}).always(() => setTimeout(resolve,0))),url);
        await page.goto('https://ga4.test/shop?email=PRIVATE-EMAIL');
        assert.equal(tagRequests,0);
        assert.equal((await getEvents()).length,0);
        await consent(0,1);
        assert.equal(tagRequests,0);
        await add('/add');
        assert.equal((await getEvents()).length,0);
        await consent(1,0);
        await page.waitForFunction(() => window.dataLayer && window.dataLayer.length >= 5);
        // Wait for only the intercepted tag request, never a real network call.
        await page.waitForLoadState('networkidle');
        assert.equal(tagRequests,1);
        assert.deepEqual(tagReferrers,[undefined]);
        assert.deepEqual((await getEvents()).map(x=>x[1]),['page_view','view_item']);
        assert.ok(!JSON.stringify(await getEvents()).includes('PRIVATE-'));
        await add('/failed-add');
        assert.equal((await getEvents()).length,2);
        await add('/add');
        await add('/add');
        assert.equal((await getEvents()).filter(x=>x[1]==='add_to_cart').length,1);
        await consent(0,0);
        assert.equal(await page.evaluate(()=>window['ga-disable-G-TEST12345']),true);
        assert.equal(await page.evaluate(()=>Array.from(window.dataLayer.at(-1))[2].analytics_storage),'denied');
        await add('/add');
        assert.equal((await getEvents()).length,3);
        await consent(1,0);
        assert.equal(await page.evaluate(()=>window['ga-disable-G-TEST12345']),false);
        assert.equal(tagRequests,1);
        assert.equal((await getEvents()).length,3);
        mode = 'purchase';
        await page.goto('https://ga4.test/shop/success');
        assert.equal((await getEvents()).filter(x=>x[1]==='purchase').length,1);
        await page.reload();
        assert.equal((await getEvents()).filter(x=>x[1]==='purchase').length,0);
        store=2;
        await page.reload();
        assert.equal((await getEvents()).filter(x=>x[1]==='purchase').length,1);
        await consent(0,0);
        await page.reload();
        assert.equal((await getEvents()).length,0);
        await consent(1,0);
        assert.equal((await getEvents()).filter(x=>x[1]==='purchase').length,0);
        console.log('PASS real Chromium: consent before tag load, grant/revoke/regrant, failed and successful AJAX cart, dedup purchase reload, store isolation and sanitized URLs.');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
