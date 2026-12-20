<?php

namespace App\Filament\Resources\AssetTypeResource\Pages;

use App\Actions\AssetTypes\SaveAssetType;
use App\Filament\Resources\AssetTypeResource;
use App\Filament\Support\FormErrors;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class EditAssetType extends EditRecord
{
    protected static string $resource = AssetTypeResource::class;

    #[Locked]
    public ?int $expectedVersion = null;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->expectedVersion = $this->record->current_version_id;
        $data['request_attributes'] = $this->record->currentVersion->schema['request_attributes'] ?? [];
        $data['fields'] = $this->record->currentVersion->schema['fields'] ?? [];

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(SaveAssetType::class)->execute(Filament::auth()->user(), $record, $data, $this->expectedVersion);
        } catch (ValidationException $exception) {
            throw FormErrors::map($exception, $this->data ?? []);
        }
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
