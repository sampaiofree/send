<?php

namespace App\Filament\Support;

use App\Actions\Registrations\RegisterFormOption;
use App\Actions\Registrations\RegistrationContext;
use App\Enums\AssetStatus;
use App\Enums\ServiceCompatibility;
use App\Filament\Resources\AssetResource;
use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\ServiceResource;
use App\Models\Asset;
use App\Models\AssetType;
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

    private array $contacts = [];

    private array $editableCustomers = [];

    private array $assets = [];

    private ?Collection $services = null;

    private ?Collection $types = null;

    public function __construct(private readonly RegistrationContext $context) {}

    public function customers(): Collection
    {
        return Customer::query()->where('active', true)->orderBy('legal_name')->pluck('legal_name', 'id');
    }

    public function contacts(?int $customerId): Collection
    {
        return $this->contacts[$customerId] ??= CustomerContact::query()->where('active', true)
            ->where('customer_id', $customerId)->orderBy('name')->orderBy('id')->pluck('name', 'id');
    }

    public function services(): Collection
    {
        return $this->services ??= Service::query()->where('active', true)->with('assetTypeLinks')->orderBy('name')->get()->keyBy('id');
    }

    public function compatibleTypes(?int $serviceId): Collection
    {
        $types = $this->types ??= AssetType::query()->where('active', true)->orderBy('name')->pluck('name', 'id');
        if ($serviceId === null) {
            return $types;
        }
        $service = $this->services()->get($serviceId);
        if (! $service) {
            return collect();
        }

        return $service->compatibility_mode === ServiceCompatibility::All ? $types : $types->only($service->assetTypeLinks->pluck('asset_type_id')->all());
    }

    public function assets(?int $customerId, ?int $serviceId = null): Collection
    {
        if (! $customerId) {
            return collect();
        }
        $assets = $this->assets[$customerId] ??= Asset::query()->where('customer_id', $customerId)
            ->where('status', AssetStatus::Active)->orderBy('internal_code')->get(['id', 'asset_type_id', 'internal_code', 'tag', 'name', 'serial_number']);

        return $assets->whereIn('asset_type_id', $this->compatibleTypes($serviceId)->keys())
            ->mapWithKeys(fn ($asset) => [$asset->id => implode(' · ', array_filter($asset->only('internal_code', 'name', 'tag', 'serial_number')))]);
    }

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
            fn ($register, $actor, $data) => $register->customer($actor, $this->context, $data))
            ->authorize(Gate::allows('create', Customer::class))
            ->modalDescription('O cliente ficará cadastrado mesmo se você descartar o formulário. Você poderá completar os dados em Clientes.')
            ->schema(fn (Schema $schema) => $schema->model(Customer::class)->components(CustomerResource::identificationFields())->columns(2));
    }

    public function contact(string $customerPath = 'customer_id'): Action
    {
        return $this->drawer('registerContact', 'Cadastrar novo contato', Width::ExtraLarge, 'Contato cadastrado e selecionado',
            fn ($register, $actor, $data, Get $get) => $register->contact($actor, $this->context, (int) $get($customerPath), $data))
            ->authorize(fn (Get $get) => $this->editableCustomer($get($customerPath)) !== null)
            ->modalDescription(fn (Get $get) => 'O contato ficará cadastrado em '.$this->editableCustomer($get($customerPath))?->legal_name.', mesmo se você descartar o formulário.')
            ->schema(fn (Schema $schema) => $schema->model(CustomerContact::class)->components(CustomerResource::contactFields()));
    }

    public function location(string $customerPath = 'customer_id'): Action
    {
        return $this->drawer('registerLocation', 'Cadastrar novo endereço', Width::TwoExtraLarge, 'Endereço cadastrado e selecionado',
            fn ($register, $actor, $data, Get $get) => $register->location($actor, $this->context, (int) $get($customerPath), $data))
            ->authorize(fn (Get $get) => $this->editableCustomer($get($customerPath)) !== null)
            ->modalDescription(fn (Get $get) => 'O endereço ficará cadastrado em '.$this->editableCustomer($get($customerPath))?->legal_name.', mesmo se você descartar o formulário.')
            ->schema(fn (Schema $schema) => $schema->model(CustomerLocation::class)->components(CustomerResource::locationFields()));
    }

    public function service(): Action
    {
        return $this->drawer('registerService', 'Cadastrar novo serviço', Width::ThreeExtraLarge, 'Serviço cadastrado e selecionado',
            fn ($register, $actor, $data) => $register->service($actor, $this->context, $data))
            ->authorize(Gate::allows('create', Service::class))
            ->modalDescription('O serviço ficará ativo no catálogo mesmo se você descartar o formulário.')
            ->schema(fn (Schema $schema) => ServiceResource::form($schema->model(Service::class)));
    }

    public function asset(string $customerPath = 'customer_id', ?string $servicePath = null, ?string $typePath = null): Action
    {
        $serviceId = fn (Get $get) => $servicePath === null ? null : (int) $get($servicePath);

        return $this->drawer('registerAsset', 'Cadastrar novo equipamento', Width::ThreeExtraLarge, 'Equipamento cadastrado e selecionado',
            fn ($register, $actor, $data, Get $get) => $register->asset($actor, $this->context, (int) $get($customerPath), $serviceId($get), $data))
            ->visible(fn (Get $get) => $get($customerPath) && ($servicePath === null || $serviceId($get)))
            ->authorize(Gate::allows('create', Asset::class))
            ->modalHeading('Cadastrar equipamento')
            ->modalDescription('O equipamento ficará no cadastro do cliente mesmo se você descartar o formulário.')
            ->schema(fn (Schema $schema, Get $get) => AssetResource::basicForm(
                $schema->model(Asset::class),
                (int) $get($customerPath),
                $this->compatibleTypes($serviceId($get))->all(),
                $typePath === null ? null : $get($typePath),
            ));
    }

    private function drawer(string $name, string $label, Width $width, string $success, Closure $save): Action
    {
        return Action::make($name)->label($label)->link()->icon('heroicon-m-plus')
            ->slideOver()->modalWidth($width)->modalHeading($label)
            ->modalSubmitActionLabel('Salvar e selecionar')->closeModalByClickingAway(false)->unsavedChangesAlert()
            // Cancel, Escape and the close button must protect the drawer independently of the host form.
            ->modalCancelAction(fn (Action $action) => $action->alpineClickHandler("\$dispatch('close-modal')"))
            ->extraModalWindowAttributes(fn (Action $action) => [
                'x-data' => '{ registrationIndex: '.(int) $action->getNestingIndex().', initialRegistration: null }',
                'x-init' => 'initialRegistration = JSON.stringify($wire.mountedActions[registrationIndex]?.data)',
                'x-on:close-modal.stop' => <<<'JS'
                    initialRegistration === JSON.stringify($wire.mountedActions[registrationIndex]?.data)
                        ? close()
                        : $wire.mountAction('discardRegistration')
                    JS,
            ], merge: true)
            ->registerModalActions([
                Action::make('discardRegistration')->requiresConfirmation()->color('danger')
                    ->modalHeading('Descartar este cadastro?')
                    ->modalDescription('Os dados deste painel serão perdidos. Os demais campos do formulário serão mantidos.')
                    ->modalSubmitActionLabel('Descartar cadastro')->modalCancelActionLabel('Continuar editando')
                    ->cancelParentActions($name)->action(fn () => null),
            ])
            ->action(function (Action $action, Select $component, Get $get, Set $set, Schema $schema, array $data, RegisterFormOption $register) use ($save, $success) {
                try {
                    $record = $save($register, Filament::auth()->user(), $data, $get);
                } catch (ValidationException $failure) {
                    if (isset($failure->errors()['customer_id'])) {
                        Notification::make()->danger()->persistent()->title('Cliente indisponível')->body($failure->errors()['customer_id'][0])->send();
                        $action->halt();
                    }
                    throw FormErrors::forSchema($failure, $schema);
                }

                if ($record instanceof CustomerContact) {
                    unset($this->contacts[$record->customer_id]);
                }
                if ($record instanceof CustomerLocation) {
                    unset($this->locations[$record->customer_id]);
                }
                if ($record instanceof Service && $this->services !== null) {
                    $this->services->put($record->id, $record->load('assetTypeLinks'));
                }
                if ($record instanceof Asset) {
                    unset($this->assets[$record->customer_id]);
                }

                $value = $component->isMultiple() ? [...($component->getState() ?? []), $record->id] : $record->id;
                $set($component->getName(), $value, shouldCallUpdatedHooks: true);
                Notification::make()->success()->title($success)->send();
            });
    }
}
