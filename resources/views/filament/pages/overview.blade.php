<x-filament-panels::page>
    @include('filament.components.operation-overview', [
        'indicators' => $this->indicators(),
        'canConvert' => \Illuminate\Support\Facades\Gate::allows(\App\Enums\PermissionKey::CustomerRequestsConvert->value)
            && \App\Filament\Resources\ProposalResource::canCreate(),
    ])
</x-filament-panels::page>
