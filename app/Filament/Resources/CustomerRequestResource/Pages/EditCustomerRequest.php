<?php

namespace App\Filament\Resources\CustomerRequestResource\Pages;

use App\Filament\Resources\AssetResource;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Support\EditsServiceCase;
use App\Models\Proposal;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;

class EditCustomerRequest extends EditRecord
{
    use EditsServiceCase;
    use SavesRequestDraft;

    protected static string $resource = CustomerRequestResource::class;

    protected static ?string $title = 'Editar solicitação';

    public function getTitle(): string
    {
        return ($case = $this->editingCase()) ? 'Editar atendimento #'.$case->display_number.' · Pedido' : static::$title;
    }

    #[Locked]
    public int $version;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->version = $this->record->version;
        $this->equipmentVersions = [];
        $this->legacyRanges = [];
        $this->suggestedItems = [];
        $this->savedItemIds = [];

        $this->record->load('items.schemaVersion');
        $data = $this->record->draftData();
        $commercial = Gate::allows('create', Proposal::class);
        foreach ($this->record->items as $index => $item) {
            if ($commercial) {
                $data['items'][$index]['negotiated_price'] = $item->negotiated_price;
            }
            if ($version = $item->schemaVersion) {
                $this->equipmentVersions[$version->id] = $version->asset_type_id;
            }
            if (filled($item->measurement_range)) {
                $this->legacyRanges[] = $item->id;
            }
            $data['items'][$index]['equipment_data'] = AssetResource::formSpecifications($item->equipment_data ?? []);
        }

        return $data;
    }

    protected function afterFill(): void
    {
        foreach ($this->data['items'] as $key => $row) {
            $this->savedItemIds[$key] = $row['id'];
        }
    }

    protected function getSavedNotificationTitle(): string
    {
        return $this->successTitle('Solicitação atualizada');
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->saveDraft($data, $record, $this->version);
    }
}
