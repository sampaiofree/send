<?php

namespace App\Filament\Resources\AssetTypeResource\Pages;

use App\Filament\Resources\AssetTypeResource;
use App\Filament\Support\AuthorizedListRecords;
use App\Models\AssetType;
use Filament\Actions\CreateAction;
use Illuminate\Support\Facades\Gate;

class ListAssetTypes extends AuthorizedListRecords
{
    protected static string $resource = AssetTypeResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', AssetType::class);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Novo tipo')];
    }
}
