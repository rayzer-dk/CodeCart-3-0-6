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
  await expect(badge).toHaveCSS('background-color','rgb(59, 132, 56)');
  await expect(badge).toHaveCSS('color','rgb(255, 255, 255)');
  await expect(badge).toHaveCSS('text-shadow','none');
});

test('scheduler icon buttons retain their own colors and dimensions',async({page})=>{
  await page.setContent('<main id="content"><table class="table codecart-scheduler-table"><tbody><tr><td class="codecart-scheduler-actions"><div class="ccp-scheduler-action-group">'+['primary','success','warning','danger'].map(k=>'<form><button type="button" class="btn ccp-icon-action btn-'+k+'">X</button></form>').join('')+'</div></td></tr></tbody></table></main>');
  for(const name of ['bootstrap.css','stylesheet.css','codecart_scheduler.css','codecart-main-ui.css']) await page.addStyleTag({path:path.join(view,name)});
  const expected={primary:'rgb(11, 111, 211)',success:'rgb(36, 163, 91)',warning:'rgb(191, 121, 0)',danger:'rgb(196, 49, 53)'};
  for(const [kind,color] of Object.entries(expected)){
    const button=page.locator('.codecart-scheduler-actions .btn-'+kind);
    const size=await page.evaluate(()=>innerWidth<768?'35px':'30px');
    await expect(button).toHaveCSS('background-color',color);
    await expect(button).toHaveCSS('color','rgb(255, 255, 255)');
    await expect(button).toHaveCSS('width',size);
    await expect(button).toHaveCSS('height',size);
  }
});

test('scheduler fits the panel with four actions on desktop and phone',async({page})=>{
  const head=['Завдання','Обробник','Інтервал','Статус','Останній запуск','Наступний запуск','Результат','Дії'];
  const action=['primary','primary','warning','danger'].map(k=>'<form><button type="button" class="btn ccp-icon-action btn-'+k+'">X</button></form>').join('');
  await page.setContent('<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><main id="content"><div class="table-responsive"><table class="table table-bordered codecart-scheduler-table"><thead><tr>'+head.map(x=>'<th>'+x+'</th>').join('')+'</tr></thead><tbody><tr data-scheduler-id="1"><td class="ccp-scheduler-task-cell"><div class="ccp-task-single-line"><strong class="ccp-task-name">Нагадування про покинуті кошики</strong><span class="label label-info">Системне</span></div></td><td data-label="Обробник"><code>cron/cart_reminder</code></td><td data-label="Інтервал">5 хв</td><td data-label="Статус"><span class="label label-success">Увімкнено</span></td><td data-label="Останній запуск">2026-12-20 12:57:47</td><td data-label="Наступний запуск">2026-12-20 13:02:47</td><td data-label="Результат" class="ccp-scheduler-result">Успішно 1 ms</td><td class="codecart-scheduler-actions"><div class="ccp-scheduler-action-group">'+action+'</div></td></tr></tbody></table></div></main>');
  for(const name of ['bootstrap.css','stylesheet.css','codecart_scheduler.css','codecart-admin-dark.css','codecart-main-ui.css']) await page.addStyleTag({path:path.join(view,name)});
  for(const width of [1660,1366,1024,390,360]){
    await page.setViewportSize({width,height:800});
    await page.evaluate(w=>{const el=document.querySelector('#content');el.style.cssText='margin:0!important;width:'+ (w>=992?w-235:w-24)+'px!important;'},width);
    const result=await page.locator('.table-responsive').evaluate(el=>{
      const cell=el.querySelector('.codecart-scheduler-actions').getBoundingClientRect();
      const buttons=[...el.querySelectorAll('button')].map(b=>b.getBoundingClientRect());
      return {fit:el.scrollWidth<=el.clientWidth+1,visible:buttons.every(b=>b.left>=cell.left-1&&b.right<=cell.right+1),oneRow:buttons.every(b=>Math.abs(b.top-buttons[0].top)<1)};
    });
    expect(result).toEqual({fit:true,visible:true,oneRow:true});
  }
});

test('status labels stay filled and readable on tables, dashboard and extension lists',async({page})=>{
  const labels=['primary','info','success','warning','danger','default'];
  await page.setContent('<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><main id="content"><div class="table-responsive"><table class="table codecart-scheduler-table"><tbody><tr>'+labels.map(k=>'<td><span class="label label-'+k+'">'+k+'</span></td>').join('')+'</tr></tbody></table></div><div id="extension"><span class="ccp-extension-status ccp-extension-status-on">Enabled</span><span class="ccp-extension-status ccp-extension-status-off">Disabled</span></div><div id="codecart-health-dashboard"><div class="ccp-status-row state-ok"><span>Database</span><strong>OK</strong></div><div class="ccp-status-row state-warning"><span>Cache</span><strong>Warning</strong></div><div class="ccp-status-row state-error"><span>Security</span><strong>Error</strong></div></div><span class="ccp-qpf-quantity-value"><span class="label label-success">100</span></span></main>');
  for(const name of ['bootstrap.css','stylesheet.css','codecart-dashboard.css','codecart-admin-dark.css','codecart-main-ui.css']) await page.addStyleTag({path:path.join(view,name)});
  const source=require('node:fs').readFileSync(path.resolve(view,'../template/marketplace/extension.twig'),'utf8');
  await page.addStyleTag({content:source.match(/<style>([\s\S]*?)<\/style>/)[1]});
  for(const dark of [false,true]){
    await page.evaluate(d=>document.documentElement.classList.toggle('ccp-admin-dark',d),dark);
    await expect(page.locator('.codecart-scheduler-table .label-success')).toHaveCSS('background-color','rgb(59, 132, 56)');
    await expect(page.locator('.codecart-scheduler-table .label-warning')).toHaveCSS('background-color','rgb(207, 48, 52)');
    await expect(page.locator('.ccp-extension-status-on')).toHaveCSS('background-color','rgb(59, 132, 56)');
    const colors=await page.locator('.label,.ccp-extension-status').evaluateAll(elements=>elements.map(el=>{
      const s=getComputedStyle(el);
      const luminance=c=>c.match(/\d+/g).slice(0,3).map(v=>+v/255).map(v=>v<=.04045?v/12.92:((v+.055)/1.055)**2.4).reduce((a,v,i)=>a+v*[.2126,.7152,.0722][i],0);
      const a=luminance(s.color), b=luminance(s.backgroundColor);
      return {color:s.color,contrast:(Math.max(a,b)+.05)/(Math.min(a,b)+.05),shadow:s.textShadow};
    }));
    expect(colors.every(c=>c.color==='rgb(255, 255, 255)'&&c.contrast>=4.5&&c.shadow==='none')).toBe(true);
    for(const value of await page.locator('.ccp-status-row>strong').all()) await expect(value).toHaveCSS('background-color','rgba(0, 0, 0, 0)');
  }
});

test('referrer policy explanations follow the selected protocol token',async({page})=>{
  const fs=require('node:fs');
  const template=fs.readFileSync(path.resolve(view,'../template/tool/codecart_core.twig'),'utf8');
  const script=[...template.matchAll(/<script>([\s\S]*?)<\/script>/g)].find(m=>m[1].includes("getElementById('referrer-policy-description')"))[1];
  const policies=['strict-origin-when-cross-origin','same-origin','no-referrer','origin','origin-when-cross-origin','strict-origin','no-referrer-when-downgrade','unsafe-url'];
  const language=fs.readFileSync(path.resolve(view,'../../language/uk-ua/tool/codecart_core.php'),'utf8');
  const read=k=>language.match(new RegExp("\\$_\\['"+k+"'\\] = '([^']+)';"))[1];
  for(const locale of ['en-gb','ru-ru','uk-ua']){
    const source=fs.readFileSync(path.resolve(view,'../../language',locale,'tool/codecart_core.php'),'utf8');
    for(const policy of policies){
      const key='text_referrer_'+policy.replaceAll('-','_');
      expect(source.includes("'"+key+"'")).toBe(true);
      expect(source.includes("'"+key+"_help'")).toBe(true);
    }
  }
  await page.setContent('<select id="input-security-referrer-policy" name="codecart_security_referrer_policy" aria-describedby="referrer-policy-description">'+policies.slice(0,6).map(k=>'<option value="'+k+'" data-description="'+read('text_referrer_'+k.replaceAll('-','_')+'_help')+'">'+read('text_referrer_'+k.replaceAll('-','_'))+'</option>').join('')+'</select><p id="referrer-policy-description" aria-live="polite"></p>');
  await page.addScriptTag({content:script});
  for(const policy of policies.slice(0,6)){
    await page.locator('select').selectOption(policy);
    await expect(page.locator('select')).toHaveValue(policy);
    await expect(page.locator('#referrer-policy-description')).toHaveText(read('text_referrer_'+policy.replaceAll('-','_')+'_help'));
  }
});

// Extensions can inject their own icon sizes directly into the header.
test('header dropdown glyphs use the native 17px size without resizing badges or menu content', async ({page}) => {
  await page.setContent('<header id="header"><ul class="nav navbar-nav navbar-right">' +
    '<li class="dropdown hidden-xs hidden-sm"><a class="dropdown-toggle"><span class="label label-success pull-left">38</span><i id="chat" class="fa fa-comments-o" style="font-size:24px">●</i></a><ul class="dropdown-menu"><li><a href="#"><i id="nested" class="fa" style="font-size:12px">●</i>Menu</a></li></ul></li>' +
    '<li id="smsfly-quick-access" class="dropdown"><a class="dropdown-toggle smsfly-quick-icon"><i id="sms" class="fa fa-rocket fa-lg">●</i></a></li>' +
    '<li class="ccp-modification-refresh-menu"><a href="#"><i id="native" class="fa fa-refresh">●</i></a></li>' +
    '<li class="dropdown ccp-admin-profile"><a class="dropdown-toggle"><i id="profile" class="fa" style="font-size:23px">●</i></a></li>' +
    '</ul></header><main><i id="outside" class="fa" style="font-size:24px">●</i></main>');
  for(const name of ['bootstrap.css','stylesheet.css','codecart-admin-dark.css','codecart-main-ui.css']) await page.addStyleTag({path:path.join(view,name)});
  // Match SMS-Fly's original stylesheet, loaded after the core styles.
  await page.addStyleTag({content:'#smsfly-quick-access > .smsfly-quick-icon .fa-rocket{font-size:19px;line-height:20px}'});
  for(const dark of [false,true]) {
    await page.evaluate(d=>document.documentElement.classList.toggle('ccp-admin-dark',d),dark);
    for(const id of ['chat','sms','native']) {
      await expect(page.locator('#'+id)).toHaveCSS('font-size','17px');
      await expect(page.locator('#'+id)).toHaveCSS('width','19px');
    }
    await expect(page.locator('#nested')).toHaveCSS('font-size','12px');
    await expect(page.locator('#profile')).toHaveCSS('font-size','23px');
    await expect(page.locator('#outside')).toHaveCSS('font-size','24px');
    await expect(page.locator('#header .label')).toHaveText('38');
  }
});

