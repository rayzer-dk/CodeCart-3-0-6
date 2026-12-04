const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const view = path.resolve(__dirname,'../../upload/admin/view');
test('blog columns adapt to content even when an extra extension column is inserted', async ({page}) => {
  const twig=fs.readFileSync(path.join(view,'template/blog/article_list.twig'),'utf8');
  const css=twig.match(/<style>([\s\S]*?)<\/style>/)[1];
  await page.setViewportSize({width:1280,height:800});
  await page.setContent('<!doctype html><html data-ccp-table-actions="Дії"><meta name="viewport" content="width=device-width, initial-scale=1"><div id="content">'+
    '<div id="ccp-blog-list"><div class="table-responsive"><table class="table table-bordered"><thead><tr>'+
    '<td style="width:1px"><input type="checkbox"></td><td>Зображення</td><td><a href="?sort=pd.name">Назва статті</a></td>'+
    '<td><a class="asc" href="?sort=p.sort_order">Порядок сортування</a></td><td>Статус</td><td>Індексація</td><td>Дата додавання</td>'+
    '<td><a href="?sort=p.viewed">Перегляди</a></td><td class="text-right">Дії</td></tr></thead><tbody><tr>'+
    '<td><input type="checkbox"></td><td><span style="display:inline-block;width:48px;height:48px"></span></td>'+
    '<td class="ccp-blog-name-cell"><div class="ccp-blog-name-layout"><span class="ccp-blog-name-text">Дуже довга назва статті про обладнання та його технічні характеристики</span><span class="cc-quality"><span class="cc-quality-score">45</span></span></div></td>'+
    '<td><span class="cc-category-sort-wrap"><input class="cc-category-sort" value="1"><button class="cc-category-sort-pencil">✎</button></span></td>'+
    '<td><button class="ccp-blog-switch is-on"><span class="knob"></span></button></td><td><button class="ccp-blog-switch is-on"><span class="knob"></span></button></td>'+
    '<td>04.12.2026</td><td>350</td><td class="text-right"><a class="btn btn-success"><i class="fa fa-eye"></i></a><a class="btn btn-primary"><i class="fa fa-pencil"></i></a></td></tr></tbody></table></div></div>'+
    '<table class="table" id="other"><thead><tr><td>Name</td><td class="text-right">Дії</td></tr></thead><tbody><tr><td>Other</td><td><button class="btn">Edit</button></td></tr></tbody></table></div>');
  for(const name of ['bootstrap.css','stylesheet.css','codecart-main-ui.css','codecart-catalog-quality.css','codecart-category-tree.css']){
    await page.addStyleTag({path:path.join(view,'stylesheet',name)});
  }
  await page.addStyleTag({content:css});
  await page.addScriptTag({path:path.join(view,'javascript/codecart-table-ellipsis.js')});
  const table=page.locator('#ccp-blog-list table');
  await expect(table).toHaveCSS('table-layout','auto');
  await expect(table.locator('thead td').last()).toHaveCSS('text-align','center');
  await expect(page.locator('#other thead td').last()).toHaveCSS('text-align','center');
  const sortHeader=table.locator('thead a[href*="sort=p.sort_order"]');
  await expect(sortHeader).toHaveCSS('white-space','nowrap');
  await expect(sortHeader).toHaveCSS('display','inline-flex');
  const singleLine=async()=>sortHeader.evaluate(el=>{
    const range=document.createRange(); range.selectNodeContents(el);
    const rects=Array.from(range.getClientRects());
    return rects.length===1 && el.getBoundingClientRect().height <= parseFloat(getComputedStyle(el).fontSize)*1.6;
  });
  expect(await singleLine()).toBe(true);
  const title=page.locator('.ccp-blog-name-text');
  const wide=(await title.boundingBox()).width;
  expect(wide).toBeGreaterThan(180);
  await page.setViewportSize({width:1000,height:800});
  expect(await singleLine()).toBe(true);
  expect((await title.boundingBox()).width).toBeLessThan(wide);
  expect((await title.boundingBox()).width).toBeGreaterThan(70);
  await page.setViewportSize({width:390,height:800});
  expect(await singleLine()).toBe(true);
  expect(await page.locator('#ccp-blog-list .table-responsive').evaluate(el=>el.scrollWidth>el.clientWidth)).toBe(true);
  const alignment=await table.evaluate(el=>Array.from(el.tHead.rows[0].cells).every((head,i)=>{
    const a=head.getBoundingClientRect(),b=el.tBodies[0].rows[0].cells[i].getBoundingClientRect();
    return Math.abs(a.x-b.x)<1&&Math.abs(a.width-b.width)<1;
  }));
  expect(alignment).toBe(true);
});
