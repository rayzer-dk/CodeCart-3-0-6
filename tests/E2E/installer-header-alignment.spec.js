const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const view = path.resolve(__dirname, '../../upload/install/view');
test('installer version aligns with the sidebar and clears the logo on small screens', async ({page}) => {
  const template = fs.readFileSync(path.join(view,'template/common/header.twig'),'utf8');
  const markup = template.slice(template.indexOf('<div class="cc-topbar">')).replace(/\{%[^%]+%\}/g, '')
    .replace(/\{\{\s*package_build\s*\}\}/g, '2.6.8')
    .replace(/\{\{\s*version\s*\}\}/g, '3.0.6.1');
  await page.setViewportSize({width:1440,height:800});
  await page.setContent('<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">'+markup+
    '<div class="cc-page"><div class="container"><div class="cc-layout"><main class="cc-card">Update</main><aside class="cc-sidebar">Steps</aside></div></div></div>');
  await page.addStyleTag({path:path.join(view,'javascript/bootstrap/css/bootstrap.min.css')});
  await page.addStyleTag({path:path.join(view,'stylesheet/stylesheet.css')});
  for (const width of [1440,1280,1024]) {
    await page.setViewportSize({width,height:800});
    const v = await page.locator('.cc-version').boundingBox();
    const sidebar = await page.locator('.cc-sidebar').boundingBox();
    expect(Math.abs(v.x+v.width/2-sidebar.x-sidebar.width/2)).toBeLessThan(2);
    await expect(page.locator('.cc-version')).toHaveCSS('text-align','center');
  }
  for (const width of [430,400,399,390,360,320]) {
    await page.setViewportSize({width,height:800});
    expect(await page.evaluate(()=>document.documentElement.scrollWidth <= window.innerWidth+1)).toBe(true);
    const v = await page.locator('.cc-version').boundingBox();
    // The grid cell may shrink even when the image itself overflows.
    const logo = await page.locator('.cc-brand img').boundingBox();
    if (width < 400) {
      expect(logo.y + logo.height).toBeLessThanOrEqual(v.y);
      expect(Math.abs(logo.x + logo.width / 2 - width / 2)).toBeLessThan(2);
      await expect(page.locator('.cc-version')).toHaveCSS('text-align', 'center');
    } else {
      expect(logo.x + logo.width).toBeLessThanOrEqual(v.x);
    }
  }
});
