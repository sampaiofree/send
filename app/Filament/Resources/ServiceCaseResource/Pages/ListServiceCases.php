<?php

namespace App\Filament\Resources\ServiceCaseResource\Pages;

use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\AuthorizedListRecords;
use Filament\Actions\Action;

class ListServiceCases extends AuthorizedListRecords
{
    protected static string $resource = ServiceCaseResource::class;

    protected function getHeaderActions(): array
    {
        $canStartRequest = CustomerRequestResource::canCreate();

        return [
            Action::make('order')->label('OS direta')->color('gray')->visible(WorkOrderResource::canCreate())->url(WorkOrderResource::getUrl('create')),
            Action::make('start')
                ->label('Novo atendimento')
                ->icon('heroicon-m-plus')
                ->visible($canStartRequest || ProposalResource::canCreate())
                ->url(fn () => $canStartRequest ? CustomerRequestResource::getUrl('create') : ProposalResource::getUrl('create')),
        ];
    }

    public function dehydrate(): void
    {
        session()->put(ServiceCaseResource::listKey(), array_filter([
            'filters' => $this->tableFilters, 'search' => $this->tableSearch, 'sort' => $this->tableSort,
            'page' => $this->paginators['page'] ?? null,
        ]));
    }
}
