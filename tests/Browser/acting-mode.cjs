const assert = require('node:assert/strict');
const puppeteer = require('puppeteer');
const fs = require('node:fs');
const path = require('node:path');

// Use authenticated test fixtures and the real compiled assets without contacting the development site.
async function verify(browser, width, { full, restricted, role }) {
    const page = await browser.newPage();
    const errors = [], submitted = [];
    await page.setViewport({ width, height: 844 });
    page.setDefaultTimeout(6000);
    page.on('dialog', async dialog => { errors.push(dialog.type()); await dialog.dismiss(); });
    page.on('pageerror', e => errors.push(e.message));
    await page.setRequestInterception(true);
    page.on('request', async request => {
        const url = new URL(request.url());
        if (url.protocol === 'data:') return request.continue();
        if (url.origin !== 'http://localhost') return request.abort();
        if (request.method() === 'POST' && !request.isNavigationRequest()) {
            const { components } = JSON.parse(request.postData());
            const body = JSON.stringify({ components: components.map(({ snapshot }) => ({ snapshot, effects: {} })) });
            return request.respond({ contentType: 'application/json', body });
        }
        if (request.isNavigationRequest()) {
            if (request.method() === 'POST') {
                submitted.push(new URLSearchParams(request.postData()).get('mode'));
                await new Promise(resolve => setTimeout(resolve, 500));
            }
            return request.respond({ contentType: 'text/html', body: submitted.length === 1 ? restricted : full });
        }
        const file = /\/livewire\.min\.js$/.test(url.pathname)
            ? 'vendor/livewire/livewire/dist/livewire.min.js' : path.join('public', url.pathname);
        const type = { '.js': 'text/javascript', '.css': 'text/css', '.woff2': 'font/woff2' }[path.extname(file)];
        if (!type || !fs.existsSync(file)) return request.abort();
        return request.respond({ contentType: type, body: fs.readFileSync(file) });
    });
    const trigger = '#acting-mode button.fi-btn';
    const modal = '#discard-changes.fi-modal-open';
    const field = 'input[id="form.legal_name"]';
    const choose = async () => {
        await page.focus(trigger);
        await page.keyboard.press('Enter');
        const item = '[form="acting-mode"][value="' + role + '"]';
        await page.waitForSelector(item, { visible: true });
        await page.focus(item);
        await page.keyboard.press('Enter');
        await page.waitForSelector(modal + ' .fi-modal-window', { visible: true });
        await page.waitForFunction(() => document.activeElement.closest('#discard-changes') !== null);
    };
    await page.goto('http://localhost/form');
    await page.waitForFunction(() => window.Livewire?.all().some(c => c.$wire.savedDataHash));
    await page.type(field, ' pendente');
    await choose();
    await page.keyboard.press('Escape');
    await page.waitForSelector('#discard-changes .fi-modal-window', { hidden: true });
    assert.match(await page.$eval(field, el => el.value), /pendente$/);
    assert.deepEqual(submitted, []);
    await choose();
    await Promise.all([page.waitForNavigation(), page.click(modal + ' .fi-color-danger.fi-btn')]);
    assert.deepEqual(submitted, [String(role)]);
    await page.waitForSelector('.send-acting-notice button', { visible: true });
    assert.equal(await page.$$(trigger).then(items => items.length), 1);
    assert.match(await page.$eval(trigger, el => el.textContent), /Atuando como\s+Atendimento/);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
    assert.ok(await page.$eval(trigger, el => el.getBoundingClientRect().right <= innerWidth));
    if (process.env.SEND_ACTING_PREVIEW) await page.screenshot({ path: path.join(process.env.SEND_ACTING_PREVIEW, 'acting-' + width + '.png') });
    await Promise.all([page.waitForNavigation(), page.click('.send-acting-notice button')]);
    assert.deepEqual(submitted, [String(role), 'full']);
    assert.deepEqual(errors, []);
    await page.close();
}

(async () => {
    let raw = '';
    process.stdin.setEncoding('utf8');
    for await (const chunk of process.stdin) raw += chunk;
    const fixtures = JSON.parse(raw);
    const browser = await puppeteer.launch({ headless: true });
    try {
        for (const width of [1440, 390]) await verify(browser, width, fixtures);
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
