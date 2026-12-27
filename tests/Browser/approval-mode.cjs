const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const puppeteer = require('puppeteer');
const lines = require('node:readline').createInterface({ input: process.stdin })[Symbol.asyncIterator]();

async function check(browser, width) {
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('dialog', async dialog => { errors.push(dialog.type()); await dialog.dismiss(); });
    page.setDefaultTimeout(6000);
    await page.setViewport({ width, height: 900 });
    const fixture = 'http://localhost/settings/users';
    const html = JSON.parse((await lines.next()).value);
    let responses = Promise.resolve();
    await page.setRequestInterception(true);
    page.on('request', request => {
        const url = new URL(request.url());
        if (url.protocol === 'data:') return request.continue();
        if (url.origin !== 'http://localhost') return request.abort();
        if (request.method() === 'POST') {
            responses = responses.then(async () => {
                console.log(request.postData());
                await request.respond({ contentType: 'application/json', body: (await lines.next()).value });
            });
            return;
        }
        if (request.isNavigationRequest()) {
            return request.respond({ contentType: 'text/html', body: html });
        }
        const asset = /\/livewire\.min\.js$/.test(url.pathname)
            ? 'vendor/livewire/livewire/dist/livewire.min.js' : path.join('public', url.pathname);
        const contentType = { '.js': 'text/javascript', '.css': 'text/css', '.woff2': 'font/woff2' }[path.extname(asset)];
        if (!contentType || !fs.existsSync(asset)) return request.abort();
        return request.respond({ contentType, body: fs.readFileSync(asset) });
    });

    const capture = async name => {
        if (!process.env.SEND_APPROVAL_SCREENSHOTS) return;
        await page.screenshot({ path: path.join(process.env.SEND_APPROVAL_SCREENSHOTS, name + '-' + width + '.png') });
    };
    const drawer = '.fi-modal-open .fi-modal-window';
    try {
        await page.goto(fixture, { waitUntil: 'networkidle2' });
        const pressButton = async label => {
            const button = await page.waitForFunction(text => [...document.querySelectorAll('button')]
                .find(el => el.offsetWidth && el.innerText.trim() === text), {}, label);
            await button.asElement().focus();
            await page.keyboard.press('Enter');
        };
        await pressButton('Autorizações técnicas');
        await page.waitForSelector('#approval-mode', {visible:true});
        const chooseProfile = async () => {
            await page.focus('#approval-mode');
            await page.select('#approval-mode', 'profile');
            await page.waitForSelector(drawer, {visible:true});
            await page.waitForFunction(selector => document.querySelector(selector)?.getAnimations({subtree:true})
                .every(a => a.playState !== 'running'), {}, drawer);
            assert.match(await page.$eval(drawer, el => el.innerText), /Mudar para aprovação por perfil de acesso/);
        };
        assert.equal(await page.$eval('#approval-mode', el => el.value), 'service');
        await capture('servico');
        await chooseProfile();
        await capture('confirmacao');
        await page.keyboard.press('Escape');
        await page.waitForSelector(drawer, {hidden:true});
        assert.equal(await page.$eval('#approval-mode', el => el.value), 'service');
        await chooseProfile();
        await pressButton('Alterar critério');
        await page.waitForSelector(drawer, {hidden:true});
        await page.waitForFunction(() => document.querySelector('#approval-mode')?.value === 'profile');
        assert.doesNotMatch(await page.$eval('body', el => el.innerText), /Conceder autorização/);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await capture('perfil');
        await pressButton('Gerenciar perfis');
        await page.waitForFunction(() => document.body.innerText.includes('Novo perfil'));
        assert.deepEqual(errors, []);
    } catch (error) {
        console.error(errors, await page.$eval('body', el => el.innerText.slice(-1000)));
        throw error;
    }
}

(async () => {
    const browser = await puppeteer.launch({ headless: true });
    try {
        await check(browser, Number(process.argv[2]));
    } finally {
        await browser.close();
        process.stdin.destroy();
    }
})().catch(error => { console.error(error); process.exit(1); });
