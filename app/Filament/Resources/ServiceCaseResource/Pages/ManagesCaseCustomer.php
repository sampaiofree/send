<?php

namespace App\Filament\Resources\ServiceCaseResource\Pages;

use App\Actions\Customers\ManageCustomers;
use App\Filament\Resources\CustomerResource;
use App\Filament\Support\DrawerDiscard;
use App\Filament\Support\FormErrors;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\CustomerLocation;
use App\Services\Customers\PhoneNumbers;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

trait ManagesCaseCustomer
{
    private function customerDetails(?int $contactId, ?int $locationId): array
    {
        $customer = $this->record->customer->loadMissing('primaryLocation');
        $contacts = $customer->contacts()->orderByDesc('active')->orderByDesc('is_primary')->orderBy('name')->get();
        $locations = $customer->locations()->when($customer->primary_location_id, fn ($query, $id) => $query->whereKeyNot($id))
            ->orderByDesc('active')->orderBy('name')->get();

        return compact('customer', 'contacts', 'locations', 'contactId', 'locationId');
    }

    public function editCustomerAction(): Action
    {
        return $this->customerDrawer('editCustomer', 'Salvar cadastro')
            ->label('Editar cadastro')->icon('heroicon-o-pencil-square')
            ->modalDescription('As alterações valem para o cadastro do cliente em todos os atendimentos. Documentos já emitidos permanecem como foram gerados.')
            ->record(fn () => $this->record->customer)
            ->schema(fn (Schema $schema) => CustomerResource::form($schema, includeRelations: false))
            ->fillForm(fn (Customer $record) => CustomerResource::editData($record, $record->only($record->getFillable())))
            ->action(function (ManageCustomers $manage, array $data): void {
                $this->saveCustomerData(fn () => $manage->save(auth()->user(), $this->record->customer, $data), 'Cadastro atualizado');
            });
    }

    public function viewContactAction(): Action
    {
        return $this->customerViewer('viewContact', 'Ver contato')
            ->modalHeading('Detalhes do contato')
            ->modalContent(fn (array $arguments) => view('filament.service-cases.customer-entry', [
                'entry' => $this->caseContact($arguments) ?? abort(404),
            ]));
    }

    public function manageContactAction(): Action
    {
        return $this->customerDrawer('manageContact', 'Salvar contato')
            ->label(fn (array $arguments) => isset($arguments['id']) ? 'Editar' : 'Adicionar contato')
            ->extraAttributes(fn (array $arguments) => isset($arguments['id']) ? ['aria-label' => 'Editar contato'] : [])
            ->modalHeading(fn (array $arguments) => isset($arguments['id']) ? 'Editar contato' : 'Adicionar contato')
            ->icon(fn (array $arguments) => isset($arguments['id']) ? 'heroicon-o-pencil-square' : 'heroicon-m-plus')
            ->modalDescription('Este contato pertence ao cadastro do cliente. Para trocar o solicitante, use a aba Atendimento.')
            ->schema(CustomerResource::contactFields())
            ->fillForm(function (array $arguments): array {
                $contact = $this->caseContact($arguments);

                return $contact ? $contact->only(['name', 'position', 'email', 'notes']) + [
                    'phones' => PhoneNumbers::formValues($contact->phones, $contact->phone),
                ] : [];
            })
            ->action(function (ManageCustomers $manage, array $arguments, array $data): void {
                $this->saveCustomerData(fn () => $manage->saveContact(auth()->user(), $this->record->customer, $this->caseContact($arguments), $data), 'Contato salvo');
            });
    }

    public function viewLocationAction(): Action
    {
        return $this->customerViewer('viewLocation', 'Ver instalação')
            ->modalHeading('Detalhes da instalação')
            ->modalContent(fn (array $arguments) => view('filament.service-cases.customer-entry', [
                'entry' => $this->caseLocation($arguments) ?? abort(404),
            ]));
    }

    public function manageLocationAction(): Action
    {
        return $this->customerDrawer('manageLocation', 'Salvar instalação')
            ->label(fn (array $arguments) => isset($arguments['id']) ? 'Editar' : 'Adicionar unidade')
            ->extraAttributes(fn (array $arguments) => isset($arguments['id']) ? ['aria-label' => 'Editar instalação'] : [])
            ->modalHeading(fn (array $arguments) => isset($arguments['id']) ? 'Editar unidade ou instalação' : 'Adicionar unidade ou instalação')
            ->icon(fn (array $arguments) => isset($arguments['id']) ? 'heroicon-o-pencil-square' : 'heroicon-m-plus')
            ->modalDescription('A unidade ou instalação faz parte do cadastro do cliente. Para trocar o local deste atendimento, use a aba Atendimento.')
            ->schema(CustomerResource::locationFields())
            ->fillForm(function (array $arguments): array {
                $location = $this->caseLocation($arguments);

                return $location ? $location->only('type_name', 'name', 'address') : [];
            })
            ->action(function (ManageCustomers $manage, array $arguments, array $data): void {
                $this->saveCustomerData(fn () => $manage->saveLocation(auth()->user(), $this->record->customer, $this->caseLocation($arguments), $data), 'Instalação salva');
            });
    }

    private function customerViewer(string $name, string $label): Action
    {
        return Action::make($name)->button()->color('gray')->size('sm')->label('Ver')->icon('heroicon-o-eye')
            ->extraAttributes(['aria-label' => $label])
            ->authorize(fn () => $this->tab === 'cliente' && $this->canViewCaseCustomer())
            ->modalWidth(Width::ExtraLarge)->modalSubmitAction(false)->modalCancelActionLabel('Fechar')
            ->unsavedChangesAlert(false);
    }

    private function customerDrawer(string $name, string $submit): Action
    {
        return DrawerDiscard::protect(
            Action::make($name)->button()->color('gray')->size('sm')
                ->authorize(fn () => $this->tab === 'cliente' && $this->canManageCaseCustomer())
                ->slideOver()->modalWidth(Width::TwoExtraLarge)->stickyModalHeader()->stickyModalFooter()
                ->extraModalWindowAttributes(['class' => 'send-registration', 'novalidate' => true])
                ->modalSubmitActionLabel($submit),
            'Descartar alterações?', 'Os dados não salvos deste painel serão perdidos.', 'Descartar alterações',
        );
    }

    private function canViewCaseCustomer(): bool
    {
        return once(fn () => Gate::allows('view', $this->record) && Gate::allows('view', $this->record->customer));
    }

    private function canManageCaseCustomer(): bool
    {
        return once(fn () => Gate::allows('view', $this->record) && Gate::allows('update', $this->record->customer));
    }

    private function caseContact(array $arguments): ?CustomerContact
    {
        if (! array_key_exists('id', $arguments)) {
            return null;
        }

        abort_unless(is_int($arguments['id']), 404);

        return $this->record->customer->contacts()->find($arguments['id']) ?? abort(404);
    }

    private function caseLocation(array $arguments): ?CustomerLocation
    {
        if (! array_key_exists('id', $arguments)) {
            return null;
        }

        $customer = $this->record->customer;
        abort_unless(is_int($arguments['id']) && $arguments['id'] !== $customer->primary_location_id, 404);

        return $customer->locations()->find($arguments['id']) ?? abort(404);
    }

    private function saveCustomerData(callable $save, string $message): void
    {
        try {
            $save();
        } catch (ValidationException $failure) {
            throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
        }

        $this->record->unsetRelation('customer');
        Notification::make()->success()->title($message)->send();
    }
}
