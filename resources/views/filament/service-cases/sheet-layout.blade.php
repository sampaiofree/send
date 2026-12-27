    const sheets = $wire.$el.querySelector('.proposal-sheets')
    {!! file_get_contents(resource_path(\App\Services\Proposals\ProposalSnapshot::paginationScript($proposalTemplate ?? null))) !!}
    paginateSheets(sheets)

    {!! file_get_contents(resource_path('js/sheet-zoom.js')) !!}
    $wire.__instance.addCleanup(fitDocumentSheets(sheets, $wire.$el.querySelector('[data-sheet-zoom]')))
