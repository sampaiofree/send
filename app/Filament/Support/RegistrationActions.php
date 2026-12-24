<?php

namespace App\Filament\Support;

use App\Actions\Registrations\CatalogRegistration;
use App\Actions\Registrations\RegisterFormOption;
use App\Actions\Registrations\RegistrationContext;
use App\Enums\AssetStatus;
use App\Enums\PermissionKey;
use App\Enums\ServiceClassification;
use App\Enums\ServiceCompatibility;
use App\Enums\ServiceExecutionMode;
use App\Filament\Resources\AssetResource;
use App\Filament\Resources\AssetTypeResource;
use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\ServiceCategoryResource;
use App\Filament\Resources\ServiceResource;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\CustomerLocation;
use App\Models\CustomerLocationType;
use App\Models\CustomerRequest;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\WorkOrder;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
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

    private ?Collection $locationTypes = null;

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
        return $this->services ??= Service::query()->where('active', true)->with('assetTypeLinks')->orderBy('name')
            ->get(['id', 'name', 'commercial_description', 'execution_modes', 'compatibility_mode', 'requires_asset', 'default_classification'])->keyBy('id');
    }

    public function plannedClassification(bool $request = false): Text
    {
        return Text::make(function ($state, Get $get, $livewire): string {
            $classification = $this->services()->get($state)?->default_classification;
            $record = $livewire->getRecord();
            $id = $get->integer('../id');

            // Requests and accepted plans retain the original hint for an unchanged service.
            $original = null;
            if ($id && $record instanceof CustomerRequest) {
                $original = $record->items->find($id);
            } elseif ($id && $record instanceof WorkOrder && $record->source_proposal_id) {
                $line = $record->draftRevision?->items->find($id);
                $original = $line?->source_proposal_item_id ? $line : null;
            }
            if ($original && $original->service_id === (int) $state) {
                $classification = ServiceClassification::tryFrom($original->classification_hint ?? '');
            }

            return 'Classificação prevista · '.($classification?->getLabel() ?? 'A confirmar');
        })->visible(fn ($state, $livewire) => ($request || ! empty($livewire->caseItemsOnly))
            && is_numeric($state) && $this->services()->has($state));
    }

    public function suggestedPrice(Get $get, ?CustomerRequest $request): ?string
    {
        $service = $this->services()->get($get('service_id'));
        if (! $service) {
            return null;
        }
        $source = $request?->items->find($get->integer('id'));
        if ($source?->service_id === $service->id) {
            return $source->suggested_price;
        }

        if (! $service->relationLoaded('classificationPrices')) {
            $ids = collect($get('../../items'))->pluck('service_id')->push($service->id)->filter()->all();
            $this->services()->only($ids)->loadMissing('classificationPrices');
        }

        return $service->suggestedPriceFor($service->default_classification?->value);
    }

    public function serviceItemLabel(array $state, ?int $index): string
    {
        $service = $this->services()->get($state['service_id'] ?? null);

        return implode(' · ', array_filter([
            'Item '.($index + 1),
            $service?->name ?? 'Serviço a definir',
            ServiceExecutionMode::tryFrom($state['planned_mode'] ?? '')?->getLabel(),
            filled($state['quantity'] ?? null) && ($state['kind'] ?? null) !== 'asset' ? 'Qtd. '.$state['quantity'] : null,
        ]));
    }

    public function compatibleTypes(?int $serviceId): Collection
    {
        $types = $this->types ??= AssetType::query()->where('active', true)->orderBy('name')->pluck('name', 'id');
        if ($serviceId === null) {
            return $types;
        }
        $service = $this->services()->get($serviceId);
        if (! $service?->requires_asset) {
            return collect();
        }

        return $service->compatibility_mode === ServiceCompatibility::All ? $types : $types->only($service->assetTypeLinks->pluck('asset_type_id')->all());
    }

    public function assets(?int $customerId, ?int $serviceId = null): Collection
    {
        if (! $customerId) {
            return collect();
        }

        return $this->activeAssets($customerId)->whereIn('asset_type_id', $this->compatibleTypes($serviceId)->keys())
            ->mapWithKeys(fn ($asset) => [$asset->id => implode(' · ', array_filter($asset->only('internal_code', 'name', 'tag', 'serial_number')))]);
    }

    public function assetTypeId(int $customerId, ?int $assetId): ?int
    {
        return $assetId ? $this->activeAssets($customerId)->get($assetId)?->asset_type_id : null;
    }

    private function activeAssets(int $customerId): Collection
    {
        return $this->assets[$customerId] ??= Asset::query()->where('customer_id', $customerId)
            ->where('status', AssetStatus::Active)->orderBy('internal_code')->get(['id', 'asset_type_id', 'internal_code', 'tag', 'name', 'serial_number'])->keyBy('id');
    }

    public function locationTypes(): Collection
    {
        return $this->locationTypes ??= CustomerLocationType::query()->orderBy('name')->get()->keyBy('id');
    }

    public function locations(?int $customerId, ?int $existingId = null): Collection
    {
        $locations = $this->locations[$customerId] ??= CustomerLocation::query()->where('customer_id', $customerId)
            ->orderBy('name')->orderBy('id')->get(['id', 'name', 'active']);

        return $locations->filter(fn ($location) => $location->active || $location->id === $existingId)
            ->mapWithKeys(fn ($location) => [$location->id => $location->name.($location->active ? '' : ' (inativa)')]);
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
            ->schema(fn (Schema $schema) => $schema->model(Customer::class)->components(CustomerResource::quickRegistrationFields())->columns(2));
    }

    public function contact(string|int $customerPath = 'customer_id'): Action
    {
        $customerId = fn (Get $get) => is_int($customerPath) ? $customerPath : $get($customerPath);

        return $this->drawer('registerContact', 'Cadastrar novo contato', Width::ExtraLarge, 'Contato cadastrado e selecionado',
            fn ($register, $actor, $data, Get $get) => $register->contact($actor, $this->context, (int) $customerId($get), $data))
            ->authorize(fn (Get $get) => $this->editableCustomer($customerId($get)) !== null)
            ->modalDescription(fn (Get $get) => 'O contato ficará cadastrado em '.$this->editableCustomer($customerId($get))?->legal_name.', mesmo se você descartar o formulário.')
            ->schema(fn (Schema $schema) => $schema->model(CustomerContact::class)->components(CustomerResource::contactFields()));
    }

    public function location(string|int $customerPath = 'customer_id'): Action
    {
        $customerId = fn (Get $get) => is_int($customerPath) ? $customerPath : $get($customerPath);

        return $this->drawer('registerLocation', 'Cadastrar unidade ou instalação', Width::TwoExtraLarge, 'Instalação cadastrada e selecionada',
            fn ($register, $actor, $data, Get $get) => $register->location($actor, $this->context, (int) $customerId($get), $data))
            ->authorize(fn (Get $get) => $this->editableCustomer($customerId($get)) !== null)
            ->modalDescription(fn (Get $get) => 'A instalação ficará cadastrada em '.$this->editableCustomer($customerId($get))?->legal_name.', mesmo se você descartar o formulário.')
            ->schema(fn (Schema $schema, Get $get) => $schema->model(CustomerLocation::class)->components(CustomerResource::locationFields(
                new CatalogRegistration(Customer::class, (int) $customerId($get), $this->context, (int) $customerId($get))
            )));
    }

    public function service(?Closure $itemType = null): Action
    {
        return $this->drawer('registerService', 'Cadastrar novo serviço', Width::ThreeExtraLarge, 'Serviço cadastrado e selecionado',
            fn ($register, $actor, $data) => $register->service($actor, $this->context, $data))
            ->tap($this->offerExisting(Service::class))
            ->authorize(Gate::allows('create', Service::class))
            ->modalDescription('Ao salvar, o serviço será selecionado neste item e continuará ativo no catálogo mesmo se você descartar o item.')
            ->schema(function (Schema $schema, Get $get, $livewire) use ($itemType) {
                $typeId = $itemType ? $itemType($get, $livewire) : null;
                $withoutEquipment = $itemType && $get('kind') === 'none';

                return ServiceResource::serviceForm(
                    $schema->model(Service::class), $this->context,
                    $typeId && $this->compatibleTypes(null)->has($typeId) ? (int) $typeId : null,
                    $withoutEquipment,
                );
            });
    }

    public function serviceCategory(): Action
    {
        return $this->drawer('registerServiceCategory', 'Cadastrar categoria de serviço', Width::Medium, 'Categoria cadastrada e selecionada',
            fn ($register, $actor, $data) => $register->serviceCategory($actor, $this->context, $data))
            ->tap($this->offerExisting(ServiceCategory::class))
            ->authorize(Gate::allows('create', ServiceCategory::class))
            ->modalDescription('A categoria ficará no catálogo mesmo se você descartar o serviço.')
            ->schema(fn (Schema $schema) => $schema->model(ServiceCategory::class)->components(ServiceCategoryResource::identificationFields(quick: true)));
    }

    public function locationType(): Action
    {
        return $this->drawer('registerLocationType', 'Cadastrar tipo de instalação', Width::Medium, 'Tipo de instalação cadastrado e selecionado',
            fn ($register, $actor, $data) => $register->locationType($actor, $this->context, $data))
            ->authorize(Gate::allows(PermissionKey::LocationCatalogManage->value))
            ->modalDescription('O tipo ficará no catálogo mesmo se você descartar a instalação.')
            ->schema([TextInput::make('name')->label('Nome do tipo de instalação')->required()->maxLength(160)]);
    }

    public function sector(?int $customerId = null): Action
    {
        return $this->drawer('createOption', 'Cadastrar setor', Width::Medium, 'Setor cadastrado',
            fn ($register, $actor, $data, Get $get) => $register->sector($actor, $this->context, $customerId ?? (int) $get('customer_id'), (int) $get('customer_location_id'), $data))
            ->visible(fn (Get $get) => filled($get('customer_location_id')))
            ->authorize(Gate::allows(PermissionKey::SectorCreate->value) || Gate::allows(PermissionKey::LocationCatalogManage->value))
            ->modalDescription('O setor ficará disponível para instalações do mesmo tipo mesmo se você descartar o equipamento.')
            ->schema([TextInput::make('name')->label('Nome do setor')->required()->maxLength(160)]);
    }

    public function assetType(?int $customerId = null, int|string|null $service = null): Action
    {
        $serviceId = fn (Get $get) => is_string($service) ? (int) $get($service) : $service;

        return $this->drawer('registerAssetType', 'Cadastrar tipo de equipamento', Width::Medium, 'Tipo de equipamento cadastrado',
            fn ($register, $actor, $data, Get $get) => $register->assetType($actor, $this->context, $customerId, $data, $serviceId($get)))
            ->tap($this->offerExisting(AssetType::class, fn () => $customerId, $serviceId))
            ->visible(fn (Get $get) => $service === null || $this->services()->get($serviceId($get))?->equipmentCompatibility() === ServiceCompatibility::All)
            ->authorize(Gate::allows('create', AssetType::class))
            ->modalDescription('O tipo ficará disponível para toda a empresa, mesmo se você descartar o formulário. Configure os campos técnicos depois em Tipos de Equipamentos e Instrumentos.')
            ->schema(fn (Schema $schema) => $schema->model(AssetType::class)->components(AssetTypeResource::identificationFields(quick: true)));
    }

    public function asset(string|Closure $customerPath = 'customer_id', ?string $servicePath = null, ?string $typePath = null): Action
    {
        $customerId = fn (Get $get) => $customerPath instanceof Closure ? $customerPath() : $get($customerPath);
        $serviceId = fn (Get $get) => $servicePath === null ? null : (int) $get($servicePath);

        return $this->drawer('registerAsset', 'Cadastrar novo equipamento', Width::ThreeExtraLarge, 'Equipamento cadastrado e selecionado',
            fn ($register, $actor, $data, Get $get) => $register->asset($actor, $this->context, (int) $customerId($get), $serviceId($get), $data))
            ->tap($this->offerExisting(Asset::class, $customerId, $serviceId))
            ->visible(fn (Get $get) => $customerId($get) && ($servicePath === null || $serviceId($get)))
            ->authorize(Gate::allows('create', Asset::class))
            ->modalHeading('Cadastrar equipamento')
            ->modalDescription('O equipamento ficará no cadastro do cliente mesmo se você descartar o formulário.')
            ->schema(fn (Schema $schema, Get $get) => AssetResource::basicForm(
                $schema->model(Asset::class),
                (int) $customerId($get),
                $serviceId($get),
                $typePath === null ? null : $get($typePath),
                $this->context,
            ));
    }

    private function offerExisting(string $model, ?Closure $customerId = null, ?Closure $serviceId = null): Closure
    {
        return function (Action $drawer) use ($model, $customerId, $serviceId) {
            $drawer->registerModalActions([
                Action::make('reuseRegistration')->cancelParentActions($drawer->getName())
                    ->action(function (Action $action, Action $parentAction, array $arguments, RegisterFormOption $register) use ($model, $customerId, $serviceId) {
                        $component = $parentAction->getSchemaComponent();
                        $get = $component->makeGetUtility();
                        $id = $arguments['id'] ?? null;
                        try {
                            $record = is_numeric($id) ? $register->existing(
                                Filament::auth()->user(), $this->context, $model, (int) $id,
                                $customerId ? $customerId($get) : null, $serviceId ? $serviceId($get) : null,
                            ) : null;
                        } catch (ValidationException) {
                            $record = null;
                        }
                        if (! $record || ($record instanceof Service && ! isset($component->getOptions()[$record->id]))) {
                            Notification::make()->danger()->persistent()->title('Registro indisponível')
                                ->body('Confira o cadastro e selecione outra opção.')->send();
                            $action->cancelParentActions(false)->cancel();
                        }
                        self::select($component, $record->id);
                        Notification::make()->success()->title('Cadastro existente selecionado')->send();
                    }),
            ]);
        };
    }

    private static function select(Select $component, int $id): void
    {
        $state = $component->getState();
        if ($component->isMultiple() ? in_array($id, (array) $state) : (int) $state === $id) {
            return;
        }
        $value = $component->isMultiple() ? [...($state ?? []), $id] : $id;
        // Programmatic selections need the same previous state as browser changes.
        $component->getLivewire()->updatingInteractsWithSchemas($component->getStatePath());
        $component->makeSetUtility()($component->getName(), $value, shouldCallUpdatedHooks: true);
    }

    private function drawer(string $name, string $label, Width $width, string $success, Closure $save): Action
    {
        return DrawerDiscard::protect(
            Action::make($name)->label($label)->link()->icon('heroicon-m-plus')->slideOver()->modalWidth($width)
                ->modalHeading($label)->modalSubmitActionLabel('Salvar e selecionar'),
            'Descartar este cadastro?',
            'Os dados deste painel serão perdidos. Os demais campos do formulário serão mantidos.',
            'Descartar cadastro',
        )
            ->action(function (Action $action, Select $component, Get $get, Schema $schema, array $data, RegisterFormOption $register) use ($save, $success) {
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
                if ($record instanceof CustomerLocationType) {
                    $this->locationTypes = null;
                }
                if ($record instanceof AssetType) {
                    $this->types = null;
                }

                self::select($component, $record->id);
                Notification::make()->success()->title($success)->send();
            });
    }
}
