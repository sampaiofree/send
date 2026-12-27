<?php

namespace App\Filament\Resources\CustomerResource\Pages;

use App\Actions\Customers\ManageCustomers;
use App\Filament\Resources\CustomerResource;
use App\Filament\Support\FormErrors;
use App\Models\Customer;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;

trait HasCustomerDrawer
{
    private function customerDrawer(bool $editing): Action
    {
        $action = $this->registrationDrawer($editing ? 'edit' : 'create', $editing ? 'Editar cliente' : 'Novo cliente', 'Salvar cliente', 'heroicon-o-user')
            ->schema(fn (Schema $schema) => CustomerResource::form($schema, drawer: true))
            ->successNotificationTitle($editing ? 'Cliente atualizado' : 'Cliente cadastrado')
            ->action(function (ManageCustomers $manage, Schema $schema, array $data, ?Customer $record) use ($editing): void {
                try {
                    $manage->save(Filament::auth()->user(), $editing ? $record : null, $data);
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $schema);
                }
            });

        if (! $editing) {
            return $action->authorize(fn () => CustomerResource::canCreate());
        }

        return $action->icon('heroicon-o-pencil-square')
            ->authorize(fn (Customer $record) => CustomerResource::canEdit($record))
            ->fillForm(fn (Customer $record) => CustomerResource::editData($record, $record->only(['person_type', 'legal_name', 'tax_id', 'trade_name', 'email', 'notes'])));
    }
}
