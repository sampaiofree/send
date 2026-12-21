<?php

namespace App\Filament\Resources\CustomerResource\Pages;

use App\Actions\Customers\ManageCustomers;
use App\Enums\CustomerPersonType;
use App\Filament\Resources\CustomerResource;
use App\Filament\Support\AuthorizedListRecords;
use App\Filament\Support\FormErrors;
use App\Models\Customer;
use App\Services\Customers\PhoneNumbers;
use App\Services\Customers\TaxIdentifier;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ListCustomers extends AuthorizedListRecords
{
    protected static string $resource = CustomerResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', Customer::class);
    }

    protected function getHeaderActions(): array
    {
        return [$this->customerDrawer(false)->authorize(fn () => CustomerResource::canCreate())];
    }

    private function customerDrawer(bool $editing): Action
    {
        return $this->registrationDrawer($editing ? 'edit' : 'create', $editing ? 'Editar cliente' : 'Novo cliente', 'Salvar cliente', 'heroicon-o-user')
            ->schema(fn (Schema $schema) => CustomerResource::form($schema))
            ->action(function (ManageCustomers $manage, Schema $schema, array $data, ?Customer $record) use ($editing): void {
                try {
                    $manage->save(Filament::auth()->user(), $editing ? $record : null, $data);
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $schema);
                }

                Notification::make()->success()->title($editing ? 'Cliente atualizado' : 'Cliente cadastrado')->send();
            });
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('primaryLocation'))
            ->columns([
                TextColumn::make('legal_name')->label('Cliente')->weight('semibold')->wrap()
                    ->description(fn (Customer $record): ?string => $record->trade_name)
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
                    $this->customerDrawer(true)->label('Editar')->icon('heroicon-o-pencil-square')
                        ->authorize(fn (Customer $record) => CustomerResource::canEdit($record))
                        ->fillForm(fn (Customer $record) => CustomerResource::editData($record, $record->only(['person_type', 'legal_name', 'tax_id', 'trade_name', 'email', 'notes']))),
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
