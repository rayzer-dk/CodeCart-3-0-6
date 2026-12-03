const { test, expect } = require('@playwright/test');
const path = require('node:path');
const view = path.resolve(__dirname, '../../upload/admin/view');

test('shared quality gauge paints the actual percentage with rounded caps', async ({page}) => {
  const values = [0,25,45,50,70,90,100];
  await page.setViewportSize({width:1024,height:700});
  await page.setContent('<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1"><div class="panel"><table class="cc-quality-table" data-quality-url="/quality"><tbody>' +
    values.map((value,i) => '<tr><td><span class="cc-quality" data-quality-id="'+(i+1)+'"><span class="cc-quality-score">···</span></span></td></tr>').join('') +
    '</tbody></table></div>');
  await page.evaluate(values => {
    window.qualityRequests = 0;
    window.fetch = async () => {
      window.qualityRequests++;
      return {ok:true,json:async()=>({items:Object.fromEntries(values.map((percent,i)=>[i+1,{percent,complete:percent,total:100,missing:[]}]))})};
    };
  }, values);
  await page.addStyleTag({path:path.join(view,'stylesheet/codecart-catalog-quality.css')});
  await page.addScriptTag({path:path.join(view,'javascript/codecart/catalog-quality.js')});
  const badges = page.locator('.cc-quality-score');
  await expect(badges).toHaveText(values.map(String));
  const result = await badges.evaluateAll(nodes => nodes.map(n => {
    const s = getComputedStyle(n);
    return {percent:s.getPropertyValue('--cc-quality-percent').trim(), tone:s.getPropertyValue('--cc-quality-tone').trim(),
      cap:s.getPropertyValue('--cc-quality-cap').trim(), x:parseFloat(s.getPropertyValue('--cc-quality-end-x')),
      y:parseFloat(s.getPropertyValue('--cc-quality-end-y')), background:s.backgroundImage,
      width:n.getBoundingClientRect().width,height:n.getBoundingClientRect().height};
  }));
  expect(result.map(r=>r.percent)).toEqual(values.map(v=>v+'%'));
  expect(result.map(r=>r.tone)).toEqual(['#d92d20','#d92d20','#d92d20','#e5a02d','#2b80ba','#169955','#169955']);
  expect(result[0].cap).toBe('transparent');
  expect(result[6].cap).toBe('transparent');
  expect(result[1].cap).toBe('#d92d20');
  expect(result[1].x).toBeCloseTo(94,2);
  expect(result[1].y).toBeCloseTo(50,2);
  for (const r of result) {
    expect(r.width).toBe(30);
    expect(r.height).toBe(30);
    expect(r.background).toContain('conic-gradient');
  }
  expect(await page.evaluate(()=>window.qualityRequests)).toBe(1);
  await page.evaluate(()=>document.documentElement.classList.add('ccp-admin-dark'));
  await page.setViewportSize({width:390,height:700});
  await expect.poll(() => page.evaluate(() => matchMedia('(max-width: 767px)').matches)).toBe(true);
  await expect(badges.first()).toHaveCSS('width','28px');
  await expect(badges.last()).toHaveCSS('height','28px');
  await expect(badges.last()).toHaveCSS('color','rgb(242, 244, 247)');
  expect(await page.evaluate(()=>window.qualityRequests)).toBe(1);
});
