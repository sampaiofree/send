<ul class="space-y-3" role="list">
    @foreach ($matches as $match)
        @php
            $item = $match['record'];
            $asset = $item instanceof \App\Models\Asset;
            $action = match ($item::class) {
                \App\Models\Asset::class => 'Usar este equipamento',
                \App\Models\AssetType::class => 'Usar este tipo',
                \App\Models\Service::class => 'Usar este serviço',
                \App\Models\ServiceCategory::class => 'Usar esta categoria',
            };
        @endphp
        <li wire:key="catalog-match-{{ $item->getTable() }}-{{ $item->id }}" class="break-words">
            <div class="font-semibold">
                @if ($asset)
                    <a class="underline" target="_blank" rel="noopener" href="{{ \App\Filament\Resources\AssetResource::getUrl('view', ['record' => $item]) }}">{{ $item->internal_code }} · {{ $item->name ?: $item->assetType->name }}</a>
                    @if ($item->status !== \App\Enums\AssetStatus::Active) · {{ $item->status->getLabel() }} @endif
                    @unless ($item->assetType->active) · Tipo inativo @endunless
                @else
                    {{ $item->name }} @unless ($item->active) · {{ $item instanceof \App\Models\ServiceCategory ? 'Inativa' : 'Inativo' }} @endunless
                @endif
            </div>
            @if ($asset)
                <div>TAG {{ $item->tag ?: '—' }} · Série {{ $item->serial_number ?: '—' }}</div>
                <div>{{ implode(' · ', array_filter([$item->manufacturer, $item->model])) }}</div>
            @elseif ($item instanceof \App\Models\Service)
                <div>{{ $item->category->name }} · {{ $item->execution_modes->getLabel() }} · {{ Str::limit($item->assetTypeLinks->pluck('assetType.name')->join(', ') ?: $item->equipmentCompatibility()->getLabel(), 100) }}</div>
            @elseif ($item->description)
                <div>{{ Str::limit($item->description, 120) }}</div>
            @endif
            @if ($match['reuse'])
                <x-filament::link tag="button" type="button" wire:click="mountAction('reuseRegistration', { id: {{ $item->id }} })" wire:loading.attr="disabled">
                    {{ $action }}
                </x-filament::link>
            @endif
        </li>
    @endforeach
</ul>
