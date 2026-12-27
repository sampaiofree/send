<?php

namespace App\Filament\Resources\CustomerResource\Pages;

use App\Actions\Customers\ManageCustomers;
use App\Filament\Resources\CustomerResource;
use App\Filament\Support\CustomerNavigation;
use App\Filament\Support\CustomerSections;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class EditCustomer extends EditRecord
{
    protected static string $resource = CustomerResource::class;

    #[Locked]
    public string $origin = '';

    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        $customer = $this->getRecord();
        $available = CustomerSections::available($customer);
        if ($this->origin === '') {
            $this->origin = CustomerSections::resolve($available, request()->query('aba'), request()->query('relation'));
        }

        // The editor always shows the profile. Its origin only determines the return destination.
        CustomerNavigation::register($customer, $available, 'dados');
    }

    protected function getAllRelationManagers(): array
    {
        return [];
    }

    public function getBreadcrumbs(): array
    {
        return [
            CustomerResource::listUrl() => 'Clientes',
            $this->getRedirectUrl() => $this->getRecord()->legal_name,
            $this->getBreadcrumb(),
        ];
    }

    protected function getCancelFormAction(): Action
    {
        return Action::make('cancel')->label('Cancelar')->color('gray')->url($this->getRedirectUrl());
    }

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
        $customer = $this->getRecord();

        return CustomerResource::getUrl('view', [
            'record' => $customer,
            'aba' => CustomerSections::resolve(CustomerSections::available($customer), $this->origin, null),
        ]);
    }
}
