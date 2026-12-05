const {test, expect} = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const view = path.resolve(__dirname,'../../upload/admin/view');
const read = name => fs.readFileSync(path.join(view,'template',name),'utf8');

test('detached diagnostics and file manager use symmetrical modal headers and responsive large folders',async({page})=>{
  const mod=read('marketplace/modification.twig');
  const files=read('common/filemanager.twig');
  const header=source=>source.match(/<div class="modal-header ccp-modal-head">[\s\S]*?<\/div><\/div>|<div class="modal-header ccp-modal-head">[\s\S]*?<\/div>\s*<\/div>/)[0].replace(/\{\{[^}]+\}\}/g,'Title');
  const style=files.match(/<style>([\s\S]*?)<\/style>/)[1];
  await page.setContent('<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1"><div id="content"><form class="form-horizontal"><div class="form-group">One</div><div class="form-group">Two</div></form></div><div id="cc-modification-details">'+header(mod)+'</div><div id="filemanager">'+header(files)+'<div class="ccp-files-grid"><div class="ccp-files-tile"><a class="directory"><i class="fa fa-folder ccp-files-folder"></i></a></div><div class="ccp-files-tile"><a class="thumbnail"><img alt="Preview"></a></div></div></div>');
  for(const name of ['bootstrap.css','stylesheet.css','codecart-admin-dark.css','codecart-main-ui.css']) await page.addStyleTag({path:path.join(view,'stylesheet',name)});
  await page.addStyleTag({path:path.join(view,'javascript/font-awesome/css/font-awesome.min.css')});
  await page.addStyleTag({content:style});
  const modal=page.locator('#cc-modification-details .modal-header');
  const copy=modal.locator('#cc-copy-modification-error'), close=modal.locator('.close');
  for(const width of [1440,1024,390,320]){
    await page.setViewportSize({width,height:800});
    const a=await copy.boundingBox(),b=await close.boundingBox(),h=await modal.boundingBox(),title=await modal.locator('.modal-title').boundingBox();
    expect(a.width).toBe(32);expect(b.width).toBe(32);
    expect(a.height).toBe(32);expect(b.height).toBe(32);
    expect(Math.abs(a.y-b.y)).toBeLessThan(1);
    expect(Math.abs(b.x-a.x-a.width-8)).toBeLessThan(1);
    expect(Math.abs(h.x+h.width-b.x-b.width-16)).toBeLessThan(2);
    expect(Math.abs(title.y+title.height/2-a.y-a.height/2)).toBeLessThan(2);
    const folder=page.locator('.ccp-files-folder');
    const size=parseFloat(await folder.evaluate(el=>getComputedStyle(el).fontSize));
    expect(size).toBeGreaterThanOrEqual(75);
    expect(size).toBeLessThanOrEqual(90);
    await expect(page.locator('.ccp-files-tile>.directory')).toHaveCSS('height','110px');
    await expect(page.locator('.ccp-files-tile>.thumbnail')).toHaveCSS('height','110px');
  }
  await page.evaluate(()=>document.documentElement.classList.add('ccp-admin-dark'));
  await expect(page.locator('.form-group').last()).toHaveCSS('border-top-color','rgb(48, 60, 73)');
  await expect(page.locator('.ccp-files-tile>.directory')).toHaveCSS('background-color','rgb(24, 33, 43)');
  await page.evaluate(()=>document.documentElement.classList.remove('ccp-admin-dark'));
  await expect(page.locator('.form-group').last()).toHaveCSS('border-top-color','rgb(237, 237, 237)');
});
