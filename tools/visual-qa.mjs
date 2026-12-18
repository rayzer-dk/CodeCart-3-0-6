import { mkdir, readFile, writeFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import path from 'node:path';
import {expectedGeometryChecks,measureGeometry} from './visual-qa-geometry.mjs';

const require = createRequire(import.meta.url);
const {chromium, firefox, webkit} = require('playwright');
const base = new URL(process.env.E2E_BASE_URL || 'http://127.0.0.1:8080/');
if (!['localhost', '127.0.0.1', '[::1]'].includes(base.hostname) || base.username || base.password) {
  throw new Error('Visual QA requires a disposable local shop.');
}
const phase = process.env.VISUAL_QA_PHASE || 'shop';
if (!['installer','shop'].includes(phase)) throw new Error('Unknown Visual QA phase');
const productId = process.env.E2E_PRODUCT_ID;
const categoryId = process.env.E2E_CATEGORY_ID;
const username = process.env.E2E_ADMIN_USERNAME;
const password = process.env.E2E_ADMIN_PASSWORD;
if (!username || !password || (phase === 'shop' && (!/^\d+$/.test(productId || '') || !/^\d+$/.test(categoryId || '')))) throw new Error('QA fixture identifiers and admin credentials required');
if (phase === 'installer' && (process.env.VISUAL_QA_DISPOSABLE_INSTALL !== '1' || base.origin !== 'http://127.0.0.1:8080' || base.pathname !== '/')) throw new Error('Installer phase requires explicit consent to install the isolated CI fixture');
const out = path.resolve(process.env.VISUAL_QA_OUTPUT || 'visual-qa');
const profiles = [
  ['chromium-360', chromium, 360, 800, true], ['chromium-430', chromium, 430, 932, true],
  ['chromium-768', chromium, 768, 1024, true], ['chromium-1366', chromium, 1366, 768, false],
  ['chromium-1920', chromium, 1920, 1080, false], ['chromium-2560', chromium, 2560, 1440, false],
  ['firefox-1366', firefox, 1366, 768, false], ['webkit-390', webkit, 390, 844, true]
];
const installerProfiles = [['chromium-320', chromium, 320, 800, true], ...profiles];
const source = process.env.VISUAL_QA_SOURCE || 'local';
const prior = phase === 'shop' && process.env.VISUAL_QA_APPEND === '1'
  ? JSON.parse(await readFile(path.join(out,'manifest.json'),'utf8')) : null;
if (prior && (prior.version !== 1 || prior.source !== source || prior.phase !== 'installer')) throw new Error('Cannot append mismatched installer evidence');
const pages = prior?.pages || [];
const manifest = { version: 1, source, phase, profiles: (phase === 'installer' || prior ? installerProfiles : profiles).map(p => p[0]), pages };
const axe = require.resolve('axe-core/axe.min.js');
const errors = prior?.errors || [];

function route(name, admin = false, extra = {}) {
  const url = new URL(admin ? 'admin/index.php' : 'index.php', base);
  url.searchParams.set('route', name);
  for (const [k,v] of Object.entries(extra)) url.searchParams.set(k, v);
  return url.href;
}
async function loaded(page, url, selector = '#content') {
  const response = await page.goto(url, { waitUntil: 'domcontentloaded' });
  if (!response?.ok()) throw new Error(`Page HTTP ${response?.status() ?? 'no response'}`);
  await page.locator(selector).first().waitFor({ state: 'visible' });
  if (await page.locator('body').innerText().then(s => /Fatal error|Uncaught Exception|mysqli_sql_exception|PHP Parse error/i.test(s))) throw new Error('Server error visible in page');
}
async function settle(page) {
  await page.evaluate(async () => {
    await Promise.race([document.fonts.ready, new Promise(r => setTimeout(r, 2000))]);
    const visible = Array.from(document.images).filter(img => img.getBoundingClientRect().top < innerHeight && img.getBoundingClientRect().bottom > 0);
    await Promise.race([Promise.allSettled(visible.map(img => img.decode())), new Promise(r => setTimeout(r, 2500))]);
    if (window.jQuery) await new Promise(resolve => {
      const start = Date.now(); const idle = () => window.jQuery.active === 0 || Date.now() - start > 2500 ? resolve() : setTimeout(idle, 50); idle();
    });
  });
  // The catalog quality indicators are loaded with fetch/IntersectionObserver,
  // not jQuery.active. Stabilize visible badges before comparing screenshots.
  await page.waitForFunction(() => Array.from(document.querySelectorAll('.cc-quality-table:not(.cc-quality-off)[data-quality-url] [data-quality-id]')).every(chip => {
    const rect = chip.getBoundingClientRect();
    const visible = rect.width > 0 && rect.height > 0 && rect.top < innerHeight && rect.bottom > 0 && rect.left < innerWidth && rect.right > 0;
    return !visible || chip.dataset.qualityLoaded === '1';
  }),null,{timeout:10000});
  await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
}
async function inspect(page, auditAxe) {
  const metrics = await page.evaluate(() => {
    const root = document.documentElement;
    const viewport = root.clientWidth;
    const visible = el => { const r = el.getBoundingClientRect(); const s = getComputedStyle(el); return r.width > 0 && r.height > 0 && s.visibility === 'visible' && s.display !== 'none'; };
    const overflow = Math.max(0, root.scrollWidth - viewport);
    const brokenImages = Array.from(document.images).filter(img => visible(img) && img.complete && !img.naturalWidth && img.getBoundingClientRect().top < innerHeight && img.getBoundingClientRect().bottom > 0).length;
    return { viewport, cssViewport: innerWidth, overflow, brokenImages, language: root.lang, dark: root.classList.contains('ccp-admin-dark') || root.classList.contains('ccp-theme-dark') };
  });
  let accessibility = [];
  if (auditAxe) {
    if (!(await page.evaluate(() => Boolean(window.axe)))) await page.addScriptTag({path: axe});
    const results = await page.evaluate(async () => window.axe.run({ runOnly: {type: 'tag', values: ['wcag2a','wcag2aa','wcag21a','wcag21aa']} }));
    accessibility = results.violations.map(v => ({id: v.id, impact: v.impact, nodes: v.nodes.map(n => n.target.map(String).join(' ')).sort()}));
  }
  return { ...metrics, accessibility, accessibilityChecked: auditAxe };
}
async function capture(page, profile, name, action, auditAxe = false) {
  const entry = { profile, name, status: 'failed' };
  pages.push(entry);
  try {
    await action();
    await settle(page);
    entry.metrics = await inspect(page, auditAxe);
    entry.metrics.geometry = await page.evaluate(measureGeometry,expectedGeometryChecks(name,entry.metrics.cssViewport));
    const file = `${profile}/${name}.png`;
    await mkdir(path.join(out, profile), {recursive: true});
    await page.screenshot({path: path.join(out, file), animations: 'disabled', caret: 'hide', fullPage: false, scale: 'css'});
    entry.file = file;
    entry.status = 'captured';
  } catch (error) {
    // Do not store URLs, auth tokens or form data from Playwright error messages.
    entry.error = String(error.message).replace(/user_token=[^&\s]+/g, 'user_token=[redacted]').slice(0, 500);
    // Preserve visible evidence for a failed interaction, without exposing
    // session tokens in filenames or serializing URLs.
    try {
      await mkdir(path.join(out, profile), {recursive: true});
      entry.file = `${profile}/${name}-failed.png`;
      await page.screenshot({path: path.join(out, entry.file), animations: 'disabled', caret: 'hide', scale: 'css', timeout: 5000});
    } catch { delete entry.file; }
    console.error(`${profile}/${name}: ${entry.error}`);
  }
  return entry.status === 'captured';
}
async function assertVisible(page, selector) { await page.locator(selector).first().waitFor({state: 'visible', timeout: 10000}); }
async function login(page) {
  await loaded(page, new URL('admin/', base).href, '#input-username');
  await page.locator('#input-username').fill(username);
  await page.locator('#input-password').fill(password);
  await Promise.all([page.waitForURL(/user_token=[a-zA-Z0-9]+/, {timeout: 20000}), page.locator('form button[type="submit"]').click()]);
  await assertVisible(page, '#content');
  const token = new URL(page.url()).searchParams.get('user_token');
  if (!token) throw new Error('QA admin login did not return token');
  return token;
}
function installerRoute(step) {
  const url = new URL('install/index.php', base);
  url.searchParams.set('route', 'install/step_' + step);
  return url.href;
}
async function installerStep(page, step) {
  await assertVisible(page,'.cc-card .cc-step-badge');
  const label = await page.locator('.cc-card .cc-step-badge').innerText();
  if (new URL(page.url()).searchParams.get('route') !== 'install/step_' + step || label.trim() !== step + ' / 4') {
    throw new Error('Installer did not reach step ' + step);
  }
}
async function installerNext(page, step, timeout = 20000) {
  await Promise.all([
    page.waitForURL(u => u.searchParams.get('route') === 'install/step_' + step,{timeout}),
    page.locator('.cc-card form button[type="submit"]').click()
  ]);
  await installerStep(page,step);
}
async function fillInstaller(page, {port='3306', dbUser='root', dbPassword='root'} = {}) {
  const fields = {db_hostname:'127.0.0.1',db_username:dbUser,db_password:dbPassword,db_database:'codecart',db_port:port,
    db_prefix:'oc_',username,password,email:'admin@example.test'};
  await page.locator('#input-db-driver').selectOption('mysqli');
  for (const [name,val] of Object.entries(fields)) await page.locator(`input[name="${name}"]`).fill(val);
}
async function installerForm(page) {
  await loaded(page,installerRoute(1),'.cc-card');
  await installerStep(page,1);
  await installerNext(page,2);
  await installerNext(page,3);
}
async function newFixtureBrowser([profile,engine,width,height,touch]) {
  const browser = await engine.launch({headless:true});
  const context = await browser.newContext({viewport:{width,height},deviceScaleFactor:1,hasTouch:touch,locale:'en-GB',timezoneId:'UTC',reducedMotion:'reduce',colorScheme:'light',serviceWorkers:'block'});
  await context.route('**/*', req => new URL(req.request().url()).origin === base.origin ? req.continue() : req.abort());
  const page = await context.newPage();
  page.setDefaultTimeout(10000);
  return {browser,context,page,profile};
}
async function runInstallerProfile(profileSpec, finishing = false) {
  const {browser,context,page,profile} = await newFixtureBrowser(profileSpec);
  const audit = ['chromium-320','chromium-360','chromium-1366'].includes(profile);
  try {
    if (finishing) {
      await capture(page,profile,'installer-complete',async()=>{
        await loaded(page,installerRoute(4),'.cc-complete');
        await installerStep(page,4);
        await assertVisible(page,'.cc-complete .cc-actions a[href="../admin/"]');
      },audit);
      return;
    }
    await capture(page,profile,'installer-license',async()=>{
      await loaded(page,installerRoute(1),'.cc-card');
      await installerStep(page,1);
    },audit);
    await capture(page,profile,'installer-requirements',async()=>{
      await installerNext(page,2);
      await assertVisible(page,'.cc-status-table');
      if (await page.locator('.cc-status-table').count() !== 5) throw new Error('Installer requirements tables missing');
      if (!(await page.locator('.cc-card form button[type="submit"]').isEnabled())) throw new Error('Installer requirements block installation');
    },audit);
    await capture(page,profile,'installer-requirements-bottom',async()=>{
      await installerStep(page,2);
      await page.locator('.cc-card-footer').scrollIntoViewIfNeeded();
    });
    // Real localized requirement screens at the narrowest Chromium and
    // WebKit viewport. Direct language parameter is supported by installer
    // startup, so the immutable reference's language-redirect defect does
    // not prevent comparing its layout. The separate smoke test exercises the UI link.
    if (['chromium-320','webkit-390'].includes(profile)) {
      for (const [code,prefix] of [['uk-ua','uk'],['ru-ru','ru']]) {
        await capture(page,profile,'installer-requirements-'+prefix,async()=>{
          await loaded(page,installerRoute(2)+'&language='+code,'.cc-status-table');
          await installerStep(page,2);
          await page.waitForFunction(p=>document.documentElement.lang.toLowerCase().startsWith(p),prefix);
        },audit);
      }
      await loaded(page,installerRoute(2)+'&language=en-gb','.cc-status-table');
      await installerStep(page,2);
      await page.waitForFunction(()=>document.documentElement.lang.toLowerCase().startsWith('en'));
    }
    await capture(page,profile,'installer-configuration',()=>installerNext(page,3),audit);
    await capture(page,profile,'installer-account-fields',async()=>{
      await installerStep(page,3);
      await page.locator('#input-username').scrollIntoViewIfNeeded();
      // Assert password show/hide behavior without ever capturing a visible password.
      await page.locator('[data-password-target="#input-password"]').click();
      if (await page.locator('#input-password').getAttribute('type') !== 'text') throw new Error('Password visibility toggle did not open');
      await page.locator('[data-password-target="#input-password"]').click();
      if (await page.locator('#input-password').getAttribute('type') !== 'password') throw new Error('Password visibility toggle did not close');
    });
    await capture(page,profile,'installer-invalid-port',async()=>{
      await installerStep(page,3);
      await fillInstaller(page,{port:'0'});
      // Invalid port cannot connect or create tables; assert the real server error.
      await Promise.all([
        page.waitForResponse(r=>new URL(r.url()).searchParams.get('route')==='install/step_3' && r.request().method()==='POST'),
        page.locator('.cc-card form button[type="submit"]').click()
      ]);
      await installerStep(page,3);
      const error = page.locator('#input-db-port + .text-danger');
      await error.waitFor({state:'visible'});
      await error.scrollIntoViewIfNeeded();
    },audit);
    if (profile === 'chromium-360' || profile === 'chromium-1366') await capture(page,profile,'installer-db-connection-error',async()=>{
      await installerStep(page,3);
      await fillInstaller(page,{dbUser:'qa_nonexistent_user',dbPassword:'invalid-fixture-password'});
      await Promise.all([
        page.waitForResponse(r=>new URL(r.url()).searchParams.get('route')==='install/step_3' && r.request().method()==='POST'),
        page.locator('.cc-card form button[type="submit"]').click()
      ]);
      await installerStep(page,3);
      await assertVisible(page,'.cc-page .alert-danger');
      await page.locator('.cc-page .alert-danger').scrollIntoViewIfNeeded();
    },audit);
  } finally { await context.close(); await browser.close(); }
}
async function completeInstaller() {
  const spec = profiles.find(p=>p[0]==='chromium-1366');
  const {browser,context,page,profile} = await newFixtureBrowser(spec);
  try {
    const ok = await capture(page,profile,'installer-complete',async()=>{
      await installerForm(page);
      await fillInstaller(page);
      await installerNext(page,4,120000);
      await assertVisible(page,'.cc-complete .cc-actions a[href="../admin/"]');
    },true);
    if (!ok) throw new Error('Real web installation did not complete');
  } finally { await context.close(); await browser.close(); }
}
async function checkCatalogImport(page, url) {
  await loaded(page, url, '#button-catalog-file');
  const endpoint = url => /^tool\/catalog_transfer\/(preview|import)$/.test(url.searchParams.get('route'));
  let previews = 0, imports = 0;
  await page.route(endpoint, async route => {
    const action = new URL(route.request().url()).searchParams.get('route');
    if (action.endsWith('/import')) {
      imports++;
      return route.fulfill({json:{}});
    }
    if (++previews === 2) return route.abort();
    return route.fulfill({json:{preview:{ok:true, token:'verified-' + previews, sheets:[]}}});
  });
  async function selectFile(name) {
    const chooser = page.waitForEvent('filechooser');
    await page.locator('#button-catalog-file').click();
    await (await chooser).setFiles({name, mimeType:'application/octet-stream', buffer:Buffer.from('fixture')});
  }
  try {
    await selectFile('A.xlsx');
    await assertVisible(page,'#button-catalog-import');
    await selectFile('B.xlsx');
    await assertVisible(page,'.ccp-data-center .alert-danger');
    if (await page.locator('#button-catalog-import').isVisible()) throw new Error('Rejected file retained import controls');
    await selectFile('C.xlsx');
    await assertVisible(page,'#button-catalog-import');
    page.once('dialog',dialog=>dialog.accept());
    await page.locator('#button-catalog-import').click();
    await assertVisible(page,'.ccp-data-center .alert-danger');
    if (imports !== 1 || await page.locator('#button-catalog-import,.ccp-data-center .alert-success').first().isVisible()) {
      throw new Error('Unconfirmed catalog import must require a new preview');
    }
  } finally {
    await page.unroute(endpoint);
  }
}

async function runProfile([profile, engine, width, height, touch]) {
  const browser = await engine.launch({headless: true});
  const context = await browser.newContext({ viewport: {width,height}, deviceScaleFactor: 1, hasTouch: touch, locale: 'en-GB', timezoneId: 'UTC', reducedMotion: 'reduce', colorScheme: 'light', serviceWorkers: 'block' });
  // Prevent a test fixture from contacting payment, analytics or other external websites.
  await context.route('**/*', req => new URL(req.request().url()).origin === base.origin ? req.continue() : req.abort());
  const page = await context.newPage();
  page.setDefaultTimeout(10000);
  const audit = profile === 'chromium-360' || profile === 'chromium-1366';
  const languages = profile === 'chromium-1366';
  try {
    await capture(page,profile,'store-home',()=>loaded(page,base.href),audit);
    await capture(page,profile,'store-category',()=>loaded(page,route('product/category',false,{path:categoryId}),'#product-category h1'),audit);
    await capture(page,profile,'store-search',()=>loaded(page,route('product/search',false,{search:'a'})),audit);
    await capture(page,profile,'store-product',async()=>{await loaded(page,route('product/product',false,{product_id:productId}),'#product-product h1'); await assertVisible(page,'#button-cart');},audit);
    await capture(page,profile,'store-product-review',async()=>{await loaded(page,route('product/product',false,{product_id:productId})); await page.locator('a[href="#tab-review"]').click(); await assertVisible(page,'#tab-review');},audit);
    await capture(page,profile,'store-cart',async()=>{
      await loaded(page,route('product/product',false,{product_id:productId}));
      const [response] = await Promise.all([page.waitForResponse(r=>new URL(r.url()).searchParams.get('route')==='checkout/cart/add' && r.request().method()==='POST'),page.locator('#button-cart').click()]);
      if (!response.ok() || !(await response.json()).success) throw new Error('Cart add failed');
      await loaded(page,route('checkout/cart')); await assertVisible(page,'#content input[name^="quantity"]');
    },audit);
    await capture(page,profile,'store-checkout',()=>loaded(page,route('checkout/checkout'),'#checkout-checkout'),audit);
    await capture(page,profile,'store-account-login',()=>loaded(page,route('account/login')),audit);
    if (touch && width < 500) await capture(page,profile,'store-mobile-menu',async()=>{await loaded(page,base.href);await page.locator('#menu .ccp-mobile-catalog-button').click();await assertVisible(page,'#ccp-mobile-catalog-body');});
    // Switch the real storefront theme only if the installed theme offers the control.
    await loaded(page,base.href);
    if (await page.locator('.ccp-theme-toggle:visible').count()) {
      await capture(page,profile,'store-dark',async()=>{
        await page.evaluate(()=>localStorage.setItem('ccp-theme','dark')); await page.reload();
        if (!(await page.locator('html').evaluate(e=>e.classList.contains('ccp-theme-dark')))) throw new Error('Dark theme not applied');
      },audit);
    }
    if (languages) for (const [code, prefix] of [['en-gb','en'],['uk-ua','uk']]) {
      await capture(page,profile,`store-language-${prefix}`,async()=>{
        await loaded(page,base.href);
        await page.locator('#form-language .dropdown-toggle').click();
        const option=page.locator(`#form-language a[hreflang="${code}"], #form-language button[name="${code}"]`).first();
        await option.click();
        await page.waitForFunction(p=>document.documentElement.lang.toLowerCase().startsWith(p),prefix);
      },true);
    }
    await capture(page,profile,'admin-login',()=>loaded(page,new URL('admin/',base).href,'#input-username'),audit);
    const token = await login(page);
    const admin = (name,extra={})=>route(name,true,{user_token:token,...extra});
    const adminPages = [['dashboard','common/dashboard'],['products','catalog/product'],['categories','catalog/category'],['attributes','catalog/attribute'],['orders','sale/order'],['customers','customer/customer'],['search-query','catalog/search_query'],['lost-urls','report/lost_url'],['scheduler','tool/scheduler'],['settings','setting/setting'],['blog','blog/article'],['extensions','marketplace/extension']];
    for (const [name,r] of adminPages) await capture(page,profile,`admin-${name}`,async()=>{await loaded(page,admin(r));if(await page.locator('#input-password').count() || new URL(page.url()).searchParams.get('route') !== r)throw new Error('Wrong admin route or session lost');},audit && ['dashboard','products','settings','orders'].includes(name));
    await capture(page,profile,'admin-notifications',async()=>{
      await loaded(page,admin('tool/notification'),'.ccp-notification-statuses');
      await page.locator('.ccp-notification-statuses a[href*="status=dismissed"]').click();
      await assertVisible(page,'.ccp-notification-statuses a.active[href*="status=dismissed"]');
    },audit);
    await capture(page,profile,'admin-core-security',async()=>{
      await loaded(page,admin('tool/codecart_core',{tab:'security'}),'#tab-security.active');
      if (process.env.VISUAL_QA_VARIANT === 'candidate') {
        const form = page.locator('#tab-security #form-core');
        if (!await form.evaluate(el => new FormData(el).has('codecart_security_audit_retention_days'))) throw new Error('Missing audit retention');
        await page.locator('#core-tabs a[href="#tab-performance"]').click();
        await assertVisible(page,'#tab-performance.active');
        if (await page.locator('button[form="form-core"]:visible').count()) throw new Error('Security submit visible in performance settings');
        await page.locator('#core-tabs a[href="#tab-security"]').click();
        await assertVisible(page,'#tab-security.active');
      }
    },audit);
    await capture(page,profile,'admin-catalog-transfer',()=>loaded(page,admin('tool/backup'),'#button-catalog-file'),audit);
    await capture(page,profile,'admin-backup',async()=>{
      await page.locator('a[href="#tab-backup"]').click();
      await assertVisible(page,'#form-export');
      for (const [action, expected] of [['none',false],['all',true]]) {
        await page.locator('[data-check="'+action+'"]').first().click();
        const boxes = page.locator('#form-export input[type=checkbox]');
        if (!await boxes.count() || !await boxes.evaluateAll((items,value)=>items.every(el=>el.checked===value),expected)) throw new Error('Backup table selection mismatch');
      }
    },audit);
    await capture(page,profile,'admin-restore',async()=>{
      await page.locator('a[href="#tab-restore"]').click();
      await assertVisible(page,'#button-import');
    },audit);
    if (languages && process.env.VISUAL_QA_VARIANT === 'candidate') await checkCatalogImport(page, admin('tool/backup'));
    await capture(page,profile,'admin-product-edit',()=>loaded(page,admin('catalog/product/edit',{product_id:productId}),'#form-product'),audit);
    await capture(page,profile,'admin-product-image-manager',async()=>{
      await loaded(page,admin('catalog/product/edit',{product_id:productId}),'#form-product');
      await page.locator('a[href="#tab-image"]').click(); await assertVisible(page,'#tab-image');
      await page.locator('#tab-image a[data-toggle="image"]').first().click();
      // The 2.6.6 popover binds its direct click handler after 250ms.
      // Wait for that real handler, not a guessed delay or a synthetic click.
      await page.waitForFunction(() => {
        const button = document.querySelector('#button-image');
        return Boolean(button && window.jQuery?._data?.(button, 'events')?.click?.length);
      });
      const [managerResponse] = await Promise.all([
        page.waitForResponse(r => new URL(r.url()).searchParams.get('route') === 'common/filemanager' && r.request().method() === 'GET'),
        page.locator('#button-image').click()
      ]);
      if (!managerResponse.ok()) throw new Error(`Image manager HTTP ${managerResponse.status()}`);
      await assertVisible(page,'#modal-image #filemanager');
      const modal = page.locator('#modal-image .modal-content');
      const rect = await modal.boundingBox();
      if (!rect || rect.x < -2 || rect.x+rect.width > width+2) throw new Error('Image manager outside viewport');
    },audit);
    await capture(page,profile,'admin-image-manager-settings',async()=>{
      await assertVisible(page,'#modal-image #filemanager');
      await page.locator('#ccp-manager-settings').click();
      await assertVisible(page,'#ccp-manager-settings-panel');
    },audit);
    await capture(page,profile,'admin-image-manager-closed',async()=>{
      await page.locator('#modal-image .modal-header .close').click();
      await page.locator('#modal-image').waitFor({state:'hidden'});
      await assertVisible(page,'#form-product');
    });
    if (languages) for (const [code, prefix] of [['en-gb','en'],['uk-ua','uk']]) {
      await capture(page,profile,`admin-language-${prefix}`,async()=>{
        await loaded(page,admin('catalog/product'));
        await page.locator('.ccp-admin-language-menu > a').click();
        await page.locator(`.ccp-admin-language-menu form:has(input[name="language"][value="${code}"]) button`).click();
        await page.waitForFunction(p=>document.documentElement.lang.toLowerCase().startsWith(p),prefix);
      },true);
    }
    await capture(page,profile,'admin-dark-products',async()=>{
      await loaded(page,admin('catalog/product'));await page.evaluate(()=>localStorage.setItem('codecart_admin_theme','dark'));await page.reload();
      if (!(await page.locator('html').evaluate(e=>e.classList.contains('ccp-admin-dark')))) throw new Error('Admin dark theme not applied');
    },audit);
    await capture(page,profile,'admin-dark-dashboard',async()=>{
      await loaded(page,admin('common/dashboard'));
      if (!(await page.locator('html').evaluate(e=>e.classList.contains('ccp-admin-dark')))) throw new Error('Admin dashboard dark theme not applied');
    },audit);
  } catch (error) {
    errors.push({profile,error: String(error.message).replace(/user_token=[^&\s]+/g, 'user_token=[redacted]').slice(0,500)});
  } finally { await context.close(); await browser.close(); }
}
await mkdir(out,{recursive:true});
const save = ()=>writeFile(path.join(out,'manifest.json'),JSON.stringify({...manifest,errors},null,2));
async function execute(spec,run) {
  try { await run(spec); } catch (error) { errors.push({profile:spec[0],error:String(error.message).slice(0,300)}); }
  await save();
}
if (phase === 'installer') {
  for (const spec of installerProfiles) await execute(spec,runInstallerProfile);
  try { await completeInstaller(); } catch (error) {
    errors.push({profile:'chromium-1366',error:String(error.message).slice(0,300)});
    await save();
    throw error;
  }
  await save();
  for (const spec of installerProfiles.filter(p=>p[0]!=='chromium-1366')) await execute(spec,s=>runInstallerProfile(s,true));
} else {
  for (const spec of profiles) await execute(spec,runProfile);
}
console.log(`Captured ${pages.filter(p=>p.status==='captured').length}/${pages.length} states; ${errors.length} profile failures.`);
