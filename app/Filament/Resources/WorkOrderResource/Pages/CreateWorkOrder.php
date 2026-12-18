<?php

namespace App\Filament\Resources\WorkOrderResource\Pages;

use App\Actions\WorkOrders\SaveDirectWorkOrder;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\FormErrors;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateWorkOrder extends CreateRecord
{
    protected static string $resource = WorkOrderResource::class;

    protected static ?string $title = 'Nova ordem de serviço';

    protected static bool $canCreateAnother = false;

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
            return app(SaveDirectWorkOrder::class)->execute(Filament::auth()->user(), $data);
        } catch (ValidationException $failure) {
            throw FormErrors::forSchema($failure, $this->form);
        }
    }

    protected function getRedirectUrl(): string
    {
        return WorkOrderResource::getUrl('view', ['record' => $this->record]);
    }
}
