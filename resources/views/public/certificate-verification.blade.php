<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <meta name="referrer" content="no-referrer">
    <title>Verificação de certificado — SEND</title>
    @vite(['resources/css/app.css'])
    <link rel="stylesheet" href="{{ asset('fonts/filament/filament/inter/index.css') }}">
    <style>body { font-family: "Inter Variable", ui-sans-serif, sans-serif; }</style>
</head>
<body class="min-h-screen bg-[#F5F7FA] text-[#172B3A] antialiased">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-3xl items-center justify-between gap-4 px-5 py-5 sm:px-8">
            <span class="text-xl font-bold tracking-tight text-[#203B56]">SEND</span>
            <span class="text-sm text-slate-600">Consulta pública</span>
        </div>
    </header>
    <main class="mx-auto max-w-3xl px-5 py-9 sm:px-8 sm:py-14">
        <h1 class="text-2xl font-semibold tracking-tight sm:text-3xl">Verificação de certificado</h1>

        @if ($certificate)
            @php
                $superseded = ($certificate->status ?? 'published') === 'superseded';
                $cancelled = ($certificate->status ?? 'published') === 'cancelled';
                $archive = ($certificate->origin ?? null) === 'archive';
                $label = ($certificate->document_kind ?? 'certificate') === 'report' ? 'Laudo' : 'Certificado';
            @endphp
            <section aria-label="Resultado da verificação" class="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="flex items-start gap-4 border-b px-5 py-5 sm:px-7 {{ $cancelled ? 'border-red-100 bg-red-50 text-red-900' : ($superseded ? 'border-amber-100 bg-amber-50 text-amber-900' : 'border-emerald-100 bg-emerald-50 text-emerald-900') }}">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-full {{ $cancelled ? 'bg-red-100 text-red-700' : ($superseded ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700') }}">
                        <x-filament::icon :icon="$cancelled ? 'heroicon-o-x-circle' : ($superseded ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-shield-check')" class="size-6"/>
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm font-medium">{{ $archive ? 'Acervo importado' : 'Registro localizado' }}</p>
                        <h2 class="mt-1 text-lg font-semibold">{{ $label }} {{ $cancelled ? 'cancelado' : ($superseded ? 'substituído' : 'vigente') }}{{ $archive ? ' no acervo' : '' }}</h2>
                        <p class="mt-1 text-sm leading-relaxed">
                            {{ match (true) {
                                $cancelled => 'A revisão consultada foi cancelada pela empresa emissora.',
                                $superseded => 'A revisão consultada foi substituída por uma revisão posterior.',
                                $archive => 'A empresa registrou esta revisão no SEND após a emissão.',
                                default => 'A revisão consultada está publicada no sistema.',
                            } }}
                        </p>
                    </div>
                </div>
                <div class="px-5 py-6 sm:px-7 sm:py-8">
                    <p class="text-sm text-slate-600">{{ ($certificate->document_kind ?? 'certificate') === 'report' ? 'Número do laudo' : 'Número do certificado' }}</p>
                    <p class="mt-1 break-words text-2xl font-semibold tracking-tight text-[#203B56] sm:text-3xl">{{ $certificate->number }}</p>
                    <dl class="mt-6 grid grid-cols-1 gap-5 border-t border-slate-200 pt-5 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <dt class="text-sm text-slate-600">{{ $archive ? 'Empresa que importou o documento' : 'Empresa emissora' }}</dt>
                            <dd class="mt-1 break-words font-medium">{{ $certificate->issuer }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-slate-600">Revisão</dt>
                            <dd class="mt-1 break-words font-medium">{{ $archive ? $certificate->original_revision : str_pad((string) $certificate->revision_no, 2, '0', STR_PAD_LEFT) }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-slate-600">Data de emissão</dt>
                            <dd class="mt-1 font-medium"><time datetime="{{ $certificate->issue_date }}">{{ \Illuminate\Support\Carbon::parse($certificate->issue_date)->format('d/m/Y') }}</time></dd>
                        </div>
                    </dl>
                    <div class="mt-6 flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                        <x-filament::icon icon="heroicon-o-information-circle" class="mt-0.5 size-5 shrink-0"/>
                        <p>{{ $archive ? 'A consulta ao acervo não atesta a validade técnica do documento.' : 'Documento sem validade técnica.' }}</p>
                    </div>
                </div>
            </section>
            <section class="mt-5 rounded-xl border border-slate-200 bg-white px-5 py-5 text-sm leading-relaxed text-slate-600 sm:px-7">
                <h2 class="mb-2 font-semibold text-[#172B3A]">Sobre esta consulta</h2>
                <p>A consulta confirma o registro da revisão. A integridade da cópia e a assinatura digital, quando aplicável, exigem verificação própria.</p>
                <p class="mt-2">Para consultar o PDF oficial ou o prazo de próxima intervenção, utilize o acesso autorizado junto à empresa emissora.</p>
            </section>
        @else
            <section aria-label="Resultado da verificação" class="mt-6 rounded-xl border border-slate-200 bg-white px-5 py-6 shadow-sm sm:px-7 sm:py-8">
                <div class="flex items-start gap-4">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-full bg-amber-50 text-amber-700">
                        <x-filament::icon icon="heroicon-o-exclamation-triangle" class="size-6"/>
                    </div>
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold">
                            {{ match ($status) { 429 => 'Limite de consultas atingido', 503 => 'Consulta temporariamente indisponível', default => 'Certificado não localizado' } }}
                        </h2>
                        <p class="mt-2 text-sm leading-relaxed text-slate-600">
                            {{ match ($status) { 429 => 'Aguarde alguns instantes e tente novamente.', 503 => 'Tente novamente em instantes.', default => 'Nenhuma revisão publicada disponível foi localizada. Confira o QR Code ou entre em contato com a empresa emissora.' } }}
                        </p>
                    </div>
                </div>
            </section>
        @endif
    </main>
</body>
</html>
