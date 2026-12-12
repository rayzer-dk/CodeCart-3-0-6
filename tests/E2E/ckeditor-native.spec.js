const {test, expect} = require('@playwright/test');
const fs=require('node:fs');
const path=require('node:path');
const admin=path.resolve(__dirname,'../../upload/admin');
const origin='https://editor.codecart.test';
const original='<p class="lead">Original &amp; text</p><div class="custom-empty"></div>';
async function fixture(page,choice,missing=false) {
  const requests=[];
  page.on('console', msg=>{if(['warning','error'].includes(msg.type()))console.log('[editor browser] '+msg.text());});
  page.on('pageerror', error=>console.log('[editor pageerror] '+error.stack));
  await page.route(origin+'/**',async route=>{
    const url=new URL(route.request().url());
    if(url.pathname==='/') return route.fulfill({contentType:'text/html',body:'<!doctype html><html lang="en" data-ccp-editor="'+choice+'"><head><meta charset="utf-8"></head><body><form id="description"><textarea id="content" name="description" data-toggle="summernote"></textarea><button type="submit">Save</button></form></body></html>'});
    requests.push(url.pathname);
    if(missing && url.pathname.includes('/ckeditor5/v'))return route.fulfill({status:404,body:''});
    const file=path.join(admin,url.pathname);
    if(!fs.existsSync(file)||!fs.statSync(file).isFile())return route.fulfill({status:404,body:''});
    return route.fulfill({path:file,...(file.endsWith('.js')?{contentType:'application/javascript; charset=utf-8'}:{})});
  });
  await page.goto(origin+'/');
  await page.evaluate(value=>{document.querySelector('#content').value=value;document.querySelector('form').addEventListener('submit',e=>{e.preventDefault();window.saved=new FormData(e.target).get('description');});},original);
  await page.addScriptTag({path:path.join(admin,'view/javascript/jquery/jquery-3.8.0.min.js')});
  await page.addScriptTag({path:path.join(admin,'view/javascript/bootstrap/js/bootstrap.min.js')});
  await page.addScriptTag({path:path.join(admin,'view/javascript/editor/opencart.js')});
  return requests;
}
test('default Summernote does not download CKEditor',async({page})=>{
  const requests=await fixture(page,'summernote');
  await expect(page.locator('.note-editor')).toHaveCount(1);
  expect(requests.some(url=>url.includes('ckeditor'))).toBe(false);
});
test('native CKEditor preserves untouched HTML, supports code API and persists edit',async({page})=>{
  const requests=await fixture(page,'ckeditor5');
  await expect(page.locator('[data-ccp-ckeditor-ready="1"]')).toHaveCount(1,{timeout:30000});
  await expect(page.locator('.ck-editor')).toHaveCount(1);
  await expect(page.locator('.note-editor')).toHaveCount(0);
  await page.getByRole('button',{name:'Save',exact:true}).click();
  expect(await page.evaluate(()=>window.saved)).toBe(original);
  expect(await page.evaluate(()=>new FormData(document.querySelector('form')).get('description'))).toBe(original);
  await page.evaluate(()=>window.jQuery('#content').summernote('code','<p>Edited description</p>'));
  await page.getByRole('button',{name:'Save',exact:true}).click();
  expect(await page.evaluate(()=>window.saved)).toContain('Edited description');
  expect(await page.evaluate(()=>new FormData(document.querySelector('form')).get('description'))).toContain('Edited description');
  expect(requests.some(url=>url.endsWith('ckeditor5.umd.js'))).toBe(true);
});
test('missing CKEditor runtime falls back to native Summernote',async({page})=>{
  await fixture(page,'ckeditor5',true);
  await expect(page.locator('.note-editor')).toHaveCount(1,{timeout:30000});
  await expect(page.locator('.ck-editor')).toHaveCount(0);
});
