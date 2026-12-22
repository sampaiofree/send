<?php

namespace App\Filament\Resources\WorkOrderResource\Pages;

use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Resources\WorkOrderResource\DraftForm;
use App\Filament\Support\EditsItemDetails;
use App\Filament\Support\FormErrors;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class CreateWorkOrder extends CreateRecord
{
    use EditsItemDetails;

    protected static string $resource = WorkOrderResource::class;

    protected static ?string $title = 'Nova ordem de serviço';

    protected static bool $canCreateAnother = false;

    #[Locked]
    public string $registrationKey;

    protected function beforeFill(): void
    {
        $this->registrationKey = (string) Str::uuid();
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Salvar rascunho');
    }

    protected function getCreatedNotificationTitle(): string
    {
        return 'Rascunho salvo';
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return DraftForm::save(['registration_key' => $this->registrationKey] + $data);
        } catch (ValidationException $failure) {
            throw FormErrors::forSchema($failure, $this->form);
        }
    }

    protected function getRedirectUrl(): string
    {
        if ($url = ServiceCaseResource::forSource($this->record)) {
            return $url;
        }

        return WorkOrderResource::getUrl('view', ['record' => $this->record]);
    }
}
