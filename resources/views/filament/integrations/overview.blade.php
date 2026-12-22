@use(App\Enums\IntegrationChannel)
@use(App\Services\Integrations\IntegrationConfiguration)
@use(App\Services\Tenancy\TenantContext)

<x-filament-panels::page>
    @php
        $records = $this->overview();
        $timezone = app(TenantContext::class)->tenant()->timezone;
    @endphp
    <x-filament::section icon="heroicon-o-signal" compact>
        <x-slot name="heading">Canais da empresa</x-slot>
        <x-slot name="description">Habilitar um canal permite testes manuais. Nenhuma mensagem automática será enviada.</x-slot>
        <div class="grid gap-4 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] md:gap-y-0 md:divide-y md:divide-gray-200 dark:md:divide-white/10">
            @foreach (IntegrationChannel::cases() as $channel)
                @php
                    $record = $records->get($channel->value);
                    $args = ['channel' => $channel->value, 'version' => $record?->version ?? 0];
                    $smtp = $channel === IntegrationChannel::Smtp;
                    $blocked = ! $smtp && ! IntegrationConfiguration::allowedHosts();
                    $color = match (true) {
                        ! $record?->enabled => 'gray',
                        (bool) $record->verified_at => 'success',
                        (bool) $record->last_error_code => 'danger',
                        default => 'warning',
                    };
                @endphp
                <section wire:key="integration-{{ $channel->value }}-{{ $args['version'] }}"
                    class="grid min-w-0 items-center gap-4 rounded-xl border border-gray-200 p-4 text-sm md:col-span-full md:grid-cols-subgrid md:rounded-none md:border-x-0 md:border-t-0 md:px-0 md:py-6 md:first:pt-0 md:last:border-b-0 md:last:pb-0 dark:border-white/10">
                    <div class="flex min-w-0 gap-3">
                        <div class="shrink-0 self-start rounded-lg bg-primary-50 p-2 text-primary-600 dark:bg-primary-800 dark:text-primary-300">
                            <x-filament::icon :icon="$smtp ? 'heroicon-o-envelope' : 'heroicon-o-chat-bubble-left-right'" class="size-5" />
                        </div>
                        <div class="min-w-0 space-y-1">
                            <h2 class="font-semibold text-gray-950 dark:text-white">{{ $channel->label() }}</h2>
                            <p class="text-gray-600 break-all dark:text-gray-300">
                                @if ($smtp)
                                    {{ $record ? ($record->settings()['from_address'] ?? 'Revise a configuração') : 'Remetente ausente' }}
                                @else
                                    {{ $record ? 'Webhook cadastrado' : 'Webhook ausente' }}
                                @endif
                            </p>
                            @unless ($smtp)
                                {{ $this->sampleAction }}
                            @endunless
                        </div>
                    </div>
                    <div class="space-y-2">
                        <x-filament::badge :color="$color" class="w-fit">{{ $record?->statusLabel() ?? 'Não configurado' }}</x-filament::badge>
                        <p class="text-xs text-gray-600 dark:text-gray-300">{{ $record?->last_test_at ? 'Último teste em '.$record->last_test_at->timezone($timezone)->format('d/m/Y \à\s H:i:s') : 'Sem teste registrado' }}</p>
                        @if ($record?->last_error_code)
                            <details>
                                <summary class="cursor-pointer font-medium text-primary-600 dark:text-primary-300">Ver orientação</summary>
                                <p class="mt-1">{{ $record->last_error_code->guidance() }}</p>
                            </details>
                        @endif
                    </div>
                    <div class="flex flex-wrap items-center gap-2 md:justify-end">
                        @if ($record?->enabled && ! $blocked)
                            {{ ($this->testAction)($args)->label($record->last_test_at ? 'Testar novamente' : 'Testar') }}
                        @elseif ($record && ! $blocked)
                            {{ ($this->enableAction)($args) }}
                        @endif
                        @unless ($blocked)
                            {{ ($this->configureAction)($args) }}
                        @endunless
                        @if ($record?->enabled)
                            <x-filament::dropdown placement="bottom-end">
                                <x-slot name="trigger">
                                    <x-filament::icon-button icon="heroicon-m-ellipsis-vertical" color="gray" label="Ações de {{ $channel->label() }}" />
                                </x-slot>
                                <x-filament::dropdown.list>
                                    {{ ($this->disableAction)($args) }}
                                </x-filament::dropdown.list>
                            </x-filament::dropdown>
                        @endif
                    </div>
                    @if ($blocked)
                        <p class="text-sm text-amber-800 md:col-span-3 dark:text-amber-200">Solicite a configuração do domínio do Chait na aplicação para cadastrar, habilitar ou testar o webhook.</p>
                    @endif
                </section>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-panels::page>
