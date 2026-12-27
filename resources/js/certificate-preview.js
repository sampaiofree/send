function certificatePreview() {
    const controller = new AbortController()
    let cleanup
    let loading = false

    return {
        ready: false,
        failed: false,
        init() {
            this.$nextTick(() => this.load())
        },
        destroy() {
            controller.abort()
            cleanup?.()
        },
        async load() {
            if (loading || this.ready || controller.signal.aborted) return
            loading = true
            this.failed = false
            const { signal } = controller
            const { url, revision } = this.$root.dataset
            const sheets = this.$refs.sheets
            try {
                const response = await fetch(url, { signal, mode: 'same-origin', redirect: 'error' })
                if (!response.ok || response.headers.get('X-Certificate-Draft') !== revision) {
                    throw new Error('Draft unavailable or changed')
                }

                // Only the versioned, server-rendered draft can supply the sheet and its styles.
                const html = new DOMParser().parseFromString(await response.text(), 'text/html')
                signal.throwIfAborted()
                const root = sheets.shadowRoot ?? sheets.attachShadow({ mode: 'open' })
                const style = html.querySelector('style')
                const body = html.body
                root.replaceChildren(style, body)

                // Font declarations must be registered outside the shadow tree in Chromium.
                const fonts = document.createElement('style')
                fonts.textContent = [...style.sheet.cssRules].filter(rule => rule.type === CSSRule.FONT_FACE_RULE)
                    .map(rule => rule.cssText).join('\n')
                sheets.replaceChildren(fonts)
                await Promise.all([document.fonts.load('8pt Gauge'), document.fonts.load('bold 8pt Gauge')])
                signal.throwIfAborted()
                paginateCertificate(root, body)
                cleanup = fitDocumentSheets(sheets, this.$refs.zoom)
                this.ready = true
            } catch {
                if (!signal.aborted) this.failed = true
            } finally {
                loading = false
            }
        },
    }
}

function paginateCertificate(root, body) {
    const main = body.querySelector('main')
    const source = main ?? body
    const blocks = [...source.children]
    const style = document.createElement('style')
    style.textContent = `
        article {
            position: relative; width: 595.32pt; min-height: 841.92pt; background: white;
            padding: ${main ? '20pt 42pt 16pt 52pt' : '16mm 15mm 18mm'};
            color: black; box-shadow: 0 0 0 1px #dce2ea, 0 2px 5px #192f4614;
            text-align: left; letter-spacing: normal; text-size-adjust: none;
        }
        article::after { content: attr(data-page); position: absolute; right: 42pt; bottom: 3pt; font: 7pt Gauge, serif; }
        article + article::before { content: 'RASCUNHO — SEM VALIDADE TÉCNICA'; position: absolute; top: 5pt; font: bold 8pt serif; }
        body { display: flow-root; }
        .manual { white-space: pre-line; text-align: left; }
    `
    root.replaceChildren(root.querySelector('style'), style)
    const pages = []
    let page, content
    function nextPage() {
        page = document.createElement('article')
        const copy = body.cloneNode(false)
        content = main ? main.cloneNode(false) : copy
        if (main) copy.append(content)
        page.append(copy)
        root.append(page)
        pages.push(page)
    }
    nextPage()
    const height = page.getBoundingClientRect().height
    const fits = () => page.getBoundingClientRect().height <= height + 0.1

    function addTable(table) {
        const rows = [...table.tBodies[0].rows]
        table.tBodies[0].replaceChildren()
        const empty = table.cloneNode(true)
        content.append(table)
        for (const row of rows) {
            table.tBodies[0].append(row)
            if (fits()) continue
            row.remove()
            if (!table.tBodies[0].rows.length) table.remove()
            nextPage()
            table = empty.cloneNode(true)
            content.append(table)
            table.tBodies[0].append(row)
        }
    }

    // Split long free text at a measured line boundary. Keep the original text and line breaks.
    function addText(block) {
        let chars = Array.from(block.textContent)
        while (!fits()) {
            let low = 0, high = chars.length
            while (low < high) {
                const mid = Math.ceil((low + high) / 2)
                block.textContent = chars.slice(0, mid).join('')
                if (fits()) low = mid
                else high = mid - 1
            }
            if (!low) {
                block.remove()
                if (!content.childElementCount) throw new Error('Cannot fit text on the sheet')
            }
            const space = chars.slice(0, low).findLastIndex(c => /\s/.test(c))
            const cut = space > low * .8 ? space + 1 : low
            block.textContent = chars.slice(0, cut).join('')
            chars = chars.slice(cut)
            nextPage()
            block = block.cloneNode(false)
            block.textContent = chars.join('')
            content.append(block)
        }
    }

    // Keep the two instrument columns aligned while standards continue on later sheets.
    function addInstruments(grid) {
        const [asset, standards] = grid.children
        const entries = [...standards.children]
        standards.replaceChildren()
        if (!fits()) {
            nextPage()
            content.append(grid)
        }
        let column = standards
        for (const entry of entries) {
            column.append(entry)
            if (fits()) continue
            entry.remove()
            nextPage()
            if (entry.matches('p')) {
                add(entry)
                continue
            }
            const continuation = grid.cloneNode(false)
            column = standards.cloneNode(false)
            continuation.append(asset.cloneNode(false), column)
            content.append(continuation)
            column.append(entry)
        }
    }

    function add(block) {
        if (block.matches('table')) return addTable(block)
        content.append(block)
        if (fits()) return
        if (block.matches('p, .manual') && !block.childElementCount) return addText(block)
        if (block.matches('.instruments')) return addInstruments(block)
        if (block.matches('.procedure, .observations')) {
            const children = [...block.children]
            block.remove()
            for (const child of children) add(child)
            return
        }
        block.remove()
        if (content.childElementCount) nextPage()
        content.append(block)
    }

    for (const block of blocks) add(block)
    pages.forEach((sheet, i) => sheet.dataset.page = 'Página ' + (i + 1) + ' de ' + pages.length)
}
