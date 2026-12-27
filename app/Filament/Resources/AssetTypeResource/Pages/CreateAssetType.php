<?php

namespace App\Filament\Resources\AssetTypeResource\Pages;

use App\Actions\AssetTypes\SaveAssetType;
use App\Filament\Resources\AssetTypeResource;
use App\Filament\Support\FormErrors;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateAssetType extends CreateRecord
{
    protected static string $resource = AssetTypeResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(SaveAssetType::class)->execute(Filament::auth()->user(), null, $data);
        } catch (ValidationException $exception) {
            $this->dispatch('form-validation-error', livewireId: $this->getId());

            throw FormErrors::map($exception, $this->data ?? []);
        }
    }
}
