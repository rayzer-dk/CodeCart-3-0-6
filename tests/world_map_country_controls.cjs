'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const { chromium } = require('playwright');

(async () => {
    const browser = await chromium.launch(process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH ? { executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH } : {});
    try {
        const page = await browser.newPage();
        await page.setContent('<div id="map" style="position:relative;width:480px;height:300px"></div>');
        const assets = path.join(__dirname, '../upload/admin/view');
        const sprite = await fs.readFile(path.join(assets, 'image/map/country-flags.png'));
        assert.equal(sprite.readUInt32BE(16), 832);
        assert.equal(sprite.readUInt32BE(20), 624);
        const codes = (await fs.readFile(path.join(assets, 'image/map/country-flags.txt'), 'utf8')).split(' ');
        assert(codes.includes('dk') && codes.includes('de') && codes.includes('ua'));
        await page.addScriptTag({path: path.join(assets, 'javascript/map/codecart-world-map-data.js')});
        await page.addScriptTag({path: path.join(assets, 'javascript/map/codecart-world-map.js')});
        await page.evaluate(() => window.CodeCartWorldMap.render(document.getElementById('map'), {values: {dk: 37, de: 1}, ordersLabel: 'Orders'}));
        const country = code => page.locator('.ccp-world-map-region[data-code="' + code + '"]');
        assert.equal(await country('dk').getAttribute('fill'), '#0b6fd3');
        assert.equal(await country('de').getAttribute('fill'), '#0b6fd3');
        assert(Number(await country('de').getAttribute('fill-opacity')) >= 0.58);
        assert.equal(await country('se').getAttribute('fill'), '#e8eef5');
        await country('dk').focus();
        assert.match(await page.locator('.ccp-world-map-tooltip').innerText(), /Denmark.*37.*Orders/i);
        assert.equal(await page.locator('.ccp-world-map-tooltip').getAttribute('hidden'), null);
        await country('dk').press('Enter');
        assert.equal(await country('dk').getAttribute('aria-pressed'), 'true');
        await country('se').focus();
        assert.match(await page.locator('.ccp-world-map-tooltip').innerText(), /Sweden.*0.*Orders/i);
        console.log('PASS: local flags, volume highlights, keyboard tooltip and map selection');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
