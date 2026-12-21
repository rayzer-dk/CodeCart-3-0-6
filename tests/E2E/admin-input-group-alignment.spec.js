const {test, expect} = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const view = path.resolve(__dirname, '../../upload/admin/view');
const source = fs.readFileSync(path.join(view,'template/design/layout_form.twig'),'utf8');
const stripTwig = text => text.replace(/\{%[\s\S]*?%\}/g,'').replace(/\{\{[\s\S]*?\}\}/g,'fixture');
const rawForm = source.match(/<form\b[\s\S]*?<\/form>/)[0];
const script = stripTwig(source.match(/<script[^>]*>\s*<!--([\s\S]*?)\/\/--><\/script>/)[1]
  .replace(/\{\{\s*route_row\s*\}\}/g,'100').replace(/\{\{\s*module_row\s*\}\}/g,'100'));
for (const core of ['stylesheet.css','stylesheet.min.css']) {
  test('joined native layout controls match their fields with '+core, async ({page}) => {
    await page.setContent('<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1"><div id="content"><div class="container-fluid">'+stripTwig(rawForm)+`<div class="input-group input-group-sm" id="small-group"><input class="form-control"><span class="input-group-btn"><button class="btn btn-default">Open</button></span></div><div class="input-group" id="normal-group"><input class="form-control"><span class="input-group-btn"><button class="btn btn-default">Open</button></span></div><table class="table"><tr><td><button class="btn btn-primary btn-sm" id="plain-action">Text</button><button class="btn btn-primary ccp-icon-action" id="icon-action">A</button></td></tr></table></div></div>`);
    for (const file of ['bootstrap.css',core,'codecart-admin-dark.css','codecart-main-ui.css']) await page.addStyleTag({path:path.join(view,'stylesheet',file)});
    await page.addScriptTag({path:path.join(view,'javascript/jquery/jquery-3.8.0.min.js')});
    await page.addScriptTag({content:'jQuery.fn.sortable = function(){return this;};'});
    await page.addScriptTag({content:script});
    await page.evaluate(()=>addModule('column-left'));
    await expect(page.locator('#module-row100')).toHaveCount(1);
    const groups=page.locator('#form-layout .input-group, #small-group');
    await expect(groups).toHaveCount(10);
    for(const width of [1280,390,320]){
      await page.setViewportSize({width,height:800});
      for(const group of await groups.all()){
        const field=group.locator(':scope > .form-control');
        const buttons=group.locator(':scope > .input-group-btn > .btn');
        const box=await field.boundingBox();
        expect(box.height).toBeCloseTo(34,0);
        for(const button of await buttons.all()){
          const b=await button.boundingBox();
          expect(b.height).toBeCloseTo(box.height,0);
          expect(Math.abs(b.y-box.y)).toBeLessThan(1);
        }
        const first=await buttons.first().boundingBox();
        expect(Math.abs(first.x-(box.x+box.width))).toBeLessThan(2);
        await expect(field).toHaveCSS('border-top-right-radius','0px');
        await expect(buttons.first()).toHaveCSS('border-top-left-radius','0px');
      }
      const regular=page.locator('#normal-group');
      const field=await regular.locator('.form-control').boundingBox(), btn=await regular.locator('.btn').boundingBox();
      expect(Math.abs(field.height-btn.height)).toBeLessThan(1);
      expect((await page.locator('#plain-action').boundingBox()).height).toBeLessThan(32);
      expect((await page.locator('#icon-action').boundingBox()).height).toBeCloseTo(width<768?35:30,0);
    }
    const colors=await page.locator('#module-row100 .input-group-btn > .btn').evaluateAll(nodes=>nodes.map(el=>getComputedStyle(el).backgroundColor));
    expect(new Set(colors).size).toBe(3);
  });
}
