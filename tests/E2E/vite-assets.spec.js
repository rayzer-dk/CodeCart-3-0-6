const { test, expect } = require('@playwright/test');
const path = require('node:path');
const asset = 'catalog/view/javascript/codecart/modules/native-modules';

for (const optimized of [false, true]) {
  test('native storefront controls preserve classic jQuery compatibility: ' + (optimized ? 'Vite' : 'source'), async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/codecart-native-fixture.html', route => route.fulfill({
      contentType: 'text/html',
      body: '<!doctype html><html><head><meta charset="utf-8"></head><body>' +
        '<section class="ccp-sidebar-module"><button class="ccp-sidebar-module__toggle" aria-expanded="false">Toggle</button></section>' +
        '<section class="ccp-filter-module" data-filter-action="/index.php?route=product/category" data-auto-apply="0">' +
        '<div class="ccp-filter-group"><button class="ccp-filter-group__toggle" aria-expanded="false">Group</button></div>' +
        '<label class="ccp-filter-option"><input type="checkbox" name="filter[]" value="12">12</label>' +
        '<button data-filter-apply>Apply</button></section></body></html>'
    }));
    await page.goto('/codecart-native-fixture.html');
    await page.addScriptTag({ url: '/catalog/view/javascript/jquery/jquery-2.1.1.min.js' });
    const prefix = optimized ? 'build/vite-assets/' : 'upload/';
    const suffix = optimized ? '.min' : '';
    await page.addStyleTag({ path: path.resolve(prefix + asset + suffix + '.css') });
    await page.addScriptTag({ path: path.resolve(prefix + asset + suffix + '.js') });
    expect(await page.evaluate(() => typeof window.CodeCartNativeModules.init)).toBe('function');
    expect(await page.evaluate(() => window.CodeCartNativeModules === window.CodeCartNativeProductModules)).toBe(true);
    const toggle = page.locator('.ccp-sidebar-module__toggle');
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
    await expect(page.locator('.ccp-sidebar-module')).toHaveClass(/is-open/);
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-expanded', 'false');
    await page.locator('.ccp-filter-group__toggle').click();
    await expect(page.locator('.ccp-filter-group')).toHaveClass(/is-open/);
    await page.evaluate(() => { window.CodeCartCatalogAjax = { navigate: url => { window.qaFilterUrl = url; } }; });
    await page.locator('input[name="filter[]"]').check();
    await page.locator('[data-filter-apply]').click();
    expect(await page.evaluate(() => window.qaFilterUrl)).toBe('/index.php?route=product/category&filter=12');
    expect(errors).toEqual([]);
  });
}
