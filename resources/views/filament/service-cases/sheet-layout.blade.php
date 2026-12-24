    const sheets = $wire.$el.querySelector('.proposal-sheets')
    {!! file_get_contents(resource_path(\App\Services\Proposals\ProposalSnapshot::paginationScript($proposalTemplate ?? null))) !!}
    paginateSheets(sheets)

    const viewport = sheets.closest('.proposal-scroll')
    const canvas = sheets.parentElement
    const zoom = $wire.$el.querySelector('[data-sheet-zoom]')
    const sheetWidth = parseFloat(getComputedStyle(sheets).width)
    let fittedScale = 1
    function fit() {
        const enlarged = zoom?.getAttribute('aria-pressed') === 'true'
        const scale = enlarged ? Math.max(1, fittedScale) * 1.35 : fittedScale
        canvas.style.width = enlarged ? (sheetWidth * scale) + 'px' : '100%'
        sheets.style.transform = 'scale(' + scale + ')'
        canvas.style.height = Math.ceil(sheets.getBoundingClientRect().height) + 'px'
    }
    zoom?.addEventListener('click', () => {
        const enlarged = zoom?.getAttribute('aria-pressed') !== 'true'
        zoom.setAttribute('aria-pressed', String(enlarged))
        zoom.textContent = enlarged ? 'Ajustar à largura' : 'Ampliar'
        fit()
    })
    const observer = new ResizeObserver(([entry]) => {
        fittedScale = entry.contentRect.width / sheetWidth
        fit()
    })
    observer.observe(viewport)
    $wire.__instance.addCleanup(() => observer.disconnect())
