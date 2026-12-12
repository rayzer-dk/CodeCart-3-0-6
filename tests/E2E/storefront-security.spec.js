const { test, expect } = require('@playwright/test');
const path = require('node:path');
const view = path.resolve(__dirname, '../../upload/catalog/view/javascript');
const origin = 'https://codecart-security.test';
const jquery = path.join(view, 'jquery/jquery-3.7.1.min.js');

for (const bundle of ['common.js', 'common.min.js']) {
  test('safe toast content and links: ' + bundle, async ({page}) => {
    await page.route(origin+'/**', route => route.fulfill({contentType:'text/html',body:'<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1"><base href="'+origin+'/"><main id="main-content"><div id="content"></div></main>'}));
    await page.goto(origin+'/');
    await page.addScriptTag({path:jquery});
    await page.addScriptTag({path:path.join(view,'bootstrap/js/bootstrap.min.js')});
    await page.addScriptTag({path:path.join(view,bundle)});
    await page.evaluate(() => {
      window.toastProbe=0;
      window.CodeCartUI.toast('success', '<strong>Product &amp; name</strong> <a href="/product?a=1&amp;b=2" target="_blank" onclick="window.toastProbe++">View</a> <a href="java&#x09;script:window.toastProbe++">Unsafe</a><img src="/missing.png" onerror="window.toastProbe++"><svg onload="window.toastProbe++"></svg><script>window.toastProbe++</script>', {duration:10000});
    });
    const message = page.locator('.ccp-toast-text');
    await expect(message).toHaveCount(1);
    await expect(message.locator('strong')).toHaveText('Product & name');
    await expect(message.getByRole('link',{name:'View'})).toHaveAttribute('href',origin+'/product?a=1&b=2');
    await expect(message.getByRole('link',{name:'View'})).toHaveAttribute('rel','noopener noreferrer');
    await expect(message.locator('a').last()).not.toHaveAttribute('href',/.+/);
    await expect(message.locator('img,svg,script,[onclick],[onload],[onerror]')).toHaveCount(0);
    expect(await page.evaluate(()=>window.toastProbe)).toBe(0);
    await page.locator('.ccp-toast-close').click();
    await expect(message).toHaveCount(0);
    await page.evaluate(()=>window.CodeCartUI.toast('success','&lt;img src=x&gt; &amp; text',{duration:10000}));
    await expect(message).toHaveText('<img src=x> & text');
    await expect(message.locator('img')).toHaveCount(0);
  });
}

test('AJAX catalog validates active markup and retains native controls', async ({page})=>{
  const shell = '<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1"><main id="product-category"><div id="content"><p>Original catalog</p></div></main>';
  const safe = '<!doctype html><html><head><title>Updated catalog</title><link rel="canonical" href="/valid" onload="window.catalogProbe++"><link rel="alternate" hreflang="en" href="/valid?lang=en" onload="window.catalogProbe++"></head><body><main id="product-category"><div id="content"><p>Updated catalog</p><button id="native-cart" type="button" onclick="cart.add(\'42\', \'1\');">Cart</button><button id="native-wishlist" type="button" onclick="wishlist.add(\'42\');">Wishlist</button><select id="input-sort" onchange="if (window.CodeCartCatalogAjax) { window.CodeCartCatalogAjax.navigate(this.value); } else { location = this.value; }"><option value="/valid">Sort</option></select></div></main></body></html>';
  const cases = [
    '<img src="/missing.png" onerror="window.catalogProbe++">',
    '<a href="java&#x09;script:window.catalogProbe++">Unsafe link</a>',
    '<button onclick="window.catalogProbe++">Unsafe button</button>',
    '<iframe srcdoc="&lt;p&gt;Unsafe&lt;/p&gt;"></iframe>',
    '<svg><foreignObject><p>Unsafe</p></foreignObject></svg>',
    '<script>window.catalogProbe++</script><img src="/missing.png" onerror="window.catalogProbe++">'
  ];
  await page.route(origin+'/**', route => {
    const url = new URL(route.request().url());
    const i = /^\/blocked\/(\d+)$/.exec(url.pathname);
    const body = i ? '<main id="product-category"><div id="content">'+cases[Number(i[1])]+'</div></main>' : url.pathname==='/valid' ? safe : shell;
    return route.fulfill({contentType:'text/html',body});
  });
  await page.goto(origin+'/');
  await page.addScriptTag({path:jquery});
  await page.addScriptTag({path:path.join(view,'bootstrap/js/bootstrap.min.js')});
  await page.evaluate(()=>{
    window.catalogProbe=0;
    window.catalogBlocked=0;
    window.cart={add:()=>{window.catalogProbe++;}};
    window.wishlist={add:()=>{window.catalogProbe++;}};
    window.CodeCartUI={error:()=>{window.catalogBlocked++;}};
  });
  await page.addScriptTag({path:path.join(view,'codecart/catalog/catalog-ajax.js')});
  await page.evaluate(()=>window.CodeCartCatalogAjax.navigate('/valid'));
  await expect(page.locator('#content p')).toHaveText('Updated catalog');
  await expect(page.locator('link[rel="canonical"]')).not.toHaveAttribute('onload',/.+/);
  await expect(page.locator('link[rel="alternate"]')).not.toHaveAttribute('onload',/.+/);
  expect(await page.evaluate(()=>window.catalogProbe)).toBe(0);
  await page.locator('#native-cart').click();
  await page.locator('#native-wishlist').click();
  expect(await page.evaluate(()=>window.catalogProbe)).toBe(2);
  for(let i=0;i<cases.length;i++){
    await page.evaluate(i=>window.CodeCartCatalogAjax.navigate('/blocked/'+i),i);
    await expect.poll(()=>page.evaluate(()=>window.catalogBlocked)).toBe(i+1);
    await expect(page.locator('#content p')).toHaveText('Updated catalog');
    await expect(page).toHaveURL(origin+'/valid');
    expect(await page.evaluate(()=>window.catalogProbe)).toBe(2);
  }
});


for (const bundle of ['common.js', 'common.min.js']) {
  test('autocomplete renders untrusted labels as text: ' + bundle, async ({page}) => {
    await page.route(origin+'/**', route => route.fulfill({contentType:'text/html',body:'<!doctype html><div><input id="probe"></div>'}));
    await page.goto(origin+'/');
    await page.addScriptTag({path:jquery});
    await page.addScriptTag({path:path.join(view,'bootstrap/js/bootstrap.min.js')});
    await page.addScriptTag({path:path.join(view,bundle)});
    await page.evaluate(() => {
      window.autocompleteProbe = 0;
      const el = document.getElementById('probe');
      window.jQuery(el).autocomplete({source:()=>{},select:item=>{window.selectedItem=item.value;}});
      el.response([
        {value:'" onclick="window.autocompleteProbe++',label:'<img src=x onerror="window.autocompleteProbe++">'},
        {value:'__proto__',label:'Safe & name',category:'<script>window.autocompleteProbe++</script>'},
        {value:'2',label:'Category item',category:'__proto__'}
      ]);
    });
    const menu = page.locator('ul.dropdown-menu');
    await expect(menu.locator('li[data-value]')).toHaveCount(3);
    await expect(menu.locator('img,script,[onclick],[onerror]')).toHaveCount(0);
    await expect(menu.locator('li.dropdown-header').first()).toHaveText('<script>window.autocompleteProbe++</script>');
    await expect(menu.locator('li[data-value]').first()).toHaveText('<img src=x onerror="window.autocompleteProbe++">');
    await menu.locator('li[data-value]').nth(1).locator('a').click();
    expect(await page.evaluate(()=>window.selectedItem)).toBe('__proto__');
    expect(await page.evaluate(()=>window.autocompleteProbe)).toBe(0);
    await page.evaluate(()=>document.getElementById('probe').response([]));
    await expect(menu.locator('li')).toHaveCount(0);
  });
}

test('dashboard chart creates inert SVG text and keeps bars', async ({page}) => {
  await page.setContent('<div id="chart" style="width:800px;height:300px"></div>');
  await page.addScriptTag({path:path.resolve(__dirname,'../../upload/admin/view/javascript/chart/codecart-chart.js')});
  await page.evaluate(()=>{
    window.CodeCartChart.render(document.getElementById('chart'), {
      xaxis:[['__proto__','<img src=x onerror=alert(1)>']],
      order:{label:'<script>marker</script>',data:[['__proto__',12]]}
    }, [{key:'order'}]);
  });
  const chart = page.locator('#chart svg');
  await expect(chart).toHaveCount(1);
  await expect(chart.locator('rect title')).toHaveText('<script>marker</script>: 12');
  await expect(chart.locator('script,img,[onerror]')).toHaveCount(0);
});
