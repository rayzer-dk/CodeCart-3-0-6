const {test, expect} = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const view = path.resolve(__dirname,'../../upload/admin/view');
function read(name) {return fs.readFileSync(path.join(view,'template',name),'utf8');}
function form(source, pattern) {
  const match=Array.from(source.matchAll(/<form\b[\s\S]*?<\/form>/g)).find(m=>pattern.test(m[0]));
  if(!match) throw new Error('Missing native form');
  return match[0].replace(/\{%[\s\S]*?%\}/g,'').replace(/\{\{\s*text_schema_product_id\s*\}\}/g,'ID товару').replace(/\{\{\s*text_schema_category_id\s*\}\}/g,'ID категорії').replace(/\{\{\s*text_history_filter\s*\}\}/g,'Завдання').replace(/\{\{[\s\S]*?\}\}/g,'1');
}
function allTemplates(dir) {
  return fs.readdirSync(dir,{withFileTypes:true}).flatMap(e=>e.isDirectory()?allTemplates(path.join(dir,e.name)):e.name.endsWith('.twig')?[path.join(dir,e.name)]:[]);
}
test('all native inline forms opt in to spacing and wrap without overlap',async({page})=>{
  const inventory=allTemplates(path.join(view,'template'));
  expect(inventory.length).toBeGreaterThan(300);
  let count=0;
  for(const name of inventory){
    for(const m of fs.readFileSync(name,'utf8').matchAll(/<form\b[^>]*\bclass="[^"]*\bform-inline\b[^"]*"[^>]*>/g)){
      expect(m[0],name).toContain('ccp-inline-form');
      count++;
    }
  }
  expect(count).toBeGreaterThanOrEqual(3);
  const schema=form(read('tool/codecart_core.twig'),/name="explain"/);
  const history=form(read('tool/scheduler.twig'),/id="history-task"/);
  const seo=form(read('report/seo_diagnostics.twig'),/id="seo-store"/);
  await page.setContent('<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1"><div id="content">'+schema+history+seo+'</div>');
  for(const name of ['bootstrap.css','stylesheet.css','codecart-admin-dark.css','codecart-main-ui.css']){
    await page.addStyleTag({path:path.join(view,'stylesheet',name)});
  }
  const fields=page.locator('.ccp-inline-field');
  await expect(fields).toHaveCount(4);
  for(const width of [1280,768,390,320]){
    await page.setViewportSize({width,height:800});
    for(const field of await fields.all()){
      const a=await field.locator('label').boundingBox(),b=await field.locator('.form-control').boundingBox();
      expect(a&&b).toBeTruthy();
      if(width>=768) expect(b.x-a.x-a.width).toBeGreaterThanOrEqual(9);
      else expect(b.y-a.y-a.height).toBeGreaterThanOrEqual(5);
      const parent=await field.boundingBox();
      expect(b.x+b.width).toBeLessThanOrEqual(parent.x+parent.width+1);
    }
    const forms=page.locator('.ccp-inline-form');
    for(const f of await forms.all()){
      expect(await f.evaluate(el=>el.scrollWidth<=el.clientWidth+1)).toBe(true);
    }
  }
});
