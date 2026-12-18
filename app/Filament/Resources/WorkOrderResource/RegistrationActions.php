<?php

namespace App\Filament\Resources\WorkOrderResource;

use App\Actions\WorkOrders\RegisterWorkOrderOption;
use App\Filament\Resources\AssetResource;
use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\ServiceResource;
use App\Filament\Support\FormErrors;
use App\Models\Asset;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\CustomerLocation;
use App\Models\Service;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

// One instance per form. Share lookups across the repeater without caching across requests.
final class RegistrationActions
{
    private array $locations = [];

    private array $editableCustomers = [];

    public function locations(?int $customerId): Collection
    {
        return $this->locations[$customerId] ??= CustomerLocation::query()->where('active', true)
            ->where('customer_id', $customerId)->orderBy('name')->orderBy('id')->pluck('name', 'id');
    }

    private function editableCustomer(?int $id): ?Customer
    {
        if (! $id) {
            return null;
        }
        if (! array_key_exists($id, $this->editableCustomers)) {
            $customer = Customer::query()->where('active', true)->find($id);
            $this->editableCustomers[$id] = $customer && Gate::allows('update', $customer) ? $customer : null;
        }

        return $this->editableCustomers[$id];
    }

    public function customer(): Action
    {
        return $this->drawer('registerCustomer', 'Cadastrar novo cliente', Width::TwoExtraLarge, 'Cliente cadastrado e selecionado',
            fn ($register, $actor, $order, $data) => $register->customer($actor, $order, $data))
            ->authorize(Gate::allows('create', Customer::class))
            ->visible(fn ($livewire) => ! $livewire->getRecord())
            ->modalDescription('O cliente ficará cadastrado mesmo se você descartar a OS. Você poderá completar os dados em Clientes.')
            ->schema(fn (Schema $schema) => $schema->model(Customer::class)->components(CustomerResource::identificationFields())->columns(2));
    }

    public function contact(): Action
    {
        return $this->drawer('registerContact', 'Cadastrar novo contato', Width::ExtraLarge, 'Contato cadastrado e selecionado',
            fn ($register, $actor, $order, $data, Get $get) => $register->contact($actor, $order, (int) $get('customer_id'), $data))
            ->authorize(fn (Get $get) => $this->editableCustomer($get('customer_id')) !== null)
            ->modalDescription(fn (Get $get) => 'O contato ficará cadastrado em '.$this->editableCustomer($get('customer_id'))?->legal_name.', mesmo se você descartar a OS.')
            ->schema(fn (Schema $schema) => $schema->model(CustomerContact::class)->components(CustomerResource::contactFields()));
    }

    public function location(bool $item = false): Action
    {
        $path = $item ? '../../customer_id' : 'customer_id';

        return $this->drawer('registerLocation', 'Cadastrar novo endereço', Width::TwoExtraLarge, 'Endereço cadastrado e selecionado',
            fn ($register, $actor, $order, $data, Get $get) => $register->location($actor, $order, (int) $get($path), $data))
            ->authorize(fn (Get $get) => $this->editableCustomer($get($path)) !== null)
            ->modalDescription(fn (Get $get) => 'O endereço ficará cadastrado em '.$this->editableCustomer($get($path))?->legal_name.', mesmo se você descartar a OS.')
            ->schema(fn (Schema $schema) => $schema->model(CustomerLocation::class)->components(CustomerResource::locationFields()));
    }

    public function service(Collection $services): Action
    {
        return $this->drawer('registerService', 'Cadastrar novo serviço', Width::ThreeExtraLarge, 'Serviço cadastrado e selecionado',
            function ($register, $actor, $order, $data) use ($services) {
                $service = $register->service($actor, $order, $data);
                $services->put($service->id, $service->load('assetTypeLinks'));

                return $service;
            })
            ->authorize(Gate::allows('create', Service::class))
            ->modalDescription('O serviço ficará ativo no catálogo mesmo se você descartar a OS.')
            ->schema(fn (Schema $schema) => ServiceResource::form($schema->model(Service::class)));
    }

    public function asset(Closure $compatible, array &$assets): Action
    {
        return $this->drawer('registerAsset', 'Cadastrar novo equipamento', Width::ThreeExtraLarge, 'Equipamento cadastrado e selecionado',
            function ($register, $actor, $order, $data, Get $get) use (&$assets) {
                $customer = (int) $get('../../customer_id');
                $asset = $register->asset($actor, $order, $customer, (int) $get('service_id'), $data);
                unset($assets[$customer]);

                return $asset;
            })
            ->visible(fn (Get $get) => $get('../../customer_id') && $get('kind') === 'asset' && $get('service_id'))
            ->authorize(Gate::allows('create', Asset::class))
            ->modalHeading('Cadastrar equipamento')
            ->modalDescription('Ao salvar, o equipamento ficará no cadastro do cliente, mesmo que você descarte o rascunho da OS.')
            ->schema(fn (Schema $schema, Get $get) => AssetResource::basicForm(
                $schema->model(Asset::class),
                (int) $get('../../customer_id'),
                $compatible($get)->all(),
                $get('asset_type_id'),
            ));
    }

    private function drawer(string $name, string $label, Width $width, string $success, Closure $save): Action
    {
        return Action::make($name)->label($label)->link()->icon('heroicon-m-plus')
            ->slideOver()->modalWidth($width)->modalHeading($label)
            ->modalSubmitActionLabel('Salvar e selecionar')->closeModalByClickingAway(false)->unsavedChangesAlert()
            // Cancel, Escape and the close button must protect the drawer independently of the OS.
            ->modalCancelAction(fn (Action $action) => $action->alpineClickHandler("\$dispatch('close-modal')"))
            ->extraModalWindowAttributes([
                'x-data' => '{ initialRegistration: JSON.stringify($wire.mountedActions[0]?.data) }',
                'x-on:close-modal.stop' => <<<'JS'
                    initialRegistration === JSON.stringify($wire.mountedActions[0]?.data)
                        ? close()
                        : $wire.mountAction('discardRegistration')
                    JS,
            ], merge: true)
            ->registerModalActions([
                Action::make('discardRegistration')->requiresConfirmation()->color('danger')
                    ->modalHeading('Descartar este cadastro?')
                    ->modalDescription('Os dados deste painel serão perdidos. O preenchimento da OS será mantido.')
                    ->modalSubmitActionLabel('Descartar cadastro')->modalCancelActionLabel('Continuar editando')
                    ->cancelParentActions()->action(fn () => null),
            ])
            ->action(function (Action $action, Select $component, Get $get, Set $set, Schema $schema, array $data, $livewire, RegisterWorkOrderOption $register) use ($save, $success) {
                try {
                    $record = $save($register, Filament::auth()->user(), $livewire->getRecord(), $data, $get);
                } catch (ValidationException $failure) {
                    if (isset($failure->errors()['customer_id'])) {
                        Notification::make()->danger()->persistent()->title('Cliente indisponível')->body($failure->errors()['customer_id'][0])->send();
                        $action->halt();
                    }
                    throw FormErrors::forSchema($failure, $schema);
                }

                if ($record instanceof CustomerLocation) {
                    unset($this->locations[$record->customer_id]);
                }
                $value = $record instanceof Asset ? [...($get('asset_ids') ?? []), $record->id] : $record->id;
                $set($component->getName(), $value, shouldCallUpdatedHooks: true);
                Notification::make()->success()->title($success)->send();
            });
    }
}
