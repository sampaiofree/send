@extends('portal.layout')
@section('title', 'Meus certificados')
@section('content')
@php
    $index = route('portal.certificates', ['tenant' => $company->slug]);
    $active = collect($filters)->filter(fn ($value) => filled($value));
    $advancedCount = $active->except('q')->count();
    $invalid = $errors->hasAny(['q', 'service', 'os', 'issued_from', 'issued_to']);
@endphp
<main class="mx-auto max-w-[76rem] space-y-5 px-4 sm:px-8">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="flex items-center gap-3 text-2xl font-semibold tracking-tight text-[#142539]">
            Meus certificados
            @unless($invalid)
                <span class="rounded-md bg-[#dce7f0] px-2 py-0.5 text-sm font-semibold text-[#203B56]">
                    {{ $documents->total() }}<span class="sr-only"> {{ $documents->total() === 1 ? 'certificado' : 'certificados' }} nesta consulta</span>
                </span>
            @endunless
        </h1>
        <div class="flex min-w-0 flex-wrap items-center gap-x-4 gap-y-1 text-sm">
            <span class="flex min-w-0 items-center gap-2 font-medium text-[#36546e]">
                <x-filament::icon icon="heroicon-o-building-office-2" class="size-5 shrink-0"/>
                <span><span class="sr-only">Cliente selecionado </span>{{ $link->customer_name }}</span>
            </span>
            @if($hasOtherCustomers)
                <form action="{{ route('portal.switch-customer', ['tenant' => $company->slug]) }}" method="post">
                    @csrf
                    <button type="submit" class="flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 font-medium text-[#203B56] hover:bg-slate-50">
                        <x-filament::icon icon="heroicon-o-arrows-right-left" class="size-4"/> Trocar cliente
                    </button>
                </form>
            @endif
        </div>
    </div>

    <section aria-label="Consulta de certificados" class="overflow-clip rounded-xl border border-[#dce4ed] bg-white">
        <form role="search" aria-label="Buscar certificados" method="get" action="{{ $index }}" data-submit-label="Buscando…"
              class="send-filters relative flex flex-wrap items-start gap-3 p-4 text-sm text-[#203B56] sm:p-5">
            <div class="min-w-0 basis-full sm:flex-1">
                <label class="relative block">
                    <span class="sr-only">Buscar por número, equipamento, TAG, série ou OS</span>
                    <x-filament::icon icon="heroicon-o-magnifying-glass" class="pointer-events-none absolute top-3 left-3 size-[1.125rem] text-slate-500"/>
                    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="160"
                           placeholder="Número, TAG, série ou OS"
                           @error('q') aria-invalid="true" aria-describedby="q-error" @enderror>
                </label>
                @error('q')<p id="q-error" role="alert" class="mt-1 text-red-700">{{ $message }}</p>@enderror
            </div>
            <details class="min-w-0" @if($advancedCount || $errors->hasAny(['service', 'os', 'issued_from', 'issued_to'])) open @endif>
                <summary class="flex min-h-[2.625rem] w-fit cursor-pointer list-none items-center gap-2 rounded-lg border border-[#cbd8e5] px-3 font-medium hover:bg-slate-50">
                    <x-filament::icon icon="heroicon-o-funnel" class="size-4"/> Filtros
                    @if($advancedCount)<span class="rounded bg-[#203B56] px-1.5 text-xs leading-5 text-white">{{ $advancedCount }}</span>@endif
                    <x-filament::icon icon="heroicon-o-chevron-down" class="chevron size-4"/>
                </summary>
                <div class="mt-4 grid gap-3 sm:mt-1 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach(['service' => 'Serviço', 'os' => 'Ordem de serviço', 'issued_from' => 'Emissão a partir de', 'issued_to' => 'Emissão até'] as $key => $label)
                        <div class="min-w-0">
                            <label class="block font-medium">{{ $label }}
                                <input name="{{ $key }}" value="{{ $filters[$key] ?? '' }}" class="mt-1 block"
                                       @if(str_starts_with($key, 'issued_')) type="date" @else type="text" maxlength="{{ $key === 'os' ? 120 : 160 }}" @endif
                                       @error($key) aria-invalid="true" aria-describedby="{{ $key }}-error" @enderror>
                            </label>
                            @error($key)<p role="alert" id="{{ $key }}-error" class="mt-1 text-red-700">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
            </details>
            <div class="ml-auto flex flex-wrap items-center gap-3">
                @if(($active->isNotEmpty() && $documents->total()) || $invalid)
                    <a href="{{ $index }}" class="inline-flex min-h-[2.625rem] items-center font-medium hover:underline">Limpar<span class="sr-only"> filtros</span></a>
                @endif
                <button type="submit" class="min-h-[2.625rem] rounded-lg bg-[#203B56] px-5 font-medium text-white hover:bg-[#192f46] disabled:opacity-70">Buscar</button>
            </div>
        </form>

        @unless($invalid)
            @if($documents->isNotEmpty())
                <div>
                    @include('portal.document-rows')
                    @include('portal.document-selection')
                </div>
            @else
                <div class="border-t border-[#dce4ed] px-5 py-12 text-center">
                    <x-filament::icon icon="heroicon-o-document-magnifying-glass" class="mx-auto mb-3 size-9 text-[#58708a]"/>
                    @if($documents->total())
                        <h2 class="font-semibold">Esta página não tem mais certificados</h2>
                        <a class="mt-2 text-sm font-medium text-[#203B56] underline" href="{{ $documents->url(1) }}">Voltar à primeira página</a>
                    @elseif($active->isNotEmpty())
                        <h2 class="font-semibold">Nenhum certificado encontrado</h2>
                        <p class="mt-1 text-sm text-slate-600">Confira a busca ou altere os filtros.</p>
                        <a class="mt-2 text-sm font-medium text-[#203B56] underline" href="{{ $index }}">Limpar filtros</a>
                    @else
                        <h2 class="font-semibold">Nenhum certificado disponível no momento</h2>
                        <p class="mt-1 text-sm text-slate-600">Se esperava encontrar um certificado, entre em contato com a empresa emissora.</p>
                    @endif
                </div>
            @endif
            @if($documents->hasPages() && $documents->isNotEmpty())
                {{ $documents->onEachSide(1)->links('portal.document-pages') }}
            @endif
        @endunless
    </section>
    @if($documents->isNotEmpty())
        <p class="text-xs text-slate-600">A consulta ao portal não atesta a validade técnica dos certificados. Documentos de demonstração não têm validade técnica.</p>
    @endif
</main>
@endsection
