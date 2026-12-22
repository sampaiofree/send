const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const puppeteer = require('puppeteer');

// Rendered by the authenticated Laravel test. Serve only the fixture and
// installed frontend assets to Chromium, without a development server.
const origin = 'http://localhost';
const fixtureUrl = origin + '/form';
const modal = '#discard-changes.fi-modal-open';
const contentTypes = {
    '.js': 'text/javascript',
    '.css': 'text/css',
    '.woff2': 'font/woff2',
};

async function testViewport(browser, width, form, html) {
    const input = {
        request: 'input[id$=".quantity"]',
        newCase: 'textarea[id="form.notes"]',
        proposal: 'textarea[id="form.technical_scope"]',
        visit: 'textarea',
        preview: 'input[id="form.title"]',
    }[form] ?? 'input[id="form.legal_name"]';
    const cancelButton = form === 'visit' || form === 'preview' ? 'form a.fi-btn' : '[data-cancel-form]';
    const page = await browser.newPage();
    const dialogs = [];
    const errors = [];
    try {
        await page.setViewport({ width, height: 844 });
        page.setDefaultTimeout(6000);
        page.on('dialog', async dialog => {
            dialogs.push(dialog.type());
            await dialog.dismiss();
        });
        page.on('pageerror', error => errors.push(error.message));

        await page.setRequestInterception(true);
        page.on('request', request => {
            const url = new URL(request.url());
            if (url.protocol === 'data:') return request.continue();
            if (url.origin !== origin) return request.abort();
            if (request.isNavigationRequest()) {
                return request.respond({
                    contentType: 'text/html',
                    body: url.href === fixtureUrl ? html : 'Página de destino',
                });
            }

            const asset = /\/livewire\.min\.js$/.test(url.pathname)
                ? 'vendor/livewire/livewire/dist/livewire.min.js'
                : path.join('public', url.pathname);
            const type = contentTypes[path.extname(asset)];
            if (!type || !fs.existsSync(asset)) return request.abort();

            return request.respond({ contentType: type, body: fs.readFileSync(asset) });
        });

        await page.goto(origin + '/previous');
        await Promise.all([
            page.waitForNavigation(),
            page.evaluate(url => location.href = url, fixtureUrl),
        ]);
        if (form === 'summary') {
            const table = '.send-request-summary';
            await page.waitForSelector(table, { visible: true });
            assert.equal(await page.$eval(table + ' td[data-label="Tipo de equipamento"]', el => el.innerText), 'Manômetro digital');
            const text = await page.$eval(table, el => el.innerText);
            assert.match(text, /MED-01/);
            assert.match(text, /R\$ 260,00/);
            assert.doesNotMatch(text, /Detalhes/);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
            assert.deepEqual(errors, []);
            return;
        }
        if (form === 'pricing' || form === 'request') {
            assert.ok(await page.$('.send-details'));
            const modes = await page.$$eval('select[id$=".default_mode"] option', options =>
                options.filter(option => option.value).map(option => [option.value, option.text.trim()]));
            assert.deepEqual(modes, form === 'request'
                ? [['laboratory', 'Laboratório (dentro da SEND)'], ['field', 'Campo (fora da SEND)']]
                : [['laboratory', 'Laboratório'], ['field', 'Campo']]);
            const actions = '[id="content.form-actions"]';
            await page.waitForSelector(actions, { visible: true });
            await page.$eval(actions, el => el.scrollIntoView({ block: 'end' }));
            if (width < 768) {
                assert.equal(await page.$eval(actions, el => getComputedStyle(el.closest('.fi-sc')).position !== 'sticky'), true);
                assert.equal(await page.$eval(actions, el => el.querySelector('button').offsetWidth === el.querySelector('.fi-ac').clientWidth), true);
            }
            const buttons = await page.$$eval(actions + ' button', els => els.map(el => [el.innerText.trim(), el.getAttribute('wire:click'), el.className]));
            assert.deepEqual(buttons.map(([label]) => label), ['Salvar e gerar proposta', 'Encaminhar ao comercial', 'Salvar rascunho', 'Cancelar']);
            assert.equal(buttons[0][1], 'saveAndGenerate');
            assert.match(buttons[0][2], /fi-color-primary/);
            assert.equal(buttons[1][1], 'saveAndSubmit');
        }
        if (form === 'pricing') {
            await page.waitForSelector('.send-cell[data-column=line_total]', { visible: true });
            if (width >= 1280) {
                const centers = await page.$$eval('.send-cell', cells => cells.map(cell => {
                    const rect = cell.getBoundingClientRect();
                    return rect.top + rect.height / 2;
                }));
                assert.ok(Math.max(...centers) - Math.min(...centers) < 2);
                assert.equal(await page.$eval('.send-item', row => row.scrollWidth <= row.clientWidth), true);
            }
            const columns = await page.$$eval('.send-cell', cells => cells.map(e => e.dataset.column));
            assert.deepEqual(columns, ['quantity', 'negotiated_price', 'line_total']);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
            assert.equal(await page.$eval('.send-cell[data-column=line_total]', el => el.innerText.includes('R$ 260,00')), true);
            const fields = '.send-item-fields';
            await page.waitForSelector(fields + ' button[id$=".asset_type_id"]', { visible: true });
            assert.match(await page.$eval(fields + ' button[id$=".asset_type_id"]', el => el.innerText), /Manômetro digital/);
            assert.equal(await page.$eval(fields + ' input[id$=".tag"]', el => el.value), 'MED-01');
            assert.equal(await page.$eval(fields + ' textarea[id$=".description"]', el => el.value), 'Conferir pressão');
            for (const name of ['asset_id', 'asset_type_id', 'service_id']) {
                const selector = fields + ' button[id$=".' + name + '"]';
                await page.waitForSelector(selector, { visible: true });
                assert.equal(await page.$eval(selector, button => button.disabled), false);
            }
            await page.waitForSelector('.send-mode select[id$=".planned_mode"]', { visible: true });
            await page.type(fields + ' input[id$=".tag"]', '-B');
            assert.equal(await page.$eval(fields + ' input[id$=".tag"]', el => el.value), 'MED-01-B');
            await page.focus('input[id$=".quantity"]');
            await page.keyboard.press('Tab');
            assert.match(await page.evaluate(() => document.activeElement.id), /\.negotiated_price$/);
            await page.keyboard.press('Tab');
            assert.ok(await page.evaluate(() => document.activeElement.matches('.send-details')));
            assert.deepEqual(errors, []);
            return;
        }
        if (form === 'newCase') {
            await page.waitForSelector('button[id="form.customer_id"]', { visible: true });
            await page.waitForFunction(() => window.Livewire?.all().some(component => component.$wire.savedDataHash));
            const fields = ['customer_contact_id', 'customer_location_id', 'default_mode', 'notes'];
            assert.equal(await page.$('[id="form.desired_date"]'), null);
            for (const key of fields) {
                assert.equal(await page.$eval(`[id="form.${key}"]`, field => field.offsetWidth), 0);
            }
            assert.equal(await page.$('.send-item-fields'), null);
            await page.evaluate(() => {
                const page = Livewire.all().find(component => component.$wire.$get('data')?.default_mode);
                page.$wire.$set('data.customer_id', 1, false);
            });
            for (const key of fields) {
                await page.waitForSelector(`[id="form.${key}"]`, { visible: true });
            }
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
        }
        if (form === 'request') {
            await page.waitForSelector('button[id="form.customer_id"]', { visible: true });
            await page.waitForFunction(() => window.Livewire?.all().some(component => component.$wire.savedDataHash));
            const line = input;
            assert.equal(await page.$eval(line, field => field.offsetWidth), 0);

            // A static fixture has no Livewire endpoint. Model the return of a child registration locally.
            await page.evaluate(() => {
                const page = Livewire.all().find(component => component.$wire.$get('data.items'));
                page.$wire.$set('data.customer_id', 1, false);
            });
            await page.waitForSelector(line, { visible: true });

            assert.equal(await page.$eval('.send-items-count', el => el.textContent.trim()), '1 item');
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
            const description = '.send-item-fields textarea[id$=".description"]';
            await page.waitForSelector(description, { visible: true });
            await page.type(description, 'Calibrar');
            // No Livewire endpoint in this fixture. Dispatch the same event as openItemDetails.
            const id = await page.$eval('[id^="details-"]', el => el.id);
            await page.evaluate(id => window.dispatchEvent(new CustomEvent('open-modal', { detail: { id } })), id);
            const instructions = '.send-optional:has(textarea[id$=".calibration_points"])';
            await page.waitForSelector(instructions, { visible: true });
            await page.waitForFunction(selector => !document.querySelector(selector).closest('[data-send-waiting]'), {}, instructions);
            const toggle = instructions + ' .fi-section-collapse-btn';
            await page.focus(toggle);
            await page.keyboard.press('Enter');
            await page.waitForSelector('textarea[id$=".calibration_points"]', { visible: true });
            await page.evaluate(id => window.dispatchEvent(new CustomEvent('close-modal', { detail: { id } })), id);
            await page.waitForSelector(instructions, { hidden: true });
            assert.equal(await page.$eval(description, field => field.value), 'Calibrar');
        }
        if (form === 'proposal') {
            const scope = '.fi-section:has(' + input + ') > .fi-section-header .fi-section-collapse-btn';
            await page.waitForSelector(scope, { visible: true });
            assert.equal(await page.$eval(scope, button => button.getAttribute('aria-expanded')), 'false');
            await page.focus(scope);
            await page.keyboard.press('Enter');
        }
        await page.waitForSelector(input, { visible: true });
        await page.waitForFunction(() => window.Livewire?.all().some(component => component.$wire.savedDataHash));
        if (form === 'proposal') {
            const supplier = 'textarea[id="form.supplier_responsibilities"]';
            const toggle = '.fi-section:has(' + supplier + ') > .fi-section-header .fi-section-collapse-btn';
            await page.waitForSelector(toggle, { visible: true });
            assert.equal(await page.$eval(toggle, button => button.getAttribute('aria-expanded')), 'false');
            await page.focus(toggle);
            await page.keyboard.press('Enter');
            await page.waitForSelector(supplier, { visible: true });
            await page.keyboard.press('Enter');
            await page.waitForSelector(supplier, { hidden: true });
            // The static fixture has no backend. Simulate Filament reporting an error in this section.
            await page.$eval(supplier, field => {
                field.setAttribute('data-validation-error', '');
                window.dispatchEvent(new CustomEvent('form-validation-error', { detail: {} }));
            });
            await page.waitForSelector(supplier, { visible: true });
        }
        await page.type(input, form === 'request' ? '2' : ' alterado');
        const editedValue = await page.$eval(input, field => field.value);
        await page.waitForFunction(selector => {
            const button = document.querySelector(selector);
            return button && !button.classList.contains('fi-disabled') && !button.hasAttribute('aria-disabled');
        }, {}, cancelButton);

        await page.click(cancelButton);
        await page.waitForSelector(modal + ' .fi-modal-window', { visible: true });
        await page.keyboard.press('Escape');
        await page.waitForSelector('#discard-changes .fi-modal-window', { hidden: true });
        assert.equal(await page.$eval(input, field => field.value), editedValue);
        assert.deepEqual(dialogs, []);

        // Real tab reload still needs the browser's protection after Escape.
        const browserWarning = new Promise(resolve => page.once('dialog', dialog => resolve(dialog.type())));
        await page.evaluate(() => location.reload());
        assert.equal(await browserWarning, 'beforeunload');
        await page.waitForFunction(() => document.visibilityState === 'visible');
        dialogs.length = 0;

        await page.click(cancelButton);
        await page.waitForSelector(modal + ' .fi-modal-window', { visible: true });

        // Simulate navigation taking longer than the previous 1000 ms reset.
        // This test used to fail by showing a second, native confirmation.
        if (form === 'preview' || form === 'visit') {
            await page.$eval(cancelButton, link => {
                link.addEventListener('click', event => {
                    event.preventDefault();
                    setTimeout(() => location.assign(link.href), 1600);
                }, { once: true });
            });
        } else {
            await page.evaluate(() => {
                const back = history.back.bind(history);
                history.back = () => setTimeout(back, 1600);
            });
        }

        await Promise.all([
            page.waitForNavigation(),
            page.click(modal + ' .fi-color-danger.fi-btn'),
        ]);
        assert.notEqual(page.url(), fixtureUrl);
        assert.deepEqual(dialogs, []);
        assert.deepEqual(errors, []);
        if (form === 'customer') assert.equal(page.url(), origin + '/previous');
        console.log(`Descarte sem aviso duplicado em ${form}, ${width}px.`);
    } catch (error) {
        console.error({ form, width, url: page.url(), dialogs, errors });
        throw error;
    } finally {
        await page.close();
    }
}

(async () => {
    let html = '';
    process.stdin.setEncoding('utf8');
    for await (const chunk of process.stdin) html += chunk;

    const browser = await puppeteer.launch({ headless: true });
    try {
        for (const [form, fixture] of Object.entries(JSON.parse(html))) {
            for (const width of form === 'pricing' ? [1440, 1366, 1280, 820, 390] : [1440, 390]) {
                await testViewport(browser, width, form, fixture);
            }
        }
    } finally {
        await browser.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
