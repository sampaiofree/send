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
    const order = stage.startsWith('os-');
    const sheet = order || stage.startsWith('proposta');
    const output = process.env.CASE_CAPTURE_DIR || 'docs/evidencias/DEV-ATD/' + (order ? 'os' : 'proposta');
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
            await page.goto('https://localhost/fixture' + (stage === 'edicao' ? '?aba=itens#case-items' : ''), {waitUntil:'networkidle0'});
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
                await page.locator('[data-sheet-zoom]').click();
                await page.waitForSelector('[data-sheet-zoom][aria-pressed=true]');
                assert(await page.$eval('.proposal-scroll', e => e.scrollWidth > e.clientWidth));
                await page.locator('[data-sheet-zoom]').click();
                if (order && stage !== 'os-rascunho') {
                    if (stage === 'os-liberada') assert.equal(await page.$('.proposal-view .fi-btn'), null);
                    else {
                        assert(await page.$eval('.proposal-view .fi-btn', e => e.disabled));
                        assert(await page.$('#os-pending'));
                    }
                    await page.close();
                    continue;
                }
                assert(await page.$('.proposal-view a.fi-btn[href*="aba="]'));
                await page.locator('.proposal-view button.fi-btn').click();
                await page.waitForSelector('.fi-modal-open .fi-modal-window', {visible:true});
                await page.keyboard.press('Escape');
                await page.waitForSelector('.fi-modal-open .fi-modal-window', {hidden:true});
                assert.deepEqual(nativeDialogs, []);
                await page.close();
                continue;
            }
            if (stage === 'lista') {
                await page.waitForSelector('.fi-ta', {visible: true});
                assert(await page.evaluate(() => document.body.innerText.includes('14757')));
                assert.equal(await page.$(areas), null);
            } else {
                await openMenu();
                const sections = ['Atendimento', 'Itens', 'Proposta', 'Ordem de serviço', 'Recebimento', 'Execução', 'Documentos', 'Histórico'];
                assert.deepEqual(await page.$$eval(areas + ' a', links => links.map(a => a.innerText.trim())),
                    stage === 'pedido' ? sections.filter(label => label !== 'Execução') : sections);
                assert.equal(await page.$eval(areas + ' [aria-current="page"]', e => e.innerText.trim()), ['itens', 'edicao'].includes(stage) ? 'Itens' : 'Atendimento');
                if (stage === 'itens') {
                    assert.equal(await page.$$eval('.case-lines > div', rows => rows.length), 1);
                    assert(await page.$eval('.case-lines', e => e.innerText.includes('Ensaio de válvula · RBLE') && e.innerText.includes('R$ 120,00')));
                } else {
                    assert.equal(await page.$('.case-lines'), null);
                }
                assert.equal(await page.$('.case-tabs'), null);
                assert.equal(await page.$('.case-actions'), null);
                if (stage === 'itens') assert(await page.$('a[href$="aba=itens#case-items"]'));
                if (stage === 'liberada') {
                    assert(await page.$('a[href$="#case-contact"]'));
                    assert(await page.$('a[href$="#case-terms"]'));
                    assert(await page.$('button[aria-label="Editar planejamento"]'));
                }
                await page.focus(areas + ' a');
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
            if (stage === 'edicao') {
                assert(await page.$eval('#case-items', e => e.getBoundingClientRect().top >= 60 && e.getBoundingClientRect().top < innerHeight));
                assert(await page.$('a[href*="aba=itens"].fi-btn'));
                await page.$eval('input[id$="unit_price"]', e => e.scrollIntoView({block: 'center'}));
                await page.waitForNetworkIdle();
            }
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
            await page.screenshot({path:output+'/'+stage+'-'+width+'.png',fullPage:stage === 'liberada' || (mobile && stage !== 'edicao')});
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
                await page.locator('[aria-label="Mais opções da solicitação"]').click();
                await page.locator('::-p-text(Cancelar solicitação)').click();
                await page.waitForSelector('.fi-modal-open textarea', {visible:true});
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
            if (stage === 'edicao') {
                const price = 'input[id$="unit_price"]';
                const modal = '#discard-changes.fi-modal-open .fi-modal-window';
                await page.waitForSelector(price, {visible:true});
                await page.$eval(price, e => {e.focus(); e.select();});
                await page.keyboard.type('150');
                await page.keyboard.press('Tab');
                await page.waitForNetworkIdle();
                await responses;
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
