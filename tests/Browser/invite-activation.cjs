const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const puppeteer = require('puppeteer');
const lines = require('node:readline').createInterface({ input: process.stdin })[Symbol.asyncIterator]();

async function check(browser) {
    const { url, html, token, email, width } = JSON.parse((await lines.next()).value);
    const page = await browser.newPage();
    const errors = [];
    let posts = 0;
    let failure = null;
    page.setDefaultTimeout(5000);
    page.on('pageerror', error => errors.push(error.message));
    page.on('dialog', async dialog => { errors.push(dialog.type()); await dialog.dismiss(); });
    await page.setViewport({ width, height: width === 390 ? 844 : 768 });
    await page.setRequestInterception(true);
    page.on('request', async request => {
        const target = new URL(request.url());
        if (target.origin !== new URL(url).origin) return request.abort();
        if (request.url() === url) {
            if (request.method() === 'GET') return request.respond({ contentType: 'text/html', body: html });
            posts++;
            assert.match(request.headers().accept, /application\/json/);
            const data = new URLSearchParams(request.postData());
            assert(data.get('token') === token && data.has('_token'));
            if (failure === 'offline') return request.abort();
            if (failure) return request.respond({ status: failure, contentType: 'text/html', body: 'Internal details' });
            // Forward the form to Laravel through the test process, inside its database transaction.
            process.stdout.write(data.toString() + '\n');
            const response = JSON.parse((await lines.next()).value);
            return request.respond({ ...response, contentType: 'application/json' });
        }
        const asset = path.join('public', target.pathname);
        const contentType = { '.css': 'text/css', '.woff2': 'font/woff2' }[path.extname(asset)];
        if (!contentType || !fs.existsSync(asset)) return request.abort();
        return request.respond({ contentType, body: fs.readFileSync(asset) });
    });

    const capture = async name => {
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        if (process.env.ACTIVATION_SCREENSHOTS) {
            await page.screenshot({ path: 'docs/evidencias/Portal-multiusuario/' + name + '-' + width + '.png', fullPage: true });
        }
    };
    const visible = selector => page.waitForSelector(selector, { visible: true });
    const password = async value => {
        await page.type('#password', value);
        await page.type('#password_confirmation', value);
    };
    const submit = () => page.keyboard.press('Enter');
    const link = url + '#' + token;
    const login = url.includes('/employee/') ? '/app/login' : new URL(url).pathname.replace('/activate', '/login');
    await page.setJavaScriptEnabled(false);
    await page.goto(url);
    assert.match(await page.$eval('main', el => el.innerText), /JavaScript/i);
    await page.setJavaScriptEnabled(true);
    await page.reload();
    await visible('#missing-token');
    assert.match(await page.$eval('#missing-token', el => el.innerText), /convite/i);
    assert(await page.$eval('#claim-submit', el => !el.offsetWidth));
    await visible('main a[href$="' + login + '"]');
    await capture('convite-incompleto');
    await page.goto(url + '#abc');
    await visible('#missing-token');
    await page.goto(link);
    await visible('#claim-submit:enabled');
    assert(page.url() === url);
    await page.reload();
    await visible('#missing-token');
    await page.goto(link);
    await visible('#claim-submit:enabled');
    await page.type('#email', email);
    for (failure of ['offline', 429, 503, 419]) {
        await password('Exemplo fictício 123');
        await submit();
        await page.waitForFunction(n => {
            const error = document.querySelector('#claim-error');
            return error.offsetWidth && new RegExp(n, 'i').test(error.innerText);
        }, {}, { offline: 'conexão|rede|internet', 429: 'tentativas|aguarde', 503: 'operação', 419: 'sessão' }[failure]);
        assert(!(await page.$eval('main', el => el.innerText)).includes('Internal details'));
    }
    failure = null;
    await page.reload();
    await page.goto(link);
    await visible('#claim-submit:enabled');
    await page.focus('#email');
    await submit();
    await visible('#email-error');
    assert.equal(await page.evaluate(() => document.activeElement.id), 'email');
    await page.type('#email', email);
    await page.type('#password', 'curta');
    await page.type('#password_confirmation', 'curt');
    await submit();
    await visible('#password_confirmation-error');
    assert.equal(await page.evaluate(() => document.activeElement.id), 'password_confirmation');
    assert.equal(posts, 4);
    await page.keyboard.type('a');
    await submit();
    await visible('#password-error');
    assert.match(await page.$eval('#password-error', el => el.innerText), /12/);
    assert(await page.$eval('#password', el => el.value === '' && el.getAttribute('aria-invalid') === 'true'));
    assert.equal(await page.$eval('#email', el => el.value), email);
    await capture('convite-senha');
    await page.type('#email', 'x');
    await password('Exemplo fictício 123');
    await submit();
    await visible('#claim-error');
    assert.match(await page.$eval('#claim-error', el => el.innerText), /convite/i);
    await page.focus('#email');
    await page.keyboard.press('End');
    await page.keyboard.press('Backspace');
    await password('Exemplo fictício 123');
    await page.evaluate(() => {
        const form = document.querySelector('#portal-activate');
        form.requestSubmit();
        form.requestSubmit();
        if (!document.querySelector('#claim-submit').disabled) throw Error('Duplicate submit enabled');
    });
    await visible('#claim-success');
    await visible('main a[href$="' + login + '"]');
    assert(await page.evaluate(secret => !document.body.innerHTML.includes(secret)
        && !JSON.stringify([sessionStorage, localStorage]).includes(secret), token));
    assert.equal(posts, 7);
    assert.deepEqual(errors, []);
}

(async () => {
    const browser = await puppeteer.launch({ headless: true });
    try {
        await check(browser);
    } finally {
        await browser.close();
        process.stdin.destroy();
    }
})().catch(error => { console.error(error); process.exit(1); });
