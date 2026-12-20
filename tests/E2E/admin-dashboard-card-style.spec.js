const {test, expect} = require('@playwright/test');
const path = require('node:path');
const view = path.resolve(__dirname,'../../upload/admin/view/stylesheet');

for (const dark of [false,true]) test('classic blue dashboard cards and plain stock digits in '+(dark?'dark':'light')+' mode',async({page},testInfo)=>{
  await page.setContent('<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><main id="content" class="ccp-dashboard"><div style="margin:20px"><div class="tile tile-primary"><div class="tile-heading">Customers <span class="pull-right">0%</span></div><div class="tile-body"><i class="fa fa-user" aria-hidden="true">●</i><h2>133</h2></div><div class="tile-footer"><a href="#customers">More</a></div></div><span class="ccp-qpf-quantity-value"><span class="label label-success">100</span></span></div></main>');
  for(const name of ['bootstrap.css','stylesheet.css','codecart-admin-dark.css','codecart-main-ui.css']) await page.addStyleTag({path:path.join(view,name)});
  if(dark) await page.evaluate(()=>document.documentElement.classList.add('ccp-admin-dark'));
  const tile=page.locator('.tile-primary'),icon=tile.locator('.tile-body i'),badge=page.locator('.ccp-qpf-quantity-value .label-success');
  await expect(tile).toHaveCSS('background-color','rgb(11, 111, 211)');
  for (const selector of ['.tile-heading','.tile-body h2','.tile-footer a']) await expect(tile.locator(selector)).toHaveCSS('color','rgb(255, 255, 255)');
  await page.mouse.move(0,0);
  await expect(icon).toHaveCSS('opacity','0.35');
  if (!testInfo.project.use.isMobile) {
    await tile.hover();
    await expect(icon).toHaveCSS('opacity','1');
  }
  await tile.locator('.tile-footer a').focus();
  await expect(icon).toHaveCSS('opacity','1');
  await expect(badge).toHaveCSS('background-color','rgb(22, 130, 68)');
  await expect(badge).toHaveCSS('color','rgb(255, 255, 255)');
  await expect(badge).toHaveCSS('text-shadow','none');
});

test('scheduler icon buttons retain their own colors and dimensions',async({page})=>{
  await page.setContent('<main id="content"><table class="table codecart-scheduler-table"><tbody><tr><td class="codecart-scheduler-actions"><div class="ccp-scheduler-action-group">'+['primary','success','warning','danger'].map(k=>'<form><button type="button" class="btn ccp-icon-action btn-'+k+'">X</button></form>').join('')+'</div></td></tr></tbody></table></main>');
  for(const name of ['bootstrap.css','stylesheet.css','codecart_scheduler.css','codecart-main-ui.css']) await page.addStyleTag({path:path.join(view,name)});
  const expected={primary:'rgb(11, 111, 211)',success:'rgb(36, 163, 91)',warning:'rgb(139, 86, 21)',danger:'rgb(179, 56, 50)'};
  for(const [kind,color] of Object.entries(expected)){
    const button=page.locator('.codecart-scheduler-actions .btn-'+kind);
    await expect(button).toHaveCSS('background-color',color);
    await expect(button).toHaveCSS('color','rgb(255, 255, 255)');
    await expect(button).toHaveCSS('width','35px');
    await expect(button).toHaveCSS('height','35px');
  }
});
