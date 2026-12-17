<?php

namespace App\Filament\Resources\CustomerResource\Pages;

use App\Actions\Customers\ManageCustomers;
use App\Filament\Resources\CustomerResource;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateCustomer extends CreateRecord
{
    protected static string $resource = CustomerResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(ManageCustomers::class)->save(Filament::auth()->user(), null, $data);
        } catch (ValidationException $exception) {
            throw CustomerResource::formErrors($exception, $this->data ?? []);
        }
    }
}
