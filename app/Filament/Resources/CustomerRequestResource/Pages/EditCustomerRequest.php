<?php

namespace App\Filament\Resources\CustomerRequestResource\Pages;

use App\Filament\Resources\AssetResource;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Support\EditsServiceCase;
use App\Models\Proposal;
use App\Models\ServiceCase;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;

class EditCustomerRequest extends EditRecord
{
    use EditsServiceCase {
        getView as private caseEditorView;
    }
    use SavesRequestDraft;

    protected static string $resource = CustomerRequestResource::class;

    protected static ?string $title = 'Editar solicitação';

    public function getTitle(): string
    {
        return ($case = $this->editingCase()) ? 'Editar atendimento #'.$case->display_number.' · Pedido' : static::$title;
    }

    #[Locked]
    public int $version;

    #[Locked]
    public bool $caseDetailsOnly = false;

    #[Locked]
    public bool $focusNotes = false;

    public function getView(): string
    {
        return $this->caseDetailsOnly ? 'filament.service-cases.request-editor' : $this->caseEditorView();
    }

    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();
        if ($this->caseDetailsOnly) {
            $case = $this->editingCase();
            abort_unless(! $this->caseItemsOnly && $case && CustomerRequestResource::canEditCaseDetails($case, $this->record), 403);
        }
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->version = $this->record->version;
        if ($this->caseDetailsOnly) {
            return $this->record->only(['customer_id', 'customer_contact_id', 'customer_location_id', 'default_mode', 'notes']);
        }
        if (! $this->caseItemsOnly && request()->query('aba') !== 'itens' && ($case = $this->editingCase())) {
            $this->redirect(ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'atendimento']));

            return [];
        }
        $this->equipmentVersions = [];
        $this->legacyRanges = [];
        $this->suggestedItems = [];
        $this->savedItemIds = [];

        $this->record->load('items.schemaVersion');
        $data = $this->record->draftData();
        if (ServiceCase::navigation()) {
            unset($data['desired_date']);
        }
        $commercial = Gate::allows('create', Proposal::class);
        foreach ($this->record->items as $index => $item) {
            if ($this->caseItemsOnly) {
                $data['items'][$index]['kind'] = $item->asset_id ? 'asset' : ($item->asset_type_id ? 'type' : 'none');
            }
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
        if ($this->caseDetailsOnly && $this->focusNotes) {
            $this->form->getComponentByStatePath('notes')->autofocus();
        }

        foreach ($this->data['items'] ?? [] as $key => $row) {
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
