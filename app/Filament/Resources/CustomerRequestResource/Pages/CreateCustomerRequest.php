<?php

namespace App\Filament\Resources\CustomerRequestResource\Pages;

use App\Filament\Resources\CustomerRequestResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateCustomerRequest extends CreateRecord
{
    use SavesRequestDraft;

    protected static string $resource = CustomerRequestResource::class;

    protected static ?string $title = 'Nova solicitação';

    protected static bool $canCreateAnother = false;

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Salvar rascunho');
    }

    protected function getCreatedNotificationTitle(): string
    {
        return 'Solicitação registrada';
    }

    protected function handleRecordCreation(array $data): Model
    {
        return $this->saveDraft($data);
    }
}
