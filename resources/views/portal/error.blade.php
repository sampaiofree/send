@extends('portal.layout')
@section('title', 'Portal do cliente')
@section('content')
<main class="mx-auto max-w-lg px-5 py-10 sm:py-16">
    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        <x-filament::icon icon="heroicon-o-exclamation-triangle" class="size-8 text-amber-600"/>
        <h1 class="mt-4 text-xl font-semibold">{{ match($status) { 429 => 'Muitas tentativas', 409 => 'Arquivo indisponível', 403, 404 => 'Acesso indisponível', default => 'Não foi possível concluir a operação' } }}</h1>
        <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ match($status) { 429 => 'Aguarde alguns instantes e tente novamente.', 403, 404 => 'Confira se o seu acesso está ativo e se o documento está disponível.', default => 'Tente novamente ou entre em contato com a empresa emissora.' } }}</p>
        @if(is_string($tenantSlug))<a class="mt-6 inline-block rounded-lg bg-[#203B56] px-4 py-3 text-sm font-medium text-white" href="{{ route('portal.certificates', ['tenant' => $tenantSlug]) }}">Voltar ao portal</a>@endif
    </div>
</main>
@endsection
