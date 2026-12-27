@use(App\Filament\Pages\IntegrationSettings)
@use(App\Filament\Pages\MessageTemplates)

<x-filament-panels::page>
    @php
        abort_unless($this::canAccess(), 403);
        $integrations = $this instanceof IntegrationSettings;
    @endphp
    <x-filament::tabs label="Comunicações" class="flex-wrap">
        @if (IntegrationSettings::canAccess())
            <x-filament::tabs.item tag="a" :href="IntegrationSettings::getUrl()" :active="$integrations">
                Integrações
            </x-filament::tabs.item>
        @endif
        @if (MessageTemplates::canAccess())
            <x-filament::tabs.item tag="a" :href="MessageTemplates::getUrl()" :active="! $integrations">
                Modelos de mensagens
            </x-filament::tabs.item>
        @endif
    </x-filament::tabs>

    @if ($integrations)
        @include('filament.components.settings-callout', ['key' => 'communications'])
        @include('filament.integrations.overview')
        @include('filament.integrations.queue')
    @else
        @include('filament.messages.index')
    @endif

    @if ($this->managesCustomization())
        @php $allowed = $this->customizationAllowed(); @endphp
        <x-filament::section compact icon="heroicon-o-pencil-square">
            <x-slot name="heading">Edição antes do envio</x-slot>
            <div class="flex flex-wrap items-center justify-between gap-4 text-sm">
                <div class="space-y-2">
                    <x-filament::badge :color="$allowed ? 'success' : 'gray'" class="w-fit">
                        {{ $allowed ? 'Permitida' : 'Bloqueada' }}
                    </x-filament::badge>
                    <p class="text-gray-600 dark:text-gray-300">
                        {{ $allowed ? 'A equipe pode ajustar o texto de cada proposta antes de enviar. O modelo da empresa fica preservado.' : 'A equipe só pode enviar propostas com o texto dos modelos da empresa.' }}
                    </p>
                </div>
                {{ $this->customizationAction }}
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
