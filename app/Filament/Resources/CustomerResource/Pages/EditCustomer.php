<?php

namespace App\Filament\Resources\CustomerResource\Pages;

use App\Actions\Customers\ManageCustomers;
use App\Filament\Resources\CustomerResource;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditCustomer extends EditRecord
{
    protected static string $resource = CustomerResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return CustomerResource::editData($this->record, $data);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(ManageCustomers::class)->save(Filament::auth()->user(), $record, $data);
        } catch (ValidationException $exception) {
            throw CustomerResource::formErrors($exception, $this->data ?? []);
        }
    }

    protected function getRedirectUrl(): string
    {
        return CustomerResource::getUrl('view', ['record' => $this->record]);
    }
}
