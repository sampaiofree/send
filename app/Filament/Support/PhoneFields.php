<?php

namespace App\Filament\Support;

use App\Services\Customers\PhoneNumbers;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Support\Enums\Alignment;

final class PhoneFields
{
    public static function make(): Repeater
    {
        return Repeater::make('phones')->label('Telefones')
            ->schema([
                Select::make('country')->label('País / DDI')->options(fn () => PhoneNumbers::countryOptions())
                    ->default('BR')->required()->searchable()->native(false),
                RegistrationFields::nationalPhone(),
            ])->columns(2)->defaultItems(0)->addActionLabel('Adicionar telefone')
            ->addActionAlignment(Alignment::Start)->reorderable(false)->columnSpanFull();
    }
}
