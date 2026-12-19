const { test, expect } = require('@playwright/test');

async function addToCartAndAssertSingleInfo(page, action) {
  const isRoute = (request, route, method) =>
    new URL(request.url()).searchParams.get('route') === route && request.method() === method;
  await page.waitForFunction(() => window.jQuery && window.jQuery.active === 0);
  let infoRequests = 0;
  const onRequest = request => {
    if (isRoute(request, 'common/cart/info', 'GET')) infoRequests++;
  };
  page.on('request', onRequest);
  try {
    const [add, info] = await Promise.all([
      page.waitForResponse(response => isRoute(response.request(), 'checkout/cart/add', 'POST')),
      page.waitForResponse(response => isRoute(response.request(), 'common/cart/info', 'GET')),
      action(),
    ]);
    expect(add.ok()).toBe(true);
    const result = await add.json();
    expect(result.success, JSON.stringify(result)).toBeTruthy();
    expect(info.ok()).toBe(true);
    await page.waitForFunction(() => window.jQuery.active === 0);
    expect(infoRequests).toBe(1);
  } finally {
    page.off('request', onRequest);
  }
}

test('storefront renders the CodeCart home page', async ({ page }) => {
  const response = await page.goto('/');
  expect(response).not.toBeNull();
  expect(response.ok()).toBe(true);
  await expect(page.locator('#common-home #content')).toBeVisible();
  await expect(page).toHaveTitle(/\S/);
  const html = await page.locator('body').innerText();
  expect(html).not.toMatch(/Fatal error|Uncaught Exception|mysqli_sql_exception/i);
});

test('phone header aligns search and cart above the full-width catalog', async ({ page, isMobile }) => {
  test.skip(!isMobile, 'Phone viewport');
  await page.goto('/');

  const search = page.locator('#search');
  const cart = page.locator('#cart > .ccp-cart-trigger');
  const catalog = page.locator('#menu .ccp-mobile-catalog-button');
  await expect(cart.locator('.ccp-cart-mobile-label')).toBeVisible();
  const [searchBox, cartBox, catalogBox] = await Promise.all([search.boundingBox(), cart.boundingBox(), catalog.boundingBox()]);
  expect(Math.abs(searchBox.y - cartBox.y)).toBeLessThan(1);
  expect(cartBox.x).toBeGreaterThan(searchBox.x + searchBox.width);
  expect(catalogBox.y).toBeGreaterThanOrEqual(cartBox.y + cartBox.height);
  expect(Math.abs(catalogBox.width - (cartBox.x + cartBox.width - searchBox.x))).toBeLessThan(1);

  await catalog.click();
  await expect(page.locator('#ccp-mobile-catalog-body')).toBeVisible();
  await page.locator('.ccp-mobile-drawer-close').click();
  await expect(page.locator('#ccp-mobile-catalog-body')).toBeHidden();
});

test('a purchasable product can be added to the guest cart', async ({ page }) => {
  const id = process.env.E2E_PRODUCT_ID;
  if (!id || !/^\d+$/.test(id)) {
    throw new Error('E2E_PRODUCT_ID must identify a seeded, in-stock QA product.');
  }

  const response = await page.goto('/index.php?route=product/product&product_id=' + id);
  expect(response).not.toBeNull();
  expect(response.ok()).toBe(true);
  await expect(page.locator('#product-product h1')).toBeVisible();
  await expect(page.locator('#button-cart')).toBeVisible();

  await addToCartAndAssertSingleInfo(page, () => page.locator('#button-cart').click());

  const cartPage = await page.goto('/index.php?route=checkout/cart');
  expect(cartPage).not.toBeNull();
  expect(cartPage.ok()).toBe(true);
  await expect(page.locator('#content input[name^="quantity"]')).toHaveCount(1);
});

test('catalog cart add fetches mini-cart content only once', async ({ page }) => {
  const id = process.env.E2E_PRODUCT_ID;
  if (!id || !/^\d+$/.test(id)) {
    throw new Error('E2E_PRODUCT_ID must identify a seeded, in-stock QA product.');
  }
  await page.goto('/');
  await expect(page.locator('#cart')).toBeVisible();
  await addToCartAndAssertSingleInfo(page, () =>
    page.evaluate(productId => window.cart.add(productId, 1), id)
  );
});

test('slideshow finishes a slide change with a single transition', async ({ page }) => {
  await page.goto('/');
  await expect(page.locator('#slideshow0.ccp-slider--ready')).toBeVisible();

  // The 460 ms fallback timer, not transitionend, ends the move: the case that used to slide the strip back.
  const transitions = await page.evaluate(async () => {
    const root = document.querySelector('#slideshow0');
    const track = root.querySelector('.ccp-slider__track');
    const slider = window.CodeCartSlider.get(root);
    slider.userPaused = true;
    slider.stop();
    let count = 0;
    track.addEventListener('transitionrun', event => { if (event.target === track) { count += 1; } });
    root.addEventListener('transitionend', event => { if (event.target === track) { event.stopImmediatePropagation(); } }, true);
    root.querySelector('.ccp-slider__next').click();
    await new Promise(resolve => setTimeout(resolve, 1200));
    return count;
  });
  expect(transitions).toBe(1);
});

test('a theme that links jquery-2.1.1 still gets jQuery 3 with Migrate', async ({ page }) => {
  await page.route('**/jquery-stub-check.html', route => route.fulfill({
    contentType: 'text/html',
    body: '<!doctype html><meta charset="utf-8"><script src="/catalog/view/javascript/jquery/jquery-2.1.1.min.js"></script><p>stub</p>',
  }));
  await page.goto('/jquery-stub-check.html');
  const loaded = await page.evaluate(() => ({ jquery: window.jQuery ? window.jQuery.fn.jquery : null, migrate: window.jQuery ? window.jQuery.migrateVersion : null }));
  expect(loaded.jquery).toMatch(/^3\./);
  expect(loaded.migrate).toMatch(/^3\./);
});

test('a fresh installation emits Product structured data in the initial HTML', async ({ page }) => {
  const id = process.env.E2E_PRODUCT_ID;
  if (!id || !/^\d+$/.test(id)) {
    throw new Error('E2E_PRODUCT_ID must identify a seeded, in-stock QA product.');
  }

  // The raw response is checked, not the rendered DOM: crawlers read the HTML before any script runs.
  const response = await page.request.get('/index.php?route=product/product&product_id=' + id);
  expect(response.ok()).toBe(true);
  const html = await response.text();
  const head = html.slice(0, html.toLowerCase().indexOf('</head>'));
  const blocks = [...head.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)].map(match => JSON.parse(match[1]));
  const nodes = blocks.flatMap(block => block['@graph'] || [block]);
  const product = nodes.find(node => node['@type'] === 'Product');
  expect(product, 'Product JSON-LD is missing from <head>').toBeTruthy();
  expect(product.offers.priceCurrency).toMatch(/^[A-Z]{3}$/);
  expect(Number(product.offers.price)).toBeGreaterThan(0);
  expect(product.offers.availability).toMatch(/^https:\/\/schema\.org\//);
});

test('SEO rejects nonexistent listing pages and canonicalizes explicit first page', async ({ request }) => {
  for (const route of ['product/special', 'blog/latest']) {
    const first = await request.get('/index.php?route=' + route);
    expect(first.status(), route + ' first page').toBe(200);
    const normalized = await request.get('/index.php?route=' + route + '&page=1');
    expect(normalized.status()).toBe(200);
    expect(new URL(normalized.url()).searchParams.has('page')).toBe(false);
    const missing = await request.get('/index.php?route=' + route + '&page=99999');
    expect(missing.status(), route + ' missing page').toBe(404);
    const html = await missing.text();
    const head = html.slice(0, html.toLowerCase().indexOf('</head>'));
    expect(head).not.toMatch(/rel=["']canonical["']/i);
    expect(head).not.toMatch(/hreflang=/i);
  }
});

test('repeat product search from the results page and keep literal query text', async ({ page }) => {
  const start = '/index.php?route=product/search&search=';
  const phrase = 'SKF & "6205"';
  await page.goto(start + encodeURIComponent(phrase));
  const input = page.locator('#product-search #input-search');
  await expect(input).toHaveValue(phrase);
  const next = 'Підшипник SKF';
  await input.fill(next);
  await Promise.all([
    page.waitForURL(url => url.searchParams.get('search') === next),
    input.press('Enter'),
  ]);
  await expect(input).toHaveValue(next);
  await page.goto(start + '%20');
  await expect(page.locator('#product-search .ccp-search-hint')).toBeVisible();
  await expect(page.locator('#product-search #content .product-layout')).toHaveCount(0);
});

test('category toolbar opens the product comparison page', async ({ page }) => {
  // Category 20 contains products in the installer demo catalog.
  await page.goto('/index.php?route=product/category&path=20');
  const compare = page.locator('#product-category #compare-total');
  await expect(compare).toHaveAttribute('href', /\S/);
  await compare.click();
  await expect(page.locator('#product-compare #content')).toBeVisible();
});
