const {test, expect} = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const view = path.resolve(__dirname,'../../upload/admin/view');
const template = fs.readFileSync(path.join(view,'template/marketplace/modification.twig'),'utf8');
test('modification search shares the tab row and wraps at narrow widths',async({page})=>{
  const css = template.match(/<style>([\s\S]*?)<\/style>/)[1];
  const toolbar = template.slice(template.indexOf('<div class="cc-mod-toolbar">'),template.indexOf('<div class="tab-content">',template.indexOf('<div class="cc-mod-toolbar">')));
  const markup = toolbar.replace(/\{%[\s\S]*?%\}/g,'').replace(/\{\{\s*entry_search[^}]*\}\}/g,'Пошук за назвою, автором, кодом або версією').replace(/\{\{\s*tab_general\s*\}\}/g,'Модифікатори').replace(/\{\{\s*tab_log\s*\}\}/g,'Лог OCMOD').replace(/\{\{\s*button_search\s*\}\}/g,'Шукати').replace(/\{\{[^}]+\}\}/g,'');
  await page.setContent('<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1"><div id="content" class="cc-modification-page">'+markup+'</div>');
  for(const name of ['bootstrap.css','stylesheet.css','codecart-main-ui.css']) await page.addStyleTag({path:path.join(view,'stylesheet',name)});
  await page.addStyleTag({content:css});
  const search=page.locator('.cc-mod-search'),tabs=page.locator('.cc-main-tabs'),row=page.locator('.cc-mod-toolbar');
  for(const width of [1440,1024]){
    await page.setViewportSize({width,height:800});
    const a=await tabs.boundingBox(),b=await search.boundingBox(),r=await row.boundingBox();
    expect(b.x).toBeGreaterThanOrEqual(a.x+a.width);
    expect(Math.abs(b.x+b.width-r.x-r.width)).toBeLessThan(2);
    expect(Math.abs(a.y+a.height-b.y-b.height)).toBeLessThan(10);
  }
  for(const width of [390,320]){
    await page.setViewportSize({width,height:800});
    const a=await tabs.boundingBox(),b=await search.boundingBox();
    expect(b.y).toBeGreaterThanOrEqual(a.y+a.height);
    expect(await row.evaluate(el=>el.scrollWidth<=el.clientWidth+1)).toBe(true);
  }
  await page.locator('a[href="#tab-log"]').evaluate(el=>{el.parentElement.classList.add('active');el.setAttribute('aria-expanded','true');});
  await expect(search).toBeHidden();
});
