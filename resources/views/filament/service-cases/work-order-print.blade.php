<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>OS {{ $sheet['number'] }} · Revisão {{ $revision->displayNumber() }}</title>
    <style>
        @page { size: 595.32pt 841.92pt; margin: 0; }
        * { box-sizing: border-box; margin: 0; padding: 0; border: 0 solid; }
        img { display: block; max-width: 100%; }
        table, h3 { font: inherit; }
        {!! file_get_contents(resource_path('css/filament/app/proposal-sheet.css')) !!}
        @media screen {
            body { background: #e5e7eb; font: 16px system-ui, sans-serif; }
            .proposal-sheets { margin: 1rem auto; }
            nav { position: sticky; top: 0; z-index: 1; padding: .75rem; background: white; text-align: center; }
            button { color: white; background: #14418b; border-radius: .5rem; padding: .7rem 1rem; cursor: pointer; font: inherit; }
        }
        @media print {
            nav { display: none; }
            .proposal-sheets { display: block; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
            .proposal-paper { box-shadow: none; break-after: page; }
            .proposal-paper:last-child { break-after: auto; }
        }
    </style>
</head>
<body>
    <nav><button type="button" disabled>Imprimir OS</button></nav>
    <div class="proposal-sheets">
        @include('filament.service-cases.work-order-page')
    </div>
    <script>
        {!! file_get_contents(resource_path('js/proposal-pagination.js')) !!}
        window.addEventListener('load', async () => {
            await document.fonts.ready
            paginateSheets(document.querySelector('.proposal-sheets'))
            const button = document.querySelector('button')
            button.addEventListener('click', () => window.print())
            button.disabled = false
            window.print()
        }, { once: true })
    </script>
</body>
</html>
