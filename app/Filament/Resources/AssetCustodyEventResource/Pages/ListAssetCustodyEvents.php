<?php

namespace App\Filament\Resources\AssetCustodyEventResource\Pages;

use App\Filament\Resources\AssetCustodyEventResource;
use App\Filament\Resources\AssetCustodyEventResource\ReceiveEquipment;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\AuthorizedListRecords;
use App\Models\WorkOrder;
use Filament\Actions\Action;
use Illuminate\Support\Facades\Gate;

class ListAssetCustodyEvents extends AuthorizedListRecords
{
    protected static string $resource = AssetCustodyEventResource::class;

    protected static ?string $title = 'Recebimento de equipamentos';

    protected function getHeaderActions(): array
    {
        return [
            ReceiveEquipment::make(),
            Action::make('newOrder')->label('Nova OS')->color('gray')->visible(fn () => Gate::allows('create', WorkOrder::class))
                ->url(fn () => WorkOrderResource::getUrl('create')),
        ];
    }
}
