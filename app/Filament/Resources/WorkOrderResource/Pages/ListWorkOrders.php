<?php

namespace App\Filament\Resources\WorkOrderResource\Pages;

use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\AuthorizedListRecords;

class ListWorkOrders extends AuthorizedListRecords
{
    protected static string $resource = WorkOrderResource::class;

    protected static ?string $title = 'Ordens de serviço';
}
