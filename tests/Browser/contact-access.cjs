const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const puppeteer = require('puppeteer');
const lines = require('node:readline').createInterface({input: process.stdin})[Symbol.asyncIterator]();

(async () => {
    const {html, actions} = JSON.parse((await lines.next()).value);
    const browser = await puppeteer.launch({headless: true});
    try {
        for (const width of [1366, 390]) {
            const page = await browser.newPage();
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            page.on('dialog', async dialog => { errors.push(dialog.type()); await dialog.dismiss(); });
            await page.setViewport({width, height: 844});
            page.setDefaultTimeout(6000);
            let responses = Promise.resolve();
            await page.setRequestInterception(true);
            page.on('request', request => {
                const url = new URL(request.url());
                if (url.protocol === 'data:') return request.continue();
                if (url.origin !== 'https://localhost') return request.abort();
                if (request.isNavigationRequest()) return request.respond({contentType: 'text/html', body: html});
                if (request.method() === 'POST') {
                    responses = responses.then(async () => {
                        console.log(request.postData());
                        await request.respond({contentType: 'application/json', body: (await lines.next()).value});
                    });
                    return;
                }
                const asset = url.pathname.endsWith('/livewire.min.js')
                    ? 'vendor/livewire/livewire/dist/livewire.min.js' : path.join('public', url.pathname);
                const contentType = {'.js':'text/javascript', '.css':'text/css', '.woff2':'font/woff2'}[path.extname(asset)];
                if (!contentType || !fs.existsSync(asset)) return request.abort();
                return request.respond({contentType, body: fs.readFileSync(asset)});
            });
            await page.goto('https://localhost/fixture', {waitUntil: 'networkidle2'});
            for (const label of actions) {
                const trigger = await page.waitForSelector('tr.fi-ta-row .fi-dropdown-trigger button', {visible: true});
                await trigger.focus();
                await page.keyboard.press('Enter');
                const action = await page.waitForFunction(text => [...document.querySelectorAll('.fi-dropdown-panel button')]
                    .find(button => button.offsetWidth && button.innerText.trim() === text), {}, label);
                await action.asElement().focus();
                await page.keyboard.press('Enter');
                const modal = await page.waitForSelector('.fi-modal-open .fi-modal-window', {visible: true});
                await modal.evaluate(el => Promise.allSettled(el.getAnimations().map(a => a.finished)));
                const content = await modal.evaluate(el => el.innerText);
                if (label === 'Editar') {
                    assert.match(content, /Ana Fictícia/);
                    assert.match(content, /Nenhuma unidade adicional/);
                    await checkCustomerButtons(page, modal, width);
                } else if (label.startsWith('Enviar')) {
                    assert.match(content, /E-mail/i);
                    assert.match(content, /WhatsApp/);
                    assert.match(content, /ana@example.test/);
                    await page.focus('.fi-modal-open input[id$=".whatsapp"]');
                    await page.keyboard.press('Space');
                    await page.waitForSelector('.fi-modal-open input[id$=".chait_confirm"]', {visible: true});
                    assert(await page.$eval('.fi-modal-open select[id$=".phone_key"]', el => el.selectedOptions[0].text.includes('5511912345678')));
                    assert(!await page.$eval('.fi-modal-open input[id$=".chait_confirm"]', el => el.checked));
                } else {
                    assert.match(content, /Bloquear acesso de Ana Fictícia/);
                }
                assert(await modal.evaluate(el => el.scrollWidth <= el.clientWidth + 1 && el.clientWidth <= innerWidth));
                await page.keyboard.press('Escape');
                await page.waitForSelector('.fi-modal-open', {hidden: true});
            }
            assert.deepEqual(errors, []);
            await page.close();
        }
    } finally {
        await browser.close();
        process.stdin.destroy();
    }
})().catch(error => {
    console.error(error);
    process.exit(1);
});

async function checkCustomerButtons(page, modal, width) {
    const contacts = await modal.waitForSelector('a.fi-btn[href*="aba=contatos"]', {visible: true});
    const units = await modal.waitForSelector('a.fi-btn[href*="aba=unidades"]', {visible: true});
    await page.evaluate(() => document.fonts.ready);
    const section = await contacts.evaluateHandle(link => link.closest('.fi-section'));
    await section.evaluate(el => el.scrollIntoView({block: 'center', behavior: 'instant'}));
    for (const button of [contacts, units]) {
        assert.equal(await button.evaluate(el => el.target), '_blank');
        assert(await button.evaluate(el => {
            const content = document.createRange();
            content.selectNodeContents(el);
            return el.scrollWidth <= el.clientWidth + 1 && el.querySelector('svg') !== null &&
                content.getBoundingClientRect().height <= parseFloat(getComputedStyle(el).lineHeight) + 2;
        }));
    }
    const a = await contacts.boundingBox();
    const b = await units.boundingBox();
    if (width === 390) {
        assert(b.y > a.y + a.height);
    } else {
        assert(Math.abs(a.y - b.y) < 1 && b.x > a.x + a.width);
    }
    if (process.env.CUSTOMER_BUTTON_CAPTURE_DIR) {
        const box = await section.asElement().boundingBox();
        await page.screenshot({
            path: path.join(process.env.CUSTOMER_BUTTON_CAPTURE_DIR, 'botoes-cliente-' + width + '.png'),
            clip: {x: box.x - 8, y: box.y - 8, width: box.width + 16, height: box.height + 16},
        });
    }
    await contacts.focus();
    await page.keyboard.press('Tab');
    assert(await units.evaluate(el => document.activeElement === el));
}
