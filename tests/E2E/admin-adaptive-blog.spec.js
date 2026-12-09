const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const view = path.resolve(__dirname, '../../upload/admin/view');

const articleName = 'Дуже довга назва статті про обладнання та його технічні характеристики, автоматизацію, надійність і ремонт '.repeat(3).trim();

for (const extra of [false, true]) {
  test('blog fits the available space and preserves data' + (extra ? ' with an extension column' : ''), async ({page}) => {
    const twig = fs.readFileSync(path.join(view, 'template/blog/article_list.twig'), 'utf8');
    const css = twig.match(/<style>([\s\S]*?)<\/style>/)[1];
    await page.setViewportSize({width:1280,height:800});
    await page.setContent('<!doctype html><html data-ccp-table-actions="Дії"><meta name="viewport" content="width=device-width, initial-scale=1"><div id="content">'+
      '<div id="ccp-blog-list"><div class="table-responsive"><table class="table table-bordered"><thead><tr>'+
      '<td style="width:1px"><input type="checkbox"></td><td>Зображення</td>'+
      (extra ? '<td style="width:56px">Extra</td>' : '')+
      '<td><a href="?sort=pd.name">Назва статті</a></td><td><a class="asc" href="?sort=p.sort_order">Порядок сортування</a></td>'+
      '<td><a href="?sort=p.status">Статус</a></td><td><a href="?sort=p.noindex">Індексація</a></td><td><a href="?sort=p.date_added">Дата додавання</a></td>'+
      '<td class="text-right ccp-blog-views"><a href="?sort=p.viewed">Перегляди</a></td><td class="ccp-blog-action text-right">Дії</td></tr></thead><tbody><tr>'+
      '<td><input type="checkbox"></td><td><span style="display:inline-block;width:48px;height:48px"></span></td>'+
      (extra ? '<td>Extra</td>' : '')+
      '<td class="ccp-blog-name-cell"><div class="ccp-blog-name-layout"><span class="ccp-blog-name-text" title="'+articleName+'">'+articleName+'</span><span class="cc-quality"><span class="cc-quality-score">45</span></span></div></td>'+
      '<td><span class="cc-category-sort-wrap"><input class="cc-category-sort" value="1"><button class="cc-category-sort-pencil">✎</button></span></td>'+
      '<td><button class="ccp-blog-switch is-on"><span class="knob"></span></button></td><td><button class="ccp-blog-switch is-on"><span class="knob"></span></button></td>'+
      '<td>04.12.2026</td><td class="text-right ccp-blog-views">350</td><td class="ccp-blog-action text-right"><a class="btn btn-success"><i class="fa fa-eye"></i></a><a class="btn btn-primary"><i class="fa fa-pencil"></i></a></td></tr></tbody></table></div></div>'+
      '<table class="table" id="other"><thead><tr><td>Name</td><td class="text-right">Дії</td></tr></thead><tbody><tr><td>Other</td><td><button class="btn">Edit</button></td></tr></tbody></table></div>');
    for (const name of ['bootstrap.css','stylesheet.css','codecart-main-ui.css','codecart-catalog-quality.css','codecart-category-tree.css']) {
      await page.addStyleTag({path:path.join(view,'stylesheet',name)});
    }
    await page.addStyleTag({content:css});
    await page.addScriptTag({path:path.join(view,'javascript/codecart-table-ellipsis.js')});
    const table = page.locator('#ccp-blog-list table');
    const title = table.locator('.ccp-blog-name-text');
    const views = table.locator('thead .ccp-blog-views a');
    await expect(table.locator('thead td').last()).toHaveCSS('text-align','center');
    await expect(page.locator('#other thead td').last()).toHaveCSS('text-align','center');
    await expect(table.locator('tbody .ccp-blog-views')).toHaveText('350');
    await expect(table.locator('tbody .ccp-blog-action a.btn')).toHaveCount(2);
    await expect(title).toHaveAttribute('title',articleName);
    await expect(title).toHaveCSS('text-overflow','ellipsis');
    await expect(title).toHaveCSS('white-space','nowrap');
    await expect(views).toHaveCSS('white-space','nowrap');
    for (const sort of ['', 'asc', 'desc']) {
      await views.evaluate((el, value) => { el.className = value; }, sort);
      let wide;
      for (const width of [1280,1000,768,390]) {
        await page.setViewportSize({width,height:800});
        const result = await table.evaluate(el => {
          const wrap = el.parentElement;
          const name = el.querySelector('.ccp-blog-name-text');
          const cell = el.querySelector('thead .ccp-blog-views');
          const a = cell.querySelector('a').getBoundingClientRect();
          const c = cell.getBoundingClientRect();
          return {
            overflow: wrap.scrollWidth - wrap.clientWidth,
            titleWidth: name.clientWidth,
            truncated: name.scrollWidth > name.clientWidth,
            headerFits: a.left >= c.left - 1 && a.right <= c.right + 1,
            aligned: Array.from(el.tHead.rows[0].cells).every((head,i) => {
              const x=head.getBoundingClientRect(),y=el.tBodies[0].rows[0].cells[i].getBoundingClientRect();
              return Math.abs(x.x-y.x)<1 && Math.abs(x.width-y.width)<1;
            })
          };
        });
        expect(result.aligned, 'header and row alignment').toBe(true);
        expect(result.headerFits, 'full views label and sort indicator fit').toBe(true);
        expect(result.truncated, 'long title is shortened').toBe(true);
        expect(result.titleWidth, 'title remains readable even with an extension').toBeGreaterThan(70);
        if (width === 1280) wide = result.titleWidth;
        else expect(result.titleWidth).toBeLessThan(wide);
        if (width >= 768) expect(result.overflow, 'desktop/tablet does not scroll horizontally').toBeLessThanOrEqual(1);
        else expect(result.overflow, 'mobile scrolls within the table instead of hiding data').toBeGreaterThan(0);
      }
    }
  });
}
