@extends('portal.layout')
@section('title', 'Documento')
@section('content')
<main class="mx-auto max-w-6xl space-y-5 px-5 py-8 sm:px-8 sm:py-10">
    <a href="{{ route('portal.certificates', ['tenant' => $company->slug]) }}" class="text-sm font-medium text-[#203B56] hover:underline">← Voltar aos certificados</a>
    <div class="flex flex-wrap items-start justify-between gap-4"><div><p class="text-sm text-slate-600">{{ $document->document_kind === 'report' ? 'Laudo' : 'Certificado' }} · Revisão {{ str_pad((string) $document->revision_no, 2, '0', STR_PAD_LEFT) }}</p><h1 class="mt-1 text-2xl font-semibold tracking-tight">{{ $document->number }}</h1>@include('portal.document-status', ['status' => $document->status])</div>
        @if($document->status === 'published')<a href="{{ route('portal.download', ['tenant' => $company->slug, 'revision' => $document->id]) }}" class="inline-flex items-center gap-2 rounded-lg bg-[#203B56] px-4 py-2.5 text-sm font-medium text-white"><x-filament::icon icon="heroicon-o-arrow-down-tray" class="size-4"/> Baixar PDF</a>@endif
    </div>
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
        @foreach(['Equipamento' => implode(' · ', array_filter([$document->asset_code, $document->asset_name], fn ($value) => filled($value))) ?: 'Sem equipamento', 'TAG' => $document->tag, 'Nº de série' => $document->serial_number, 'Unidade ou instalação' => $document->installation, 'Setor' => $document->sector, 'Localização' => $document->location_detail, 'Serviço' => $document->service_name, 'OS' => $document->work_order_number, 'Realização' => \Illuminate\Support\Carbon::parse($document->performed_on)->format('d/m/Y'), 'Emissão' => \Illuminate\Support\Carbon::parse($document->issue_date)->format('d/m/Y'), 'Próxima intervenção registrada' => $document->next_due_date ? \Illuminate\Support\Carbon::parse($document->next_due_date)->format('d/m/Y') : 'Não definida'] as $label => $value)
            <div><dt class="text-slate-500">{{ $label }}</dt><dd class="mt-1 break-words font-medium">{{ $value ?? '—' }}</dd></div>
        @endforeach
    </dl>@if($document->asset_id)<a href="{{ route('portal.asset-detail', ['tenant' => $company->slug, 'asset' => (int) $document->asset_id]) }}" class="mt-4 inline-block text-sm font-medium text-[#203B56] hover:underline">Consultar equipamento</a>@endif</section>
    <h2 class="text-lg font-semibold">Histórico de revisões</h2>
    @include('portal.document-rows', ['documents' => $history])
</main>
@endsection
