@use(App\Enums\IntegrationChannel)
@use(App\Services\Proposals\ProposalMessage)
@use(App\Services\Tenancy\TenantContext)
<x-filament-panels::page>
    @php abort_unless($this::canAccess(), 403); @endphp
    <x-filament::section>
        <x-slot name="heading">Envio de proposta</x-slot>
        <x-slot name="description">Os modelos são preenchidos para cada destinatário. Salvar alterações não envia mensagens.</x-slot>
        <div class="divide-y divide-gray-200">
            @foreach(IntegrationChannel::cases() as $channel)
                @php
                    $current = ProposalMessage::current($channel);
                    $arguments = ['channel' => $channel->value];
                @endphp
                <div class="flex flex-wrap items-center justify-between gap-4 py-5 text-sm" wire:key="template-{{ $channel->value }}-{{ $current['version'] }}">
                    <div class="space-y-1">
                        <p class="font-semibold">{{ $channel->label() }}</p>
                        <p class="text-gray-600">{{ $current['custom'] ? 'Personalizado' : 'Padrão' }} · Versão {{ $current['version'] }}
                            @if ($current['changed']) · Alterado em {{ $current['changed']->timezone(app(TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i') }} @endif
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        @if ($current['custom']) {{ ($this->restoreTemplateAction)($arguments) }} @endif
                        {{ ($this->editTemplateAction)($arguments) }}
                    </div>
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-panels::page>
