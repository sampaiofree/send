<?php

namespace App\Filament\Resources\CustomerResource\Pages;

use App\Actions\Customers\ManageCustomers;
use App\Filament\Resources\CustomerResource;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateCustomer extends CreateRecord
{
    protected static string $resource = CustomerResource::class;

    protected static bool $canCreateAnother = false;

    protected static ?string $title = 'Novo cliente';

    public function getSubheading(): ?string
    {
        return 'Você pode completar o cadastro depois.';
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Salvar cliente');
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(ManageCustomers::class)->save(Filament::auth()->user(), null, $data);
        } catch (ValidationException $exception) {
            throw CustomerResource::formErrors($exception, $this->data ?? []);
        }
    }
}
