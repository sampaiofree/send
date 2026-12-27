const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const puppeteer = require('puppeteer');

(async () => {
    const reader = require('node:readline').createInterface({input: process.stdin});
    const lines = reader[Symbol.asyncIterator]();
    const html = JSON.parse((await lines.next()).value);
    let responses = Promise.resolve();
    const capturePdf = process.env.ARCHIVE_SCREENSHOTS === 'pdf';
    const quick = process.env.ARCHIVE_SCREENSHOTS === 'cadastros';
    const output = 'docs/evidencias/Importacao-de-certificados/' + (quick ? 'cadastros' : capturePdf ? 'pdf-moderno' : 'contatos');
    const modernPdf = fs.readFileSync('tests/Fixtures/documents/archive-compressed.pdf').toString('base64');
    fs.mkdirSync(output, {recursive:true});
    const browser = await puppeteer.launch({headless:true, executablePath: process.env.PDF_CHROME_PATH});
    try {
        for (const [width,height] of [[1366,768],[390,844]]) {
            const page = await browser.newPage();
            page.setDefaultTimeout(4000);
            const errors = []; page.on('console',m=>{if (m.text().includes('Alpine')) console.error(m.text())});
            page.on('pageerror',e=>{errors.push(e.message);console.error(e.stack)});
            page.on('dialog',async dialog=>{errors.push(dialog.type());await dialog.dismiss()});
            await page.evaluateOnNewDocument(() => {
                Object.defineProperty(navigator, 'clipboard', {value: {
                    async writeText(text) {
                        if (window.refuseCopy) throw new Error('Clipboard unavailable');
                        window.copiedLink = text;
                    },
                }});
            });
            const profile = browser.process().spawnargs.find(arg => arg.startsWith('--user-data-dir=')).split('=')[1];
            const downloadPath = path.join(profile, 'downloads-'+width);
            await (await page.createCDPSession()).send('Page.setDownloadBehavior', {behavior:'allow', downloadPath});
            await page.setViewport({width,height});
            await page.setRequestInterception(true);
            page.on('request', request => {
                const url = new URL(request.url());
                if (url.protocol === 'data:') return request.continue();
                if (url.hostname !== 'localhost') return request.abort();
                if (url.pathname.startsWith('/certificate-archive/')) {
                    responses = responses.then(async () => {
                        console.log(JSON.stringify({downloadQr: url.pathname}));
                        const body = Buffer.from((await lines.next()).value, 'base64');
                        await request.respond({contentType:'image/png', headers:{'Content-Disposition':'attachment; filename="qr.png"'}, body});
                    });
                    return;
                }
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

            await page.goto('https://localhost/fixture?filters[origin][value]=archive',{waitUntil:'networkidle0'});
            await page.waitForFunction(()=>!document.body.innerText.includes('Certificado importado'),{timeout:6500}); const body=await page.evaluate(()=>document.body.innerText);
            assert(body.includes('Revisão 02'),body);
            assert(await page.evaluate(()=>document.querySelector('#fi-main-sidebar').textContent.includes('Certificados')));
            await page.locator('button::-p-text(Filtros)').click();
            await page.waitForSelector('.fi-ta-filters', {visible:true});
            await page.waitForNetworkIdle({idleTime: 300});
            const filters = await page.$eval('.fi-ta-filters', element => element.innerText);
            for (const label of ['Cliente', 'Origem', 'Situação', 'Aplicar filtros']) {
                assert(filters.includes(label), filters);
            }
            assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
            await page.keyboard.press('Escape');
            await page.waitForSelector('.fi-ta-filters', {hidden:true});
            await page.locator('::-p-text(Importar certificado existente)').click();
            await page.waitForSelector('.filepond--root',{visible:true});
            await page.waitForNetworkIdle();
            assert(await page.evaluate(()=>document.body.innerText.includes('Importe primeiro a revisão vigente')));
            assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
            const link = '.send-registration input[x-ref="link"]';
            const copy = '.send-registration button::-p-text(Copiar link)';
            const url = await page.$eval(link, el => el.value);
            assert.match(url, /\/certificate-verification\/a-[0-9a-f-]{36}$/);
            await page.locator(copy).click();
            await page.waitForFunction(() => document.body.innerText.includes('Link copiado.'));
            assert.equal(await page.evaluate(()=>window.copiedLink),url);
            await page.evaluate(()=>{window.refuseCopy=true});
            await page.locator(copy).click();
            await page.waitForSelector(link,{visible:true});
            assert.equal(await page.$eval(link, el=>el.value),url);
            assert(!await page.evaluate(()=>document.body.innerText.includes('Certificado importado')));
            assert(await page.evaluate(()=>document.body.innerText.includes('O SEND guarda o PDF sem alterações.')));
            if (capturePdf) await page.screenshot({path:output+'/importacao-'+width+'.png'});
            await page.evaluate(base64=>{
                const bytes = Uint8Array.from(atob(base64), c => c.charCodeAt(0));
                const file = new File([bytes], 'fixture.pdf', {type:'application/pdf'});
                document.querySelector('.filepond--root').dispatchEvent(new CustomEvent('FilePond:addfile',{bubbles:true,detail:{file:{file}}}));
            }, modernPdf);
            await page.waitForSelector('iframe[src^="blob:"]');
            assert.equal(await page.$eval('iframe[src^="blob:"]', async frame => {
                const bytes = await (await fetch(frame.src)).arrayBuffer();
                return btoa(String.fromCharCode(...new Uint8Array(bytes)));
            }), modernPdf);
            await page.evaluate(()=>document.querySelector('.filepond--root').dispatchEvent(new CustomEvent('FilePond:removefile',{bubbles:true})));
            await page.waitForSelector('iframe[src^="blob:"]',{hidden:true});
            const number = 'input[id$=".number"]';
            const discard = '.fi-modal-open[role="alertdialog"] .fi-modal-window';
            await page.keyboard.press('Escape');
            await page.waitForSelector('.filepond--root', {hidden:true});
            await page.waitForNetworkIdle({idleTime:300});
            await page.locator('::-p-text(Importar certificado existente)').click();
            await page.waitForSelector(number, {visible:true});
            const nextUrl = await page.$eval(link, el=>el.value);
            assert.notEqual(nextUrl,url);
            await page.locator('.send-registration button[id$=".customer_id"]').click();
            await page.waitForSelector('.fi-select-input-search-ctn input:focus',{visible:true});
            await page.keyboard.type('Cliente de acervo');
            await page.locator('.fi-select-input-option ::-p-text(Cliente de acervo fictício)').click();
            const whatsapp = '.send-registration button[id$=".notify_whatsapp"]';
            const email = '.send-registration button[id$=".notify"]';
            await page.waitForSelector(whatsapp+':disabled',{visible:true});
            assert(await page.$eval(email, el=>el.disabled));
            const due = 'input[id$=".next_due_date"]';
            await page.$eval(due, el => {
                el.value = '2027-01-14';
                el.dispatchEvent(new Event('input', {bubbles:true}));
                el.dispatchEvent(new Event('change', {bubbles:true}));
            });
            await page.type(number, 'ARQ-999');
            await page.keyboard.press('Tab');
            await page.waitForNetworkIdle();
            const quickInput = field => '.fi-modal-open input[id$=".'+field+'"]';
            const registrationReady = async () => {
                await page.waitForSelector(quickInput('name'), {visible: true});
                await page.waitForNetworkIdle({idleTime: 350});
                await page.waitForFunction(selector => document.querySelector(selector)?.getBoundingClientRect().right <= innerWidth, {}, quickInput('name'));
            };
            const openRegistration = async label => {
                const button = await page.waitForFunction(text => [...document.querySelectorAll('.send-registration button')]
                    .find(el => el.offsetWidth && el.innerText.trim() === text), {}, label);
                await button.asElement().focus();
                await page.keyboard.press('Enter');
                await registrationReady();
            };
            const saveRegistration = async () => {
                await page.locator('.fi-modal-open .fi-modal-footer button::-p-text(Salvar e selecionar)').click();
                await page.waitForSelector(quickInput('name'), {hidden: true});
                await page.waitForNetworkIdle({idleTime:300});
                assert.equal(await page.$eval(link, el=>el.value),nextUrl);
                assert.equal(await page.$eval(due, el=>el.value),'2027-01-14');
                assert.equal(await page.$eval(number, el=>el.value),'ARQ-999');
                assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
            };
            const unit = 'Base de teste ' + width;
            if (quick) {
                await openRegistration('Cadastrar unidade ou instalação');
                await page.type(quickInput('type_name'), 'Filial');
                await page.type(quickInput('name'), unit);
                await page.screenshot({path:output+'/unidade-'+width+'.png'});
                await saveRegistration();
                await page.waitForFunction(name => document.body.innerText.includes(name), {}, unit);
                await page.waitForFunction(() => !document.body.innerText.includes('Instalação cadastrada e selecionada'), {timeout: 6500});
            }
            const newAsset = '.send-registration ::-p-text(Cadastrar novo equipamento)';
            await page.locator(newAsset).click();
            const assetName = '.fi-modal-open input[id$=".name"]';
            await page.waitForSelector(assetName, {visible:true});
            await page.waitForNetworkIdle({idleTime:300});
            await page.keyboard.press('Escape');
            await page.waitForSelector(assetName, {hidden:true});
            await page.waitForNetworkIdle({idleTime:300});
            assert.equal(await page.$eval(link, el=>el.value),nextUrl);
            assert.equal(await page.$eval(due, el=>el.value),'2027-01-14');
            assert.equal(await page.$eval(whatsapp,el=>el.getAttribute('aria-checked')),'false');
            const contacts = '.send-registration button[id$=".authorized"]';
            const selectContact = async name => {
                await page.$eval(contacts, el=>el.scrollIntoView({block:'center',behavior:'instant'}));
                await page.focus(contacts);
                await page.keyboard.press('Enter');
                await page.waitForSelector('.fi-select-input-search-ctn input:focus',{visible:true});
                await page.keyboard.type(name);
                await page.waitForFunction(name => [...document.querySelectorAll('.fi-select-input-option')]
                    .filter(el => el.offsetWidth).every(el => el.innerText.includes(name))
                    && [...document.querySelectorAll('.fi-select-input-option')].some(el=>el.offsetWidth), {}, name);
                await page.keyboard.press('Enter');
                await page.click('.send-registration .fi-modal-heading');
                await page.waitForNetworkIdle({idleTime:300});
            };
            await selectContact('Bia Exemplo');
            await page.waitForFunction(()=>document.body.innerText.includes('Bia Exemplo não tem telefone válido'));
            assert(await page.$eval(whatsapp,el=>el.disabled));
            await page.locator(email).click();
            await page.waitForFunction(()=>document.body.innerText.includes('E-mail (1)'));
            await selectContact('Pedro Exemplo');
            await page.waitForSelector(whatsapp+':enabled',{visible:true});
            await page.waitForFunction(()=>document.body.innerText.includes('Primeiro acesso ao PDF por convite via e-mail — Pedro Exemplo'));
            await page.$eval(whatsapp, el=>el.scrollIntoView({block:'center',behavior:'instant'}));
            if (!capturePdf && !quick) await page.screenshot({path:output+'/primeiro-acesso-'+width+'.png'});
            await page.locator(whatsapp).click();
            const confirmation = '.send-registration input[id$=".chait_confirm"]';
            await page.waitForSelector(confirmation, {visible:true});
            await page.waitForFunction(()=>document.body.innerText.includes('E-mail (2) · WhatsApp (1)'));
            const choices = '.send-registration .fi-fo-checkbox-list input[type=checkbox]';
            assert.equal(await page.$(choices),null);
            assert.equal(await page.$('.send-registration [id$=".chait_to"], .send-registration [id$=".recipients"]'),null);
            await selectContact('Ana Exemplo');
            await page.waitForSelector(choices, {visible:true});
            assert.deepEqual(await page.$$eval(choices, els=>els.map(el=>el.checked)),[true,false]);
            await page.focus(confirmation);
            await page.keyboard.press('Space');
            await page.focus(choices+':not(:checked)');
            await page.keyboard.press('Space');
            await page.waitForFunction(()=>document.body.innerText.includes('E-mail (3) · WhatsApp (3)'));
            assert(!await page.$eval(confirmation,el=>el.checked));
            await page.focus(confirmation);
            await page.keyboard.press('Space');
            assert(await page.$eval(confirmation, el=>el.checked));
            await page.$eval(confirmation, el=>el.scrollIntoView({block:'center',behavior:'instant'}));
            await page.waitForNetworkIdle({idleTime:300});
            assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
            if (quick) {
                await openRegistration('Cadastrar contato');
                await page.type(quickInput('name'), 'Rita Exemplo');
                await page.keyboard.press('Escape');
                await page.waitForSelector(discard, {visible: true});
                await page.keyboard.press('Escape');
                await page.waitForSelector(discard, {hidden: true});
                await registrationReady();
                assert.equal(await page.$eval(quickInput('name'), el=>el.value), 'Rita Exemplo');
                const address = 'rita'+width+'@example.test';
                await page.type(quickInput('email'), address);
                await page.type(quickInput('phones.0.number'), '11976543210');
                assert.equal(await page.$eval(quickInput('email'), el=>el.value),address);
                assert.equal(await page.$eval(quickInput('name'), el=>el.value),'Rita Exemplo');
                await page.screenshot({path:output+'/contato-'+width+'.png'});
                await saveRegistration();
                await page.waitForFunction(()=>document.body.innerText.includes('E-mail (4) · WhatsApp (4)'));
                const summary = await page.evaluate(() => document.body.innerText);
                for (const expected of [address,unit,'+5511976543210']) assert(summary.includes(expected), expected + ' — ' + summary.slice(-1300));
                assert.deepEqual(await page.$$eval(choices, els=>els.map(el=>el.checked)),[true,true]);
                assert(!await page.$eval(confirmation,el=>el.checked));
                await page.waitForFunction(() => !document.body.innerText.includes('Contato cadastrado e selecionado'), {timeout: 6500});
                await page.$eval(contacts, el=>el.scrollIntoView({block:'start',behavior:'instant'}));
            }
            if (!capturePdf) await page.screenshot({path:output+'/envio-'+width+'.png'});
            const download = '.send-registration a[download]';
            assert.equal(await page.$eval(download, el=>el.textContent.trim()),'Baixar QR Code');
            await page.click(download);
            const image = path.join(downloadPath, 'qr.png');
            for (let i=0; !fs.existsSync(image) && i<40; i++) await new Promise(resolve=>setTimeout(resolve,100));
            assert.equal(fs.readFileSync(image).toString('hex',0,8), '89504e470d0a1a0a');
            assert.equal(await page.$eval(number, el=>el.value),'ARQ-999');
            for (const keep of ['Escape', 'Continuar editando', 'Descartar alterações']) {
                await page.locator('.send-registration .fi-modal-footer button::-p-text(Cancelar)').click();
                await page.waitForSelector(discard, {visible:true});
                if (keep === 'Escape') {
                    await page.keyboard.press('Escape');
                } else {
                    await page.locator(discard+' button::-p-text('+keep+')').click();
                }
                await page.waitForSelector(discard, {hidden:true});
                if (keep !== 'Descartar alterações') {
                    assert.equal(await page.$eval(number, el => el.value), 'ARQ-999');
                    assert.equal(await page.$eval(link, el=>el.value),nextUrl);
                    assert.equal(await page.$eval(due, el=>el.value),'2027-01-14');
                }
            }
            await page.waitForSelector('.filepond--root', {hidden:true});
            await page.waitForFunction(() => !document.querySelector('.filepond--root'));
            assert.deepEqual(errors,[]);
            await page.close();
        }
    } finally {
        reader.close();
        process.stdin.destroy();
        await browser.close();
    }
})().then(()=>process.exit(0)).catch(e=>{console.error(e);process.exit(1)});
