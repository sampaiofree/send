const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const puppeteer = require('puppeteer');
const readline = require('node:readline');

// Only the test transaction handles requests. Chromium never reaches a server.
const lines = readline.createInterface({ input: process.stdin })[Symbol.asyncIterator]();
const origin = 'https://localhost';
const credential = '[data-credential]';
const secret = 'browser-FICTITIOUS-value';
const drawer = 'form[data-local-credential]';
const discard = '.fi-modal-open[role="alertdialog"] .fi-modal-window';
let responses = Promise.resolve();

async function check(browser, html, width) {
    const page = await browser.newPage();
    const errors = [];
    page.setDefaultTimeout(8000);
    await page.setViewport({ width, height: 844 });
    page.on('pageerror', e => errors.push(e.message));
    page.on('dialog', async d => { errors.push(d.type()); await d.dismiss(); });
    await page.setRequestInterception(true);
    page.on('request', async request => {
        const url = new URL(request.url());
        if (url.protocol === 'data:') return request.continue();
        if (url.hostname !== 'localhost') return request.abort();
        if (request.isNavigationRequest()) {
            if (url.pathname !== '/fixture') await new Promise(resolve => setTimeout(resolve, 1600));
            if (url.pathname.endsWith('/settings/message-templates')) {
                await responses;
                console.log('templates');
                return request.respond({contentType: 'text/html', body: JSON.parse((await lines.next()).value)});
            }
            return request.respond({ contentType: 'text/html', body: url.pathname === '/fixture' ? html : 'Destino' });
        }
        if (request.method() === 'POST') {
            responses = responses.then(async () => {
                const payload = request.postData();
                if (payload.includes(secret) && !payload.includes('"credential":"'+secret+'"')) errors.push('Secret in component state');
                console.log(payload);
                const body = (await lines.next()).value;
                if (body.includes(secret)) errors.push('Secret in response');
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
            if (!process.env.SEND_INTEGRATION_SCREENSHOTS) return;
            await page.evaluate(() => document.fonts.ready);
            await page.screenshot({path: path.join(process.env.SEND_INTEGRATION_SCREENSHOTS, name+'-'+width+'.png'), fullPage:true});
        };
        await page.evaluate(() => Promise.all(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity).map(a => a.finished.catch(() => {}))));
        const menuNotice = '#fi-main-sidebar [data-settings-notice="communications"]';
        const pageNotice = '[data-settings-callout="communications"]';
        await page.waitForSelector(menuNotice + '[data-level="warning"]');
        await page.waitForSelector(pageNotice, { visible: true });
        await capture('integracoes');
        const tabs = 'nav[aria-label="Comunicações"]';
        assert.equal(await page.$$eval(tabs + ' a', links => links.length), 2);
        assert(await page.$(tabs + ' a.fi-active[href$="/settings/integrations"]'));
        assert(await page.evaluate(() => document.body.innerText.includes('Fila de envios')));
        const sample = await page.waitForSelector('button.fi-ac-link-action[wire\\:click*="sample"]', {visible:true});
        await sample.focus();
        await page.keyboard.press('Enter');
        const json = 'textarea[aria-label="Exemplo de webhook do Chait"]';
        await page.waitForSelector(json, {visible:true});
        const payload = JSON.parse(await page.$eval(json, el => el.value));
        assert.deepEqual(Object.keys(payload), ['event_id', 'whatsapp', 'nome', 'mensagem']);
        assert.equal(payload.whatsapp, 'telefone-ficticio');
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await page.keyboard.press('Escape');
        await page.waitForSelector(json, {hidden:true});
        const recipient = 'input[id$=".recipient"]';
        const openTest = async () => {
            const button = await page.waitForSelector('button::-p-text(Testar)', {visible:true});
            await button.focus();
            await page.keyboard.press('Enter');
            await page.waitForSelector(recipient, {visible:true});
            assert.equal(await page.$eval(recipient, el => el.value), '');
        };
        await openTest();
        await page.waitForFunction(() => document.activeElement?.id.endsWith('.recipient'));
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await page.evaluate(() => Promise.all(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity).map(a => a.finished.catch(() => {}))));
        await capture('destinatario');
        await page.locator('button::-p-text(Cancelar)').click();
        await page.waitForSelector(recipient, {hidden:true});
        await openTest();
        const address = 'destino-' + width + '@example.org';
        await page.type(recipient, address);
        await page.keyboard.press('Escape');
        await page.waitForFunction(() => document.body.innerText.includes('Descartar destinatário?'));
        await page.keyboard.press('Escape');
        await page.waitForFunction(() => !document.body.innerText.includes('Descartar destinatário?'));
        assert.equal(await page.$eval(recipient, el => el.value), address);
        await page.locator('button::-p-text(Cancelar)').click();
        await page.locator('.fi-modal-open button.fi-color-danger').click();
        await page.waitForSelector(recipient, {hidden:true});
        await openTest();
        await page.type(recipient, 'invalido');
        await page.keyboard.press('Enter');
        await page.waitForFunction(() => document.body.innerText.includes('Informe um e-mail válido.'));
        assert.equal(await page.$eval(recipient, el => el.value), 'invalido');
        await page.locator(recipient).fill(address);
        assert.equal(await page.$eval(recipient, el => el.value), address);
        await page.keyboard.press('Enter');
        await page.waitForSelector(recipient, {hidden:true});
        await page.waitForFunction(() => document.body.innerText.includes('Teste concluído'));
        await page.waitForFunction(selector => !document.querySelector(selector), {}, menuNotice + ', ' + pageNotice);
        await page.locator('.fi-no-notification-close-btn').click();
        await page.waitForSelector('.fi-no-notification', {hidden:true});
        const savedPassword = drawer + ' .fi-badge.fi-color-success';
        const edit = async () => {
            const button = await page.waitForSelector('button::-p-text(Editar)', {visible:true});
            await button.focus();
            await page.keyboard.press('Enter');
            await page.waitForSelector(credential, {visible:true});
            assert.equal(await page.$eval(credential, el => el.value.length), 0);
            await page.waitForSelector(savedPassword, {visible:true});
            assert.equal(await page.$eval(savedPassword, el => el.innerText.trim()), 'Senha cadastrada');
        };
        await edit();
        await page.evaluate(() => Promise.all(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity).map(a => a.finished.catch(() => {}))));
        await capture('smtp');
        await page.keyboard.press('Escape');
        await page.waitForSelector(credential, {hidden:true});
        await page.waitForSelector(drawer, {hidden:true});
        await page.waitForFunction(() => !document.querySelector('[data-local-credential]'));
        await edit();
        await page.type(credential, secret);
        await page.waitForSelector(savedPassword, {hidden:true});
        await page.$eval(credential, el => el.select());
        await page.keyboard.press('Backspace');
        assert.equal(await page.$eval(credential, el => el.value.length), 0);
        await page.waitForSelector(savedPassword, {visible:true});
        await page.type(credential, secret);
        await page.keyboard.press('Escape');
        await page.waitForSelector(discard, {visible:true});
        await page.keyboard.press('Escape');
        await page.waitForFunction(() => !document.body.innerText.includes('Os dados que você alterou serão perdidos.'));
        await page.waitForSelector(credential, {visible:true});
        assert(await page.$eval(credential, (el, expected) => el.value === expected, secret));
        const encryption = drawer + ' select[id$=".encryption"]';
        const port = drawer + ' input[id$=".port"]';
        await page.select(encryption, 'tls');
        await page.waitForFunction(selector => document.querySelector(selector).value === '465', {}, port);
        await page.$eval(port, el => { el.value = '2525'; el.dispatchEvent(new Event('input',{bubbles:true})); });
        await page.select(encryption, 'starttls');
        assert.equal(await page.$eval(port, el => el.value), '2525');
        await page.$eval(port, el => { el.value = '587'; el.dispatchEvent(new Event('input',{bubbles:true})); });
        const host = drawer + ' input[id$=".host"]';
        await page.$eval(host, el => { el.value = '127.0.0.1'; el.dispatchEvent(new Event('input',{bubbles:true})); });
        await page.locator(drawer+' button[type="submit"]').click();
        await page.waitForFunction(() => document.body.innerText.includes('nome DNS completo'));
        assert.equal(await page.$eval(credential, el => el.value.length), 0);
        assert.equal(await page.$eval(host, el => el.value), '127.0.0.1');
        await page.$eval(host, el => { el.value = 'smtp.example.com'; el.dispatchEvent(new Event('input',{bubbles:true})); });
        await page.type(credential, secret);
        // Each viewport must submit a real change, even when reusing the previous password.
        await page.locator(drawer + ' input[id$=".from_name"]').fill('Remetente ' + width);
        await page.locator(drawer+' button[type="submit"]').click();
        await page.waitForFunction(() => !document.querySelector('[data-local-credential]'));
        await page.waitForSelector(menuNotice + '[data-level="warning"]');
        await page.waitForSelector(pageNotice, { visible: true });
        await edit();
        await page.type(credential, secret);
        await page.evaluate(selector => document.querySelector(selector).click(), tabs + ' a[href$="/settings/message-templates"]');
        await page.waitForSelector('#discard-changes.fi-modal-open .fi-modal-window', {visible:true});
        await Promise.all([page.waitForNavigation(), page.click('#discard-changes .fi-color-danger.fi-btn')]);
        await page.waitForFunction(() => window.Livewire?.all().length);
        assert(await page.$(tabs + ' a.fi-active[href$="/settings/message-templates"]'));
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await page.evaluate(() => Promise.all(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity).map(a => a.finished.catch(() => {}))));
        await capture('modelos');
        const preview = '[data-email-preview]';
        const openPreview = await page.waitForSelector('button::-p-text(Prévia e teste)', {visible:true});
        await openPreview.focus();
        await page.keyboard.press('Enter');
        const iframe = await page.waitForSelector(preview + ' iframe', {visible:true});
        const email = await iframe.contentFrame();
        await email.waitForSelector('.mail-action');
        assert(await email.evaluate(() => !document.querySelector('[href]') && document.documentElement.scrollWidth <= innerWidth));
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await page.evaluate(() => Promise.all(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity).map(a => a.finished.catch(() => {}))));
        await email.waitForFunction(() => document.querySelector('.mail-logo')?.naturalWidth > 0);
        assert(await email.evaluate(() => document.body.innerText.includes('contato@example.org')));
        assert(await email.evaluate(() => document.body.innerText.includes('CNPJ 00.000.000/0000-00')));
        await capture('previa');
        if (process.env.SEND_INTEGRATION_SCREENSHOTS) {
            const sample = await browser.newPage();
            await sample.setViewport({width: Math.min(width, 760), height: 600});
            await sample.setJavaScriptEnabled(false);
            await sample.setOfflineMode(true);
            await sample.setContent(await iframe.evaluate(el => el.srcdoc));
            await sample.screenshot({path: path.join(process.env.SEND_INTEGRATION_SCREENSHOTS, 'email-'+width+'.png'), fullPage:true});
            await sample.close();
        }
        await page.focus(preview + ' button:first-child');
        await page.keyboard.press('Space');
        await page.waitForFunction(() => document.querySelector('[data-email-preview] iframe').clientWidth >= 630);
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await page.focus(preview + ' button:last-child');
        await page.keyboard.press('Space');
        await page.waitForSelector(preview + ' button:last-child[aria-pressed="true"]');
        await page.waitForFunction(() => document.querySelector('[data-email-preview] iframe').clientWidth <= 390);
        await capture('previa-celular');
        await page.keyboard.press('Escape');
        await page.waitForSelector(preview, {hidden:true});
        const editor = await page.waitForSelector('button::-p-text(Editar)', {visible:true});
        await editor.focus();
        await page.keyboard.press('Enter');
        await page.waitForSelector('[data-template-body]', {visible:true});
        await page.waitForFunction(() => document.body.innerText.includes('Prévia com dados fictícios'));
        await page.keyboard.press('Escape');
        await page.waitForSelector('[data-template-body]', {hidden:true});
        await page.waitForFunction(() => !document.querySelector('[data-template-body]'));
        await page.focus('[data-message-event="certificate_available"] button');
        await page.keyboard.press('Enter');
        await page.waitForSelector('[data-template-body]', {visible:true});
        await page.waitForFunction(() => document.body.innerText.includes('{link_portal}'));
        assert(!await page.evaluate(() => document.body.innerText.includes('{link_proposta}')));
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await page.evaluate(() => Promise.all(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity).map(a => a.finished.catch(() => {}))));
        await capture('modelo-certificado');
        await page.focus('[data-template-body]');
        await page.keyboard.type(' Atendimento');
        await page.waitForFunction(() => document.querySelector('[data-email-preview] iframe')?.srcdoc.includes(' Atendimento'));
        await page.keyboard.press('Escape');
        await page.waitForSelector(discard, {visible:true});
        await page.keyboard.press('Escape');
        await page.waitForSelector(discard, {hidden:true});
        assert((await page.$eval('[data-template-body]', e => e.value)).includes('Atendimento'));
        await page.locator('button::-p-text(Cancelar)').click();
        await page.waitForSelector(discard, {visible:true});
        await page.click(discard+' .fi-color-danger.fi-btn');
        await page.waitForFunction(() => !document.querySelector('[data-template-body]'));
        await page.focus(tabs + ' a[href$="/settings/integrations"]');
        await Promise.all([page.waitForNavigation(), page.keyboard.press('Enter')]);
        assert(new URL(page.url()).pathname.endsWith('/settings/integrations'));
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
