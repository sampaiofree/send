const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const puppeteer = require('puppeteer');
const readline = require('node:readline');

// Only the test transaction handles requests. Chromium never reaches a server.
const lines = readline.createInterface({ input: process.stdin })[Symbol.asyncIterator]();
const origin = 'https://localhost';
const drawer = '.fi-modal-window:has(.send-permissions)';
const discard = '.fi-modal-open[role="alertdialog"] .fi-modal-window';
let responses = Promise.resolve();

async function check(browser, html, width) {
    const page = await browser.newPage();
    const errors = [];
    page.setDefaultTimeout(8000);
    await page.setViewport({ width, height: width === 390 ? 844 : 1100 });
    page.on('pageerror', e => errors.push(e.message));
    page.on('dialog', async d => { errors.push(d.type()); await d.dismiss(); });
    await page.setRequestInterception(true);
    page.on('request', async request => {
        const url = new URL(request.url());
        if (url.protocol === 'data:') return request.continue();
        if (url.hostname !== 'localhost') return request.abort();
        if (request.isNavigationRequest()) {
            return request.respond({ contentType: 'text/html', body: html });
        }
        if (request.method() === 'POST') {
            responses = responses.then(async () => {
                const payload = request.postData();
                console.log(payload);
                const body = (await lines.next()).value;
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
            if (!process.env.SEND_PERMISSION_SCREENSHOTS) return;
            await page.evaluate(() => document.fonts.ready);
            await page.screenshot({path: path.join(process.env.SEND_PERMISSION_SCREENSHOTS, name+'-'+width+'.png'), fullPage:false});
        };
        await page.evaluate(() => Promise.all(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity).map(a => a.finished.catch(() => {}))));
        const open = async label => {
            const button = await page.waitForFunction(text => [...document.querySelectorAll('button')].find(el =>
                el.offsetWidth && el.textContent.trim().startsWith(text)), {}, label);
            await button.asElement().focus();
            await page.keyboard.press('Enter');
        };
        await open('Perfis');
        const selected = 'ul[aria-label="Perfis selecionados"]';
        await page.waitForFunction(() => {
            const rows = [...document.querySelectorAll('tr.fi-ta-row')];
            return rows.filter(row => row.innerText.includes('Auxiliar')).length === 2;
        });
        const checkboxes = await page.$$('tr.fi-ta-row .fi-ta-record-checkbox');
        assert.equal(checkboxes.length, width === 390 ? 3 : 2); // The manager cannot delete their own profile.
        for (const checkbox of checkboxes.slice(0, 2)) {
            await checkbox.focus();
            await page.keyboard.press('Space');
        }
        await open('Excluir selecionados');
        await page.waitForSelector(selected, {visible:true});
        assert.deepEqual(await page.$$eval(selected + ' li', items => items.map(el => el.innerText)),
            ['Auxiliar de campo', 'Auxiliar de laboratório']);
        assert(await page.$eval(selected, el => el.closest('.fi-modal-window').getBoundingClientRect().width <= innerWidth));
        await page.waitForFunction(() => document.querySelector('.fi-modal-open .fi-modal-window')?.getAnimations().length === 0
            && getComputedStyle(document.querySelector('.fi-modal-open .fi-modal-window')).opacity === '1');
        await capture('excluir-perfis');
        await page.keyboard.press('Escape');
        await page.waitForSelector(selected, {hidden:true});
        assert.equal((await page.$$('tr.fi-ta-row .fi-ta-record-checkbox:checked')).length, 2);
        await open('Excluir selecionados');
        await page.waitForSelector(selected, {visible:true});
        await open('Excluir perfis');
        await page.waitForSelector(selected, {hidden:true});
        await page.waitForFunction(() => !document.querySelector('.fi-ta').innerText.includes('Auxiliar'));
        assert.equal((await page.$$('tr.fi-ta-row .fi-ta-record-checkbox:checked')).length, 0);
        await open('Novo perfil');
        await page.waitForSelector(drawer, {visible:true});
        const search = '.send-permissions input[type=search]';
        const heading = '.send-permission-heading';
        const option = key => '.send-permissions input[value="' + key + '"]';
        const filter = async term => page.$eval(search, (el, value) => {
            el.value = value;
            el.dispatchEvent(new Event('input', {bubbles:true}));
        }, term);
        const total = await page.$$eval('.send-permissions input[type=checkbox]', inputs => inputs.length);
        const count = async n => page.waitForFunction(expected =>
            document.querySelector('.send-permissions [role=status]').textContent.trim() === expected, {}, n + ' de ' + total + ' selecionadas');
        await count(0);
        await page.waitForFunction(() => document.activeElement.matches('input[id$=".name"]'));
        const categories = await page.$$eval(heading, buttons => Object.fromEntries(buttons.map(button => {
            const panel = document.getElementById(button.getAttribute('aria-controls'));
            return [button.querySelector('span').textContent.trim(), [...panel.querySelectorAll('input[type=checkbox]')].map(input => input.value)];
        })));
        assert.equal(categories.Atendimentos, undefined);
        assert(categories.Cadastros.includes('assets.view_movement'));
        assert(categories.Certificados.includes('certificates.import_existing'));
        assert(categories.Certificados.includes('certificates.print_label'));
        assert(categories['Solicitações'].includes('customer_requests.cancel'));
        assert(categories['Ordens de serviço'].includes('work_orders.cancel'));
        assert(categories.Cadastros.includes('customers.view_retention'));
        assert.equal(Object.keys(categories).length, 8);
        assert.equal((await page.$$('.send-permissions button.fi-link')).length, Object.keys(categories).length);
        await filter('cancelar solicitações de clientes');
        await page.waitForSelector(option('customer_requests.cancel'), {visible:true});
        await page.locator(option('customer_requests.cancel')).click();
        await count(1);
        assert.equal(await page.$eval(option('customer_requests.view'), el => el.checked), false);
        assert.equal(await page.$eval(option('customer_requests.manage'), el => el.checked), false);
        await page.locator(option('customer_requests.cancel')).click();
        await count(0);
        await filter('semresultado');
        await page.waitForSelector('.send-permissions p[role=status]', {visible:true});
        await filter('');
        await page.keyboard.press('Escape');
        await page.waitForSelector(drawer, {hidden:true});
        await open('Novo perfil');
        await page.waitForSelector(drawer, {visible:true});
        const name = width === 390 ? 'Técnico de campo' : 'Técnico de laboratório';
        await page.type(drawer+' input[id$=".name"]', name);
        assert.equal(await page.$(drawer+' [id$=".description"]'), null);
        await open('Recebimento e execução');
        await page.waitForSelector(option('asset_custody.record'), {visible:true});
        if (process.env.SEND_PERMISSION_SCREENSHOTS) {
            await page.waitForSelector('.fi-no-notification', {hidden:true});
            await capture('selecionar-todas');
        }
        await page.keyboard.press('Tab');
        assert.match(await page.evaluate(() => document.activeElement.textContent.trim()), /^Selecionar todas/);
        await page.keyboard.press('Space');
        await count(2);
        assert(await page.$eval(option('asset_custody.record'), el => el.checked));
        assert(await page.$eval(option('executions.record'), el => el.checked));
        await page.locator(option('executions.record')).click();
        await count(1);
        await open('Selecionar todas');
        await count(2);
        await filter('elaborar certificados');
        await open('Selecionar visíveis');
        await count(3);
        assert(await page.$eval(option('certificates.draft'), el => el.checked));
        await filter('gerenciar equipamentos');
        await page.locator(option('assets.manage')).click();
        await count(4);
        await filter('recebimento e execucao');
        await page.waitForSelector(option('executions.record'), {visible:true});
        assert.equal(await page.$$eval(heading, buttons => buttons.filter(b => b.offsetWidth).length), 1);
        await filter('');
        await page.waitForSelector(option('assets.manage'), {hidden:true});
        await open('Desmarcar todas');
        await count(2);
        assert(await page.$eval(option('assets.manage'), el => el.checked));
        assert(await page.$eval(option('certificates.draft'), el => el.checked));
        await open('Selecionar todas');
        await count(4);
        assert(await page.$eval(option('asset_custody.record'), el => el.checked && el.offsetWidth > 0));
        const groups = await page.$$eval(heading, buttons => buttons.map(button => {
            const panel = document.getElementById(button.getAttribute('aria-controls'));
            return {
                name: button.querySelector('span').textContent.trim(),
                count: panel.querySelectorAll('input:checked').length,
                total: panel.querySelectorAll('input[type=checkbox]').length,
                badge: button.querySelector('.send-permission-count').textContent.trim(),
            };
        }));
        for (const group of groups) {
            assert.equal(group.badge, group.count + ' de ' + group.total, group.name);
        }
        assert.deepEqual(groups.filter(group => group.count).map(group => [group.name, group.count]),
            [['Recebimento e execução', 2], ['Certificados', 1], ['Cadastros', 1]]);
        assert(await page.$eval(drawer, el => el.scrollWidth <= el.clientWidth + 1));
        await capture('perfil');
        await page.keyboard.press('Escape');
        await page.waitForSelector(discard, {visible:true});
        await page.keyboard.press('Escape');
        await page.waitForSelector(discard, {hidden:true});
        await count(4);
        await page.locator(drawer+' button[type="submit"]').click();
        await page.waitForSelector(drawer, {hidden:true});
        await page.waitForFunction(text => document.body.innerText.includes(text), {}, name);
        await page.locator('tr.fi-ta-row .fi-dropdown-trigger button').click();
        await open('Editar perfil');
        await page.waitForSelector(drawer, {visible:true});
        await count(4);
        await filter('evidencias, prazos, divergencias');
        await page.waitForSelector(option('executions.record'), {visible:true});
        assert(await page.$eval(option('executions.record'), el => el.checked));
        await open('Desmarcar visíveis');
        await count(3);
        assert(await page.$eval(option('asset_custody.record'), el => el.checked));
        await page.keyboard.press('Escape');
        await page.waitForSelector(discard, {visible:true});
        await page.locator(discard + ' .fi-color-danger.fi-btn').click();
        await page.waitForSelector(drawer, {hidden:true});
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
