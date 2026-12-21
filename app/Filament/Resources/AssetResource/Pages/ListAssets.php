<?php

namespace App\Filament\Resources\AssetResource\Pages;

use App\Actions\Assets\SaveAsset;
use App\Filament\Resources\AssetResource;
use App\Filament\Support\AuthorizedListRecords;
use App\Filament\Support\FormErrors;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;

class ListAssets extends AuthorizedListRecords
{
    protected static string $resource = AssetResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->registrationDrawer('create', 'Novo equipamento', 'Salvar equipamento', 'heroicon-o-cube')
                ->authorize(fn () => AssetResource::canCreate())
                ->schema(fn (Schema $schema) => AssetResource::form($schema))
                ->action(function (SaveAsset $save, Schema $schema, array $data): void {
                    try {
                        $save->execute(Filament::auth()->user(), null, $data);
                    } catch (ValidationException $failure) {
                        throw FormErrors::forSchema($failure, $schema);
                    }
                    Notification::make()->success()->title('Equipamento cadastrado')->send();
                }),
        ];
    }
}
