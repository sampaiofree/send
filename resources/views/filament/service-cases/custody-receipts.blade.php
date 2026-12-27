@php
    use App\Filament\Resources\ServiceCaseResource;

    $listUrl = ServiceCaseResource::itemsUrl($case, 'recebimento', ['custodia' => 'recibos']);
    $selectedCount = count($this->entryIds) - count($this->data['excluded']);
@endphp
<div>
    @if($this->issuing)
        <form wire:submit="issue">
            <x-filament::section heading="Emitir recibo de entrega">
                <x-slot name="afterHeader">
                    <div class="flex flex-wrap justify-end gap-2">
                        <x-filament::button tag="a" :href="$listUrl" color="gray">Cancelar</x-filament::button>
                        <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="issue,toggleEntry" :disabled="$selectedCount === 0">
                            Emitir recibo
                        </x-filament::button>
                    </div>
                </x-slot>

                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <label for="receipt-equipment-search" class="text-sm font-medium">Buscar equipamento</label>
                        <x-filament::input.wrapper class="mt-1">
                            <x-filament::input id="receipt-equipment-search" type="search" wire:model.live.debounce.350ms="search" maxlength="100" />
                        </x-filament::input.wrapper>
                    </div>
                    <p class="text-sm font-medium" role="status">{{ $selectedCount }} {{ $selectedCount === 1 ? 'entrada selecionada' : 'entradas selecionadas' }}</p>
                </div>
                @error('selection')
                    <p role="alert" class="mt-3 text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                @enderror

                <ul class="my-4 divide-y divide-gray-200 dark:divide-white/10">
                    @forelse($entries as $entry)
                        @php($equipment = $entry->asset_snapshot)
                        <li class="py-2" wire:key="receipt-entry-{{ $entry->id }}">
                            <label class="flex items-start gap-3 text-sm">
                                <x-filament::input.checkbox wire:click="toggleEntry({{ $entry->id }})" wire:loading.attr="disabled" :checked="!in_array($entry->id, $this->data['excluded'], true)" />
                                <span class="min-w-0 wrap-anywhere">
                                    <strong>{{ implode(' · ', array_filter([$equipment['internal_code'] ?? null, $equipment['name'] ?? null])) }}</strong>
                                    <span class="block text-gray-600 dark:text-gray-300">
                                        {{ implode(' · ', array_filter([
                                            filled($equipment['tag'] ?? null) ? 'TAG '.$equipment['tag'] : null,
                                            filled($equipment['serial_number'] ?? null) ? 'Série '.$equipment['serial_number'] : null,
                                            $entry->occurred_at->setTimezone($zone)->format('d/m/Y H:i:s'),
                                        ])) }}
                                    </span>
                                </span>
                            </label>
                        </li>
                    @empty
                        <li class="py-3 text-sm text-gray-600 dark:text-gray-300">Nenhum recebimento encontrado.</li>
                    @endforelse
                </ul>
                @if($entries->hasPages())
                    <x-filament::pagination :paginator="$entries" />
                @endif
            </x-filament::section>
        </form>
        @include('filament.components.discard-changes')
    @else
        <x-filament::section heading="Recibos de entrega">
            @if($hasPendingEntries)
                <x-slot name="afterHeader">
                    <x-filament::button tag="a" icon="heroicon-o-plus" :href="ServiceCaseResource::itemsUrl($case, 'recebimento', ['custodia' => 'emitir'])">Emitir recibo</x-filament::button>
                </x-slot>
            @endif

            <ul class="divide-y divide-gray-200 dark:divide-white/10">
                @forelse($receipts as $receipt)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0" wire:key="receipt-{{ $receipt->id }}">
                        <div class="text-sm">
                            <strong>{{ $receipt->issued_at?->setTimezone($receipt->issue_timezone)->format('d/m/Y H:i:s') ?? 'PDF pendente' }}</strong>
                            <p class="text-gray-600 dark:text-gray-300">{{ $receipt->equipment_count }} {{ $receipt->equipment_count === 1 ? 'equipamento' : 'equipamentos' }}</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                            @if($receipt->file)
                                @php($fileRoute = ['tenant' => filament()->getTenant()->slug, 'identifier' => $receipt->file->identifier])
                                <x-filament::link icon="heroicon-o-eye" target="_blank" rel="noopener" :href="route('private-files.download', $fileRoute + ['visualizar' => 1])">Visualizar PDF</x-filament::link>
                                <x-filament::link icon="heroicon-o-arrow-down-tray" :href="route('private-files.download', $fileRoute)" download>Baixar PDF</x-filament::link>
                            @elseif($canIssue)
                                <x-filament::button color="gray" size="sm" wire:click="retry({{ $receipt->id }})" wire:loading.attr="disabled">Tentar novamente</x-filament::button>
                            @endif
                        </div>
                    </li>
                @empty
                    <li class="text-sm text-gray-600 dark:text-gray-300">Nenhum recibo de entrega emitido.</li>
                @endforelse
            </ul>
            @if($receipts->hasPages())
                <div class="mt-4"><x-filament::pagination :paginator="$receipts" /></div>
            @endif
        </x-filament::section>
    @endif
</div>
