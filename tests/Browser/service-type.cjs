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
    const fixture = 'http://localhost/services';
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

    const button = text => page.waitForFunction(label => [...document.querySelectorAll('button,a')].find(el => el.offsetWidth && el.innerText.trim() === label), {}, text);
    const activate = async text => {
        const el = (await button(text)).asElement();
        await el.focus();
        await page.keyboard.press('Enter');
    };
    const mode = 'select[id$=".compatibility_mode"]';
    const checkDrawer = async name => {
        await page.waitForFunction(selector => {
            const drawer = document.querySelector(selector).closest('.fi-modal-window');
            return drawer.getBoundingClientRect().right <= innerWidth + 1
                && drawer.getAnimations().every(a => a.playState !== 'running');
        }, {}, mode);
        await page.$eval(mode, el => el.scrollIntoView({ block: 'center' }));
        assert.ok(await page.$eval(mode, el => el.getBoundingClientRect().right <= innerWidth));
        if (!process.env.SEND_SERVICE_SCREENSHOTS) return;
        await page.waitForFunction(() => !document.querySelector('.fi-no-notification'));
        await page.screenshot({ path: path.join(process.env.SEND_SERVICE_SCREENSHOTS, name + '-' + width + '.png') });
    };
    try {
        await page.goto(fixture, { waitUntil: 'networkidle2' });
        await activate('Novo serviço');
        const name = await page.waitForSelector('.fi-modal-open input[id$=".name"]', { visible: true });
        await name.type('Calibração de bancada');
        await page.waitForSelector(mode, { visible: true });
        assert.equal(await page.$eval(mode, el => el.value), 'all');
        assert.deepEqual(await page.$eval(mode, el => [...el.options].filter(o => !o.disabled).map(o => o.value)), ['all', 'specific']);
        const openRegistration = async label => {
            await activate(label);
            const field = await page.waitForFunction(() => [...document.querySelectorAll('.fi-modal-open input[id$=".name"]')]
                .find(el => el.offsetWidth && !el.value));
            await page.waitForFunction(el => el.closest('.fi-modal-window').getAnimations().every(a => a.playState !== 'running'), {}, field);
            return field.asElement();
        };
        const register = async (label, value) => {
            const field = await openRegistration(label);
            await field.type(value);
            await activate('Salvar e selecionar');
            await page.waitForFunction(text => document.querySelector('.fi-modal-open')?.innerText.includes(text), {}, value);
        };
        await register('Cadastrar categoria de serviço', 'Ensaios');
        await page.select(mode, 'specific');
        await page.waitForFunction(() => document.body.innerText.includes('Selecione pelo menos um tipo'));
        await page.select(mode, 'all');
        await page.waitForFunction(() => document.body.innerText.includes('Aceita qualquer tipo'));
        await checkDrawer('atalho');
        const typeLabel = 'Cadastrar tipo de equipamento';
        if (width === 390) {
            await page.select(mode, 'specific');
            await page.waitForFunction(() => document.body.innerText.includes('Selecione pelo menos um tipo'));
        } else {
            const draft = await openRegistration(typeLabel);
            await draft.type('Rascunho');
            await page.keyboard.press('Escape');
            const footer = label => page.locator('.fi-modal-open .fi-modal-footer ::-p-text(' + label + ')').click();
            await footer('Continuar editando');
            await page.waitForFunction(() => [...document.querySelectorAll('.fi-modal-open input')].some(el => el.value === 'Rascunho'));
            await footer('Cancelar');
            await footer('Descartar cadastro');
            await page.waitForFunction(selector => document.querySelector(selector)?.closest('.fi-modal-open'), {}, mode);
            assert.equal(await page.$eval(mode, el => el.value), 'all');
        }
        await register(typeLabel, 'Termômetro');
        await checkDrawer('selecionado');
        assert.equal(await page.$eval(mode, el => el.value), 'specific');
        assert.equal(await name.evaluate(el => el.value), 'Calibração de bancada');
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
        await activate('Criar');
        await page.waitForSelector('.fi-ta-row', { visible: true });
        await page.locator('tr.fi-ta-row .fi-dropdown-trigger button').click();
        await activate('Editar');
        const description = await page.waitForSelector('.fi-modal-open textarea[id$=".commercial_description"]', { visible: true });
        assert.equal(await page.$('.fi-modal-open input[id$=".code"]'), null);
        assert.equal(await page.$eval(mode, el => el.value), 'specific');
        await page.waitForFunction(el => el.closest('.fi-modal-window').getAnimations().every(a => a.playState !== 'running'), {}, description);
        if (process.env.SEND_SERVICE_SCREENSHOTS) {
            await page.waitForFunction(() => !document.querySelector('.fi-no-notification'));
            await page.screenshot({ path: path.join(process.env.SEND_SERVICE_SCREENSHOTS, 'editar-' + width + '.png') });
        }
        assert.deepEqual(errors, []);
    } catch (error) {
        console.error(errors, await page.$eval('body', el => el.innerText.slice(-2400)));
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
