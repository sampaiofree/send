<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">Notificações</x-slot>
        <div class="flex flex-wrap gap-3">
            <x-filament::button color="success" icon="heroicon-o-check-circle" wire:click="notification('success')">Sucesso</x-filament::button>
            <x-filament::button color="danger" icon="heroicon-o-x-circle" wire:click="notification('danger')">Erro</x-filament::button>
            <x-filament::button color="warning" icon="heroicon-o-exclamation-circle" wire:click="notification('warning')">Aviso</x-filament::button>
            <x-filament::button color="info" icon="heroicon-o-information-circle" wire:click="notification('info')">Informação</x-filament::button>
        </div>
    </x-filament::section>
    <x-filament::section>
        <x-slot name="heading">Confirmações</x-slot>
        <div class="flex flex-wrap gap-3">
            {{ $this->activateSampleAction }}
            {{ $this->removeSampleAction }}
        </div>
    </x-filament::section>
    <x-filament::section>
        <x-slot name="heading">Validação de campos</x-slot>
        <form novalidate wire:submit="validateSample" class="space-y-4">
            {{ $this->form }}
            <x-filament::button type="submit" wire:target="validateSample">Validar dados</x-filament::button>
        </form>
    </x-filament::section>
    <x-filament::section>
        <x-slot name="heading">Situações</x-slot>
        <div class="flex flex-wrap items-center gap-3">
            @foreach (\App\Filament\Pages\Preview\PreviewStatus::cases() as $status)
                <x-filament::badge :color="$status->getColor()">{{ $status->getLabel() }}</x-filament::badge>
            @endforeach
        </div>
    </x-filament::section>
    <div class="grid gap-5 lg:grid-cols-2">
        <x-filament::empty-state icon="heroicon-o-inbox" heading="Nenhuma amostra cadastrada" description="Adicione uma amostra para começar.">
            <x-slot name="footer">
                @if (\App\Filament\Pages\Preview\ComponentList::canAccess())
                    <x-filament::button tag="a" :href="\App\Filament\Pages\Preview\ComponentList::getUrl()" icon="heroicon-m-plus">Abrir listagem</x-filament::button>
                @endif
            </x-slot>
        </x-filament::empty-state>
        <x-filament::empty-state icon="heroicon-o-magnifying-glass" heading="Nenhum resultado encontrado" description="Altere a busca ou limpe os filtros e tente novamente." />
    </div>
    @if ($recovered)
        <x-filament::callout color="success" icon="heroicon-o-check-circle" heading="Carregamento concluído" description="A amostra voltou a ficar disponível." role="status">
            <x-slot name="controls">
                <x-filament::button color="gray" wire:click="showError">Simular erro</x-filament::button>
            </x-slot>
        </x-filament::callout>
    @else
        <x-filament::callout color="danger" icon="heroicon-o-exclamation-circle" heading="Não foi possível carregar" description="A amostra não pôde ser carregada. Tente novamente." role="alert">
            <x-slot name="controls">
                <x-filament::button color="gray" wire:click="retry" wire:target="retry">Tentar novamente</x-filament::button>
            </x-slot>
        </x-filament::callout>
    @endif
    <x-filament::callout color="warning" icon="heroicon-o-lock-closed" heading="Acesso indisponível" description="Exemplo de mensagem apresentada quando a permissão necessária não está disponível." />
</x-filament-panels::page>
