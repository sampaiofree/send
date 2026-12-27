const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const puppeteer = require('puppeteer');
const lines = require('node:readline').createInterface({ input: process.stdin })[Symbol.asyncIterator]();

async function check(browser, width) {
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('dialog', async dialog => { errors.push(dialog.type()); await dialog.dismiss(); });
    page.setDefaultTimeout(6000);
    await page.setViewport({ width, height: 900 });
    const fixture = 'http://localhost/audit';
    const html = JSON.parse((await lines.next()).value);
    let responses = Promise.resolve();
    await page.setRequestInterception(true);
    page.on('request', request => {
        const url = new URL(request.url());
        if (url.protocol === 'data:') return request.continue();
        if (url.origin !== 'http://localhost') return request.abort();
        if (request.method() === 'POST') {
            responses = responses.then(async () => {
                console.log(request.postData());
                await request.respond({ contentType: 'application/json', body: (await lines.next()).value });
            });
            return;
        }
        if (request.isNavigationRequest()) {
            return request.respond({ contentType: 'text/html', body: html });
        }
        const asset = /\/livewire\.min\.js$/.test(url.pathname)
            ? 'vendor/livewire/livewire/dist/livewire.min.js' : path.join('public', url.pathname);
        const contentType = { '.js': 'text/javascript', '.css': 'text/css', '.woff2': 'font/woff2' }[path.extname(asset)];
        if (!contentType || !fs.existsSync(asset)) return request.abort();
        return request.respond({ contentType, body: fs.readFileSync(asset) });
    });

    const capture = async name => {
        if (!process.env.SEND_AUDIT_SCREENSHOTS) return;
        await page.screenshot({ path: path.join(process.env.SEND_AUDIT_SCREENSHOTS, name + '-' + width + '.png') });
    };
    const drawer = '.fi-modal-open .fi-modal-window';
    try {
        await page.goto(fixture, { waitUntil: 'networkidle2' });
        await page.waitForSelector('.fi-ta-row', { visible: true });
        await capture('lista');
        const row = await page.$eval('.fi-ta-row', el => el.innerText);
        assert.match(row, /Ordem de serviço liberada/);
        assert.match(row, /A OS recebeu sua numeração/);
        assert.doesNotMatch(row, /work_order/);
        assert.ok(await page.evaluate(() => {
            const container = document.querySelector('.fi-ta-content-ctn');
            const fits = container.scrollWidth <= container.clientWidth + 1;
            return document.documentElement.scrollWidth <= innerWidth && fits;
        }));
        const details = await page.waitForFunction(() => [...document.querySelectorAll('.fi-ta-row button, .fi-ta-row a')]
            .find(el => el.innerText.trim() === 'Detalhes' && el.offsetWidth));
        await details.asElement().focus();
        await page.keyboard.press('Enter');
        await page.waitForSelector(drawer, { visible: true });
        await page.waitForFunction(selector => document.querySelector(selector)?.getAnimations({ subtree: true })
            .every(a => a.playState !== 'running'), {}, drawer);
        await capture('detalhes');
        const text = await page.$eval(drawer, el => el.innerText);
        assert.match(text, /A OS recebeu sua numeração/);
        assert.match(text, /Em planejamento/);
        assert.match(text, /Liberada/);
        assert.doesNotMatch(text, /work_order/);
        await page.focus(drawer + ' .fi-section-collapse-btn');
        await page.keyboard.press('Enter');
        await page.waitForFunction(selector => document.querySelector(selector)?.innerText.includes('work_order.opened'), {}, drawer);
        await page.keyboard.press('Escape');
        await page.waitForSelector(drawer, { hidden: true });
        assert.deepEqual(errors, []);
    } catch (error) {
        console.error(errors, await page.$eval('body', el => el.innerText.slice(-1000)));
        throw error;
    }
}

(async () => {
    const browser = await puppeteer.launch({ headless: true });
    try {
        await check(browser, Number(process.argv[2]));
    } finally {
        await browser.close();
        process.stdin.destroy();
    }
})().catch(error => { console.error(error); process.exit(1); });
