<?php

namespace App\Filament\Support;

use App\Services\Customers\PhoneNumbers;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Support\Enums\Alignment;

final class PhoneFields
{
    public static function make(): Repeater
    {
        return Repeater::make('phones')->label('Telefones')
            ->schema([
                Select::make('country')->label('País / DDI')->options(fn () => PhoneNumbers::countryOptions())
                    ->default('BR')->required()->searchable()->native(false),
                TextInput::make('number')->label('DDD + número')->tel()->inputMode('numeric')
                    ->mask('999999999999999')->regex('/^[0-9]{1,15}$/D')->validationMessages(['required' => 'Informe o DDD e o número.', 'regex' => 'Informe somente números.'])->maxLength(15)->required()
                    ->placeholder('11912345678')->helperText('Somente números, sem o DDI.'),
            ])->columns(2)->defaultItems(0)->addActionLabel('Adicionar telefone')
            ->addActionAlignment(Alignment::Start)->reorderable(false)->columnSpanFull();
    }
}
