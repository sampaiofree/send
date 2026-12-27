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
    const fixture = 'http://localhost/company';
    const html = JSON.parse((await lines.next()).value);
    const lookups = [];
    let responses = Promise.resolve();
    await page.setRequestInterception(true);
    page.on('request', request => {
        const url = new URL(request.url());
        if (url.protocol === 'data:') return request.continue();
        if (url.origin !== 'http://localhost') return request.abort();
        if (url.pathname.endsWith('/postal-code/company')) {
            const payload = JSON.parse(request.postData());
            lookups.push(payload);
            if (payload.postal_code === '99999999') return request.respond({ status: 503, body: '[]' });
            if (payload.postal_code === '00000001') {
                return request.respond({
                    contentType: 'application/json',
                    body: JSON.stringify({ country: 'Brasil', state: 'BA', city: 'Salvador' }),
                });
            }
            return request.respond({
                contentType: 'application/json',
                body: JSON.stringify({ country: 'Brasil', state: 'MG', city: 'Viçosa', district: 'Centro', street: 'Rua de Exemplo' }),
            });
        }
        if (request.method() === 'POST' || url.pathname === '/reload') {
            responses = responses.then(async () => {
                const reload = url.pathname === '/reload';
                console.log(reload ? JSON.stringify('reload') : request.postData());
                const body = (await lines.next()).value;
                await request.respond(reload ? { contentType: 'text/html', body: JSON.parse(body) }
                    : { contentType: 'application/json', body });
            });
            return;
        }
        if (request.isNavigationRequest()) {
            return request.respond({ contentType: 'text/html', body: url.href === fixture ? html : 'OK' });
        }
        const asset = /\/livewire\.min\.js$/.test(url.pathname)
            ? 'vendor/livewire/livewire/dist/livewire.min.js' : path.join('public', url.pathname);
        const contentType = { '.js': 'text/javascript', '.css': 'text/css', '.woff2': 'font/woff2' }[path.extname(asset)];
        if (!contentType || !fs.existsSync(asset)) return request.abort();
        return request.respond({ contentType, body: fs.readFileSync(asset) });
    });

    const field = key => 'input[id="form.' + key + '"]';
    const select = key => 'button[id="form.address.' + key + '"]';
    const choose = async (key, query, label, keyboard = false) => {
        if (keyboard) {
            await page.focus(select(key));
            await page.keyboard.press('Enter');
        } else {
            await page.locator(select(key)).click();
        }
        const search = '.fi-select-input-search-ctn input:focus';
        await page.waitForSelector(search, { visible: true });
        await page.keyboard.type(query);
        const option = await page.waitForFunction(text => [...document.querySelectorAll('.fi-select-input-option')]
            .find(el => el.offsetWidth && el.innerText.trim() === text), {}, label);
        const update = key === 'city' ? null : page.waitForResponse(r => r.request().method() === 'POST');
        if (keyboard) {
            await page.waitForFunction(() => [...document.querySelectorAll('.fi-select-input-option')]
                .filter(el => el.offsetWidth).length === 1);
            await page.keyboard.press('Enter');
        } else {
            await option.asElement().click();
        }
        if (update) await update;
        await page.waitForFunction((selector, text) => document.querySelector(selector)?.innerText.includes(text), {}, select(key), label);
    };
    const expect = async (key, value) => assert.equal(await page.$eval(field(key), el => el.value), value, key);
    const status = text => page.waitForFunction(text => document.querySelector('[data-postal-status]')?.innerText.includes(text), {}, text);
    const fill = async (key, value, paste = false) => {
        await page.$eval(field(key), el => { el.focus(); el.select(); });
        if (paste) await page.keyboard.sendCharacter(value);
        else await page.keyboard.type(value);
    };
    const save = () => page.click('form[wire\\:submit="save"] button[type="submit"]');
    const cancel = () => Promise.all([page.waitForNavigation(), page.click('form a.fi-btn')]);
    const load = async url => {
        await page.goto(url);
        await page.waitForFunction(() => window.Livewire?.all().some(c => c.$wire.savedDataHash));
    };
    try {
        await load(fixture);
        await expect('tax_id', '12.345.678/0001-95');
        await expect('phone', '(11) 3333-4444');
        await expect('address.postal_code', '01001-000');
        await cancel(); // Initial formatting must not mark the form dirty.
        await load(fixture);
        await fill('tax_id', '00abc123test90');
        await expect('tax_id', '00.ABC.123/TEST-90');
        await page.keyboard.press('Tab');
        // Filament includes the field hint in the tab order.
        if (!await page.$(field('state_registration') + ':focus')) await page.keyboard.press('Tab');
        assert.equal(await page.evaluate(() => document.activeElement.id), 'form.state_registration');
        await fill('state_registration', '001234567890');
        await expect('state_registration', '001.234.567.890');
        await fill('state_registration', 'p011004243002');
        await expect('state_registration', 'P-01100424.3/002');
        await choose('city', 'Sao Jose dos Campos', 'São José dos Campos', true);
        await choose('state', 'BA', 'Bahia (BA)');
        await page.waitForFunction(selector => !document.querySelector(selector)?.innerText.includes('São José dos Campos'), {}, select('city'));
        await choose('city', 'Salvador', 'Salvador');
        await fill('state_registration', '001234567');
        await expect('state_registration', '0012345-67');
        await page.keyboard.press('Backspace');
        await expect('state_registration', '001234-56');
        await choose('state', 'Minas Gerais', 'Minas Gerais (MG)');
        await fill('state_registration', '0012345678984');
        await expect('state_registration', '001.234.567/8984');
        await fill('phone', '11x912345678');
        await expect('phone', '(11) 91234-5678');
        await page.keyboard.press('Backspace');
        await expect('phone', '(11) 9123-4567');
        await fill('phone', '+55 (11) 91234-5678', true);
        await expect('phone', '(11) 91234-5678');
        await choose('country', 'Portugal', 'Portugal');
        await page.waitForSelector(field('address.state'), { visible: true });
        await fill('address.state', 'Lisboa');
        await fill('address.city', 'Lisboa');
        await fill('phone', '+351 912 345 678');
        await page.keyboard.type('x');
        await expect('phone', '+351 912 345 678');
        await fill('address.postal_code', '1000-123');
        await expect('address.postal_code', '1000-123');
        await fill('address.postal_code', '00000123', true);
        await new Promise(resolve => setTimeout(resolve, 400));
        assert.deepEqual(lookups, []);
        await choose('country', 'Brasil', 'Brasil');
        await page.waitForSelector(select('state'), { visible: true });
        await page.waitForFunction(selector => document.querySelector(selector)?.disabled, {}, select('city'));
        await fill('address.postal_code', '99999999', true);
        await status('indisponível');
        await fill('address.postal_code', '00000001', true);
        await status('Endereço parcial');
        await page.waitForFunction(selector => document.querySelector(selector)?.innerText.includes('Salvador'), {}, select('city'));
        await fill('address.postal_code', '01234567');
        await page.waitForFunction(selector => document.querySelector(selector)?.innerText.includes('Viçosa'), {}, select('city'));
        assert.deepEqual(lookups, [{ postal_code: '99999999' }, { postal_code: '00000001' }, { postal_code: '01234567' }]);
        await expect('address.street', 'Rua de Exemplo');
        await expect('address.district', 'Centro');
        await fill('address.street', 'Rua corrigida');
        await fill('phone', '559123456789');
        await expect('phone', '(55) 91234-5678');
        await fill('phone', '11912345678');
        await fill('email', 'contato@empresa.example');
        await fill('website', 'empresa.example');
        await fill('legal_name', '   Laboratório  Horizonte', true);
        await fill('trade_name', '  Marca  Exemplo', true);
        await fill('address.postal_code', '012345678', true);
        await expect('address.postal_code', '012345678');
        await save();
        await page.waitForSelector('[data-validation-error]', { visible: true });
        assert.ok(await page.$eval(field('address.postal_code'), el =>
            !!el.closest('[data-field-wrapper]').querySelector('[data-validation-error]')));
        await expect('legal_name', '   Laboratório  Horizonte');
        await expect('trade_name', '  Marca  Exemplo');
        await expect('phone', '(11) 91234-5678');
        await expect('tax_id', '00.ABC.123/TEST-90');
        await fill('address.postal_code', '01234-567', true);
        await status('Mantivemos');
        await expect('address.street', 'Rua corrigida');
        await save();
        await page.waitForFunction(() => document.body.innerText.includes('Configurações salvas'));
        await expect('legal_name', 'Laboratório  Horizonte');
        await expect('trade_name', 'Marca  Exemplo');
        await fill('address.postal_code', '00000001', true);
        await status('CEP de Salvador/BA');
        assert.match(await page.$eval(select('city'), el => el.innerText), /Viçosa/);
        assert.match(await page.$eval(select('state'), el => el.innerText), /Minas Gerais/);
        await expect('address.street', 'Rua corrigida');
        await fill('address.postal_code', '01234-567', true);
        await cancel(); // Restoring the saved CEP must allow leaving with the normalized names.
        await load('http://localhost/reload');
        await expect('legal_name', 'Laboratório  Horizonte');
        await expect('trade_name', 'Marca  Exemplo');
        await expect('address.postal_code', '01234-567');
        await expect('address.street', 'Rua corrigida');
        await expect('phone', '(11) 91234-5678');
        await expect('tax_id', '00.ABC.123/TEST-90');
        await expect('state_registration', '001.234.567/8984');
        assert.match(await page.$eval(select('city'), el => el.innerText), /Viçosa/);
        assert.match(await page.$eval(select('state'), el => el.innerText), /Minas Gerais/);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
        if (process.env.SEND_MASK_SCREENSHOTS) {
            await page.evaluate(() => document.fonts.ready);
            await page.setViewport({ width, height: await page.evaluate(() => document.documentElement.scrollHeight) });
            await (await page.$('form[wire\\:submit="save"]')).screenshot({
                path: path.join(process.env.SEND_MASK_SCREENSHOTS, 'endereco-' + width + '.png'),
            });
        }
        assert.deepEqual(errors, []);
    } catch (error) {
        console.error(await page.$$eval('button[id^="form.address."]', items => items.map(el => [el.id, el.innerText, el.disabled])));
        console.error(errors, await page.$$eval('[data-validation-error]', items => items.map(el => el.innerText)));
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
