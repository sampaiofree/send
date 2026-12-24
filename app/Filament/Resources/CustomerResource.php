<?php

namespace App\Filament\Resources;

use App\Actions\Registrations\CatalogRegistration;
use App\Actions\Registrations\RegistrationContext;
use App\Enums\CustomerLocationType as Classification;
use App\Enums\CustomerPersonType;
use App\Filament\Resources\CustomerResource\Pages\CreateCustomer;
use App\Filament\Resources\CustomerResource\Pages\EditCustomer;
use App\Filament\Resources\CustomerResource\Pages\ListCustomers;
use App\Filament\Resources\CustomerResource\Pages\ViewCustomer;
use App\Filament\Resources\CustomerResource\RelationManagers\AssetsRelationManager;
use App\Filament\Resources\CustomerResource\RelationManagers\ContactsRelationManager;
use App\Filament\Resources\CustomerResource\RelationManagers\LocationsRelationManager;
use App\Filament\Support\FormErrors;
use App\Filament\Support\OptionalSection;
use App\Filament\Support\PhoneFields;
use App\Filament\Support\Progressive;
use App\Filament\Support\RegistrationActions;
use App\Models\Customer;
use App\Services\Customers\PhoneNumbers;
use App\Services\Customers\TaxIdentifier;
use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static ?string $slug = 'customers';

    protected static ?string $modelLabel = 'cliente';

    protected static ?string $pluralModelLabel = 'Clientes';

    protected static ?string $navigationLabel = 'Clientes';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?string $recordTitleAttribute = 'legal_name';

    public static function form(Schema $schema, bool $includeRelations = true): Schema
    {
        $identification = $schema->getLivewire() instanceof ListCustomers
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
            ...($includeRelations ? self::newRelations() : []),
            self::notesSection(),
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
            ])->icons(['company' => 'heroicon-o-building-office-2', 'individual' => 'heroicon-o-user'])->inline()->columnSpanFull()->default(CustomerPersonType::Company->value)->required()->live(),
            TextInput::make('legal_name')->label(fn (Get $get) => self::isIndividual($get) ? 'Nome completo' : 'Razão social')->required()->maxLength(255),
            self::taxIdentifierField(),
            TextInput::make('email')->tap(Progressive::after('legal_name'))->label('E-mail')->placeholder('contato@empresa.com.br')->email()->maxLength(255)->columnSpanFull(),
        ];
    }

    private static function isIndividual(Get $get): bool
    {
        return in_array($get('person_type'), [CustomerPersonType::Individual, CustomerPersonType::Individual->value], true);
    }

    private static function taxIdentifierField(): TextInput
    {
        $legacyCompanyDocument = fn (?Customer $record): ?string => preg_match('/[A-Z]/', $record?->tax_id ?? '') ? $record->tax_id : null;

        return TextInput::make('tax_id')
            ->label(fn (Get $get) => self::isIndividual($get) ? 'CPF' : 'CNPJ')
            ->hintIcon('heroicon-o-question-mark-circle', tooltip: 'O documento ajuda a distinguir clientes com nomes parecidos.')->inputMode('numeric')
            ->mask(fn (Get $get, ?Customer $record) => ! self::isIndividual($get) && $legacyCompanyDocument($record) !== null
                ? null : str_repeat('9', self::isIndividual($get) ? 11 : 14))
            ->length(fn (Get $get) => self::isIndividual($get) ? 11 : 14)
            ->regex(function (Get $get, ?Customer $record) use ($legacyCompanyDocument): string {
                $legacy = $legacyCompanyDocument($record);
                if (! self::isIndividual($get) && $legacy !== null) {
                    return '/^(?:[0-9]+|'.preg_quote($legacy, '/').')$/D';
                }

                return '/^[0-9]+$/D';
            })
            ->validationMessages([
                'regex' => 'Informe somente números.',
                'size' => 'Informe exatamente :size dígitos.',
            ])
            ->helperText(fn (Get $get) => self::isIndividual($get)
                ? 'Opcional. Informe os 11 dígitos do CPF.' : 'Opcional. Informe os 14 dígitos do CNPJ.');
    }

    public static function contactFields(): array
    {
        return [
            TextInput::make('name')->label('Nome do contato')->required()->maxLength(255),
            TextInput::make('position')->tap(Progressive::after('name'))->label('Cargo / função')->maxLength(120),
            TextInput::make('email')->tap(Progressive::after('name'))->label('E-mail')->email()->maxLength(255),
            PhoneFields::make()->tap(Progressive::after('name')),
            Textarea::make('notes')->tap(Progressive::after('name'))->label('Observações')->rows(3)->maxLength(10000)->columnSpanFull(),
        ];
    }

    public static function locationFields(?RegistrationContext $context = null): array
    {
        $registrations = new RegistrationActions($context ?? new CatalogRegistration(Customer::class));
        $types = $registrations->locationTypes(...);
        $isVessel = fn (Get $get): bool => $types()->get((int) $get('customer_location_type_id'))?->type === Classification::Vessel;

        return [
            Section::make('Identificação')->compact()->columnSpanFull()->schema([
                Select::make('customer_location_type_id')->label('Tipo de instalação')->required()->searchable()->live()
                    ->belowContent($registrations->locationType())
                    ->options(fn (Get $get) => $types()
                        ->filter(fn ($type) => $type->active || $type->id === (int) $get('customer_location_type_id'))
                        ->map(fn ($type) => $type->name.($type->active ? '' : ' (inativo)')))
                    ->default(fn () => $types()->where('active', true)->firstWhere('code', 'site')?->id),
                TextInput::make('name')->label(fn (Get $get) => $isVessel($get) ? 'Nome da embarcação' : 'Nome da unidade ou instalação')
                    ->helperText(fn (Get $get) => $isVessel($get)
                        ? 'Ex.: Navio Esmeralda.'
                        : 'Ex.: Matriz, Filial Vitória, Unidade Industrial ou nome da embarcação.')
                    ->required()->maxLength(255),
            ]),
            Section::make('Dados da embarcação')->icon('heroicon-o-lifebuoy')->compact()->columnSpanFull()->columns(2)->visible($isVessel)->schema([
                TextInput::make('vessel_type')->label('Tipo de embarcação')->maxLength(160),
                TextInput::make('imo_number')->label('Número IMO da embarcação')->maxLength(160),
            ]),
            OptionalSection::make('Endereço da instalação (opcional)', 'heroicon-o-map-pin', ['address'])->tap(Progressive::after('name'))->columnSpanFull()->columns(2)
                ->statePath('address')->schema(self::addressFields()),
            OptionalSection::make('Contato no local (opcional)', 'heroicon-o-user', ['responsible_name', 'phone', 'email'])->tap(Progressive::after('name'))->columnSpanFull()->columns(2)->schema([
                TextInput::make('responsible_name')->label('Nome do responsável no local')->maxLength(160)->columnSpanFull(),
                TextInput::make('phone')->label('Telefone de contato')->tel()->maxLength(160),
                TextInput::make('email')->label('E-mail de contato')->email()->maxLength(255),
            ]),
            Section::make('Informações complementares')->tap(Progressive::after('name'))->compact()->columnSpanFull()
                ->collapsible()->collapsed(fn (Get $get) => blank($get('external_code')) && blank($get('notes')))
                ->schema([
                    TextInput::make('external_code')->label('Código da instalação no cliente (opcional)')->maxLength(160)
                        ->helperText('Informe apenas se o cliente possuir uma identificação interna para esta unidade.')->placeholder('UBU-001'),
                    Textarea::make('notes')->label('Observações sobre o local')->placeholder('Acesso pela portaria 2.')->rows(3)->maxLength(10000),
                ]),
        ];
    }

    public static function addressFields(): array
    {
        return [
            TextInput::make('postal_code')->label('CEP / código postal')->maxLength(20),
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
            Section::make('Acesso ao portal')->visible(fn (Customer $record) => Gate::allows('managePortal', $record))->schema([
                View::make('filament.customers.portal-access')->viewData(function (Customer $record): array {
                    Gate::authorize('managePortal', $record);

                    return [
                        'customer' => $record,
                        'activeLink' => $record->portalUsers()->where('status', 'active')->with('user')->first(),
                        'pendingInvite' => $record->portalInvites()->whereNull('claimed_at')->whereNull('revoked_at')->where('expires_at', '>', now())->latest('id')->first(),
                        'hasHistory' => $record->portalUsers()->exists(),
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
        $data['new_contacts'] = [];
        $data['new_locations'] = [];

        return $data;
    }

    public static function formErrors(ValidationException $failure, array $state = [], string $path = 'data'): ValidationException
    {
        return FormErrors::map($failure, $state, $path);
    }

    public static function getRelations(): array
    {
        return [ContactsRelationManager::class, LocationsRelationManager::class, AssetsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'create' => CreateCustomer::route('/create'),
            'view' => ViewCustomer::route('/{record}'),
            'edit' => EditCustomer::route('/{record}/edit'),
        ];
    }
}
