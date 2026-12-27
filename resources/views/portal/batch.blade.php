@extends('portal.layout')
@section('title', 'Download em lote')
@section('content')
<main class="mx-auto max-w-2xl px-5 py-10 sm:px-8">
    <section role="status" class="rounded-xl border border-slate-200 bg-white p-6 sm:p-8">
        @if($failed ?? false)
            <x-filament::icon icon="heroicon-o-exclamation-triangle" class="size-9 text-amber-600"/>
            <h1 class="mt-4 text-xl font-semibold">Lote indisponível</h1>
            <p class="mt-2 text-sm text-slate-600">Os documentos podem ter mudado, o lote pode ter expirado ou excedido o limite de 20 MiB. Volte aos certificados e faça uma nova seleção.</p>
        @else
            <x-filament::icon icon="heroicon-o-check-circle" class="size-9 text-green-600"/>
            <h1 class="mt-4 text-xl font-semibold">ZIP preparado</h1>
            <p class="mt-2 text-sm text-slate-600">Disponível por 10 minutos. A situação dos documentos será conferida novamente no download.</p>
            <a class="mt-5 inline-flex rounded-lg bg-[#203B56] px-5 py-3 text-sm font-medium text-white" href="{{ route('portal.batch.download', ['tenant' => $company->slug, 'identifier' => $identifier]) }}">Baixar ZIP</a>
        @endif
        <a class="mt-4 block text-sm font-medium text-[#203B56] underline" href="{{ route('portal.certificates', ['tenant' => $company->slug]) }}">Voltar aos certificados</a>
    </section>
</main>
@endsection
