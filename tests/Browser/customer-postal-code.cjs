const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const puppeteer = require('puppeteer');
const lines = require('node:readline').createInterface({ input: process.stdin })[Symbol.asyncIterator]();

(async () => {
    const browser = await puppeteer.launch({ headless: true });
    const page = await browser.newPage();
    const errors = [];
    const requests = [];
    try {
        page.setDefaultTimeout(6000);
        page.on('pageerror', error => errors.push(error.message));
        page.on('dialog', async dialog => { errors.push(dialog.type()); await dialog.dismiss(); });
        await page.setViewport({ width: Number(process.argv[2]), height: 1024 });
        const html = JSON.parse((await lines.next()).value);
        let responses = Promise.resolve();
        let delayed;
        await page.setRequestInterception(true);
        page.on('request', request => {
            const url = new URL(request.url());
            if (url.protocol === 'data:') return request.continue();
            if (url.origin !== 'http://localhost') return request.abort();
            if (request.method() === 'POST') {
                const payload = JSON.parse(request.postData());
                if (url.pathname.endsWith('/postal-code/customers')) {
                    assert.ok(request.headers()['x-csrf-token']);
                    assert.deepEqual(Object.keys(payload), ['postal_code']);
                    requests.push(payload.postal_code);
                    if (payload.postal_code === '12345678') {
                        delayed = request;
                        return;
                    }
                }
                responses = responses.then(async () => {
                    console.log(JSON.stringify([url.pathname, payload]));
                    const [status, data] = JSON.parse((await lines.next()).value);
                    await request.respond({status, contentType: 'application/json', body: JSON.stringify(data)});
                });
                return;
            }
            if (request.isNavigationRequest() && (url.pathname === '/edit' || url.pathname.includes('/customers/'))) {
                responses = responses.then(async () => {
                    console.log(JSON.stringify([url.pathname === '/edit' ? 'edit' : 'view', url.pathname + url.search]));
                    await request.respond({contentType: 'text/html', body: JSON.parse((await lines.next()).value)});
                });
                return;
            }
            if (request.isNavigationRequest()) return request.respond({contentType: 'text/html', body: url.pathname === '/customers' ? html : 'OK'});
            const asset = url.pathname.endsWith('/livewire.min.js')
                ? 'vendor/livewire/livewire/dist/livewire.min.js' : path.join('public', url.pathname);
            const contentType = {'.js':'text/javascript', '.css':'text/css', '.woff2':'font/woff2'}[path.extname(asset)];
            if (!contentType || !fs.existsSync(asset)) return request.abort();
            return request.respond({contentType, body: fs.readFileSync(asset)});
        });
        const click = async (label, index = 0) => {
            const button = await page.waitForFunction((text, index) => [...document.querySelectorAll('button')]
                .filter(el => el.offsetWidth && !el.disabled && el.innerText.trim() === text)[index], {}, label, index);
            await button.asElement().asLocator().click();
        };
        const field = key => 'input[id$=".' + key + '"]';
        const fill = async (key, value) => {
            await page.waitForSelector(field(key), {visible: true});
            await page.$eval(field(key), el => { el.focus(); el.select(); });
            await page.keyboard.sendCharacter(value);
        };
        const expand = async title => {
            const button = await page.waitForFunction(text => [...document.querySelectorAll('.fi-section-header')]
                .find(el => el.offsetWidth && el.innerText.includes(text))?.querySelector('.fi-section-collapse-btn'), {}, title);
            await button.asElement().focus();
            await page.keyboard.press('Enter');
        };
        const expect = (key, value) => page.waitForFunction((selector, value) =>
            document.querySelector(selector)?.value === value, {}, field(key), value);

        await page.goto('http://localhost/customers', {waitUntil: 'networkidle0'});
        await click('Novo cliente');
        await fill('legal_name', 'Cliente de teste');
        const changeType = async (type, placeholder) => {
            await page.$eval('input[type="radio"][value="' + type + '"]', input => input.click());
            await page.waitForFunction((selector, text) => document.querySelector(selector).placeholder === text, {}, field('tax_id'), placeholder);
        };
        await changeType('individual', '000.000.000-00');
        await fill('tax_id', '52998224725');
        await expect('tax_id', '529.982.247-25');
        await changeType('company', '00.000.000/0000-00');
        await page.$eval(field('tax_id'), el => { el.focus(); el.select(); });
        await page.keyboard.type('12x345678');
        await expect('tax_id', '12.345.678');
        await page.keyboard.type('000195');
        await expect('tax_id', '12.345.678/0001-95');
        await click('Adicionar telefone');
        const phones = 'input[data-registration-mask="number"]';
        await page.waitForSelector(phones, {visible: true});
        await page.type(phones, '11x912345678');
        await expect('number', '(11) 91234-5678');
        await page.keyboard.press('Backspace');
        await expect('number', '(11) 9123-4567');
        await fill('number', '+55 (11) 91234-5678');
        await expect('number', '(11) 91234-5678');
        await fill('email', 'nome@local');
        await click('Salvar cliente');
        await page.waitForFunction(selector => document.querySelector(selector)?.closest('[data-field-wrapper]')
            ?.querySelector('[data-validation-error]'), {}, field('email'));
        await expect('tax_id', '12.345.678/0001-95');
        await fill('email', 'cliente@example.test');
        await expand('Endereço principal');
        await fill('primary_address.number', '5');
        await fill('primary_address.complement', 'Bloco A');
        await fill('primary_address.postal_code', '01001-000');
        await expect('primary_address.street', 'Praça da Sé');
        if (process.env.SEND_POSTAL_SCREENSHOTS) {
            const section = await page.$('.send-optional:has(' + field('primary_address.postal_code') + ')');
            await section.evaluate(el => el.scrollIntoView({block: 'center', behavior: 'instant'}));
            await page.evaluate(() => document.fonts.ready);
            await page.screenshot({path: path.join(process.env.SEND_POSTAL_SCREENSHOTS, 'cep-' + process.argv[2] + '.png')});
        }
        await fill('primary_address.street', 'Rua corrigida');
        await expand('Unidades e instalações');
        await click('Adicionar unidade ou instalação');
        const postal = await page.waitForSelector(field('address.postal_code'), {visible: true});
        assert(await postal.evaluate(el => !el.required && !el.closest('.fi-section').querySelector('.fi-section-collapse-btn')));
        const toggle = 'button[aria-label="Mostrar tipos de instalação"]';
        const suggestion = '[role="listbox"][aria-label="Tipos de instalação"] [role="option"]';
        await page.waitForSelector(toggle + ' svg', {visible: true});
        await page.locator(toggle).click();
        await page.waitForSelector(suggestion, {visible: true});
        assert(await page.$$eval(suggestion, items => items.some(item => item.textContent === 'Embarcação')));
        await page.keyboard.press('Escape');
        await page.waitForSelector(suggestion, {hidden: true});
        assert(await page.$eval(field('type_name'), el => el === document.activeElement && el.getAttribute('aria-expanded') === 'false'));
        await fill('type_name', 'embarcacao');
        await page.keyboard.press('ArrowDown');
        await page.keyboard.press('Enter');
        await expect('type_name', 'Embarcação');
        await page.click(field('type_name'));
        await page.waitForSelector(suggestion, {visible: true});
        assert(await page.$$eval(suggestion, items => items.some(item => item.textContent === 'Filial')));
        await fill('type_name', 'Terminal portuário');
        await page.keyboard.press('Tab');
        await page.waitForSelector(suggestion, {hidden: true});
        await fill('name', 'Filial');
        await fill('address.country', 'Portugal');
        await fill('address.postal_code', '12345678');
        await new Promise(resolve => setTimeout(resolve, 650));
        assert.deepEqual(requests, ['01001000']);
        await fill('address.country', '');
        await fill('address.postal_code', '00000000');
        await page.waitForFunction(() => document.body.innerText.includes('CEP não encontrado'));
        const started = page.waitForRequest(r => r.url().endsWith('/postal-code/customers'));
        await fill('address.postal_code', '12345678');
        await started;
        await page.waitForFunction(() => document.body.innerText.includes('Consultando CEP'));
        await fill('address.postal_code', '01001000');
        await expect('address.postal_code', '01001-000');
        await expect('address.street', 'Praça da Sé');
        // Release the first response only after the replacement has populated the fields.
        await delayed.respond({contentType: 'application/json', body: JSON.stringify({
            state: 'RJ', city: 'Niterói', street: 'Rua antiga', country: 'Brasil',
        })});
        await fill('address.street', 'Rua local');
        await fill('address.postal_code', '29000000');
        await expect('address.city', 'Vitória');
        await expect('address.district', '');
        await expect('address.street', 'Rua local');
        await expect('primary_address.street', 'Rua corrigida');
        assert.deepEqual(requests, ['01001000', '00000000', '12345678', '01001000', '29000000']);
        await expect('type_name', 'Terminal portuário');
        await expand('Pessoas de contato');
        await click('Adicionar contato');
        const contactName = 'input[id*=".new_contacts."][id$=".name"]';
        await page.waitForSelector(contactName, {visible: true});
        await page.type(contactName, 'Ana de teste');
        await click('Adicionar telefone', 1);
        const contactPhone = phones + '[id*=".new_contacts."]';
        await page.waitForSelector(contactPhone, {visible: true});
        await page.type(contactPhone, '2133334444');
        assert.deepEqual(await page.$$eval(phones, els => els.map(el => el.value)), ['(11) 91234-5678', '(21) 3333-4444']);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await click('Salvar cliente');
        await page.waitForFunction(() => document.body.innerText.includes('Cliente cadastrado'));
        await page.goto('http://localhost/edit?aba=dados');
        await expect('tax_id', '12.345.678/0001-95');
        await expect('primary_address.postal_code', '01001-000');
        await expect('number', '(11) 91234-5678');
        assert(await page.evaluate(() => document.body.innerText.includes('Ana de teste') && document.body.innerText.includes('Filial')));
        await fill('tax_id', '12345678000199');
        await click('Salvar alterações');
        await page.waitForFunction(selector => document.querySelector(selector)?.closest('[data-field-wrapper]')
            ?.querySelector('[data-validation-error]'), {}, field('tax_id'));
        await expect('number', '(11) 91234-5678');
        await fill('tax_id', '12345678000195');
        await fill('number', '1133334444');
        await expect('number', '(11) 3333-4444');
        await Promise.all([page.waitForNavigation(), click('Salvar alterações')]);
        assert.equal(new URL(page.url()).searchParams.get('aba'), 'dados');

        const profile = page.url();
        const drawer = '.fi-modal-open.fi-modal-slide-over .send-registration';
        const confirm = '.fi-modal-open:not(.fi-modal-slide-over) .fi-modal-window';
        const openEditor = async () => {
            const trigger = await page.waitForFunction(() => [...document.querySelectorAll('button')]
                .find(el => el.offsetWidth && el.innerText.trim() === 'Editar cadastro'));
            await trigger.asElement().focus();
            await page.keyboard.press('Enter');
            await page.waitForSelector(drawer, {visible: true});
            await expect('legal_name', 'Cliente de teste');
            assert.equal(page.url(), profile);
        };
        await openEditor();
        await expect('tax_id', '12.345.678/0001-95');
        await expect('number', '(11) 3333-4444');
        await expect('primary_address.postal_code', '01001-000');
        await page.waitForFunction(selector => {
            const modal = document.querySelector(selector);
            return Math.abs(modal.getBoundingClientRect().right - innerWidth) < 1 && modal.scrollWidth <= modal.clientWidth + 1;
        }, {}, drawer);
        for (const section of ['contatos', 'unidades']) {
            assert(await page.$(drawer + ' a[target="_blank"][href*="aba=' + section + '"]'));
        }
        if (process.env.CUSTOMER_CAPTURE_DIR) {
            await page.evaluate(() => document.fonts.ready);
            await page.waitForSelector('.fi-no-notification', {hidden: true});
            await page.screenshot({path: path.join(process.env.CUSTOMER_CAPTURE_DIR, 'painel-cliente-' + process.argv[2] + '.png')});
        }
        await click('Cancelar');
        await page.waitForSelector('.fi-modal-open', {hidden: true});
        await openEditor();
        await fill('legal_name', 'Alteração temporária');
        await click('Cancelar');
        await page.waitForSelector(confirm, {visible: true});
        await page.keyboard.press('Escape');
        await page.waitForSelector(confirm, {hidden: true});
        await expect('legal_name', 'Alteração temporária');
        await click('Cancelar');
        await click('Continuar editando');
        await page.waitForSelector(confirm, {hidden: true});
        await expect('legal_name', 'Alteração temporária');
        await click('Cancelar');
        await click('Descartar alterações');
        await page.waitForSelector('.fi-modal-open', {hidden: true});

        await openEditor();
        await fill('legal_name', 'Oficina Horizonte');
        await fill('email', 'invalido@local');
        await click('Salvar cliente');
        await page.waitForSelector(drawer + ' [data-validation-error]', {visible: true});
        await expect('legal_name', 'Oficina Horizonte');
        await fill('email', 'cliente@example.test');
        await Promise.all([page.waitForNavigation(), click('Salvar cliente')]);
        assert.equal(page.url(), profile);
        assert.equal(await page.$('.fi-modal-open'), null);
        for (const section of ['main', '.customer-areas']) {
            assert.match(await page.$eval(section, el => el.textContent), /Oficina Horizonte/);
        }
        assert.deepEqual(errors, []);
    } catch (error) {
        console.error(errors, requests, await page.evaluate(() => document.body.innerText.slice(-1300)));
        throw error;
    } finally {
        await browser.close();
        process.stdin.destroy();
    }
})().catch(error => { console.error(error); process.exit(1); });
