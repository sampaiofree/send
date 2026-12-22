<?php

namespace App\Filament\Resources\ProposalResource\Pages;

use App\Actions\ServiceCases\EditCase;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Support\FormErrors;
use App\Models\ServiceCase;
use App\Services\ServiceCases\CaseImpact;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class EditCaseProposal extends EditProposal
{
    #[Locked]
    public int $version;

    #[Locked]
    public int $baseId;

    protected function authorizeAccess(): void
    {
        abort_unless(ServiceCase::navigation(), 403);
        Gate::authorize('revise', $this->getRecord());
    }

    public function getTitle(): string
    {
        return 'Editar atendimento #'.$this->serviceCase()->display_number;
    }

    private function serviceCase(): ServiceCase
    {
        return ServiceCase::whereProposalId($this->record->id)->sole();
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $case = $this->serviceCase();
        $base = $this->record->currentRevision;
        $this->baseId = $base->id;
        $this->version = $case->version;
        abort_if($this->record->draftRevision, 409);
        $data = ['customer_id' => $case->customer_id] + ($case->commercial_changes['data'] ?? CaseImpact::commercial($base));
        foreach ($data['items'] as &$item) {
            $item['kind'] = $item['asset_id'] ? 'asset' : ($item['asset_type_id'] ? 'type' : 'none');
            $item['quantity'] = rtrim(rtrim($item['quantity'], '0'), '.');
        }

        return $data;
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label('Salvar alterações');
    }

    protected function getSavedNotificationTitle(): string
    {
        return 'Atendimento atualizado';
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            app(EditCase::class)->commercial(auth()->user(), $this->serviceCase()->id, $this->version, $this->baseId, ProposalResource::normalize($data));

            return $record;
        } catch (ValidationException $e) {
            if (isset($e->errors()['revision'])) {
                Notification::make()->danger()->persistent()->title('Confira o atendimento')->body($e->getMessage())->send();
                $this->halt();
            }
            throw FormErrors::forSchema($e, $this->form);
        }
    }

    protected function getRedirectUrl(): string
    {
        return ServiceCaseResource::forSource($this->record, $this->caseTab);
    }
}
