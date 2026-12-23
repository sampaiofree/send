const assert = require('node:assert/strict');
const puppeteer = require('puppeteer');

(async () => {
    const html = require('node:fs').readFileSync(0, 'utf8');
    const browser = await puppeteer.launch({headless: true});
    try {
        const page = await browser.newPage();
        await page.evaluate(() => {
            window.calls = [];
            window.print = () => window.calls.push([...document.querySelectorAll('[data-folio]')].map(el => el.textContent));
        });
        await page.setContent(html);
        await page.waitForFunction(() => window.calls.length > 0, {timeout: 5000});
        assert.deepEqual(await page.evaluate(() => window.calls), [['1/2', '2/2']]);
        await page.click('button');
        assert.equal(await page.evaluate(() => window.calls.length), 2);
        await page.emulateMediaType('print');
        assert.equal(await page.$eval('nav', el => getComputedStyle(el).display), 'none');
        assert.equal(await page.$$eval('tbody tr:not([aria-hidden])', rows => rows.length), 21);
        const pdf = await page.pdf({preferCSSPageSize: true});
        process.stdout.write(pdf);
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
