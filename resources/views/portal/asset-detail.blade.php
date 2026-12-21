@extends('portal.layout')
@section('title', 'Equipamento')
@section('content')
<main class="mx-auto max-w-6xl space-y-5 px-5 py-8 sm:px-8 sm:py-10">
    <a href="{{ route('portal.assets', ['tenant' => $company->slug]) }}" class="text-sm font-medium text-[#203B56] hover:underline">← Voltar aos equipamentos</a>
    <div><p class="text-sm text-slate-500">{{ $equipment->asset_type }} · {{ $equipment->internal_code }}</p><h1 class="mt-1 text-2xl font-semibold tracking-tight">{{ $equipment->name ?? $equipment->internal_code }}</h1></div>
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
        @foreach(['TAG' => $equipment->tag, 'Série' => $equipment->serial_number, 'Fabricante' => $equipment->manufacturer, 'Modelo' => $equipment->model, 'Unidade ou instalação' => $equipment->installation, 'Setor' => $equipment->sector, 'Localização' => $equipment->location_detail, 'Situação' => \App\Enums\AssetStatus::from($equipment->status)->getLabel()] as $label => $value)<div><dt class="text-slate-500">{{ $label }}</dt><dd class="mt-1 break-words font-medium">{{ $value ?? '—' }}</dd></div>@endforeach
    </dl></section>
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><h2 class="text-lg font-semibold">Próximas intervenções por serviço</h2>
        <div class="mt-4 flex flex-wrap gap-3">@forelse($interventions as $intervention)@include('portal.intervention-status', ['intervention' => $intervention])@empty<p class="text-sm text-slate-500">Nenhum prazo publicado para este equipamento.</p>@endforelse</div>
    </section>
    <h2 class="text-lg font-semibold">Documentos do equipamento</h2>
    @include('portal.document-rows')
</main>
@endsection
