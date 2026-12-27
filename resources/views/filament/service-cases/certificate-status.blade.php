@php
    use App\Enums\CertificateStatus;
    use App\Filament\Support\CertificateNavigation;
@endphp
<div class="grid gap-3 py-2 text-sm whitespace-normal wrap-anywhere sm:px-3 sm:py-3">
    @forelse($documents as $document)
        @php($revision = $document['revision'])
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="grid gap-1">
                <span class="font-medium">{{ $document['title'] }} · Rev. {{ sprintf('%02d', $revision->revision_no) }}</span>
                <div class="flex flex-wrap items-center gap-2">
                    <x-filament::badge :color="CertificateStatus::from($revision->status)->color()">{{ $revision->statusLabel() }}</x-filament::badge>
                    @if(in_array($revision->status, ['draft', 'returned'], true))
                        <span class="text-gray-500 dark:text-gray-400">{{ $revision->drafter?->user?->name ?? 'Sem responsável' }}</span>
                    @endif
                    @if($getRecord()->technicalCorrectionReason())
                        <x-filament::badge color="warning">Aguardando correção técnica</x-filament::badge>
                    @endif
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <x-filament::button tag="a" size="sm" :href="$document['editor']" :icon="$document['icon']">
                    {{ $document['label'] }}
                </x-filament::button>
                @if($document['preview'])
                    <x-filament::button tag="a" size="sm" color="gray" icon="heroicon-o-document-text" :href="$document['preview']">
                        {{ CertificateNavigation::previewLabel($revision) }}
                    </x-filament::button>
                @endif
                @if($document['published'])
                    <x-filament::button tag="a" size="sm" color="gray" icon="heroicon-o-document-check" :href="$document['published']">
                        PDF vigente · rev. {{ sprintf('%02d', $document['publishedNo']) }}
                    </x-filament::button>
                @endif
            </div>
        </div>
    @empty
        <x-filament::badge color="gray" class="w-fit">A elaborar</x-filament::badge>
        @if($reason)<p class="text-warning-700 dark:text-warning-300">{{ $reason }}</p>@endif
    @endforelse
</div>
