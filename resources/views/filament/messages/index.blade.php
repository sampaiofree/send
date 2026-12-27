@use(App\Enums\MessageEvent)
@use(App\Services\Tenancy\TenantContext)

<x-filament::section icon="heroicon-o-chat-bubble-left-right" compact>
    <x-slot name="heading">Modelos de mensagens</x-slot>
    <x-slot name="description">O e-mail usa o logotipo e os dados da empresa. O WhatsApp usa apenas o texto da mensagem.</x-slot>
    <div class="@container divide-y divide-gray-200 dark:divide-white/10">
        @foreach(MessageEvent::cases() as $event)
            @php
                $current = $this->template($event);
                $arguments = ['event' => $event->value];
            @endphp
            <div class="grid grid-cols-1 items-center gap-3 py-5 text-sm first:pt-0 last:pb-0 @sm:grid-cols-[minmax(0,1fr)_auto]" wire:key="template-{{ $event->value }}-{{ $current['version'] }}">
                <div class="flex min-w-0 items-start gap-3">
                    <div class="shrink-0 rounded-lg bg-primary-50 p-2 text-primary-600 dark:bg-primary-800 dark:text-primary-300">
                        <x-filament::icon :icon="$event === MessageEvent::Proposal ? 'heroicon-o-document-text' : 'heroicon-o-document-check'" class="size-5" />
                    </div>
                    <div class="space-y-1">
                        <h2 class="font-semibold">{{ $event->label() }}</h2>
                        @if ($current['legacy'] !== null)
                            <p class="text-sm text-warning-700 dark:text-warning-300">Os textos anteriores são diferentes. Revise e salve para unificar.</p>
                        @endif
                        <div class="flex flex-wrap items-center gap-2 text-xs text-gray-600 dark:text-gray-300">
                            <x-filament::badge :color="$current['custom'] ? 'primary' : 'gray'">{{ $current['custom'] ? 'Personalizado' : 'Padrão' }}</x-filament::badge>
                            <span>Versão {{ $current['version'] }}</span>
                            @if ($current['changed'])
                                <span>Alterado em {{ $current['changed']->timezone(app(TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i') }}</span>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2" data-message-event="{{ $event->value }}">
                    {{ ($this->editTemplateAction)($arguments) }}
                    {{ ($this->previewTemplateAction)($arguments) }}
                    @if ($current['custom'])
                        <x-filament::dropdown placement="bottom-end">
                            <x-slot name="trigger">
                                <x-filament::icon-button icon="heroicon-m-ellipsis-vertical" color="gray" label="Ações de {{ $event->label() }}" />
                            </x-slot>
                            <x-filament::dropdown.list>
                                {{ ($this->restoreTemplateAction)($arguments) }}
                            </x-filament::dropdown.list>
                        </x-filament::dropdown>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</x-filament::section>
