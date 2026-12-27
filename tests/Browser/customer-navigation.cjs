const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const puppeteer = require('puppeteer');

(async () => {
    const pages = JSON.parse(await require('node:stream/consumers').text(process.stdin));
    const browser = await puppeteer.launch({headless: true});
    const capture = process.env.CUSTOMER_CAPTURE_DIR;
    if (capture) fs.mkdirSync(capture, {recursive: true});
    try {
        for (const width of [1366, 390]) {
            const page = await browser.newPage();
            const errors = [];
            page.on('pageerror', err => errors.push(err.message));
            page.setDefaultTimeout(6000);
            await page.setViewport({width, height: 844});
            // Serve authenticated test responses and local frontend assets only.
            await page.setRequestInterception(true);
            page.on('request', request => {
                const url = new URL(request.url());
                if (url.protocol === 'data:') return request.continue();
                if (url.origin !== 'https://localhost') return request.abort();
                if (request.method() === 'POST') {
                    // These static snapshots have no queued session notifications.
                    const {components} = JSON.parse(request.postData());
                    const results = components.map(({snapshot, calls}) => {
                        assert.deepEqual(calls.map(call => call.method), ['pullNotifications']);
                        return {snapshot, effects: {returns: [null]}};
                    });
                    return request.respond({contentType: 'application/json', body: JSON.stringify({components: results})});
                }
                if (request.isNavigationRequest()) {
                    const body = pages[url.searchParams.get('aba')];
                    return body ? request.respond({contentType: 'text/html; charset=utf-8', body}) : request.abort();
                }
                const asset = url.pathname.endsWith('/livewire.min.js')
                    ? 'vendor/livewire/livewire/dist/livewire.min.js' : path.join('public', url.pathname);
                const contentType = {'.js':'text/javascript', '.css':'text/css', '.woff2':'font/woff2'}[path.extname(asset)];
                if (!contentType || !fs.existsSync(asset)) return request.abort();
                return request.respond({contentType, body: fs.readFileSync(asset)});
            });
            await page.goto('https://localhost/fixture?aba=dados', {waitUntil:'networkidle0'});
            for (const section of Object.keys(pages)) {
                const selector = '.customer-areas a[href*="aba=' + section + '"]';
                if (width < 1024) {
                    await page.waitForSelector('.fi-topbar-open-sidebar-btn', {visible: true});
                    await page.focus('.fi-topbar-open-sidebar-btn');
                    await page.keyboard.press('Enter');
                }
                await page.waitForFunction(() => {
                    const sidebar = document.querySelector('#fi-main-sidebar.fi-sidebar-open');
                    return sidebar && sidebar.getBoundingClientRect().left >= 0 && !sidebar.inert &&
                        !sidebar.querySelector('.fi-transition-enter') &&
                        getComputedStyle(sidebar.querySelector('.fi-sidebar-item-label')).opacity === '1';
                });
                await page.waitForSelector(selector, {visible: true});
                if (section !== 'dados') {
                    await page.evaluate(async () => {
                        const sidebar = document.querySelector('#fi-main-sidebar');
                        await Promise.allSettled(sidebar.getAnimations({subtree:true}).map(a => a.finished));
                    });
                    await page.focus(selector);
                    await page.waitForFunction(s => document.querySelector(s) === document.activeElement, {}, selector);
                    await Promise.all([page.waitForNavigation(), page.keyboard.press('Enter')]);
                    assert.equal(new URL(page.url()).searchParams.get('aba'), section);
                }
                await page.waitForSelector('.customer-areas .fi-active.fi-sidebar-item a[href*="aba=' + section + '"]');
                assert.equal(await page.$$eval('.customer-areas a', links => links.length), 5);
                assert.equal(await page.$('main .fi-tabs'), null);
                assert(await page.$('.customer-areas .fi-badge'));
                assert(!await page.evaluate(() => document.body.innerText.includes('Não foi possível concluir')));
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                assert(await page.$('.customer-back a[href*="search=Horizonte"]'));
                if (section === 'equipamentos') {
                    assert(await page.evaluate(() => document.body.innerText.includes('Equipamentos do cliente')));
                    assert.equal(await page.$('a[href*="/assets/create"]'), null);
                    assert(!await page.evaluate(() => document.body.innerText.includes('Novo equipamento')));
                }
                if (section === 'contatos') {
                    await page.waitForFunction(() => document.body.innerText.includes('Ana Fictícia'));
                    assert(await page.$eval('.fi-ta-table', el => el.getBoundingClientRect().right <= innerWidth));
                    if (capture) {
                        await page.evaluate(async () => {
                            await document.fonts.ready;
                            await Promise.allSettled(document.getAnimations()
                                .filter(animation => animation.effect.getComputedTiming().endTime < Infinity)
                                .map(animation => animation.finished));
                        });
                        await page.screenshot({path: path.join(capture, 'contatos-' + width + '.png')});
                    }
                }
                if (section === 'dados' && width < 1024) {
                    if (capture) await page.screenshot({path: path.join(capture, 'menu-390.png')});
                    await page.keyboard.press('Escape');
                    await page.waitForSelector('#fi-main-sidebar.fi-sidebar-open', {hidden:true});
                }
            }
            await page.goBack();
            await page.waitForSelector('.customer-areas .fi-active a[href*="aba=equipamentos"]');
            await page.goForward();
            await page.reload();
            await page.waitForSelector('.customer-areas .fi-active a[href*="aba=portal"]');
            assert.deepEqual(errors, []);
            await page.close();
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
