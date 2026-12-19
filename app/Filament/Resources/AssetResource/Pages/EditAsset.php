<?php

namespace App\Filament\Resources\AssetResource\Pages;

use App\Actions\Assets\SaveAsset;
use App\Filament\Resources\AssetResource;
use App\Filament\Support\FormErrors;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditAsset extends EditRecord
{
    protected static string $resource = AssetResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        // The identification editor must never submit a snapshot of technical values.
        unset($data['specifications'], $data['asset_type_version_id']);
        $data['sector_catalog_id'] = $this->record->locationSector?->sector_catalog_id;

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(SaveAsset::class)->execute(Filament::auth()->user(), $record, $data);
        } catch (ValidationException $failure) {
            throw FormErrors::forSchema($failure, $this->form);
        }
    }

    protected function getRedirectUrl(): string
    {
        return AssetResource::getUrl('view', ['record' => $this->record]);
    }
}
