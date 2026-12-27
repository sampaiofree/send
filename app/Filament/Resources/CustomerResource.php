<?php

namespace App\Filament\Resources;

use App\Enums\CustomerPersonType;
use App\Filament\Resources\CustomerResource\Pages\CreateCustomer;
use App\Filament\Resources\CustomerResource\Pages\CustomerRetention;
use App\Filament\Resources\CustomerResource\Pages\EditCustomer;
use App\Filament\Resources\CustomerResource\Pages\ListCustomers;
use App\Filament\Resources\CustomerResource\Pages\ViewCustomer;
use App\Filament\Resources\CustomerResource\RelationManagers\AssetsRelationManager;
use App\Filament\Resources\CustomerResource\RelationManagers\ContactsRelationManager;
use App\Filament\Resources\CustomerResource\RelationManagers\LocationsRelationManager;
use App\Filament\Support\FormErrors;
use App\Filament\Support\OptionalSection;
use App\Filament\Support\PhoneFields;
use App\Filament\Support\PostalCodeField;
use App\Filament\Support\Progressive;
use App\Filament\Support\RegistrationFields;
use App\Models\Customer;
use App\Models\CustomerLocation;
use App\Services\Customers\PhoneNumbers;
use App\Services\Customers\TaxIdentifier;
use App\Services\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

use function Filament\Support\original_request;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static ?string $slug = 'customers';

    protected static ?string $modelLabel = 'cliente';

    protected static ?string $pluralModelLabel = 'Clientes';

    protected static ?string $navigationLabel = 'Clientes';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?string $recordTitleAttribute = 'legal_name';

    public const SEGMENTS = [
        'inactive_6_12' => 'Sem serviço há 6 a menos de 12 meses',
        'inactive_12_24' => 'Sem serviço há 12 a 24 meses',
        'inactive_over_24' => 'Sem serviço há mais de 24 meses',
        'awaiting_proposal' => 'Aguardando proposta',
        'in_service' => 'Em atendimento',
        'served' => 'Atendidos',
        'never_hired' => 'Nunca contrataram',
    ];

    public static function getNavigationItems(): array
    {
        $items = parent::getNavigationItems();
        if (CustomerRetention::canAccess()) {
            $base = static::getRouteBaseName();
            $items[0]->childItems([
                NavigationItem::make('Lista de clientes')
                    ->url(static::getUrl('index'))
                    ->activeWhen(fn () => original_request()->routeIs("$base.index", "$base.create", "$base.view", "$base.edit")),
                NavigationItem::make('Retenção de clientes')
                    ->url(static::getUrl('retention'))
                    ->activeWhen(fn () => original_request()->routeIs("$base.retention")),
            ]);
        }

        return $items;
    }

    public static function listKey(): string
    {
        return 'customers.'.app(TenantContext::class)->modeStamp();
    }

    public static function listUrl(): string
    {
        $state = session()->get(static::listKey(), []);

        return static::getUrl('index', is_array($state) ? static::listParameters($state) : []);
    }

    public static function listParameters(array $state): array
    {
        $params = [];
        $search = $state['search'] ?? null;
        if (is_string($search) && filled($search)) {
            $params['search'] = $search;
        }

        $type = data_get($state, 'filters.person_type.value');
        if (is_string($type) && CustomerPersonType::tryFrom($type)) {
            $params['filters']['person_type']['value'] = $type;
        }

        $active = data_get($state, 'filters.active.value');
        if (in_array($active, [0, 1, '0', '1'], true)) {
            $params['filters']['active']['value'] = (string) $active;
        }

        $segment = data_get($state, 'filters.segment.value');
        if (is_string($segment) && isset(self::SEGMENTS[$segment]) && CustomerRetention::canAccess()) {
            $params['filters']['segment']['value'] = $segment;
        }

        $sort = $state['sort'] ?? null;
        if (is_string($sort) && preg_match('/^(legal_name|email|tax_id|active)(:asc|:desc)?$/D', $sort)) {
            $params['sort'] = $sort;
        }

        $page = filter_var($state['page'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2]]);
        if ($page !== false) {
            $params['page'] = $page;
        }

        return $params;
    }

    public static function form(Schema $schema, bool $includeRelations = true, bool $drawer = false): Schema
    {
        $editing = $schema->getRecord() instanceof Customer;
        $identification = $drawer
            ? Group::make()
            : Section::make('Identificação')->icon('heroicon-o-user')->compact();

        return $schema->components([
            $identification->schema([
                ...self::identificationFields(),
                PhoneFields::make()->tap(Progressive::after('legal_name')),
            ])->columns(2)->columnSpanFull(),
            OptionalSection::make('Endereço principal', 'heroicon-o-map-pin', ['primary_address'])->tap(Progressive::after('legal_name'))
                ->description(fn (Get $get) => self::addressSummary((array) $get('primary_address')))->schema([
                    Group::make(self::addressFields())->statePath('primary_address')->columns(2),
                ])->columnSpanFull(),
            ...($includeRelations && ! $editing ? self::newRelations() : []),
            self::notesSection(),
            ...($includeRelations && $editing ? [self::relatedRecords($drawer)] : []),
        ]);
    }

    private static function relatedRecords(bool $drawer): Section
    {
        $link = fn (string $section, string $label, string $icon) => Action::make('open_'.$section)
            ->label($label)->icon($icon)->button()->outlined()->color('gray')->openUrlInNewTab($drawer)
            ->url(fn (Customer $record) => self::getUrl('view', ['record' => $record, 'aba' => $section]));

        return Section::make()->compact()->columnSpanFull()->columns(2)
            ->extraAttributes(['class' => 'customer-related-records'])
            ->schema([
                TextEntry::make('contact_names')->label('Pessoas de contato')
                    ->state(fn (Customer $record) => $record->contacts()->orderBy('name')->pluck('name')->all())
                    ->listWithLineBreaks()->limitList(3)->expandableLimitedList()->placeholder('Nenhum contato cadastrado')
                    ->belowContent($link('contatos', 'Gerenciar contatos', 'heroicon-m-users')),
                TextEntry::make('location_names')->label('Unidades e instalações')
                    ->state(fn (Customer $record) => $record->locations()
                        ->when($record->primary_location_id, fn ($query, $id) => $query->whereKeyNot($id))
                        ->orderBy('name')->pluck('name')->all())
                    ->listWithLineBreaks()->limitList(3)->expandableLimitedList()->placeholder('Nenhuma unidade adicional')
                    ->belowContent($link('unidades', 'Gerenciar unidades', 'heroicon-m-building-office-2')),
            ]);
    }

    private static function newRelations(): array
    {
        return [
            OptionalSection::make('Pessoas de contato', 'heroicon-o-users', ['new_contacts'])->tap(Progressive::after('legal_name'))
                ->description(fn (Get $get) => self::names($get('new_contacts')))->schema([
                    Repeater::make('new_contacts')->hiddenLabel()->schema(self::contactFields())
                        ->columns(2)->defaultItems(0)->addActionLabel('Adicionar contato')->addActionAlignment(Alignment::Start)->reorderable(false)
                        ->collapsible()->itemLabel(fn (array $state): ?string => $state['name'] ?? null),
                ]),
            OptionalSection::make('Unidades e instalações', 'heroicon-o-building-office-2', ['new_locations'])->tap(Progressive::after('legal_name'))
                ->description(fn (Get $get) => self::names($get('new_locations')))->schema([
                    Repeater::make('new_locations')->hiddenLabel()->schema(self::locationFields())
                        ->columns(2)->defaultItems(0)->addActionLabel('Adicionar unidade ou instalação')->addActionAlignment(Alignment::Start)->reorderable(false)
                        ->collapsible()->itemLabel(fn (array $state): ?string => $state['name'] ?? null),
                ]),
        ];
    }

    private static function names(?array $rows): string
    {
        $names = collect($rows)->pluck('name')->filter(fn ($name) => filled($name));

        return $names->take(2)->implode(' · ').($names->count() > 2 ? ' +'.($names->count() - 2) : '');
    }

    private static function notesSection(): Section
    {
        return OptionalSection::make('Nome fantasia e observações', 'heroicon-o-pencil-square', ['trade_name', 'notes'])->tap(Progressive::after('legal_name'))
            ->description(fn (Get $get) => filled($get('trade_name')) ? $get('trade_name') : (filled($get('notes')) ? 'Com observações' : null))->schema([
                TextInput::make('trade_name')->label('Nome fantasia')->maxLength(255),
                Textarea::make('notes')->label('Observações')->rows(2)->maxLength(10000)->columnSpanFull(),
            ]);
    }

    public static function quickRegistrationFields(): array
    {
        return [
            ...self::identificationFields(),
            PhoneFields::make()->label('Telefones do cliente')->tap(Progressive::after('legal_name')),
            self::notesSection(),
        ];
    }

    private static function identificationFields(): array
    {
        return [
            ToggleButtons::make('person_type')->label('Tipo de pessoa')->options([
                CustomerPersonType::Company->value => CustomerPersonType::Company->getLabel(),
                CustomerPersonType::Individual->value => CustomerPersonType::Individual->getLabel(),
            ])->icons(['company' => 'heroicon-o-building-office-2', 'individual' => 'heroicon-o-user'])
                ->extraAttributes(['class' => 'send-choice'])->inline()->columnSpanFull()->default(CustomerPersonType::Company->value)->required()->live(),
            TextInput::make('legal_name')->label(fn (Get $get) => self::isIndividual($get) ? 'Nome completo' : 'Razão social')->required()->maxLength(255),
            RegistrationFields::taxIdentifier(),
            RegistrationFields::email()->tap(Progressive::after('legal_name'))->columnSpanFull(),
        ];
    }

    private static function isIndividual(Get $get): bool
    {
        return in_array($get('person_type'), [CustomerPersonType::Individual, CustomerPersonType::Individual->value], true);
    }

    public static function contactFields(): array
    {
        return [
            TextInput::make('name')->label('Nome do contato')->required()->maxLength(255),
            TextInput::make('position')->tap(Progressive::after('name'))->label('Cargo / função')->maxLength(120),
            RegistrationFields::email()->tap(Progressive::after('name')),
            PhoneFields::make()->tap(Progressive::after('name')),
            Textarea::make('notes')->tap(Progressive::after('name'))->label('Observações')->rows(3)->maxLength(10000)->columnSpanFull(),
        ];
    }

    public static function locationFields(): array
    {
        // Share the tenant's suggestions across the rows of this form only.
        $suggestions = null;

        return [
            TextInput::make('type_name')->label('Tipo de instalação')->required()->maxLength(160)
                ->placeholder('Escolha ou digite um tipo')
                ->view('filament.customers.location-type')
                ->datalist(static function () use (&$suggestions): array {
                    return $suggestions ??= CustomerLocation::query()
                        ->distinct()->orderBy('type_name')->limit(100)->pluck('type_name')
                        ->merge(['Embarcação', 'Unidade industrial', 'Plataforma', 'Filial', 'Hospital', 'Laboratório'])
                        ->unique(fn (string $type) => mb_strtolower($type))->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
                }),
            TextInput::make('name')->label('Nome da unidade ou instalação')->required()->maxLength(255)
                ->placeholder('Ex.: Navio Esmeralda ou Filial Vitória'),
            Section::make('Endereço da instalação (opcional)')->icon('heroicon-o-map-pin')->compact()->columnSpanFull()->columns(2)
                ->statePath('address')->schema(self::addressFields()),
        ];
    }

    public static function addressFields(): array
    {
        return [
            RegistrationFields::postalCode(PostalCodeField::make()),
            TextInput::make('country')->label('País')->maxLength(80),
            TextInput::make('street')->label('Rua, avenida ou outro logradouro')->maxLength(255),
            TextInput::make('number')->label('Número')->maxLength(40),
            TextInput::make('complement')->label('Complemento')->maxLength(120),
            TextInput::make('district')->label('Bairro')->maxLength(120),
            TextInput::make('city')->label('Cidade')->maxLength(120),
            TextInput::make('state')->label('Estado / UF')->maxLength(60),
        ];
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Dados cadastrais')->schema([
                TextEntry::make('person_type')->label('Tipo de pessoa'),
                TextEntry::make('active')->label('Situação')->badge()->formatStateUsing(fn ($state) => $state ? 'Ativo' : 'Inativo')->color(fn ($state) => $state ? 'success' : 'gray'),
                TextEntry::make('legal_name')->label(fn (Customer $record) => $record->person_type === CustomerPersonType::Individual ? 'Nome completo' : 'Razão social'),
                TextEntry::make('trade_name')->label('Nome fantasia')->placeholder('—'),
                TextEntry::make('tax_id')->label('CPF / CNPJ')->formatStateUsing(fn ($state) => TaxIdentifier::format($state))->placeholder('—'),
                TextEntry::make('email')->label('E-mail')->placeholder('—'),
                TextEntry::make('phones')->label('Telefones')->state(fn (Customer $record) => PhoneNumbers::display($record->phones, $record->phone))->listWithLineBreaks()->placeholder('—'),
                TextEntry::make('notes')->label('Observações')->placeholder('—')->columnSpanFull(),
            ])->columns(3)->columnSpanFull(),
            Section::make('Endereço principal')->schema([
                TextEntry::make('primary_address')->label('Endereço principal')->hiddenLabel()
                    ->state(fn (Customer $record): string => self::addressSummary($record->primaryLocation?->address))
                    ->placeholder('Endereço principal não informado.')->columnSpanFull(),
            ])->columnSpanFull(),
        ]);
    }

    public static function portalInfolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Acesso ao portal')->visible(fn (Customer $record) => Gate::allows('managePortal', $record))->schema([
                View::make('filament.customers.portal-access')->viewData(function (Customer $record): array {
                    Gate::authorize('managePortal', $record);

                    return [
                        'customer' => $record,
                        'contactsUrl' => self::getUrl('view', ['record' => $record, 'aba' => 'contatos']),
                    ];
                }),
            ])->columnSpanFull(),
        ]);
    }

    public static function addressSummary(?array $address): string
    {
        $address ??= [];
        $street = implode(', ', array_filter([$address['street'] ?? null, $address['number'] ?? null, $address['complement'] ?? null], fn ($value) => filled($value)));
        $city = implode(' / ', array_filter([$address['city'] ?? null, $address['state'] ?? null], fn ($value) => filled($value)));

        return implode(' · ', array_filter([$street, $address['district'] ?? null, $city, $address['postal_code'] ?? null, $address['country'] ?? null], fn ($value) => filled($value)));
    }

    public static function editData(Customer $customer, array $data): array
    {
        $data['phones'] = PhoneNumbers::formValues($customer->phones, $customer->phone);
        $data['primary_address'] = $customer->primaryLocation?->address ?? [];

        return $data;
    }

    public static function formErrors(ValidationException $failure, array $state = [], string $path = 'data'): ValidationException
    {
        return FormErrors::map($failure, $state, $path);
    }

    public static function getRelations(): array
    {
        return [
            'contatos' => ContactsRelationManager::class,
            'unidades' => LocationsRelationManager::class,
            'equipamentos' => AssetsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'retention' => CustomerRetention::route('/retention'),
            'create' => CreateCustomer::route('/create'),
            'view' => ViewCustomer::route('/{record}'),
            'edit' => EditCustomer::route('/{record}/edit'),
        ];
    }
}
