<?php

namespace App\Filament\Resources\AssetResource\Pages;

use App\Actions\Assets\SaveAsset;
use App\Filament\Resources\AssetResource;
use Filament\Facades\Filament;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class EditAsset extends EditAssetRecord
{
    protected static ?string $title = 'Editar equipamento';

    #[Locked]
    public string $expectedFingerprint;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->expectedFingerprint = SaveAsset::fingerprint($this->getRecord());
        $this->expectedVersionId = $data['asset_type_version_id'];
        $data['specifications'] = AssetResource::formSpecifications($data['specifications']);
        unset($data['asset_type_version_id']);

        return $data;
    }

    public function form(Schema $schema): Schema
    {
        $technical = $this->specificationSection()
            ->visible(fn (Get $get) => $get->integer('asset_type_id') === (int) $this->originalVersion()->asset_type_id
                && filled($this->originalVersion()->schema['fields']));

        return AssetResource::basicForm($schema, editSpecifications: $technical, caseEdit: $this->caseId !== null);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        // Never submit values from the previous type when replacing it in the catalog.
        $data['specifications'] = (int) $data['asset_type_id'] === (int) $this->originalVersion()->asset_type_id
            ? ($data['specifications'] ?? []) : [];

        try {
            return app(SaveAsset::class)->updateDetails(
                Filament::auth()->user(), $record, $data, $this->expectedFingerprint, $this->caseId,
            );
        } catch (ValidationException $failure) {
            throw $this->validationFailure($failure);
        }
    }
}
