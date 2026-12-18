const { chromium } = require('@playwright/test');
const assert = require('node:assert/strict');

(async () => {
  require('node:fs').mkdirSync('build', {recursive:true});
  const browser = await chromium.launch();
  try {
    for (const width of [320, 390]) {
      const {measureGeometry} = await import('../tools/visual-qa-geometry.mjs');
      const page = await browser.newPage({ viewport: { width, height: 800 } });
      const response = await page.goto('http://127.0.0.1:8765/install/index.php?route=install/step_2');
      assert.equal(response.status(), 200);
      await page.locator('.cc-status-table').first().waitFor();
      for (const [code, prefix] of [['en-gb','en'],['uk-ua','uk'],['ru-ru','ru']]) {
        const languageLink = page.locator('.cc-language__option[href*="code='+code+'"]');
        await languageLink.click();
        await page.waitForURL(u=>u.searchParams.get('route')==='install/step_2',{timeout:10000});
        await page.waitForFunction(p=>document.documentElement.lang.toLowerCase().startsWith(p),prefix);
        await page.locator('.cc-status-table').first().waitFor();
        const geometry=await page.evaluate(measureGeometry,['installer-tables','installer-heading-words']);
        assert.ok(geometry.every(g=>g.pass), 'Installer geometry at '+width+'px '+prefix+': '+JSON.stringify(geometry));
        const tables = await page.locator('.cc-status-table').evaluateAll(nodes => nodes.map(table => {
          const container = table.parentElement;
          const bounds = container.getBoundingClientRect();
          return {
            overflows: container.scrollWidth > container.clientWidth + 2 || Array.from(table.querySelectorAll('th,td')).some(cell => cell.scrollWidth > cell.clientWidth + 2),
            cells: Array.from(table.querySelectorAll('tbody tr td:last-child')).every(cell => {
              const rect = cell.getBoundingClientRect();
              const state = cell.querySelector('.cc-state');
              const stateRect = state ? state.getBoundingClientRect() : rect;
              return rect.right <= bounds.right + 2 && stateRect.right <= bounds.right + 2 && stateRect.left >= bounds.left - 2;
            })
          };
        }));
        assert.equal(tables.length, 5);
        assert.ok(tables.every(t => !t.overflows && t.cells), 'Installer tables/status overflow at ' + width + ' px: ' + JSON.stringify(tables));
        await page.screenshot({path: 'build/installer-' + width + (prefix==='en'?'':'-'+prefix) + '.png', fullPage:true});
        console.log('PASS installer status visibility at ' + width + 'px ('+prefix+')');
      }
      await page.close();
    }
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
