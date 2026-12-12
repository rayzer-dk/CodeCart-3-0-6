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
    // Bootstrap creates a touch backdrop while the dropdown is open.
    // Dismiss by clicking outside, as a user would on mobile.
    await page.mouse.click(2,2);
    await expect(first.locator('.note-dropdown-menu')).toBeHidden();
    await first.locator('.dropdown-toggle').click();
    await expect(first.locator('.note-color-btn')).toHaveCount(count);
    const swatch=first.locator('.note-holder[data-event="foreColor"] .note-color-btn').nth(3);
    const color=await swatch.getAttribute('data-value');
    await swatch.click();
    await expect(first.locator('.note-current-color-button')).toHaveAttribute('data-forecolor',color);
    await page.mouse.click(2,2);
    await expect(first.locator('.note-dropdown-menu')).toBeHidden();
    await page.locator('#outer-tab').click();
    const second=page.locator('#lang-a .note-toolbar .note-color-all');
    await expect(second).toHaveCount(1,{timeout:30000});
    await expect(second.locator('.note-color-btn')).toHaveCount(0);
    await second.locator('.dropdown-toggle').click();
    await expect(second.locator('.note-color-btn')).toHaveCount(count);
    await expect(first.locator('.note-color-btn')).toHaveCount(count);
    await expect(page.locator('#lang-b .note-editor')).toHaveCount(0);
});


test('CKEditor keeps a single row with image insertion among the regular tools',async({page})=>{
    await fixture(page,'ckeditor5');
    await expect(page.locator('[data-ccp-ckeditor-ready="1"]')).toHaveCount(1,{timeout:30000});
    await page.evaluate(()=>{const meta=document.createElement('meta');meta.name='viewport';meta.content='width=device-width, initial-scale=1';document.head.append(meta);});
    const toolbar=page.locator('#general .ck-editor__top .ck-toolbar').first();
    const image=toolbar.locator('[data-cke-tooltip-text="Image manager"]');
    for(const width of [1440,1100,800,390,320]){
        await page.setViewportSize({width,height:800});
        await expect.poll(async()=> (await toolbar.boundingBox()).height).toBeLessThan(60);
        if(width>=1100){
            await expect(toolbar.locator('.ck-toolbar__items > [data-cke-tooltip-text="Image manager"]')).toBeVisible();
            expect(await image.evaluate(el=>el!==el.parentElement.firstElementChild)).toBe(true);
        }else if(!await image.isVisible()){
            await toolbar.locator('.ck-toolbar__grouped-dropdown > .ck-dropdown__button').click();
            await expect(image).toBeVisible();
            await page.keyboard.press('Escape');
        }
    }
});

test('native Summernote inserts special characters and escaped literal code',async({page})=>{
    await fixture(page);
    const editor=page.locator('#general .note-editor');
    await expect(editor).toHaveCount(1,{timeout:30000});
    await editor.locator('.note-editable').click();
    await page.keyboard.press('End');
    await editor.locator('button[aria-label="Special characters"]').click();
    await page.locator('.ccp-special-grid button').filter({hasText:'©'}).click();
    await expect(editor.locator('.note-editable')).toContainText('©');
    await editor.locator('button[aria-label="Insert code block"]').click();
    const literal='<script>alert(1)</script>\nconst x=2;';
    await page.locator('.ccp-code-block-input').fill(literal);
    await page.locator('.ccp-code-block-insert').click();
    await expect(editor.locator('.note-editable pre code')).toHaveText(literal);
    await expect(editor.locator('.note-editable script')).toHaveCount(0);
    await editor.locator('.btn-codeview').click();
    await expect(editor.locator('.CodeMirror')).toHaveCount(1,{timeout:30000});
    await expect.poll(()=>editor.evaluate(el=>{
        const line=el.querySelector('.CodeMirror-code .CodeMirror-line').getBoundingClientRect();
        const gutter=el.querySelector('.CodeMirror-gutters').getBoundingClientRect();
        const number=el.querySelector('.CodeMirror-gutter-wrapper .CodeMirror-linenumber').getBoundingClientRect();
        return line.left-Math.max(gutter.right,number.right);
    })).toBeGreaterThanOrEqual(-1);
});


test('saved source theme loads before initial CodeMirror layout and visible numbers do not overlap code',async({page})=>{
    await page.addInitScript(()=>localStorage.setItem('codecart_codemirror_theme','cobalt'));
    await fixture(page);
    const editor=page.locator('#general .note-editor');
    await expect(editor).toHaveCount(1,{timeout:30000});
    // Exercise real delayed CSS, with the original theme already selected.
    const themePattern='**/view/javascript/codemirror/theme/cobalt.css*';
    await page.route(themePattern,async route=>{
        await new Promise(resolve=>setTimeout(resolve,300));
        await route.fulfill({path:path.join(admin,'view/javascript/codemirror/theme/cobalt.css'),contentType:'text/css'});
    });
    const check=async theme=>{
        await expect(editor.locator('.CodeMirror')).toHaveClass(new RegExp('cm-s-'+theme+'(?: |$)'),{timeout:30000});
        await expect.poll(()=>editor.evaluate(el=>{
            const gutter=el.querySelector('.CodeMirror-gutters').getBoundingClientRect();
            const numbers=Array.from(el.querySelectorAll('.CodeMirror-gutter-wrapper .CodeMirror-linenumber'));
            const lines=Array.from(el.querySelectorAll('.CodeMirror-code .CodeMirror-line'));
            if(!numbers.length||!lines.length||!gutter.width||gutter.width>100)return -100;
            return Math.min(...lines.map(line=>line.getBoundingClientRect().left))-Math.max(gutter.right,...numbers.map(number=>number.getBoundingClientRect().right));
        })).toBeGreaterThanOrEqual(-1);
    };
    await editor.locator('.btn-codeview').click();
    await check('cobalt');
    await expect.poll(()=>page.evaluate(()=>Array.from(document.styleSheets).some(sheet=>sheet.href&&sheet.href.includes('/theme/cobalt.css')))).toBe(true);
    for(const theme of ['default','monokai','dracula','cobalt']){
        await editor.locator('.ccp-codemirror-theme').selectOption(theme);
        await check(theme);
    }
    await editor.locator('.btn-codeview').click();
    await expect(editor.locator('.CodeMirror')).toHaveCount(0);
    await editor.locator('.btn-codeview').click();
    await check('cobalt');
});
