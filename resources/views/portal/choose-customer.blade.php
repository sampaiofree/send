@extends('portal.layout')
@section('title', 'Selecionar cliente')
@section('content')
<main class="mx-auto max-w-xl px-5 py-10 sm:py-14">
    <x-filament::icon icon="heroicon-o-building-office-2" class="mb-3 size-10 rounded-lg bg-slate-100 p-2 text-[#203B56]"/>
    <h1 class="text-2xl font-semibold tracking-tight">Selecione o cliente</h1>
    <p class="mt-2 text-sm text-slate-600">Escolha o cadastro que deseja consultar.</p>
    <div class="mt-6 space-y-3">
        @foreach($links as $choice)
            <form method="post" action="{{ route('portal.select-customer', ['tenant' => $company->slug]) }}" data-submit-label="Abrindo…">
                @csrf
                <input type="hidden" name="link" value="{{ $choice->id }}">
                <button type="submit" class="flex w-full items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4 text-left font-medium shadow-sm hover:border-[#203B56] focus-visible:outline-2 focus-visible:outline-[#203B56]">
                    <span class="break-words">{{ $choice->customer_name }}</span><x-filament::icon icon="heroicon-o-chevron-right" class="size-5 shrink-0 text-slate-500"/>
                </button>
            </form>
        @endforeach
    </div>
</main>
@endsection
