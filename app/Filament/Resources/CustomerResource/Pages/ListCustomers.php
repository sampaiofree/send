<?php

namespace App\Filament\Resources\CustomerResource\Pages;

use App\Actions\Customers\ManageCustomers;
use App\Enums\CustomerPersonType;
use App\Filament\Resources\CustomerResource;
use App\Filament\Support\AuthorizedListRecords;
use App\Models\Customer;
use App\Services\Customers\CustomerMetrics;
use App\Services\Customers\PhoneNumbers;
use App\Services\Customers\TaxIdentifier;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class ListCustomers extends AuthorizedListRecords
{
    use HasCustomerDrawer;

    protected static string $resource = CustomerResource::class;

    public function dehydrate(): void
    {
        session()->put(CustomerResource::listKey(), CustomerResource::listParameters([
            'filters' => $this->tableFilters,
            'search' => $this->tableSearch,
            'sort' => $this->tableSort,
            'page' => $this->paginators['page'] ?? null,
        ]));
    }

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', Customer::class);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('retention')->label('Retenção de clientes')->icon('heroicon-o-chart-bar')
                ->color('gray')->outlined()->authorize(fn () => CustomerRetention::canAccess())
                ->url(fn () => CustomerResource::getUrl('retention')),
            $this->customerDrawer(editing: false),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('primaryLocation'))
            ->columns([
                TextColumn::make('legal_name')->label('Cliente')->weight('semibold')->wrap()
                    ->description(function (Customer $record): ?string {
                        if (! $record->last_service_date) {
                            return $record->trade_name;
                        }

                        $date = CarbonImmutable::parse($record->last_service_date)->format('d/m/Y');

                        return implode(' · ', array_filter([$record->trade_name, "Último serviço em $date"]));
                    })
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $normalized = TaxIdentifier::normalize($search);

                        return $query->where(function (Builder $query) use ($search, $normalized) {
                            $query->where('legal_name', 'like', '%'.$search.'%')
                                ->orWhere('trade_name', 'like', '%'.$search.'%')
                                ->orWhere('email', 'like', '%'.$search.'%')
                                ->orWhere(fn (Builder $phones) => PhoneNumbers::search($phones, $search))
                                ->orWhereHas('contacts', fn (Builder $contact) => $contact->where(function (Builder $contact) use ($search) {
                                    $contact->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')->orWhere(fn (Builder $phones) => PhoneNumbers::search($phones, $search));
                                }));
                            if ($normalized !== '') {
                                $query->orWhere('tax_id', 'like', '%'.$normalized.'%');
                            }
                        });
                    })->sortable(),
                TextColumn::make('email')->label('Contato')->placeholder('—')->description(fn (Customer $record) => implode(' · ', PhoneNumbers::display($record->phones, $record->phone)))->visibleFrom('lg')->sortable(),
                TextColumn::make('city')->label('Cidade')->state(fn (Customer $record) => $record->primaryLocation?->address['city'] ?? null)->placeholder('—')->visibleFrom('lg'),
                TextColumn::make('tax_id')->label('CPF / CNPJ')->formatStateUsing(fn ($state) => TaxIdentifier::format($state))->placeholder('—')->color('gray')->visibleFrom('md')->sortable(),
                TextColumn::make('active')->label('Situação')->badge()->formatStateUsing(fn ($state) => $state ? 'Ativo' : 'Inativo')->color(fn ($state) => $state ? 'success' : 'gray')->sortable(),
            ])
            ->searchPlaceholder('Nome, documento ou contato')
            ->searchDebounce('400ms')
            ->filters([
                SelectFilter::make('person_type')->label('Tipo')->options(CustomerPersonType::class),
                SelectFilter::make('active')->label('Situação')->options(['1' => 'Ativo', '0' => 'Inativo']),
                SelectFilter::make('segment')->label('Relacionamento')->options(CustomerResource::SEGMENTS)
                    ->visible(fn () => CustomerRetention::canAccess())
                    // The segment needs a projection on the base query, not a column predicate.
                    ->query(fn (Builder $query) => $query)
                    ->baseQuery(function (Builder $query, array $data, CustomerMetrics $metrics): void {
                        $segment = $data['value'] ?? null;
                        if (! is_string($segment) || ! isset(CustomerResource::SEGMENTS[$segment])) {
                            return;
                        }

                        $metrics->filter(Filament::auth()->user(), $query, $segment);
                        if (! $this->tableSort && ($segment === 'served' || str_starts_with($segment, 'inactive_'))) {
                            $query->orderBy('last_service_date');
                        }
                    }),
            ])
            ->defaultSort('legal_name')
            ->paginated([10, 25, 50])->defaultPaginationPageOption(25)->enforcePaginationPageOptions()
            ->loadingSkeleton()
            ->emptyStateHeading('Nenhum cliente encontrado')
            ->emptyStateDescription('Cadastre um cliente ou altere os filtros da busca.')
            ->recordUrl(fn (Customer $record): string => CustomerResource::getUrl('view', ['record' => $record]))
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make()->label('Abrir'),
                    $this->customerDrawer(editing: true)->label('Editar'),
                    Action::make('changeStatus')
                        ->authorize(fn (Customer $record) => Gate::allows('update', $record))
                        ->label(fn (Customer $record) => $record->active ? 'Desativar' : 'Ativar')
                        ->icon(fn (Customer $record) => $record->active ? 'heroicon-o-no-symbol' : 'heroicon-o-check-circle')
                        ->color(fn (Customer $record) => $record->active ? 'danger' : 'primary')
                        ->requiresConfirmation()
                        ->modalDescription(fn (Customer $record) => $record->active ? 'O cliente ficará inativo e continuará disponível para consulta e histórico.' : 'O cliente voltará a ficar ativo no cadastro.')
                        ->modalSubmitActionLabel(fn (Customer $record) => $record->active ? 'Desativar cliente' : 'Ativar cliente')
                        ->action(function (Customer $record, ManageCustomers $manage): void {
                            $manage->changeStatus(Filament::auth()->user(), $record, ! $record->active);
                            Notification::make()->success()->title('Situação atualizada')->send();
                        }),
                ]),
            ]);
    }
}
