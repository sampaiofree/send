<?php

namespace App\Filament\Resources\ProposalResource\Pages;

use App\Actions\Proposals\SaveProposalDraft;
use App\Filament\Resources\ProposalResource;
use App\Filament\Support\FormErrors;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateProposal extends CreateRecord
{
    protected static string $resource = ProposalResource::class;

    protected static ?string $title = 'Nova proposta';

    protected static bool $canCreateAnother = false;

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Salvar rascunho');
    }

    protected function getCreatedNotificationTitle(): string
    {
        return 'Proposta salva';
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(SaveProposalDraft::class)->execute(Filament::auth()->user(), ProposalResource::normalize($data));
        } catch (ValidationException $failure) {
            if (isset($failure->errors()['registration_key'])) {
                Notification::make()->danger()->persistent()->title('Não foi possível salvar')->body($failure->getMessage())->send();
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
