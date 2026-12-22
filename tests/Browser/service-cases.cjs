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
        for (const [width,height] of [[1366,768],[820,1024],[390,844]]) {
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
                await page.focus('.flow-head a[href="#etapa-atual"]');
                await page.keyboard.press('Enter');
                await page.waitForFunction(() => document.activeElement.id === 'etapa-atual');
                await page.focus('.flow-head a.fi-btn');
                await page.keyboard.press('Tab');
                assert(await page.evaluate(() => document.activeElement.matches('.flow-metrics a')));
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
            if (['concluir','concluido','os-cancelar'].includes(stage)) {
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                if (stage === 'concluido') {
                    assert(await page.evaluate(() => document.body.innerText.includes('Atendimento concluído')));
                    assert.equal(await page.$('[aria-label="Mais opções do atendimento"]'), null);
                } else {
                    if (stage === 'os-cancelar') {
                        await page.locator('[aria-label="Mais opções da OS"]').click();
                        await page.locator('::-p-text(Cancelar OS)').click();
                    } else {
                        await page.locator('::-p-text(Concluir atendimento)').click();
                    }
                    await page.waitForSelector('.fi-modal-open .fi-modal-window', {visible:true});
                    await page.waitForNetworkIdle();
                    const heading = stage === 'os-cancelar' ? 'Cancelar ordem de serviço?' : 'Concluir atendimento?';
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
            if (stage === 'proposta-informacoes') {
                const preview = 'a[data-proposal-preview]';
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
                } else {
                    assert.equal(await page.$('[data-sheet-zoom]'), null);
                    assert(await page.$('.case-proposal a[href*="subaba=informacoes"]'));
                }
                if (order && stage !== 'os-rascunho') {
                    if (stage === 'os-liberada') assert.equal(await page.$('.proposal-view .fi-btn'), null);
                    else {
                        assert(await page.$eval('.proposal-view .fi-btn', e => e.disabled));
                        assert(await page.$('#os-pending'));
                    }
                    await page.close();
                    continue;
                }
                if (order) assert(await page.$('.proposal-view a.fi-btn[href*="aba="]'));
                await page.locator(order ? '.proposal-view button.fi-btn' : '.case-proposal button.fi-btn').click();
                await page.waitForSelector('.fi-modal-open .fi-modal-window', {visible:true});
                await page.keyboard.press('Escape');
                await page.waitForSelector('.fi-modal-open .fi-modal-window', {hidden:true});
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (stage === 'lista') {
                await page.waitForSelector('.fi-ta', {visible: true});
                assert(await page.evaluate(() => document.body.innerText.includes('14757') && document.body.innerText.includes('Aberto')));
                assert.equal(await page.$(areas), null);
            } else {
                await openMenu();
                const sections = ['Atendimento', 'Fluxo', 'Itens', 'Proposta', 'Ordem de serviço', 'Recebimentos e devoluções', 'Execução', 'Documentos', 'Histórico'];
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
                assert(await page.evaluate(selector => document.activeElement.matches(selector), areas + ' a[href*="aba=fluxo"]'));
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
                const file = 'a[href*="/private-files/"]';
                assert(await page.evaluate(() => document.body.innerText.includes('Pedido de compra.pdf')));
                const toggle = (await page.$$('.fi-main .fi-section-collapse-btn'))[1];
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
                await page.locator('::-p-text(Cancelar atendimento)').click();
                await page.waitForSelector('.fi-modal-open textarea', {visible:true});
                await page.waitForNetworkIdle();
                await page.screenshot({path:output+'/cancelar-atendimento-'+width+'.png'});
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
                const modal = '#discard-changes.fi-modal-open .fi-modal-window';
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
                    assert.equal(await page.$eval(price, e => parseFloat(e.value)),150);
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
