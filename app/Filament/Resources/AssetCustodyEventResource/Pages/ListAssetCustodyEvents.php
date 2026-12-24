<?php

namespace App\Filament\Resources\AssetCustodyEventResource\Pages;

use App\Filament\Resources\AssetCustodyEventResource;
use App\Filament\Resources\AssetCustodyEventResource\ReceiveEquipment;
use App\Filament\Support\AuthorizedListRecords;

class ListAssetCustodyEvents extends AuthorizedListRecords
{
    protected static string $resource = AssetCustodyEventResource::class;

    protected static ?string $title = 'Recebimento de equipamentos';

    protected function getHeaderActions(): array
    {
        return [
            ReceiveEquipment::make(),
        ];
    }
}
