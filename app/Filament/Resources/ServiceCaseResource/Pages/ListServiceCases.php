<?php

namespace App\Filament\Resources\ServiceCaseResource\Pages;

use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Support\AuthorizedListRecords;
use App\Filament\Support\StartServiceCase;
use Illuminate\Contracts\Support\Htmlable;

class ListServiceCases extends AuthorizedListRecords
{
    protected static string $resource = ServiceCaseResource::class;

    protected function getHeaderActions(): array
    {
        return [StartServiceCase::make('start')];
    }

    public function getSubheading(): ?Htmlable
    {
        return StartServiceCase::listNotice();
    }

    public function dehydrate(): void
    {
        session()->put(ServiceCaseResource::listKey(), array_filter([
            'filters' => $this->tableFilters, 'search' => $this->tableSearch, 'sort' => $this->tableSort,
            'page' => $this->paginators['page'] ?? null,
        ]));
    }
}
