const { test, expect } = require('@playwright/test');

test('own date and time picker works without retired dependencies', async ({page}) => {
  const requests = [];
  page.on('request', r => { if (/jquery\/datetimepicker\/|moment(?:-with-locales)?\.min\.js|bootstrap-datetimepicker\.min\.js/i.test(r.url())) requests.push(r.url()); });
  await page.route('**/calendar-fixture.html', route => route.fulfill({
    contentType:'text/html; charset=utf-8',
    body:'<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/catalog/view/javascript/datetimepicker/codecart-native-datetimepicker.css"><script src="/catalog/view/javascript/jquery/jquery-3.8.0.min.js"></script><script src="/catalog/view/javascript/datetimepicker/language/calendar-locales.js"></script><script src="/catalog/view/javascript/datetimepicker/codecart-native-datetimepicker.js"></script></head><body><form><div id="date" class="input-group date"><input name="date" value="2026-11-15"><button type="button">Calendar</button></div><div id="time" class="input-group time"><input name="time" value="13:20"><button type="button">Time</button></div><div id="combined" class="input-group datetime"><input name="combined" value="2026-11-15 14:25:30" data-date-format="YYYY-MM-DD HH:mm:ss"><button type="button">Combined</button></div></form></body></html>'
  }));
  await page.goto('/calendar-fixture.html');
  expect(await page.evaluate(()=>document.characterSet)).toBe('UTF-8');
  expect(await page.evaluate(()=>window.CodeCartCalendarLocales.uk.labels[4])).toBe('Застосувати');
  expect(await page.evaluate(()=>window.CodeCartCalendarLocales.ru.labels[4])).toBe('Применить');
  const popup=page.locator('.ccp-calendar-popup');
  await expect(page.locator('#date .codecart-native-datetimepicker')).toHaveValue('2026-11-15');
  await page.evaluate(() => { $('#date').datetimepicker({minDate:'2026-11-10',maxDate:'2026-12-31'}); window.changes=0; $('#date').on('dp.change',()=>window.changes++); });
  await page.locator('#date button').click();
  await expect(popup).toBeVisible();
  await expect(popup.locator('[data-date="2026-11-09"]')).toBeDisabled();
  await popup.getByRole('button',{name:'Next month'}).click();
  await popup.locator('[data-date="2026-12-10"]').click();
  await popup.getByRole('button',{name:'Apply',exact:true}).click();
  await expect(page.locator('input[name="date"]')).toHaveValue('2026-12-10');
  expect(await page.evaluate(()=>window.changes)).toBe(1);
  await page.locator('#time button').click();
  await popup.getByLabel('Hours').fill('17');
  await popup.getByLabel('Minutes').fill('35');
  await popup.getByRole('button',{name:'Apply',exact:true}).click();
  await expect(page.locator('input[name="time"]')).toHaveValue('17:35');
  await page.locator('#combined button').click();
  await popup.getByLabel('Seconds').fill('45');
  await popup.getByRole('button',{name:'Apply',exact:true}).click();
  await expect(page.locator('input[name="combined"]')).toHaveValue('2026-11-15 14:25:45');
  await page.locator('#date button').click();
  await page.keyboard.press('Escape');
  await expect(popup).toHaveCount(0);
  await page.evaluate(()=>$('#date').datetimepicker('setDate','2026-12-20'));
  await expect(page.locator('input[name="date"]')).toHaveValue('2026-12-20');
  await page.evaluate(()=>document.querySelector('form').insertAdjacentHTML('beforeend','<div id="dynamic" class="input-group date"><input name="dynamic"><button type="button">Calendar</button></div>'));
  await expect(page.locator('#dynamic .codecart-native-datetimepicker')).toHaveCount(1);
  await page.locator('#dynamic button').click();
  await expect(popup).toBeVisible();
  const box=await popup.boundingBox(), viewport=page.viewportSize();
  expect(box.x).toBeGreaterThanOrEqual(0);
  expect(box.x+box.width).toBeLessThanOrEqual(viewport.width+1);
  await page.keyboard.press('Escape');
  await page.evaluate(()=>{document.documentElement.lang='uk';document.querySelector('form').insertAdjacentHTML('beforeend','<div id="localized" class="input-group date"><input name="localized"><button type="button">Calendar</button></div>');});
  await expect(page.locator('#localized .codecart-native-datetimepicker')).toHaveCount(1);
  await page.locator('#localized button').click();
  await expect(popup.getByRole('button',{name:'Застосувати',exact:true})).toBeVisible();
  expect(requests).toEqual([]);
  expect(await page.evaluate(()=>typeof window.moment)).toBe('undefined');
});
