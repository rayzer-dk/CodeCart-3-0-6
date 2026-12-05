const {test, expect} = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const view = path.resolve(__dirname,'../../upload/admin/view');
test('dark mode softens separators, retains tab accent and themes known extension cards',async({page})=>{
  const widget=fs.readFileSync(path.join(view,'template/extension/dashboard/domovyk_info.twig'),'utf8');
  const css=widget.match(/<style>([\s\S]*?)<\/style>/)[1];
  await page.setContent('<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1"><header id="header"><div class="navbar-header">Logo</div><ul class="nav navbar-right"><li><a href="#x">Menu</a></li><li><a href="#y">Profile</a></li></ul></header><main id="content"><ul class="nav nav-tabs"><li class="active"><a href="#a">Active</a></li><li><a href="#b">Inactive</a></li></ul><div class="ccp-domovyk-actions"><button class="btn btn-primary">Action</button></div><hr><div class="ccimp-wrap"><div class="ccimp-card"><div class="ccimp-card-title">Title</div><div class="ccimp-card-subtitle">Help</div><img id="preview" style="background:#fff" alt="Preview"></div></div><div class="seo-url-pro-page"><div class="seo-url-pro-card"><h4>SEO card</h4><div class="seo-url-pro-help">Help</div><span class="label label-success">OK</span></div></div></main>');
  for(const name of ['bootstrap.css','stylesheet.css']) await page.addStyleTag({path:path.join(view,'stylesheet',name)});
  // Match the explicit light colors shown in the deployed extension inspector.
  await page.addStyleTag({content:'.ccimp-wrap .ccimp-card,.seo-url-pro-page .seo-url-pro-card{background:#fff;border:1px solid #e5e7eb;color:#344054}.ccimp-card-subtitle,.seo-url-pro-help{color:#667085}'});
  await page.addStyleTag({path:path.join(view,'stylesheet','codecart-admin-dark.css')});
  await page.addStyleTag({path:path.join(view,'stylesheet','codecart-main-ui.css')});
  await page.addStyleTag({content:css});
  const header=page.locator('#header .navbar-right>li').first();
  const active=page.locator('.nav-tabs li.active a'), inactive=page.locator('.nav-tabs li:not(.active) a');
  const cards=page.locator('.ccimp-card,.seo-url-pro-card');
  const actions=page.locator('.ccp-domovyk-actions');
  const snapshot=async()=>({header:await header.evaluate(el=>getComputedStyle(el).borderLeftColor),tab:await active.evaluate(el=>getComputedStyle(el).borderTopColor),card:await cards.first().evaluate(el=>getComputedStyle(el).backgroundColor),line:await actions.evaluate(el=>getComputedStyle(el).borderTopColor),badge:await page.locator('.label-success').evaluate(el=>getComputedStyle(el).backgroundColor)});
  const light=await snapshot();
  await page.evaluate(()=>document.documentElement.classList.add('ccp-admin-dark'));
  await expect(header).toHaveCSS('border-left-color','rgb(48, 60, 73)');
  await expect(actions).toHaveCSS('border-top-color','rgb(48, 60, 73)');
  await expect(actions).toHaveCSS('border-bottom-color','rgb(48, 60, 73)');
  await expect(page.locator('hr')).toHaveCSS('border-top-color','rgb(48, 60, 73)');
  await expect(active).toHaveCSS('border-top-color','rgb(87, 153, 245)');
  await inactive.hover();
  await expect(inactive).toHaveCSS('border-top-color','rgb(70, 86, 104)');
  await expect(active).toHaveCSS('border-top-color','rgb(87, 153, 245)');
  await active.focus();
  await expect(active).toHaveCSS('border-top-color','rgb(87, 153, 245)');
  for(const card of await cards.all()){
    await expect(card).toHaveCSS('background-color','rgb(24, 33, 43)');
    await expect(card).toHaveCSS('color','rgb(220, 229, 239)');
  }
  await expect(page.locator('.seo-url-pro-help')).toHaveCSS('color','rgb(165, 180, 196)');
  await expect(page.locator('#preview')).toHaveCSS('background-color','rgb(255, 255, 255)');
  await expect(page.locator('.label-success')).toHaveCSS('background-color',light.badge);
  await page.evaluate(()=>document.documentElement.classList.remove('ccp-admin-dark'));
  await page.mouse.move(0,0);
  await active.evaluate(el=>el.blur());
  expect(await snapshot()).toEqual(light);
});
