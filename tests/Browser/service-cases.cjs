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
            await page.goto('https://localhost/fixture',{waitUntil:'networkidle0'});
            await responses;
            assert(!await page.evaluate(() => document.body.innerText.includes('Não foi possível concluir')));
            if (stage === 'lista') {
                await page.waitForSelector('.fi-ta', {visible: true});
                assert(await page.evaluate(() => document.body.innerText.includes('14757')));
            } else {
                await page.waitForSelector('.case-tabs', {visible:true});
                assert.equal((await page.$$('.case-tabs a')).length, 5);
                await page.focus('.case-tabs a');
                await page.keyboard.press('Tab');
                assert(await page.evaluate(() => document.activeElement.matches('.case-tabs a:nth-child(2)')));
                await page.evaluate(() => document.activeElement.blur());
            }
            await page.evaluate(() => document.querySelectorAll('details').forEach(e => e.open = true));
            assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Overflow at '+width);
            if (stage === 'edicao') {
                await page.$eval('input[id$="unit_price"]', e => e.scrollIntoView({block: 'center'}));
                await page.waitForNetworkIdle();
            }
            await page.screenshot({path:'docs/evidencias/DEV-ATD/'+stage+'-'+width+'.png',fullPage:stage !== 'edicao'});
            if (stage === 'edicao') {
                const price = 'input[id$="unit_price"]';
                const tab = '.case-tabs a:nth-child(2)';
                const modal = '#discard-changes.fi-modal-open .fi-modal-window';
                await page.waitForSelector(price, {visible:true});
                await page.$eval(price, e => {e.focus(); e.select();});
                await page.keyboard.type('150');
                await page.keyboard.press('Tab');
                await page.waitForNetworkIdle();
                await responses;
                for (const action of ['escape','continue','discard']) {
                    await page.$eval(tab, e => e.scrollIntoView({block: 'center'}));
                    await page.locator(tab).click();
                    await page.waitForSelector(modal, {visible:true});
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
                assert.deepEqual(nativeDialogs, []);
            }
            await page.close();
        }
    } finally { await browser.close(); reader.close(); process.stdin.unref?.(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
