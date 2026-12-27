const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const puppeteer = require('puppeteer');
const readline = require('node:readline');

// Only the test transaction handles requests. Chromium never reaches a server.
const lines = readline.createInterface({ input: process.stdin })[Symbol.asyncIterator]();
const origin = 'https://localhost';
const inCase = process.argv[2] === 'case';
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
            return request.respond({ contentType: 'text/html', body: url.pathname === '/fixture' ? html : 'Destino' });
        }
        if (request.method() === 'POST') {
            responses = responses.then(async () => {
                const payload = request.postData();
                console.log(payload);
                const body = (await lines.next()).value;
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
            if (!process.env.SEND_PROPOSAL_SCREENSHOTS) return;
            await page.evaluate(() => document.fonts.ready);
            await page.screenshot({path: path.join(process.env.SEND_PROPOSAL_SCREENSHOTS, name+'-'+width+'.png'), fullPage:inCase && name === 'enviar'});
        };
        await page.evaluate(() => Promise.all(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity).map(a => a.finished.catch(() => {}))));
        if (inCase) {
            const form = '[data-case-delivery] form[wire\\:submit="review"]';
            const mail = form+' input[id$=".smtp"]';
            const whatsapp = form+' input[id$=".chait"]';
            const submit = form+' button[type=submit]';
            const modal = '.fi-modal-open:not([data-discard-changes]) .fi-modal-window';
            const discardModal = '[data-discard-changes].fi-modal-open .fi-modal-window';
            const cancel = form+' a[href*="subaba=visualizar"]';
            await page.waitForSelector(mail, {visible:true});
            assert(await page.$('.case-areas [data-proposal-delivery].fi-active'));
            assert(await page.$('[data-issued-proposal]'));
            assert.equal(await page.$$eval('[data-delivery-channel]', nodes => nodes.length), 2);
            assert.equal(await page.$$eval('[data-discard-changes]', els => els.length), 1);
            assert(await page.$eval(submit, el=>el.disabled));
            await capture('enviar');
            const filters = '[data-delivery-filters-toggle]';
            const filter = '[data-case-delivery] select[wire\\:model\\.live="historyFilters.channel"]';
            await page.waitForSelector(filter, {hidden:true});
            await page.locator(filters).click();
            await page.waitForSelector(filter, {visible:true});
            await page.locator(filters).click();
            await page.waitForSelector(filter, {hidden:true});
            if (await page.$('[data-delivery-actions]')) {
                await page.focus('[data-delivery-actions]');
                await page.keyboard.press('Enter');
                await page.locator('.fi-dropdown-panel ::-p-text(Detalhes)').click();
                await page.waitForSelector(modal, {visible:true});
                assert(await page.$eval(modal, el => el.innerText.includes('Detalhes do envio')));
                await page.waitForFunction(selector => document.querySelector(selector)?.contains(document.activeElement), {}, modal);
                await capture('detalhes-envio');
                await page.keyboard.press('Escape');
                await page.waitForSelector(modal, {hidden:true});
            }
            await Promise.all([page.waitForNavigation(), page.locator(cancel).click()]);
            await page.goto(origin+'/fixture');
            await page.waitForFunction(() => window.Livewire?.all().length);
            await page.focus(mail);
            await page.keyboard.press('Space');
            await page.waitForFunction(() => document.body.innerText.includes('Cópias visíveis'));
            await page.waitForFunction(selector => !document.querySelector(selector).disabled, {}, submit);
            assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            await page.$eval(mail, el => el.scrollIntoView({block:'center',behavior:'instant'}));
            await capture('destinatarios');
            await page.focus(whatsapp);
            await page.keyboard.press('Space');
            await page.waitForFunction(() => document.body.innerText.includes('Telefones com DDI'));
            assert(await page.$eval(mail, el => el.checked));
            assert(await page.$eval(whatsapp, el => el.checked));
            assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            const overflow = await page.$$eval('[data-case-delivery] *', els => els.filter(el=> el.getBoundingClientRect().right > innerWidth + 1 && el.offsetWidth).slice(0, 8).map(el=>[el.tagName, el.className, el.offsetWidth]));
            assert.deepEqual(overflow, []);
            await page.locator(cancel).click();
            await page.waitForSelector(discardModal, {visible:true});
            await page.locator(discardModal+' button::-p-text(Continuar editando)').click();
            await page.waitForSelector(discardModal, {hidden:true});
            assert(await page.$eval(mail, el=>el.checked));
            await page.locator(cancel).click();
            await page.waitForSelector(discardModal, {visible:true});
            await Promise.all([page.waitForNavigation(), page.locator(discardModal+' .fi-color-danger.fi-btn').click()]);
            assert.equal(new URL(page.url()).searchParams.get('subaba'), 'visualizar');
            await page.goto(origin+'/fixture');
            await page.waitForFunction(() => window.Livewire?.all().length);
            await page.focus(mail);
            await page.keyboard.press('Space');
            await page.waitForFunction(() => document.body.innerText.includes('Cópias visíveis'));
            await page.locator(cancel).click();
            await page.waitForSelector(discardModal, {visible:true});
            await page.keyboard.press('Escape');
            await page.waitForSelector(discardModal, {hidden:true});
            assert(await page.$eval(mail, el=>el.checked));
            await page.locator(submit).click();
            await page.waitForSelector(modal, {visible:true});
            await page.waitForFunction(() => document.body.innerText.includes('Olá, Ana!'));
            await page.evaluate(() => Promise.all(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity).map(a => a.finished.catch(() => {}))));
            await capture('confirmar-envio');
            await page.keyboard.press('Escape');
            await page.waitForSelector(modal, {hidden:true});
            assert(await page.$eval(mail, el=>el.checked));
            await page.locator(submit).click();
            await page.waitForSelector(modal, {visible:true});
            await Promise.all([page.waitForNavigation(), page.locator(modal+' button[type=submit]').click()]);
            assert.equal(new URL(page.url()).searchParams.get('subaba'), 'enviar');
            assert.deepEqual(errors, []);
            return;
        }
        const edit = async () => {
            const btn = await page.waitForSelector('button::-p-text(Enviar ao cliente)', {visible:true});
            await btn.focus();
            await page.keyboard.press('Enter');
            await page.waitForSelector('[data-share-document]', {visible:true});
        };
        await edit();
        await page.keyboard.press('Escape');
        await page.waitForFunction(() => !document.querySelector('[data-share-document]'));
        await edit();
        const mail = drawer + ' input[id$=".smtp"]';
        await page.locator(mail).click();
        await page.waitForFunction(() => document.body.innerText.includes('Cópias visíveis'));
        await page.evaluate(() => Promise.all(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity).map(a => a.finished.catch(() => {}))));
        await capture('envio');
        await page.keyboard.press('Escape');
        await page.waitForSelector(discard, {visible:true});
        await page.keyboard.press('Escape');
        await page.waitForSelector(discard, {hidden:true});
        assert(await page.$eval(mail, el=>el.checked));
        await page.locator(drawer+' button[type="submit"]').click();
        await page.waitForFunction(() => document.body.innerText.includes('Olá, Ana!'));
        assert(await page.$eval(drawer, el=>el.scrollWidth <= el.clientWidth + 1));
        await capture('conferencia');
        await page.locator(drawer+' button[type="submit"]').click();
        await page.waitForFunction(() => !document.querySelector('[data-share-document]'));
        await page.waitForFunction(() => document.body.innerText.includes('Pendente'));
        await edit();
        await page.locator(mail).click();
        await page.waitForFunction(() => document.body.innerText.includes('Cópias visíveis'));
        await page.evaluate(() => document.querySelector('a[href*="/settings/company"]').click());
        await page.waitForSelector('#discard-changes.fi-modal-open .fi-modal-window', {visible:true});
        await Promise.all([page.waitForNavigation(), page.click('#discard-changes .fi-color-danger.fi-btn')]);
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
