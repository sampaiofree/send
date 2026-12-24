@use(App\Services\Integrations\CommunicationQueue)

@php $queue = CommunicationQueue::summary(); @endphp
<div @if (! $this->mountedActions) wire:poll.15s.visible @endif>
    <x-filament::section compact icon="heroicon-o-queue-list">
        <x-slot name="heading">Fila de envios</x-slot>
        <x-slot name="afterHeader">
            <x-filament::badge :color="$queue['color']" :icon="$queue['color'] === 'success' ? 'heroicon-m-check-circle' : 'heroicon-m-exclamation-triangle'">
                {{ $queue['label'] }}
            </x-filament::badge>
        </x-slot>
        <div class="space-y-3 text-sm" role="status">
            <p class="text-gray-600 dark:text-gray-300">{{ $queue['hint'] }}</p>
            <div class="flex flex-wrap gap-x-6 gap-y-2">
                <span><strong>{{ $queue['pending'] }}</strong> {{ $queue['pending'] === 1 ? 'pendente' : 'pendentes' }}</span>
                <span><strong>{{ $queue['processing'] }}</strong> em processamento</span>
            </div>
            @if ($queue['delayed'])
                <p class="font-medium text-amber-800 dark:text-amber-200">Há envios sem atualização há mais de dois minutos. Confira o histórico da proposta antes de reenviar.</p>
            @endif
        </div>
    </x-filament::section>
</div>
