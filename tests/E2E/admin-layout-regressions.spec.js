const { test, expect } = require('@playwright/test');
const path = require('node:path');
const assets = name => path.resolve(__dirname, '../../upload/admin/view/stylesheet', name);

for (const core of ['stylesheet.css', 'stylesheet.min.css']) {
test('text buttons, catalog name and category switch retain their geometry with ' + core, async ({ page }) => {
  await page.setViewportSize({width: 1220, height: 800});
  await page.setContent(`<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">
    <div id="content">
      <table class="table"><tbody><tr><td>
        <div class="input-group"><span class="input-group-btn"><button id="generate" class="btn btn-success"><i class="fa fa-magic"></i> Згенерувати</button></span></div>
        <div class="btn-group"><button id="extension" class="btn btn-primary"><i class="fa fa-pencil"></i> Історія фотографій</button></div>
        <button id="icon" class="btn btn-primary ccp-icon-action"><i class="fa fa-pencil"></i></button>
        <label class="cc-category-index-switch"><input type="checkbox" class="cc-category-index-toggle"><span class="cc-category-index-track"></span></label>
      </td></tr></tbody></table>
      <div id="ccp-product-list"><div class="table-responsive">
      <table class="table cc-quality-table"><thead><tr>
      <td class="ccp-col-select">✓</td><td class="ccp-col-image">Image</td><td class="ccp-col-name">Name</td><td class="ccp-col-model">Model</td><td class="ccp-col-price">Price</td><td class="ccp-col-quantity">Qty</td><td class="ccp-col-status">Status</td><td class="ccp-col-index">Index</td><td class="ccp-col-action">Actions</td>
      </tr></thead><tbody><tr>
      <td><input type="checkbox"></td><td>Image</td>
      <td class="ccp-product-name-cell ccp-table-ellipsis-cell"><div class="ccp-product-name-layout"><span class="ccp-product-name ccp-table-ellipsis">Назва товару з довгим текстом</span><span class="cc-quality"><span class="cc-quality-score">100</span><span class="cc-quality-count" hidden></span></span></div></td>
      <td>AZS-042</td><td class="ccp-col-price">45 266 ₴</td><td class="ccp-col-quantity">5</td><td>ON</td><td>ON</td>
      <td class="ccp-col-action"><button class="btn btn-success ccp-icon-action">A</button><button class="btn btn-default ccp-icon-action">B</button><button class="btn btn-primary ccp-icon-action">C</button></td>
      </tr></tbody></table></div></div></div>`);
  for (const file of ['bootstrap.css',core,'codecart-admin-dark.css','codecart-main-ui.css','codecart-category-tree.css','codecart-catalog-quality.css','codecart_product_list.css']) {
    await page.addStyleTag({path: assets(file)});
  }
  expect((await page.locator('#generate').boundingBox()).width).toBeGreaterThan(70);
  expect((await page.locator('#extension').boundingBox()).width).toBeGreaterThan(70);
  expect((await page.locator('#icon').boundingBox()).width).toBeCloseTo(35,0);
  const table = page.locator('#ccp-product-list table');
  await expect(table).toHaveCSS('table-layout','auto');
  await expect(table.locator('thead .ccp-col-action')).toHaveCSS('text-align','center');
  await expect(table.locator('tbody .ccp-col-action')).toHaveCSS('text-align','center');
  await expect(table.locator('.cc-quality-count')).toHaveCSS('display','none');
  const title = page.locator('.ccp-product-name');
  await expect(title).toBeVisible();
  expect((await title.boundingBox()).width).toBeGreaterThan(70);
  expect(await page.locator('#ccp-product-list tbody tr td').count()).toBe(await page.locator('#ccp-product-list thead tr td').count());
  const wideTitle = (await title.boundingBox()).width;
  await page.setViewportSize({width:980,height:800});
  expect((await title.boundingBox()).width).toBeLessThan(wideTitle);
  expect((await title.boundingBox()).width).toBeGreaterThan(70);
  await page.setViewportSize({width:1220,height:800});
  const track = page.locator('.cc-category-index-track');
  const before = await track.boundingBox();
  const input = page.locator('.cc-category-index-toggle');
  const label = page.locator('.cc-category-index-switch');
  await expect(input).toHaveCSS('position', 'absolute');
  expect(before.width).toBeCloseTo(40,0);
  expect((await label.boundingBox()).width).toBeCloseTo(42,0);
  await input.check();
  await expect.poll(() => track.evaluate(el => {
    const knob = getComputedStyle(el, '::after');
    const x = knob.transform === 'none' ? 0 : new DOMMatrixReadOnly(knob.transform).m41;
    return Math.round(parseFloat(knob.left) + parseFloat(knob.width) + x);
  })).toBe(38);
  const after = await track.boundingBox();
  expect(after.width).toBeCloseTo(before.width, 0);
  expect(after.height).toBeCloseTo(before.height, 0);
  await page.evaluate(() => document.documentElement.classList.add('ccp-admin-dark'));
  expect((await page.locator('#generate').boundingBox()).width).toBeGreaterThan(70);
  expect((await track.boundingBox()).width).toBeCloseTo(40,0);
  await page.setViewportSize({width: 390, height: 800});
  const responsive = page.locator('#ccp-product-list .table-responsive');
  expect(await responsive.evaluate(el => el.scrollWidth > el.clientWidth)).toBe(true);
  expect((await title.boundingBox()).width).toBeGreaterThan(70);
});
}
