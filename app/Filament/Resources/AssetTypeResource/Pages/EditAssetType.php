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

    #[Locked]
    public ?int $versionNumber = null;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->expectedVersion = $this->record->current_version_id;
        $this->versionNumber = $this->record->currentVersion?->version_no;
        $data['fields'] = $this->record->currentVersion->schema['fields'] ?? [];

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(SaveAssetType::class)->execute(Filament::auth()->user(), $record, $data, $this->expectedVersion);
        } catch (ValidationException $exception) {
            $this->dispatch('form-validation-error', livewireId: $this->getId());

            throw FormErrors::map($exception, $this->data ?? []);
        }
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
