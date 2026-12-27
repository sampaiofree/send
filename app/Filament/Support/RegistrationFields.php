<?php

namespace App\Filament\Support;

use App\Enums\CustomerPersonType;
use App\Models\Customer;
use App\Services\Customers\TaxIdentifier;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;

final class RegistrationFields
{
    public static function email(string $name = 'email'): TextInput
    {
        return TextInput::make($name)->label('E-mail')->email()->autocomplete('email')
            ->placeholder('contato@empresa.com.br')->maxLength(255)
            ->validationMessages(['email' => 'Informe um e-mail válido, como contato@empresa.com.br.']);
    }

    public static function phone(string $name = 'phone', ?string $country = null, bool $whatsApp = false): TextInput
    {
        $field = TextInput::make($name)->label('Telefone')->type('tel')->autocomplete('tel')
            ->placeholder($whatsApp ? '+55 (00) 00000-0000' : '(00) 00000-0000')
            ->rule($country === null ? 'max:40' : 'max:160');

        return self::masked($field, $whatsApp ? 'whatsapp' : 'phone', $country);
    }

    public static function nationalPhone(): TextInput
    {
        $field = TextInput::make('number')->label('DDD + número')->type('tel')->autocomplete('tel-national')
            ->inputMode('numeric')->required()->placeholder('(00) 00000-0000')
            ->stripCharacters(['(', ')', ' ', '.', '-'])
            ->helperText('Informe o número sem o DDI.')
            ->validationMessages(['required' => 'Informe o DDD e o número.']);

        return self::masked($field, 'number', 'country');
    }

    public static function postalCode(TextInput $field): TextInput
    {
        return self::masked($field->label('CEP / código postal')->autocomplete('postal-code')->rule('max:20'), 'postal_code', 'country');
    }

    public static function cnpj(string $name = 'tax_id'): TextInput
    {
        $field = TextInput::make($name)->label('CNPJ')->placeholder('00.000.000/0000-00')->rule('max:20')
            ->autocapitalize('characters')
            ->hintIcon('heroicon-o-question-mark-circle', tooltip: 'As 12 primeiras posições aceitam letras e números. As duas últimas aceitam apenas números.');

        return self::masked($field, 'cnpj');
    }

    public static function taxIdentifier(): TextInput
    {
        $individual = fn (Get $get) => in_array($get('person_type'), [CustomerPersonType::Individual, CustomerPersonType::Individual->value], true);
        $field = TextInput::make('tax_id')->inputMode('numeric')
            ->label(fn (Get $get) => $individual($get) ? 'CPF' : 'CNPJ')
            ->placeholder(fn (Get $get) => $individual($get) ? '000.000.000-00' : '00.000.000/0000-00')
            ->hintIcon('heroicon-o-question-mark-circle', tooltip: 'O documento ajuda a distinguir clientes com nomes parecidos.')
            ->mutateStateForValidationUsing(fn ($state) => is_string($state) ? TaxIdentifier::normalize($state) : $state)
            ->regex(function (Get $get, $record) use ($individual): string {
                $type = $individual($get) ? CustomerPersonType::Individual : CustomerPersonType::Company;
                $pattern = $type === CustomerPersonType::Individual ? '[0-9]{11}' : '[0-9]{14}';
                // Allow the saved identifier only for its original person type.
                if ($record instanceof Customer && $record->person_type === $type && filled($record->tax_id)) {
                    $pattern .= '|'.preg_quote(TaxIdentifier::normalize($record->tax_id), '/');
                }

                return '/^(?:'.$pattern.')$/D';
            })
            ->validationMessages([
                'regex' => fn (Get $get) => $individual($get)
                    ? 'Informe os 11 dígitos do CPF.' : 'Informe os 14 dígitos do CNPJ.',
            ])
            ->helperText(fn (Get $get) => $individual($get)
                ? 'Opcional. Informe os 11 dígitos do CPF.' : 'Opcional. Informe os 14 dígitos do CNPJ.');

        return self::masked($field, 'tax_id', 'person_type');
    }

    private static function masked(TextInput $field, string $mask, ?string $dependsOn = null): TextInput
    {
        return $field->extraInputAttributes(fn (TextInput $component) => [
            'x-registration-mask' => $component->getStatePath(),
            'data-registration-mask' => $mask,
            'data-mask-dependency' => $dependsOn ? $component->getContainer()->getStatePath().'.'.$dependsOn : null,
            'spellcheck' => 'false',
        ], merge: true);
    }
}
