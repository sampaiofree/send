<?php

namespace App\Filament\Resources\WorkOrderResource\Pages;

use App\Filament\Resources\WorkOrderResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListWorkOrders extends ListRecords
{
    protected static string $resource = WorkOrderResource::class;

    protected static ?string $title = 'Ordens de serviço';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nova OS')->icon('heroicon-m-plus')];
    }
}
