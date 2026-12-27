const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const puppeteer = require('puppeteer');
const reader = require('node:readline').createInterface({ input: process.stdin });
const lines = reader[Symbol.asyncIterator]();

const output = 'docs/evidencias/Etiqueta-de-calibracao/2026-12-27';
const table = '.send-certificate-list';
const internal = table + ' .fi-ta-row:has(.fi-ta-cell-document a)';
const archive = table + ' .fi-ta-row:has(.fi-ta-cell-document button)';
const trigger = ' .fi-ta-actions .fi-dropdown-trigger button';

async function check(browser, width, height, { list, label, url: fixture }) {
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('dialog', async dialog => { errors.push(dialog.type()); await dialog.dismiss(); });
    page.setDefaultTimeout(6000);
    await page.setViewport({ width, height });
    await page.setRequestInterception(true);
    let responses = Promise.resolve();
    page.on('request', request => {
        const url = new URL(request.url());
        if (url.protocol === 'data:') return request.continue();
        if (url.hostname !== 'localhost') return request.abort();
        if (request.method() === 'POST') {
            responses = responses.then(async () => {
                console.log(request.postData());
                await request.respond({contentType: 'application/json', body: (await lines.next()).value});
            });
            return;
        }
        if (request.isNavigationRequest() && request.frame() === page.mainFrame()) {
            const body = url.pathname.includes('/label/') ? label : list;
            return request.respond({ contentType: 'text/html; charset=utf-8', body });
        }
        const asset = /\/livewire\.min\.js$/.test(url.pathname)
            ? 'vendor/livewire/livewire/dist/livewire.min.js' : path.join('public', url.pathname);
        const contentType = { '.js': 'text/javascript', '.css': 'text/css', '.woff2': 'font/woff2' }[path.extname(asset)];
        if (!contentType || !fs.existsSync(asset)) return request.abort();
        return request.respond({ contentType, body: fs.readFileSync(asset), headers: { 'Access-Control-Allow-Origin': '*' } });
    });

    const capture = async name => {
        if (!process.env.LABEL_SCREENSHOTS) return;
        if (width >= 1024) {
            await page.waitForFunction(() => [...document.querySelectorAll('.fi-sidebar-item-label')]
                .some(el => el.offsetWidth && el.textContent.includes('Certificados') && !el.classList.contains('fi-transition-enter')
                    && getComputedStyle(el).opacity === '1'));
        }
        await page.evaluate(async () => {
            await Promise.allSettled(document.getAnimations()
                .filter(a => a.effect.getTiming().iterations !== Infinity).map(a => a.finished));
        });
        await page.screenshot({ path: path.join(output, name + '-' + width + '.png'), fullPage: true });
    };
    const fits = () => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth
        && [...document.querySelectorAll('.send-certificate-list .fi-ta-content-ctn')]
            .every(el => el.scrollWidth <= el.clientWidth + 1));
    const menu = async row => {
        const selector = row + trigger;
        await page.focus(selector);
        await page.keyboard.press('Enter');
        await page.waitForFunction(() => document.activeElement?.matches('[role="menuitem"]'));
        await page.waitForFunction(() => getComputedStyle(document.activeElement.closest('[role="menu"]')).opacity === '1');
        return page.evaluate(() => document.activeElement.closest('[role="menu"]').innerText);
    };

    try {
        await page.goto(fixture, { waitUntil: 'networkidle0' });
        await page.waitForSelector(internal + trigger, { visible: true });
        await page.evaluate(() => document.fonts.ready);
        assert(await fits(), 'Rolagem horizontal na listagem em ' + width);
        const actions = await page.$$eval('.fi-header-actions-ctn .fi-btn', buttons =>
            buttons.map(el => ({label: el.innerText.trim(), icon: el.querySelector('svg.fi-icon:not(.fi-loading-indicator)')?.outerHTML, width: el.clientWidth})));
        const upload = actions.find(action => action.label === 'Importar certificado existente');
        const draft = actions.find(action => action.label === 'Elaborar certificado');
        assert(upload?.icon && draft?.icon && upload.icon !== draft.icon, JSON.stringify(actions));
        if (width < 512) assert.equal(upload.width, draft.width);
        for (const row of [internal, archive]) {
            assert(await page.$eval(row, el => {
                const number = el.querySelector('.fi-ta-cell-document .fi-ta-text-item');
                const customer = el.querySelector('.fi-ta-cell-customer-name .fi-ta-text-item');
                const action = el.querySelector('.fi-ta-actions button').getBoundingClientRect();
                const selection = el.querySelector('.fi-ta-record-checkbox').getBoundingClientRect();
                return [number, customer].every(item => item.offsetWidth > 0 && parseFloat(getComputedStyle(item).fontSize) >= 14)
                    && action.width >= 44 && action.height >= 44 && action.right <= innerWidth
                    && selection.right + 10 <= action.left;
            }), 'Identificação ou menu sem espaço em ' + width);
        }
        assert.match(await page.$eval(archive, row => row.innerText), /Acervo importado/);
        const archiveMenu = await menu(archive);
        assert.match(archiveMenu, /Ver acervo/);
        assert.match(archiveMenu, /Vincular equipamento/);
        assert.doesNotMatch(archiveMenu, /Imprimir etiqueta/);
        await page.keyboard.press('Escape');
        await page.waitForFunction(selector => document.activeElement === document.querySelector(selector), {}, archive + trigger);
        await page.waitForFunction(() => ![...document.querySelectorAll('[role="menu"]')].some(el => el.offsetWidth));
        await capture('lista');

        assert.match(await menu(internal), /Imprimir etiqueta/);
        await page.keyboard.press('ArrowDown');
        await page.waitForFunction(() => document.activeElement?.matches('a[href*="/label/"]'));
        await capture('acoes');
        await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.keyboard.press('Enter')]);
        const preview = await page.waitForSelector('iframe[title="Prévia da etiqueta de calibração"]', { visible: true });
        const back = 'main a.justify-self-start[href$="/certificates"]';
        assert.match(await page.$eval(back, el => el.innerText), /Voltar aos certificados/);
        await page.focus(back);
        await page.waitForFunction(frame => {
            const area = frame.parentElement.getBoundingClientRect();
            const rect = frame.getBoundingClientRect();
            return area.width > 0 && Math.abs(rect.width - area.width) < 3 && Math.abs(rect.height - area.height) < 3;
        }, {}, preview);
        assert(await fits(), 'Rolagem horizontal na prévia em ' + width);
        assert.match(await page.$eval('main', el => el.innerText), /Baixar PDF da etiqueta/);
        await capture('previa');
        assert.deepEqual(errors, []);
    } catch (error) {
        console.error(width, errors, await page.evaluate(() => {
            const frame = document.querySelector('iframe[title*="etiqueta"]');
            return [typeof window.Alpine,document.activeElement.outerHTML.slice(0,180), frame?.style.cssText, frame?.getBoundingClientRect().toJSON(),frame?.parentElement.getBoundingClientRect().toJSON(),document.body.innerText.slice(-360)];
        }));
        throw error;
    } finally {
        await page.close();
    }
}

(async () => {
    const pages = JSON.parse((await lines.next()).value);
    if (process.env.LABEL_SCREENSHOTS) fs.mkdirSync(output, { recursive: true });
    const browser = await puppeteer.launch({ headless: true, executablePath: process.env.PDF_CHROME_PATH });
    try {
        for (const [width, height] of [[1366, 768], [390, 844], [820, 1024], [1702, 824]]) {
            await check(browser, width, height, pages);
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; }).finally(() => reader.close());
