<div class="space-y-4">
    <p>Acervo importado · {{ $record->publishedRevision?->customer_snapshot['legal_name'] }} · {{ $record->portal_available ? 'Disponível no portal' : 'Retido' }}</p>
    @if ($location = $record->publishedRevision?->customer_snapshot['location'] ?? null)
        <p>Unidade ou instalação · {{ $location['name'] }} ({{ $location['type_name'] }})</p>
    @endif
    @foreach ($revisions as $revision)
        <x-filament::section compact>
            <x-slot name="heading">Revisão {{ $revision->original_revision }} · {{ $revision->statusLabel() }}</x-slot>
            <p>Emissão em {{ $revision->issue_date->format('d/m/Y') }}</p>
            @if ($revision->archive_next_due_date)
                <p>Próxima calibração em {{ $revision->archive_next_due_date->format('d/m/Y') }}</p>
            @endif
            <p>Importado por {{ $revision->creator?->user?->name ?? 'Usuário indisponível' }} em {{ $revision->created_at->timezone(filament()->getTenant()->timezone)->format('d/m/Y H:i') }}</p>
            <div class="mt-2 flex flex-wrap gap-4">
                @if ($revision->finalPdf && auth()->user()->can('download', $revision->finalPdf))
                    <x-filament::link icon="heroicon-o-document-arrow-down" :href="route('private-files.download', ['tenant'=>filament()->getTenant()->slug,'identifier'=>$revision->finalPdf->identifier])">Baixar PDF original</x-filament::link>
                @endif
                @if ($revision->archiveQr)
                    <x-filament::link icon="heroicon-o-qr-code" download
                        :href="route('certificates.archive-qr', ['tenant' => filament()->getTenant()->slug, 'reservation' => $revision->archiveQr->id])"
                    >Baixar QR Code</x-filament::link>
                @endif
            </div>
        </x-filament::section>
    @endforeach
</div>
