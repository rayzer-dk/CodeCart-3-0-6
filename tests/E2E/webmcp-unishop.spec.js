const {test, expect, chromium}=require('@playwright/test');
const fs=require('node:fs');
const path=require('node:path');
const asset=fs.readFileSync(path.resolve(__dirname,'../../upload/catalog/view/javascript/codecart/webmcp-forms.js'),'utf8');
const origin='http://localhost:39998';
const search='/uk/search', filter='/index.php?route=product/category&path=5&sort=p.price&order=ASC&limit=25';
const labels=Buffer.from(JSON.stringify([["Åbn søgeresultater for produkter efter navn eller model.", "Afgræns produktsøgningen efter søgeord, kategori og beskrivelse.", "Anvend tilgængelige filtre i den aktuelle kategori.", "Produktnavn eller model.", "Kategori at søge i.", "Medtag underkategorier.", "Søg også i produktbeskrivelser."], ["Åbn søgeresultater i det offentlige produktkatalog.", "Produktnavn eller søgeord.", "Produktkategori.", "Medtag underkategorier.", "Søg i produktbeskrivelsen.", "Åbn produkter i den aktuelle kategori med de valgte filtre.", "Filterindstilling for produkter."]]),'utf8').toString('base64');
const markup=`<!doctype html><html lang="da"><body><header><div id="search"><div class="header-search"><div class="header-search__form"><input type="text" name="search"><input type="hidden" name="filter_category_id" value="5"><ul><li class="header-search__category-li" data-id="5">Tools</li></ul><button class="header-search__btn" type="button" onclick="window.clicked=(window.clicked||0)+1">Search</button></div></div></div></header>
<div id="product-search"><div id="content"><div class="search-page__search-block"><div name="search-page-search"><input type="text" name="search"><select name="category_id"><option value="0">All</option><option value="5">Tools</option></select><button type="button" id="button-search">Search</button></div><label><input type="checkbox" name="sub_category" value="1">Subcategories</label><label><input type="checkbox" name="description" value="1">Description</label></div></div></div>
<section class="filter-default"><div class="uni-wrapper"><label><input type="checkbox" name="filter[]" value="7">Diesel</label><label><input type="checkbox" name="filter[]" value="8">Pump</label><button type="button" id="button-filter">Apply</button></div></section><form id="checkout"><input type="password" name="password"></form>
<script>window.uniJsVars={search:{url:'/uk/search',seo_url:true}};</script><script src="/adapter.js?uniSearch=${encodeURIComponent(search)}&amp;uniFilter=${encodeURIComponent(filter)}&amp;labels=${encodeURIComponent(labels)}"></script></body></html>`;
async function setup(page){await page.route(origin+'/**',route=>{const url=new URL(route.request().url());if(url.pathname==='/adapter.js')return route.fulfill({contentType:'application/javascript',body:asset});return route.fulfill({contentType:'text/html',body:url.pathname==='/'?markup:'<h1>Public results</h1>'});});await page.goto(origin+'/');}

test('UniShop forms expose only known public actions without duplicating fly search',async({browserName},testInfo)=>{
  test.skip(browserName!=='chromium','Native Chrome WebMCP only');
  const browser=await chromium.launch({args:['--enable-features=WebMCP,WebMCPTesting,DevToolsWebMCPSupport'],...(process.env.CODECART_E2E_CHROME_BIN?{executablePath:process.env.CODECART_E2E_CHROME_BIN}:{})});
  try {
    const {viewport,isMobile,hasTouch}=testInfo.project.use;const page=await browser.newPage({viewport,isMobile,hasTouch});
    const cdp=await page.context().newCDPSession(page);
    const schemaIssues=[];
    cdp.on('Audits.issueAdded', event=>{
      const errorType=event.issue.details.genericIssueDetails?.errorType;
      if (errorType?.startsWith('FormModelContext')) schemaIssues.push(errorType);
    });
    await cdp.send('Audits.enable');
    await setup(page);
    test.skip(!await page.evaluate(()=>!!document.modelContext?.getTools),'Native WebMCP absent');
    const header=page.locator('header form[toolname="codecart_uni_header_search"]');await expect(header).toHaveCount(1);
    await expect(page.locator('form[toolname]')).toHaveCount(3);
    await expect(page.locator('#checkout')).not.toHaveAttribute('toolname',/.+/);
    await expect(header).toHaveAttribute('tooldescription',/produktkatalog/);
    await page.locator('header .header-search__btn').click();expect(await page.evaluate(()=>window.clicked)).toBe(1);
    await page.evaluate(()=>{const clone=document.createElement('div');clone.id='fly-menu';clone.innerHTML='<div class="fly-menu__search">'+document.querySelector('header #search').innerHTML+'</div>';document.body.appendChild(clone);});
    await expect(page.locator('#fly-menu form[toolname]')).toHaveCount(0);
    await expect(page.locator('#fly-menu .header-search__btn')).toHaveAttribute('type','button');
    await expect(page.locator('form[toolname="codecart_uni_header_search"]')).toHaveCount(1);
    expect(schemaIssues).toEqual([]);
    for (const [tool,input,pathname,params] of [
      ['codecart_uni_header_search',{search:'diesel насос',filter_category_id:'5'},'/uk/search/',{search:'diesel насос',category_id:'5',sub_category:'true'}],
      ['codecart_uni_product_search',{search:'pump',category_id:'5',sub_category:true,description:true},'/uk/search/',{search:'pump',category_id:'5',sub_category:'true',description:'true'}],
      ['codecart_uni_catalog_filter',{'filter[]':['7','8']},'/index.php',{route:'product/category',path:'5',sort:'p.price',order:'ASC',limit:'25',filter:'7,8'}]
    ]) {
      await page.goto(origin+'/');await expect(page.locator('form[toolname="'+tool+'"][toolautosubmit]')).toHaveCount(1);
      const nav=page.waitForURL(u=>u.pathname===pathname && Object.entries(params).every(([key,value])=>u.searchParams.get(key)===value));
      const execution=page.evaluate(async ({tool,input})=>{const tools=await document.modelContext.getTools();return document.modelContext.executeTool(tools.find(t=>t.name===tool),input);},{tool,input});
      await Promise.all([nav,execution]);
      expect(schemaIssues).toEqual([]);
    }
  } finally {await browser.close();}
});
