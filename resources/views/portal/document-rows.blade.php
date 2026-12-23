<section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" aria-label="Documentos disponíveis">
    @if($documents->isEmpty())
        <div class="px-6 py-12 text-center">
            <x-filament::icon icon="heroicon-o-document-text" class="mx-auto size-10 text-slate-400"/>
            <h2 class="mt-3 font-semibold">Nenhum documento encontrado</h2>
            <p class="mt-1 text-sm text-slate-600">Confira os filtros ou consulte novamente após a publicação pela empresa emissora.</p>
        </div>
    @else
        <div class="hidden gap-4 border-b border-slate-200 bg-slate-50 px-5 py-3 text-xs font-medium text-slate-600 lg:grid lg:grid-cols-[minmax(0,1.2fr)_minmax(0,1.4fr)_minmax(0,1.2fr)_minmax(0,0.9fr)_8rem]">
            <span>Documento / OS</span><span>Equipamento / Unidade</span><span>Serviço</span><span>Emissão / Próxima intervenção</span><span class="text-center">Arquivo</span>
        </div>
        @foreach($documents as $document)
            <article class="grid items-start gap-3 border-b border-slate-200 px-5 py-5 last:border-b-0 sm:grid-cols-2 lg:grid-cols-[minmax(0,1.2fr)_minmax(0,1.4fr)_minmax(0,1.2fr)_minmax(0,0.9fr)_8rem] lg:gap-4">
                <div class="min-w-0">@if(($batchSelection ?? false) && $document->status === 'published')<input type="checkbox" form="batch-form" name="revisions[]" value="{{ $document->id }}" aria-label="Selecionar {{ $document->number }}" class="mr-2 rounded border-slate-300">@endif<a href="{{ route('portal.certificate-detail', ['tenant' => $company->slug, 'revision' => $document->id]) }}" class="break-words font-semibold text-[#203B56] underline-offset-2 hover:underline">{{ $document->number }}</a>
                    <p class="mt-1 text-xs text-slate-500">{{ $document->document_kind === 'report' ? 'Laudo' : 'Certificado' }} · Rev. {{ str_pad((string) $document->revision_no, 2, '0', STR_PAD_LEFT) }}</p>
                    <p class="mt-1 text-xs text-slate-500">{{ str_starts_with((string) $document->work_order_number, 'OS') ? $document->work_order_number : 'OS '.$document->work_order_number }}</p>
                    @include('portal.document-status', ['status' => $document->status])
                </div>
                <div class="min-w-0 text-sm">
                    @if($document->asset_id)<a href="{{ route('portal.asset-detail', ['tenant' => $company->slug, 'asset' => (int) $document->asset_id]) }}" class="break-words font-medium text-[#203B56] hover:underline">{{ implode(' · ', array_filter([$document->asset_code, $document->asset_name], fn ($value) => filled($value))) }}</a>@else<p class="text-slate-500">Sem equipamento</p>@endif
                    @if(filled($document->tag) || filled($document->serial_number))<p class="mt-1 break-words text-xs text-slate-500">@if(filled($document->tag)) TAG {{ $document->tag }} @endif @if(filled($document->serial_number)) Série {{ $document->serial_number }} @endif</p>@endif
                    @if($document->installation)<p class="mt-1 break-words text-xs text-slate-600">{{ $document->installation }}</p>@endif
                </div>
                <p class="break-words text-sm text-slate-700"><span class="block text-xs text-slate-600 lg:hidden">Serviço</span>{{ $document->service_name }}</p>
                <div class="text-sm text-slate-600"><p><span class="lg:hidden">Emissão </span>{{ \Illuminate\Support\Carbon::parse($document->issue_date)->format('d/m/Y') }}</p><p class="mt-1 text-xs">Próxima intervenção</p><p class="font-medium">{{ $document->next_due_date ? \Illuminate\Support\Carbon::parse($document->next_due_date)->format('d/m/Y') : 'Não definida' }}</p></div>
                @if($document->status === 'published')
                    <a href="{{ route('portal.download', ['tenant' => $company->slug, 'revision' => $document->id]) }}" aria-label="Baixar PDF {{ $document->number }}" class="inline-flex items-center justify-center gap-2 rounded-lg border border-slate-200 px-3 py-2.5 text-sm font-medium text-[#203B56] hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#203B56]"><x-filament::icon icon="heroicon-o-arrow-down-tray" class="size-4"/> Baixar PDF</a>
                @else
                    <span class="text-xs text-slate-500 lg:text-center">Histórico</span>
                @endif
            </article>
        @endforeach
        @if(method_exists($documents, 'hasPages') && $documents->hasPages())<div class="border-t border-slate-200 px-5 py-4">{{ $documents->links() }}</div>@endif
    @endif
</section>
