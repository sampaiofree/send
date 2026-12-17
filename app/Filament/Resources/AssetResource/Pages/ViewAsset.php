<?php

namespace App\Filament\Resources\AssetResource\Pages;

use App\Filament\Resources\AssetResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewAsset extends ViewRecord
{
    protected static string $resource = AssetResource::class;

    public function getTitle(): string
    {
        return filled($this->record->name) ? $this->record->name : $this->record->internal_code;
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->label('Editar equipamento'),
            ActionGroup::make(AssetResource::statusActions())->label('Mais ações')->icon('heroicon-m-ellipsis-vertical')->button()->color('gray'),
        ];
    }
}
