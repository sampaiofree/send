@use(App\Enums\DeliveryStatus)
@use(App\Enums\IntegrationChannel)
@php
    $history = $this->history();
    $canSend = $this->canSend();
    $timezone = app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone;
@endphp
<x-filament::section :compact="$inline ?? false" :icon="($inline ?? false) ? 'heroicon-o-clock' : null">
    <x-slot name="heading">Histórico de envios</x-slot>
    <x-slot name="description">O aceite pelo SMTP ou o processamento pelo Chait não confirmam a entrega ao cliente.</x-slot>
    <div class="space-y-4 text-sm" @if(!$this->mountedActions && $history->contains(fn($d)=>in_array($d->status,[DeliveryStatus::Pending,DeliveryStatus::Processing]))) wire:poll.5s @endif>
        <div class="grid gap-3 sm:grid-cols-3">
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
        <div class="divide-y divide-gray-200 dark:divide-white/10">
            @forelse($history as $delivery)
                @php $batch = $delivery->batch; $p = $delivery->payload; @endphp
                @if ($loop->first || $batch->id !== $lastBatch)
                    <div class="flex flex-wrap gap-2 bg-gray-50 p-3 text-xs font-medium dark:bg-white/5">
                        Lote #{{ $batch->id }}
                        @foreach($batch->deliveries->countBy(fn($item)=>$item->status->label()) as $label=>$count)
                            <span>· {{ $label }} ({{ $count }})</span>
                        @endforeach
                    </div>
                @endif
                @php $lastBatch = $batch->id; @endphp
                <div wire:key="delivery-{{ $delivery->id }}" class="grid min-w-0 items-center gap-3 py-4 lg:grid-cols-[1fr_1.4fr_auto_auto]">
                    <div>{{ $batch->created_at->timezone($timezone)->format('d/m/Y H:i') }} · Rev. {{ $batch->document->revision->displayNumber() }}<p class="text-gray-500 dark:text-gray-400">{{ $batch->operator->user->name }}</p></div>
                    <div class="min-w-0 break-words">{{ $delivery->channel->label() }} · {{ $p['name'] }}<p class="text-gray-500 dark:text-gray-400">{{ $p['kind']==='cc'?'CC · ':'' }}{{ $p['address'] }}</p></div>
                    <x-filament::badge class="w-fit" :color="$delivery->status->color()">{{ $delivery->status->label() }}</x-filament::badge>
                    <div class="flex flex-wrap gap-3">
                        {{ ($this->deliveryDetailsAction)(['id'=>$delivery->id]) }}
                        @if($canSend && !in_array($delivery->status,[DeliveryStatus::Pending,DeliveryStatus::Processing]))
                            @if($inline ?? false)
                                <x-filament::link :href="$this->deliveryUrl($delivery->id)">Reenviar</x-filament::link>
                            @else
                                <x-filament::link wire:click="mountAction('sendProposal', { previous: {{ $delivery->id }} })" tag="button">Reenviar</x-filament::link>
                            @endif
                        @endif
                    </div>
                </div>
            @empty
                <p class="py-3 text-gray-600 dark:text-gray-300">Nenhum envio encontrado.</p>
            @endforelse
        </div>
        @if($history->hasPages()) {{ $history->links() }} @endif
    </div>
</x-filament::section>
