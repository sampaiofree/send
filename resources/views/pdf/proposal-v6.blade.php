@php
    $sheet = App\Filament\Support\CaseProposalSheet::fromSnapshot($snapshot, $draft ?? false, $logo);
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>{{ $sheet['title'] }} {{ $sheet['number'] }}</title>
    <style>
        @page { size: 595.32pt 841.92pt; margin: 0; }
        * { box-sizing: border-box; margin: 0; padding: 0; border: 0 solid; }
        img { display: block; max-width: 100%; height: auto; }
        table, h1, h3 { font: inherit; }
        {!! file_get_contents(resource_path('css/filament/app/proposal-sheet.css')) !!}
        .proposal-sheets { display: block; }
        .proposal-paper { box-shadow: none; break-after: page; }
        .proposal-paper:last-child { break-after: auto; }
    </style>
</head>
<body>
    <div class="proposal-sheets">
        @include('pdf.proposal-page-v6')
    </div>
</body>
</html>
