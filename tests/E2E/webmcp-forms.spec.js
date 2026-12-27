const { test, expect, chromium } = require('@playwright/test');
const path = require('node:path');

const asset = path.resolve(__dirname, '../../upload/catalog/view/javascript/codecart/webmcp-forms.js');
const origin = 'http://localhost:39999';
const storefront = `<!doctype html><html><body>
<header><div id="search" data-codecart-webmcp="quick-search" data-webmcp-action="/index.php?route=product/search&amp;language=uk-ua">
<input type="text" name="search"><button type="button" onclick="window.manualSearch=(window.manualSearch||0)+1">Search</button></div></header>
<div id="product-search"><div data-codecart-webmcp="advanced-search" data-webmcp-action="/uk/search">
<input type="text" name="search"><select name="category_id"><option value="0">All</option><option value="2">Pumps</option></select>
<label><input name="sub_category" type="checkbox" value="1">Subcategories</label><label><input name="description" type="checkbox" value="1">Description</label>
<input type="button" id="button-search" value="Search"></div></div>
<section class="ccp-filter-module" data-filter-action="/category?sort=name">
<div data-codecart-webmcp="category-filter"><label><input name="filter[]" type="checkbox" value="1">Pumps</label><label><input name="filter[]" type="checkbox" value="2">Diesel</label><button type="button">Filter</button></div></section>
<form id="account"><input name="password" type="password"></form></body></html>`;

async function setup(page, html=storefront) {
  await page.route(origin+'/**', route => route.fulfill({ contentType: 'text/html', body: html }));
  await page.goto(origin+'/');
}

test('does not alter unsupported browsers or private forms', async ({page}) => {
  await setup(page);
  await page.evaluate(() => { Object.defineProperty(document, 'modelContext', {value: undefined, configurable: true}); Object.defineProperty(window, 'toolManager', {value: undefined, configurable: true}); });
  await page.addScriptTag({path: asset});
  await expect(page.locator('header div[data-codecart-webmcp]')).toHaveCount(1);
  await expect(page.locator('form[toolname]')).toHaveCount(0);
});

test('only known public controls are enhanced and normal clicks still work', async ({page}) => {
  await setup(page);
  await page.evaluate(() => { if (!document.modelContext && !window.toolManager) Object.defineProperty(document, 'modelContext', {value: {}, configurable: true}); });
  await page.addScriptTag({path: asset});
  await expect(page.locator('form[toolname]')).toHaveCount(3);
  await expect(page.locator('#account')).not.toHaveAttribute('toolname', /.+/);
  await page.locator('header button').click();
  expect(await page.evaluate(() => window.manualSearch)).toBe(1);
  await page.locator('header form').evaluate(form => form.requestSubmit());
  expect(await page.evaluate(() => window.manualSearch)).toBe(2);
  await page.addScriptTag({path: asset});
  await expect(page.locator('form[toolname]')).toHaveCount(3);
});

test('foreign targets and injected sensitive controls are not exposed', async ({page}) => {
  await setup(page, storefront.replace('/index.php?route=product/search&amp;language=uk-ua', 'https://other.invalid/search').replace('<select name="category_id">', '<input type="password" name="password"><select name="category_id">'));
  await page.evaluate(() => { if (!document.modelContext && !window.toolManager) Object.defineProperty(document, 'modelContext', {value: {}, configurable: true}); });
  await page.addScriptTag({path: asset});
  await expect(page.locator('form[toolname]')).toHaveCount(1);
  await expect(page.locator('form[toolname="codecart_filter_category"]')).toHaveCount(1);
});

test.describe('native WebMCP registrations and agent navigation', () => {
  for (const [tool, input, pathname, query] of [
    ['codecart_open_search_results', {search:'pump & oil'}, '/index.php', {search:'pump & oil',route:'product/search',language:'uk-ua'}],
    ['codecart_refine_search_results', {search:'pump',category_id:'2',description:true}, '/uk/search',{search:'pump',category_id:'2',description:'true'}],
    ['codecart_filter_category', {'filter[]':['2','1']}, '/category',{sort:'name',filter:'1,2'}]
  ]) {
    test(tool, async ({browserName}, testInfo) => {
      test.skip(browserName !== 'chromium', 'Chrome WebMCP is experimental');
      const browser = await chromium.launch({args:['--enable-features=WebMCP,WebMCPTesting,DevToolsWebMCPSupport'], ...(process.env.CODECART_E2E_CHROME_BIN ? {executablePath:process.env.CODECART_E2E_CHROME_BIN} : {})});
      try {
      const {viewport, isMobile, hasTouch} = testInfo.project.use;
      const page = await browser.newPage({viewport,isMobile,hasTouch});
      const cdp=await page.context().newCDPSession(page);
      const issues=[];
      cdp.on('Audits.issueAdded', event=>{
        const type=event.issue.details.genericIssueDetails?.errorType;
        if (type?.startsWith('FormModelContext')) issues.push(type);
      });
      await cdp.send('Audits.enable');
      await setup(page);
      test.skip(!await page.evaluate(() => !!document.modelContext?.getTools && !!document.modelContext?.executeTool), 'Browser does not implement native WebMCP');
      await page.addScriptTag({path:asset});
      const schema = await page.evaluate(async name => {
        const registered=await document.modelContext.getTools();
        return registered.find(item=>item.name===name)?.inputSchema;
      }, tool);
      expect(schema.type).toBe('object');
      if (tool==='codecart_filter_category') expect(schema.properties['filter[]'].type).toBe('array');
      const navigation=page.waitForURL(url=>url.pathname===pathname && Object.entries(query).every(([k,v])=>url.searchParams.get(k)===v));
      const executed=page.evaluate(async ({tool,input}) => {
        const registered=await document.modelContext.getTools();
        return document.modelContext.executeTool(registered.find(item=>item.name===tool),input);
      }, {tool,input});
      await Promise.all([navigation,executed]);
      expect(issues).toEqual([]);
      } finally { await browser.close(); }
    });
  }
});
