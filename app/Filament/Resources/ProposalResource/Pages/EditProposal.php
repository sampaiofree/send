<?php

namespace App\Filament\Resources\ProposalResource\Pages;

use App\Actions\Proposals\SaveProposalDraft;
use App\Filament\Resources\ProposalResource;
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
    protected static string $resource = ProposalResource::class;

    protected static ?string $title = 'Editar proposta';

    #[Locked]
    public string $fingerprint;

    public function getTitle(): string
    {
        $revision = $this->record->draftRevision;

        return $revision && $revision->revision_no > 0 ? 'Editar revisão '.$revision->displayNumber() : 'Editar proposta';
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->fingerprint = $this->record->fingerprint();
        $data = $this->record->draftData();
        foreach ($data['items'] as &$item) {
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
            return app(SaveProposalDraft::class)->execute(Filament::auth()->user(), ProposalResource::normalize($data), $record, $this->fingerprint);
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
        return ProposalResource::getUrl('view', ['record' => $this->record]);
    }
}
