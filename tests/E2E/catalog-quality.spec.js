const { test, expect } = require('@playwright/test');

test('catalog quality requests pause in a hidden tab and resume on visibility', async ({ page }) => {
  let requests = 0;
  await page.route(url => url.pathname === '/codecart-quality-fixture.html', route => route.fulfill({
    contentType: 'text/html',
    body: '<!doctype html><div class="panel"><table class="cc-quality-table" data-quality-url="/codecart-quality-data"><tbody><tr><td><span data-quality-id="1"><span class="cc-quality-score">0</span></span></td></tr></tbody></table></div>',
  }));
  await page.route(url => url.pathname === '/codecart-quality-data', route => {
    requests++;
    return route.fulfill({ json: { items: { '1': { percent: 75, complete: 3, total: 4, missing: [] } } } });
  });
  await page.goto('/codecart-quality-fixture.html');
  await page.evaluate(() => {
    window.ccTestHidden = true;
    Object.defineProperty(document, 'hidden', { configurable: true, get: () => window.ccTestHidden });
  });
  await page.addScriptTag({ url: '/admin/view/javascript/codecart/catalog-quality.js' });
  await expect(page.locator('[data-quality-id]')).toHaveAttribute('data-quality-queued', '1');
  // Wait beyond the 60 ms scheduling delay to verify no hidden-tab request starts.
  await page.waitForTimeout(200);
  expect(requests).toBe(0);
  await page.evaluate(() => {
    window.ccTestHidden = false;
    document.dispatchEvent(new Event('visibilitychange'));
  });
  await expect(page.locator('.cc-quality-score')).toHaveText('75');
  expect(requests).toBe(1);
});
