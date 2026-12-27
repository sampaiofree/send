<?php

namespace App\Filament\Resources\CustomerRequestResource\Pages;

use App\Enums\CustomerRequestStatus;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Support\AuthorizedListRecords;
use App\Filament\Support\StartServiceCase;
use Filament\Actions\Action;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class ListCustomerRequests extends AuthorizedListRecords
{
    protected static string $resource = CustomerRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('statusHelp')->label('Entenda os status')->icon('heroicon-o-question-mark-circle')->color('gray')
                ->modalHeading('O que significa cada status?')->modalWidth('lg')
                ->modalContent(fn () => view('filament.customer-requests.status-help', [
                    'statuses' => CustomerRequestResource::visibleStatuses()->sortBy(fn (CustomerRequestStatus $status) => $status === CustomerRequestStatus::Linked),
                ]))
                ->modalSubmitAction(false)->modalCancelActionLabel('Fechar')->unsavedChangesAlert(false),
            StartServiceCase::make('create'),
        ];
    }

    public function getSubheading(): ?Htmlable
    {
        return StartServiceCase::listNotice();
    }

    public function getTabs(): array
    {
        $counts = CustomerRequestResource::getEloquentQuery()->selectRaw('status, COUNT(*) AS total')->groupBy('status')->toBase()->pluck('total', 'status');
        $tabs = ['all' => Tab::make('Todas')->badge($counts->sum())];
        $tabs['pending'] = Tab::make('Pendentes')
            ->badge($counts->only(array_column(CustomerRequestStatus::PENDING, 'value'))->sum())
            ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', CustomerRequestStatus::PENDING));
        foreach (CustomerRequestStatus::PENDING as $status) {
            $tabs[$status->value] = Tab::make($status === CustomerRequestStatus::Draft ? 'Rascunhos' : $status->getLabel())->badge($counts->get($status->value, 0))->badgeColor($status->getColor())
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status->value));
        }

        return $tabs;
    }
}
