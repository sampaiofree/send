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
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\View;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class EditProposal extends EditRecord
{
    use EditsItemDetails;
    use EditsServiceCase {
        getView as private caseEditorView;
        getCancelFormAction as private caseCancelAction;
    }
    use EmbedsProposalForm;

    protected static string $resource = ProposalResource::class;

    protected static ?string $title = 'Editar proposta';

    #[Locked]
    public string $openedAssetLocation = '';

    #[Locked]
    public string $fingerprint;

    #[Locked]
    public ?int $originRequestId = null;

    public function getView(): string
    {
        if ($this->contactDrawer) {
            return 'filament.service-cases.request-editor';
        }

        return $this->proposalCaseId ? 'filament.service-cases.proposal-editor' : $this->caseEditorView();
    }

    public function getTitle(): string
    {
        if ($case = $this->editingCase()) {
            return 'Editar atendimento #'.$case->display_number.($this->caseContactOnly ? ' · Solicitante e local' : ' · Proposta');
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
        if (($fields = $this->caseFields($data)) !== null) {
            return $fields;
        }
        $lines = $this->record->draftRevision->items;
        $origins = $lines->pluck('source_request_item_id', 'id');
        $pending = $this->caseItemsOnly ? null : $lines->whereNull('asset_type_id')->loadMissing('service:id,requires_asset');
        foreach ($data['items'] as &$item) {
            $item['source_request_item_id'] = $this->originRequestId ? $origins->get($item['id']) : null;
            $requiresType = $item['asset_type_id'] || $pending?->find($item['id'])?->service?->requires_asset;
            $item['kind'] = $item['asset_id'] ? 'asset' : ($requiresType ? 'type' : 'none');
            $item['quantity'] = rtrim(rtrim($item['quantity'], '0'), '.');
        }

        return $data;
    }

    #[Unexposed]
    public function getFormActionsContentComponent(): Component
    {
        if (! $this->proposalCaseId || $this instanceof EditCaseProposal || ! $this->getRecord()->draftRevision
            || Gate::denies('issue', $this->getRecord())) {
            return parent::getFormActionsContentComponent();
        }

        return View::make('filament.service-cases.proposal-readiness')
            ->key('form-actions')
            ->schema([$this->getSaveFormAction()->color('gray')]);
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label($this->returnToProposal ? 'Salvar e voltar à proposta' : ($this->caseContactOnly ? 'Salvar alterações' : 'Salvar rascunho'));
    }

    protected function getCancelFormAction(): Action
    {
        return $this->returnToProposal ? $this->caseCancelAction()->url($this->proposalTabUrl()) : $this->caseCancelAction();
    }

    protected function getSavedNotificationTitle(): string
    {
        return 'Proposta atualizada';
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(SaveProposalDraft::class)->execute(Filament::auth()->user(), $this->proposalInput($data), $record, $this->fingerprint,
                preserveImports: (bool) $this->linkedCaseId);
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
        if ($this->proposalCaseId || $this->returnToProposal) {
            return $this->proposalTabUrl($this->afterProposalSave);
        }

        if ($url = ServiceCaseResource::forSource($this->record, $this->caseTab)) {
            return $url;
        }

        return ProposalResource::getUrl('view', ['record' => $this->record]);
    }
}
