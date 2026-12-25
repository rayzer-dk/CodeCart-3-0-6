const { test, expect } = require('@playwright/test');

test('unauthenticated admin dashboard requires login', async ({ page }) => {
  const response = await page.goto('/admin/index.php?route=common/dashboard');
  expect(response).not.toBeNull();
  expect(response.ok()).toBe(true);
  await expect(page.locator('#input-username')).toBeVisible();
  await expect(page.locator('#input-password')).toHaveAttribute('type', 'password');
});

async function login(page) {
  const username = process.env.E2E_ADMIN_USERNAME;
  const password = process.env.E2E_ADMIN_PASSWORD;
  if (!username || !password) {
    throw new Error('E2E_ADMIN_USERNAME and E2E_ADMIN_PASSWORD are required for isolated QA.');
  }

  const loginPage = await page.goto('/admin/');
  expect(loginPage).not.toBeNull();
  expect(loginPage.ok()).toBe(true);

  await page.locator('#input-username').fill(username);
  await page.locator('#input-password').fill(password);
  await Promise.all([
    page.waitForURL(/user_token=[a-zA-Z0-9]+/, { timeout: 20000 }),
    page.locator('form button[type="submit"]').click(),
  ]);
  await expect(page.locator('#content')).toBeVisible();
  await expect(page.locator('#input-password')).toHaveCount(0);
}

test('admin authenticates and displays a token-protected dashboard', async ({ page }) => {
  await login(page);
});

test('processing an approval keeps the applied filter and page', async ({ page }) => {
  await login(page);
  const admin = new URL(page.url());
  const base = 'customer/customer_approval';
  admin.searchParams.set('route', base);
  admin.searchParams.set('filter_type', 'affiliate');
  const requests = [];
  await page.route(url => url.searchParams.get('route') === base + '/customer_approval', async route => {
    const url = new URL(route.request().url());
    requests.push([url.searchParams.get('filter_type'), url.searchParams.get('page')]);
    const showAction = url.searchParams.get('page') === '2';
    url.searchParams.set('page', '2');
    await route.fulfill({ contentType: 'text/html', body:
      '<div class="pagination"><a href="' + url.href + '">2</a></div>' +
      (showAction ? '<a class="btn btn-success" href="index.php?route=qa/approval">Approve</a>' : '') });
  });
  await page.route(url => url.searchParams.get('route') === 'qa/approval', route =>
    route.fulfill({ json: { success: 'Processed' } }));
  await page.goto(admin.href);
  await page.locator('#customer-approval .pagination a').click();
  await expect.poll(() => requests.length).toBe(2);
  await page.locator('#customer-approval .btn-success').click();
  await expect.poll(() => requests).toEqual([['affiliate', null], ['affiliate', '2'], ['affiliate', '2']]);
});

test('localized store settings have valid, keyboard-operable language tablists', async ({page}) => {
  await login(page);
  const admin=new URL(page.url());
  await page.addInitScript({path:require.resolve('axe-core')});
  for (const route of ['setting/setting','setting/store/add']) {
    admin.searchParams.set('route',route);
    await page.goto(admin.href);
    for (const [section,group] of [['general','home-meta-language'],['store','store-info-language'],['image','store-logo-language']]) {
      await page.locator('a[href="#tab-'+section+'"]').click();
      const list=page.locator('#'+group);
      await expect(list).toBeVisible();
      const tabs=list.getByRole('tab');
      const count=await tabs.count();
      expect(count).toBeGreaterThanOrEqual(1);
      const verify=async()=>{
        await expect(list.locator('[aria-selected="true"]')).toHaveCount(1);
        for (const tab of await tabs.all()) {
          const selected=(await tab.getAttribute('aria-selected'))==='true';
          await expect(tab).toHaveAttribute('tabindex',selected?'0':'-1');
          const pane=page.locator('#'+await tab.getAttribute('aria-controls'));
          await expect(pane).toHaveAttribute('aria-labelledby',await tab.getAttribute('id'));
          if(selected) await expect(pane).toBeVisible();
          else await expect(pane).toBeHidden();
        }
        const violations=await page.evaluate(async(id)=>{
          const report=await window.axe.run(document.getElementById(id),{runOnly:{type:'rule',values:['aria-required-children','aria-required-parent','listitem','aria-allowed-attr']}});
          return report.violations.flatMap(v=>v.nodes.map(n=>v.id+': '+n.target.join(' ')));
        },group);
        expect(violations).toEqual([]);
      };
      await verify();
      if(count>1){
        await list.locator('[aria-selected="true"]').press('ArrowRight');
        await verify();
        await tabs.last().click();
        await expect(tabs.last()).toHaveAttribute('aria-selected','true');
        await tabs.last().press('Home');
        await expect(tabs.first()).toHaveAttribute('aria-selected','true');
        await verify();
      }
    }
  }
});
