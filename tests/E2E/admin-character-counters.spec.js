const {test, expect} = require('@playwright/test');
const path = require('node:path');
const view = path.resolve(__dirname, '../../upload/admin/view');

for (const core of ['stylesheet.css', 'stylesheet.min.css']) {
  for (const helperFirst of [true, false]) {
    test('character counters stay inside fields with SEO helper (' + core + ', helper first=' + helperFirst + ')', async ({page}) => {
      await page.route('http://counter.test/**', route => route.fulfill({ contentType:'text/html', body:`<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1"><main id="content"><form>
      <div><input class="form-control" type="text" name="product_description[1][name]" id="name" value="Product"></div>
      <div><textarea class="form-control" name="product_description[1][meta_description]" id="description" rows="5">Description</textarea></div>
      <div><input class="form-control" type="text" name="model" id="model" value="RZ-448"></div></form></main>` }));
      await page.goto('http://counter.test/?route=catalog/product/edit');
      for (const file of ['bootstrap.css', core, 'codecart-admin-dark.css', 'codecart-main-ui.css']) {
        await page.addStyleTag({path:path.join(view,'stylesheet',file)});
      }
      await page.addStyleTag({content:'.ccp-meta-counter{display:inline-flex;margin-top:6px;padding:5px 9px;border:1px solid #d9edf7} form>div{margin:12px}'});
      await page.addScriptTag({path:path.join(view,'javascript/jquery/jquery-3.8.0.min.js')});
      const addHelpers=()=>page.evaluate(()=>{
        for (const id of ['name','description']) {
          const field=document.getElementById(id);
          const helper=document.createElement('div'); helper.className='ccp-meta-counter'; helper.textContent='Characters / norm'; field.after(helper);
        }
      });
      if(helperFirst) await addHelpers();
      await page.addScriptTag({path:path.join(view,'javascript/codecart-admin-ui.js')});
      await expect(page.locator('.ccp-char-counter')).toHaveCount(3);
      if(!helperFirst) await addHelpers();
      for(const width of [360,1280]) {
        await page.setViewportSize({width,height:800});
        for (const dark of [false,true]) {
          await page.evaluate(d=>document.documentElement.classList.toggle('ccp-admin-dark',d),dark);
          for (const id of ['name','description','model']) {
            const field=page.locator('#'+id), count=field.locator('..').locator('.ccp-char-counter');
            const a=await field.boundingBox(),b=await count.boundingBox();
            expect(b.y).toBeGreaterThanOrEqual(a.y-1); expect(b.y+b.height).toBeLessThanOrEqual(a.y+a.height+1);
            expect(b.x+b.width).toBeLessThanOrEqual(a.x+a.width+1);
            if(id!=='description') expect(Math.abs(a.y+a.height/2-b.y-b.height/2)).toBeLessThanOrEqual(1);
            await field.fill('ABCD'); await expect(count).toHaveText('4');
          }
        }
      }
    });
  }
}
