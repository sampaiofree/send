<?php

namespace App\Filament\Resources\ProposalResource\Pages;

use App\Actions\Proposals\SaveProposalDraft;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ProposalResource\DraftEditor;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Support\EditsItemDetails;
use App\Filament\Support\EditsServiceCase;
use App\Filament\Support\FormErrors;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class EditProposal extends EditRecord
{
    use EditsItemDetails;
    use EditsServiceCase {
        getView as private caseEditorView;
    }
    use EmbedsProposalForm;

    protected static string $resource = ProposalResource::class;

    protected static ?string $title = 'Editar proposta';

    #[Locked]
    public string $openedAssetLocation = '';

    #[Locked]
    public array $displayedLocations = [];

    #[Locked]
    public string $fingerprint;

    #[Locked]
    public ?int $originRequestId = null;

    public function getView(): string
    {
        return $this->proposalCaseId ? 'filament.service-cases.proposal-editor' : $this->caseEditorView();
    }

    public function getTitle(): string
    {
        if ($case = $this->editingCase()) {
            return 'Editar atendimento #'.$case->display_number.' · Proposta';
        }

        $revision = $this->record->draftRevision;

        return $revision && $revision->revision_no > 0 ? 'Editar revisão '.$revision->displayNumber() : 'Editar proposta';
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $draft = DraftEditor::prepare($this->record);
        if ($draft === null) {
            $this->redirect(ProposalResource::getUrl('index'));

            return [];
        }

        $this->fingerprint = $draft['fingerprint'];
        $this->originRequestId = $draft['originRequestId'];
        $data = $draft['data'];
        unset($data['model_type']);
        $origins = $this->record->draftRevision->items->pluck('source_request_item_id', 'id');
        foreach ($data['items'] as &$item) {
            $item['source_request_item_id'] = $this->originRequestId ? $origins->get($item['id']) : null;
            $item['kind'] = $item['asset_id'] ? 'asset' : ($item['asset_type_id'] ? 'type' : 'none');
            $item['quantity'] = rtrim(rtrim($item['quantity'], '0'), '.');
        }

        return $data;
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label('Salvar rascunho');
    }

    protected function getSavedNotificationTitle(): string
    {
        return 'Proposta atualizada';
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(SaveProposalDraft::class)->execute(Filament::auth()->user(), ProposalResource::normalize($data), $record, $this->fingerprint, displayedLocations: $this->displayedLocations);
        } catch (ValidationException $failure) {
            if (isset($failure->errors()['revision'])) {
                Notification::make()->danger()->persistent()->title('Rascunho desatualizado')->body($failure->getMessage())->send();
                $this->halt();
            }
            throw FormErrors::forSchema($failure, $this->form);
        }
    }

    protected function getRedirectUrl(): string
    {
        if ($this->proposalCaseId) {
            return $this->proposalTabUrl();
        }

        if ($url = ServiceCaseResource::forSource($this->record, $this->caseTab)) {
            return $url;
        }

        return ProposalResource::getUrl('view', ['record' => $this->record]);
    }
}
