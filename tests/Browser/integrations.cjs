const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const puppeteer = require('puppeteer');
const readline = require('node:readline');

// Only the test transaction handles requests. Chromium never reaches a server.
const lines = readline.createInterface({ input: process.stdin })[Symbol.asyncIterator]();
const origin = 'https://localhost';
const credential = '[data-credential]';
const secret = 'browser-FICTITIOUS-value';
const drawer = 'form[data-local-credential]';
const discard = '.fi-modal-open[role="alertdialog"] .fi-modal-window';
let responses = Promise.resolve();

async function check(browser, html, width) {
    const page = await browser.newPage();
    const errors = [];
    page.setDefaultTimeout(8000);
    await page.setViewport({ width, height: 844 });
    page.on('pageerror', e => errors.push(e.message));
    page.on('dialog', async d => { errors.push(d.type()); await d.dismiss(); });
    await page.setRequestInterception(true);
    page.on('request', async request => {
        const url = new URL(request.url());
        if (url.protocol === 'data:') return request.continue();
        if (url.hostname !== 'localhost') return request.abort();
        if (request.isNavigationRequest()) {
            if (url.pathname !== '/fixture') await new Promise(resolve => setTimeout(resolve, 1600));
            return request.respond({ contentType: 'text/html', body: url.pathname === '/fixture' ? html : 'Destino' });
        }
        if (request.method() === 'POST') {
            responses = responses.then(async () => {
                const payload = request.postData();
                if (payload.includes(secret) && !payload.includes('"credential":"'+secret+'"')) errors.push('Secret in component state');
                console.log(payload);
                const body = (await lines.next()).value;
                if (body.includes(secret)) errors.push('Secret in response');
                await request.respond({contentType: 'application/json', body});
            });
            return;
        }
        const asset = /\/livewire\.min\.js$/.test(url.pathname)
            ? 'vendor/livewire/livewire/dist/livewire.min.js' : path.join('public', url.pathname);
        const type = {'.js':'text/javascript','.css':'text/css','.woff2':'font/woff2'}[path.extname(asset)];
        if (!type || !fs.existsSync(asset)) return request.abort();
        return request.respond({ contentType: type, body: fs.readFileSync(asset) });
    });
    try {
        await page.goto(origin + '/fixture');
        await page.waitForFunction(() => window.Livewire?.all().length);
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        const capture = async name => {
            if (!process.env.SEND_INTEGRATION_SCREENSHOTS) return;
            await page.evaluate(() => document.fonts.ready);
            await page.screenshot({path: path.join(process.env.SEND_INTEGRATION_SCREENSHOTS, name+'-'+width+'.png'), fullPage:true});
        };
        await page.evaluate(() => Promise.all(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity).map(a => a.finished.catch(() => {}))));
        await capture('integracoes');
        const edit = async () => {
            const button = await page.waitForSelector('button::-p-text(Editar)', {visible:true});
            await button.focus();
            await page.keyboard.press('Enter');
            await page.waitForSelector(credential, {visible:true});
            assert.equal(await page.$eval(credential, el => el.value.length), 0);
        };
        await edit();
        await page.evaluate(() => Promise.all(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity).map(a => a.finished.catch(() => {}))));
        await capture('smtp');
        await page.keyboard.press('Escape');
        await page.waitForSelector(credential, {hidden:true});
        await page.waitForSelector(drawer, {hidden:true});
        await page.waitForFunction(() => !document.querySelector('[data-local-credential]'));
        await edit();
        await page.type(credential, secret);
        await page.keyboard.press('Escape');
        await page.waitForSelector(discard, {visible:true});
        await page.keyboard.press('Escape');
        await page.waitForFunction(() => !document.body.innerText.includes('Os dados que você alterou serão perdidos.'));
        await page.waitForSelector(credential, {visible:true});
        assert(await page.$eval(credential, (el, expected) => el.value === expected, secret));
        const encryption = drawer + ' select[id$=".encryption"]';
        const port = drawer + ' input[id$=".port"]';
        await page.select(encryption, 'tls');
        await page.waitForFunction(selector => document.querySelector(selector).value === '465', {}, port);
        await page.$eval(port, el => { el.value = '2525'; el.dispatchEvent(new Event('input',{bubbles:true})); });
        await page.select(encryption, 'starttls');
        assert.equal(await page.$eval(port, el => el.value), '2525');
        await page.$eval(port, el => { el.value = '587'; el.dispatchEvent(new Event('input',{bubbles:true})); });
        const host = drawer + ' input[id$=".host"]';
        await page.$eval(host, el => { el.value = '127.0.0.1'; el.dispatchEvent(new Event('input',{bubbles:true})); });
        await page.locator(drawer+' button[type="submit"]').click();
        await page.waitForFunction(() => document.body.innerText.includes('nome DNS completo'));
        assert.equal(await page.$eval(credential, el => el.value.length), 0);
        assert.equal(await page.$eval(host, el => el.value), '127.0.0.1');
        await page.$eval(host, el => { el.value = 'smtp.example.com'; el.dispatchEvent(new Event('input',{bubbles:true})); });
        await page.type(credential, secret);
        await page.locator(drawer+' button[type="submit"]').click();
        await page.waitForFunction(() => !document.querySelector('[data-local-credential]'));
        await edit();
        await page.type(credential, secret);
        await page.evaluate(() => document.querySelector('a[href*="/settings/company"]').click());
        await page.waitForSelector('#discard-changes.fi-modal-open .fi-modal-window', {visible:true});
        await Promise.all([page.waitForNavigation(), page.click('#discard-changes .fi-color-danger.fi-btn')]);
        assert.deepEqual(errors, []);
    } catch (error) {
        console.error({ width, errors, visible: await page.evaluate(() => document.body.innerText.slice(-850)) });
        throw error;
    } finally {
        await page.close();
    }
}

(async () => {
    const browser = await puppeteer.launch({headless:true});
    try {
        for (const width of [1440,390]) {
            console.log('fixture');
            await check(browser, JSON.parse((await lines.next()).value), width);
        }
    } finally {
        await browser.close();
    }
    process.exit(0);
})().catch(e => { console.error(e); process.exit(1); });
