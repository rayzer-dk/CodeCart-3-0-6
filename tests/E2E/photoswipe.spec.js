const { test, expect } = require('@playwright/test');

test('product gallery always opens PhotoSwipe, including when old assets exist', async ({ page }) => {
  const id = process.env.E2E_PRODUCT_ID;
  if (!id || !/^\d+$/.test(id)) throw new Error('Missing seeded product');
  const legacy = [];
  page.on('request', req => {
    if (/\/jquery\/magnific\//i.test(req.url())) legacy.push(req.url());
  });
  await page.goto('/index.php?route=product/product&product_id=' + id);
  const gallery = page.locator('#product-product [data-gallery-engine]');
  await expect(gallery).toHaveAttribute('data-gallery-engine', 'photoswipe');
  await expect.poll(() => page.evaluate(() => typeof window.PhotoSwipe)).toBe('function');
  // Even stale cached markup naming a retired engine must use PhotoSwipe.
  await gallery.evaluate(el => { el.dataset.galleryEngine = 'magnific'; });
  const image = gallery.locator('a.ccp-main-product-image').first();
  await expect(image).toBeVisible();
  await image.click();
  await expect(page.locator('.pswp--open')).toBeVisible();
  await expect(page.locator('.pswp__button--close')).toBeVisible();
  await page.locator('.pswp__button--close').click();
  await expect(page.locator('.pswp--open')).toHaveCount(0);
  expect(legacy).toEqual([]);
});
