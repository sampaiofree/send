<?php

namespace App\Filament\Resources;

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
use App\Filament\Support\PhoneFields;
use App\Models\Customer;
use App\Models\CustomerLocationType;
use App\Services\Customers\PhoneNumbers;
use App\Services\Customers\TaxIdentifier;
use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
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

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identificação')->schema(self::identificationFields())->columns(2)->columnSpanFull(),
            Section::make('Endereço principal')->schema([
                Group::make(self::addressFields())->statePath('primary_address')->columns(2),
            ])->columnSpanFull(),
            Section::make('Adicionar contatos')->schema([
                Repeater::make('new_contacts')->hiddenLabel()->schema(self::contactFields())
                    ->columns(2)->defaultItems(0)->addActionLabel('Adicionar contato')->addActionAlignment(Alignment::Start)->reorderable(false)
                    ->collapsible()->itemLabel(fn (array $state): ?string => $state['name'] ?? null),
            ])->collapsible()->collapsed()->columnSpanFull(),
            Section::make('Adicionar endereços e instalações')->schema([
                Repeater::make('new_locations')->hiddenLabel()->schema(self::locationFields())
                    ->columns(2)->defaultItems(0)->addActionLabel('Adicionar endereço ou instalação')->addActionAlignment(Alignment::Start)->reorderable(false)
                    ->collapsible()->itemLabel(fn (array $state): ?string => $state['name'] ?? null),
            ])->collapsible()->collapsed()->columnSpanFull(),
        ]);
    }

    public static function identificationFields(): array
    {
        return [
            Select::make('person_type')->label('Tipo de pessoa')->options(CustomerPersonType::class)->default(CustomerPersonType::Company->value)->required()->live(),
            TextInput::make('legal_name')->label('Nome / razão social')->required()->maxLength(255),
            TextInput::make('trade_name')->label('Nome fantasia')->maxLength(255),
            self::taxIdentifierField(),
            TextInput::make('email')->label('E-mail')->email()->maxLength(255),
            PhoneFields::make(),
            Textarea::make('notes')->label('Observações')->rows(3)->maxLength(10000)->columnSpanFull(),
        ];
    }

    private static function taxIdentifierField(): TextInput
    {
        $isIndividual = fn (Get $get): bool => in_array($get('person_type'), [CustomerPersonType::Individual, CustomerPersonType::Individual->value], true);
        $legacyCompanyDocument = fn (?Customer $record): ?string => preg_match('/[A-Z]/', $record?->tax_id ?? '') ? $record->tax_id : null;

        return TextInput::make('tax_id')
            ->label(fn (Get $get) => $isIndividual($get) ? 'CPF' : 'CNPJ')
            ->inputMode('numeric')
            ->mask(fn (Get $get, ?Customer $record) => ! $isIndividual($get) && $legacyCompanyDocument($record) !== null
                ? null : str_repeat('9', $isIndividual($get) ? 11 : 14))
            ->length(fn (Get $get) => $isIndividual($get) ? 11 : 14)
            ->regex(function (Get $get, ?Customer $record) use ($isIndividual, $legacyCompanyDocument): string {
                $legacy = $legacyCompanyDocument($record);
                if (! $isIndividual($get) && $legacy !== null) {
                    return '/^(?:[0-9]+|'.preg_quote($legacy, '/').')$/D';
                }

                return '/^[0-9]+$/D';
            })
            ->validationMessages([
                'regex' => 'Informe somente números.',
                'size' => 'Informe exatamente :size dígitos.',
            ])
            ->helperText(fn (Get $get) => $isIndividual($get)
                ? 'Opcional. Informe os 11 dígitos do CPF.' : 'Opcional. Informe os 14 dígitos do CNPJ.');
    }

    public static function contactFields(): array
    {
        return [
            TextInput::make('name')->label('Nome')->required()->maxLength(255),
            TextInput::make('position')->label('Cargo / função')->maxLength(120),
            TextInput::make('email')->label('E-mail')->email()->maxLength(255),
            PhoneFields::make(),
            Textarea::make('notes')->label('Observações')->rows(3)->maxLength(10000)->columnSpanFull(),
        ];
    }

    public static function locationFields(): array
    {
        return [
            Select::make('customer_location_type_id')->label('Tipo')->options(fn (Get $get) => CustomerLocationType::query()
                ->where(fn ($query) => $query->where('active', true)->orWhereKey($get('customer_location_type_id')))
                ->orderBy('name')->get()->mapWithKeys(fn ($type) => [$type->id => $type->name.($type->active ? '' : ' (inativo)')]))
                ->required()->searchable()->live()->default(fn () => CustomerLocationType::query()->where('code', 'site')->where('active', true)->value('id')),
            TextInput::make('external_code')->label('Código informado pelo cliente')->maxLength(160),
            TextInput::make('vessel_type')->label('Tipo de embarcação')->maxLength(160)->visible(fn (Get $get) => CustomerLocationType::query()->find($get('customer_location_type_id'))?->type === Classification::Vessel),
            TextInput::make('imo_number')->label('Número IMO')->maxLength(160)->visible(fn (Get $get) => CustomerLocationType::query()->find($get('customer_location_type_id'))?->type === Classification::Vessel),
            TextInput::make('responsible_name')->label('Responsável')->maxLength(160),
            TextInput::make('phone')->label('Telefone')->tel()->maxLength(160),
            TextInput::make('email')->label('E-mail')->email()->maxLength(255),
            TextInput::make('name')->label('Nome')->required()->maxLength(255)->columnSpanFull(),
            Group::make(self::addressFields())->statePath('address')->columns(2)->columnSpanFull(),
            Textarea::make('notes')->label('Observações')->rows(3)->maxLength(10000)->columnSpanFull(),
        ];
    }

    public static function addressFields(): array
    {
        return [
            TextInput::make('postal_code')->label('CEP / código postal')->maxLength(20),
            TextInput::make('country')->label('País')->maxLength(80),
            TextInput::make('street')->label('Logradouro')->maxLength(255),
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
                TextEntry::make('legal_name')->label('Nome / razão social'),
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
