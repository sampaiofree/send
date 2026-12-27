const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const puppeteer = require('puppeteer');
const lines = require('node:readline').createInterface({ input: process.stdin })[Symbol.asyncIterator]();

async function check(browser) {
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('dialog', async dialog => { errors.push(dialog.type()); await dialog.dismiss(); });
    page.setDefaultTimeout(7000);
    await page.setViewport({ width: 1440, height: 900 });
    const admin = JSON.parse((await lines.next()).value);
    let responses = Promise.resolve();
    await page.setRequestInterception(true);
    page.on('request', request => {
        const url = new URL(request.url());
        if (url.protocol === 'data:') return request.continue();
        if (url.hostname !== 'localhost') return request.abort();
        if (request.method() === 'POST' || url.pathname === '/app/login') {
            responses = responses.then(async () => {
                const login = request.isNavigationRequest();
                console.log(login ? JSON.stringify('login') : request.postData());
                const body = (await lines.next()).value;
                await request.respond(login ? { contentType: 'text/html', body: JSON.parse(body) }
                    : { contentType: 'application/json', body });
            });
            return;
        }
        if (request.isNavigationRequest()) {
            return request.respond({ contentType: 'text/html', body: url.pathname === '/admin/empresas' ? admin : 'OK' });
        }
        const asset = /\/livewire\.min\.js$/.test(url.pathname)
            ? 'vendor/livewire/livewire/dist/livewire.min.js' : path.join('public', url.pathname);
        const contentType = { '.js': 'text/javascript', '.css': 'text/css', '.woff2': 'font/woff2' }[path.extname(asset)];
        if (!contentType || !fs.existsSync(asset)) return request.abort();
        return request.respond({ contentType, body: fs.readFileSync(asset) });
    });
    const click = async label => {
        const button = await page.waitForFunction(text => Array.from(document.querySelectorAll('button'))
            .find(b => b.offsetWidth && !b.disabled && b.innerText.trim() === text), {}, label);
        await button.asElement().click();
    };
    const fill = async (key, value) => {
        const input = await page.waitForSelector('input[id$=".' + key + '"]', { visible: true });
        await input.type(value);
    };
    try {
        await page.goto('http://localhost/admin/empresas', { waitUntil: 'networkidle2' });
        await click('Nova empresa');
        await fill('slug', 'empresa-browser');
        await fill('legal_name', 'Empresa Browser');
        await fill('tax_id', '12345678000195');
        assert.equal(await page.$eval('input[id$=".tax_id"]', el => el.value), '12.345.678/0001-95');
        await page.setViewport({ width: 390, height: 844 });
        await fill('phone', '11912345678');
        assert.equal(await page.$eval('input[id$=".phone"]', el => el.value), '(11) 91234-5678');
        await fill('owner_name', 'Exemplo');
        const email = 'owner-browser@example.test';
        await fill('owner_email', email);
        await click('Cadastrar empresa');
        const secret = await page.waitForSelector('[x-text="access.password"]', { visible: true });
        const temporary = await secret.evaluate(el => el.textContent);
        assert(temporary.length === 20);
        assert(await page.evaluate(() => document.body.scrollWidth <= window.innerWidth));
        await click('Concluir');
        await page.waitForFunction(() => !document.querySelector('[x-text="access.password"]'));
        assert.deepEqual(await page.evaluate(value => Array.from(document.querySelectorAll('*')).flatMap(el => Array.from(el.attributes).filter(a => a.value.includes(value)).map(a => a.name)), temporary), []);
        assert(!await page.evaluate(value => document.documentElement.innerHTML.includes(value), temporary));
        await page.goto('http://localhost/app/login', { waitUntil: 'networkidle2' });
        await fill('email', email);
        await fill('password', temporary);
        await page.keyboard.press('Enter');
        await page.waitForSelector('input[id$=".password_confirmation"]', { visible: true });
        assert.equal(await page.$eval('input[id$=".password"]', el => el.value.length), 0);
        await fill('password', 'minha-senha-de-teste');
        await fill('password_confirmation', 'minha-senha-de-teste');
        await click('Salvar e entrar');
        await page.waitForFunction(() => location.pathname !== '/app/login');
        assert.deepEqual(errors, []);
    } catch (error) {
        console.error(page.url(), errors);
        throw error;
    }
}

(async () => {
    const browser = await puppeteer.launch({ headless: true });
    try {
        await check(browser);
    } finally {
        await browser.close();
        process.stdin.destroy();
    }
})().catch(error => {
    console.error(error);
    process.exit(1);
});
