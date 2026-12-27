@php
    use App\Filament\Resources\ServiceCaseResource;
    $detailsModal = 'order-item-details';
@endphp
<x-filament::section compact :heading="\App\Filament\Support\CaseItemsSection::TITLE" icon="heroicon-o-queue-list">
    <x-slot name="afterHeader">
        <x-filament::link :href="ServiceCaseResource::getUrl('view', ['record' => $caseId, 'aba' => 'itens'])" size="sm">Ver itens</x-filament::link>
    </x-slot>
    <div x-data="{ itemDetails: {} }">
        <ul class="divide-y divide-gray-200 text-sm dark:divide-white/10">
            @forelse($rows as $row)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2 first:pt-0 last:pb-0">
                    <div class="min-w-0 grow space-y-0.5">
                        <p class="font-medium wrap-anywhere">{{ $row['quantity'] }} × {{ implode(' · ', array_unique(array_filter([$row['tag'], $row['instrument'], $row['service']], filled(...)))) }}</p>
                        <p class="wrap-anywhere text-gray-600 dark:text-gray-300" data-item-place>{{ $row['placeLabel'] }}</p>
                    </div>
                    @include('filament.service-cases.item-details-trigger', [
                        'detailsNumber' => str_pad($loop->iteration, 2, '0', STR_PAD_LEFT),
                        'detailsGroups' => $row['detailGroups'],
                    ])
                </li>
            @empty
                <li>Nenhum item planejado.</li>
            @endforelse
        </ul>
        @if($count > 3)
            <p class="mt-3 text-sm text-gray-500">Exibindo 3 de {{ $count }} itens planejados.</p>
        @endif
        @if($rows)
            @include('filament.service-cases.item-details-dialog')
        @endif
    </div>
</x-filament::section>
