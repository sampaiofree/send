<x-filament-panels::page>
    @if ($setup = $this->companySetup())
        @include('filament.components.company-setup', ['setup' => $setup])
    @endif
    @include('filament.components.operation-overview', [
        'indicators' => $this->indicators(),
        'canConvert' => \Illuminate\Support\Facades\Gate::allows(\App\Enums\PermissionKey::CustomerRequestsConvert->value)
            && \App\Filament\Resources\ProposalResource::canCreate(),
    ])
</x-filament-panels::page>
