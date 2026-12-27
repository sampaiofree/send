const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const puppeteer = require('puppeteer');

const lines = require('node:readline').createInterface({ input: process.stdin })[Symbol.asyncIterator]();

async function check(browser, html, width) {
    const context = await browser.createBrowserContext();
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.setDefaultTimeout(6000);
    await page.setViewport({ width, height: 844 });
    const system = value => page.emulateMediaFeatures([{ name: 'prefers-color-scheme', value }]);
    const dark = enabled => page.waitForFunction(value =>
        document.documentElement.classList.contains('dark') === value, {}, enabled);
    await system('dark');
    let responses = Promise.resolve();
    await page.setRequestInterception(true);
    page.on('request', request => {
        const url = new URL(request.url());
        if (url.protocol === 'data:') return request.continue();
        if (url.hostname !== 'localhost') return request.abort();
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

    // Resolve both RGB and OKLCH colors in the browser's sRGB canvas.
    async function contrast(selector) {
        const ratio = await page.$eval(selector, node => {
            const ctx = document.createElement('canvas').getContext('2d');
            const luminance = color => {
                ctx.fillStyle = color;
                ctx.fillRect(0, 0, 1, 1);
                const [r, g, b] = Array.from(ctx.getImageData(0, 0, 1, 1).data, byte => {
                    const c = byte / 255;
                    return c <= .04045 ? c / 12.92 : ((c + .055) / 1.055) ** 2.4;
                });
                return .2126 * r + .7152 * g + .0722 * b;
            };
            const style = getComputedStyle(node);
            const bg = luminance(style.backgroundColor);
            const fg = luminance(style.color);
            return (Math.max(bg, fg) + .05) / (Math.min(bg, fg) + .05);
        });
        assert(ratio >= 4.5, selector + ' contrast ' + ratio);
    }

    const trigger = '.fi-user-menu-trigger';
    const option = '.fi-theme-switcher-btn';
    async function open(selected) {
        await responses;
        assert(!await page.evaluate(() => document.body.innerText.includes('Não foi possível concluir')));
        if (selected === 0) {
            await page.focus(trigger);
            await page.keyboard.press('Enter');
        } else {
            await page.click(trigger);
        }
        await page.waitForSelector(option, { visible: true });
        assert.deepEqual(await page.$$eval(option, buttons => buttons.map(b => b.ariaChecked)),
            [0, 1, 2].map(i => String(i === selected)));
        await page.waitForFunction(selector => {
            const menu = document.querySelector(selector).closest('.fi-dropdown-panel');
            return getComputedStyle(menu).opacity === '1' && !menu.getAnimations().length;
        }, {}, option);
        const targets = await page.$$eval(option, buttons => buttons.map(button => button.getBoundingClientRect().toJSON()));
        for (const rect of targets) {
            assert(rect.left >= 0 && rect.right <= width && rect.height >= 44, JSON.stringify({ width, rect }));
        }
    }
    async function choose(index) {
        await page.click(option + ':nth-child(' + (index + 1) + ')');
        await page.waitForSelector(option, { hidden: true });
    }
    async function capture(panel) {
        if (!process.env.SEND_THEME_SCREENSHOTS) return;
        await page.evaluate(() => document.fonts.ready);
        await page.evaluate(() => Promise.all(document.getAnimations().filter(a =>
            a.effect.getTiming().iterations !== Infinity).map(a => a.finished.catch(() => {}))));
        await page.screenshot({ path: path.join(process.env.SEND_THEME_SCREENSHOTS, panel + '-' + width + '.png') });
    }

    await page.goto('http://localhost/fixture', { waitUntil: 'networkidle2' });
    await dark(false);
    const checkSummaryLayout = async () => {
        await page.evaluate(() => document.fonts.ready);
        const layout = await page.$$eval('.operation-overview li', cards => {
            const boxes = cards.map(card => card.getBoundingClientRect());
            return {
                rows: new Set(boxes.map(box => box.top)).size,
                totals: new Set(cards.map(card => card.querySelector('strong').getBoundingClientRect().top)).size,
                centered: cards.every((card, i) => {
                    const total = card.querySelector('strong').getBoundingClientRect();
                    const label = card.querySelector('.operation-label').getBoundingClientRect();
                    const icon = card.querySelector('.operation-marker').getBoundingClientRect();
                    const center = boxes[i].left + boxes[i].width / 2;
                    return [total, label].every(rect => Math.abs(rect.left + rect.width / 2 - center) <= 1)
                        && total.bottom <= label.top && (icon.bottom <= total.top || icon.right <= total.left);
                }),
                compact: cards.every(card => [...card.querySelectorAll('.operation-metrics > div')].every(row => {
                    const term = row.querySelector('dt').getBoundingClientRect();
                    const value = row.querySelector('dd').getBoundingClientRect();
                    return term.right <= value.left && term.bottom > value.top && value.bottom > term.top
                        && row.scrollWidth <= row.clientWidth
                        && [...row.children].every(el => el.clientHeight <= Math.ceil(parseFloat(getComputedStyle(el).lineHeight)));
                })),
                ordered: boxes.every((box, i) => !i || box.left > boxes[i - 1].right),
                separated: cards.every(card => {
                    const metrics = card.querySelector('.operation-metrics');
                    return !metrics || card.querySelector('.operation-label').getBoundingClientRect().bottom
                        <= metrics.getBoundingClientRect().top;
                }),
                fits: boxes.every(box => box.left >= 0 && box.right <= innerWidth)
                    && cards.every(card => [...card.querySelectorAll('.operation-card, dt, dd')]
                        .every(el => el.scrollWidth <= el.clientWidth)),
            };
        });
        const viewport = page.viewport().width;
        assert(layout.fits, 'Summary must fit at ' + viewport);
        assert(layout.separated, 'Titles must not overlap metrics at ' + viewport);
        if (viewport >= 1024) {
            assert.equal(layout.rows, 1, 'Desktop summary must stay on one row at ' + viewport);
            assert.equal(layout.totals, 1, 'Desktop counts must align at ' + viewport);
            assert(layout.centered, 'Counts and titles must be centered without icon overlap at ' + viewport);
            assert(layout.compact, 'Each duration must fit beside its label at ' + viewport);
            assert(layout.ordered, 'Desktop cards must follow the keyboard order');
        } else {
            assert.equal(layout.rows, viewport === 820 ? 4 : 7);
        }
    };
    if (process.argv[2] === 'movement') {
        const rows = '[data-movement-asset]';
        const search = '[data-movement-search]';
        const returned = '[data-metric="returned"]';
        const countRows = n => page.waitForFunction((selector, count) =>
            document.querySelectorAll(selector).length === count, {}, rows, n);
        await page.evaluate(() => document.fonts.ready);
        assert.deepEqual(await page.$$eval('[data-metric]', cards => Object.fromEntries(cards.map(card =>
            [card.dataset.metric, Number(card.querySelector('strong').innerText)]))), {
            inside: 2, received_today: 2, returned_today: 1, total: 4,
            awaiting_receipt: 0, awaiting_return: 1, returned: 1,
            awaiting_execution: 0, in_progress: 0, awaiting_certification: 0, certified: 0,
        });
        await countRows(2);
        assert.match(await page.$eval(rows + ' a[href*="/atendimentos/"]', el => el.innerText), /Atendimento #14756/);
        assert.match(await page.$eval(rows, el => el.innerText), /Há 4 dias/);
        assert.match(await page.$eval(rows, el => el.innerText), /Liberado para devolução/);
        for (const size of width === 1440 ? [1366, 1024] : [320, 820, 390]) {
            await page.setViewport({width: size, height: 844});
            assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth
                && [...document.querySelectorAll('[data-metric], [data-movement-asset]')].every(el =>
                    el.scrollWidth <= el.clientWidth && el.getBoundingClientRect().right <= innerWidth)), 'Width ' + size);
            if (process.env.SEND_MOVEMENT_SCREENSHOTS && [1366, 390].includes(size)) {
                await page.screenshot({fullPage: true, path: path.join(process.env.SEND_MOVEMENT_SCREENSHOTS, 'painel-' + size + '.png')});
            }
        }
        await page.focus('[data-metric="awaiting_return"]');
        await page.keyboard.press('Tab');
        assert(await page.$(returned + ':focus-visible'));
        await page.keyboard.press('Enter');
        await page.waitForSelector(returned + '[aria-pressed="true"]');
        await countRows(1);
        assert.match(await page.$eval(rows, el => el.innerText), /MAN-102/);
        await page.type(search, 'inexistente');
        await countRows(0);
        await page.locator('.movement-empty button').click();
        await countRows(1);
        await page.locator('[data-metric="total"]').click();
        await countRows(4);
        const toggle = 'button[wire\\:click*="toggleDemonstration"]';
        const banner = '.operation-demonstration[role="status"]';
        await page.setViewport({width: width === 1440 ? 1366 : 390, height: 844});
        await page.focus(toggle);
        await page.keyboard.press('Enter');
        await page.waitForSelector(banner, {visible:true});
        await countRows(6);
        assert.equal(await page.$('.asset-movement a, [data-movement-search]'), null);
        assert.doesNotMatch(await page.$eval('.asset-movement', el => el.innerText), /MAN-10[0-3]|Atendimento #14756/);
        const totals = await page.$$eval('[data-metric] strong', els => els.map(el => el.innerText));
        assert.equal(totals.length, 11);
        assert(totals.every(total => parseInt(total) > 0));
        assert(totals.includes('1.280'));
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        if (process.env.SEND_MOVEMENT_SCREENSHOTS) {
            await page.evaluate(() => window.scrollTo(0, 0));
            await page.screenshot({fullPage: true, path: path.join(process.env.SEND_MOVEMENT_SCREENSHOTS, 'demonstracao-' + page.viewport().width + '.png')});
        }
        await page.locator('[data-metric="awaiting_certification"]').click();
        await countRows(1);
        assert.match(await page.$eval(rows, el => el.innerText), /TER-018/);
        await page.locator(toggle).click();
        await page.waitForSelector(banner, {hidden:true});
        await countRows(2);
        await page.locator(toggle).click();
        await page.waitForSelector(banner, {visible:true});
        await page.reload({waitUntil: 'networkidle2'});
        await countRows(2);
        assert.equal(await page.$(banner), null);
        assert.deepEqual(errors, []);
        await context.close();
        return;
    }
    if (process.argv[2] === 'retention') {
        const toggle = 'button[wire\\:click*="toggleDemonstration"]';
        const banner = '.operation-demonstration[role="status"]';
        const checkReal = async () => {
            await page.waitForSelector('.customer-retention a', { visible: true });
            const links = await page.$$eval('.customer-retention a', items => items.map(item =>
                [item.dataset.segment, new URL(item.href).searchParams.get('filters[segment][value]')]));
            assert.equal(links.length, 8);
            for (const [key, filter] of links) assert.equal(filter, key === 'total' ? null : key);
            assert.equal(await page.$(banner), null);
            assert.match(await page.$eval('.customer-retention', el => el.innerText), /Nenhum cliente cadastrado/);
        };
        await checkReal();
        await page.focus(toggle);
        await page.keyboard.press('Tab');
        assert(await page.$('.retention-band:focus-visible'));
        await page.keyboard.down('Shift');
        await page.keyboard.press('Tab');
        await page.keyboard.up('Shift');
        assert(await page.$(toggle + ':focus-visible'));
        await page.keyboard.press('Enter');
        await page.waitForSelector(banner, { visible: true });
        assert.equal(await page.$('.customer-retention a'), null);
        assert.deepEqual(await page.$$eval('[data-segment] strong', items =>
            items.map(item => parseInt(item.innerText))), [84, 56, 35, 480, 32, 58, 350, 92]);
        assert.match(await page.$eval('.retention-summary', el => el.innerText), /175/);
        assert.match(await page.$eval('.retention-share', el => el.innerText), /24,0%/);
        await page.evaluate(() => document.fonts.ready);
        for (const size of width === 1440 ? [1440, 1024] : [width, 320, 820]) {
            await page.setViewport({ width: size, height: 844 });
            assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth
                && [...document.querySelectorAll('[data-segment]')].every(el => el.scrollWidth <= el.clientWidth)));
            if (process.env.SEND_RETENTION_SCREENSHOTS && [1440, 390].includes(size)) {
                await page.screenshot({ fullPage: true, path: path.join(process.env.SEND_RETENTION_SCREENSHOTS, 'retencao-' + size + '.png') });
            }
        }
        await page.setViewport({width, height: 844});
        await page.locator(toggle).click();
        await checkReal();
        await page.locator(toggle).click();
        await page.waitForSelector(banner, { visible: true });
        await page.reload({ waitUntil: 'networkidle2' });
        await checkReal();
        assert.deepEqual(errors, []);
        await context.close();
        return;
    }
    if (process.argv[2] === 'demonstration') {
        const toggle = 'button[wire\\:click*="toggleDemonstration"]';
        const banner = '.operation-demonstration[role="status"]';
        const checkReal = async () => {
            await page.waitForSelector('a.operation-card', { visible: true });
            assert.equal(await page.$eval('.operation-longest .metric-value', el => el.textContent.trim()), '8 dias e 3h');
            assert.match(await page.$eval(toggle, el => el.innerText), /Ver demonstração/);
            assert.match(await page.$eval('.fi-header', el => el.innerText), /Novo atendimento/);
            assert.equal(await page.$(banner), null);
            assert.equal(await page.$$eval('a.operation-card', els => els.length), 7);
        };
        await checkReal();
        await checkSummaryLayout();
        await capture('botao');
        await page.focus(toggle);
        await page.keyboard.press('Tab');
        await page.keyboard.down('Shift');
        await page.keyboard.press('Tab');
        await page.keyboard.up('Shift');
        assert(await page.$(toggle + ':focus-visible'));
        await page.keyboard.press('Enter');
        await page.waitForSelector(banner, { visible: true });
        assert.match(await page.$eval(banner, el => el.innerText), /Modo demonstração · Dados fictícios/);
        assert.match(await page.$eval(toggle, el => el.innerText), /Sair da demonstração/);
        assert.doesNotMatch(await page.$eval('.fi-header', el => el.innerText), /Novo atendimento/);
        assert.equal(await page.$('.operation-overview a'), null);
        assert.deepEqual(await page.$$eval('.operation-card strong', els => els.map(el => +el.innerText)), [18, 12, 27, 34, 16, 348, 12]);
        assert.deepEqual(await page.$$eval('.operation-longest .metric-value', els => els.map(el => el.textContent.trim())), ['2 dias', '4 dias', '12 dias', '8 dias', '6 dias']);
        for (const size of width === 1440 ? [1024, 1280, 1366, 1920, 1440] : [width]) {
            await page.setViewport({ width: size, height: 844 });
            await checkSummaryLayout();
            assert(!await page.evaluate(() => document.documentElement.scrollWidth > innerWidth));
            if (process.env.SEND_THEME_SCREENSHOTS) {
                await page.screenshot({ fullPage: true, path: path.join(process.env.SEND_THEME_SCREENSHOTS, 'demonstracao-' + size + '.png') });
            }
            if (size >= 1024) {
                const replace = values => page.$$eval('.operation-overview li:first-child :is(strong, .operation-longest .metric-value, .operation-longest .metric-value-short)',
                    (els, values) => els.map((el, i) => {
                        const previous = el.textContent;
                        el.textContent = values[i];
                        return previous;
                    }), values);
                const original = await replace(['1234', '365 dias e 23h', '365d 23h']);
                await checkSummaryLayout();
                await replace(original);
            }
        }
        await page.click(toggle);
        await checkReal();
        await page.click(toggle);
        await page.waitForSelector(banner, { visible: true });
        await page.reload({ waitUntil: 'networkidle2' });
        await checkReal();
        assert.deepEqual(errors, []);
        await context.close();
        return;
    }
    if (process.argv[2] === 'app') {
        const links = '[aria-labelledby="send-summary"] ol a';
        const cards = links + '.operation-card';
        assert.deepEqual(await page.$$eval(cards, links => links.map(link => link.ariaLabel)), [
            'Solicitações (1)', 'Propostas · Pendentes de ação (0)', 'Propostas · Aguardando aprovação (0)',
            'Ordens de serviço · Aguardando execução (0)',
            'Ordens de serviço · Em execução (0)', 'Ordens de serviço · Concluídas (0)', 'Atendimentos cancelados (1)',
        ]);
        const checkFlow = async () => {
            await checkSummaryLayout();
            assert.equal(await page.$$eval('.operation-metrics', rows => rows.length), 5);
            assert.equal(await page.$$eval('.operation-longest', rows => rows.length), 1);
            const metrics = await page.$eval('.operation-metrics', node => {
                const target = element => {
                    const box = element.getBoundingClientRect();
                    return document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2)?.closest('a');
                };
                const longest = node.querySelector('.operation-longest');
                return {
                    text: node.innerText, longest: longest.querySelector('.metric-value').textContent.trim(), waitList: target(longest) === node.previousElementSibling,
                    list: target(node.querySelector('div:last-child dd')) === node.previousElementSibling,
                };
            });
            assert.doesNotMatch(metrics.text, /14757/);
            assert.equal(metrics.longest, '8 dias e 3h');
            assert.match(metrics.text, /3 dias e 5h/);
            assert(metrics.waitList);
            assert(metrics.list);
            assert(await page.$$eval(cards, links => links.every((link, index) => {
                const rect = link.parentElement.getBoundingClientRect();
                if (rect.left < 0 || rect.right > innerWidth || link.scrollWidth > link.clientWidth) return false;
                const arrow = link.parentElement.querySelector('.operation-arrow');
                if (index === links.length - 1) return !arrow;
                if (Boolean(arrow.querySelector('svg')) === links[index + 1].ariaLabel.includes('Atendimentos cancelados')) return false;
                const next = links[index + 1].parentElement.getBoundingClientRect();
                const marker = arrow.getBoundingClientRect();
                const x = marker.left + marker.width / 2;
                const y = marker.top + marker.height / 2;
                if (next.top >= rect.bottom) return y >= rect.bottom && y <= next.top && x >= next.left && x <= next.right;
                return next.top === rect.top && (x >= rect.right && x <= next.left || x <= rect.left && x >= next.right);
            })), 'Each arrow should connect consecutive cards');
        };
        await checkFlow();
        await capture('tempos');
        if (process.env.SEND_THEME_SCREENSHOTS && width === 390) {
            await page.screenshot({ fullPage: true, path: path.join(process.env.SEND_THEME_SCREENSHOTS, 'tempos-mobile.png') });
        }
        if (width === 1440) {
            await page.setViewport({ width: 820, height: 844 });
            await page.waitForFunction(() => document.querySelector('#fi-main-sidebar').getBoundingClientRect().right <= 0);
            await page.waitForSelector('.fi-sidebar-close-overlay', { hidden: true });
            await checkFlow();
            await capture('tempos-tablet');
            await page.setViewport({ width, height: 844 });
        }
        await page.focus(cards);
        for (let index = 1; index < 7; index++) {
            await page.keyboard.press('Tab');
            assert(await page.$$eval(links, (links, i) =>
                links[i].matches(':focus-visible') && getComputedStyle(links[i]).outlineStyle !== 'none', index));
        }
        const brand = '.fi-topbar-start';
        const logo = brand + ' .send-active-context img';
        const company = 'Laboratório de Metrologia e Engenharia de Instrumentos Ltda.';
        const brandText = () => page.$eval(brand, el => el.innerText.trim().replace(/\s+/g, ' '));
        const captureBar = async name => {
            if (!process.env.SEND_THEME_SCREENSHOTS) return;
            await page.evaluate(() => document.fonts.ready);
            await (await page.$('.fi-topbar')).screenshot({
                path: path.join(process.env.SEND_THEME_SCREENSHOTS, name + '-' + width + '.png'),
            });
        };
        assert.equal(await brandText(), 'SEND ' + company);
        await captureBar('barra-sem-logo');
        const home = await page.$eval(brand + ' .fi-logo', el => el.closest('a').href);
        const png = fs.readFileSync('tests/Fixtures/documents/logo.png').toString('base64');
        await page.$eval(logo, (img, data) => {
            img.src = 'data:image/png;base64,' + data;
            return img.decode();
        }, png);
        await page.waitForSelector(logo, { visible: true });
        assert.equal(await brandText(), '');
        assert.equal(await page.$eval(logo, img => img.alt), company);
        assert.equal(await page.$eval(logo, img => img.closest('a').href), home);
        assert.equal(await page.$$eval(brand + ' a', links => links.filter(link => link.offsetWidth).length), 1);
        await captureBar('barra-com-logo');
        await page.$eval(logo, img => img.src = 'data:image/png;base64,AAAA');
        await page.waitForSelector(logo, { hidden: true });
        assert.equal(await brandText(), 'SEND ' + company);

        if (width < 1024) {
            await page.focus('.fi-topbar-open-sidebar-btn');
            await page.keyboard.press('Enter');
        }
        await page.waitForSelector('#fi-main-sidebar.fi-sidebar-open .fi-tenant-menu-trigger-tenant-name', { visible: true });
        // On mobile the sidebar takes focus as its opening transition finishes.
        await page.waitForFunction(() => {
            const sidebar = document.querySelector('#fi-main-sidebar.fi-sidebar-open');
            return sidebar && !sidebar.inert && sidebar.getBoundingClientRect().left >= 0
                && !sidebar.querySelector('.fi-transition-enter');
        });
        await page.evaluate(() => document.fonts.ready);
        const navigation = await page.$eval('#fi-main-sidebar', el => el.innerText);
        assert.match(navigation, /Atendimentos/);
        assert.match(navigation, /Certificados/);
        assert.doesNotMatch(navigation, /Homologação visual|Listagem de exemplo/);
        const labels = group => page.$$eval(
            `#fi-main-sidebar [data-group-label="${group}"] .fi-sidebar-item-label`,
            items => items.map(item => item.textContent.trim()),
        );
        assert.deepEqual(await labels('Cadastros'), [
            'Clientes', 'Equipamentos', 'Tipos de equipamentos', 'Catálogo de serviços',
        ]);
        assert.deepEqual(await labels('Configurações'), [
            'Empresa', 'Padrões da proposta', 'Comunicações', 'Numeração de documentos', 'Equipe e permissões', 'Auditoria',
        ]);
        const settings = '#fi-main-sidebar .send-settings';
        const toggle = settings + ' .fi-sidebar-group-collapse-btn';
        const groupNotice = settings + ' .fi-sidebar-group-btn [data-settings-notice="group"][data-level="warning"]';
        await page.waitForSelector(groupNotice, { visible: true });
        await capture('configuracoes-recolhidas');
        await page.focus(toggle);
        await page.waitForSelector(toggle + ':focus');
        await page.keyboard.press('Enter');
        await page.waitForSelector(groupNotice, { hidden: true });
        const itemNotice = key => settings + ' .fi-sidebar-group-items [data-settings-notice="' + key + '"]';
        await page.waitForSelector(itemNotice('proposal') + '[data-level="info"]', { visible: true });
        await page.waitForSelector(itemNotice('communications') + '[data-level="warning"]', { visible: true });
        await page.waitForFunction(selector => !document.querySelector(selector).getAnimations().length, {}, settings + ' .fi-sidebar-group-items');
        await page.waitForFunction(selector => document.querySelector(selector).getBoundingClientRect().bottom <= innerHeight, {}, itemNotice('communications'));
        await capture('configuracoes-abertas');
        const proposal = settings + ' .fi-sidebar-group-items a[href$="/settings/proposal-defaults"]';
        await page.focus(proposal);
        await page.waitForFunction(selector => [...document.querySelectorAll('.tippy-content')].some(t =>
            t.offsetWidth && t.textContent.includes(document.querySelector(selector).getAttribute('aria-label'))), {}, itemNotice('proposal'));
        await capture('configuracoes-dica');
        assert(await page.$$eval('.tippy-content', items => items.some(el => {
            const rect = el.getBoundingClientRect();
            return rect.width && rect.left >= 0 && rect.right <= innerWidth;
        })));
        // Filament consumes Escape to dismiss a visible tooltip and keeps the link focused.
        await page.keyboard.press('Escape');
        await page.waitForSelector('[data-tippy-root]', { hidden: true });
        assert(await page.$(proposal + ':focus'));
        await page.focus(toggle);
        await page.keyboard.press('Enter');
        await page.waitForSelector(groupNotice, { visible: true });
        await page.waitForSelector(settings + ' .fi-sidebar-group-items', { hidden: true });
        const compact = await page.$eval('.fi-tenant-menu-trigger', button => {
            const name = button.querySelector('.fi-tenant-menu-trigger-tenant-name');
            const style = getComputedStyle(name);
            return name.scrollWidth > name.clientWidth && style.textOverflow === 'ellipsis'
                && name.clientHeight === parseFloat(style.lineHeight) && button.scrollWidth <= button.clientWidth;
        });
        assert(compact, 'The full company name must fit on one line with ellipsis at ' + width);
        if (width < 1024) {
            await page.keyboard.press('Escape');
            await page.waitForSelector('.fi-sidebar-close-overlay', { hidden: true });
        }
    }
    await open(0);
    await page.waitForSelector('[role^="menuitem"]:focus');
    // The company panel places the profile link before the theme choices.
    if (!await page.$(option + ':focus')) await page.keyboard.press('ArrowDown');
    await page.waitForSelector(option + ':focus');
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('Enter');
    await dark(true);
    await page.reload({ waitUntil: 'networkidle2' });
    await dark(true);
    await open(1);
    await contrast('body');
    await contrast(option + '.fi-active');
    if (process.argv[2] === 'app') await contrast('[aria-labelledby="send-summary"] li');
    await capture(process.argv[2]);
    await choose(2);
    await system('light');
    await dark(false);
    await system('dark');
    await dark(true);

    await page.reload({ waitUntil: 'networkidle2' });
    await dark(true);
    await open(2);
    await choose(0);
    await dark(false);
    assert.deepEqual(errors, []);
    await context.close();
}

(async () => {
    const html = JSON.parse((await lines.next()).value);
    const browser = await puppeteer.launch({ headless: true });
    try {
        const widths = process.argv[2] === 'demonstration' ? [1440, 820, 390] : [1440, 390];
        for (const width of widths) await check(browser, html, width);
    } finally {
        await browser.close();
        process.stdin.destroy();
    }
})().catch(error => {
    console.error(error);
    process.exit(1);
});
