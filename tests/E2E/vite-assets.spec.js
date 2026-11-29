const { test, expect } = require('@playwright/test');
const asset = 'catalog/view/javascript/codecart/modules/native-modules';

for (const optimized of [false, true]) {
  test('native storefront controls preserve classic jQuery compatibility: ' + (optimized ? 'Vite' : 'source'), async ({ page, isMobile }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/codecart-native-fixture.html', route => route.fulfill({
      contentType: 'text/html',
      body: '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body>' +
        '<section class="ccp-sidebar-module ccp-filter-module ccp-sidebar-module--mobile-collapsed" data-filter-action="/index.php?route=product/category" data-auto-apply="0">' +
        '<div class="ccp-sidebar-module__heading"><h3>Filters</h3><button type="button" class="ccp-sidebar-module__toggle" aria-expanded="false">Toggle</button></div>' +
        '<div class="ccp-sidebar-module__body"><div class="ccp-filter-groups">' +
        '<div class="ccp-filter-group is-open"><button type="button" class="ccp-filter-group__toggle" aria-expanded="true">Group</button>' +
        '<div class="ccp-filter-group__body"><label class="ccp-filter-option"><input type="checkbox" name="filter[]" value="12">12</label></div></div></div>' +
        '<div class="ccp-filter-actions"><button type="button" data-filter-apply>Apply</button></div></div></section></body></html>'
    }));
    await page.goto('/codecart-native-fixture.html');
    await page.addScriptTag({ url: '/catalog/view/javascript/jquery/jquery-2.1.1.min.js' });
    const suffix = optimized ? '.min' : '';
    await page.addStyleTag({ url: '/' + asset + suffix + '.css?v=qa' });
    await page.addScriptTag({ url: '/' + asset + suffix + '.js?v=qa' });
    expect(await page.evaluate(() => typeof window.CodeCartNativeModules.init)).toBe('function');
    expect(await page.evaluate(() => window.CodeCartNativeModules === window.CodeCartNativeProductModules)).toBe(true);
    const toggle = page.locator('.ccp-sidebar-module__toggle');
    const sidebar = page.locator('.ccp-sidebar-module');
    const body = page.locator('.ccp-sidebar-module__body');
    if (isMobile) {
      await expect(toggle).toBeVisible();
      await expect(body).toBeHidden();
      await toggle.click();
      await expect(toggle).toHaveAttribute('aria-expanded', 'true');
      await expect(sidebar).toHaveClass(/is-open/);
      await expect(body).toBeVisible();
      await toggle.click();
      await expect(toggle).toHaveAttribute('aria-expanded', 'false');
      await expect(body).toBeHidden();
      await toggle.click();
    } else {
      await expect(toggle).toBeHidden();
      await expect(body).toBeVisible();
    }
    const group = page.locator('.ccp-filter-group__toggle');
    const groupBody = page.locator('.ccp-filter-group__body');
    await expect(groupBody).toBeVisible();
    await group.click();
    await expect(group).toHaveAttribute('aria-expanded', 'false');
    await expect(groupBody).toBeHidden();
    await group.click();
    await expect(group).toHaveAttribute('aria-expanded', 'true');
    await expect(groupBody).toBeVisible();
    await page.evaluate(() => { window.CodeCartCatalogAjax = { navigate: url => { window.qaFilterUrl = url; } }; });
    await page.locator('input[name="filter[]"]').check();
    await page.locator('[data-filter-apply]').click();
    expect(await page.evaluate(() => window.qaFilterUrl)).toBe('/index.php?route=product/category&filter=12');
    expect(errors).toEqual([]);
  });
}
