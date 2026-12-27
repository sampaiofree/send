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
    const receiptSelection = stage === 'recibos-emissao';
    const receiptList = stage === 'recibos-lista';
    const rendersNavigation = stage === 'proposta-retorno' || receiptSelection || stage === 'editar-equipamento';
    const operations = ['recebimento', 'certificados', 'recibos-emissao', 'recibos-lista'].includes(stage);
    const output = process.env.CASE_CAPTURE_DIR || (stage === 'itens-tipo' ? 'docs/evidencias/DEV-029A.2/cadastro-rapido'
        : stage === 'modalidade-equipamentos' ? 'docs/evidencias/Servicos-e-equipamentos/modalidade-equipamentos'
        : stage === 'adicionar-equipamento' ? 'docs/evidencias/Servicos-e-equipamentos/adicionar'
        : stage === 'vinculo-sem-entrada' ? 'docs/evidencias/Servicos-e-equipamentos/vinculo-sem-entrada'
        : stage === 'receber-servico' ? 'docs/evidencias/Servicos-e-equipamentos/recebimento'
        : stage === 'itens-cadastro-tecnico' ? 'docs/evidencias/DEV-011/cadastro-tecnico'
        : stage === 'editar-equipamento' ? 'docs/evidencias/DEV-011/edicao-atendimento'
        : stage.startsWith('execucao-') ? 'docs/evidencias/Execucao-de-servicos'
        : 'docs/evidencias/DEV-ATD/' + (operations ? 'operacao' : order ? 'os' : sheet ? 'abas-proposta' : 'proposta'));
    fs.mkdirSync(output, {recursive: true});
    const browser = await puppeteer.launch({ headless: true });
    try {
        const sizes = [[1366,768],[820,1024],[390,844]];
        if (stage === 'lista-etapas') sizes.push([1280,800], [1024,768], [360,800]);
        // Only the desktop editor saves changes. Use the shared initial revision before that save.
        if (stage === 'editor' || stage === 'itens-preco-revisao') sizes.push(sizes.shift());
        if (stage === 'proposta' || stage === 'os-liberada') sizes.push([1920,1080]);
        const selectedSizes = sizes.filter(([width]) =>
            !process.env.CASE_CAPTURE_WIDTH || width === Number(process.env.CASE_CAPTURE_WIDTH));
        assert(selectedSizes.length, 'Largura de captura inválida');
        for (const [width,height] of selectedSizes) {
            const page = await browser.newPage();
            page.setDefaultTimeout(stage === 'proposta-retorno' ? 15000 : 8000);
            const nativeDialogs = [];
            const editorErrors = [];
            if (['editor', 'proposta-cancelar', 'proposta-cancelada', 'resposta', 'resposta-revisao', 'itens-preco-revisao', 'proposta-revisao-preco'].includes(stage)) page.on('pageerror', error => editorErrors.push(error.message));
            let delayReceiptExit = false;
            let draftHtml;
            let simulateChangedDraft = width === 820;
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
                if (stage === 'editor' && url.pathname.startsWith('/certificate-drafts/')) {
                    assert.equal(url.searchParams.get('revision'), '0');
                    responses = responses.then(async () => {
                        console.log(JSON.stringify({preview: url.pathname + url.search}));
                        const {body, revision} = JSON.parse((await lines.next()).value);
                        draftHtml = body;
                        const fingerprint = simulateChangedDraft ? 'changed' : revision;
                        simulateChangedDraft = false;
                        await request.respond({contentType: 'text/html; charset=utf-8', headers: {'X-Certificate-Draft': fingerprint}, body});
                    });
                    return;
                }
                if (request.method() === 'POST') {
                    responses = responses.then(async () => {
                        console.log(request.postData());
                        const body = (await lines.next()).value;
                        await request.respond({contentType: 'application/json', body});
                    });
                    return;
                }
                if (request.isNavigationRequest()) {
                    if (rendersNavigation) {
                        responses = responses.then(async () => {
                            console.log(JSON.stringify({navigate: url.pathname === '/fixture' ? html : url.pathname + url.search}));
                            const body = JSON.parse((await lines.next()).value);
                            if (delayReceiptExit) await new Promise(resolve => setTimeout(resolve, 1400));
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
            async function rowMenu(tag = null, keyboard = true) {
                const trigger = await page.evaluateHandle(tag => {
                    if (!tag) return document.querySelector('.case-items-table [data-item-actions]');
                    const row = [...document.querySelectorAll('tr.fi-ta-row')].find(el => el.innerText.includes(tag));
                    return row.querySelector('[data-equipment-actions]');
                }, tag);
                assert.equal(await trigger.evaluate(el => el.innerText.trim()), 'Ações');
                if (keyboard) {
                    await trigger.asElement().focus();
                    await page.keyboard.press('Enter');
                } else {
                    await page.locator('.case-items-table [data-item-actions]').click();
                }
                const panel = '#' + await trigger.evaluate(el => el.getAttribute('aria-controls'));
                await page.waitForFunction((selector, keyboard) => {
                    const menu = document.querySelector(selector);
                    return menu?.offsetWidth && (!keyboard || menu.contains(document.activeElement)) && getComputedStyle(menu).opacity === '1';
                }, {}, panel, keyboard);
                assert(await page.$eval(panel, menu => {
                    const rect = menu.getBoundingClientRect();
                    return rect.left >= 0 && rect.right <= innerWidth && rect.top >= 0 && rect.bottom <= innerHeight
                        && [...menu.querySelectorAll('[role="menuitem"]')].filter(el => el.offsetWidth).every(el => {
                            const box = el.getBoundingClientRect();
                            return el.contains(document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2));
                        });
                }), 'O menu da linha deve ficar visível e acessível por inteiro.');
                return panel;
            }
            async function editFirstItem() {
                const panel = await rowMenu(null, false);
                await page.locator(panel+' [aria-label="Editar item 01"]').click();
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
            if (stage === 'editar-equipamento') {
                await settleMenu();
                const menu = await rowMenu('PRESS-23');
                const content = await page.$eval(menu, el => el.innerText);
                assert(content.includes('Editar equipamento') && content.includes('Remover do atendimento'));
                assert(!content.includes('Especificações técnicas'));
                await page.screenshot({path:output+'/menu-'+width+'.png'});
                await page.locator(menu+' ::-p-text(Editar equipamento)').click();
                const upper = '.send-numeric-range input[id$=".to"]';
                await page.waitForSelector(upper, {visible:true});
                await page.waitForNetworkIdle();
                assert.equal(await page.$eval(upper, el => el.value), '300');
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                await page.screenshot({path:output+'/editar-'+width+'.png'});
                await page.$eval(upper, el => el.closest('.fi-section').scrollIntoView({block:'center',behavior:'instant'}));
                await page.screenshot({path:output+'/tecnica-'+width+'.png'});
                const cancel = 'a.fi-btn[href*="subaba=recebimento"]';
                const discard = '[data-discard-changes].fi-modal-open .fi-modal-window';
                assert.equal((await page.$$('[data-discard-changes]')).length, 1);
                if (width === 1366) {
                    await page.locator(cancel).click();
                } else {
                    await page.locator(upper).fill('280');
                    for (const action of ['continue', 'escape']) {
                        await page.locator(cancel).click();
                        await page.waitForSelector(discard, {visible:true});
                        if (action === 'escape') await page.keyboard.press('Escape');
                        else await page.locator(discard+' .fi-modal-footer button:not(.fi-color-danger)').click();
                        await page.waitForSelector(discard, {hidden:true});
                        assert.equal(await page.$eval(upper, el => el.value), '280');
                    }
                    if (width === 820) {
                        delayReceiptExit = true;
                        await page.locator(cancel).click();
                        await page.locator(discard+' .fi-btn.fi-color-danger').click();
                    } else {
                        await page.locator('button ::-p-text(Salvar alterações)').click();
                    }
                }
                await page.waitForSelector('[data-equipment-actions]', {visible:true});
                await page.waitForNetworkIdle();
                assert(page.url().includes('subaba=recebimento'));
                await page.waitForFunction(() => !document.querySelector('.fi-no-notification'));
                const openRemoval = async () => {
                    const actions = await rowMenu('PRESS-23');
                    await page.locator(actions+' ::-p-text(Remover do atendimento)').click();
                    await page.waitForSelector('.fi-modal-open .fi-modal-footer .fi-btn.fi-color-danger', {visible:true});
                    await page.waitForNetworkIdle();
                    assert(await page.$eval('.fi-modal-open', el => el.innerText.includes('serviço continuará')));
                };
                await openRemoval();
                await page.screenshot({path:output+'/remover-'+width+'.png'});
                await page.keyboard.press('Escape');
                await page.waitForSelector('.fi-modal-open', {hidden:true});
                await page.waitForNetworkIdle();
                assert(await page.$('[data-equipment-actions]'));
                if (width === selectedSizes.at(-1)[0]) {
                    await openRemoval();
                    await page.locator('.fi-modal-open .fi-modal-footer .fi-btn.fi-color-danger').click();
                    await page.waitForFunction(() => !document.body.innerText.includes('PRESS-23') && document.body.innerText.includes('Equipamento removido do atendimento'));
                }
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (stage === 'documentos-servico') {
                await settleMenu();
                await page.evaluate(() => document.fonts.ready);
                const preview = '.fi-ta a[href$="origem=certificados#pdf"]';
                await page.waitForSelector(preview, {visible:true});
                const links = await page.$$eval('.fi-ta a[href*="/revisions/0/edit"]', nodes =>
                    nodes.filter(n => n.offsetWidth).map(n => [n.innerText.trim(), n.getBoundingClientRect().right]));
                assert.deepEqual(links.map(([label]) => label), ['Continuar edição', 'Visualizar']);
                assert(links.every(([, right]) => right <= width));
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png', fullPage:true});
                await page.close();
                continue;
            }
            if (stage === 'editor' || stage === 'especificacoes') {
                assert(await page.$(areas), 'Navegação do atendimento ausente em ' + stage);
                assert(await page.evaluate(() => !!window.Livewire && !!document.querySelector('link[rel=stylesheet][href*="theme-"]')?.sheet),
                    'Falha ao carregar recursos ' + await page.evaluate(() => JSON.stringify([...document.querySelectorAll('script[src],link[rel=stylesheet]')].map(n=>new URL(n.src || n.href).pathname))));
                await page.evaluate(() => document.fonts.ready);
                await settleMenu();
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                assert.equal(await page.$eval(areas + ' [aria-current="page"] .fi-sidebar-item-label', el => el.textContent.trim()), stage === 'editor' ? 'Dados gerais' : 'Certificados e laudos');
                assert.equal((await page.$$('[data-discard-changes]')).length, 1);
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png', fullPage:true});
                const editor = stage === 'editor';
                const field = editor ? 'input[id$=".procedure_code"]' : 'input[id*="specifications."]';
                const cancel = editor ? '.send-certificate-form a.fi-btn[href*="/certificates/queue"]' : 'a.fi-btn[href*="origem=certificados"]';
                const modal = '[data-discard-changes].fi-modal-open .fi-modal-window';
                async function switchSection(key) {
                    await openMenu();
                    const selector = areas + ' a[href="#' + key + '"]';
                    await page.focus(selector);
                    await page.keyboard.press('Enter');
                    await page.waitForSelector(selector + '[aria-current="page"]');
                    if (mobile) await page.waitForSelector('#fi-main-sidebar.fi-sidebar-open', {hidden: true});
                    assert.equal(await page.$(modal), null);
                }
                if (editor) {
                    assert(await page.evaluate(() => document.body.innerText.includes('Responsável pela elaboração')));
                    assert.equal(await page.$eval(cancel, el => el.innerText.trim()), 'Voltar à fila');
                    assert.equal(await page.$('iframe[title^="PDF da revisão"]'), null);
                    await switchSection('pdf');
                    const sheets = '[data-certificate-sheets]';
                    const zoom = '[data-sheet-zoom]';
                    if (width === 820) {
                        await page.waitForFunction(() => document.body.innerText.includes('Não foi possível exibir a prévia'));
                        assert.equal(await page.$eval(sheets, el => el.shadowRoot), null);
                        await page.locator('[data-certificate-retry]').click();
                    }
                    await page.waitForFunction(() => document.querySelector('[data-certificate-sheets]')?.shadowRoot?.querySelector('article')?.innerText.includes('MAN-DOC'));
                    await page.waitForSelector(zoom, {visible:true});
                    assert.equal(await page.$('iframe[title^="PDF da revisão"]'), null);
                    await page.waitForFunction(() => document.documentElement.scrollWidth <= innerWidth);
                    const fitted = await page.$eval(sheets, el => el.getBoundingClientRect().width);
                    await page.screenshot({path:output+'/previa-'+width+'.png', fullPage:true});
                    await page.locator(zoom).click();
                    assert.equal(await page.$eval(zoom, el => el.textContent.trim()), 'Ajustar à largura');
                    assert(await page.$eval(sheets, el => el.getBoundingClientRect().width) > fitted);
                    await page.locator(zoom).click();
                    assert.equal(await page.$eval(sheets, el => el.getBoundingClientRect().width), fitted);
                    if (width === 1366) {
                        const pagination = await page.evaluate(html => {
                            const draft = new DOMParser().parseFromString(html, 'text/html');
                            const rows = draft.querySelector('tbody');
                            const sample = rows.rows[0];
                            rows.replaceChildren();
                            for (let i = 1; i <= 100; i++) {
                                const row = sample.cloneNode(true);
                                row.cells[0].textContent = String(i);
                                rows.append(row);
                            }
                            const text = 'Observação com acentos e quebra de linha.\n'.repeat(280);
                            draft.querySelector('.manual').textContent = text;
                            const host = document.createElement('div');
                            document.body.append(host);
                            const root = host.attachShadow({mode: 'open'});
                            root.append(draft.querySelector('style'));
                            paginateCertificate(root, draft.body);
                            const pages = [...root.querySelectorAll('article')];
                            const result = {
                                multiple: pages.length > 2,
                                a4: pages.every(page => page.offsetHeight === pages[0].offsetHeight),
                                rows: [...root.querySelectorAll('tbody tr')].map(row => Number(row.cells[0].textContent)),
                                headers: root.querySelectorAll('thead').length > 1,
                                intact: [...root.querySelectorAll('.manual')].map(el => el.textContent).join('') === text,
                            };
                            host.remove();
                            return result;
                        }, draftHtml);
                        assert.deepEqual(pagination, {multiple:true, a4:true, rows:Array.from({length:100}, (_, i) => i+1), headers:true, intact:true});
                    }
                    await switchSection('historico');
                    await page.waitForFunction(() => document.body.innerText.includes('Histórico da revisão'));
                    await switchSection('procedimento');
                    await page.waitForSelector(field, {visible:true});
                    if (width === 1366) {
                        await page.screenshot({path:output+'/procedimento-1366.png'});
                        const temperature = 'input[id$=".temperature"]';
                        await page.locator(temperature).fill('erro');
                        await switchSection('pdf');
                        await page.locator('.send-certificate-form button[type="submit"]').click();
                        await page.waitForSelector('.send-certificate-form [data-validation-error]', {visible:true});
                        assert.equal(new URL(page.url()).hash, '#procedimento');
                        await page.locator(temperature).fill('24');
                        await switchSection('pdf');
                        await page.locator('.send-certificate-form button[type="submit"]').click();
                        await page.waitForFunction(() => document.querySelector('[data-certificate-sheets]')?.shadowRoot?.querySelector('.conditions')?.innerText.includes('24'));
                        await switchSection('procedimento');
                        assert.equal(await page.$eval(temperature, el => el.value), '24');
                    }
                }
                if (editor && width === 820) {
                    await page.focus(cancel);
                    await Promise.all([page.waitForNavigation(), page.keyboard.press('Enter')]);
                } else {
                    await page.locator(field).fill('42');
                    if (editor) {
                        await switchSection('padroes');
                        await page.waitForFunction(() => document.body.innerText.includes('Padrões e rastreabilidade'));
                        await switchSection('resultados');
                        await page.waitForFunction(() => document.body.innerText.includes('Pontos de medição'));
                        await switchSection('pdf');
                        await page.waitForFunction(() => document.body.innerText.includes('Há alterações não salvas'));
                        assert.equal(await page.$('[data-certificate-sheets]'), null);
                        await switchSection('procedimento');
                        assert.equal(await page.$eval(field, el => el.value), '42');
                    }
                    for (const action of ['continue', 'escape', 'discard']) {
                        await page.locator(cancel).click();
                        await page.waitForSelector(modal, {visible:true});
                        if (action === 'discard') {
                            await Promise.all([page.waitForNavigation(), page.locator(modal + ' .fi-color-danger.fi-btn').click()]);
                            break;
                        }
                        if (action === 'escape') await page.keyboard.press('Escape');
                        else await page.locator(modal + ' .fi-modal-footer button:not(.fi-color-danger)').click();
                        await page.waitForSelector(modal, {hidden:true});
                        assert.equal(await page.$eval(field, el => el.value), '42');
                    }
                }
                const destination = new URL(page.url());
                if (editor) assert(destination.pathname.endsWith('/certificates/queue'));
                else {
                    assert.equal(destination.searchParams.get('origem'), 'certificados');
                    assert.equal(destination.searchParams.get('lista'), 'queue');
                }
                assert.equal(destination.searchParams.get('search'), 'MAN-DOC');
                assert.equal(destination.searchParams.get('filters[state][value]'), 'draft');
                assert.deepEqual(nativeDialogs, []);
                assert.deepEqual(editorErrors, []);
                await page.close();
                continue;
            }
            if (receiptList) {
                await settleMenu();
                const section = '#case-custody';
                assert(await page.$eval(section, element => element.innerText.includes('2 equipamentos')));
                assert.equal(await page.$eval(section + ' a[target="_blank"]', link => link.innerText.trim()), 'Visualizar PDF');
                assert.equal(await page.$eval(section + ' a[download]', link => link.innerText.trim()), 'Baixar PDF');
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png', fullPage: true});
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (receiptSelection) {
                await settleMenu();
                const cancel = '#case-custody form a[href*="custodia=recibos"]';
                const selected = '#case-custody form input[type="checkbox"]:checked';
                const modal = '#discard-changes .fi-modal-window';
                const emit = '#case-custody a[href*="custodia=emitir"]';
                const discard = '#discard-changes .fi-color-danger.fi-btn';
                await page.waitForSelector(cancel, {visible: true});
                assert.equal((await page.$$(selected)).length, 2);
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png', fullPage: true});

                await page.locator(cancel).click();
                await page.waitForSelector(emit, {visible: true});
                await page.locator(emit).click();
                await page.waitForSelector(selected);
                await page.focus(selected);
                await page.keyboard.press('Space');
                await page.waitForFunction(() => document.querySelector('#case-custody [role="status"]')?.innerText === '1 entrada selecionada');
                for (const dismiss of ['Escape', 'continue']) {
                    await page.locator(cancel).click();
                    await page.waitForSelector(modal, {visible: true});
                    if (dismiss === 'Escape') await page.keyboard.press('Escape');
                    else await page.locator('#discard-changes button.fi-btn:not(.fi-color-danger)').click();
                    await page.waitForSelector(modal, {hidden: true});
                    assert.equal((await page.$$(selected)).length, 1);
                }
                await page.locator(cancel).click();
                await page.waitForSelector(modal, {visible: true});
                delayReceiptExit = true;
                await page.locator(discard).click();
                await page.waitForSelector(emit, {visible: true});
                assert.deepEqual(nativeDialogs, []);
                await page.waitForNetworkIdle();
                await responses;
                await page.close();
                continue;
            }
            if (stage.startsWith('execucao-')) {
                await page.evaluate(() => document.fonts.ready);
                if (stage !== 'execucao-ficha') await settleMenu();
                await page.waitForFunction(() => !document.querySelector('.fi-no-notification'));
                const text = await page.evaluate(() => document.body.innerText);
                assert(text.includes('M01'));
                if (stage === 'execucao-tabela') {
                    assert(['M02', 'João de Teste', 'Iniciar serviço', 'Continuar', 'Vincular equipamento'].every(label => text.includes(label)));
                    assert(!['M03', 'Por equipamento', 'Por serviço', 'Sem serviço vinculado', 'Continuar execução'].some(label => text.includes(label)));
                    assert.equal((await page.$$('.execution-row')).length, 3);
                    assert.equal((await page.$$('.execution-row[data-execution-status="pending"]')).length, 2);
                    assert.deepEqual(await page.$$eval('.execution-table thead th', cells => cells.map(cell => cell.textContent.trim())), ['Serviço', 'Equipamento', 'Status', 'Responsável', 'Ação']);
                    assert(await page.$$eval('.execution-row', rows => rows.every(row => row.scrollWidth <= row.clientWidth + 1)));
                }
                assert(!text.includes('165,50'));
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png', fullPage:true});
                if (stage === 'execucao-tabela') {
                    const trigger = '[data-start-service][data-linked="yes"]';
                    assert.equal((await page.$$(trigger)).length, 1);
                    await page.focus(trigger);
                    await page.keyboard.press('Enter');
                    const drawer = '.fi-modal-open .fi-modal-window';
                    const waitForPanel = () => page.waitForFunction(selector => {
                        const panel = document.querySelector(selector);
                        return panel && panel.getBoundingClientRect().right <= innerWidth + 1
                            && panel.getBoundingClientRect().width > 0 && !panel.getAnimations().length;
                    }, {}, drawer);
                    await page.waitForSelector(drawer, {visible:true});
                    await responses;
                    await waitForPanel();
                    assert(await page.$eval(drawer, panel => panel.innerText.includes('Iniciar serviço') && panel.scrollWidth <= panel.clientWidth + 1));
                    assert(await page.$eval(drawer, panel => panel.innerText.includes('Calibração de pressão') && !panel.innerText.includes('Quantidade')));
                    await page.screenshot({path:output+'/inicio-vinculado-'+width+'.png'});
                    await page.keyboard.press('Escape');
                    await page.waitForSelector(drawer, {hidden:true});
                    await responses;
                    await page.locator('[data-link-equipment]').click();
                    await page.waitForFunction(selector => document.querySelector(selector)?.innerText.includes('Vincular equipamento'), {}, drawer);
                    await responses;
                    await waitForPanel();
                    await page.screenshot({path:output+'/vinculo-'+width+'.png'});
                    await page.keyboard.press('Escape');
                    await page.waitForSelector(drawer, {hidden:true});
                    await responses;
                    await page.locator('[data-execution-filter="mine"]').click();
                    await page.waitForFunction(() => document.querySelectorAll('.execution-row').length === 1 && document.querySelector('.execution-row').innerText.includes('M01'));
                    await page.locator('[data-execution-filter="all"]').click();
                    await page.waitForSelector('[data-start-service][data-linked="no"]');
                    await page.locator('[data-start-service][data-linked="no"]').click();
                    await page.waitForSelector(drawer, {visible:true});
                    await responses;
                    await page.waitForFunction(selector => document.querySelector(selector)?.innerText.includes('Equipamento'), {}, drawer);
                    await waitForPanel();
                    await page.screenshot({path:output+'/inicio-sem-vinculo-'+width+'.png'});
                    const notes = '.fi-modal-open textarea';
                    await page.type(notes, 'Justificativa de teste');
                    await page.keyboard.press('Escape');
                    await page.locator('.fi-modal-open .fi-modal-footer ::-p-text(Continuar editando)').click();
                    await page.waitForSelector(notes, {visible:true});
                    assert.equal(await page.$eval(notes, field => field.value), 'Justificativa de teste');
                    await page.focus(notes);
                    await page.keyboard.press('Escape');
                    await page.locator('.fi-modal-open .fi-modal-footer ::-p-text(Descartar)').click();
                    await page.waitForSelector(drawer, {hidden:true});
                    await responses;
                    assert.equal((await page.$$('.execution-row[data-execution-status="pending"]')).length, 2);
                }
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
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
                    stage === 'os-locais' ? ['Externo · Navio I', 'Externo · Navio II', 'Laboratório'] : ['Navio I', 'Navio II']);
                if (stage === 'os-locais-itens') {
                    assert.deepEqual(await page.$$eval('td.ci-mode, .ci-mobile-mode', nodes =>
                        nodes.filter(el => el.offsetWidth).map(el => el.innerText.trim())), ['Externo', 'Externo', 'Laboratório']);
                }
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
                    ['Planejamento operacional', 'Serviços', 'Observações']);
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
            if (stage === 'resposta' || stage === 'resposta-revisao') {
                const root = '[data-proposal-view="resposta"]';
                const name = root+' input[id$=".authorized_by_name"]';
                const cancel = root+' a[href*="subaba=visualizar"]';
                const modal = '[data-discard-changes].fi-modal-open .fi-modal-window';
                await page.waitForSelector(name, {visible:true});
                await page.waitForNetworkIdle();
                await page.evaluate(() => document.fonts.ready);
                assert.equal(await page.$$eval('[data-discard-changes]', nodes => nodes.length), 1);
                assert(await page.$(root+' [data-issued-proposal]'));
                assert(await page.$(root+' .case-decision-evidence'));
                const choices = root+' .case-decision-choices';
                const action = root+' .case-decision-actions button[type=submit]';
                assert.equal(await page.$(choices+' input:checked'), null);
                assert.equal(await page.$eval(action, el => el.innerText.trim()), 'Registrar resposta');
                assert.equal(await page.$$eval(root+' .case-decision-methods input[type=radio]', nodes => nodes.length), 5);
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                assert(await page.$(areas+' [data-proposal-response].fi-active'));
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png'});
                if (stage === 'resposta-revisao') {
                    const notice = await page.$eval(root+' [data-draft-approval-block]', el => el.innerText);
                    assert(notice.includes('A revisão 01 está em rascunho'));
                    assert(notice.includes('A revisão 00 só pode receber uma recusa'));
                    assert.equal(await page.$(choices+' input[value="approved"]'), null);
                    await page.focus(choices+' input[value="rejected"]');
                    await page.keyboard.press('Space');
                } else {
                    await page.focus(choices+' input[value="approved"]');
                    await page.keyboard.press('Space');
                    await page.waitForFunction(sel => document.querySelector(sel).innerText.includes('Registrar aprovação'), {}, action);
                    assert(await page.$eval(root, el => el.innerText.includes('Aguardando abertura')));
                    await page.locator(root+' .case-decision-methods input[value="email"] + label').click();
                    await page.$eval(root+' .case-decision-evidence', el => el.scrollIntoView({block:'center',behavior:'instant'}));
                    await page.screenshot({path:output+'/evidencia-'+width+'.png'});
                    await page.locator(choices+' input[value="rejected"] + label').click();
                    assert(await page.$(root+' .case-decision-methods input[value="email"]:checked'));
                }
                await page.waitForFunction(sel => document.querySelector(sel).innerText.includes('Registrar recusa'), {}, action);
                assert(await page.$eval(root, el => !el.innerText.includes('Aguardando abertura')));
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                await page.focus(name);
                await page.keyboard.type('Cliente de teste');
                await page.locator(cancel).click();
                await page.waitForSelector(modal, {visible:true});
                await page.keyboard.press('Escape');
                await page.waitForSelector(modal, {hidden:true});
                assert.equal(await page.$eval(name, el => el.value), 'Cliente de teste');
                assert(await page.$(choices+' input[value="rejected"]:checked'));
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
                assert.deepEqual(editorErrors, []);
                await page.close();
                continue;
            }
            if (stage === 'itens-preco-revisao') {
                const drawer = '#case-item-drawer.fi-modal-open';
                const price = drawer+' input[id$=".unit_price"]';
                const dialog = '.case-items-editor .fi-modal-open:not(#case-item-drawer) .fi-modal-window';
                const reason = dialog+' textarea[id$=".reason"]';
                const changePrice = async value => {
                    await editFirstItem();
                    await page.waitForSelector(price, {visible:true});
                    await page.waitForNetworkIdle();
                    await page.$eval(price, el => { el.focus(); el.select(); });
                    await page.keyboard.type(value);
                    await page.keyboard.press('Tab');
                    await page.waitForNetworkIdle();
                    await page.locator(drawer+' .fi-modal-footer .fi-btn.fi-color-primary').click();
                };
                await changePrice('200');
                await page.waitForSelector(reason, {visible:true});
                await page.waitForNetworkIdle();
                const content = await page.$eval(dialog, el => el.innerText);
                assert(content.includes('Salvar e criar revisão') && content.includes('Motivo da revisão'));
                assert(content.includes('R$ 165,50') && content.includes('R$ 200,00'));
                assert(await page.$eval(dialog, el => el.scrollWidth <= el.clientWidth));
                await page.focus(reason);
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png'});
                if (width !== selectedSizes.at(-1)[0]) {
                    await page.keyboard.press('Escape');
                    await page.waitForSelector(dialog, {hidden:true});
                    assert.equal(await page.$eval(price, el => parseFloat(el.value)), 200);
                } else {
                    await page.keyboard.type('Ajuste comercial');
                    await page.locator(dialog+' .fi-modal-footer .fi-btn.fi-color-primary').click();
                    await page.waitForSelector(drawer, {hidden:true});
                    await page.waitForFunction(() => document.querySelector('.case-advance')?.innerText.includes('Gerar proposta'));
                    await page.waitForNetworkIdle();
                    assert(await page.evaluate(() => document.body.innerText.includes('Proposta em rascunho')
                        && !document.body.innerText.includes('A proposta precisa de revisão')));
                    assert.equal(await page.$eval('td.ci-price', el => el.innerText.trim()), 'R$ 200,00');
                    await page.screenshot({path:output+'/itens-apos-revisao-'+width+'.png'});
                    await changePrice('201');
                    await page.waitForSelector(drawer, {hidden:true});
                    await page.waitForNetworkIdle();
                    assert.equal(await page.$(dialog), null);
                    assert.equal(await page.$eval('td.ci-price', el => el.innerText.trim()), 'R$ 201,00');
                }
                assert.deepEqual(nativeDialogs, []);
                assert.deepEqual(editorErrors, []);
                await page.close();
                continue;
            }
            if (stage === 'proposta-revisao-preco') {
                const details = '[data-proposal-view="visualizar"] [data-revision-changes]';
                assert(await page.$eval(details, el => !el.open));
                assert(await page.evaluate(() => {
                    const text = document.body.innerText;
                    return text.includes('Revisão 01 · Rascunho') && !text.includes('A proposta precisa de revisão')
                        && !text.includes('Conferir rascunho') && text.includes('Gerar proposta');
                }));
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png'});
                await page.focus(details+' summary');
                await page.keyboard.press('Enter');
                assert(await page.$eval(details, el => el.open && el.innerText.includes('R$ 165,50') && el.innerText.includes('R$ 200,00')));
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                await page.screenshot({path:output+'/alteracoes-proposta-'+width+'.png'});
                assert.deepEqual(editorErrors, []);
                await page.close();
                continue;
            }
            if (stage === 'itens-precos' || stage === 'itens-servicos') {
                await settleMenu();
                const discounted = stage === 'itens-precos';
                const totals = await page.$eval('[data-case-items-totals]', el => ({
                    quantity: el.querySelector('[data-case-items-quantity]').innerText.trim(),
                    total: el.querySelector('[data-case-items-total]').innerText.trim(),
                    detail: el.innerText,
                    fits: !el.closest('.case-items-scroll') && el.scrollWidth <= el.clientWidth &&
                        el.getBoundingClientRect().right <= innerWidth && el.getBoundingClientRect().left >= 0,
                }));
                assert(totals.fits);
                assert.equal(totals.quantity, discounted ? '20' : '12');
                assert.equal(totals.total, discounted ? 'R$ 2.700,00' : 'R$ 1.700,00');
                assert.equal(totals.detail.includes('Desconto'), discounted);
                if (discounted) await page.screenshot({path:output+'/totais-desconto-'+width+'.png', fullPage:true});
            }
            if (stage === 'itens-precos' || stage === 'itens-classificacao') {
                const drawer = '#case-item-drawer.fi-modal-open';
                const classification = drawer+' select[id$=".classification_hint"]';
                const price = drawer+' input[id$=".unit_price"]';
                await editFirstItem();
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
            if (['itens-inclusao', 'itens-tipo', 'itens-cadastro-tecnico'].includes(stage)) {
                const drawer = '#case-item-drawer.fi-modal-open';
                await page.locator(() => [...document.querySelectorAll('.case-items-editor button')]
                    .find(button => button.innerText.trim() === 'Adicionar serviço')).click();
                await page.waitForSelector(drawer+' .fi-modal-window', {visible:true});
                await page.waitForNetworkIdle();
                await page.waitForSelector(drawer+' .fi-fo-select', {visible:true});
                await page.waitForSelector(drawer+' textarea[id$=".description"]', {visible:true});
                assert(!await page.$eval(drawer, el => el.innerText.includes('Classificação prevista')));
                assert(await page.$eval(drawer+' .fi-modal-footer .fi-color-primary', el => !el.disabled));
                assert(await page.$eval(drawer, el => el.scrollWidth <= el.clientWidth));
                const choices = await page.$$eval(drawer+' .send-equipment-choice .fi-btn', buttons =>
                    buttons.map(el => [el.clientWidth, el.clientHeight, !!el.querySelector('svg'), el.scrollWidth]));
                assert.equal(choices.length, 3);
                assert(choices.every(([w, h, icon, text]) => icon && text <= w + 1 && h >= 44 && Math.abs(w - choices[0][0]) <= 1));
                if (stage === 'itens-inclusao') await page.screenshot({path:output+'/inicial-'+width+'.png'});
                if (stage === 'itens-cadastro-tecnico') {
                    const errors = [];
                    page.on('pageerror', e => errors.push(e.message));
                    await page.locator(drawer+' .fi-fo-toggle-buttons-btn-ctn ::-p-text(Equipamento do cliente)').click();
                    await page.locator(drawer+' ::-p-text(Cadastrar equipamento do cliente)').click();
                    const panel = '.fi-modal-open.fi-modal-slide-over:has(input[id$=".tag"])';
                    const type = panel+' [wire\\:key*=".asset_type_id"] .fi-select-input-btn';
                    const field = panel+' input[id*=".specifications.field_"]';
                    const select = async name => {
                        await page.$eval(type, el => el.scrollIntoView({block:'center',behavior:'instant'}));
                        await page.locator(type).click();
                        await page.waitForFunction(() => document.activeElement?.tagName === 'INPUT');
                        await page.keyboard.type(name.split(' ')[0]);
                        await page.locator('.fi-select-input-option ::-p-text('+name+')').click().catch(async error => {
                            await page.screenshot({path:output+'/erro-tipo-'+width+'.png'});
                            throw error;
                        });
                        await page.waitForNetworkIdle();
                    };
                    const capture = async (name, selector) => {
                        await page.waitForNetworkIdle();
                        assert(await page.$eval(selector, el => {
                            const content = el.closest('.fi-modal-content');
                            return content.scrollWidth <= content.clientWidth + 1;
                        }));
                        assert(!await page.evaluate(() => document.body.innerText.includes('Não foi possível concluir')));
                        await page.$eval(selector, el => el.scrollIntoView({block:'center',behavior:'instant'}));
                        await page.screenshot({path:output+'/'+name+'-'+width+'.png'});
                    };
                    await page.waitForSelector(type, {visible:true});
                    await page.waitForNetworkIdle();
                    assert.equal(await page.$(field), null);
                    await select('Transmissor de pressão');
                    await page.waitForSelector(field, {visible:true});
                    assert(await page.$eval(panel, el => ['Especificações técnicas','Limite superior','bar','Digital','Conexão'].every(text => el.innerText.includes(text))));
                    await page.type(panel+' input[id$=".tag"]', 'PRE-'+width);
                    await page.keyboard.press('Tab');
                    await page.waitForNetworkIdle({idleTime:700});
                    await page.type(field, '75,5');
                    if (width === 1366) {
                        await select('Manômetro fictício CT-03');
                        const confirm = panel+' input[id$=".discard_specifications"]';
                        await page.waitForSelector(confirm, {visible:true});
                        await capture('troca', confirm);
                        await select('Transmissor de pressão');
                        assert.equal(await page.$eval(field, el => el.value), '75,5');
                    }
                    await capture('equipamento', field);
                    const range = ' .send-numeric-range';
                    const start = range+' input[id$=".from"]';
                    const end = range+' input[id$=".to"]';
                    await page.type(panel+start, '-50');
                    await page.type(panel+end, '300');
                    assert(await page.$eval(panel+range, el => {
                        const [from, to] = [...el.querySelectorAll('input')].map(input => input.getBoundingClientRect());
                        return Math.abs(from.top - to.top) < 2 && from.right < to.left && to.right <= window.innerWidth;
                    }));
                    await capture('faixa', panel+start);
                    await page.locator(panel+' .fi-modal-footer ::-p-text(Cadastrar e adicionar ao atendimento)').click();
                    const suggestion = drawer+' input[id*=".equipment_data.field_"]';
                    await page.waitForSelector(suggestion, {visible:true});
                    assert.equal(await page.$eval(suggestion, el => el.value.replace(',', '.')), '75.5');
                    assert(await page.$eval(drawer, el => el.innerText.includes('Sugestão do cadastro')));
                    await page.waitForFunction(() => !document.querySelector('.fi-no-notification'));
                    await capture('sugestao', suggestion);
                    assert.equal(await page.$eval(drawer+start, el => el.value), '-50');
                    assert.equal(await page.$eval(drawer+end, el => el.value), '300');
                    await capture('pedido', drawer+start);
                    assert.deepEqual(nativeDialogs, []);
                    assert.deepEqual(errors, []);
                    await page.close();
                    continue;
                }
                await page.locator(() => [...document.querySelectorAll('#case-item-drawer .fi-fo-toggle-buttons-btn-ctn :is(label,button)')].find(el => el.innerText.trim() === 'Por tipo')).click();
                await page.waitForSelector(drawer+' [wire\\:key*=".asset_type_id"]', {visible:true});
                await page.waitForNetworkIdle();
                assert.equal(await page.$$eval(drawer+' [wire\\:key*=".service_id"]', nodes => nodes.some(el => el.offsetWidth > 0)), true);
                if (stage === 'itens-tipo') {
                    const errors = [];
                    page.on('pageerror', e => errors.push(e.message));
                    const description = drawer+' textarea[id$=".description"]';
                    const panel = '.fi-modal-open.fi-modal-slide-over:has(input[id$=".name"])';
                    const input = key => panel+' input[id$=".'+key+'"]';
                    const footer = text => page.locator('.fi-modal-open .fi-modal-footer ::-p-text('+text+')').click();
                    const typeName = {1366:'Transmissor de pressão', 820:'Vacuômetro', 390:'Pressostato'}[width];
                    const capture = async (name, selector) => {
                        await page.waitForNetworkIdle();
                        assert(await page.$eval(selector+' .fi-modal-content', el => el.scrollWidth <= el.clientWidth + 1));
                        assert(!await page.evaluate(() => document.body.innerText.includes('Não foi possível concluir')));
                        await page.screenshot({path:output+'/'+name+'-'+width+'.png'});
                    };
                    await page.type(description, 'Calibrar na bancada');
                    await page.keyboard.press('Tab');
                    await page.waitForNetworkIdle();
                    await page.locator(drawer+' ::-p-text(Cadastrar tipo de equipamento)').click();
                    await page.waitForSelector(input('name'), {visible:true});
                    await page.waitForNetworkIdle();
                    assert(!await page.$eval(panel, el => el.innerText.includes('Adicionar campo')));
                    await page.type(input('name'), typeName);
                    await page.waitForFunction(selector => document.querySelector(selector)?.innerText.includes('Adicionar campo'), {}, panel);
                    await capture('cadastro', panel);
                    await page.locator(panel+' ::-p-text(Adicionar campo)').click();
                    await page.waitForSelector(input('label'), {visible:true});
                    await page.type(input('label'), 'Limite superior');
                    await page.keyboard.press('Tab');
                    await page.waitForNetworkIdle();
                    await page.select(panel+' select[id$=".type"]', 'decimal');
                    await page.waitForSelector(input('unit'), {visible:true});
                    await page.type(input('unit'), 'bar');
                    await page.type(input('min'), '0');
                    await page.type(input('max'), '100');
                    assert.equal(await page.$(panel+' [id$=".show_in_customer_request"]'), null);
                    await page.locator(panel+' button[id$=".required"]').click();
                    await page.waitForNetworkIdle();
                    await page.$eval(input('max'), el => el.scrollIntoView({block:'center'}));
                    await capture('campo', panel);
                    if (width === 1366) {
                        await page.keyboard.press('Escape');
                        await footer('Continuar editando');
                        await page.waitForSelector(input('max'), {visible:true});
                    }
                    await page.$eval(input('max'), el => { el.focus(); el.select(); });
                    await page.keyboard.type('-1');
                    await footer('Salvar e selecionar');
                    await page.waitForFunction(() => document.body.innerText.includes('O máximo deve ser maior ou igual ao mínimo.'));
                    assert.equal(await page.$eval(input('label'), el => el.value), 'Limite superior');
                    await page.$eval(input('max'), el => { el.focus(); el.select(); });
                    await page.keyboard.type('100');
                    await footer('Salvar e selecionar');
                    await page.waitForFunction((selector, text) => document.querySelector(selector)?.innerText.includes(text), {}, drawer, typeName);
                    assert.equal(await page.$eval(description, el => el.value), 'Calibrar na bancada');

                    const field = drawer+' fieldset input[id*=".equipment_data.field_"]';
                    await page.waitForSelector(field, {visible:true});
                    assert.equal(await page.$eval(field, el => el.required || el.disabled), false);
                    assert.equal(await page.$eval(field, el => el.closest('fieldset').querySelector('legend').innerText.trim()), 'Especificações técnicas');
                    await page.type(field, '75');
                    await page.$eval(field, el => el.scrollIntoView({block:'center'}));
                    assert(await page.$eval(drawer, el => ['Fabricante','Modelo','Limite superior','bar'].every(text => el.innerText.includes(text))));
                    await page.waitForFunction(() => !document.querySelector('.fi-no-notification'));
                    await capture('retorno', drawer);
                    assert.deepEqual(nativeDialogs, []);
                    assert.deepEqual(errors, []);
                    await page.close();
                    continue;
                }
                await page.locator(() => [...document.querySelectorAll('#case-item-drawer .fi-fo-toggle-buttons-btn-ctn :is(label,button)')].find(el => el.innerText.trim() === 'Identificar depois')).click();
                await page.waitForSelector(drawer+' textarea[id$=".description"]', {visible:true});
                await page.waitForNetworkIdle();
                assert(!await page.$eval(drawer, el => el.innerText.includes('Apenas um serviço compatível')));
                await page.locator(drawer+' [wire\\:key*=".service_id"] .fi-select-input-btn').click();
                await page.waitForSelector('.fi-select-input-option', {visible:true});
                const options = await page.$$eval('.fi-select-input-option', els => els.filter(el => el.offsetWidth).map(el => el.innerText.trim()));
                assert.deepEqual(options.sort(), ['Parecer técnico', 'Serviço fictício']);
                await page.screenshot({path:output+'/servicos-'+width+'.png'});
                await page.locator('.fi-select-input-option ::-p-text(Parecer técnico)').click();
                await page.waitForFunction(selector => document.querySelector(selector)?.innerText.includes('Classificação prevista · Não aplicável'), {}, drawer);
                assert(await page.$eval(drawer, el => el.innerText.includes('Pontos de calibração') && !el.innerText.includes('TAG do equipamento') && el.scrollWidth <= el.clientWidth));
                assert(await page.$eval(drawer+' .fi-modal-footer .fi-color-primary', el => !el.disabled));
                await page.screenshot({path:output+'/identificar-depois-'+width+'.png'});
                const chooseEquipment = label => page.locator(drawer+' .fi-fo-toggle-buttons-btn-ctn ::-p-text('+label+')').click();
                const tagInput = drawer+' input[id$=".tag"]';
                await chooseEquipment('Por tipo');
                await page.waitForSelector(drawer+' [wire\\:key*=".asset_type_id"]', {visible:true});
                await page.waitForNetworkIdle();
                assert.equal(await page.$(tagInput), null);
                await page.screenshot({path:output+'/por-tipo-'+width+'.png'});
                await chooseEquipment('Equipamento do cliente');
                const asset = drawer+' [wire\\:key*=".asset_id"] .fi-select-input-btn';
                await page.locator(asset).click();
                await page.waitForFunction(() => document.activeElement?.tagName === 'INPUT');
                await page.keyboard.type('MAN-025');
                await page.locator('.fi-select-input-option ::-p-text(TAG MAN-025)').click();
                await page.waitForNetworkIdle();
                await page.waitForFunction(selector => document.querySelector(selector)?.innerText.includes('TAG MAN-025'), {}, asset);
                assert.equal(await page.$(tagInput), null);
                assert(await page.$eval(drawer, el => el.scrollWidth <= el.clientWidth));
                assert(await page.$eval(drawer, el => el.innerText.includes('Parecer técnico')));
                await page.screenshot({path:output+'/equipamento-'+width+'.png'});
                const manufacturer = drawer+' input[id$=".equipment_data.manufacturer"]';
                const model = drawer+' input[id$=".equipment_data.model"]';

                await page.waitForSelector(manufacturer, {visible:true});
                await page.waitForSelector(model, {visible:true});
                for (const selector of [manufacturer, model]) {
                    const input = await page.$(selector);
                    assert.equal(await input.evaluate(el => el.required || el.disabled), false);
                    await input.focus();
                    await page.keyboard.type(selector === model ? 'M-12' : 'Instrumentos Demo');
                }
                await page.$eval(model, el => el.scrollIntoView({block:'center'}));
                await page.waitForNetworkIdle();
                assert(await page.$eval(drawer, el => el.scrollWidth <= el.clientWidth));
                await page.screenshot({path:output+'/dados-basicos-'+width+'.png'});
                await chooseEquipment('Identificar depois');
                await page.locator('.fi-modal-open .fi-modal-footer ::-p-text(Confirmar troca)').click();
                await page.waitForNetworkIdle();
                assert(!await page.$eval(drawer, el => el.innerText.includes('MAN-025')));
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (stage === 'itens-avanco') {
                const advance = '.case-advance-button button';
                const pending = '.case-advance-button[inert]';
                const drawer = '#case-item-drawer.fi-modal-open';
                const quantity = drawer+' input[id$=".quantity"]';
                const errors = [];
                page.on('pageerror', error => errors.push(error.message));
                assert.equal(await page.$$eval('.case-advance', nodes => nodes.length), 1);
                assert.equal(await page.$eval(advance, el => el.innerText.trim()), 'Encaminhar ao comercial');
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                assert.equal(await page.$(pending), null);
                await page.evaluate(() => document.fonts.ready);
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png'});
                await editFirstItem();
                await page.waitForSelector(quantity, {visible:true});
                await page.$eval(quantity, el => { el.focus(); el.select(); });
                await page.keyboard.type('3');
                await page.keyboard.press('Tab');
                await page.waitForNetworkIdle();
                await page.waitForSelector(pending);
                assert(await page.evaluate(() => document.body.innerText.includes('Salve ou descarte as alterações')));
                assert.equal(await page.$eval('td.ci-qty', el => el.textContent.trim()), '1');
                if (width === 390) {
                    await page.locator(drawer+' .fi-modal-footer .fi-btn.fi-color-primary').click();
                } else {
                    await page.keyboard.press('Escape');
                    await page.locator('.fi-modal-open:not(#case-item-drawer) .fi-modal-footer .fi-btn.fi-color-danger').click();
                }
                await page.waitForSelector(drawer, {hidden:true});
                await page.waitForNetworkIdle();
                await page.waitForSelector(pending, {hidden:true});
                assert.deepEqual(await page.$$eval('td.ci-qty', rows => rows.map(el => el.textContent.trim())), [width === 390 ? '3' : '1', '2']);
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
            if (['itens-vazio', 'itens-parcial'].includes(stage)) {
                await settleMenu();
                const empty = stage === 'itens-vazio';
                await page.waitForFunction(() => !document.querySelector('.fi-no-notification'));
                assert.equal((await page.$$('tr.fi-ta-row')).length, empty ? 0 : 2);
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png', fullPage:true});
                if (empty) {
                    await page.focus('[data-add-equipment]');
                    await page.keyboard.press('Enter');
                } else {
                    const menu = await rowMenu('CAMPO-02');
                    await page.screenshot({path:output+'/acoes-equipamento-'+width+'.png'});
                    await page.focus(menu+' [data-link-service]');
                    await page.keyboard.press('Enter');
                }
                await page.waitForSelector('.fi-modal-open .fi-modal-window', {visible:true});
                await page.waitForNetworkIdle();
                assert(await page.$eval('.fi-modal-open', (el, text) => el.innerText.includes(text), empty ? 'Adicionar equipamento' : 'CAMPO-02'));
                await page.screenshot({path:output+'/'+(empty ? 'adicionar' : 'vincular-servico')+'-'+width+'.png'});
                if (empty) {
                    const register = '.fi-modal-open ::-p-text(Cadastrar novo equipamento)';
                    const name = '.fi-modal-open input[id$=".name"]';
                    await page.locator(register).click();
                    await page.waitForSelector(name, {visible:true});
                    await page.waitForNetworkIdle();
                    assert(await page.evaluate(() => document.body.innerText.includes('Cadastrar e adicionar ao atendimento')));
                    assert(await page.$eval(name, el => {
                        const drawer = el.closest('.fi-modal-window');
                        return drawer.innerText.includes('mesmo se você descartar')
                            && drawer.scrollWidth <= drawer.clientWidth;
                    }));
                    await page.screenshot({path:output+'/cadastro-equipamento-'+width+'.png'});
                    await page.type(name, 'Cadastro temporário');
                    await page.waitForNetworkIdle();
                    await page.keyboard.press('Escape');
                    await page.locator('.fi-modal-open .fi-modal-footer ::-p-text(Continuar editando)').click();
                    await page.waitForSelector(name, {visible:true});
                    assert.equal(await page.$eval(name, el => el.value), 'Cadastro temporário');
                    await page.focus(name);
                    await page.keyboard.press('Escape');
                    await page.locator('.fi-modal-open .fi-modal-footer ::-p-text(Descartar cadastro)').click();
                    await page.waitForSelector(name, {hidden:true});
                    await page.waitForSelector(register, {visible:true});
                    await page.waitForNetworkIdle();
                }
                if (!empty && width === 390) {
                    await page.locator('.fi-modal-open .fi-select-input-btn').click();
                    await page.locator('.fi-select-input-option ::-p-text(Saldo 2)').click();
                    await page.locator('.fi-modal-open .fi-modal-footer .fi-btn.fi-color-primary').click();
                    await page.waitForFunction(() => [...document.querySelectorAll('tr.fi-ta-row')].every(row => row.innerText.includes('1 serviço')));
                } else {
                    await page.keyboard.press('Escape');
                }
                await page.waitForSelector('.fi-modal-open .fi-modal-window', {hidden:true});
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (stage === 'itens-ordem') {
                await settleMenu();
                const handles = '.case-items-table [data-reorder-handle]';
                const rows = '.case-items-table tbody tr';
                const labels = () => page.$$eval(rows+' .ci-item-name', cells => cells.map(el => el.innerText.trim()));
                const before = await labels();
                assert.equal(new Set(before).size, 3);
                assert.equal((await page.$$(handles)).length, 3);
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                if (width >= 820) assert(await page.$eval('.case-items-scroll', el => el.scrollWidth <= el.clientWidth));
                await page.screenshot({path:output+'/ordem-'+width+'.png', fullPage:true});
                const menu = await rowMenu();
                assert.equal(await page.$(menu+' [data-move-item="up"]'), null);
                await page.focus(menu+' [data-move-item="down"]');
                await page.screenshot({path:output+'/mover-'+width+'.png'});
                // Only one viewport can submit against the shared initial version.
                if (width === 390 && selectedSizes.length === 1) {
                    await page.locator(menu+' [data-move-item="down"]').click();
                    await page.waitForNetworkIdle();
                    assert.deepEqual(await labels(), [before[1],before[0],before[2]]);
                }
                if (width === 1366) {
                    const check = async expected => {
                        await page.waitForNetworkIdle();
                        assert.deepEqual(await labels(), expected);
                        assert.deepEqual(await page.$$eval(rows+' .ci-sort-number', cells => cells.map(el => el.innerText.trim())), ['01','02','03']);
                    };
                    await page.keyboard.press('Enter');
                    await check([before[1],before[0],before[2]]);
                    await page.$eval('.case-items-table', el => el.scrollIntoView({block:'center',behavior:'instant'}));
                    const [start,,end] = await page.$$eval(handles, nodes => nodes.map(el => {
                        const rect = el.getBoundingClientRect();
                        return {x:rect.x + rect.width/2, y:rect.y + rect.height/2};
                    }));
                    await page.mouse.move(start.x,start.y);
                    await page.mouse.down();
                    await page.mouse.move(start.x,start.y+12,{steps:4});
                    await page.mouse.move(end.x,end.y,{steps:20});
                    // Keep the pointer over the destination until the previous swap has animated.
                    for (let offset = 1; offset <= 20; offset++) {
                        await page.mouse.move(end.x,end.y+offset);
                        if (await page.$('.case-items-table tbody tr:last-child.sortable-ghost')) break;
                        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(resolve)));
                    }
                    await page.waitForSelector('.case-items-table tbody tr:last-child.sortable-ghost', {timeout:3000});
                    await page.mouse.up();
                    await check([before[0],before[2],before[1]]);
                    await page.locator(rows+':last-child [data-item-actions]').click();
                    const last = '#'+await page.$eval(rows+':last-child [data-item-actions]', el => el.getAttribute('aria-controls'));
                    await page.locator(last+' [data-move-item="up"]').click();
                    await check(before);
                }
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (stage === 'modalidade-equipamentos') {
                await settleMenu();
                const rows = await page.$$eval('tr.fi-ta-row', rows => rows.map(row => row.innerText));
                assert.equal(rows.length, 3);
                for (const [tag, mode, status] of [
                    ['CAMPO-01', 'Externo', 'Não se aplica'],
                    ['LAB-02', 'Laboratório', 'Não recebido'],
                    ['LIVRE-03', 'A definir', 'Não recebido'],
                ]) {
                    const row = rows.find(text => text.includes(tag));
                    assert(row && row.includes(mode) && row.includes(status), JSON.stringify(rows));
                }
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                await page.screenshot({path:output+'/modalidade-'+width+'.png', fullPage:true});
                const menu = await rowMenu('CAMPO-01');
                assert(!await page.$eval(menu, el => el.innerText.includes('Receber')));
                await page.keyboard.press('Escape');
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (stage === 'adicionar-equipamento' || stage === 'vinculo-sem-entrada') {
                await settleMenu();
                const drawer = '.fi-modal-open .send-add-equipment';
                const equipment = drawer + ' .fi-select-input-btn[id$=".asset_id"]';
                const toggle = drawer + ' [role="switch"][id$=".receive_now"]';
                const service = drawer + ' .fi-select-input-btn[id*="service-lines-"]';
                const delivery = drawer + ' input[id$=".external_person_name"]';
                const open = async () => {
                    await page.focus('[data-add-equipment]');
                    await page.keyboard.press('Enter');
                    await page.waitForSelector(equipment, {visible:true});
                    await page.waitForNetworkIdle();
                    assert.equal(await page.$eval(toggle, el => el.getAttribute('aria-checked')), 'false');
                    assert(!await page.$(delivery));
                };
                await open();
                await page.keyboard.press('Escape');
                await page.waitForSelector(drawer, {hidden:true});
                await open();
                await page.locator(equipment).click();
                await page.keyboard.type('MAN-001');
                await page.locator('.fi-select-input-option ::-p-text(MAN-001)').click();
                await page.waitForSelector(service, {visible:true});
                await page.waitForNetworkIdle();
                const assignment = stage === 'vinculo-sem-entrada';
                if (!assignment) await page.screenshot({path:output+'/adicionar-'+width+'.png'});
                await page.locator(service).click();
                await page.locator('.fi-select-input-option ::-p-text(Saldo '+(assignment ? 20 : 3)+')').click();
                if (await page.$eval(service, el => el.getAttribute('aria-expanded') === 'true')) {
                    await page.keyboard.press('Escape');
                }
                if (assignment) {
                    await page.waitForNetworkIdle();
                    assert(await page.$eval(service, el => el.innerText.includes('Calibração de manômetro')));
                    assert.equal(await page.$eval(toggle, el => el.getAttribute('aria-checked')), 'false');
                    assert(!await page.$(delivery));
                    assert(await page.$eval(drawer, el => el.scrollWidth <= el.clientWidth));
                    await page.screenshot({path:output+'/vinculo-'+width+'.png'});
                    assert.deepEqual(nativeDialogs, []);
                    await page.close();
                    continue;
                }
                await page.locator(toggle).click();
                await page.waitForSelector(delivery, {visible:true});
                await page.waitForNetworkIdle();
                assert(await page.$eval(service, el => el.innerText.includes('Calibração de manômetro')));
                assert(await page.$eval(drawer, el => el.innerText.includes('Adicionar e receber') && el.scrollWidth <= el.clientWidth));
                await page.screenshot({path:output+'/entrada-'+width+'.png'});
                await page.type(delivery, 'Pessoa de teste');
                await page.keyboard.press('Escape');
                await page.locator('.fi-modal-open .fi-modal-footer ::-p-text(Continuar editando)').click();
                await page.waitForSelector(delivery, {visible:true});
                assert.equal(await page.$eval(delivery, el => el.value), 'Pessoa de teste');
                if (width === selectedSizes.at(-1)[0]) {
                    await page.locator(drawer+' .fi-modal-footer ::-p-text(Salvar e adicionar outro)').click();
                    await page.waitForSelector(delivery, {hidden:true});
                    await page.waitForNetworkIdle();
                    assert.equal(await page.$eval(toggle, el => el.getAttribute('aria-checked')), 'false');
                    assert(!await page.$(service));
                    assert(!await page.$eval(equipment, el => el.innerText.includes('MAN-001')));
                    await page.focus(equipment);
                    await page.keyboard.press('Escape');
                    await page.waitForFunction(() => document.querySelector('tr.fi-ta-row')?.innerText.includes('MAN-001'));
                } else {
                    await page.focus(delivery);
                    await page.keyboard.press('Escape');
                    await page.locator('.fi-modal-open .fi-modal-footer ::-p-text(Descartar)').click();
                }
                await page.waitForSelector('.fi-modal-open .fi-modal-window', {hidden:true});
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (stage === 'receber-servico') {
                await settleMenu();
                const menu = await rowMenu('MAN-001');
                await page.$eval(menu, el => [...el.querySelectorAll('[role="menuitem"]')].find(item => item.innerText.trim() === 'Receber').focus());
                await page.keyboard.press('Enter');
                const drawer = '.fi-modal-open .fi-modal-window';
                const field = drawer + ' [wire\\:key*=".services_by_asset."] .fi-select-input-btn';
                await page.waitForSelector(field, {visible:true});
                await page.waitForNetworkIdle();
                assert.equal((await page.$$(field)).length, 1);
                assert(await page.$eval(drawer, el => el.innerText.includes('Serviço para MAN-001 (opcional)') &&
                    !el.innerText.includes('Vincular ao serviço ·') && el.scrollWidth <= el.clientWidth));
                await page.screenshot({path:output+'/receber-servico-'+width+'.png'});
                await page.focus(field);
                await page.keyboard.press('Enter');
                await page.waitForSelector('.fi-select-input-option', {visible:true});
                const options = await page.$$eval('.fi-select-input-option', els => els.filter(el => el.offsetWidth).map(el => el.innerText));
                assert.equal(options.length, 2);
                assert(options.some(text => text.includes('Calibração de Manômetro') && text.includes('Saldo 2')));
                assert(options.some(text => text.includes('Manutenção de Manômetro') && text.includes('Saldo 1')));
                await page.waitForFunction(() => [...document.querySelectorAll('.fi-dropdown-panel')].some(panel =>
                    panel.offsetWidth && panel.querySelector('.fi-select-input-option') && getComputedStyle(panel).opacity === '1'));
                await page.screenshot({path:output+'/opcoes-servico-'+width+'.png'});
                await page.keyboard.type('Calibra');
                await page.waitForFunction(() => [...document.querySelectorAll('.fi-select-input-option')].filter(el => el.offsetWidth).length === 1);
                await page.locator('.fi-select-input-option ::-p-text(Calibração de Manômetro)').click();
                await page.waitForFunction(field => document.querySelector(field)?.innerText.includes('Calibração de Manômetro'), {}, field);
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (stage === 'equipamentos') {
                await settleMenu();
                const additions = await page.$$eval('.send-custody-action', buttons => buttons.map(button => button.innerText.trim()));
                assert.deepEqual(additions, ['Adicionar equipamento']);
                assert.equal(await page.$eval(areas + ' [aria-current="page"]', el => el.textContent.trim()), 'Equipamentos');
                assert.deepEqual(await page.$$eval('#case-custody .fi-tabs a', links => links.map(el => el.textContent.trim())),
                    ['Equipamentos', 'Recibos de entrega']);
                const rows = await page.$$('tr.fi-ta-row');
                assert.equal(rows.length, 4);
                assert.equal(await page.$$eval('tr.fi-ta-row', rows => rows.filter(row => row.innerText.includes('Não recebido')).length), 2);
                const equipment = await page.$$eval('tr.fi-ta-row', rows => rows.map(row => row.innerText));
                assert(equipment.some(row => row.includes('RECEBIDO-03') && row.includes('Emitido')));
                assert(equipment.some(row => row.includes('SEM-RECIBO-05') && row.includes('Não emitido')));
                assert(!equipment.some(row => row.includes('02/01/2026')));
                assert(!await page.$eval('table.fi-ta-table', table => table.innerText.includes('Data da última movimentação')));
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                await page.waitForFunction(() => !document.body.innerText.includes('Vínculos atualizados'));
                await page.screenshot({path:output+'/equipamentos-'+width+'.png', fullPage:true});
                const summary = await page.evaluateHandle(() => [...document.querySelectorAll('.send-equipment-links summary')].find(el => el.offsetWidth));
                await summary.asElement().focus();
                await page.keyboard.press('Enter');
                assert(await summary.evaluate(el => el.parentElement.open && el.nextElementSibling.offsetWidth > 0));
                await page.keyboard.press('Enter');
                if (width === 1366) {
                    for (const show of [true, false]) {
                        await page.locator('.send-custody-columns').click();
                        const date = '.fi-ta-col-manager-label input[id$="movement.occurred_at"]';
                        await page.waitForSelector(date, {visible:true});
                        assert.equal(await page.$eval(date, el => el.checked), !show);
                        await page.locator(date).click();
                        await page.locator('.fi-ta-col-manager-actions-ctn button').click();
                        await page.waitForFunction(show => document.querySelector('table.fi-ta-table').innerText.includes('02/01/2026') === show, {}, show);
                        assert(await page.$eval('table.fi-ta-table', table => table.innerText.includes('Não emitido')));
                    }
                }
                const menu = await rowMenu('VINCULADO-01');
                await page.$eval(menu, el => [...el.querySelectorAll('[role="menuitem"]')].find(item => item.innerText.trim() === 'Receber').focus());
                await page.keyboard.press('Enter');
                await page.waitForSelector('.fi-modal-open .fi-modal-window', {visible:true});
                await page.waitForNetworkIdle();
                assert(await page.$eval('.fi-modal-open', el => el.innerText.includes('VINCULADO-01') && !el.innerText.includes('Cadastrar novo equipamento')));
                await page.screenshot({path:output+'/receber-'+width+'.png'});
                await page.keyboard.press('Escape');
                await page.waitForSelector('.fi-modal-open .fi-modal-window', {hidden:true});
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (['itens-servicos', 'itens-vincular', 'recebimento'].includes(stage)) {
                await settleMenu();
                const current = {'itens-servicos':'Serviços', 'itens-vincular':'Serviços', recebimento:'Equipamentos'}[stage];
                assert.deepEqual(await page.$$eval(areas + ' a[href*="aba=itens"]', links => links.map(el => el.textContent.trim())),
                    ['Equipamentos e serviços', 'Serviços', 'Equipamentos']);
                assert.equal(await page.$eval(areas + ' [aria-current="page"]', el => el.textContent.trim()), current);
                assert.equal(await page.$('main .fi-tabs[aria-label="Equipamentos e serviços"]'), null);
                if (stage === 'itens-vincular' && mobile) {
                    await openMenu();
                    await page.screenshot({path:output+'/menu-itens-'+width+'.png'});
                    await page.keyboard.press('Escape');
                    await page.waitForSelector('#fi-main-sidebar[inert]');
                    await page.waitForNetworkIdle();
                }
                assert.equal(await page.$('a[href*="subaba=vinculos"]'), null);
                assert.equal(Boolean(await page.$('.case-items-table')), stage !== 'recebimento');
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                if (stage !== 'recebimento') {
                    await page.screenshot({path:output+'/'+stage+'-'+width+'.png', fullPage:true});
                    assert.equal(await page.$eval('.case-editable .fi-section-header-heading', el => el.innerText.trim()), 'Serviços');
                    assert.equal(await page.$('.ci-links button, .ci-mobile-links button'), null);
                    assert.equal((await page.$$('.case-items-table [data-item-actions]')).length, stage === 'itens-vincular' ? 1 : 2);
                    const menu = await rowMenu();
                    assert.equal(await page.$eval('.case-items-scroll', el => el.scrollLeft), 0);
                    const labels = await page.$$eval(menu+' [role="menuitem"]', nodes => nodes.map(el => el.innerText.trim()));
                    assert.deepEqual(labels, ['Editar', stage === 'itens-vincular' ? 'Gerenciar vínculos' : 'Ver equipamentos', 'Excluir']);
                    assert.equal(await page.$('[data-reorder-handle]'), null);
                    if (stage === 'itens-vincular') await page.screenshot({path:output+'/acoes-servico-'+width+'.png'});
                    await page.keyboard.press('ArrowDown');
                    assert(await page.evaluate(() => document.activeElement.matches('[data-equipment-counter]')));
                    await page.keyboard.press('Enter');
                    await page.waitForSelector('.fi-modal-open .fi-modal-window', {visible:true});
                    await page.waitForNetworkIdle();
                    assert(await page.$eval('.fi-modal-open', (el, text) => el.innerText.includes(text), stage === 'itens-vincular' ? 'CAMPO-01' : 'LOTE-1'));
                    await page.screenshot({path:output+'/painel-'+stage+'-'+width+'.png'});
                    if (stage === 'itens-vincular') {
                        const register = '.fi-modal-open ::-p-text(Cadastrar novo equipamento)';
                        await page.waitForSelector(register, {visible:true});
                        assert(await page.$eval('.fi-modal-open', el => el.innerText.includes('não registram o recebimento')));
                        await page.locator(register).click();
                        await page.waitForSelector('.fi-modal-open input[id$=".name"]', {visible:true});
                        await page.waitForNetworkIdle();
                        const manufacturer = '.fi-modal-open .fi-section:has(input[id$=".manufacturer"])';
                        assert.equal(await page.$eval(manufacturer, section => {
                            if (section.parentElement.closest('.fi-section')) return null;
                            return section.querySelector('.fi-section-header-heading').innerText.trim();
                        }), 'Fabricante e modelo');
                        await page.locator(manufacturer+' .fi-section-header').click();
                        await page.waitForSelector(manufacturer+' input[id$=".manufacturer"]', {visible:true});
                        await page.waitForSelector(manufacturer+' input[id$=".model"]', {visible:true});
                        await page.waitForNetworkIdle();
                        await page.waitForFunction(() => !document.querySelector('.fi-no-notification'));
                        if (width === 390) await page.$eval(manufacturer, el => el.scrollIntoView({block:'center',behavior:'instant'}));
                        await page.screenshot({path:output+'/fabricante-modelo-'+width+'.png'});
                        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                        await page.keyboard.press('Escape');
                        await page.waitForSelector(register, {visible:true});
                        await page.waitForNetworkIdle();
                    }
                    if (stage === 'itens-vincular' && width === 390) {
                        await page.locator('.fi-modal-open .fi-select-input-btn').click();
                        await page.locator('.fi-select-input-option ::-p-text(CAMPO-02)').click();
                        await page.locator('.fi-modal-open .fi-modal-heading').click();
                        await page.keyboard.press('Escape');
                        await page.locator('.fi-modal-open .fi-modal-footer ::-p-text(Continuar editando)').click();
                        await page.waitForFunction(() => document.querySelector('.fi-modal-open .fi-select-input-value-ctn')?.innerText.includes('CAMPO-02'));
                        await page.locator('.fi-modal-open .fi-modal-footer .fi-btn.fi-color-primary').click();
                        await page.waitForFunction(() => document.querySelector('.case-items-table')?.innerText.includes('2/3'));
                    } else {
                        await page.keyboard.press('Escape');
                    }
                    await page.waitForSelector('.fi-modal-open .fi-modal-window', {hidden:true});
                    assert.deepEqual(nativeDialogs, []);
                    await page.close();
                    continue;
                }
            }
            if (operations) {
                await page.waitForSelector('.fi-ta', {visible: true});
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                assert.equal(await page.$eval(areas + ' [aria-current="page"] .fi-sidebar-item-label', e => e.textContent.trim()),
                    stage === 'recebimento' ? 'Equipamentos' : 'Certificados e laudos');
                assert.deepEqual(await page.$$eval(areas + ' a .fi-sidebar-item-label', links => links.map(a => a.textContent.trim()).slice(-4)),
                    ['Execução', 'Certificados e laudos', 'Documentos', 'Histórico']);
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
                    await page.waitForFunction(() => {
                        const sidebar = document.querySelector('#fi-main-sidebar');
                        return !sidebar.classList.contains('fi-sidebar-open') && !sidebar.getAnimations().length
                            && !sidebar.contains(document.elementFromPoint(10, 100));
                    });
                }
                await page.screenshot({path:output+'/'+stage+'-'+width+'.png'});
                if (stage === 'recebimento') {
                    await page.locator('[data-add-equipment]').click();
                    await page.waitForSelector('.fi-modal-open .fi-modal-window', {visible:true});
                    assert(!await page.evaluate(() => document.body.innerText.includes('Vincular recebimento a')));
                    await page.keyboard.press('Escape');
                    await page.waitForSelector('.fi-modal-open .fi-modal-window', {hidden:true});
                    await page.waitForNetworkIdle();
                    await page.locator('tr.fi-ta-row .fi-dropdown-trigger button').click();
                    const returnAction = await page.waitForSelector('.fi-dropdown-panel ::-p-text(Registrar devolução)', {visible:true});
                    await returnAction.evaluate(el => el.closest('button, a').focus());
                    await page.keyboard.press('Enter');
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
                const toggle = '.flow-toggle button[aria-controls="case-flow-steps"]';
                const visibleSteps = () => page.$$eval('.flow-step', nodes => nodes.filter(node => node.offsetWidth).map(node => ({
                    ...node.getBoundingClientRect().toJSON(),
                    current: node.hasAttribute('aria-current'),
                    index: Number(node.querySelector('.flow-number').textContent),
                    arrow: Boolean(node.querySelector('.flow-arrow')?.offsetHeight),
                })));
                const preview = await visibleSteps();
                assert.equal(preview.length, 3);
                assert(preview[1].current);
                assert.deepEqual(preview.map(step => step.arrow), [true, true, false]);
                assert(await page.$eval(toggle, el => el.getAttribute('aria-expanded') === 'false'));
                assert(await page.$$eval('.flow-metrics a', nodes => nodes.every(node => node.href && node.querySelector('svg'))));
                await settleMenu();
                const captureFlow = async (suffix = '') => {
                    await page.evaluate(async () => {
                        document.activeElement.blur();
                        window.scrollTo({top:0, behavior:'instant'});
                        await document.fonts.ready;
                        await Promise.allSettled(document.getAnimations()
                            .filter(animation => Number.isFinite(animation.effect.getComputedTiming().endTime))
                            .map(animation => animation.finished));
                    });
                    await page.screenshot({path:output+'/'+stage+suffix+'-'+width+'.png', fullPage:true});
                };
                await captureFlow();
                assert.equal(await page.$('.case-flow a[href="#etapa-atual"], .case-flow a[href*="aba=historico"]'), null);
                assert(await page.$(areas + ' a[href*="aba=historico"]'));
                assert(await page.$eval('.flow-head [data-advance-description]', e => e.innerText.trim().length > 0));
                await page.focus('.flow-head .fi-btn');
                if (stage === 'fluxo-proposta') {
                    assert.equal(await page.$eval('.flow-step[data-tone="done"]:nth-child(2) h3', e => e.innerText), 'Solicitação concluída');
                    assert.equal(await page.$eval('#etapa-atual h3', e => e.innerText), 'Aguardando proposta');
                    assert.equal(await page.$eval('.flow-head button.fi-btn', e => e.innerText.trim()), 'Iniciar proposta');
                }
                await page.keyboard.press('Tab');
                assert(await page.evaluate(() => document.activeElement === document.querySelector(
                    '.flow-metrics a, .flow-pending a, [aria-controls="case-flow-guide"]'
                )));
                if (stage === 'fluxo-execucao') {
                    assert.equal(await page.$$eval('.flow-metrics a', nodes => nodes.length), 4);
                    assert(await page.evaluate(() => document.querySelector('.flow-pending').getBoundingClientRect().bottom
                        <= document.querySelector('.flow-steps').getBoundingClientRect().top));
                    await page.focus('.flow-parallel summary');
                    await page.keyboard.press('Enter');
                    assert(await page.$('.flow-parallel details[open]'));
                    await page.keyboard.press('Enter');
                }
                await page.focus(toggle);
                await page.keyboard.press('Enter');
                await page.waitForSelector(toggle + '[aria-expanded="true"]');
                await page.waitForSelector('#case-flow-steps:focus');
                const cards = await visibleSteps();
                assert.equal(cards.length, await page.$$eval('.flow-step', nodes => nodes.length));
                assert(cards.length > 3);
                for (const [index, card] of cards.entries()) {
                    assert.equal(card.index, index + 1);
                    if (!index) continue;
                    const previous = cards[index - 1];
                    assert(card.y >= previous.bottom || card.x >= previous.right || previous.x >= card.right);
                    if (width === 390) assert(card.y >= previous.bottom);
                }
                if (stage === 'fluxo-execucao') await captureFlow('-expandido');
                await page.focus(toggle);
                await page.keyboard.press('Space');
                await page.waitForSelector(toggle + '[aria-expanded="false"]');
                await page.waitForSelector('#case-flow-steps:focus');
                assert.deepEqual((await visibleSteps()).map(step => step.index), preview.map(step => step.index));
                assert(await page.$eval('#etapa-atual', el => el.getBoundingClientRect().top < innerHeight));
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (['proposta-cancelar', 'proposta-cancelada'].includes(stage)) {
                const options = '[aria-label="Mais opções da proposta"]';
                const cancel = '[data-cancel-proposal]';
                const reason = '.fi-modal-open textarea[id$=".reason"]';
                const summary = '[data-proposal-cancellation]';
                await page.waitForSelector('[data-proposal-view="visualizar"]', {visible:true});
                if (stage === 'proposta-cancelar') {
                    assert.equal(await page.$(summary), null);
                    await page.focus(options);
                    await page.keyboard.press('Enter');
                    await page.waitForSelector(cancel, {visible:true});
                    await page.focus(cancel);
                    await page.keyboard.press('Enter');
                    await page.waitForSelector(reason, {visible:true});
                    await page.waitForNetworkIdle();
                    assert(await page.$eval('.fi-modal-open', el => el.innerText.includes('encerrar a negociação?')
                        && el.innerText.includes('links públicos') && el.innerText.includes('devoluções')));
                    await page.focus(reason);
                    assert(await page.$eval(reason, el => el === document.activeElement && el.required));
                    await page.screenshot({path:output+'/'+stage+'-'+width+'.png'});
                    await page.keyboard.type('  ');
                    await page.locator('.fi-modal-open button[type="submit"]').click();
                    await page.waitForSelector('.fi-modal-open .fi-fo-field-wrp-error-message', {visible:true});
                    assert(await page.$eval('.fi-modal-open', el => el.scrollWidth <= el.clientWidth + 1));
                    await page.keyboard.press('Escape');
                    await page.waitForSelector(reason, {hidden:true});
                    assert.equal(await page.$(summary), null);
                } else {
                    await page.waitForSelector(summary, {visible:true});
                    assert(await page.$eval(summary, el => el.innerText.includes('Dados do cancelamento')
                        && el.innerText.includes('Justificativa') && el.innerText.includes('Cancelada por')
                        && el.scrollWidth <= el.clientWidth + 1));
                    assert.equal(await page.$(options), null);
                    assert.equal(await page.$(cancel), null);
                    assert.equal(await page.$('[data-proposal-information]'), null);
                    assert(!(await page.$$eval('.case-advance h2', headings => headings.some(el => el.textContent.trim() === 'Proposta cancelada'))));
                    await page.screenshot({path:output+'/'+stage+'-'+width+'.png'});
                }
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                assert.deepEqual(nativeDialogs, []);
                assert.deepEqual(editorErrors, []);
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
                if (editing) await page.screenshot({path:output+'/'+stage+'-inicio-'+width+'.png'});
                assert.equal(await page.$('.case-proposal .fi-tabs'), null);
                assert(await page.$(areas+' [data-proposal-information] > a[href*="subaba=informacoes"]'));
                assert(await page.$(areas+' [data-proposal-preview] > a[href*="subaba=visualizar"]'));
                assert.deepEqual(await page.$$eval(areas+' a[aria-current]', links => links.map(el => el.textContent.trim())),
                    [editing ? 'Informações' : 'Visualizar']);
            }
            if (stage === 'itens-equipamentos') {
                await editFirstItem();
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
                    // Switching the equipment selector keeps the compatible service and its classification.
                    assert(await page.$eval(drawer, el => el.querySelector('.fi-select-input-value-ctn')?.innerText.includes('Serviço fictício')));
                    assert.equal(await page.$eval(drawer+' select[id$=".classification_hint"]', el => el.value), 'accredited');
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
                const fields = ['issue_date', 'valid_until', 'reviewer_name', 'delivery_terms', 'payment_terms'];
                assert.deepEqual(await page.$$eval('#case-proposal-data :is(input, textarea)[id]', els => els.map(el => el.id)), fields.map(field => 'form.' + field));
                await page.$eval('#case-terms', el => el.scrollIntoView({block:'start'}));
                await page.waitForNetworkIdle();
                assert(await page.$eval('#case-terms', el => el.innerText.includes('Prazo de entrega')
                    && el.getBoundingClientRect().top >= document.querySelector('.fi-page .fi-header').getBoundingClientRect().bottom));
                await page.screenshot({path:output+'/comerciais-'+width+'.png'});
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (['proposta-informacoes', 'proposta-retorno', 'proposta-observacoes'].includes(stage)) {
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
                assert.equal(await page.$eval('[data-proposal-items] h2', el => el.innerText.trim()), 'Serviços da proposta');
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
                    const totals = el.querySelector('[data-case-items-totals]').getBoundingClientRect();
                    const terms = document.querySelector('#case-scope').getBoundingClientRect();
                    return el.querySelector('table').getBoundingClientRect().bottom <= totals.top
                        && totals.bottom <= items.bottom && items.bottom <= terms.top;
                }), 'Totais no rodapé da tabela de serviços');
                const checkBar = () => page.$eval('[data-proposal-readiness]', el => {
                    const rect = el.getBoundingClientRect();
                    return rect.top > 0 && rect.bottom <= innerHeight + 1 && el.scrollWidth <= el.clientWidth
                        && el.querySelector('button[type=submit]').innerText.trim() === 'Salvar rascunho'
                        && el.querySelector('a[data-proposal-preview]').innerText.trim() === 'Conferir proposta';
                });
                assert(await checkBar(), 'Barra de ações visível ao abrir o editor');
                assert.equal(await page.$('.proposal-paper'), null);
                assert.equal(await page.$$eval('[data-discard-changes]', els => els.length), 1);
                assert.equal(await page.$(table+' :is(input,select,textarea), #case-item-drawer, [aria-label="Editar item 01"]'), null);
                assert.equal(await page.$('[id="form.customer_id"],[id="form.customer_contact_id"],[id="form.default_mode"]'), null);
                if (stage === 'proposta-observacoes') {
                    const confer = '[data-proposal-readiness] a[data-proposal-preview]';
                    await page.$eval(table, el => el.scrollIntoView({block:'center', behavior:'instant'}));
                    await settleLayout();
                    await page.screenshot({path:output+'/servicos-proposta-'+width+'.png'});
                    const notes = '#case-notes textarea';
                    await page.waitForSelector(notes, {visible:true});
                    assert.equal(await page.$$eval(notes, fields => fields.length), 1);
                    assert.equal(await page.$eval(notes, field => field.value), '');
                    const block = await page.$eval('#case-notes', el => el.innerText);
                    for (const label of ['Observações internas do atendimento', 'Conferir o pedido de compra', 'Observações da proposta', 'PDF da proposta']) {
                        assert(block.includes(label), label);
                    }
                    await page.focus(notes);
                    await page.keyboard.type('Agende a entrega com antecedência.');
                    await page.$eval('#case-notes', el => el.scrollIntoView({block:'center', behavior:'instant'}));
                    await settleLayout();
                    assert(await checkBar(), 'Barra de ações visível durante a edição');
                    await page.screenshot({path:output+'/'+stage+'-'+width+'.png'});
                    for (const action of ['escape', 'continue', 'discard']) {
                        await page.focus(confer);
                        await page.keyboard.press('Enter');
                        await page.waitForSelector(modal, {visible:true});
                        await settleLayout();
                        assert(await page.$eval(modal, el => el.innerText.includes('Salvar e visualizar')));
                        if (action === 'discard') {
                            await navigate(modal+' button.fi-color-danger');
                            assert.equal(new URL(page.url()).searchParams.get('subaba'), 'visualizar');
                            break;
                        }
                        if (action === 'escape') await page.keyboard.press('Escape');
                        else await page.locator(modal+' ::-p-text(Continuar editando)').click();
                        await page.waitForSelector(modal, {hidden:true});
                        assert.equal(await page.$eval(notes, field => field.value), 'Agende a entrega com antecedência.');
                    }
                    await page.goto('https://localhost/fixture?aba=proposta', {waitUntil:'networkidle0'});
                    await navigate(confer);
                    assert.equal(new URL(page.url()).searchParams.get('subaba'), 'visualizar');
                    assert.deepEqual(nativeDialogs, []);
                    await page.close();
                    continue;
                }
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
                    await editFirstItem();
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
                    const editContact = '.case-customer-actions .fi-btn[href$="#case-contact"]';
                    assert(await page.$eval(editContact, el => el.href.includes('retorno=proposta') && !el.closest('[inert]')));
                    await page.locator(editContact).click();
                    await page.waitForSelector('#case-request-drawer.fi-modal-open [id="form.customer_contact_id"]', {visible:true});
                    assert.equal(await page.$('[data-request-editor] textarea[id$=".notes"]'), null);
                    assert.equal(await page.$(field), null);
                    assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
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
                    if (stage === 'os-revisao') {
                        assert(await page.$eval('[data-order-draft]', badge =>
                            badge.textContent.trim() === 'Revisão 01 · Rascunho' && badge.getBoundingClientRect().width > 0 &&
                            badge.scrollWidth <= badge.clientWidth));
                        assert(await page.$eval('.order-paper', paper => paper.textContent.includes('Revisão 00')));
                    }
                    if (['os-rascunho', 'os-liberada'].includes(stage)) {
                        const reviewers = await page.$$eval('.order-paper .pp-client b:last-child', nodes => nodes.map(node => node.textContent.trim()));
                        assert.deepEqual(reviewers, Array(count).fill('Ana Farias'));
                    }
                } else {
                    assert.equal((await page.$$('.proposal-paper .pp-sign')).length, 1);
                    assert(await page.$$eval('.proposal-paper', papers => papers.every(p => p.offsetHeight <= 1123)));
                    if (stage.startsWith('proposta-vinculos-')) {
                        assert.equal((await page.$$('.proposal-paper tbody tr:not([aria-hidden])')).length, 2);
                    } else if (stage === 'proposta-compacta') {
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
                if (stage.includes('-vinculos-')) {
                    const paper = await page.$('.proposal-paper');
                    const image = await paper.evaluate(el => JSON.stringify([el.innerText, ...Array.from(el.querySelectorAll('tr,header,footer,img'), n => [n.offsetWidth,n.offsetHeight,n.offsetTop]) ]));
                    const reference = output+'/'+stage.split('-')[0]+'-referencia-'+width+'.json';
                    if (stage.endsWith('-antes')) fs.writeFileSync(reference, image);
                    else assert.equal(image, fs.readFileSync(reference, 'utf8'));
                    await page.close();
                    continue;
                }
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
            if (stage === 'resumo-servicos') {
                await settleMenu();
                const block = '[data-case-summary]';
                const table = block+' .case-items-table';
                assert.equal((await page.$$(table+' tbody tr')).length, 3);
                assert.deepEqual(await page.$$eval(table+' .ci-item-name', cells =>
                    cells.map(el => el.innerText.trim().split(' ').at(-1))), ['Dimensional', 'Temperatura', 'Pressão']);
                assert.equal(await page.$(table+' :is([data-item-actions],[data-equipment-counter],[data-reorder-handle],input,select,textarea)'), null);
                assert.equal(await page.$eval(block+' [data-case-items-total]', el => el.innerText.trim()), 'R$ 33,00');
                const link = block+' a[href*="subaba=servicos"]';
                assert.equal(await page.$eval(link, el => el.innerText.trim()), 'Editar serviços');
                assert(await page.$eval(link, el => el.getBoundingClientRect().right <= innerWidth));
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                if (width >= 820) assert(await page.$eval(block+' .case-items-scroll', el => el.scrollWidth <= el.clientWidth));
                await page.waitForFunction(() => !document.body.innerText.includes('Ordem dos serviços atualizada'));
                await page.screenshot({path:output+'/servicos-'+width+'.png',fullPage:true});
                if (width === 390) {
                    await page.$eval(block+' .case-items-scroll', el => el.scrollLeft = el.scrollWidth);
                    assert(await page.$eval(table+' td.ci-total', el =>
                        el.getBoundingClientRect().right <= innerWidth && el.innerText.trim() === 'R$ 12,00'));
                    await page.$eval(block+' .case-items-scroll', el => el.scrollLeft = 0);
                }
                const trigger = table+' [aria-label="Ver detalhes do item 01"]';
                await page.focus(trigger);
                await page.keyboard.press('Enter');
                const dialog = '#case-item-details.fi-modal-open .fi-modal-window';
                await page.waitForSelector(dialog, {visible:true});
                await page.waitForFunction(selector => document.querySelector(selector)?.contains(document.activeElement), {}, dialog);
                assert(await page.$eval(dialog, el => el.innerText.includes('Dimensional')));
                await page.keyboard.press('Escape');
                await page.waitForSelector('#case-item-details', {hidden:true});
                await page.waitForFunction(selector => document.activeElement.matches(selector), {}, trigger);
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
                for (const title of ['Pessoas de contato (2)', 'Unidades e instalações (2)']) {
                    assert(await page.$eval(details, (el, text) => el.innerText.includes(text), title));
                }
                for (const href of ['tel:+551133334444', 'tel:+5511999998888', 'mailto:ana@example.test']) {
                    assert(await page.$(details + ' a[href="' + href + '"]'));
                }
                for (const row of ['[data-case-contact]', '[data-case-location]']) {
                    assert.equal((await page.$$(row)).length, 2);
                    assert(await page.$$eval(row, (rows, stacked) => rows.every(el => {
                        const [name, field] = el.cells;
                        const buttons = el.querySelectorAll('button');
                        return el.scrollWidth <= el.clientWidth + 1 && buttons.length === 2
                            && (stacked ? name.offsetLeft === field.offsetLeft && buttons[0].offsetHeight >= 44
                                : name.offsetTop === field.offsetTop);
                    }), width === 390));
                }
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                if (!mobile) await page.screenshot({path:output+'/menu-cliente-'+width+'.png'});
                await page.screenshot({path:output+'/cliente-'+width+'.png',fullPage:true});
                const dialog = '.fi-modal-open .fi-modal-window';
                for (const [label, heading, note, links, file] of [
                    ['Ver contato', 'Detalhes do contato', 'Disponível pela manhã.', ['tel:+5511999998888', 'tel:+551133336666', 'mailto:ana@example.test'], 'contato'],
                    ['Ver instalação', 'Detalhes da instalação', 'Acesso pela portaria 2.', ['tel:+551133335555', 'mailto:porto@example.test'], 'unidade'],
                ]) {
                    const trigger = details + ' button[aria-label="' + label + '"]';
                    await page.focus(trigger);
                    await page.keyboard.press('Enter');
                    await page.waitForSelector(dialog, {visible:true});
                    await page.waitForNetworkIdle();
                    assert(await page.$eval(dialog, (el, heading, note) => el.innerText.includes(heading)
                        && el.innerText.includes(note) && el.scrollWidth <= el.clientWidth, heading, note));
                    assert.equal(await page.$(dialog + ' :is(textarea,select,input:not([type=hidden]))'), null);
                    for (const href of links) assert(await page.$(dialog + ' a[href="' + href + '"]'));
                    await page.screenshot({path:output+'/ver-'+file+'-'+width+'.png'});
                    if (file === 'contato') await page.keyboard.press('Escape');
                    else await page.locator(dialog + ' button ::-p-text(Fechar)').click();
                    await page.waitForSelector(dialog, {hidden:true});
                    await page.waitForNetworkIdle();
                }
                for (const [button, field] of [['button ::-p-text(Editar cadastro)','legal_name'], ['button[aria-label="Editar contato"]','name'], ['button[aria-label="Editar instalação"]','name']]) {
                    await page.locator(details + ' ' + button).click();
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
                    await page.locator(details + ' button[aria-label="Editar contato"]').click();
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
            if (stage === 'lista' || stage === 'lista-etapas') {
                await page.waitForSelector('.fi-ta', {visible: true});
                assert(await page.evaluate(() => document.body.innerText.includes('14757') && /OS ·|Proposta ·|Solicitação ·/.test(document.body.innerText)));
                assert.equal(await page.$(areas), null);
            } else {
                await openMenu();
                const sections = ['Fluxo', 'Atendimento', ...(itemsTab ? [] : ['Resumo', 'Cliente']), 'Equipamentos e serviços', ...(itemsTab ? ['Serviços', 'Equipamentos'] : []), 'Proposta', 'Ordem de serviço', 'Execução', 'Documentos', 'Histórico'];
                assert.deepEqual(await page.$$eval(areas + ' a', links => links.map(a => a.innerText.trim())),
                    stage.endsWith('pedido') ? sections.filter(label => label !== 'Execução') : sections);
                assert.equal(await page.$eval(areas + ' [aria-current="page"]', e => e.innerText.trim()), itemsTab ? 'Serviços' : 'Resumo');
                if (itemsTab) {
                    assert.equal(await page.$$eval('.case-items-table tbody tr', rows => rows.length), stage === 'itens' ? 1 : 2);
                    assert.equal(await page.$eval('th.ci-mode', el => el.textContent.trim()), 'Modalidade');
                    assert(await page.$$eval('.case-items-table tbody tr', rows => rows.every(row => {
                        const modes = [...row.querySelectorAll('td.ci-mode, .ci-mobile-mode')].filter(el => el.offsetWidth);
                        return modes.length === 1 && modes[0].scrollWidth <= modes[0].clientWidth + 1
                            && ['Externo', 'Laboratório', 'A definir'].includes(modes[0].innerText.trim());
                    })));
                    assert(await page.$$eval('.ci-item-name', labels => labels.every(label => label.offsetHeight <= 24)));
                    assert.equal(await page.$('.case-items-table :is(input, select, textarea, [contenteditable], [aria-label^="Salvar item"])'), null);
                    if (width >= 820) {
                        assert(await page.$eval('.case-items-scroll', el => el.scrollWidth <= el.clientWidth), 'A coluna Ações encobre o total');
                    }
                    assert.equal(await page.$('[aria-label="Editar itens"]'), null);
                    assert.equal((await page.$$('[data-discard-changes]')).length, 1);
                    if (stage === 'itens') assert(await page.$eval('.case-items-table', e => e.innerText.includes('R$ 120,00')));
                } else {
                    const table = '[data-case-summary] .case-items-table';
                    assert(await page.$(table+' [data-item-details]'));
                    assert.equal(await page.$(table+' :is([data-item-actions],[data-reorder-handle],[data-equipment-counter])'), null);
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
                const blocks = ['Informações do atendimento', 'Serviços'];
                if (stage === 'pedido') blocks.push('Observações internas do atendimento');
                if (stage === 'liberada') blocks.push('Proposta comercial', 'Ordem de serviço');
                assert.deepEqual(await page.$$eval('[data-case-summary] .fi-section-header-heading', nodes => nodes.map(n => n.innerText.trim())), blocks);
                assert(await page.$$eval('[data-case-summary] .fi-section, [data-case-summary] .fi-section-header-after-ctn', nodes =>
                    nodes.every(el => el.getBoundingClientRect().right <= innerWidth - 12 && el.getBoundingClientRect().left >= 12)
                ), 'Cartão ou ação do resumo fora da margem em '+width+'px');
                assert.equal(await page.$('[data-case-summary] form, [data-case-summary] input, [data-case-summary] textarea'), null);
                assert.equal(await page.$('.fi-main .fi-collapsed'), null);
                assert(!await page.evaluate(() => document.body.innerText.includes('Pedido e anexos')));
            }
            await page.screenshot({path:output+'/'+stage+'-'+width+'.png',fullPage:['liberada','pedido','lista-etapas'].includes(stage) || mobile});
            if (stage === 'lista-etapas') {
                const rows = await page.$$eval('.fi-ta-table tbody tr.fi-ta-row', records => records.map(row => ({
                    badges: [...row.querySelectorAll('.fi-badge')].filter(b => b.offsetWidth).map(b => b.innerText.trim()),
                    open: [...row.querySelectorAll('a')].some(a => a.innerText.trim() === 'Abrir'
                        && a.querySelector('svg') && /\/atendimentos\/\d+$/.test(a.pathname)),
                    text: row.innerText,
                })));
                assert.equal(rows.length, 5);
                assert(rows.every(row => row.open && row.badges.length === 1), JSON.stringify(rows));
                assert(rows.some(row => row.badges[0] === 'Proposta · Rascunho' && row.text.includes('Conferir proposta')));
                assert(rows.some(row => row.badges[0] === 'Solicitação · Concluída' && row.text.includes('Aguardando proposta')));
                assert(await page.$eval('.fi-ta-table', el => el.getBoundingClientRect().right <= innerWidth), 'Tabela cortada em '+width);
                const filters = '.fi-ta-filters-dropdown .fi-dropdown-trigger button';
                assert(await page.$eval(filters, el => !el.innerText.includes('0') && el.querySelector('svg') !== null));
                await page.focus(filters);
                await page.keyboard.press('Enter');
                await page.waitForSelector('.fi-ta-filters', { visible:true });
                await page.keyboard.press('Escape');
                await page.waitForSelector('.fi-ta-filters', { hidden:true });
                assert.deepEqual(nativeDialogs, []);
            }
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
                await page.waitForFunction(selector => document.activeElement.matches(selector), {}, summary);
                if (stage === 'itens-pedido') {
                    const menu = await rowMenu(null, false);
                    await page.locator(menu+' ::-p-text(Excluir)').click();
                    await page.waitForSelector('.fi-modal-open .fi-modal-window', {visible:true});
                    assert(await page.$eval('.fi-modal-open', el => el.innerText.includes('Excluir item?')));
                    await page.keyboard.press('Escape');
                    await page.waitForSelector('.fi-modal-open .fi-modal-window', {hidden:true});
                    await page.waitForNetworkIdle();
                    assert.equal((await page.$$('.case-items-table tbody tr')).length, 2);
                }
                await editFirstItem();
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
                const drawer = '#case-item-drawer.fi-modal-open';
                const price = drawer + (stage === 'itens' ? ' input[id$=".unit_price"]' : ' input[id$=".negotiated_price"]');
                const saved = stage === 'itens' ? 'R$ 120,00' : 'R$ 10,00';
                const dialog = '.case-items-editor .fi-modal-open:not(#case-item-drawer) .fi-modal-window';
                assert.equal(await page.$eval('td.ci-price', el => el.textContent.trim()), saved);
                await editFirstItem();
                await page.waitForSelector(price, {visible:true});
                await page.waitForNetworkIdle();
                await page.$eval(price, e => {e.focus(); e.select();});
                await page.keyboard.type('150');
                await page.keyboard.press('Tab');
                await page.waitForNetworkIdle();
                await page.waitForFunction(selector => document.querySelector(selector).innerText.includes('R$ 150,00'), {}, drawer);
                assert.equal(await page.$eval('td.ci-price', el => el.textContent.trim()), saved);
                if (stage === 'itens') {
                    await page.$eval(price, el => el.scrollIntoView({block:'center', behavior:'instant'}));
                    await page.screenshot({path:output+'/itens-valores-'+width+'.png'});
                    await page.locator(drawer+' .fi-modal-footer .fi-btn.fi-color-primary').click();
                    await page.waitForSelector(dialog, {visible:true});
                    await page.waitForNetworkIdle();
                    const content = await page.$eval(dialog, e => e.innerText);
                    assert(content.includes('Esta alteração exige uma nova revisão da proposta') && content.includes('Motivo da revisão') && content.includes('R$ 120,00') && content.includes('R$ 150,00'));
                    assert(!content.includes('revisão da OS'));
                    await page.screenshot({path:output+'/confirmar-preco-'+width+'.png'});
                    await page.keyboard.press('Escape');
                    await page.waitForSelector(dialog, {hidden:true});
                    await page.waitForNetworkIdle();
                }
                for (const action of ['escape', 'continue', 'finish']) {
                    if (action === 'finish' && stage === 'itens-pedido' && width === 390) {
                        await page.locator(drawer+' .fi-modal-footer .fi-btn.fi-color-primary').click();
                        break;
                    }
                    await page.locator(drawer+' .fi-modal-footer ::-p-text(Cancelar)').click();
                    await page.waitForSelector(dialog, {visible:true});
                    assert(await page.$eval(dialog, el => el.innerText.includes('Descartar alterações do item?')));
                    if (action === 'escape') await page.keyboard.press('Escape');
                    else await page.locator(dialog+' .fi-modal-footer ::-p-text('+(action === 'continue' ? 'Continuar editando' : 'Descartar alterações')+')').click();
                    await page.waitForSelector(dialog, {hidden:true});
                    await page.waitForNetworkIdle();
                    if (action !== 'finish') assert.equal(await page.$eval(price, el => parseFloat(el.value)), 150);
                }
                await page.waitForSelector(drawer, {hidden:true});
                await page.waitForNetworkIdle();
                const expected = stage === 'itens-pedido' && width === 390 ? 'R$ 150,00' : saved;
                assert.equal(await page.$eval('td.ci-price', el => el.textContent.trim()), expected);
                assert.equal(await page.$eval('td.ci-total', el => el.textContent.trim()), expected);
                await openMenu();
                await Promise.all([page.waitForNavigation(), page.locator(areas+' a[href*="aba=atendimento"]').click()]);
                assert.equal(await page.$('.fi-modal-open'), null);
            }
            if (stage === 'pedido') {
                const modal = '#discard-changes.fi-modal-open .fi-modal-window';
                const input = '[data-request-editor] textarea[id$=".notes"]';
                assert(await page.$('[data-case-summary] a[href*="subaba=servicos"]'));
                await page.locator('[aria-label="Editar observações internas do atendimento"]').click();
                await page.waitForFunction(selector => document.activeElement.matches(selector), {}, input);
                await page.waitForNetworkIdle();
                await page.screenshot({path:output+'/informacoes-'+width+'.png'});
                await page.waitForSelector(input, {visible:true});
                assert.deepEqual(await page.$$eval('#case-request-drawer .fi-modal-footer .fi-btn', buttons => buttons.filter(b => b.offsetWidth).map(b => b.innerText.trim())), ['Cancelar','Salvar']);
                assert.equal((await page.$$('[data-discard-changes]')).length, 1);
                await page.$eval(input, e => {e.focus(); e.select();});
                await page.keyboard.type('Conferir o pedido');
                await page.waitForSelector('.case-advance-button[inert]');
                assert(await page.$('[inert] [aria-label="Mais opções do atendimento"]'));
                for (const action of ['escape','continue','discard']) {
                    if (action === 'escape') await page.keyboard.press('Escape');
                    else if (action === 'continue') await page.locator('#case-request-drawer .fi-modal-close-btn').click();
                    else await page.locator('#case-request-drawer a[x-ref="cancelRequest"]').click();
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
                    assert.equal(await page.$eval(input, e => e.value), 'Conferir o pedido');
                }
                if (width === sizes.at(-1)[0]) {
                    await page.goto('https://localhost/fixture', {waitUntil:'networkidle0'});
                    await page.locator('[aria-label="Editar solicitante e local"]').click();
                    await page.waitForSelector(input, {visible:true});
                    await Promise.all([page.waitForNavigation(), page.locator('#case-request-drawer a[x-ref="cancelRequest"]').click()]);
                    assert.equal(new URL(page.url()).searchParams.get('aba'), 'atendimento');

                    await page.goto('https://localhost/fixture', {waitUntil:'networkidle0'});
                    await page.locator('[aria-label="Editar solicitante e local"]').click();
                    await page.waitForSelector(input, {visible:true});
                    assert.deepEqual(await page.$$eval('#case-request-drawer .fi-modal-footer .fi-btn', buttons => buttons.filter(b => b.offsetWidth).map(b => b.innerText.trim())), ['Cancelar','Salvar']);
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
        // PHPUnit keeps its navigation bridge open for the duration of these captures.
        if (receiptSelection || receiptList || stage === 'editor') process.exit(process.exitCode ?? 0);
    }
})().catch(error=>{console.error(error);process.exitCode=1;});
