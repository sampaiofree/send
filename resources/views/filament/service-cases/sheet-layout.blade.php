    const sheets = $wire.$el.querySelector('.proposal-sheets')
    const paper = sheets.querySelector('article')
    const header = paper.querySelector('header')
    const table = paper.querySelector('table')
    const total = paper.querySelector('.pp-total')
    const terms = paper.querySelector('.pp-terms')
    const rows = Array.from(table.rows).slice(1)
    const sections = [...terms.children]
    const blank = document.createElement('tr')
    blank.setAttribute('aria-hidden', 'true')
    for (let i = 0; i < 6; i++) blank.insertCell()

    table.tBodies[0].replaceChildren()
    terms.remove()
    total?.remove()
    const emptyTable = table.cloneNode(true)
    const pages = [paper]
    function addPage() {
        const page = paper.cloneNode(false)
        page.append(header.cloneNode(true))
        pages.push(page)
        sheets.append(page)
        return page
    }

    // Measure wrapped rows at document size before scaling to the viewport.
    let page = paper
    let body = table.tBodies[0]
    const rowLimit = Number(paper.dataset.rows || 12)
    const details = Number(paper.dataset.details || 2)
    const rowHeight = Number(paper.dataset.rowHeight || 22.68) * 96 / 72
    const capacity = rowHeight * rowLimit
    function fillTable() {
        while (body.rows.length < rowLimit && body.offsetHeight + rowHeight <= capacity + 1) {
            body.append(blank.cloneNode(true))
        }
    }
    // Split only a value that cannot fit on a fresh sheet. Keep whole words when possible.
    function splitText(cell, fits) {
        const chars = Array.from(cell.textContent)
        let low = 0, high = chars.length
        while (low < high) {
            const mid = Math.ceil((low + high) / 2)
            cell.textContent = chars.slice(0, mid).join('')
            if (fits()) low = mid
            else high = mid - 1
        }
        const space = chars.slice(0, low).findLastIndex(c => /\s/.test(c))
        const cut = space > low * .8 ? space + 1 : low
        cell.textContent = chars.slice(0, cut).join('')
        return chars.slice(cut).join('')
    }
    function nextTable() {
        page = addPage()
        const next = emptyTable.cloneNode(true)
        page.append(next)
        body = next.tBodies[0]
    }
    for (let row of rows) {
        body.append(row)
        if (body.rows.length > 1 && body.offsetHeight > capacity + 1) {
            row.remove()
            fillTable()
            nextTable()
            body.append(row)
        }
        while (body.offsetHeight > capacity + 1 && row.cells[details].textContent) {
            const rest = splitText(row.cells[details], () => body.offsetHeight <= capacity + 1)
            if (!rest || !row.cells[details].textContent) break
            const continuation = row.cloneNode(true)
            for (let index = 1; index < row.cells.length; index++) continuation.cells[index].textContent = ''
            continuation.cells[details].textContent = rest
            nextTable()
            body.append(continuation)
            row = continuation
        }
    }
    fillTable()
    if (total) page.append(total)
    page.append(terms)
    terms.replaceChildren()
    let block = terms
    const pageFits = () => page.offsetHeight <= 841.92 * 96 / 72 + 1
    function nextTerms() {
        page = addPage()
        block = terms.cloneNode(false)
        page.append(block)
    }
    for (const section of sections) {
        block.append(section)
        if (pageFits()) continue
        section.remove()
        nextTerms()
        block.append(section)
        if (pageFits()) continue

        // Very long clauses may span several pages. Repeat their heading, never their values.
        const selector = '.pp-text, .pp-notes, .pp-billing, .pp-commercial b'
        const values = [...section.querySelectorAll(selector)].map(field => field.textContent)
        const empty = section.cloneNode(true)
        empty.querySelectorAll(selector).forEach(field => field.textContent = '')
        section.replaceChildren(...empty.cloneNode(true).children)
        let part = section
        for (let i = 0; i < values.length; i++) {
            let rest = values[i]
            while (rest) {
                const field = part.querySelectorAll(selector)[i]
                field.textContent = rest
                if (pageFits()) break
                rest = splitText(field, pageFits)
                nextTerms()
                part = empty.cloneNode(true)
                block.append(part)
            }
        }
    }
    pages.forEach((sheet, i) => sheet.querySelector('[data-folio]').textContent = (i + 1) + '/' + pages.length)

    const viewport = sheets.closest('.proposal-scroll')
    const canvas = sheets.parentElement
    const zoom = $wire.$el.querySelector('[data-sheet-zoom]')
    function fit() {
        const width = viewport.clientWidth - 6
        const scale = zoom?.getAttribute('aria-pressed') === 'true' ? Math.max(1.35, width / sheets.offsetWidth) : width / sheets.offsetWidth
        canvas.style.width = (sheets.offsetWidth * scale) + 'px'
        canvas.style.height = Math.ceil(sheets.offsetHeight * scale) + 'px'
        sheets.style.transform = 'scale(' + scale + ')'
    }
    zoom?.addEventListener('click', () => {
        const enlarged = zoom?.getAttribute('aria-pressed') !== 'true'
        zoom.setAttribute('aria-pressed', String(enlarged))
        zoom.textContent = enlarged ? 'Ajustar à largura' : 'Ampliar'
        fit()
    })
    const observer = new ResizeObserver(fit)
    observer.observe(viewport)
    $wire.__instance.addCleanup(() => observer.disconnect())
    fit()
