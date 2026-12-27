@use(App\Enums\DeliveryStatus)
@use(App\Enums\IntegrationChannel)
@php
    $history = $this->history();
    $canSend = $this->canSend();
    $timezone = app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone;
    $inline = $inline ?? false;
    $filterCount = count(array_filter($this->historyFilters, filled(...)));
@endphp
<x-filament::section :compact="$inline" :icon="$inline ? 'heroicon-o-clock' : null" :data-delivery-history="$inline">
    <x-slot name="heading">Histórico de envios</x-slot>
    @if($inline)
        <x-slot name="afterHeader">
            <x-filament::button color="gray" icon="heroicon-o-funnel" size="sm" data-delivery-filters-toggle :badge="$filterCount ?: null"
                aria-controls="delivery-history-filters" x-bind:aria-expanded="showDeliveryFilters.toString()"
                x-on:click="showDeliveryFilters = !showDeliveryFilters">
                Filtros
            </x-filament::button>
        </x-slot>
    @else
        <x-slot name="description">O aceite pelo SMTP ou o processamento pelo Chait não confirmam a entrega ao cliente.</x-slot>
    @endif
    <div class="space-y-4 text-sm" @if(!$this->mountedActions && $history->contains(fn($d)=>in_array($d->status,[DeliveryStatus::Pending,DeliveryStatus::Processing]))) wire:poll.5s @endif>
        @if($inline)
            <p class="delivery-history-note"><x-filament::icon icon="heroicon-o-information-circle" />O aceite pelo SMTP ou o processamento pelo Chait não confirmam a entrega ao cliente.</p>
        @endif
        <div class="grid gap-3 sm:grid-cols-3" @if($inline) id="delivery-history-filters" x-show="showDeliveryFilters" x-cloak @endif>
            @foreach(['revision'=>['Revisão',$revisions->mapWithKeys(fn($r)=>[$r->id=>$r->displayNumber()])], 'channel'=>['Canal',collect(IntegrationChannel::cases())->mapWithKeys(fn($c)=>[$c->value=>$c->label()])], 'status'=>['Situação',collect(DeliveryStatus::cases())->mapWithKeys(fn($s)=>[$s->value=>$s->label()])]] as $key=>[$label,$options])
                <label>{{ $label }}
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="historyFilters.{{ $key }}">
                            <option value="">Sem filtro</option>
                            @foreach($options as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
            @endforeach
        </div>
        <div class="delivery-history-list divide-y divide-gray-200 dark:divide-white/10">
            @forelse($history as $delivery)
                @php
                    $batch = $delivery->batch;
                    $p = $delivery->payload;
                    $canRetry = $canSend && !in_array($delivery->status, [DeliveryStatus::Pending, DeliveryStatus::Processing]);
                @endphp
                @if ($loop->first || $batch->id !== $lastBatch)
                    <div wire:key="batch-{{ $batch->id }}" class="delivery-batch flex flex-wrap gap-2 bg-gray-50 p-3 text-xs font-medium dark:bg-white/5">
                        @if($inline)
                            <strong>Lote #{{ $batch->id }}</strong>
                            <span>{{ $batch->created_at->timezone($timezone)->format('d/m/Y H:i') }} · Rev. {{ $batch->document->revision->displayNumber() }}</span>
                            <span>{{ $batch->operator->user->name }}</span>
                        @else
                            Lote #{{ $batch->id }}
                        @endif
                        @foreach($batch->deliveries->countBy(fn($item)=>$item->status->label()) as $label=>$count)
                            <span class="delivery-batch-count">{{ $inline ? '' : '· ' }}{{ $label }} ({{ $count }})</span>
                        @endforeach
                    </div>
                @endif
                @php $lastBatch = $batch->id; @endphp
                <div wire:key="delivery-{{ $delivery->id }}" @class(['delivery-row' => $inline, 'grid min-w-0 items-center gap-3 py-4 lg:grid-cols-[1fr_1.4fr_auto_auto]' => !$inline])>
                    @if($inline)
                        <div class="delivery-recipient">
                            @if(filled($p['name']))<strong>{{ $p['name'] }}</strong>@endif
                            <span>{{ $p['kind']==='cc'?'CC · ':'' }}{{ $p['address'] }}</span>
                        </div>
                        <div class="delivery-medium">
                            <x-filament::icon :icon="$delivery->channel === IntegrationChannel::Smtp ? 'heroicon-o-envelope' : 'heroicon-o-chat-bubble-left-right'" />
                            {{ $delivery->channel->label() }}
                        </div>
                    @else
                        <div>{{ $batch->created_at->timezone($timezone)->format('d/m/Y H:i') }} · Rev. {{ $batch->document->revision->displayNumber() }}<p class="text-gray-500 dark:text-gray-400">{{ $batch->operator->user->name }}</p></div>
                        <div class="min-w-0 break-words">{{ $delivery->channel->label() }} · {{ $p['name'] }}<p class="text-gray-500 dark:text-gray-400">{{ $p['kind']==='cc'?'CC · ':'' }}{{ $p['address'] }}</p></div>
                    @endif
                    <x-filament::badge class="w-fit" :color="$delivery->status->color()">{{ $delivery->status->label() }}</x-filament::badge>
                    @if($inline)
                        <x-filament::dropdown placement="bottom-end" shift class="delivery-menu" wire:key="delivery-menu-{{ $delivery->id }}">
                            <x-slot name="trigger">
                                <x-filament::icon-button data-delivery-actions icon="heroicon-m-ellipsis-vertical" color="gray"
                                    :label="'Ações do envio para '.$p['address'].' no lote #'.$batch->id" />
                            </x-slot>
                            <x-filament::dropdown.list>
                                <x-filament::dropdown.list.item icon="heroicon-o-eye"
                                    wire:click="mountAction('deliveryDetails', { id: {{ $delivery->id }} })">Detalhes</x-filament::dropdown.list.item>
                                @if($canRetry)
                                    <x-filament::dropdown.list.item tag="a" icon="heroicon-o-arrow-path"
                                        :href="$this->deliveryUrl($delivery->id)">Reenviar</x-filament::dropdown.list.item>
                                @endif
                            </x-filament::dropdown.list>
                        </x-filament::dropdown>
                    @else
                        <div class="flex flex-wrap gap-3">
                            {{ ($this->deliveryDetailsAction)(['id'=>$delivery->id]) }}
                            @if($canRetry)
                                <x-filament::link wire:click="mountAction('sendProposal', { previous: {{ $delivery->id }} })" tag="button">Reenviar</x-filament::link>
                            @endif
                        </div>
                    @endif
                </div>
            @empty
                @if($inline)
                    <div class="delivery-empty" role="status">
                        <x-filament::icon icon="heroicon-o-inbox" />
                        <p>{{ $filterCount ? 'Nenhum envio encontrado com estes filtros.' : 'Nenhum envio encontrado.' }}</p>
                    </div>
                @else
                    <p class="py-3 text-gray-600 dark:text-gray-300">Nenhum envio encontrado.</p>
                @endif
            @endforelse
        </div>
        @if($history->hasPages()) {{ $history->links() }} @endif
    </div>
</x-filament::section>
