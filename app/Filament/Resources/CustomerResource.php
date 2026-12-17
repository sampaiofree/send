<?php

namespace App\Filament\Resources;

use App\Enums\CustomerLocationType;
use App\Enums\CustomerPersonType;
use App\Filament\Resources\CustomerResource\Pages\CreateCustomer;
use App\Filament\Resources\CustomerResource\Pages\EditCustomer;
use App\Filament\Resources\CustomerResource\Pages\ListCustomers;
use App\Filament\Resources\CustomerResource\Pages\ViewCustomer;
use App\Filament\Resources\CustomerResource\RelationManagers\ContactsRelationManager;
use App\Filament\Resources\CustomerResource\RelationManagers\LocationsRelationManager;
use App\Models\Customer;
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
use Filament\Schemas\Schema;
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
            Section::make('Identificação')->schema([
                TextInput::make('internal_code')->label('Código interno')->required()->maxLength(80),
                Select::make('person_type')->label('Tipo de pessoa')->options(CustomerPersonType::class)->default(CustomerPersonType::Company->value)->required()->live(),
                TextInput::make('legal_name')->label('Nome / razão social')->required()->maxLength(255),
                TextInput::make('trade_name')->label('Nome fantasia')->maxLength(255),
                TextInput::make('tax_id')->label('CPF / CNPJ')->maxLength(20)->helperText('Opcional. Informe o documento correspondente ao tipo de pessoa.'),
                TextInput::make('email')->label('E-mail')->email()->maxLength(255),
                TextInput::make('phone')->label('Telefone')->tel()->maxLength(40),
                Textarea::make('notes')->label('Observações')->rows(3)->maxLength(10000)->columnSpanFull(),
            ])->columns(2)->columnSpanFull(),
            Section::make('Endereço principal')->schema([
                Group::make(self::addressFields())->statePath('primary_address')->columns(2),
            ])->columnSpanFull(),
            Section::make('Adicionar contatos')->schema([
                Repeater::make('new_contacts')->hiddenLabel()->schema(self::contactFields())
                    ->columns(2)->defaultItems(0)->addActionLabel('Adicionar contato')->reorderable(false)
                    ->collapsible()->itemLabel(fn (array $state): ?string => $state['name'] ?? null),
            ])->collapsible()->collapsed()->columnSpanFull(),
            Section::make('Adicionar endereços e instalações')->schema([
                Repeater::make('new_locations')->hiddenLabel()->schema(self::locationFields())
                    ->columns(2)->defaultItems(0)->addActionLabel('Adicionar endereço ou instalação')->reorderable(false)
                    ->collapsible()->itemLabel(fn (array $state): ?string => $state['name'] ?? null),
            ])->collapsible()->collapsed()->columnSpanFull(),
        ]);
    }

    public static function contactFields(): array
    {
        return [
            TextInput::make('name')->label('Nome')->required()->maxLength(255),
            TextInput::make('position')->label('Cargo / função')->maxLength(120),
            TextInput::make('email')->label('E-mail')->email()->maxLength(255),
            TextInput::make('phone')->label('Telefone')->tel()->maxLength(40),
            Textarea::make('notes')->label('Observações')->rows(3)->maxLength(10000)->columnSpanFull(),
        ];
    }

    public static function locationFields(): array
    {
        return [
            TextInput::make('code')->label('Código da localização')->required()->maxLength(80),
            Select::make('type')->label('Tipo')->options(CustomerLocationType::class)->required()->default(CustomerLocationType::Site->value),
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
                TextEntry::make('internal_code')->label('Código'),
                TextEntry::make('person_type')->label('Tipo de pessoa'),
                TextEntry::make('active')->label('Situação')->badge()->formatStateUsing(fn ($state) => $state ? 'Ativo' : 'Inativo')->color(fn ($state) => $state ? 'success' : 'gray'),
                TextEntry::make('legal_name')->label('Nome / razão social'),
                TextEntry::make('trade_name')->label('Nome fantasia')->placeholder('—'),
                TextEntry::make('tax_id')->label('CPF / CNPJ')->formatStateUsing(fn ($state) => TaxIdentifier::format($state))->placeholder('—'),
                TextEntry::make('email')->label('E-mail')->placeholder('—'),
                TextEntry::make('phone')->label('Telefone')->placeholder('—'),
                TextEntry::make('notes')->label('Observações')->placeholder('—')->columnSpanFull(),
            ])->columns(3)->columnSpanFull(),
            Section::make('Endereço principal')->schema([
                TextEntry::make('primary_address')->label('Endereço principal')->hiddenLabel()
                    ->state(fn (Customer $record): string => self::addressSummary($record->primaryLocation?->address))
                    ->placeholder('Endereço principal não informado.')->columnSpanFull(),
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
        $errors = [];
        foreach ($failure->errors() as $field => $messages) {
            $parts = explode('.', $field);
            if (in_array($parts[0], ['new_contacts', 'new_locations'], true) && isset($parts[1]) && ctype_digit($parts[1])) {
                $parts[1] = array_keys($state[$parts[0]] ?? [])[(int) $parts[1]] ?? $parts[1];
            }
            $errors[$path.'.'.implode('.', $parts)] = $messages;
        }

        return ValidationException::withMessages($errors);
    }

    public static function getRelations(): array
    {
        return [ContactsRelationManager::class, LocationsRelationManager::class];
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
