const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const puppeteer = require('puppeteer');
const lines = require('node:readline').createInterface({ input: process.stdin })[Symbol.asyncIterator]();

async function check(browser) {
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('dialog', async dialog => { errors.push(dialog.type()); await dialog.dismiss(); });
    page.setDefaultTimeout(8000);
    await page.setViewport({ width: 1440, height: 900 });
    // Validate the payload in memory without writing credentials to the host clipboard.
    await page.evaluateOnNewDocument(() => {
        Object.defineProperty(navigator, 'clipboard', { value: {
            async writeText(text) {
                const password = document.querySelector('[x-text="access.password"]').textContent;
                const email = document.querySelector('[x-text="access.email"]').textContent;
                const login = document.querySelector('[x-ref="login"]').textContent;
                window.copiedPassword = text === password;
                window.copiedAccess = login.endsWith('/app/login') && [login, email, password].every(value => text.includes(value));
            },
        } });
    });
    const html = JSON.parse((await lines.next()).value);
    let responses = Promise.resolve();
    await page.setRequestInterception(true);
    page.on('request', request => {
        const url = new URL(request.url());
        if (url.protocol === 'data:') return request.continue();
        if (url.hostname !== 'localhost') return request.abort();
        if (request.isNavigationRequest()) return request.respond({ contentType: 'text/html', body: html });
        if (request.method() === 'POST') {
            responses = responses.then(async () => {
                console.log(request.postData());
                await request.respond({ contentType: 'application/json', body: (await lines.next()).value });
            });
            return;
        }
        const asset = /\/livewire\.min\.js$/.test(url.pathname)
            ? 'vendor/livewire/livewire/dist/livewire.min.js' : path.join('public', url.pathname);
        const contentType = { '.js': 'text/javascript', '.css': 'text/css', '.woff2': 'font/woff2' }[path.extname(asset)];
        if (!contentType || !fs.existsSync(asset)) return request.abort();
        return request.respond({ contentType, body: fs.readFileSync(asset) });
    });

    const press = async label => {
        const button = await page.waitForFunction(text => [...document.querySelectorAll('button')]
            .find(el => el.offsetWidth && !el.disabled && el.innerText.trim() === text), {}, label);
        await button.asElement().focus();
        await page.keyboard.press('Enter');
    };
    const email = 'equipe-browser@example.test';
    const readOnce = async () => {
        const secret = await page.waitForSelector('[x-text="access.password"]', { visible: true });
        const temporary = await secret.evaluate(el => el.textContent);
        assert(temporary.length >= 12);
        assert.equal(await page.$eval('[x-text="access.email"]', el => el.textContent), email);
        assert(await page.evaluate(() => document.body.scrollWidth <= innerWidth));
        await press('Copiar senha');
        await page.waitForFunction(() => window.copiedPassword);
        await press('Copiar dados de acesso');
        await page.waitForFunction(() => window.copiedAccess);
        await press('Concluir');
        await page.waitForFunction(() => !document.querySelector('[x-text="access.password"]'));
        assert(!await page.evaluate(value => document.documentElement.innerHTML.includes(value), temporary));
        return temporary;
    };

    try {
        await page.goto('https://localhost/fixture', { waitUntil: 'networkidle2' });
        await press('Novo usuário');
        const name = 'input[id$=".name"]';
        const discard = '.fi-modal-open[role="alertdialog"] .fi-modal-window';
        await page.waitForFunction(selector => document.activeElement.matches(selector), {}, name);
        await page.keyboard.type('Exemplo a descartar');
        await press('Cancelar');
        await page.waitForSelector(discard, { visible: true });
        await page.locator(discard + ' .fi-color-danger.fi-btn').click();
        // The parent drawer is already hidden behind the discard confirmation.
        // Wait for Livewire to unmount both actions before opening it again.
        await page.waitForFunction(selector => !document.querySelector(selector)
            && !document.querySelector('.fi-modal-open'), {}, name);
        await press('Novo usuário');
        await page.waitForFunction(selector => document.activeElement.matches(selector), {}, name);
        assert.equal(await page.$eval(name, el => el.value), '');
        await page.keyboard.type('Funcionário de teste');
        await page.keyboard.press('Escape');
        await page.waitForSelector(discard, { visible: true });
        await page.keyboard.press('Escape');
        await page.waitForSelector(discard, { hidden: true });
        assert.equal(await page.$eval(name, el => el.value), 'Funcionário de teste');
        await page.type('input[id$=".email"]', email);
        await page.locator('.fi-modal-open .fi-select-input-btn').click();
        await page.locator('.fi-select-input-option ::-p-text(Equipe comercial)').click();
        await press('Gerar acesso');
        const first = await readOnce();
        await page.waitForFunction(() => document.querySelector('.fi-ta').innerText.includes('Primeiro acesso pendente'));
        await page.setViewport({ width: 390, height: 844 });
        await page.locator('tr.fi-ta-row .fi-dropdown-trigger button').click();
        await page.locator('.fi-dropdown-panel ::-p-text(Gerar nova senha temporária)').click();
        await press('Gerar nova senha');
        assert(first !== await readOnce());
        assert.deepEqual(errors, []);
    } catch (error) {
        console.error({ errors, viewport: page.viewport() });
        throw error;
    }
}

(async () => {
    const browser = await puppeteer.launch({ headless: true });
    try {
        await check(browser);
    } finally {
        await browser.close();
        process.stdin.destroy();
    }
})().catch(error => {
    console.error(error);
    process.exit(1);
});
