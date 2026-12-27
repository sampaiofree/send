<x-filament-panels::page>
    @if ($this->isDemonstrating())
        @include('filament.components.demonstration')
    @elseif ($setup = $this->companySetup())
        @include('filament.components.company-setup', ['setup' => $setup])
    @endif
    @include('filament.components.operation-overview', ['indicators' => $this->indicators()])
</x-filament-panels::page>
