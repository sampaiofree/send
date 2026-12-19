<?php

namespace App\Filament\Resources\AssetResource\Pages;

use App\Filament\Resources\AssetResource;
use App\Filament\Support\AuthorizedListRecords;
use Filament\Actions\CreateAction;

class ListAssets extends AuthorizedListRecords
{
    protected static string $resource = AssetResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Novo equipamento')->icon('heroicon-m-plus')];
    }
}
