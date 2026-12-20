const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');

const root = path.join(__dirname, '../upload/admin/view');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const form = read('template/sale/order_form.twig');
const wizard = form.match(/<ul id="order"[^>]*>[\s\S]*?<\/ul>/)[0];
const nested = form.match(/<ul[^>]*>\s*<li class="active"><a href="#tab-product"[\s\S]*?<\/ul>/)[0];
const thumbnail = form.match(/function orderWizardThumbnail\(thumb\) \{[\s\S]*?\n\}/)?.[0];
const refresh = form.slice(form.indexOf('// Add all products to the cart using the api'), form.indexOf('//--></script></div>')).replace(/\{\{[^}]+\}\}/g, '');
const controls = form.slice(form.indexOf('<script type="text/javascript"><!--') + '<script type="text/javascript"><!--'.length, form.indexOf('// Currency'));

(async () => {
  const browser = await chromium.launch({executablePath: process.env.CHROMIUM || undefined});
  try {
    for (const width of [390, 1440]) {
      const page = await browser.newPage({ viewport: { width, height: 800 } });
      const placeholder = fs.readFileSync(path.join(root, '../../image/no_image.webp'));
      await page.route('https://store.test/image/cache/**', route => route.fulfill({ contentType: 'image/webp', body: placeholder }));
      await page.setContent('<main id="content">' + wizard + '<div class="tab-content">' +
        '<div id="tab-customer" class="tab-pane active"><button id="button-customer">Continue</button></div>' +
        '<div id="tab-cart" class="tab-pane"><table><tbody id="cart"></tbody></table>' + nested + '<div class="tab-content">' +
        '<div id="tab-product" class="tab-pane active">Product form</div><div id="tab-voucher" class="tab-pane">Voucher form</div></div>' +
        '<button id="button-cart">Continue</button></div><div id="tab-payment" class="tab-pane"><button id="button-payment-address">Continue</button></div>' +
        '<div id="tab-shipping" class="tab-pane"><button id="button-shipping-address">Continue</button></div>' +
        '<div id="tab-total" class="tab-pane"><table><tbody id="total"></tbody></table><button id="button-refresh">Refresh</button></div></div><select name="shipping_method"></select></main>');
      await page.addStyleTag({content: read('stylesheet/bootstrap.css') + read('stylesheet/stylesheet.css') + read('stylesheet/codecart-main-ui.css')});
      await page.addScriptTag({content: read('javascript/jquery/jquery-3.8.0.min.js')});
      await page.addScriptTag({content: read('javascript/bootstrap/js/bootstrap.min.js')});
      await page.addScriptTag({content: controls});
      await page.evaluate(() => {
        window.valid = false;
        window.continues = 0;
        $('#button-customer').on('click', () => {
          window.continues++;
          if (window.valid) $('#order a[href="#tab-cart"]').tab('show');
        });
        $('#button-cart').on('click', () => $('#order a[href="#tab-payment"]').tab('show'));
        $('#button-payment-address').on('click', () => {
          const next = $('select[name="shipping_method"]').prop('disabled') ? 'total' : 'shipping';
          $('#order a[href="#tab-' + next + '"]').tab('show');
        });
      });
      await page.addScriptTag({content: thumbnail + '\n' + refresh});
      await page.evaluate(() => {
        window.shipping = 1;
        $.ajax = function(options) {
          window.cartRequest = options.url;
          options.success({products: [
            {name: 'Product photo', model: '1', stock: true, shipping: window.shipping, product_id: 1, cart_id: 12, quantity: 1, price: '10', total: '10', thumb: 'https://store.test/image/cache/photo-40x40.webp'},
            {name: 'Missing photo', model: '2', stock: true, shipping: 0, product_id: 2, cart_id: 13, quantity: 1, price: '20', total: '20', thumb: 'https://store.test/image/cache/no_image-40x40.webp'}
          ], vouchers: [], totals: []});
        };
        $('#button-refresh').trigger('click');
      });
      assert.match(await page.evaluate(() => window.cartRequest), /[?&]include_thumbs=1&/);
      for (const table of ['#cart', '#total']) {
        assert.deepEqual(await page.locator(table + ' img').evaluateAll(imgs => imgs.map(img => [img.getAttribute('src'), Number(img.getAttribute('width')), Number(img.getAttribute('height'))])), [
          ['https://store.test/image/cache/photo-40x40.webp', 40, 40],
          ['https://store.test/image/cache/no_image-40x40.webp', 40, 40]
        ], 'real refresh renders product and placeholder thumbnails in both tables');
      }
      assert.deepEqual(await page.evaluate(() => {
        const thumbnailNode = $(orderWizardThumbnail('https://store.test/image/cache/photo.webp" onerror="bad'));
        return [thumbnailNode.length, thumbnailNode[0].hasAttribute('onerror'), orderWizardThumbnail('javascript:bad()')];
      }), [1, false, ''], 'image URL must not create an event handler or use a non-http scheme');
      const step = id => page.locator('#order a[href="#tab-' + id + '"]');
      await step('total').evaluate(el => el.click());
      assert.equal(await page.locator('#tab-customer').isVisible(), true, 'unvalidated stages cannot be skipped');
      await step('cart').click();
      assert.equal(await page.evaluate(() => window.continues), 1, 'next card must invoke existing validation');
      assert.equal(await page.locator('#tab-customer').isVisible(), true, 'failed validation keeps current stage');
      await page.evaluate(() => {window.valid = true;});
      await step('cart').click();
      assert.equal(await page.locator('#tab-cart').isVisible(), true);
      const product = page.locator('a[href="#tab-product"]');
      const voucher = page.locator('a[href="#tab-voucher"]');
      await product.evaluate(el => {el.textContent = 'Товари';});
      await voucher.evaluate(el => {el.textContent = 'Подарункові сертифікати';});
      const [a, b] = await Promise.all([product.boundingBox(), voucher.boundingBox()]);
      assert.ok(a.x + a.width <= b.x, 'cart tabs must not overlap');
      await voucher.click();
      assert.equal(await page.locator('#tab-voucher').isVisible(), true, 'voucher tab must open');
      const photo = page.locator('#cart img').first();
      await photo.evaluate(img => img.decode());
      assert.equal((await photo.boundingBox()).width, 40);
      await step('payment').click();
      assert.equal(await step('shipping').getAttribute('aria-disabled'), null);
      await page.evaluate(() => {
        window.shipping = 0;
        $('#button-refresh').trigger('click');
      });
      assert.equal(await step('shipping').getAttribute('aria-disabled'), 'true');
      assert.equal(await step('total').getAttribute('aria-disabled'), null);
      await step('total').click();
      assert.equal(await page.locator('#tab-total').isVisible(), true);
      assert.equal(await step('shipping').getAttribute('aria-disabled'), 'true');
      await page.locator('#total img').first().evaluate(img => img.decode());
      await step('customer').click();
      assert.equal(await page.locator('#tab-customer').isVisible(), true, 'earlier card must navigate directly');
      await page.close();
    }
    assert.ok(form.includes('order_product.thumb'), 'initial product rows need thumbnail');
    
    console.log('PASS order wizard desktop and mobile, guarded navigation, nested tabs, image wiring');
  } finally { await browser.close(); }
})().catch(err => {console.error(err); process.exitCode = 1;});
