@use(App\Enums\IntegrationChannel)
@use(App\Services\Proposals\ProposalMessage)
@use(App\Services\Tenancy\TenantContext)

<x-filament::section icon="heroicon-o-chat-bubble-left-right" compact>
    <x-slot name="heading">Envio de proposta</x-slot>
    <x-slot name="description">Edite o texto de cada canal e confira a prévia com dados fictícios. Salvar não envia mensagens.</x-slot>
    <div class="divide-y divide-gray-200 dark:divide-white/10">
        @foreach(IntegrationChannel::cases() as $channel)
            @php
                $current = ProposalMessage::current($channel);
                $arguments = ['channel' => $channel->value];
            @endphp
            <div class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-3 py-5 text-sm first:pt-0 last:pb-0" wire:key="template-{{ $channel->value }}-{{ $current['version'] }}">
                <div class="flex min-w-0 items-start gap-3">
                    <div class="shrink-0 rounded-lg bg-primary-50 p-2 text-primary-600 dark:bg-primary-800 dark:text-primary-300">
                        <x-filament::icon :icon="$channel === IntegrationChannel::Smtp ? 'heroicon-o-envelope' : 'heroicon-o-chat-bubble-left-right'" class="size-5" />
                    </div>
                    <div class="space-y-1">
                        <h2 class="font-semibold">{{ $channel->label() }}</h2>
                        <div class="flex flex-wrap items-center gap-2 text-xs text-gray-600 dark:text-gray-300">
                            <x-filament::badge :color="$current['custom'] ? 'primary' : 'gray'">{{ $current['custom'] ? 'Personalizado' : 'Padrão' }}</x-filament::badge>
                            <span>Versão {{ $current['version'] }}</span>
                            @if ($current['changed'])
                                <span>Alterado em {{ $current['changed']->timezone(app(TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i') }}</span>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    {{ ($this->editTemplateAction)($arguments) }}
                    @if ($current['custom'])
                        <x-filament::dropdown placement="bottom-end">
                            <x-slot name="trigger">
                                <x-filament::icon-button icon="heroicon-m-ellipsis-vertical" color="gray" label="Ações de {{ $channel->label() }}" />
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
