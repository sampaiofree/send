@extends('portal.layout')
@section('title', 'Certificados')
@section('content')
<main class="mx-auto max-w-6xl space-y-5 px-4 py-6 sm:px-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="mt-1 text-2xl font-semibold tracking-tight sm:text-3xl">Certificados e laudos</h1></div>
        @if($hasOtherCustomers)
            <form action="{{ route('portal.switch-customer', ['tenant' => $company->slug]) }}" method="post">@csrf<button type="submit" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium hover:bg-slate-50">Trocar cliente</button></form>
        @endif
    </div>
    @php($history = ($filters['view'] ?? 'current') === 'history')
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('portal.certificates', ['tenant' => $company->slug]) }}" class="rounded-lg px-4 py-2 text-sm font-medium {{ !$history ? 'bg-[#203B56] text-white' : 'bg-white text-slate-600 border border-slate-200' }}" @if(!$history) aria-current="page" @endif>Vigentes</a>
        <a href="{{ route('portal.certificates', ['tenant' => $company->slug, 'view' => 'history']) }}" class="rounded-lg px-4 py-2 text-sm font-medium {{ $history ? 'bg-[#203B56] text-white' : 'bg-white text-slate-600 border border-slate-200' }}" @if($history) aria-current="page" @endif>Histórico</a>
    </div>
    <form method="get" action="{{ route('portal.certificates', ['tenant' => $company->slug]) }}" class="send-filters rounded-xl border border-slate-200 bg-white p-4">
        <input type="hidden" name="view" value="{{ $history ? 'history' : 'current' }}">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <label class="grow text-sm font-medium">Buscar documento ou equipamento<input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Número, TAG, série ou OS" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm"></label>
            <button class="rounded-lg bg-[#203B56] px-5 py-2.5 text-sm font-medium text-white">Buscar</button>
            <a href="{{ route('portal.certificates', ['tenant' => $company->slug, 'view' => $history ? 'history' : 'current']) }}" class="rounded-lg border border-slate-200 px-4 py-2.5 text-center text-sm text-slate-600 hover:bg-slate-50">Limpar</a>
        </div>
        <details class="mt-3 border-t border-slate-200 pt-2" @if($errors->any() || collect($filters)->except(['view', 'q'])->contains(fn ($value) => filled($value))) open @endif>
            <summary class="cursor-pointer text-sm font-medium text-[#203B56]">Mais filtros</summary>
            <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach(['tag' => 'TAG', 'serial' => 'Número de série', 'location' => 'Unidade ou endereço', 'os' => 'Ordem de serviço'] as $key => $label)
                    <label class="text-sm font-medium">{{ $label }}<input name="{{ $key }}" value="{{ $filters[$key] ?? '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                @endforeach
                <label class="text-sm font-medium">Situação do prazo registrado<select name="due_state" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="">Todos</option>@foreach(['overdue' => 'Vencido', 'due_today' => 'Vence hoje', 'upcoming' => 'A vencer', 'undefined' => 'Não definido'] as $key => $label)<option value="{{ $key }}" @selected(($filters['due_state'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
                <label class="text-sm font-medium">Próxima intervenção a partir de<input type="date" name="due_from" value="{{ $filters['due_from'] ?? '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                <label class="text-sm font-medium">Até<input type="date" name="due_to" value="{{ $filters['due_to'] ?? '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
            </div>
        </details>
        @if($errors->any())<p role="alert" class="mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</p>@endif
    </form>
    @if(!$history && $documents->isNotEmpty())
        <form id="batch-form" method="post" action="{{ route('portal.batch.prepare', ['tenant' => $company->slug]) }}" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-5 py-3" data-submit-label="Preparando ZIP…">
            @csrf
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" id="select-page" class="rounded border-slate-300"> Selecionar página atual</label>
            <div class="flex flex-wrap items-center gap-3"><span id="selected-count" class="text-sm text-slate-600" aria-live="polite">0 selecionados</span><button type="submit" disabled class="rounded-lg bg-[#203B56] px-4 py-2 text-sm font-medium text-white disabled:opacity-50">Preparar ZIP</button></div>
        </form>
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const form = document.getElementById('batch-form');
                const select = document.getElementById('select-page');
                const boxes = [...document.querySelectorAll('input[form="batch-form"]')];
                const update = () => {
                    const count = boxes.filter(box => box.checked).length;
                    document.getElementById('selected-count').textContent = `${count} selecionado${count === 1 ? '' : 's'}`;
                    select.checked = count === boxes.length;
                    select.indeterminate = count > 0 && count < boxes.length;
                    form.querySelector('button').disabled = count === 0;
                };
                boxes.forEach(box => box.addEventListener('change', update));
                select.addEventListener('change', () => { boxes.forEach(box => box.checked = select.checked); update(); });
                update();
            });
        </script>
    @endif
    @include('portal.document-rows', ['batchSelection' => !$history])
    <p class="text-xs text-slate-500">Ambiente de demonstração · Documentos fictícios sem validade técnica.</p>
</main>
@endsection
