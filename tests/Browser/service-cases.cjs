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
    const itemsTab = stage.startsWith('itens') || stage === 'os-locais-itens';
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
            page.setDefaultTimeout(stage === 'proposta-retorno' ? 15000 : 8000);
            const nativeDialogs = [];
            page.on('dialog', async dialog => {
                nativeDialogs.push(dialog.type());
                await dialog.dismiss();
            });
            await page.setViewport({width,height,hasTouch: ['os-informacoes', 'proposta-padroes'].includes(stage) && width === 390});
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
                    if (stage === 'proposta-retorno') {
                        responses = responses.then(async () => {
                            console.log(JSON.stringify({navigate: url.pathname === '/fixture' ? html : url.pathname + url.search}));
                            const body = JSON.parse((await lines.next()).value);
                            await request.respond({contentType:'text/html; charset=utf-8',body});
                        });
                        return;
                    }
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
            async function settleMenu() {
                if (mobile) return;
                await openMenu();
                await page.waitForFunction(() => !document.querySelector('#fi-main-sidebar .fi-transition-enter'));
                await page.evaluate(async () => {
                    const sidebar = document.querySelector('#fi-main-sidebar');
                    await Promise.all(sidebar.getAnimations({subtree:true}).map(animation => animation.finished));
                    // Let Chrome paint the final state of the fixed sidebar before a full-page capture.
                    await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
                });
            }
            if (stage === 'solicitacao' || stage === 'execucoes') {
                await page.evaluate(() => document.fonts.ready);
                await settleMenu();
                const origin = stage === 'solicitacao';
                const link = origin ? 'Voltar aos documentos' : 'Planejamento da OS';
                const target = await page.evaluate(label => Array.from(document.links)
                    .find(a => a.innerText.trim() === label)?.href, link);
                assert.equal(new URL(target).searchParams.get('aba'), origin ? 'documentos' : 'os');
                assert.equal(new URL(target).searchParams.get('subaba'), origin ? null : 'informacoes');
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                assert.deepEqual(nativeDialogs, []);
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png', fullPage:true});
                await page.close();
                continue;
            }
            if (stage === 'os-locais' || stage === 'os-locais-itens') {
                await page.waitForSelector('[data-item-place]', {visible:true});
                await page.evaluate(() => document.fonts.ready);
                await settleMenu();
                assert.deepEqual(await page.$$eval('[data-item-place]', nodes => nodes.map(node => node.innerText.trim())),
                    ['Campo · Navio I', 'Campo · Navio II', 'Laboratório']);
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png', fullPage:true});
                const trigger = '[aria-label="Ver detalhes do item 02"]';
                const dialog = stage === 'os-locais' ? '#order-item-details' : '#case-item-details';
                const content = dialog + ' [data-item-details-content]';
                await page.focus(trigger);
                await page.keyboard.press('Enter');
                await page.waitForSelector(dialog + '.fi-modal-open .fi-modal-window', {visible:true});
                const details = await page.$eval(content, node => node.innerText);
                for (const label of ['Item 02', 'MAN-1013', 'SÉRIE-1013', 'Navio II', 'Convés']) {
                    assert(details.includes(label), label);
                }
                assert(!/Navio I\b|Valor unitário|R\$|Salvar/.test(details));
                await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
                await page.waitForFunction(selector => [document.querySelector(selector + ' .fi-modal-window'),
                    document.querySelector(selector + ' .fi-modal-close-overlay')].every(element => getComputedStyle(element).opacity === '1'),
                {}, dialog);
                if (width === 390) {
                    assert(await page.$eval(dialog, modal => {
                        const instruction = [...modal.querySelectorAll('dd')].find(node => node.textContent === 'Convés');
                        const window = modal.querySelector('.fi-modal-window');
                        window.scrollTop = window.scrollHeight;
                        const footer = modal.querySelector('.fi-modal-footer');
                        return instruction.getBoundingClientRect().bottom <= footer.getBoundingClientRect().top;
                    }));
                }
                await page.screenshot({path:output+'/'+stage+'-detalhes-'+width+'.png'});
                await page.keyboard.press('Escape');
                await page.waitForSelector(dialog, {hidden:true});
                await page.waitForFunction(selector => document.activeElement.matches(selector), {}, trigger);
                await page.locator('[aria-label="Ver detalhes do item 03"]').click();
                await page.waitForSelector(dialog + '.fi-modal-open .fi-modal-window', {visible:true});
                assert.match(await page.$eval(content, node => node.innerText), /Item 03[\s\S]+Laboratório/);
                assert.doesNotMatch(await page.$eval(content, node => node.innerText), /Convés|Navio II/);
                await page.locator(dialog + ' .fi-modal-footer button').click();
                await page.waitForSelector(dialog, {hidden:true});
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (stage === 'os-abertura') {
                const button = '.case-advance-button button.fi-btn';
                await page.evaluate(() => document.fonts.ready);
                await settleMenu();
                await page.waitForSelector(button, {visible:true});
                assert.equal(await page.$eval(button, el => el.innerText.trim()), 'Abrir OS');
                assert.equal(await page.$('[data-order-editor]'), null);
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png', fullPage:true});
                await page.focus(button);
                await page.keyboard.press('Enter');
                const modal = '.fi-modal-open .fi-modal-window';
                await page.waitForSelector(modal, {visible:true});
                assert.match(await page.$eval(modal, el => el.innerText), /assumirá a coordenação/);
                await page.keyboard.press('Escape');
                await page.waitForSelector(modal, {hidden:true});
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (stage === 'os-informacoes') {
                const editor = '[data-order-editor]';
                const notes = editor + ' textarea[id$=".notes"]';
                const cancel = editor + ' a[href*="subaba=visualizar"]';
                const modal = '[data-discard-changes].fi-modal-open .fi-modal-window';
                await page.waitForSelector(notes, {visible: true});
                await page.evaluate(() => document.fonts.ready);
                assert.equal(await page.$$eval('[data-discard-changes]', nodes => nodes.length), 1);
                assert.equal(await page.$eval(areas + ' [aria-current]', a => a.textContent.trim()), 'Informações');
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                assert.equal(await page.$('.order-paper'), null);
                assert.equal(await page.$(editor + ' [id$=".customer_contact_id"], ' + editor + ' [id$=".scope"]'), null);
                const content = await page.$eval('[data-order-view="informacoes"]', node => node.innerText);
                assert.doesNotMatch(content, /Solicitante|Escopo do serviço|Responsabilidades das partes|Local de execução|Modalidade padrão|Local previsto para os serviços|Unidade ou instalação/);
                assert.deepEqual(await page.$$eval(editor + ' .fi-section-header-heading', nodes => nodes.map(node => node.innerText.trim())),
                    ['Planejamento operacional', 'Equipamentos e serviços', 'Observações']);
                await page.waitForNetworkIdle();
                await settleMenu();
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png', fullPage:true});
                for (const [label, field, expected] of [
                    ['Como preencher o pedido do cliente', 'input[id$=".purchase_order_reference"]', /ordem de compra.*OC-2026-015.*deixe o campo em branco/],
                    ['Como preencher a referência da solicitação', 'textarea[id$=".customer_request"]', /solicitação original.*protocolo.*assunto do e-mail.*deixe o campo em branco/],
                ]) {
                    const help = editor + ' button[aria-label="' + label + '"]';
                    await page.$eval(help, button => button.scrollIntoView({block:'center'}));
                    if (width === 390) {
                        await page.tap(help);
                    } else if (width === 820) {
                        await page.focus(editor + ' ' + field);
                        await page.keyboard.down('Shift');
                        await page.keyboard.press('Tab');
                        await page.keyboard.up('Shift');
                        assert(await page.$eval(help, button => button === document.activeElement));
                    } else {
                        await page.hover(help);
                    }
                    const tooltip = '[role="tooltip"][data-state="visible"]';
                    await page.waitForSelector(tooltip, {visible:true});
                    assert.match(await page.$eval(tooltip, el => el.innerText), expected);
                    if (width === 390) await page.tap(editor + ' ' + field);
                    else await page.click(editor + ' ' + field);
                    await page.waitForSelector('[role="tooltip"]', {hidden:true});
                }
                if (width === 820) {
                    await Promise.all([page.waitForNavigation(), page.locator(cancel).click()]);
                } else {
                    await page.focus(notes);
                    await page.keyboard.type('Conferir etiquetas');
                    await page.locator('[aria-label="Ver detalhes do item 01"]').click();
                    await page.waitForSelector('#order-item-details.fi-modal-open .fi-modal-window', {visible:true});
                    await page.keyboard.press('Escape');
                    await page.waitForSelector('#order-item-details', {hidden:true});
                    assert.equal(await page.$eval(notes, el => el.value), 'Conferir etiquetas');
                    await page.locator(cancel).click();
                    await page.waitForSelector(modal, {visible:true});
                    await page.keyboard.press('Escape');
                    await page.waitForSelector(modal, {hidden:true});
                    assert.equal(await page.$eval(notes, el => el.value), 'Conferir etiquetas');
                    await page.locator(cancel).click();
                    await page.locator(modal+' button.fi-btn:not(.fi-color-danger)').click();
                    await page.waitForSelector(modal, {hidden:true});
                    assert.equal(await page.$eval(notes, el => el.value), 'Conferir etiquetas');
                    await openMenu();
                    await page.locator(areas+' a[href*="aba=os"][href*="subaba=visualizar"]').click();
                    await page.waitForSelector(modal, {visible:true});
                    await Promise.all([page.waitForNavigation(), page.locator(modal+' button.fi-color-danger').click()]);
                }
                assert.equal(new URL(page.url()).searchParams.get('subaba'), 'visualizar');
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (stage === 'resposta') {
                const root = '[data-proposal-view="resposta"]';
                const name = root+' input[id$=".authorized_by_name"]';
                const cancel = root+' a[href*="subaba=visualizar"]';
                const modal = '[data-discard-changes].fi-modal-open .fi-modal-window';
                await page.waitForSelector(name, {visible:true});
                await page.waitForNetworkIdle();
                await page.evaluate(() => document.fonts.ready);
                assert.equal(await page.$$eval('[data-discard-changes]', nodes => nodes.length), 1);
                assert.equal(await page.$$eval(root+' .fi-section', nodes => nodes.length), 2);
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                assert(await page.$(areas+' [data-proposal-response].fi-active'));
                await page.screenshot({path:output+'/resposta-'+width+'.png',fullPage:true});
                await page.focus(name);
                await page.keyboard.type('Cliente de teste');
                await page.locator(cancel).click();
                await page.waitForSelector(modal, {visible:true});
                await page.keyboard.press('Escape');
                await page.waitForSelector(modal, {hidden:true});
                assert.equal(await page.$eval(name, el => el.value), 'Cliente de teste');
                await page.locator(cancel).click();
                await page.locator(modal+' button.fi-btn:not(.fi-color-danger)').click();
                await page.waitForSelector(modal, {hidden:true});
                assert.equal(await page.$eval(name, el => el.value), 'Cliente de teste');
                await openMenu();
                await page.locator(areas+' [data-proposal-preview] > a').click();
                await page.waitForSelector(modal, {visible:true});
                await Promise.all([page.waitForNavigation(), page.locator(modal+' button.fi-color-danger').click()]);
                assert.equal(new URL(page.url()).searchParams.get('subaba'), 'visualizar');
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (stage === 'itens-precos' || stage === 'itens-classificacao') {
                const drawer = '#case-item-drawer.fi-modal-open';
                const classification = drawer+' select[id$=".classification_hint"]';
                const price = drawer+' input[id$=".unit_price"]';
                await page.locator('[aria-label="Editar item 01"]').click();
                await page.waitForSelector(classification, {visible:true});
                if (stage === 'itens-classificacao') {
                    assert.equal(await page.$eval(classification, el => el.value), '');
                    assert.equal(await page.$eval(classification, el => el.options[0].text.trim()), 'Selecione a classificação');
                    await page.locator(drawer+' .fi-modal-footer .fi-color-primary').click();
                    const warning = 'Selecione a classificação prevista para salvar o item.';
                    await page.waitForFunction(message => {
                        const toast = document.querySelector('.fi-no-notification.fi-color-danger');
                        return toast?.innerText.includes(message) && getComputedStyle(toast).opacity === '1';
                    }, {}, warning);
                    assert(await page.$eval(drawer, (el, message) => el.innerText.includes(message), warning));
                    await page.$eval(classification, el => el.scrollIntoView({block:'center'}));
                    await page.screenshot({path:output+'/'+stage+'-'+width+'.png'});
                    await page.select(classification, 'non_accredited');
                    await page.waitForNetworkIdle();
                    assert.equal(await page.$eval(classification, el => el.options.length), 3);
                    await page.close();
                    continue;
                }
                assert.equal(await page.$eval(classification, el => el.value), 'non_accredited');
                assert.deepEqual(await page.$eval(classification, el => Array.from(el.options, option => option.text.trim())),
                    ['Acreditado', 'Não acreditado', 'Não aplicável']);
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
                const saveItem = drawer+' .fi-modal-footer .fi-color-primary';
                const errorToast = '.fi-no-notification.fi-color-danger[role="alert"]';
                const priceError = 'Confirme se deseja manter o valor negociado ou informe um novo preço.';
                await page.$eval(drawer+' .fi-modal-window', el => {el.scrollTop = el.scrollHeight;});
                assert(await page.$eval(drawer+' .fi-modal-window', el => el.scrollTop > 0));
                for (let attempt = 0; attempt < 2; attempt++) {
                    await page.locator(saveItem).click();
                    await page.waitForSelector(errorToast, {visible:true});
                    await page.waitForNetworkIdle();
                    assert.equal(await page.$$eval(errorToast, els => els.length), 1);
                    assert(await page.$eval(errorToast, (el, message) => {
                        const rect = el.getBoundingClientRect();
                        return el.innerText.includes('Não foi possível salvar o item') && el.innerText.includes(message)
                            && rect.top >= 0 && rect.bottom <= innerHeight && rect.left >= 0 && rect.right <= innerWidth;
                    }, priceError));
                    assert(await page.$eval(drawer, (el, message) => el.innerText.includes(message), priceError));
                    assert.equal(await page.$eval(price, el => el.value), '140,00');
                }
                await page.screenshot({path:output+'/erro-item-'+width+'.png'});
                if (width === 390) {
                    await page.locator(errorToast+' .fi-no-notification-close-btn').click();
                    await page.waitForSelector(errorToast, {hidden:true});
                }
                await page.locator(usePrice).click();
                await page.waitForFunction(selector => document.querySelector(selector)?.value.replace(',', '.') === '250.00', {}, price);
                await page.waitForNetworkIdle();
                assert(await page.$eval(drawer, el => el.innerText.includes('Valor automático')));
                await page.locator(drawer+' .fi-modal-footer ::-p-text(Cancelar)').click();
                const discard = '.case-items-editor .fi-modal-open:not(#case-item-drawer) .fi-modal-footer .fi-color-danger';
                await page.locator(discard).click();
                await page.waitForSelector(drawer, {hidden:true});
                await page.waitForSelector(errorToast, {hidden:true});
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
                const warning = drawer+' .fi-callout.fi-color-warning[role="status"]';
                await page.waitForSelector(warning+' .fi-callout-icon', {visible:true});
                assert(await page.$eval(warning+' .fi-callout-heading', el => el.innerText.includes('Apenas um serviço compatível com a seleção atual.')));
                assert.equal(await page.$eval(warning+' .fi-callout-description', el => el.innerText.trim()), 'Para consultar outros serviços, altere o equipamento.');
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
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png',fullPage:stage === 'concluido'});
                if (stage !== 'concluido') {
                    await page.keyboard.press('Escape');
                    await page.waitForSelector('.fi-modal-open .fi-modal-window', {hidden:true});
                }
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (itemsTab) {
                await page.waitForSelector('.case-items-table td.ci-actions', {visible:true});
                assert(await page.$$eval('.case-items-table .ci-actions', cells => cells.every(cell => {
                    const style = getComputedStyle(cell);
                    return style.position === 'sticky' && !style.backgroundColor.startsWith('rgba(')
                        && cell.getBoundingClientRect().right <= innerWidth;
                })), 'As ações devem ter fundo opaco e permanecer dentro da tela.');
            }
            if (stage.startsWith('proposta')) {
                const editing = !!(await page.$('[data-proposal-editor]'));
                assert.equal(await page.$('.case-proposal .fi-tabs'), null);
                assert(await page.$(areas+' [data-proposal-information] > a[href*="subaba=informacoes"]'));
                assert(await page.$(areas+' [data-proposal-preview] > a[href*="subaba=visualizar"]'));
                assert.deepEqual(await page.$$eval(areas+' a[aria-current]', links => links.map(el => el.textContent.trim())),
                    [editing ? 'Informações' : 'Visualizar']);
            }
            if (stage === 'itens-equipamentos') {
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
            if (stage === 'proposta-padroes') {
                const tech = 'textarea[id="form.technical_scope"]';
                const general = 'textarea[id="form.general_conditions"]';
                const modal = '.fi-modal-open .fi-modal-window';
                const clickLabel = async (parent, text) => {
                    const button = await page.evaluateHandle((selector, label) => {
                        const element = document.querySelector(selector);
                        const scope = element.closest('[data-field-wrapper]') ?? element;
                        return [...scope.querySelectorAll('button')].find(el => el.innerText.trim() === label);
                    }, parent, text);
                    assert(button.asElement(), text);
                    await button.asElement().evaluate(el => el.scrollIntoView({block:'center'}));
                    await button.asElement().asLocator().click();
                };
                await page.waitForSelector(tech, {visible:true});
                const pending = '[data-proposal-readiness] [data-pending-field]';
                const statuses = async selector => page.$eval(selector+' [data-condition-status]', el => el.innerText.trim());
                assert.equal(await statuses('#case-scope'), 'Preenchimento obrigatório');
                assert.equal(await statuses('#case-general'), 'Preenchimento obrigatório');
                assert.equal((await page.$$(pending)).length, 2);
                await page.screenshot({path:output+'/pendencias-'+width+'.png'});
                const activate = async selector => {
                    if (width !== 390) return page.locator(selector).click();
                    await page.$eval(selector, el => el.scrollIntoView({block:'center'}));
                    await page.tap(selector);
                };
                await activate('#case-scope .fi-section-header');
                await page.waitForSelector(tech, {hidden:true});
                await activate('[data-pending-field="technical_scope"]');
                await page.waitForFunction(sel => document.querySelector(sel) === document.activeElement, {}, tech);
                assert.equal(await statuses('#case-commercial-extra'), 'Opcional');
                await activate('#case-commercial-extra .fi-section-header');
                await page.waitForSelector('input[id="form.purchase_order_reference"]', {visible:true});
                await page.$eval('#case-commercial-extra', async section => {
                    await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
                    await Promise.allSettled(section.getAnimations({subtree:true}).map(a => a.finished));
                });
                const checkHelp = async (name, label, field, expected) => {
                    const help = 'button[aria-label="' + label + '"]';
                    await page.$eval(help, el => el.scrollIntoView({block:'center'}));
                    await page.waitForFunction(selector => {
                        const el = document.querySelector(selector);
                        const rect = el.getBoundingClientRect();
                        return el.contains(document.elementFromPoint(rect.x + rect.width / 2, rect.y + rect.height / 2));
                    }, {}, help);
                    if (width === 390) {
                        await page.tap(help);
                    } else if (width === 820) {
                        await page.focus(field);
                        await page.keyboard.down('Shift');
                        await page.keyboard.press('Tab');
                        await page.keyboard.up('Shift');
                        assert(await page.$eval(help, el => el === document.activeElement));
                    } else {
                        await page.hover(help);
                    }
                    const tooltip = '[role="tooltip"][data-state="visible"]';
                    await page.waitForFunction(selector => {
                        const el = document.querySelector(selector);
                        return el && getComputedStyle(el).opacity === '1';
                    }, {}, tooltip).catch(async error => {
                        await page.screenshot({path:output+'/dica-falha-'+width+'.png'});
                        throw new Error('Dica ausente em ' + name + ' ' + width + ': ' + await page.evaluate(() => document.activeElement?.outerHTML.slice(0,90)), {cause:error});
                    });
                    assert.match(await page.$eval(tooltip, el => el.innerText), expected);
                    await page.screenshot({path:output+'/'+name+'-'+width+'.png'});
                    if (width === 390) await page.tap(field);
                    else await page.click(field);
                    await page.waitForSelector('[role="tooltip"]', {hidden:true});
                };
                await checkHelp('ordem-compra', 'Como preencher a ordem de compra do cliente',
                    'input[id="form.purchase_order_reference"]', /OC-2026-015.*deixe o campo em branco/s);
                await checkHelp('faturamento', 'Como preencher as instruções de faturamento',
                    'textarea[id="form.billing_instructions"]', /emissão da nota fiscal.*empresa responsável pelo faturamento.*Este texto será exibido na proposta enviada ao cliente/s);
                await checkHelp('outras-condicoes', 'Como preencher outras condições comerciais',
                    'textarea[id="form.commercial_conditions"]', /descontos condicionais, cobranças extras.*Este texto será exibido na proposta enviada ao cliente/s);
                assert(await page.$('a[href$="/settings/proposal-defaults"][target="_blank"]'));
                await page.type(general, 'Manter até confirmar');
                assert(!await page.$eval('#case-scope', el => el.innerText.includes('Inserir padrão no cursor')));
                await page.type(tech, 'Texto de trabalho');
                await page.waitForFunction(sel => !document.querySelector(sel), {}, pending);
                assert.equal(await statuses('#case-general'), 'Personalizado');
                assert(await page.$eval('[data-proposal-readiness] h2', el => el.innerText === 'Proposta pronta para conferência'));
                await clickLabel(tech, 'Restaurar padrão');
                await page.waitForSelector(modal, {visible:true});
                await clickLabel(modal, 'Substituir texto');
                await page.waitForSelector(modal, {hidden:true});
                await page.waitForNetworkIdle();
                assert.equal(await page.$eval(tech, el => el.value), 'Técnica atual');
                await clickLabel(general, 'Restaurar padrão');
                await page.waitForSelector(modal, {visible:true});
                await page.keyboard.press('Escape');
                await page.waitForSelector(modal, {hidden:true});
                await page.waitForNetworkIdle();
                assert.equal(await page.$eval(general, el => el.value), 'Manter até confirmar');
                await clickLabel(general, 'Restaurar padrão');
                await page.waitForSelector(modal, {visible:true});
                await clickLabel(modal, 'Substituir texto');
                await page.waitForSelector(modal, {hidden:true});
                await page.waitForFunction(sel => document.querySelector(sel).value === 'Geral atual', {}, general);
                assert.equal(await page.$eval(tech, el => el.value), 'Técnica atual');
                await page.$eval('#case-scope', el => el.scrollIntoView({block:'start'}));
                await page.waitForNetworkIdle();
                assert(await page.$eval('#case-scope', el => el.getBoundingClientRect().top >= document.querySelector('.fi-page .fi-header').getBoundingClientRect().bottom));
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png'});
                assert.equal(await statuses('#case-general'), 'Padrão da empresa');
                assert.equal(await statuses('#case-scope'), 'Padrão da empresa');
                const fields = ['delivery_terms', 'payment_terms', 'valid_until'];
                assert.deepEqual(await page.$$eval('#case-terms :is(input, textarea)[id]', els => els.map(el => el.id)), fields.map(field => 'form.' + field));
                await page.$eval('#case-terms', el => el.scrollIntoView({block:'start'}));
                await page.waitForNetworkIdle();
                assert(await page.$eval('#case-terms', el => el.innerText.includes('Condições comerciais')
                    && el.getBoundingClientRect().top >= document.querySelector('.fi-page .fi-header').getBoundingClientRect().bottom));
                await page.screenshot({path:output+'/comerciais-'+width+'.png'});
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (stage === 'proposta-informacoes' || stage === 'proposta-retorno') {
                const preview = areas+' [data-proposal-preview] > a';
                const modal = '[data-discard-changes].fi-modal-open .fi-modal-window';
                const contact = areas+' [data-proposal-destination="atendimento"] > a';
                const items = 'a[data-proposal-destination="itens"]';
                const field = 'input[id="form.valid_until"]';
                const table = '[data-proposal-editor] [data-proposal-items]';
                const navigate = async selector => {
                    try {
                        await Promise.all([page.waitForNavigation({waitUntil:'networkidle0', timeout:15000}), page.locator(selector).click()]);
                    } catch (error) {
                        throw new Error('Falha ao navegar por '+selector+' em '+width+'px', {cause:error});
                    }
                };
                const settleLayout = () => page.evaluate(async () => {
                    await document.fonts.ready;
                    await new Promise(resolve => requestAnimationFrame(resolve));
                    await Promise.allSettled(document.getAnimations()
                        .filter(animation => Number.isFinite(animation.effect?.getComputedTiming().endTime))
                        .map(animation => animation.finished));
                });
                const changeDate = async () => {
                    await page.$eval(field, el => {
                        el.value = el.value === '2029-12-21' ? '2029-12-22' : '2029-12-21';
                        el.dispatchEvent(new Event('input', {bubbles:true}));
                        el.dispatchEvent(new Event('change', {bubbles:true}));
                    });
                    return page.$eval(field, e => e.value);
                };
                await page.waitForSelector(table, {visible:true});
                const heading = await page.$eval('h1.fi-header-heading', el => {
                    const badge = el.querySelector('.fi-badge');
                    const title = badge.previousElementSibling.getBoundingClientRect();
                    const rect = badge.getBoundingClientRect();
                    return {
                        label: badge.innerText.trim(),
                        fits: rect.right <= innerWidth && (rect.left >= title.right || rect.top >= title.bottom),
                    };
                });
                assert.deepEqual(heading, {label:'Proposta em rascunho', fits:true});
                assert.equal(await page.$eval('.fi-header-subheading', el => el.innerText.trim()), 'Cliente: Cliente fictício CT-03');
                assert.equal(await page.$('[data-proposal-editor] :is([aria-label="Dados do atendimento"], [data-proposal-destination="atendimento"])'), null);
                assert(await page.$eval(table, el => el.scrollWidth <= el.clientWidth), 'Resumo de itens ultrapassa o cartão');
                await openMenu();
                const caption = tab+' .fi-sidebar-item-label';
                assert(await page.$eval(caption, el => el.innerText.trim() === 'Equipamentos e serviços'
                    && el.scrollWidth <= el.clientWidth && el.scrollHeight <= el.clientHeight));
                if (mobile) {
                    await page.keyboard.press('Escape');
                    await page.waitForFunction(() => document.querySelector('#fi-main-sidebar').getBoundingClientRect().right <= 0);
                    await page.waitForSelector('.fi-sidebar-close-overlay', {hidden:true});
                }
                await settleLayout();
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                assert(await page.$eval(table, el => {
                    const items = el.getBoundingClientRect();
                    const totals = document.querySelector('.send-proposal-totals').getBoundingClientRect();
                    const terms = document.querySelector('#case-scope').getBoundingClientRect();
                    return items.bottom <= totals.top && totals.bottom <= terms.top;
                }), 'Resumo financeiro deve ficar entre Equipamentos e serviços e Escopo e condições');
                assert.equal(await page.$('.proposal-paper'), null);
                assert.equal(await page.$$eval('[data-discard-changes]', els => els.length), 1);
                assert.equal(await page.$(table+' :is(input,select,textarea), #case-item-drawer, [aria-label="Editar item 01"]'), null);
                assert.equal(await page.$('[id="form.customer_id"],[id="form.customer_contact_id"],[id="form.default_mode"]'), null);
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png',fullPage:true});
                const reviewer = 'input[id="form.reviewer_name"]';
                await page.waitForSelector(reviewer, {visible:true});
                assert(await page.$eval(reviewer, el => el.value.trim() && !el.required && !el.readOnly && !el.disabled));
                await page.focus(reviewer);
                await page.keyboard.press('End');
                await page.keyboard.type(' Silva');
                const editedName = await page.$eval(reviewer, el => el.value);
                assert(editedName.includes(' Silva'));
                const value = await changeDate();
                for (const link of [preview, contact, items]) {
                    if (link !== items) await openMenu();
                    await page.focus(link);
                    await page.keyboard.press('Enter');
                    await page.waitForSelector(modal, {visible:true});
                    const label = link === preview ? 'Salvar e visualizar' : 'Salvar e continuar';
                    assert(await page.$eval(modal, (el, label) => el.innerText.includes(label), label));
                    if (link === items) {
                        await settleLayout();
                        await page.screenshot({path:output+'/'+stage+'-confirmacao-'+width+'.png'});
                    }
                    await page.keyboard.press('Escape');
                    await page.waitForSelector(modal, {hidden:true});
                    assert.equal(await page.$eval(field, e => e.value), value);
                    assert.equal(await page.$eval(reviewer, e => e.value), editedName);
                    if (link !== items) await openMenu();
                    await page.locator(link).click();
                    await page.locator(modal+' button.fi-btn:not(.fi-color-danger):not(.fi-color-primary)').click();
                    await page.waitForSelector(modal, {hidden:true});
                    assert.equal(await page.$eval(field, e => e.value), value);
                }
                if (stage === 'proposta-informacoes') {
                    await page.locator(items).click();
                    await navigate(modal+' button.fi-color-danger');
                    assert.equal(new URL(page.url()).searchParams.get('aba'), 'itens');
                    assert.equal(new URL(page.url()).searchParams.get('retorno'), 'proposta');
                    await page.goto('https://localhost/fixture?aba=proposta', {waitUntil:'networkidle0'});
                    await openMenu();
                    await navigate(preview);
                    assert.equal(new URL(page.url()).searchParams.get('subaba'), 'visualizar');
                } else {
                    await page.locator(items).click();
                    await page.waitForSelector(modal, {visible:true});
                    await navigate(modal+' ::-p-text(Salvar e continuar)');
                    assert.equal(new URL(page.url()).searchParams.get('aba'), 'itens');
                    await page.locator('[aria-label="Editar item 01"]').click();
                    const drawer = '#case-item-drawer.fi-modal-open';
                    const price = drawer+' input[id$=".unit_price"]';
                    await page.waitForSelector(price, {visible:true});
                    await settleLayout();
                    const footer = drawer+' .send-details-footer';
                    const buttons = await page.$$eval(footer+' button', nodes => nodes.map(el => {
                        const {left, right, top, bottom} = el.getBoundingClientRect();
                        return {label:el.innerText.trim(), left, right, top, bottom, fits:el.scrollWidth <= el.clientWidth};
                    }));
                    assert.deepEqual(buttons.map(b => b.label), ['Cancelar', 'Salvar item', 'Salvar e voltar à proposta']);
                    assert(buttons.every(b => b.fits && b.left >= 0 && b.right <= width && b.bottom <= height));
                    const [cancel, save, back] = buttons;
                    assert(cancel.right < save.left);
                    if (width <= 512) {
                        assert(back.top > save.bottom && back.left === cancel.left && back.right === save.right);
                    } else {
                        assert.equal(back.top, save.top);
                        assert(back.left > save.right && back.left - save.right < save.left - cancel.right);
                    }
                    await page.screenshot({path:output+'/editar-item-rodape-'+width+'.png'});
                    await page.$eval(price, el => {el.focus(); el.select();});
                    const unitPrice = width === 820 ? '170,00' : '180,00';
                    await page.keyboard.type(unitPrice);
                    await page.keyboard.press('Tab');
                    await page.waitForNetworkIdle();
                    await navigate(drawer+' ::-p-text(Salvar e voltar à proposta)');
                    assert.equal(new URL(page.url()).searchParams.get('subaba'), 'informacoes');
                    assert.equal(await page.$eval(field, el => el.value), value);
                    assert(await page.$eval(table, (el, total) => el.innerText.includes(total), width === 820 ? '3.300,00' : '3.500,00'));
                    if (!mobile) {
                        await page.$eval(table, el => el.scrollIntoView({block:'center'}));
                        await settleLayout();
                        await page.screenshot({path:output+'/proposta-atualizada-'+width+'.png'});
                    }
                    await openMenu();
                    await navigate(contact);
                    assert.equal(new URL(page.url()).searchParams.get('aba'), 'atendimento');
                    assert.equal(new URL(page.url()).searchParams.get('retorno'), 'proposta');
                    assert.equal(await page.$('[id="form.customer_contact_id"]'), null);
                    await settleLayout();
                    await page.screenshot({path:output+'/atendimento-proposta-'+width+'.png',fullPage:mobile});
                    const editContact = '.case-customer-actions ' + (width < 640 ? '.fi-icon-btn' : '.fi-btn') + '[href$="#case-contact"]';
                    assert(await page.$eval(editContact, el => el.href.includes('retorno=proposta') && !el.closest('[inert]')));
                    await navigate(editContact);
                    assert(await page.$('[id="form.customer_contact_id"]'));
                    assert.equal(await page.$(field), null);
                    assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                    if (!mobile) await openMenu();
                    await settleLayout();
                    await page.screenshot({path:output+'/solicitante-'+width+'.png',fullPage:mobile});
                    await navigate('button ::-p-text(Salvar e voltar à proposta)');
                    assert.equal(new URL(page.url()).searchParams.get('subaba'), 'informacoes');
                    assert.equal(await page.$eval(field, el => el.value), value);
                }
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
                const folios = await page.$$eval('.proposal-paper', papers =>
                    papers.map(paper => paper.querySelector('[data-folio]').textContent));
                assert.deepEqual(folios, folios.map((_, index) => (index + 1) + '/' + folios.length));
                if (!order) {
                    const banners = await page.$$eval('.proposal-paper .pp-banner > span', nodes =>
                        nodes.map(node => node.textContent.replace(/\s+/g, ' ').trim()));
                    assert.deepEqual(banners, folios.map(folio => 'FM-COM-001 | Rev. 00 | Folha ' + folio));
                }
                if (stage === 'proposta-textos') {
                    assert(await page.$eval('.pp-total > span', el =>
                        el.textContent.includes('A'.repeat(255)) && el.scrollWidth <= el.clientWidth &&
                        el.getBoundingClientRect().right <= el.nextElementSibling.getBoundingClientRect().left + 1));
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
                        (!paper.querySelector('.pp-total') || Math.abs(paper.querySelector('.pp-total').getBoundingClientRect().top -
                            paper.querySelector('table').getBoundingClientRect().bottom) < 1);
                }), 'A4 geometry differs from reference: ' + stage);

                const rowCount = (await page.$$('.proposal-paper tbody tr')).length;
                if (order) {
                    assert.equal(rowCount, count * 20);
                    if (['os-rascunho', 'os-liberada'].includes(stage)) {
                        const reviewers = await page.$$eval('.order-paper .pp-client b:last-child', nodes => nodes.map(node => node.textContent.trim()));
                        assert.deepEqual(reviewers, Array(count).fill('Ana Farias'));
                    }
                } else {
                    assert.equal((await page.$$('.proposal-paper .pp-sign')).length, 1);
                    assert(await page.$$eval('.proposal-paper', papers => papers.every(p => p.offsetHeight <= 1123)));
                    if (stage === 'proposta-compacta') {
                        assert(rowCount >= 2 && rowCount < 12);
                        assert.equal((await page.$$('.proposal-paper tbody tr:not([aria-hidden])')).length, 2);
                        assert.equal(await page.$eval('.pp-technical', el => el.textContent), 'Condição técnica.\n'.repeat(16)+'Fim do escopo');
                    } else if (stage === 'proposta-longa') {
                        assert.equal(rowCount, 30);
                    } else {
                        assert(rowCount > 1 && rowCount <= 12);
                        assert.equal((await page.$$('.proposal-paper tbody tr:not([aria-hidden])')).length, 1);
                    }
                }
                assert.equal(await page.$eval(areas + ' [aria-current]', a => a.textContent.trim()), 'Visualizar');
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                await page.waitForNetworkIdle();
                await settleMenu();
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png',fullPage:true});
                if (order) {
                    await page.locator('[data-sheet-zoom]').click();
                    await page.waitForSelector('[data-sheet-zoom][aria-pressed=true]');
                    assert(await page.$eval('.proposal-scroll', e => e.scrollWidth > e.clientWidth));
                    await page.locator('[data-sheet-zoom]').click();
                    assert(await fitsPage(), 'A OS deve voltar à largura da ficha ao sair do zoom');
                } else {
                    assert.equal(await page.$('[data-sheet-zoom]'), null);
                    assert(await page.$(areas+' [data-proposal-information] > a[href*="subaba=informacoes"]'));
                }
                if (order && stage !== 'os-rascunho') {
                    if (stage === 'os-liberada') assert.equal(await page.$('.proposal-view [aria-label="Editar planejamento"]'), null);
                    else assert(await page.$('.order-paper'));
                    await page.close();
                    continue;
                }
                if (order) assert(await page.$(areas+' a[href*="aba=os"][href*="subaba=informacoes"]'));
                await page.locator('.case-advance-button button.fi-btn').click();
                await page.waitForSelector('.fi-modal-open .fi-modal-window', {visible:true});
                await page.keyboard.press('Escape');
                await page.waitForSelector('.fi-modal-open .fi-modal-window', {hidden:true});
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (stage === 'resumo-execucao') {
                const text = await page.$eval('[data-case-summary]', element => element.innerText);
                for (const label of ['Serviços executados', '1 de 2', 'Certificados publicados', '0 de 1', 'Equipamentos a devolver']) {
                    assert(text.includes(label), label);
                }
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                await page.waitForNetworkIdle();
                await page.screenshot({path:output+'/execucao-'+width+'.png',fullPage:true});
                await page.close();
                continue;
            }
            if (stage === 'anexos') {
                const file = 'a[href*="/private-files/"]';
                assert.equal(await page.$eval(file, el => el.innerText.trim()), 'Pedido de compra.pdf');
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                await page.screenshot({path:output+'/documentos-'+width+'.png',fullPage:true});
                assert(await page.$(file));
                await page.locator('::-p-text(Anexar arquivo)').click();
                await page.waitForSelector('.fi-modal-open input[type="file"]');
                await page.waitForNetworkIdle();
                await page.screenshot({path:output+'/anexar-'+width+'.png'});
                await page.keyboard.press('Escape');
                await page.waitForSelector('.fi-modal-open .fi-modal-window', {hidden:true});
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (stage === 'cliente') {
                if (!mobile) await openMenu();
                assert(await page.$(areas + ' a[aria-current="page"][href*="aba=cliente"]'));
                const details = '[data-customer-details]';
                assert(await page.$eval(details, el => el.innerText.includes('Solicitante deste atendimento')));
                for (const href of ['tel:+551133334444', 'mailto:ana@example.test', 'tel:+551133335555', 'mailto:porto@example.test']) {
                    assert(await page.$(details + ' a[href="' + href + '"]'));
                }
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                if (!mobile) await page.screenshot({path:output+'/menu-cliente-'+width+'.png'});
                await page.screenshot({path:output+'/cliente-'+width+'.png',fullPage:true});
                for (const [label, field] of [['Editar cadastro','legal_name'], ['Editar contato','name'], ['Editar instalação','name']]) {
                    await page.locator(details + ' button ::-p-text(' + label + ')').click();
                    const input = '.fi-modal-open input[id$=".' + field + '"]';
                    await page.waitForSelector(input, {visible:true});
                    await page.waitForNetworkIdle();
                    assert(await page.$eval('.fi-modal-open .fi-modal-window', el => el.scrollWidth <= el.clientWidth));
                    if (field === 'legal_name') {
                        await page.screenshot({path:output+'/editar-cliente-'+width+'.png'});
                        await page.locator(input).fill('Nome provisório');
                        await page.keyboard.press('Escape');
                        await page.waitForFunction(() => document.body.innerText.includes('Descartar alterações?'));
                        await page.locator('button ::-p-text(Continuar editando)').click();
                        await page.waitForSelector(input, {visible:true});
                        await page.waitForNetworkIdle();
                        assert.equal(await page.$eval(input, el => el.value), 'Nome provisório');
                        await page.keyboard.press('Escape');
                        await page.locator('button ::-p-text(Descartar alterações)').click();
                    } else {
                        await page.keyboard.press('Escape');
                    }
                    await page.waitForSelector('.fi-modal-open .fi-modal-window', {hidden:true});
                    await page.waitForNetworkIdle();
                }
                assert(await page.$eval(details, el => el.innerText.includes('Brisa Naval Engenharia Ltda.')));
                if (width === selectedSizes.at(-1)[0]) {
                    await page.locator(details + ' button ::-p-text(Editar contato)').click();
                    const field = '.fi-modal-open input[id$=".position"]';
                    await page.waitForSelector(field, {visible:true});
                    await page.locator(field).fill('Compras e contratos');
                    await page.locator('.fi-modal-open button ::-p-text(Salvar contato)').click();
                    await page.waitForSelector('.fi-modal-open .fi-modal-window', {hidden:true});
                    await page.waitForFunction(() => document.querySelector('[data-customer-details]').innerText.includes('Compras e contratos'));
                }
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
                const sections = ['Fluxo', 'Atendimento', ...(itemsTab ? [] : ['Resumo', 'Cliente']), 'Equipamentos e serviços', 'Proposta', 'Ordem de serviço', 'Recebimentos e devoluções', 'Execução', 'Documentos', 'Histórico'];
                assert.deepEqual(await page.$$eval(areas + ' a', links => links.map(a => a.innerText.trim())),
                    stage.endsWith('pedido') ? sections.filter(label => label !== 'Execução') : sections);
                assert.equal(await page.$eval(areas + ' [aria-current="page"]', e => e.innerText.trim()), itemsTab ? 'Equipamentos e serviços' : 'Resumo');
                if (itemsTab) {
                    assert.equal(await page.$$eval('.case-items-table tbody tr', rows => rows.length), stage === 'itens' ? 1 : 2);
                    assert(await page.$$eval('.ci-item-name', labels => labels.every(label => label.offsetHeight <= 24)));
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
                    assert(await page.$('[data-case-summary] a[href*="subaba=visualizar"]'));
                    assert(await page.$('[data-case-summary] a[href*="aba=os"]'));
                }
                await page.focus(areas + ' a');
                await page.keyboard.press('Tab');
                assert(await page.evaluate(selector => document.activeElement.matches(selector), areas + ' a[href*="aba=atendimento"]'));
                if (!itemsTab) {
                    await page.keyboard.press('Tab');
                    assert(await page.evaluate(selector => document.activeElement.matches(selector), areas + ' a[aria-current="page"][href*="aba=atendimento"]'));
                    await page.keyboard.press('Tab');
                    assert(await page.evaluate(selector => document.activeElement.matches(selector), areas + ' a[href*="aba=cliente"]'));
                }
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
                await page.evaluate(async () => {
                    const sidebar = document.querySelector('#fi-main-sidebar');
                    await Promise.allSettled(sidebar.getAnimations({subtree:true}).map(animation => animation.finished));
                    await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
                });
            }
            if (['pedido', 'liberada'].includes(stage)) {
                const blocks = ['Informações do atendimento', 'Equipamentos e serviços'];
                if (stage === 'pedido') blocks.push('Observações gerais');
                if (stage === 'liberada') blocks.push('Proposta comercial', 'Ordem de serviço');
                assert.deepEqual(await page.$$eval('[data-case-summary] .fi-section-header-heading', nodes => nodes.map(n => n.innerText.trim())), blocks);
                assert(await page.$$eval('[data-case-summary] .fi-section, [data-case-summary] .fi-section-header-after-ctn', nodes =>
                    nodes.every(el => el.getBoundingClientRect().right <= innerWidth - 12 && el.getBoundingClientRect().left >= 12)
                ), 'Cartão ou ação do resumo fora da margem em '+width+'px');
                assert.equal(await page.$('[data-case-summary] form, [data-case-summary] input, [data-case-summary] textarea'), null);
                assert.equal(await page.$('.fi-main .fi-collapsed'), null);
                assert(!await page.evaluate(() => document.body.innerText.includes('Pedido e anexos')));
            }
            await page.screenshot({path:output+'/'+stage+'-'+width+'.png',fullPage:['liberada','pedido'].includes(stage) || mobile});
            if (stage === 'pedido') {
                assert.equal(await page.$('[data-request-editor]'), null);
                assert.equal(await page.$('[data-customer-details]'), null);
                assert(await page.$('.case-customer-actions [aria-label="Editar solicitante e local"]'));
                assert.equal(await page.$('a[href*="/private-files/"]'), null);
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
                const summary = '[aria-label="Ver detalhes do item 01"]';
                await page.locator(summary).click();
                await page.waitForSelector('#case-item-details.fi-modal-open .fi-modal-window', {visible:true});
                await page.keyboard.press('Escape');
                await page.waitForSelector('#case-item-details', {hidden:true});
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
    } catch (error) {
        console.error(error);
        process.exitCode = 1;
    } finally {
        reader.close();
        process.stdin.destroy();
        await browser.close();
    }
})().catch(error=>{console.error(error);process.exitCode=1;});
