const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');

const root = path.join(__dirname, '../upload/admin/view');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const css = read('stylesheet/bootstrap.css') + read('stylesheet/stylesheet.css') + read('stylesheet/codecart-main-ui.css');
const metrics = [
  ['Зареєстровані клієнти', '133', 'fa-user'],
  ['Відвідувачів онлайн', '427.6K', 'fa-users'],
  ['Всього замовлень', '1.3K', 'fa-shopping-cart'],
  ['Сума продажів', '41 670 473.10 ₴', 'fa-credit-card']
];
const body = '<div id="content" class="ccp-dashboard" style="margin:0;padding:0"><div class="container-fluid">' +
  [metrics.slice(0, 2), metrics.slice(2)].map(row => '<div class="row">' +
    row.map(([title, total, icon]) => '<div class="col-lg-3 col-md-3 col-sm-6"><div class="tile tile-primary"><div class="tile-heading">' +
      title + ' <span class="pull-right">0%</span></div><div class="tile-body"><i class="fa ' + icon +
      '" style="width:50px">●</i><h2 class="pull-right">' + total +
      '</h2></div><div class="tile-footer"><a href="#">Детальніше...</a></div></div></div>').join('') + '</div>').join('') + '</div></div>';

(async () => {
  const browser = await chromium.launch({executablePath: process.env.CHROMIUM || undefined});
  try {
    for (const width of [390, 857, 1200, 1440, 1920]) {
      const page = await browser.newPage({viewport: {width, height: 900}});
      await page.setContent(body);
      await page.addStyleTag({content: css});
      for (const dark of [false, true]) {
        await page.evaluate(dark => document.documentElement.classList.toggle('ccp-admin-dark', dark), dark);
        const info = await page.locator('.tile').evaluateAll(tiles => tiles.map(tile => {
          const box = e => e.getBoundingClientRect();
          const body = tile.querySelector('.tile-body');
          const icon = body.querySelector('i');
          const value = body.querySelector('h2');
          const footer = tile.querySelector('.tile-footer');
          return {height: box(tile).height, bodyHeight: box(body).height,
            contained: box(value).left >= box(body).left - 1 &&
              box(value).right <= box(body).right + 1 &&
              box(value).bottom <= box(footer).top + 1 &&
              box(icon).bottom <= box(value).top + 1,
            value: value.textContent};
        }));
        assert.ok(info.every(i => Math.abs(i.height - info[0].height) < 1), 'equal tile heights at ' + width + ': ' + JSON.stringify(info));
        assert.ok(info.every(i => i.bodyHeight >= 138 && i.contained), 'full-size, unclipped content at ' + width + ': ' + JSON.stringify(info));
        assert.equal(info[3].value, metrics[3][1]);
      }
      await page.close();
    }
    console.log('PASS metric tiles: equal heights, full sales amount, five viewport widths, both themes');
  } finally { await browser.close(); }
})().catch(err => {console.error(err); process.exitCode = 1;});
