const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const puppeteer = require('puppeteer');

(async () => {
    // Use the local build even when Vite's dev server is running.
    const manifest = JSON.parse(fs.readFileSync('public/build/manifest.json', 'utf8'));
    const css = fs.readFileSync(path.join('public/build', manifest['resources/css/app.css'].file), 'utf8');
    const {list, empty, invalid} = JSON.parse(fs.readFileSync(0, 'utf8'));
    const html = page => page
        .replace(/<link[^>]*href="[^"]*app[^"]*\.css"[^>]*>/g, '')
        .replace('</head>', () => '<style>' + css + '</style></head>');
    const output = 'docs/evidencias/Portal-multiusuario/lista';
    fs.mkdirSync(output, {recursive: true});
    const browser = await puppeteer.launch({headless: true, executablePath: process.env.PDF_CHROME_PATH});
    try {
        for (const [width, height] of [[1366, 768], [390, 844], [820, 1024], [320, 640]]) {
            const page = await browser.newPage();
            await page.setViewport({width, height, hasTouch: width === 390});
            await page.setRequestInterception(true);
            page.on('request', request => {
                const name = new URL(request.url()).pathname;
                if (!/^\/(build|fonts)\/[a-zA-Z0-9_.\/-]+\.(css|woff2)$/.test(name)) return request.abort();
                return request.respond({
                    status: 200, body: fs.readFileSync(path.join('public', name)),
                    headers: {'Access-Control-Allow-Origin': '*'},
                    contentType: name.endsWith('.css') ? 'text/css' : 'font/woff2',
                });
            });
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            await page.setContent(html(list), {waitUntil: 'load'});
            await page.evaluate(() => document.fonts.ready);
            const capture = async name => {
                const selected = name === 'selecao' && width < 960;
                await page.evaluate(bottom => scrollTo(0, bottom ? document.body.scrollHeight : 0), selected);
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                if ([1366, 390].includes(width)) {
                    await page.screenshot({path: path.join(output, name + '-' + width + '.png'), fullPage: !selected});
                }
            };
            await capture('certificados');
            assert.equal(await page.$$eval('tbody tr', rows => rows.length), 3);
            assert(await page.evaluate(() => {
                const row = document.querySelector('tbody tr');
                const links = row.querySelectorAll('a');
                return row.offsetHeight < (innerWidth >= 960 ? 110 : 330)
                    && getComputedStyle(row).display === (innerWidth >= 960 ? 'table-row' : 'grid')
                    && links.length === 3 && links[0].href === links[1].href
                    && [links[0], links[1]].every(a => a.target === '_blank' && a.relList.contains('noopener'))
                    && links[2].href === links[0].href + '/download'
                    && (innerWidth >= 640 || [...links].every(a => a.offsetHeight >= 44))
                    && document.querySelector('#batch-form').hidden;
            }), 'Layout ou links incorretos em ' + width);
            await page.focus('summary');
            await page.keyboard.press('Enter');
            assert(await page.$('details[open] input[name=service]'));
            await page.focus('tbody input');
            await page.keyboard.press('Space');
            assert(await page.$eval('#select-page', el => el.indeterminate));
            assert.equal(await page.$eval('#selected-count', el => el.textContent), '1 selecionado');
            await page.click('#select-page');
            assert.equal(await page.$eval('#selected-count', el => el.textContent), '3 selecionados');
            assert(await page.$eval('#batch-form', form => !form.hidden && !form.querySelector('button').disabled
                && new Set(new FormData(form).getAll('revisions[]')).size === 3 && form.innerText.includes('20 MiB')));
            await capture('selecao');
            assert(await page.evaluate(() => document.querySelector('#batch-form').getBoundingClientRect().bottom <= innerHeight + 1));
            await page.click('#select-page');
            assert(await page.$eval('#batch-form', el => el.hidden));
            await page.evaluate(() => {
                const longValue = 'X'.repeat(120);
                for (const element of document.querySelectorAll('tbody tr:first-child :is(.certificate a, .equipment, .service)')) {
                    element.textContent = longValue;
                }
            });
            assert(await page.evaluate(() => [...document.querySelectorAll('table, tbody td, tbody th, main')]
                .every(el => el.scrollWidth <= el.clientWidth + 1)), 'Texto longo em ' + width);
            await page.setContent(html(empty), {waitUntil: 'load'});
            assert(await page.$eval('main', main => main.innerText.includes('Nenhum certificado encontrado')
                && main.querySelector('input[name=q]').value === 'sem-resultado' && !main.querySelector('table')));
            await capture('busca');
            await page.setContent(html(invalid), {waitUntil: 'load'});
            assert(await page.$eval('details[open] input[name=issued_to]', field =>
                field.getAttribute('aria-invalid') === 'true' && field.value === '2026-04-02'
                && document.getElementById(field.getAttribute('aria-describedby')).offsetHeight > 0));
            await capture('periodo');
            assert.deepEqual(errors, []);
            await page.close();
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
