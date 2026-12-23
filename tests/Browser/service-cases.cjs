const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const puppeteer = require('puppeteer');

(async () => {
    const reader = require('node:readline').createInterface({input: process.stdin});
    const lines = reader[Symbol.asyncIterator]();
    const html = JSON.parse((await lines.next()).value);
    let responses = Promise.resolve();
    const stage = process.argv[2];
    const itemsTab = stage.startsWith('itens');
    const order = stage.startsWith('os-');
    const sheet = order || stage.startsWith('proposta');
    const operations = ['recebimento', 'certificados'].includes(stage);
    const output = process.env.CASE_CAPTURE_DIR || 'docs/evidencias/DEV-ATD/' + (operations ? 'operacao' : order ? 'os' : sheet ? 'abas-proposta' : 'proposta');
    fs.mkdirSync(output, {recursive: true});
    const browser = await puppeteer.launch({ headless: true });
    try {
        const sizes = [[1366,768],[820,1024],[390,844]];
        if (stage === 'proposta' || stage === 'os-liberada') sizes.push([1920,1080]);
        const selectedSizes = sizes.filter(([width]) =>
            !process.env.CASE_CAPTURE_WIDTH || width === Number(process.env.CASE_CAPTURE_WIDTH));
        assert(selectedSizes.length, 'Largura de captura inválida');
        for (const [width,height] of selectedSizes) {
            const page = await browser.newPage();
            page.setDefaultTimeout(8000);
            const nativeDialogs = [];
            page.on('dialog', async dialog => {
                nativeDialogs.push(dialog.type());
                await dialog.dismiss();
            });
            await page.setViewport({width,height});
            if (process.env.SEND_DARK_MODE === '1') {
                await page.evaluateOnNewDocument(() => localStorage.setItem('filament:theme:mode', 'dark'));
            }
            await page.setRequestInterception(true);
            page.on('request', request => {
                const url = new URL(request.url());
                if (url.protocol === 'data:') return request.continue();
                if (url.hostname !== 'localhost') return request.abort();
                if (request.method() === 'POST') {
                    responses = responses.then(async () => {
                        console.log(request.postData());
                        const body = (await lines.next()).value;
                        await request.respond({contentType: 'application/json', body});
                    });
                    return;
                }
                if (request.isNavigationRequest()) {
                    if (url.pathname === '/fixture') return request.respond({contentType:'text/html',body:html});
                    return setTimeout(() => request.respond({contentType:'text/html; charset=utf-8',body:'<p>Retorno à ficha</p>'}), 1200);
                }
                const file = /\/livewire\.min\.js$/.test(url.pathname) ? 'vendor/livewire/livewire/dist/livewire.min.js' : path.join('public',url.pathname);
                const contentType = {'.js':'text/javascript','.css':'text/css','.woff2':'font/woff2'}[path.extname(file)];
                if (!contentType || !fs.existsSync(file)) return request.abort();
                return request.respond({contentType,body:fs.readFileSync(file)});
            });
            await page.goto('https://localhost/fixture' + (itemsTab ? '?aba=itens' : ''), {waitUntil:'networkidle0'});
            await responses;
            assert(!await page.evaluate(() => document.body.innerText.includes('Não foi possível concluir')));
            const mobile = width < 1024;
            const areas = '#fi-main-sidebar .case-areas';
            const tab = areas + ' a[href*="aba=itens"]';
            const customerButton = label => page.locator('.case-customer-actions ' +
                (width < 640 ? '.fi-icon-btn' : '.fi-btn') + '[aria-label="' + label + '"]');
            async function openMenu() {
                if (mobile && !await page.$('#fi-main-sidebar.fi-sidebar-open')) {
                    await page.locator('.fi-topbar-open-sidebar-btn').click();
                }
                await page.waitForSelector('#fi-main-sidebar.fi-sidebar-open .case-areas', {visible:true});
                await page.waitForFunction(() => {
                    const panel = document.querySelector('#fi-main-sidebar');
                    return panel.getBoundingClientRect().left >= 0 &&
                        [...panel.querySelectorAll('.fi-sidebar-item-label, .fi-sidebar-group-btn')].every(
                            label => label.offsetWidth > 0 && getComputedStyle(label).opacity === '1'
                        );
                });
            }
            if (stage === 'itens-precos' || stage === 'proposta-precos') {
                const drawer = '#case-item-drawer.fi-modal-open';
                const classification = drawer+' select[id$=".classification_hint"]';
                const price = drawer+' input[id$=".unit_price"]';
                await page.locator('[aria-label="Editar item 01"]').click();
                await page.waitForSelector(classification, {visible:true});
                assert.equal(await page.$eval(classification, el => el.value), 'non_accredited');
                await page.waitForNetworkIdle();
                await page.select(classification, 'accredited');
                await page.waitForNetworkIdle();
                const usePrice = drawer+' button[id$=".price_resolution-automatic"]';
                await page.waitForSelector(usePrice, {visible:true});
                await page.waitForNetworkIdle();
                assert.equal(await page.$eval(price, el => el.value), '140,00');
                assert(await page.$eval(drawer, el => el.innerText.includes('Manter valor negociado')
                    && el.innerText.includes('250,00') && el.scrollWidth <= el.clientWidth));
                await page.$eval(price, el => el.scrollIntoView({block:'center'}));
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png'});
                await page.locator(usePrice).click();
                await page.waitForFunction(selector => document.querySelector(selector)?.value.replace(',', '.') === '250.00', {}, price);
                await page.waitForNetworkIdle();
                assert(await page.$eval(drawer, el => el.innerText.includes('Valor automático')));
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (stage === 'iniciar-proposta' || stage === 'os-pendente') {
                const heading = order ? 'Ordem de serviço ainda não criada' : 'Proposta ainda não criada';
                assert.equal(await page.$eval('.fi-empty-state-heading', el => el.innerText.trim()), heading);
                assert(await page.$eval('.fi-empty-state', el => el.getBoundingClientRect().bottom <= innerHeight));
                assert.equal(await page.$('.proposal-paper, .proposal-sheets, [data-sheet-zoom]'), null);
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                await page.evaluate(() => document.fonts.ready);
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png'});
                if (order) {
                    await page.close();
                    continue;
                }
                const button = '.case-advance-button button.fi-btn';
                assert.equal(await page.$eval(button, el => el.innerText.trim()), 'Iniciar proposta');
                assert.equal(await page.$('[data-proposal-editor], .case-proposal .fi-tabs'), null);
                if (width === sizes.at(-1)[0]) {
                    const [navigation] = await Promise.all([
                        page.waitForRequest(request => request.isNavigationRequest()),
                        page.locator(button).click(),
                    ]);
                    const destination = new URL(navigation.url());
                    assert.equal(destination.searchParams.get('aba'), 'proposta');
                    assert.equal(destination.searchParams.get('subaba'), 'informacoes');
                }
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (stage === 'itens-inclusao') {
                const drawer = '#case-item-drawer.fi-modal-open';
                await page.locator('::-p-text(Adicionar item)').click();
                await page.waitForSelector(drawer+' label[for$=".kind-none"]', {visible:true});
                await page.waitForNetworkIdle();
                assert.equal(await page.$(drawer+' textarea, '+drawer+' .fi-fo-select'), null);
                assert(!await page.$eval(drawer, el => el.innerText.includes('Classificação prevista')));
                assert(await page.$eval(drawer+' .fi-modal-footer .fi-color-primary', el => el.disabled));
                assert(await page.$eval(drawer, el => el.scrollWidth <= el.clientWidth));
                await page.screenshot({path:output+'/inicial-'+width+'.png'});
                await page.locator(drawer+' label[for$=".kind-type"]').click();
                await page.waitForSelector(drawer+' [wire\\:key*=".asset_type_id"]', {visible:true});
                await page.waitForNetworkIdle();
                assert.equal(await page.$$eval(drawer+' [wire\\:key*=".service_id"]', nodes => nodes.some(el => el.offsetWidth > 0)), false);
                await page.locator(drawer+' label[for$=".kind-none"]').click();
                await page.waitForSelector(drawer+' textarea[id$=".description"]', {visible:true});
                await page.waitForNetworkIdle();
                assert(await page.$eval(drawer, el => el.innerText.includes('Parecer técnico') && el.innerText.includes('Pontos de calibração') && !el.innerText.includes('TAG do equipamento')));
                assert(await page.$eval(drawer, el => el.innerText.includes('Classificação prevista · Não aplicável') && el.scrollWidth <= el.clientWidth));
                assert(await page.$eval(drawer+' .fi-modal-footer .fi-color-primary', el => !el.disabled));
                await page.screenshot({path:output+'/sem-equipamento-'+width+'.png'});
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (stage === 'itens-avanco') {
                const advance = '.case-advance-button button';
                const pending = '.case-advance-button[inert]';
                const quantity = '.case-items-table .ci-qty input';
                const errors = [];
                page.on('pageerror', error => errors.push(error.message));
                assert.equal(await page.$$eval('.case-advance', nodes => nodes.length), 1);
                assert.equal(await page.$eval(advance, el => el.innerText.trim()), 'Encaminhar ao comercial');
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                assert.equal(await page.$(pending), null);
                await page.evaluate(() => document.fonts.ready);
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png'});
                const changeQuantity = async (index, value) => {
                    const field = (await page.$$(quantity))[index];
                    await field.evaluate(el => { el.focus(); el.select(); });
                    await page.keyboard.type(value);
                    await page.keyboard.press('Tab');
                    await page.waitForNetworkIdle();
                };
                await changeQuantity(0, '3');
                await page.waitForSelector(pending);
                assert(await page.evaluate(() => document.body.innerText.includes('Salve ou descarte as alterações')));
                const box = await (await page.$(advance)).boundingBox();
                await page.mouse.click(box.x + box.width / 2, box.y + box.height / 2);
                await page.waitForNetworkIdle();
                assert.equal(await page.$('.fi-modal-open'), null);
                if (width === 390) {
                    await changeQuantity(1, '4');
                    await page.locator('[aria-label="Salvar item 01"]').click();
                    await page.waitForNetworkIdle();
                    assert(await page.$(pending));
                    assert.equal(await page.$$eval(quantity, rows => rows[1].value), '4');
                    await page.locator('[aria-label="Salvar item 02"]').click();
                    await page.waitForNetworkIdle();
                } else {
                    await changeQuantity(0, '1');
                }
                await page.waitForSelector(pending, {hidden:true});
                await page.focus(advance);
                await page.keyboard.press('Enter');
                await page.waitForSelector('.fi-modal-open .fi-modal-window', {visible:true});
                assert(await page.$eval('.fi-modal-open', el => el.innerText.includes('Encaminhar ao comercial?')));
                if (width === 390) {
                    await page.locator('.fi-modal-open .fi-modal-footer .fi-btn.fi-color-primary').click();
                    await page.waitForFunction(() => document.querySelector('.case-advance h2')?.innerText.trim() === 'Aguardando proposta');
                    assert.equal(await page.$eval('.case-advance button.fi-btn', el => el.innerText.trim()), 'Iniciar proposta');
                    await page.waitForNetworkIdle();
                    await page.waitForFunction(() => !document.body.innerText.includes('Item salvo'));
                    await page.screenshot({path:output+'/encaminhado-'+width+'.png'});
                } else {
                    await page.keyboard.press('Escape');
                    await page.waitForSelector('.fi-modal-open', {hidden:true});
                }
                assert.deepEqual(errors, []);
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (operations) {
                await page.waitForSelector('.fi-ta', {visible: true});
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                assert.equal(await page.$eval(areas + ' [aria-current="page"]', e => e.textContent.trim()),
                    stage === 'recebimento' ? 'Recebimentos e devoluções' : 'Certificados');
                assert.deepEqual(await page.$$eval(areas + ' a', links => links.map(a => a.textContent.trim()).slice(-5)),
                    ['Recebimentos e devoluções', 'Execução', 'Certificados', 'Documentos', 'Histórico']);
                assert(await page.evaluate(() => ['PAQ-01','PAQ-02'].every(tag => document.body.innerText.includes(tag))));
                await openMenu();
                await page.waitForNetworkIdle();
                await page.waitForFunction(selector => {
                    const label = document.querySelector(selector + ' [aria-current="page"] .fi-sidebar-item-label');
                    return label?.checkVisibility({checkOpacity:true, checkVisibilityCSS:true}) && label.offsetWidth > 0;
                }, {}, areas);
                await page.evaluate(async () => {
                    await document.fonts.ready;
                    await Promise.allSettled(document.getAnimations()
                        .filter(animation => Number.isFinite(animation.effect.getComputedTiming().endTime))
                        .map(animation => animation.finished));
                });
                if (mobile) {
                    if (stage === 'certificados') await page.screenshot({path:output+'/menu-'+width+'.png'});
                    await page.keyboard.press('Escape');
                    await page.waitForSelector('#fi-main-sidebar[inert]');
                    await page.waitForFunction(() => document.querySelector('#fi-main-sidebar').getBoundingClientRect().right <= 0);
                }
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png'});
                if (stage === 'recebimento') {
                    const button = await page.$('button::-p-text(Registrar recebimento)');
                    assert(button);
                    await button.focus();
                    await page.keyboard.press('Enter');
                    await page.waitForSelector('.fi-modal-open .fi-modal-window', {visible:true});
                    assert(!await page.evaluate(() => document.body.innerText.includes('Vincular recebimento a')));
                    await page.keyboard.press('Escape');
                    await page.waitForSelector('.fi-modal-open .fi-modal-window', {hidden:true});
                    await page.locator('tr.fi-ta-row .fi-dropdown-trigger button').click();
                    await page.locator('.fi-dropdown-panel ::-p-text(Registrar devolução)').click();
                    const notes = '.fi-modal-open textarea';
                    await page.waitForSelector(notes, {visible:true});
                    await page.type(notes, 'Devolução parcial');
                    await page.keyboard.press('Escape');
                    const discard = '.fi-modal-open .fi-modal-footer ::-p-text(Continuar editando)';
                    await page.locator(discard).click();
                    await page.waitForSelector(notes, {visible:true});
                    assert.equal(await page.$eval(notes, e => e.value), 'Devolução parcial');
                    await page.focus(notes);
                    await page.keyboard.press('Escape');
                    await page.locator('.fi-modal-open .fi-modal-footer ::-p-text(Descartar)').click();
                    await page.waitForSelector('.fi-modal-open .fi-modal-window', {hidden:true});
                }
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (stage.startsWith('fluxo-')) {
                assert.equal(await page.$$eval('.flow-step[aria-current="step"]', nodes => nodes.length), 1);
                assert.equal(await page.$eval(areas + ' [aria-current="page"]', e => e.textContent.trim()), 'Fluxo');
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                const cards = await page.$$eval('.flow-step', nodes => nodes.map(node => node.getBoundingClientRect().toJSON()));
                for (const [index, card] of cards.entries()) {
                    if (!index) continue;
                    const previous = cards[index - 1];
                    assert(card.y >= previous.bottom || card.x >= previous.right || previous.x >= card.right);
                    if (width === 390) assert(card.y >= previous.bottom);
                }
                if (!mobile) await openMenu();
                assert.equal(await page.$('.case-flow a[href="#etapa-atual"], .case-flow a[href*="aba=historico"]'), null);
                assert(await page.$(areas + ' a[href*="aba=historico"]'));
                assert(await page.$eval('.flow-head [data-advance-description]', e => e.innerText.trim().length > 0));
                await page.focus('.flow-head .fi-btn');
                if (stage === 'fluxo-proposta') {
                    assert.equal(await page.$eval('.flow-step[data-tone="done"]:nth-child(2) h3', e => e.innerText), 'Solicitação concluída');
                    assert.equal(await page.$eval('#etapa-atual h3', e => e.innerText), 'Aguardando proposta');
                    assert.equal(await page.$eval('.flow-head button.fi-btn', e => e.innerText.trim()), 'Iniciar proposta');
                } else {
                    await page.keyboard.press('Tab');
                    assert(await page.evaluate(() => document.activeElement.matches('.flow-metrics a')));
                }
                if (stage === 'fluxo-execucao') {
                    await page.focus('.case-flow summary');
                    await page.keyboard.press('Enter');
                    assert(await page.$('.case-flow details[open]'));
                }
                await page.evaluate(() => { document.activeElement.blur(); window.scrollTo(0,0); });
                await page.waitForNetworkIdle();
                await page.evaluate(async () => {
                    await document.fonts.ready;
                    await Promise.allSettled(document.getAnimations()
                        .filter(animation => Number.isFinite(animation.effect.getComputedTiming().endTime))
                        .map(animation => animation.finished));
                });
                if (!mobile) await openMenu();
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png', fullPage:true});
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (['concluido','os-cancelar'].includes(stage)) {
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                if (stage === 'concluido') {
                    assert(await page.evaluate(() => document.body.innerText.includes('OS concluída')));
                    assert.equal(await page.$('[aria-label="Mais opções do atendimento"]'), null);
                } else {
                    await page.locator('[aria-label="Mais opções da OS"]').click();
                    await page.locator('::-p-text(Cancelar OS)').click();
                    await page.waitForSelector('.fi-modal-open .fi-modal-window', {visible:true});
                    await page.waitForNetworkIdle();
                    const heading = 'Cancelar ordem de serviço?';
                    assert(await page.$eval('.fi-modal-open', (e,h) => e.innerText.includes(h), heading));
                }
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png'});
                if (stage !== 'concluido') {
                    await page.keyboard.press('Escape');
                    await page.waitForSelector('.fi-modal-open .fi-modal-window', {hidden:true});
                }
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (itemsTab || stage === 'proposta-informacoes') {
                await page.waitForSelector('.case-items-table td.ci-actions', {visible:true});
                assert(await page.$$eval('.case-items-table .ci-actions', cells => cells.every(cell => {
                    const style = getComputedStyle(cell);
                    return style.position === 'sticky' && !style.backgroundColor.startsWith('rgba(')
                        && cell.getBoundingClientRect().right <= innerWidth;
                })), 'As ações devem ter fundo opaco e permanecer dentro da tela.');
            }
            if (stage.startsWith('proposta')) {
                assert(await page.$eval('.case-proposal .fi-tabs', tabs => {
                    const content = tabs.closest('.fi-page-content').getBoundingClientRect();
                    const bar = tabs.getBoundingClientRect();
                    return Math.abs(bar.left - content.left) < 1 && Math.abs(bar.right - content.right) < 1
                        && tabs.scrollWidth <= tabs.clientWidth;
                }), 'A barra de abas deve acompanhar a largura da ficha em ' + stage + ' a ' + width + 'px');
            }
            if (stage === 'proposta-equipamentos') {
                await page.locator('[aria-label="Editar item 01"]').click();
                const drawer = '#case-item-drawer.fi-modal-open';
                await page.waitForSelector(drawer+' .fi-fo-toggle-buttons-wrp', {visible:true});
                for (const [kind, label] of [['type', 'Tipo de equipamento'], ['asset', 'Equipamento do cliente']]) {
                    if (kind === 'asset') await page.locator(drawer+' label[for$=".kind-asset"]').click();
                    await page.waitForNetworkIdle();
                    assert(await page.$eval(drawer, (panel, label) => {
                        const fields = [...panel.querySelectorAll('[data-field-wrapper]')].filter(field => field.offsetWidth);
                        const choice = panel.querySelector('.fi-fo-toggle-buttons-wrp');
                        const next = fields[fields.indexOf(choice) + 1];
                        return next?.innerText.startsWith(label) && next.getBoundingClientRect().top >= choice.getBoundingClientRect().bottom;
                    }, label), 'Equipamentos deve vir imediatamente antes de '+label);
                    assert.equal(await page.$eval(drawer, el => el.querySelector('select[id$=".classification_hint"]')?.value === 'accredited'), kind === 'type');
                    await page.screenshot({path:output+'/equipamentos-'+kind+'-'+width+'.png'});
                }
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (stage === 'proposta-informacoes') {
                const preview = '.case-proposal a[data-proposal-preview]';
                const modal = '[data-discard-changes].fi-modal-open .fi-modal-window';
                if (!mobile) await openMenu();
                await page.waitForNetworkIdle();
                const field = 'input[id="form.valid_until"]';
                await page.waitForSelector('[data-proposal-editor] .case-items-table', {visible:true});
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                assert.equal(await page.$('.proposal-paper'), null);
                assert.equal(await page.$$eval('[data-discard-changes]', els => els.length), 1);
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png'});
                const table = '[data-proposal-editor] .case-items-table';
                assert.equal(await page.$(table+' select, '+table+' textarea, [aria-label="Salvar item 01"]'), null);
                assert.equal(await page.$$eval('#case-item-drawer', drawers => drawers.length), 1);
                const setValue = async (selector, value) => {
                    await page.$eval(selector, input => {input.focus();input.select();});
                    await page.keyboard.type(value);
                    await page.keyboard.press('Tab');
                    await page.waitForNetworkIdle();
                };
                await setValue(table+' .ci-qty input', '2');
                await setValue(table+' .ci-price input', '15,50');
                await page.waitForFunction(() => document.querySelector('.ci-total:not(th)').innerText.includes('31,00'));
                await page.$eval(table, el => {
                    document.activeElement.blur();
                    el.scrollIntoView({block:'center'});
                    el.closest('.case-items-scroll').scrollLeft = 0;
                });
                await page.screenshot({path:output+'/proposta-itens-'+width+'.png'});
                if (width === 1366) {
                    await page.locator('[aria-label="Opções do item 01"]').click();
                    await page.locator('.ci-actions ::-p-text(Excluir item)').click();
                    await page.waitForSelector('.fi-modal-open .fi-modal-window', {visible:true});
                    await page.waitForNetworkIdle();
                    assert(await page.$eval('.fi-modal-open', el => el.innerText.includes('Excluir item da proposta?')));
                    await page.keyboard.press('Escape');
                    await page.waitForSelector('.fi-modal-open .fi-modal-window', {hidden:true});
                    await page.waitForNetworkIdle();
                }
                await page.locator('[aria-label="Editar item 01"]').click();
                const drawer = '#case-item-drawer.fi-modal-open';
                await page.waitForSelector(drawer+' .fi-modal-window', {visible:true});
                await page.waitForNetworkIdle();
                assert(await page.$eval(drawer, el => el.innerText.includes('Aplicar') && !el.innerText.includes('Salvar item')));
                const instructions = drawer+' textarea[id$=".technical_instructions"]';
                const notes = drawer+' textarea[id$=".notes"]';
                for (const selector of [instructions, notes]) {
                    await page.waitForSelector(selector, {visible:true});
                    const widths = await page.$eval(selector, input => ({
                        field: input.closest('[data-field-wrapper]').clientWidth,
                        form: input.closest('.fi-modal-content').querySelector('.fi-sc').clientWidth,
                    }));
                    assert.equal(widths.field, widths.form, selector+' ocupa a largura do formulário');
                }
                await page.focus(instructions);
                await page.keyboard.press('Tab');
                assert(await page.$eval(notes, el => document.activeElement === el));
                await page.$eval(notes, el => el.scrollIntoView({block:'center'}));
                await page.screenshot({path:output+'/proposta-observacoes-'+width+'.png'});
                await setValue(drawer+' input[id$=".discount"]', '1,00');
                await page.screenshot({path:output+'/proposta-editar-'+width+'.png'});
                await page.locator(drawer+' .fi-modal-footer .fi-btn.fi-color-primary').click();
                await page.waitForSelector('#case-item-drawer .fi-modal-window', {hidden:true});
                await page.waitForNetworkIdle();
                await page.evaluate(() => window.scrollTo(0,0));
                await page.waitForFunction(() => document.querySelector('td.ci-total').innerText.includes('30,00')
                    && document.querySelector('.send-proposal-totals').innerText.includes('30,00'));
                await page.$eval(field, e => {
                    e.value = '2029-12-21';
                    e.dispatchEvent(new Event('input', {bubbles:true}));
                    e.dispatchEvent(new Event('change', {bubbles:true}));
                });
                await page.focus(preview);
                assert(await page.$eval(preview, e => document.activeElement === e));
                await page.keyboard.press('Enter');
                await page.waitForSelector(modal, {visible:true});
                assert(await page.$eval(modal, e => e.innerText.includes('Salvar e visualizar')));
                await page.waitForNetworkIdle();
                await page.screenshot({path:output+'/confirmacao-'+width+'.png'});
                await page.keyboard.press('Escape');
                await page.waitForSelector(modal, {hidden:true});
                assert.equal(await page.$eval(field, e => e.value), '2029-12-21');
                await page.locator(preview).click();
                await page.locator(modal+' button.fi-btn:not(.fi-color-danger):not(.fi-color-primary)').click();
                await page.waitForSelector(modal, {hidden:true});
                assert.equal(await page.$eval(field, e => e.value), '2029-12-21');
                await page.locator(preview).click();
                await page.locator(modal+' button.fi-color-primary').click();
                await page.waitForNetworkIdle();
                await page.waitForSelector('[data-proposal-editor] [data-validation-error]');
                assert.equal(await page.$eval(field, e => e.value), '2029-12-21');
                await page.locator(preview).click();
                await page.waitForSelector(modal, {visible:true});
                await Promise.all([
                    page.waitForNavigation(),
                    page.locator(modal+' button.fi-color-danger').click(),
                ]);
                assert.equal(new URL(page.url()).searchParams.get('subaba'), 'visualizar');
                await page.goto('https://localhost/fixture?aba=proposta', {waitUntil:'networkidle0'});
                await Promise.all([page.waitForNavigation(), page.locator(preview).click()]);
                assert.equal(new URL(page.url()).searchParams.get('subaba'), 'visualizar');
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (sheet) {
                await page.waitForSelector('.proposal-sheets[style]');
                const fitsPage = () => page.$eval('.proposal-scroll', viewport => {
                    const main = viewport.closest('.fi-main');
                    const contentWidth = el => {
                        const style = getComputedStyle(el);
                        return el.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
                    };
                    return Math.abs(viewport.clientWidth - contentWidth(main)) <= 1 &&
                        viewport.scrollWidth <= viewport.clientWidth &&
                        [...viewport.querySelectorAll('.proposal-paper')].every(paper =>
                            Math.abs(paper.getBoundingClientRect().width - contentWidth(viewport)) <= 1);
                });
                assert(await fitsPage(), 'Prévia fora da largura da ficha em ' + stage + ' a ' + width + ' px');
                if (stage === 'proposta-textos') {
                    const pages = await page.$$('.proposal-paper');
                    assert(pages.length > 2);
                    assert(await page.$$eval('.proposal-paper', papers => papers.every(p => p.offsetHeight <= 1124)));
                    assert.equal(await page.$$eval('.proposal-paper td:nth-child(3)', cells => cells.map(c => c.textContent).join('')),
                        'Item para conferência da descrição. '.repeat(170)+'Fim do item'+'\nDesconto: R$ 100,00');
                    assert.equal(await page.$$eval('.pp-technical', parts => parts.map(c => c.textContent).join('')),
                        'Verificar cada instrumento.\n'.repeat(100)+'Fim do escopo');
                    await page.close();
                    continue;
                }
                const count = stage.endsWith('-longa') ? 2 : 1;
                assert.equal((await page.$$('.proposal-paper')).length, count);
                assert(await page.$eval('.proposal-paper', paper => {
                    const box = paper.getBoundingClientRect();
                    const y = selector => (paper.querySelector(selector).getBoundingClientRect().top - box.top) * 841.92 / box.height;
                    if (paper.classList.contains('order-paper')) {
                        return Math.abs(box.width / box.height - 595.32 / 841.92) < 0.001 &&
                            Math.abs(y('.pp-banner') - 102.38) < 1 && Math.abs(y('table') - 186.26) < 1 &&
                            (!paper.querySelector('.pp-notes') || Math.abs(y('.pp-notes') - 552.3) < 2);
                    }
                    return Math.abs(box.width / box.height - 595.32 / 841.92) < 0.001 &&
                        Math.abs(y('.pp-banner') - 105.26) < 1 && Math.abs(y('table') - 177.02) < 1 &&
                        (paper.querySelector('.pp-total') === null || Math.abs(y('.pp-total') - 461.23) < 2);
                }), 'A4 geometry differs from reference: ' + stage);

                assert.equal((await page.$$('.proposal-paper tbody tr')).length, count * (order ? 20 : 12));
                assert.equal(await page.$eval(areas + ' [aria-current]', a => a.textContent.trim()), order ? 'Ordem de serviço' : 'Proposta');
                assert.equal(await page.$eval('.proposal-paper:last-child [data-folio]', e => e.textContent), count + '/' + count);
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                await page.waitForNetworkIdle();
                if (!mobile) {
                    await openMenu();
                    await page.waitForFunction(() => !document.querySelector('#fi-main-sidebar .fi-transition-enter'));
                    await page.evaluate(async () => {
                        const sidebar = document.querySelector('#fi-main-sidebar');
                        await Promise.all(sidebar.getAnimations({subtree:true}).map(animation => animation.finished));
                        // Let Chrome paint the final state of the fixed sidebar before a full-page capture.
                        await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
                    });
                }
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png',fullPage:true});
                if (order) {
                    await page.locator('[data-sheet-zoom]').click();
                    await page.waitForSelector('[data-sheet-zoom][aria-pressed=true]');
                    assert(await page.$eval('.proposal-scroll', e => e.scrollWidth > e.clientWidth));
                    await page.locator('[data-sheet-zoom]').click();
                    assert(await fitsPage(), 'A OS deve voltar à largura da ficha ao sair do zoom');
                } else {
                    assert.equal(await page.$('[data-sheet-zoom]'), null);
                    assert(await page.$('.case-proposal a[href*="subaba=informacoes"]'));
                }
                if (order && stage !== 'os-rascunho') {
                    if (stage === 'os-liberada') assert.equal(await page.$('.proposal-view .fi-btn'), null);
                    else assert(await page.$('.order-paper'));
                    await page.close();
                    continue;
                }
                if (order) assert(await page.$('.proposal-view a.fi-btn[href*="aba="]'));
                await page.locator('.case-advance-button button.fi-btn').click();
                await page.waitForSelector('.fi-modal-open .fi-modal-window', {visible:true});
                await page.keyboard.press('Escape');
                await page.waitForSelector('.fi-modal-open .fi-modal-window', {hidden:true});
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (stage === 'lista') {
                await page.waitForSelector('.fi-ta', {visible: true});
                assert(await page.evaluate(() => document.body.innerText.includes('14757') && /OS ·|Proposta ·|Solicitação ·/.test(document.body.innerText)));
                assert.equal(await page.$(areas), null);
            } else {
                await openMenu();
                const sections = ['Fluxo', 'Atendimento', 'Itens', 'Proposta', 'Ordem de serviço', 'Recebimentos e devoluções', 'Execução', 'Documentos', 'Histórico'];
                assert.deepEqual(await page.$$eval(areas + ' a', links => links.map(a => a.innerText.trim())),
                    stage.endsWith('pedido') ? sections.filter(label => label !== 'Execução') : sections);
                assert.equal(await page.$eval(areas + ' [aria-current="page"]', e => e.innerText.trim()), itemsTab ? 'Itens' : 'Atendimento');
                if (itemsTab) {
                    assert.equal(await page.$$eval('.case-items-table tbody tr', rows => rows.length), stage === 'itens' ? 1 : 2);
                    assert(await page.$$eval('.ci-label span', labels => labels.every(label => label.offsetHeight <= 24)));
                    assert.equal(await page.$('.case-items-table select, .case-items-table textarea'), null);
                    assert.equal(await page.$('[aria-label="Editar itens"]'), null);
                    assert.equal((await page.$$('[data-discard-changes]')).length, 1);
                    if (stage === 'itens') assert(await page.$eval('.case-items-table', e => e.innerText.includes('R$ 120,00')));
                } else {
                    assert.equal(await page.$('.case-items-table'), null);
                }
                assert.equal(await page.$('.case-tabs'), null);
                assert.equal(await page.$('.case-actions'), null);
                if (stage === 'liberada') {
                    assert(await page.$('a[href$="#case-contact"]'));
                    assert(await page.$('a[href$="#case-terms"]'));
                    assert(await page.$('button[aria-label="Editar planejamento"]'));
                }
                await page.focus(areas + ' a');
                await page.keyboard.press('Tab');
                assert(await page.evaluate(selector => document.activeElement.matches(selector), areas + ' a[href*="aba=atendimento"]'));
                await page.keyboard.press('Tab');
                assert(await page.evaluate(selector => document.activeElement.matches(selector), tab));
                if (mobile) {
                    if (stage === 'liberada') await page.screenshot({path:output+'/menu-'+width+'.png'});
                    await page.keyboard.press('Escape');
                    await page.waitForSelector('#fi-main-sidebar[inert]');
                    await page.waitForFunction(() => document.querySelector('#fi-main-sidebar').getBoundingClientRect().right <= 0);
                    await page.waitForSelector('.fi-sidebar-close-overlay', {hidden:true});
                } else {
                    await page.evaluate(() => document.activeElement.blur());
                }
            }
            await page.evaluate(() => document.querySelectorAll('details').forEach(e => e.open = true));
            assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Overflow at '+width);
            if (!mobile) {
                await page.waitForNetworkIdle();
                await page.waitForFunction(() => !document.querySelector('#fi-main-sidebar .fi-transition-enter'));
            }
            if (['pedido', 'liberada'].includes(stage)) {
                const blocks = ['Cliente e solicitante', 'Anexos'];
                if (stage === 'liberada') blocks.push('Condições comerciais', 'Informações operacionais', 'Análise crítica', 'Aprovação do cliente');
                assert.deepEqual(await page.$$eval('.fi-main .fi-collapsible .fi-section-header-heading', nodes => nodes.map(n => n.innerText.trim())), blocks);
                assert.equal(await page.$('.fi-main .fi-collapsed'), null);
                assert(!await page.evaluate(() => document.body.innerText.includes('Pedido e anexos')));
            }
            await page.screenshot({path:output+'/'+stage+'-'+width+'.png',fullPage:stage === 'liberada' || mobile});
            if (stage === 'pedido') {
                assert.equal(await page.$('[data-request-editor]'), null);
                const actions = await page.$$eval('.case-customer-actions button', buttons => buttons
                    .filter(b => b.offsetWidth && !b.closest('.fi-dropdown-panel'))
                    .map(b => {const r = b.getBoundingClientRect(); return r.y + r.height/2;}));
                assert.equal(actions.length, 3);
                assert(Math.max(...actions) - Math.min(...actions) < 2, 'Ações do cliente desalinhadas');
                await customerButton('Ver dados do cliente').click();
                await page.waitForSelector('.fi-modal-open .fi-modal-window', {visible:true});
                assert(await page.$eval('.fi-modal-open', e => e.innerText.includes('Telefones')));
                await page.waitForNetworkIdle();
                await page.screenshot({path:output+'/cliente-'+width+'.png'});
                const panel = '.fi-modal-open .fi-modal-window';
                assert(await page.$eval(panel, el => el.scrollWidth <= el.clientWidth));
                assert(await page.$(panel + ' a[href="tel:+551133334444"]'));
                assert(await page.$(panel + ' a[href="mailto:ana@example.test"]'));
                assert(await page.$(panel + ' a[href="tel:+551133335555"]'));
                assert(await page.$(panel + ' a[href="mailto:porto@example.test"]'));
                assert(await page.$(panel + ' a[href*="/customers/"][target="_blank"]'));
                await page.$eval(panel, el => el.scrollTop = el.scrollHeight);
                assert(await page.$eval(panel, el => el.querySelector('[data-customer-details]').getBoundingClientRect().bottom <= el.querySelector('.fi-modal-footer').getBoundingClientRect().top));
                await page.waitForNetworkIdle();
                await page.screenshot({path:output+'/unidades-'+width+'.png'});
                await page.keyboard.press('Escape');
                await page.waitForSelector('.fi-modal-open .fi-modal-window', {hidden:true});
                await page.waitForNetworkIdle();
                const file = 'a[href*="/private-files/"]';
                assert(await page.evaluate(() => document.body.innerText.includes('Pedido de compra.pdf')));
                const toggle = (await page.$$('.case-editable > .fi-section-header > .fi-section-collapse-btn'))[1];
                await toggle.focus();
                await page.keyboard.press('Enter');
                await page.waitForFunction(() => !document.body.innerText.includes('Pedido de compra.pdf'));
                await page.keyboard.press('Enter');
                await page.waitForFunction(() => document.body.innerText.includes('Pedido de compra.pdf'));
                assert(await page.$(file));
                await page.locator('::-p-text(Anexar arquivo)').click();
                await page.waitForSelector('.fi-modal-open input[type="file"]');
                await page.waitForNetworkIdle();
                await page.screenshot({path:output+'/anexar-'+width+'.png'});
                await page.keyboard.press('Escape');
                await page.waitForSelector('.fi-modal-open .fi-modal-window', {hidden:true});
                await page.locator('[aria-label="Mais opções do atendimento"]').click();
                await page.locator('::-p-text(Cancelar solicitação)').click();
                await page.waitForSelector('.fi-modal-open textarea', {visible:true});
                await page.waitForNetworkIdle();
                await page.screenshot({path:output+'/cancelar-solicitacao-'+width+'.png'});
                await page.waitForNetworkIdle();
                await page.keyboard.press('Escape');
                await page.waitForSelector('.fi-modal-open .fi-modal-window', {hidden:true});
                await page.locator('::-p-text(Encaminhar ao comercial)').click();
                await page.waitForSelector('.fi-modal-open .fi-modal-window', {visible:true});
                await page.waitForNetworkIdle();
                assert(await page.$eval('.fi-modal-open', e => e.innerText.includes('Encaminhar ao comercial?')));
                await page.keyboard.press('Escape');
                await page.waitForSelector('.fi-modal-open .fi-modal-window', {hidden:true});
                assert.deepEqual(nativeDialogs, []);
            }
            if (itemsTab) {
                const summary = '.ci-label button';
                await page.locator(summary).click();
                await page.waitForSelector('.ci-label .fi-dropdown-panel', {visible:true});
                await page.keyboard.press('Escape');
                await page.waitForSelector('.ci-label .fi-dropdown-panel', {hidden:true});
                const edit = '[aria-label="Editar item 01"]';
                assert(await page.$eval(edit, e => e.getBoundingClientRect().right <= innerWidth));
                await page.locator(edit).click();
                await page.waitForSelector('#case-item-drawer.fi-modal-open .fi-modal-window', {visible:true});
                await page.waitForNetworkIdle();
                assert(await page.$eval('#case-item-drawer', e => e.innerText.includes('Salvar item') && e.innerText.includes('Modalidade')));
                if (stage === 'itens-pedido') {
                    const drawer = '#case-item-drawer.fi-modal-open';
                    const serviceName = '.fi-modal-open:not(#case-item-drawer) input[id$=".name"]';
                    await page.locator(drawer+' ::-p-text(Cadastrar novo serviço)').click();
                    await page.waitForSelector(serviceName, {visible:true});
                    await page.waitForNetworkIdle();
                    await page.focus(serviceName);
                    await page.keyboard.type('Inspeção no cais');
                    await page.waitForSelector('::-p-text(Cadastrar categoria de serviço)', {visible:true});
                    await page.screenshot({path:output+'/servico-'+width+'.png'});
                    await page.keyboard.press('Escape');
                    const discardService = '.fi-modal-open .fi-modal-footer .fi-btn.fi-color-danger';
                    await page.waitForSelector(discardService, {visible:true});
                    await page.waitForNetworkIdle();
                    await page.keyboard.press('Escape');
                    await page.waitForSelector(discardService, {hidden:true});
                    await page.waitForSelector(serviceName, {visible:true});
                    await page.waitForNetworkIdle();
                    assert.equal(await page.$eval(serviceName, e => e.value), 'Inspeção no cais');
                    await page.keyboard.press('Escape');
                    await page.locator(discardService).click();
                    await page.waitForSelector(serviceName, {hidden:true});
                    await page.waitForNetworkIdle();
                    assert(await page.$eval(drawer, e => e.innerText.includes('Inspeção de teste')));
                    await page.locator(drawer+' ::-p-text(Cadastrar novo serviço)').click();
                    await page.waitForSelector(serviceName, {visible:true});
                    await page.waitForNetworkIdle();
                    await page.focus(serviceName);
                    await page.keyboard.type('Inspecao teste');
                    const reuse = '::-p-text(Usar este serviço)';
                    await page.waitForSelector(reuse, {visible:true});
                    await page.waitForNetworkIdle();
                    assert(await page.$eval('.fi-modal-open:not(#case-item-drawer)', el =>
                        el.innerText.includes('Possível cadastro duplicado') && el.innerText.includes('Conferi os registros')));
                    await page.screenshot({path:output+'/duplicidade-'+width+'.png'});
                    await page.locator(reuse).click();
                    await page.waitForSelector(serviceName, {hidden:true});
                    await page.waitForNetworkIdle();
                    assert(await page.$eval(drawer, e => e.innerText.includes('Inspeção de teste')));
                    const mode = drawer+' select[id$=".planned_mode"]';
                    const location = drawer+' select[id$=".customer_location_id"]';
                    await page.waitForSelector(location, {visible:true});
                    await page.$eval(location, el => el.scrollIntoView({block:'center'}));
                    assert.equal(await page.$eval(location, e => e.selectedOptions[0].text.trim()), 'Local fictício (padrão)');
                    await page.screenshot({path:output+'/local-'+width+'.png'});
                    await page.select(location, await page.$eval(location, e => e.options[1].value));
                    await page.waitForFunction(selector => document.querySelector(selector).innerText.includes('Definido neste item.'), {}, drawer);
                    await page.select(mode, 'laboratory');
                    await page.waitForSelector(location, {hidden:true});
                    await page.select(mode, '');
                    await page.waitForSelector(location, {visible:true});
                    assert.equal(await page.$eval(location, e => e.value), '');
                    await page.waitForNetworkIdle();
                }
                await page.screenshot({path:output+'/'+stage+'-editar-'+width+'.png'});
                if (stage === 'itens' && width === 1366) {
                    const quantity = '#case-item-drawer.fi-modal-open input[id$=".quantity"]';
                    await page.$eval(quantity, e => {e.focus(); e.select();});
                    await page.keyboard.type('2');
                    await page.keyboard.press('Tab');
                    await page.waitForNetworkIdle();
                    await page.locator('#case-item-drawer .fi-modal-footer .fi-btn.fi-color-primary').click();
                    const dialog = '.case-items-editor .fi-modal-open:not(#case-item-drawer) .fi-modal-window';
                    await page.waitForSelector(dialog, {visible:true});
                    await page.waitForNetworkIdle();
                    const summary = await page.$eval(dialog, e => e.innerText);
                    assert(summary.includes('A alteração afeta a proposta e a OS') && summary.includes('Quantidade'));
                    await page.screenshot({path:output+'/confirmar-escopo-'+width+'.png'});
                    await page.locator(dialog+' .fi-modal-footer ::-p-text(Continuar editando)').click();
                    await page.waitForSelector(dialog, {hidden:true});
                    await page.waitForNetworkIdle();
                    assert.equal(await page.$eval(quantity, e => parseFloat(e.value)), 2);
                    await page.keyboard.press('Escape');
                    await page.waitForSelector(dialog, {visible:true});
                    await page.locator(dialog+' .fi-modal-footer .fi-btn.fi-color-danger').click();
                } else {
                    await page.keyboard.press('Escape');
                }
                await page.waitForSelector('#case-item-drawer.fi-modal-open', {hidden:true});
                await page.waitForNetworkIdle();
                await responses;
                const price = '.case-items-table .ci-price input';
                await page.waitForSelector(price, {visible:true});
                if (stage === 'itens-pedido' && width === 390) {
                    const save = '[aria-label="Salvar item 01"]';
                    await page.$eval(price, e => {e.focus(); e.select();});
                    await page.keyboard.type('11');
                    await page.waitForSelector(save, {visible:true});
                    await page.locator(save).click();
                    await page.waitForSelector(save, {hidden:true});
                    await page.waitForNetworkIdle();
                    assert.equal(await page.$eval('td.ci-total', e => e.innerText.trim()), 'R$ 11,00');
                    await page.locator(edit).click();
                    const drawerPrice = '#case-item-drawer.fi-modal-open input[id$=".negotiated_price"]';
                    await page.waitForSelector(drawerPrice, {visible:true});
                    await page.$eval(drawerPrice, e => {e.focus(); e.select();});
                    await page.keyboard.type('10');
                    await page.locator('#case-item-drawer .fi-modal-footer .fi-btn.fi-color-primary').click();
                    await page.waitForSelector('#case-item-drawer.fi-modal-open', {hidden:true});
                    await page.waitForNetworkIdle();
                    assert.equal(await page.$eval('td.ci-total', e => e.innerText.trim()), 'R$ 10,00');
                }
                await page.$eval(price, e => {e.focus(); e.select();});
                await page.keyboard.type('150');
                await page.keyboard.press('Tab');
                await page.waitForNetworkIdle();
                await responses;
                await page.waitForSelector('[aria-label="Salvar item 01"]', {visible:true});
                assert.equal(await page.$eval('[aria-label="Salvar item 01"]', e => e.innerText.trim()), 'Salvar');
                if (stage === 'itens') {
                    await page.locator('[aria-label="Salvar item 01"]').click();
                    const confirmation = '.case-items-editor .fi-modal-open .fi-modal-window';
                    await page.waitForSelector(confirmation, {visible: true});
                    await page.waitForNetworkIdle();
                    const content = await page.$eval(confirmation, e => e.innerText);
                    assert(content.includes('A proposta precisará de revisão') && content.includes('R$ 120,00') && content.includes('R$ 150,00'));
                    assert(!content.includes('revisão da OS'));
                    await page.screenshot({path:output+'/confirmar-preco-'+width+'.png'});
                    await page.keyboard.press('Escape');
                    await page.waitForSelector(confirmation, {hidden:true});
                    await page.waitForNetworkIdle();
                    assert.equal(await page.$eval(price, e => parseFloat(e.value)), 150);
                }
                if (stage === 'itens-pedido') {
                    await page.waitForSelector('.fi-no-notification', {hidden:true});
                    await page.screenshot({path:output+'/'+stage+'-salvar-'+width+'.png'});
                }
            }
            if (itemsTab || stage === 'pedido') {
                const modal = '#discard-changes.fi-modal-open .fi-modal-window';
                const input = itemsTab ? '.case-items-table .ci-price input' : '[data-request-editor] textarea[id$=".notes"]';
                if (!itemsTab) {
                    await customerButton('Editar solicitante e local').click();
                    await page.waitForSelector(input, {visible:true});
                    assert.deepEqual(await page.$$eval('[data-request-editor] form .fi-btn', buttons => buttons.filter(b => b.offsetWidth).map(b => b.innerText.trim())), ['Salvar']);
                    assert.equal((await page.$$('[data-discard-changes]')).length, 1);
                    await page.$eval(input, e => {e.focus(); e.select();});
                    await page.keyboard.type('Conferir o pedido');
                    await page.waitForSelector('.case-advance-button[inert]');
                    assert(await page.$('[inert] [aria-label="Mais opções do atendimento"]'));
                }
                for (const action of ['escape','continue','discard']) {
                    await openMenu();
                    await page.$eval(tab, e => e.scrollIntoView({block: 'center'}));
                    await page.locator(tab).click();
                    await page.waitForSelector(modal, {visible:true});
                    assert.equal((await page.$$(modal)).length, 1);
                    if (action === 'discard') {
                        await Promise.all([page.waitForNavigation(),page.locator('#discard-changes .fi-color-danger.fi-btn').click()]);
                        assert.equal(await page.evaluate(() => document.body.innerText.trim()),'Retorno à ficha');
                        break;
                    }
                    if (action === 'escape') await page.keyboard.press('Escape');
                    else {
                        const keep = '#discard-changes button.fi-btn:not(.fi-color-danger)';
                        assert.equal(await page.$eval(keep, e => e.innerText.trim()), 'Continuar editando');
                        await page.locator(keep).click();
                    }
                    await page.waitForSelector('#discard-changes .fi-modal-window', {hidden:true});
                    if (itemsTab) assert.equal(await page.$eval(input, e => parseFloat(e.value)), 150);
                    else assert.equal(await page.$eval(input, e => e.value), 'Conferir o pedido');
                }
                if (stage === 'pedido' && width === sizes.at(-1)[0]) {
                    await page.goto('https://localhost/fixture', {waitUntil:'networkidle0'});
                    await customerButton('Editar solicitante e local').click();
                    await page.waitForSelector(input, {visible:true});
                    assert.deepEqual(await page.$$eval('[data-request-editor] form .fi-btn', buttons => buttons.filter(b => b.offsetWidth).map(b => b.innerText.trim())), ['Salvar']);
                    assert.equal((await page.$$('[data-discard-changes]')).length, 1);
                    await page.$eval(input, e => {e.focus(); e.select();});
                    await page.keyboard.type('Salvar sem encaminhar');
                    await Promise.all([page.waitForNavigation(), page.locator('[data-request-editor] form button[type="submit"]').click()]);
                    assert.equal(new URL(page.url()).searchParams.get('aba'), 'atendimento');
                }
            } else if (stage === 'liberada') {
                await openMenu();
                await Promise.all([page.waitForNavigation(), page.locator(tab).click()]);
                assert.equal(new URL(page.url()).searchParams.get('aba'), 'itens');
            }
            assert.deepEqual(nativeDialogs, []);
            await page.close();
        }
    } finally { await browser.close(); reader.close(); process.stdin.unref?.(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
