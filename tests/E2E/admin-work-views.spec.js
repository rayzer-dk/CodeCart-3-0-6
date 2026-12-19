const { test, expect } = require('@playwright/test');
const path = require('node:path');

const home = 'https://codecart-views.test/admin/index.php';
const product = 'catalog/product';
const view = home + '?route=' + product + '&user_token=first&filter_quantity_max=3&sort=p.quantity&order=ASC&page=2';

test.beforeEach(async ({ page }) => {
  const sources = {
    '/jquery.js': 'view/javascript/jquery/jquery-3.8.0.min.js',
    '/ui.js': 'view/javascript/codecart-admin-ui.js',
    '/palette.css': 'view/stylesheet/stylesheet.css'
  };
  await page.route('https://codecart-views.test/**', async (route) => {
    const url = new URL(route.request().url());
    if (sources[url.pathname]) {
      return route.fulfill({ path: path.resolve(__dirname, '../../upload/admin', sources[url.pathname]) });
    }
    const token = url.searchParams.get('user_token') === 'first' ? 'first' : 'fresh';
    const edit = url.searchParams.get('route') === product + '/edit';
    const list = edit ? new URL(view) : new URL(url);
    const editor = new URL(list);
    editor.searchParams.set('route', product + '/edit');
    editor.searchParams.set('product_id', '123');
    await route.fulfill({
      contentType: 'text/html',
      body: `<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">
        <link rel="stylesheet" href="/palette.css"><script src="/jquery.js"></script><script src="/ui.js"></script>
        <header id="header" data-ccp-workspace-user="7"><ul><li class="ccp-palette-menu"><a href="#">Quick nav</a></li></ul></header>
        <ul id="menu"><li><a href="${home}?route=${product}&amp;user_token=${token}">Products</a></li></ul>
        <div style="height:1300px"></div><div id="content">${edit ? `<a href="${list.href}">Cancel</a>` : `<a href="${editor.href}">Edit</a>`}</div>`
    });
  });
});

test('pinned product view keeps filters, ordering and page but uses live session token', async ({page}) => {
  await page.goto(view);
  await page.locator('#header a').click();
  await page.getByRole('button', {name:'Pin this view', exact:true}).click();
  await expect(page.getByRole('option', {name:/Pinned view.*Products/})).toBeVisible();
  expect(await page.evaluate(() => JSON.stringify(localStorage))).not.toContain('first');
  await page.goto(home + '?route=common/dashboard&user_token=fresh');
  await page.locator('#header a').click();
  await page.getByRole('option', {name:/Pinned view.*Products/}).click();
  await page.waitForURL(target => target.searchParams.get('route') === product);
  const url = new URL(page.url());
  for (const [key, value] of new URL(view).searchParams) {
    expect(url.searchParams.get(key), key).toBe(key === 'user_token' ? 'fresh' : value);
  }
  await page.locator('#header a').click();
  await page.getByRole('button', {name:'Unpin this view', exact:true}).click();
  await expect(page.getByRole('option', {name:/Pinned view.*Products/})).toHaveCount(0);
});

test('private text filters cannot be pinned; returning from an editor restores the list position', async ({page}) => {
  await page.goto(home + '?route=sale/order&user_token=fresh&filter_email=private%40example.test');
  await page.locator('#header a').click();
  await expect(page.getByRole('button', {name:'Pin this view', exact:true})).toHaveCount(0);
  expect(await page.evaluate(() => JSON.stringify(localStorage))).not.toContain('private');
  await page.goto(view);
  await page.evaluate(() => window.scrollTo(0, 900));
  const position = await page.evaluate(() => window.scrollY);
  await page.getByRole('link', {name:'Edit'}).click();
  await page.getByRole('link', {name:'Cancel'}).click();
  await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThanOrEqual(position);
});
