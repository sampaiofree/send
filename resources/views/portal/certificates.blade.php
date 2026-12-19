@extends('portal.layout')
@section('title', 'Certificados')
@section('content')
<main class="mx-auto max-w-6xl px-5 py-8 sm:px-8 sm:py-12">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-sm text-slate-600">{{ $link->customer_name }}</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight sm:text-3xl">Certificados</h1>
        </div>
        @if($hasOtherCustomers)
            <form action="{{ route('portal.switch-customer', ['tenant' => $company->slug]) }}" method="post">@csrf<button type="submit" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium hover:bg-slate-50">Trocar cliente</button></form>
        @endif
    </div>
    <p class="mt-2 text-sm text-slate-600">Consulte e baixe os documentos vigentes disponibilizados pela empresa emissora.</p>
    <section class="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" aria-label="Certificados disponíveis">
        @if($documents->isEmpty())
            <div class="px-6 py-14 text-center">
                <x-filament::icon icon="heroicon-o-document-text" class="mx-auto size-10 text-slate-400"/>
                <h2 class="mt-3 font-semibold">Nenhum certificado disponível</h2>
                <p class="mt-1 text-sm text-slate-600">Os documentos estarão aqui após a publicação pela empresa emissora.</p>
            </div>
        @else
            <div class="hidden gap-4 border-b border-slate-200 bg-slate-50 px-5 py-3 text-xs font-medium text-slate-600 md:grid md:grid-cols-[minmax(0,1.2fr)_minmax(0,1.5fr)_minmax(0,1.2fr)_minmax(0,0.85fr)_8rem]">
                <span>Certificado</span><span>Equipamento</span><span>Serviço</span><span>Emissão</span><span class="text-center">Arquivo</span>
            </div>
            @foreach($documents as $document)
                <article class="grid items-center gap-3 border-b border-slate-200 px-5 py-5 last:border-b-0 md:grid-cols-[minmax(0,1.2fr)_minmax(0,1.5fr)_minmax(0,1.2fr)_minmax(0,0.85fr)_8rem] md:gap-4">
                    <div class="min-w-0"><p class="break-words font-semibold text-[#203B56]">{{ $document->number }}</p><p class="mt-1 text-xs text-slate-500">Rev. {{ str_pad((string) $document->revision_no, 2, '0', STR_PAD_LEFT) }}</p></div>
                    <div class="min-w-0 text-sm"><p class="break-words font-medium">{{ $document->asset_name }}</p>@if($document->tag)<p class="mt-1 break-words text-xs text-slate-500">{{ $document->tag }}</p>@endif</div>
                    <p class="break-words text-sm text-slate-700">{{ $document->service_name }}</p>
                    <p class="text-sm text-slate-600"><span class="md:hidden">Emissão </span><time datetime="{{ $document->issue_date }}">{{ \Illuminate\Support\Carbon::parse($document->issue_date)->format('d/m/Y') }}</time></p>
                    <a href="{{ route('portal.download', ['tenant' => $company->slug, 'revision' => $document->id]) }}" aria-label="Baixar PDF {{ $document->number }}" class="inline-flex items-center justify-center gap-2 rounded-lg border border-slate-200 px-3 py-2.5 text-sm font-medium text-[#203B56] hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#203B56]"><x-filament::icon icon="heroicon-o-arrow-down-tray" class="size-4"/> Baixar PDF</a>
                </article>
            @endforeach
            @if($documents->hasPages())<div class="border-t border-slate-200 px-5 py-4">{{ $documents->links() }}</div>@endif
        @endif
    </section>
    <p class="mt-5 text-xs text-slate-500">Ambiente de demonstração · Documentos fictícios sem validade técnica.</p>
</main>
@endsection
