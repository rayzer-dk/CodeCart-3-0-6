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
    // Read all boxes in one layout snapshot, not four separate animation frames.
    // Fractional device coordinates are normal; still enforce subpixel alignment.
    await expect.poll(async()=>modal.evaluate(el=>{
      const a=el.querySelector('#cc-copy-modification-error').getBoundingClientRect();
      const b=el.querySelector('.close').getBoundingClientRect();
      const h=el.getBoundingClientRect(),t=el.querySelector('.modal-title').getBoundingClientRect();
      return Math.max(Math.abs(a.width-32),Math.abs(b.width-32),Math.abs(a.height-32),Math.abs(b.height-32),
        Math.abs(a.y-b.y),Math.abs(b.x-a.right-8),Math.abs(h.right-b.right-16),
        Math.abs(t.y+t.height/2-a.y-a.height/2));
    })).toBeLessThan(1);
    const folder=page.locator('.ccp-files-folder');
    const size=parseFloat(await folder.evaluate(el=>getComputedStyle(el).fontSize));
    expect(size).toBeGreaterThanOrEqual(75);
    expect(size).toBeLessThanOrEqual(90);
    if(width>=1024){
      await folder.evaluate(el=>{const grid=el.closest('.ccp-files-grid');grid.style.setProperty('--ccp-thumb-size','192px');grid.style.setProperty('--ccp-tile-width','236px');});
      expect(parseFloat(await folder.evaluate(el=>getComputedStyle(el).fontSize))).toBeGreaterThan(size);
      await folder.evaluate(el=>{const grid=el.closest('.ccp-files-grid');grid.style.removeProperty('--ccp-thumb-size');grid.style.removeProperty('--ccp-tile-width');});
    }
    await expect(page.locator('.ccp-files-tile>.directory')).toHaveCSS('height','110px');
    await expect(page.locator('.ccp-files-tile>.thumbnail')).toHaveCSS('height','110px');
  }
  await page.evaluate(()=>document.documentElement.classList.add('ccp-admin-dark'));
  await expect(page.locator('.form-group').last()).toHaveCSS('border-top-color','rgb(48, 60, 73)');
  await expect(page.locator('.ccp-files-tile>.directory')).toHaveCSS('background-color','rgb(24, 33, 43)');
  await page.evaluate(()=>document.documentElement.classList.remove('ccp-admin-dark'));
  await expect(page.locator('.form-group').last()).toHaveCSS('border-top-color','rgb(237, 237, 237)');
});


test('image manager context actions stay inside the modal and panels do not compress the file grid',async({page})=>{
  const source=read('common/filemanager.twig');
  const css=source.match(/<style>([\s\S]*?)<\/style>/)[1];
  await page.setContent('<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1"><div id="modal-image"><div id="filemanager" class="modal-dialog modal-lg"><div class="modal-content"><div class="modal-header">Images</div><div class="modal-body"><div class="ccp-files-toolbar"><details class="ccp-more-actions"><summary>Actions</summary><div class="ccp-more-menu"><button id="ccp-image-properties">Properties</button><button id="button-delete">Delete</button></div></details></div><section id="ccp-image-properties-panel" class="ccp-properties" hidden>Image details</section><div class="ccp-workspace"><div class="ccp-files-scroll"><div class="ccp-files-grid"><div class="ccp-files-tile text-center"><button class="ccp-tile-menu" type="button">...</button><a class="thumbnail">Image</a><label><input type="checkbox" name="path[]" value="catalog/photo.jpg">Photo</label></div></div></div></div></div><div id="ccp-context-menu" class="ccp-context-menu" hidden></div><div class="modal-footer">Footer</div></div></div></div>');
  for(const name of ['bootstrap.css','stylesheet.css','codecart-admin-dark.css','codecart-main-ui.css']) await page.addStyleTag({path:path.join(view,'stylesheet',name)});
  await page.addStyleTag({content:css});
  await page.addScriptTag({path:path.join(view,'javascript/jquery/jquery-3.8.0.min.js')});
  const from=source.indexOf("var $menu=$manager.find('#ccp-context-menu');");
  const to=source.indexOf("$manager.find('#ccp-find-duplicates').on('click', function()",from);
  expect(from).toBeGreaterThan(0);
  expect(to).toBeGreaterThan(from);
  const script=source.slice(from,to).replace(/\{\{[^}]+\}\}/g,'Action');
  await page.addScriptTag({content:"var $manager=jQuery('#filemanager'),$more=$manager.find('.ccp-more-actions'),overlaySelector='.ccp-properties',$preview=jQuery('<div hidden>');function updateOperations(){};"+script});
  for(const width of [1440,1024,390,320]){
    await page.setViewportSize({width,height:800});
    const grid=page.locator('.ccp-files-scroll');
    const before=(await grid.boundingBox()).height;
    await page.locator('#ccp-image-properties-panel').evaluate(el=>el.hidden=false);
    await expect(page.locator('#ccp-image-properties-panel')).toBeVisible();
    expect(Math.abs((await grid.boundingBox()).height-before)).toBeLessThan(2);
    await page.locator('#ccp-image-properties-panel').evaluate(el=>el.hidden=true);
    const tile=page.locator('.ccp-files-tile');
    await tile.click({button:'right',position:{x:10,y:15}});
    const menu=page.locator('#ccp-context-menu');
    await expect(menu).toBeVisible();
    const m=await menu.boundingBox(), modal=await page.locator('.modal-content').boundingBox();
    expect(m.x).toBeGreaterThanOrEqual(Math.max(0,modal.x)-1);
    expect(m.y).toBeGreaterThanOrEqual(Math.max(0,modal.y)-1);
    expect(m.x+m.width).toBeLessThanOrEqual(Math.min(width,modal.x+modal.width)+1);
    expect(m.y+m.height).toBeLessThanOrEqual(Math.min(800,modal.y+modal.height)+1);
    await page.keyboard.press('Escape');
    await expect(menu).toBeHidden();
    await expect(tile.locator('.ccp-tile-menu')).toBeFocused();
  }
});
