function paginateSheets(sheets) {
    const paper = sheets.querySelector('article')
    const header = paper.querySelector('header')
    const table = paper.querySelector('table')
    const total = paper.querySelector('.pp-total')
    const terms = paper.querySelector('.pp-terms')
    const pages = [paper]
    let page = paper
    let body = table.tBodies[0]
    // Both preview and print measure the unscaled A4 sheet, including its margins.
    const fits = () => page.getBoundingClientRect().height <= 841.92 * 96 / 72 + 0.05

    // The reference form has room for twelve standard rows. Only use spare space
    // for empty lines, after measuring all clauses and the customer authorization.
    function fillSpareSpace() {
        const limit = 12 * 22.68 * 96 / 72
        while (body.rows.length < 12 && body.offsetHeight < limit - 2) {
            const row = body.insertRow()
            row.setAttribute('aria-hidden', 'true')
            for (let i = 0; i < 6; i++) row.insertCell()
            if (body.offsetHeight > limit + 1 || !fits()) {
                row.remove()
                break
            }
        }
    }

    if (!fits()) {
        // Reclaim reserved writing space before breaking a populated sheet.
        terms.style.paddingTop = '6pt'
        terms.querySelectorAll('.pp-technical, .pp-general, .pp-notes').forEach(field => {
            field.style.minHeight = '15.6pt'
        })
        const billing = terms.querySelector('.pp-billing')
        if (!billing.textContent.trim()) billing.style.minHeight = '0'
    }
    if (fits()) {
        fillSpareSpace()
        return true
    }

    function addPage() {
        page = paper.cloneNode(false)
        page.append(header.cloneNode(true))
        pages.push(page)
        sheets.append(page)
    }

    // Keep words intact when possible, without dropping line breaks or characters.
    function splitText(field) {
        const chars = Array.from(field.textContent)
        let low = 0, high = chars.length
        while (low < high) {
            const mid = Math.ceil((low + high) / 2)
            field.textContent = chars.slice(0, mid).join('')
            if (fits()) low = mid
            else high = mid - 1
        }
        if (!low) throw new Error('Proposal field cannot fit on an empty page')
        const space = chars.slice(0, low).findLastIndex(c => /\s/.test(c))
        const cut = space > low * .8 ? space + 1 : low
        field.textContent = chars.slice(0, cut).join('')
        return chars.slice(cut).join('')
    }

    const rows = [...body.rows]
    body.replaceChildren()
    const emptyTable = table.cloneNode(true)
    terms.remove()
    total.remove()
    function nextTable() {
        addPage()
        const next = emptyTable.cloneNode(true)
        page.append(next)
        body = next.tBodies[0]
    }
    for (let row of rows) {
        const last = row === rows.at(-1)
        body.append(row)
        if (last) page.append(total)
        if (!fits() && body.rows.length > 1) {
            nextTable()
            body.append(row)
            if (last) page.append(total)
        }
        while (!fits()) {
            const rest = splitText(row.cells[2])
            const continuation = row.cloneNode(true)
            for (let i = 1; i < row.cells.length; i++) continuation.cells[i].textContent = ''
            continuation.cells[2].textContent = rest
            nextTable()
            body.append(continuation)
            if (last) page.append(total)
            row = continuation
        }
    }
    if (!rows.length) page.append(total)

    const sections = [...terms.children]
    terms.replaceChildren()
    let block = terms
    page.append(block)
    function nextTerms() {
        if (!block.children.length) block.remove()
        addPage()
        block = terms.cloneNode(false)
        page.append(block)
    }
    for (let section of sections) {
        block.append(section)
        if (fits()) continue
        // A lengthy paragraph can use the remaining space above a page break.
        // Leave short sections and the entire authorization together.
        const paragraph = section.querySelector('.pp-technical, .pp-general, .pp-notes')
        if (paragraph && paragraph.offsetHeight > 120) {
            const text = paragraph.textContent
            paragraph.textContent = text.slice(0, 1)
            if (fits()) {
                paragraph.textContent = text
                const rest = splitText(paragraph)
                section = section.cloneNode(true)
                section.lastElementChild.textContent = rest
            } else {
                paragraph.textContent = text
            }
        }
        section.remove()
        nextTerms()
        block.append(section)
        if (fits()) continue

        // Repeat headings and labels on continuation pages, never the entered values.
        const selector = '.pp-text, .pp-notes, .pp-billing, .pp-commercial b'
        const values = [...section.querySelectorAll(selector)].map(field => field.textContent)
        section.querySelectorAll(selector).forEach(field => field.textContent = '')
        const empty = section.cloneNode(true)
        let part = section
        for (const [index, value] of values.entries()) {
            let rest = value
            while (rest) {
                const field = part.querySelectorAll(selector)[index]
                field.textContent = rest
                if (fits()) break
                rest = splitText(field)
                nextTerms()
                part = empty.cloneNode(true)
                block.append(part)
            }
        }
    }
    pages.forEach((sheet, i) => sheet.querySelector('[data-folio]').textContent = (i + 1) + '/' + pages.length)
    return true
}
