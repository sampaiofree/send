<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\TenantResource\Pages\ListTenants;
use App\Filament\Admin\Resources\TenantResource\Pages\TenantHistory;
use App\Models\Tenant;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Illuminate\Validation\Rule;

class TenantResource extends Resource
{
    protected static ?string $model = Tenant::class;

    protected static ?string $slug = 'empresas';

    protected static ?string $modelLabel = 'empresa';

    protected static ?string $pluralModelLabel = 'Empresas';

    protected static ?string $navigationLabel = 'Empresas';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $recordTitleAttribute = 'legal_name';

    public static function profileFields(bool $creating): array
    {
        $fields = [
            TextInput::make('legal_name')->label('Razão social')->required()->maxLength(255),
            TextInput::make('trade_name')->label('Nome fantasia')->maxLength(255),
            TextInput::make('tax_id')->label('CNPJ')->maxLength(20),
            TextInput::make('state_registration')->label('Inscrição Estadual')->maxLength(20),
            TextInput::make('email')->label('E-mail de contato')->email()->maxLength(255),
            TextInput::make('phone')->label('Telefone')->tel()->maxLength(40),
            TextInput::make('website')->label('Site da empresa')->inputMode('url')->autocomplete('url')->placeholder('www.empresa.com.br')->maxLength(255),
            Select::make('timezone')->label('Fuso horário')->options(array_combine(timezone_identifiers_list(), timezone_identifiers_list()))
                ->searchable()->default('America/Sao_Paulo')->required(),
        ];

        if ($creating) {
            array_unshift($fields, TextInput::make('slug')->label('Identificador da empresa')->helperText('Utilizado no endereço do painel empresarial.')
                ->required()->maxLength(100)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->rule(Rule::unique('tenants', 'slug')));
        }

        return $fields;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTenants::route('/'),
            'history' => TenantHistory::route('/{record}/historico'),
        ];
    }
}
