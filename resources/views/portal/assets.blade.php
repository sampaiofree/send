@extends('portal.layout')
@section('title', 'Equipamentos')
@section('content')
<main class="mx-auto max-w-6xl space-y-5 px-4 py-6 sm:px-8">
    <div><h1 class="mt-1 text-2xl font-semibold tracking-tight sm:text-3xl">Equipamentos</h1></div>
    <form method="get" action="{{ route('portal.assets', ['tenant' => $company->slug]) }}" class="send-filters rounded-xl border border-slate-200 bg-white p-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <label class="grow text-sm font-medium">Buscar equipamento
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Nome, TAG ou código" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
            </label>
            <button class="rounded-lg bg-[#203B56] px-5 py-2.5 text-sm font-medium text-white">Buscar</button>
            <a href="{{ route('portal.assets', ['tenant' => $company->slug]) }}" class="rounded-lg border border-slate-200 px-4 py-2.5 text-center text-sm text-slate-600">Limpar</a>
        </div>
        <details class="mt-3 border-t border-slate-200 pt-2" @if($errors->any() || collect($filters)->only(['tag', 'serial', 'location'])->contains(fn ($value) => filled($value))) open @endif>
            <summary class="cursor-pointer text-sm font-medium text-[#203B56]">TAG, número de série e unidade</summary>
            <div class="mt-3 grid gap-3 sm:grid-cols-3">
                @foreach(['tag' => 'TAG', 'serial' => 'Número de série', 'location' => 'Unidade ou endereço'] as $key => $label)
                    <label class="text-sm font-medium">{{ $label }}<input name="{{ $key }}" value="{{ $filters[$key] ?? '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                @endforeach
            </div>
        </details>
        <details class="mt-3 border-t border-slate-200 pt-2" @if($errors->any() || \App\Services\Interventions\DueDateFilter::active($filters)) open @endif>
            <summary class="cursor-pointer text-sm font-medium text-[#203B56]">Próximas intervenções por serviço</summary>
            <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <label class="text-sm font-medium">Serviço<input name="service" value="{{ $filters['service'] ?? '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                <label class="text-sm font-medium">Situação<select name="due_state" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="">Todas</option>@foreach(\App\Services\Interventions\DueDateFilter::STATES as $key => $label)<option value="{{ $key }}" @selected(($filters['due_state'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
                <label class="text-sm font-medium">A partir de<input type="date" name="due_from" value="{{ $filters['due_from'] ?? '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                <label class="text-sm font-medium">Até<input type="date" name="due_to" value="{{ $filters['due_to'] ?? '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
            </div>
        </details>
        @if($errors->any())<p role="alert" class="mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</p>@endif
    </form>
    <section class="divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        @forelse($equipment as $asset)
            <article class="grid gap-3 px-5 py-5 sm:grid-cols-2 lg:grid-cols-[1.5fr_1fr_1fr_6rem]">
                <div><a href="{{ route('portal.asset-detail', ['tenant' => $company->slug, 'asset' => $asset->id]) }}" class="break-words font-semibold text-[#203B56] hover:underline">{{ $asset->internal_code }} @if(filled($asset->name)) · {{ $asset->name }} @endif</a><p class="mt-1 text-xs text-slate-500">{{ $asset->asset_type }}</p></div>
                <div class="text-sm"><p class="text-slate-500">TAG / Série</p><p class="break-words font-medium">{{ $asset->tag ?? '—' }} / {{ $asset->serial_number ?? '—' }}</p></div>
                <div class="text-sm"><p class="text-slate-500">Unidade</p><p class="break-words font-medium">{{ $asset->installation ?? '—' }}</p>@if($asset->sector)<p class="text-xs text-slate-500">{{ $asset->sector }}</p>@endif</div>
                <p @class(['w-fit self-start rounded-md px-2 py-1 text-sm font-medium', 'bg-emerald-50 text-emerald-800' => $asset->status === 'active', 'bg-slate-100 text-slate-700' => $asset->status !== 'active'])>{{ \App\Enums\AssetStatus::from($asset->status)->getLabel() }}</p>
                @if($interventions->has($asset->id))<div class="sm:col-span-2 lg:col-span-4 flex flex-wrap gap-2 border-t border-slate-100 pt-3">@foreach($interventions->get($asset->id) as $intervention)@include('portal.intervention-status', ['intervention' => $intervention])@endforeach</div>@endif
            </article>
        @empty<div class="px-5 py-12 text-center text-sm text-slate-600">Nenhum equipamento encontrado. Confira os filtros ou tente buscar pelo código.</div>@endforelse
        @if($equipment->hasPages())<div class="px-5 py-4">{{ $equipment->links() }}</div>@endif
    </section>
</main>
@endsection
