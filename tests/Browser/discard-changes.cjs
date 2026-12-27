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
        proposalDefaults: 'textarea[id="form.technical_scope"]',
        proposal: 'textarea[id="form.technical_scope"]',
        visit: 'textarea',
    }[form] ?? 'input[id="form.legal_name"]';
    const cancelLink = ['customerEdit', 'visit', 'proposalDefaults', 'company'].includes(form);
    const cancelButton = cancelLink ? 'form a.fi-btn' : '[data-cancel-form]';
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
            if (form === 'customerEdit' && request.method() === 'POST') {
                // Static fixture with no queued notifications.
                const {components} = JSON.parse(request.postData());
                const results = components.map(({snapshot, calls}) => {
                    assert.deepEqual(calls.map(call => call.method), ['pullNotifications']);
                    return {snapshot, effects: {returns: [null]}};
                });
                return request.respond({contentType: 'application/json', body: JSON.stringify({components: results})});
            }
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
            assert.match(text, /Conferir pressão/);
            assert.match(text, /R\$ 260,00/);
            assert.doesNotMatch(text, /Detalhes/);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
            assert.deepEqual(errors, []);
            return;
        }
        if (form === 'request' || form === 'newCase') {
            const modes = await page.$$eval('.send-request-mode button', buttons => buttons.map(button => [
                button.id, button.textContent.trim().replace(/\s+/g, ' '), button.getAttribute('aria-pressed'),
            ]));
            assert.deepEqual(modes, [
                ['form.default_mode-field', 'Externo Nas instalações do cliente', 'false'],
                ['form.default_mode-laboratory', 'Laboratório Nas instalações permanentes', 'true'],
            ]);
        }
        if (form === 'pricing' || form === 'request') {
            assert.ok(await page.$('.send-details'));
            if (form === 'pricing') {
                const modes = await page.$$eval('select[id$=".default_mode"] option', options =>
                    options.filter(option => option.value).map(option => [option.value, option.text.trim()]));
                assert.deepEqual(modes, [['laboratory', 'Laboratório'], ['field', 'Externo']]);
            }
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
            assert.equal(await page.$(fields + ' input[id$=".tag"]'), null);
            assert.equal(await page.$eval(fields + ' textarea[id$=".description"]', el => el.value), 'Conferir pressão');
            for (const name of ['asset_id', 'asset_type_id', 'service_id']) {
                const selector = fields + ' button[id$=".' + name + '"]';
                await page.waitForSelector(selector, { visible: true });
                assert.equal(await page.$eval(selector, button => button.disabled), false);
            }
            await page.waitForSelector('.send-mode select[id$=".planned_mode"]', { visible: true });
            const description = fields + ' textarea[id$=".description"]';
            await page.focus(description);
            await page.keyboard.press('End');
            await page.keyboard.type(' no local');
            assert.equal(await page.$eval(description, el => el.value), 'Conferir pressão no local');
            await page.focus('input[id$=".quantity"]');
            await page.keyboard.press('Tab');
            assert.match(await page.evaluate(() => document.activeElement.id), /\.negotiated_price$/);
            await page.keyboard.press('Tab');
            assert.ok(await page.evaluate(() => document.activeElement.matches('[data-item-actions]')));
            await page.keyboard.press('Enter');
            await page.waitForSelector('[data-edit-item]', {visible: true});
            assert.deepEqual(await page.$$eval('.fi-dropdown-panel [role="menuitem"]', items =>
                items.filter(el => el.offsetWidth).map(el => el.innerText.trim())), ['Editar', 'Excluir']);
            await page.keyboard.press('Escape');
            await page.waitForSelector('[data-edit-item]', {hidden: true});
            assert.ok(await page.evaluate(() => document.activeElement.matches('[data-item-actions]')));
            assert.deepEqual(errors, []);
            return;
        }
        if (form === 'newCase') {
            await page.waitForSelector('button[id="form.customer_id"]', { visible: true });
            await page.waitForFunction(() => window.Livewire?.all().some(component => component.$wire.savedDataHash));
            const fields = ['customer_contact_id', 'customer_location_id', 'default_mode-field', 'default_mode-laboratory', 'notes'];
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
        await page.waitForSelector(input, { visible: true });
        await page.waitForFunction(() => window.Livewire?.all().some(component => component.$wire.savedDataHash));
        if (form === 'customerEdit') {
            assert(await page.$('.customer-areas .fi-active a[href*="aba=dados"]'));
            assert(await page.$('.customer-areas a[href*="aba=contatos"]'));
            assert(await page.$('form a[href*="aba=contatos"]'));
            assert(await page.evaluate(() => document.body.innerText.includes('Ana Fictícia')));
            await page.waitForFunction(() => document.querySelector('input[id$=".tax_id"]').value === '12.345.678/0001-95');
            const phones = 'input[data-registration-mask="number"]';
            assert.deepEqual(await page.$$eval(phones, fields => fields.map(el => el.value)), ['(11) 91234-5678', '2025550123']);
            assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            if (process.env.CUSTOMER_CAPTURE_DIR) {
                await page.evaluate(() => document.fonts.ready);
                await page.setViewport({width, height: await page.evaluate(() => document.documentElement.scrollHeight)});
                await page.screenshot({path: path.join(process.env.CUSTOMER_CAPTURE_DIR, 'edicao-' + width + '.png')});
                await page.setViewport({width, height: 844});
            }
            assert(!await page.evaluate(() => document.body.innerText.includes('Não foi possível concluir')));
            if (width < 1024) {
                await page.locator('.fi-topbar-open-sidebar-btn').click();
                // Wait until the sidebar has taken its initial focus before choosing a link.
                await page.waitForFunction(() => {
                    const sidebar = document.querySelector('#fi-main-sidebar.fi-sidebar-open');
                    return sidebar && !sidebar.inert && sidebar.getBoundingClientRect().left >= 0 &&
                        !sidebar.querySelector('.fi-transition-enter') &&
                        getComputedStyle(sidebar.querySelector('.fi-sidebar-item-label')).opacity === '1';
                });
            }
            const contacts = '.customer-areas a[href*="aba=contatos"]';
            await page.waitForSelector(contacts, {visible: true});
            await page.focus(contacts);
            assert(await page.$eval(contacts, link => link === document.activeElement));
            await Promise.all([page.waitForNavigation(), page.keyboard.press('Enter')]);
            assert.equal(new URL(page.url()).searchParams.get('aba'), 'contatos');
            await page.goto(fixtureUrl);
            await page.waitForSelector(input, {visible: true});
        }
        if (form === 'company') {
            const address = '.fi-section:has(input[id$=".address.street"])';
            assert.equal(await page.$(address + ' .fi-section-collapse-btn'), null);
            for (const field of ['street', 'number', 'complement', 'district', 'city', 'state', 'postal_code', 'country']) {
                const tag = ['country', 'state', 'city'].includes(field) ? 'button' : 'input';
                await page.waitForSelector(`${tag}[id$=".address.${field}"]`, { visible: true });
            }
        }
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

        await page.click(form === 'customerEdit' ? 'form a[href*="aba=contatos"]' : cancelButton);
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
        if (cancelLink) {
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
        if (form === 'customerEdit') assert.equal(new URL(page.url()).searchParams.get('aba'), 'contatos');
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
