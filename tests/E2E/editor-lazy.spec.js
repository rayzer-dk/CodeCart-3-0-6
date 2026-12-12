const {test, expect} = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const admin=path.resolve(__dirname,'../../upload/admin');
const origin='https://editor-lazy.codecart.test';
const field=(id)=>'<textarea id="'+id+'" name="'+id+'" data-toggle="summernote">&lt;p&gt;'+id+' original&lt;/p&gt;</textarea>';
async function fixture(page,choice='summernote',legacy=false){
    const requests=[];
    const html='<!doctype html><html lang="en" data-ccp-editor="'+choice+'"><head><meta charset="utf-8"><style>.tab-content>.tab-pane{display:none}.tab-content>.active{display:block}</style></head><body>'+
        '<form id="form"><ul class="nav nav-tabs"><li class="active"><a href="#general" data-toggle="tab">General</a></li><li><a id="outer-tab" href="#extra" data-toggle="tab">Extra</a></li></ul>'+
        '<div class="tab-content"><div id="general" class="tab-pane active">'+field('first')+'</div>'+
        '<div id="extra" class="tab-pane"><ul class="nav nav-tabs"><li class="active"><a href="#lang-a" data-toggle="tab">Language A</a></li><li><a id="inner-tab" href="#lang-b" data-toggle="tab">Language B</a></li></ul>'+
        '<div class="tab-content"><div id="lang-a" class="tab-pane active">'+field('second')+'</div><div id="lang-b" class="tab-pane">'+field('third')+'</div></div></div></div>'+
        '<div hidden>'+Array.from({length:12},(_,i)=>field('hidden'+i)).join('')+'</div><button id="submit" type="submit">Save</button></form>'+
        '<button id="tip" data-toggle="tooltip" title="Tooltip test">Tip</button></body></html>';
    await page.route(origin+'/**',async route=>{
        const url=new URL(route.request().url());
        if(url.pathname==='/')return route.fulfill({contentType:'text/html',body:html});
        requests.push(url.pathname);
        const file=path.join(admin,url.pathname);
        if(!fs.existsSync(file)||!fs.statSync(file).isFile())return route.fulfill({status:404,body:''});
        return route.fulfill({path:file,...(file.endsWith('.js')?{contentType:'application/javascript; charset=utf-8'}:{})});
    });
    page.on('console',msg=>{if(['warning','error'].includes(msg.type()))console.log('[lazy editor] '+msg.text());});
    await page.goto(origin+'/');
    await page.addStyleTag({path:path.join(admin,'view/stylesheet/bootstrap.css')});
    await page.addScriptTag({path:path.join(admin,'view/javascript/jquery/jquery-3.8.0.min.js')});
    await page.addScriptTag({path:path.join(admin,'view/javascript/bootstrap/js/bootstrap.min.js')});
    if(legacy){
        await page.addStyleTag({url:origin+'/view/javascript/summernote/summernote.min.css?v=vendor'});
        await page.addScriptTag({url:origin+'/view/javascript/summernote/summernote.min.js?v=vendor'});
    }
    await page.addScriptTag({path:path.join(admin,'view/javascript/common.js')});
    await page.evaluate(()=>document.querySelector('form').addEventListener('submit',event=>{
        event.preventDefault();window.saved=Object.fromEntries(new FormData(event.target));
    }));
    await page.addScriptTag({path:path.join(admin,'view/javascript/editor/opencart.js')});
    return requests;
}
test('Summernote creates only active nested tab editors, leaves hidden source intact and defers CodeMirror',async({page})=>{
    const requests=await fixture(page);
    await expect(page.locator('.note-editor')).toHaveCount(1,{timeout:30000});
    expect(requests.some(url=>url.includes('/codemirror/'))).toBe(false);
    expect(await page.evaluate(()=>Array.from(document.querySelectorAll('.note-btn,.note-color-btn')).filter(el=>window.jQuery(el).data('bs.tooltip')).length)).toBe(0);
    expect(await page.evaluate(()=>window.jQuery('#third').summernote('code'))).toBe('<p>third original</p>');
    await page.evaluate(()=>window.jQuery('#third').summernote('code','<p>third replaced</p>'));
    await expect(page.locator('.note-editor')).toHaveCount(1);
    await page.locator('#submit').click();
    expect(await page.evaluate(()=>window.saved.third)).toBe('<p>third replaced</p>');
    expect(await page.evaluate(()=>window.saved.hidden11)).toBe('<p>hidden11 original</p>');
    await page.locator('#outer-tab').click();
    await expect(page.locator('.note-editor')).toHaveCount(2);
    await page.locator('#inner-tab').click();
    await expect(page.locator('.note-editor')).toHaveCount(3);
    await page.evaluate(()=>{window.CodeCartEditorLoader.request();window.CodeCartEditorLoader.request();});
    await expect(page.locator('.note-editor')).toHaveCount(3);
    await expect(page.locator('#general .note-editor')).toHaveCount(1); // Existing editors are retained.
    await page.locator('#lang-b .btn-codeview').click();
    await expect(page.locator('#lang-b .CodeMirror')).toHaveCount(1,{timeout:30000});
    expect(requests.some(url=>url.endsWith('/codemirror.js'))).toBe(true);
    await page.locator('#lang-b .btn-codeview').click();
    await expect(page.locator('#lang-b .note-editor')).not.toHaveClass(/codeview/);
});
test('legacy assets with alternate version query are reused and admin tooltip stays lazy',async({page})=>{
    const requests=await fixture(page,'summernote',true);
    await expect(page.locator('.note-editor')).toHaveCount(1,{timeout:30000});
    expect(requests.filter(url=>url.endsWith('/summernote.min.js'))).toHaveLength(1);
    expect(requests.filter(url=>url.endsWith('/summernote.min.css'))).toHaveLength(1);
    expect(await page.evaluate(()=>!!window.jQuery('#tip').data('bs.tooltip'))).toBe(false);
    await page.locator('#tip').focus();
    await expect.poll(()=>page.evaluate(()=>!!window.jQuery('#tip').data('bs.tooltip'))).toBe(true);
    await page.evaluate(()=>window.jQuery('body').append('<button id="dynamic-tip" data-toggle="tooltip" title="Dynamic tip">Dynamic</button>'));
    expect(await page.evaluate(()=>!!window.jQuery('#dynamic-tip').data('bs.tooltip'))).toBe(false);
    await page.locator('#dynamic-tip').focus();
    await expect.poll(()=>page.evaluate(()=>!!window.jQuery('#dynamic-tip').data('bs.tooltip'))).toBe(true);
});
test('CKEditor creates only opened nested tab fields and retains untouched hidden HTML',async({page})=>{
    await fixture(page,'ckeditor5');
    await expect(page.locator('[data-ccp-ckeditor-ready="1"]')).toHaveCount(1,{timeout:30000});
    expect(await page.evaluate(()=>window.jQuery('#third').summernote('code'))).toBe('<p>third original</p>');
    await page.locator('#submit').click();
    expect(await page.evaluate(()=>window.saved.third)).toBe('<p>third original</p>');
    await page.locator('#outer-tab').click();
    await expect(page.locator('[data-ccp-ckeditor-ready="1"]')).toHaveCount(2,{timeout:30000});
    await page.locator('#inner-tab').click();
    await expect(page.locator('[data-ccp-ckeditor-ready="1"]')).toHaveCount(3,{timeout:30000});
    await expect(page.locator('.note-editor')).toHaveCount(0);
});


test('native Summernote color palettes are created on demand, once per editor',async({page})=>{
    await fixture(page);
    const first=page.locator('#general .note-toolbar .note-color-all');
    await expect(first).toHaveCount(1,{timeout:30000});
    await expect(first.locator('.note-color-btn')).toHaveCount(0);
    await first.locator('.dropdown-toggle').click();
    await expect(first.locator('.note-color-btn').first()).toBeVisible();
    const count=await first.locator('.note-color-btn').count();
    expect(count).toBeGreaterThan(16);
    await first.locator('.dropdown-toggle').click();
    await first.locator('.dropdown-toggle').click();
    await expect(first.locator('.note-color-btn')).toHaveCount(count);
    await first.locator('.dropdown-toggle').click();
    await page.locator('#outer-tab').click();
    const second=page.locator('#lang-a .note-toolbar .note-color-all');
    await expect(second).toHaveCount(1,{timeout:30000});
    await expect(second.locator('.note-color-btn')).toHaveCount(0);
    await second.locator('.dropdown-toggle').click();
    await expect(second.locator('.note-color-btn')).toHaveCount(count);
    await expect(first.locator('.note-color-btn')).toHaveCount(count);
    await expect(page.locator('#lang-b .note-editor')).toHaveCount(0);
});
