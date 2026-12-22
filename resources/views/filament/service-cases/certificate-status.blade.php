@php
    use App\Enums\CertificateStatus;
    use App\Filament\Resources\CertificateResource;
    $item = $getRecord();
@endphp
<div class="grid gap-2 px-3 py-3 text-sm whitespace-normal wrap-anywhere">
    <div class="md:hidden">
        <strong>{{ $equipment ?: 'Sem equipamento' }}</strong>
        <p class="text-gray-500 dark:text-gray-400">{{ $item->service_snapshot['name'] }} · {{ $item->performed_on?->format('d/m/Y') }}</p>
    </div>
    @forelse($item->certificates as $certificate)
        @php
            $revision = $certificate->workingRevision;
            $published = $certificate->publishedRevision;
            $action = match (true) {
                $revision->status === 'draft' && Gate::allows('submit', $certificate) => 'Continuar',
                $revision->status === 'returned' && Gate::allows('reopen', $certificate) => 'Ver correções',
                $revision->status === 'awaiting_approval' && !$revision->checked_event_id && Gate::allows('review', $certificate) => 'Conferir',
                $revision->status === 'awaiting_approval' && $revision->checked_event_id && $item->can_approve => 'Avaliar para aprovação',
                $revision->status === 'approved' && Gate::allows('publish', $certificate) => 'Ver para publicação',
                default => 'Abrir',
            };
        @endphp
        <div class="flex flex-wrap items-center gap-2">
            <x-filament::badge :color="CertificateStatus::from($revision->status)->color()">{{ $revision->statusLabel() }}</x-filament::badge>
            @if($certificate->number) <span>{{ $certificate->number->display_number }}</span> @endif
            <x-filament::link :href="CertificateResource::getUrl('edit', ['record' => $certificate, 'origem' => 'certificados'])">{{ $action }}</x-filament::link>
            @if($published?->status === 'published')
                <x-filament::link :href="route('certificates.draft-preview', ['tenant' => filament()->getTenant()->slug, 'certificate' => $certificate->id, 'revision' => $published->revision_no])" target="_blank" rel="noopener">
                    {{ $published->is($revision) ? 'Visualizar PDF' : 'PDF vigente · rev. '.$published->revision_no }}
                </x-filament::link>
            @endif
        </div>
    @empty
        <x-filament::badge color="gray" class="w-fit">Não iniciado</x-filament::badge>
        @if($reason)<p class="text-warning-700 dark:text-warning-300">{{ $reason }}</p>@endif
    @endforelse
</div>
