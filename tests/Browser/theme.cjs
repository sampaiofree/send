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
    if (process.argv[2] === 'app') {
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
    if (process.argv[2] === 'app') await contrast('[aria-labelledby="send-tasks"]');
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
        for (const width of [1440, 390]) await check(browser, html, width);
    } finally {
        await browser.close();
        process.stdin.destroy();
    }
})().catch(error => {
    console.error(error);
    process.exit(1);
});
