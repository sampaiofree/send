@php
    $tenant = filament()->getTenant()->slug;
@endphp
    <x-filament::section compact :heading="$active === 'enviar' ? 'Proposta emitida' : 'Proposta enviada'" icon="heroicon-o-document-text">
        <dl class="case-client-data grid grid-cols-2 gap-4 lg:grid-cols-5">
            <div><dt>Proposta</dt><dd>{{ $proposal->number->display_number }}</dd></div>
            <div><dt>Revisão</dt><dd>{{ $issued->displayNumber() }}</dd></div>
            <div><dt>Data de emissão</dt><dd>{{ $day($issued->issue_date) }}</dd></div>
            <div><dt>Válida até</dt><dd>{{ $day($issued->valid_until) }}</dd></div>
            <div class="col-span-full lg:col-span-1"><dt>Valor total</dt><dd class="text-base tabular-nums">{{ $money($issued->grand_total) }}</dd></div>
        </dl>
        @if($proposal->draftRevision || $case->commercial_changes)
            <p class="mt-4 rounded-lg bg-warning-50 p-3 text-sm text-warning-800 dark:bg-warning-500/10 dark:text-warning-200" role="status">
                Há alterações em elaboração. {{ $active === 'enviar' ? 'O envio se refere' : 'A resposta se refere' }} à revisão {{ $issued->displayNumber() }} emitida, no valor de {{ $money($issued->grand_total) }}.
            </p>
        @endif
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 pt-4 dark:border-white/10">
            <x-filament::badge :color="$issued->statusColor()">{{ $issued->statusLabel() }}</x-filament::badge>
            @if($issued->pdfFile)
                <div class="flex flex-wrap gap-3">
                    <x-filament::button tag="a" color="gray" size="sm" icon="heroicon-o-eye" target="_blank"
                        :href="route('proposals.document', ['tenant'=>$tenant, 'proposal'=>$proposal->id, 'revision'=>$issued->id])">Visualizar proposta</x-filament::button>
                    <x-filament::button tag="a" color="gray" size="sm" icon="heroicon-o-arrow-down-tray" download
                        :href="route('private-files.download', ['tenant'=>$tenant, 'identifier'=>$issued->pdfFile->identifier])">Baixar PDF</x-filament::button>
                </div>
            @endif
        </div>
    </x-filament::section>
