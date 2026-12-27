const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const puppeteer = require('puppeteer');
const lines = require('node:readline').createInterface({ input: process.stdin })[Symbol.asyncIterator]();

async function check(browser, width, pages) {
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('dialog', async dialog => { errors.push(dialog.type()); await dialog.dismiss(); });
    page.setDefaultTimeout(6000);
    await page.setViewport({ width, height: 900 });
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
        if (request.isNavigationRequest() && pages[url.pathname.slice(1)]) {
            return request.respond({ contentType: 'text/html', body: pages[url.pathname.slice(1)] });
        }
        const asset = /\/livewire\.min\.js$/.test(url.pathname)
            ? 'vendor/livewire/livewire/dist/livewire.min.js' : path.join('public', url.pathname);
        const contentType = { '.js': 'text/javascript', '.css': 'text/css', '.woff2': 'font/woff2' }[path.extname(asset)];
        if (!contentType || !fs.existsSync(asset)) return request.abort();
        return request.respond({ contentType, body: fs.readFileSync(asset) });
    });

    const open = async (state, expanded) => {
        await page.goto('http://localhost/' + state, { waitUntil: 'networkidle2' });
        await page.waitForSelector('[data-company-setup="' + state + '"]', { visible: true });
        assert.equal(await page.$eval('#company-setup .fi-section-collapse-btn', el => el.getAttribute('aria-expanded')), expanded);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await responses;
        assert.ok(!await page.evaluate(() => document.body.innerText.includes('Não foi possível concluir')));
        if (width >= 1024) {
            await page.waitForSelector('#fi-main-sidebar.fi-sidebar-open .send-settings .fi-sidebar-group-label', {visible: true});
            await page.waitForFunction(() => {
                const sidebar = document.querySelector('#fi-main-sidebar');
                return !sidebar.querySelector('.fi-transition-enter') &&
                    sidebar.getAnimations({subtree: true}).length === 0;
            });
            assert.match(await page.$eval('#fi-main-sidebar', el => el.innerText), /Atendimentos/);
        }
        await page.evaluate(() => document.fonts.ready);
        if (process.env.SEND_SETUP_SCREENSHOTS) {
            await page.screenshot({ path: path.join(process.env.SEND_SETUP_SCREENSHOTS, state + '-' + width + '.png'), fullPage: width < 1024 });
        }
    };

    await open('pending', 'true');
    assert.equal(await page.$eval('#company-setup-progress', el => el.value), 0);
    assert.ok(await page.$('[data-setup-step="equipment"][data-ready="waiting"]'));
    assert.equal(await page.$('[data-setup-step="equipment"] a'), null);
    if (width >= 1024) {
        const settings = '#fi-main-sidebar .send-settings';
        const toggleSettings = settings + ' .fi-sidebar-group-collapse-btn';
        await page.waitForSelector(settings + ' .fi-sidebar-group-btn [data-settings-notice="group"][data-level="danger"]', {visible: true});
        await page.focus(toggleSettings);
        await page.keyboard.press('Enter');
        await page.waitForSelector(settings + ' .fi-sidebar-group-btn [data-settings-notice="group"]', {hidden: true});
        await page.waitForSelector(settings + ' .fi-sidebar-group-items [data-settings-notice="numbering"][data-level="danger"]', {visible: true});
        await page.waitForSelector(settings + ' .fi-sidebar-group-items [data-settings-notice="company"][data-level="danger"]', {visible: true});
        await page.waitForFunction(selector => !document.querySelector(selector).getAnimations().length, {}, settings + ' .fi-sidebar-group-items');
        await page.focus(toggleSettings);
        await page.keyboard.press('Enter');
        await page.waitForSelector(settings + ' .fi-sidebar-group-btn [data-settings-notice="group"][data-level="danger"]', {visible: true});
    }
    const toggle = '#company-setup .fi-section-collapse-btn';
    const company = '[data-setup-step="company"] a';
    await page.waitForSelector(company, { visible: true });
    assert.equal(await page.$('a[href$="/customer-requests/create"]'), null);
    await page.focus(toggle);
    await page.keyboard.press('Enter');
    await page.waitForSelector(company, { hidden: true });
    await page.keyboard.press('Space');
    await page.waitForSelector(company, { visible: true });
    await page.keyboard.press('Tab');
    assert.ok(await page.$(company + ':focus'));
    assert.match(await page.$eval(company, el => el.href), /\/settings\/company$/);

    await open('ready', 'false');
    await page.waitForSelector('a[href$="/customer-requests/create"]', { visible: true });
    await page.focus(toggle);
    await page.keyboard.press('Enter');
    await page.waitForSelector('#company-setup-progress', { visible: true });
    assert.ok(await page.$eval('#company-setup-progress', el => el.value === el.max));
    assert.deepEqual(errors, []);
    await page.close();
}

(async () => {
    const pages = JSON.parse((await lines.next()).value);
    const browser = await puppeteer.launch({ headless: true });
    try {
        for (const width of [1440, 390]) await check(browser, width, pages);
    } finally {
        await browser.close();
        process.stdin.destroy();
    }
})().catch(error => { console.error(error); process.exit(1); });
