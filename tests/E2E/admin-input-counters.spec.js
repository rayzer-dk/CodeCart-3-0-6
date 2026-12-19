const { test, expect } = require('@playwright/test');
const path = require('node:path');
const asset = file => path.resolve(__dirname, '../../upload/admin/view', file);

test('single-line admin counters do not lift text or duplicate SEO counts', async ({page}) => {
  await page.route('https://counter.test/**', route => route.fulfill({
    contentType: 'text/html',
    body: '<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">' +
      '<div id="content"><div class="col-sm-10"><input class="form-control" type="text" name="model" value="RZ-446"></div>' +
      '<div><input class="form-control" type="text" name="product_description[1][name]"><div class="ccp-meta-counter">Title</div></div>' +
      '<div><textarea class="form-control" name="product_description[1][meta_description]"></textarea></div></div>'
  }));
  await page.goto('https://counter.test/admin/index.php?route=catalog/product/edit');
  for (const file of ['bootstrap.css','stylesheet.css','codecart-main-ui.css']) {
    await page.addStyleTag({path: asset('stylesheet/' + file)});
  }
  for (const file of ['jquery/jquery-3.8.0.min.js','codecart-admin-ui.js']) {
    await page.addScriptTag({path: asset('javascript/' + file)});
  }
  const fields = page.locator('input[data-ccp-counter="1"]');
  await expect(fields).toHaveCount(2);
  for (const field of await fields.all()) {
    expect(await field.evaluate(el => getComputedStyle(el).paddingTop === getComputedStyle(el).paddingBottom)).toBe(true);
  }
  const count = page.locator('input[name=model] + .ccp-char-counter');
  await expect(count).toHaveText('6');
  const a = await fields.first().boundingBox();
  const b = await count.boundingBox();
  expect(Math.abs(a.y + a.height/2 - b.y - b.height/2)).toBeLessThan(1);
  await fields.first().fill('SKU');
  await expect(count).toHaveText('3');
  await expect(page.locator('.ccp-meta-counter + .ccp-char-counter')).toHaveCSS('display','none');
  await expect(page.locator('textarea')).toHaveCSS('padding-bottom','20px');
});
