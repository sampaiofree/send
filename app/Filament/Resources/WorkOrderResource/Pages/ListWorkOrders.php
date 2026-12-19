<?php

namespace App\Filament\Resources\WorkOrderResource\Pages;

use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\AuthorizedListRecords;
use Filament\Actions\CreateAction;

class ListWorkOrders extends AuthorizedListRecords
{
    protected static string $resource = WorkOrderResource::class;

    protected static ?string $title = 'Ordens de serviço';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nova OS')->icon('heroicon-m-plus')];
    }
}
