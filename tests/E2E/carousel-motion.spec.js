const { test, expect } = require('@playwright/test');
const path = require('node:path');
const upload = path.resolve(__dirname, '../../upload');

async function loadCarousel(page, engine, loop, reducedMotion = 'no-preference') {
  await page.emulateMedia({ reducedMotion });
  const native = engine === 'native';
  const base = native ? 'ccp-native-module' : 'ccp-slider';
  const trackClass = native ? 'ccp-native-module-track' : 'ccp-slider__track';
  const itemClass = native ? 'ccp-native-module-item' : 'ccp-slider__slide';
  const items = Array.from({ length: 8 }, (_, i) =>
    `<div class="${itemClass}" style="height:120px">item${i}</div>`).join('');
  const markup = native
    ? `<section class="${base} ccp-native-module--products ccp-native-module--carousel" data-loop="${loop}" data-autoplay="0" style="--ccp-module-cols-desktop:4;--ccp-module-cols-mobile:2">
         <div class="ccp-native-module-heading"><h3>Products</h3><button class="ccp-native-module-prev">Previous</button><button class="ccp-native-module-next">Next</button></div>
         <div class="ccp-native-module-viewport"><div class="${trackClass}">${items}</div></div><div class="ccp-native-module-pagination"></div>
       </section>`
    : `<section class="${base} ccp-slider--slideshow" data-ccp-slider data-kind="slideshow" data-effect="slide" data-per-view="1" data-loop="${loop}" data-autoplay="0">
         <button class="ccp-slider__prev">Previous</button><button class="ccp-slider__next">Next</button>
         <div class="ccp-slider__viewport"><div class="${trackClass}">${items}</div></div><div class="ccp-slider__pagination"></div>
       </section>`;
  await page.setContent('<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">' + markup);
  await page.addStyleTag({ path: path.join(upload, native
    ? 'catalog/view/javascript/codecart/modules/native-modules.css'
    : 'catalog/view/javascript/codecart/slider/codecart-slider.css') });
  if (native) {
    await page.addScriptTag({ path: path.join(upload, 'catalog/view/javascript/jquery/jquery-3.8.0.min.js') });
  }
  await page.addScriptTag({ path: path.join(upload, native
    ? 'catalog/view/javascript/codecart/modules/native-modules.js'
    : 'catalog/view/javascript/codecart/slider/codecart-slider.js') });
  await expect(page.locator(native ? '.ccp-native-module--ready' : '.ccp-slider--ready')).toBeVisible();
  const track = page.locator('.' + trackClass);
  const next = page.locator(native ? '.ccp-native-module-next' : '.ccp-slider__next');
  const prev = page.locator(native ? '.ccp-native-module-prev' : '.ccp-slider__prev');
  await expect(next).toBeEnabled();
  // Let the initial ResizeObserver delivery settle, independently of image loading.
  await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
  return { track, next, prev };
}

for (const engine of ['native', 'slider']) {
  for (const loop of [0, 1]) {
    test(`${engine} carousel retains the transition when lazy content changes height (loop=${loop})`, async ({ page }) => {
      const { track, next } = await loadCarousel(page, engine, loop);
      const before = await track.evaluate(el => el.getBoundingClientRect().width);
      await track.evaluate(el => {
        window.__motion = { started: 0, ended: 0, cancelled: 0 };
        el.addEventListener('transitionstart', event => {
          if (event.target !== el || event.propertyName !== 'transform') return;
          window.__motion.started++;
          // Simulate an image changing the content height after the first frame.
          el.firstElementChild.style.height = '220px';
        }, { once: true });
        el.addEventListener('transitionend', event => {
          if (event.target === el && event.propertyName === 'transform') window.__motion.ended++;
        });
        el.addEventListener('transitioncancel', event => {
          if (event.target === el && event.propertyName === 'transform') window.__motion.cancelled++;
        });
      });
      await next.evaluate(button => button.click());
      await expect.poll(() => page.evaluate(() => window.__motion.ended)).toBeGreaterThan(0);
      const result = await page.evaluate(() => window.__motion);
      expect(result.started).toBe(1);
      expect(result.cancelled).toBe(0);
      expect(await track.evaluate(el => el.getBoundingClientRect().width)).toBeCloseTo(before, 0);
      if (loop) {
        await expect(track.locator(':scope > *').first()).toHaveText('item1');
      } else {
        const offset = () => track.evaluate(el => new DOMMatrix(getComputedStyle(el).transform).m41);
        await expect.poll(offset).toBeLessThan(-1);
        // An actual viewport-width change must preserve the non-loop selection.
        const current = page.viewportSize();
        await page.setViewportSize({ width: current.width > 700 ? 700 : 500, height: current.height });
        await expect.poll(offset).toBeLessThan(-1);
        await expect.poll(() => track.evaluate(el => {
          const translation = new DOMMatrix(getComputedStyle(el).transform).m41;
          const item = el.firstElementChild.getBoundingClientRect();
          return Math.abs(translation + item.width);
        })).toBeLessThan(3);
      }
    });
  }
  test(`${engine} reduced motion rotates immediately in either direction`, async ({ page }) => {
    const { track, next, prev } = await loadCarousel(page, engine, 1, 'reduce');
    expect(await track.evaluate(el => getComputedStyle(el).transitionDuration)).toBe('0s');
    await next.evaluate(button => button.click());
    await expect(track.locator(':scope > *').first()).toHaveText('item1', { timeout: 100 });
    await prev.evaluate(button => button.click());
    await expect(track.locator(':scope > *').first()).toHaveText('item0', { timeout: 100 });
  });
}
