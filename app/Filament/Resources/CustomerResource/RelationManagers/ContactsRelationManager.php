<?php

namespace App\Filament\Resources\CustomerResource\RelationManagers;

use App\Actions\Customers\ManageCustomers;
use App\Filament\Resources\CustomerResource;
use App\Models\CustomerContact;
use App\Services\Customers\PhoneNumbers;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ContactsRelationManager extends RelationManager
{
    protected static string $relationship = 'contacts';

    protected static ?string $title = 'Contatos';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Gate::allows('view', $ownerRecord);
    }

    public function isReadOnly(): bool
    {
        return ! Gate::allows('update', $this->getOwnerRecord());
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Contatos adicionais')
            ->modifyQueryUsing(function (Builder $query): Builder {
                Gate::authorize('view', $this->getOwnerRecord());

                return $query;
            })
            ->columns([
                TextColumn::make('name')->label('Nome do contato')->description(fn (CustomerContact $record) => view('filament.customers.contact-description', ['record' => $record]))->searchable()->wrap()->sortable(),
                TextColumn::make('email')->label('E-mail')->placeholder('—')->visibleFrom('md')->searchable(),
                TextColumn::make('phones')->label('Telefones')->state(fn (CustomerContact $record) => PhoneNumbers::display($record->phones, $record->phone))->listWithLineBreaks()->placeholder('—')->searchable(query: fn (Builder $query, string $search) => PhoneNumbers::search($query, $search))->visibleFrom('lg'),
                TextColumn::make('active')->badge()->label('Situação')->formatStateUsing(fn ($state) => $state ? 'Ativo' : 'Inativo')->color(fn ($state) => $state ? 'success' : 'gray'),
            ])->defaultSort('name')->paginated([10, 25, 50])->defaultPaginationPageOption(10)->loadingSkeleton()
            ->emptyStateHeading('Nenhum contato adicional')
            ->headerActions([
                $this->formAction('addContact')->label('Adicionar contato')->icon('heroicon-m-plus')
                    ->action(fn (array $data, ManageCustomers $manage) => $this->saveContact($manage, null, $data)),
            ])
            ->recordActions([
                ActionGroup::make([
                    $this->formAction('editContact')->label('Editar')->icon('heroicon-o-pencil-square')
                        ->fillForm(fn (CustomerContact $record) => $record->only(['name', 'position', 'email', 'notes']) + ['phones' => PhoneNumbers::formValues($record->phones, $record->phone)])
                        ->action(fn (CustomerContact $record, array $data, ManageCustomers $manage) => $this->saveContact($manage, $record, $data)),
                    Action::make('changeStatus')->authorize(fn () => ! $this->isReadOnly())
                        ->label(fn (CustomerContact $record) => $record->active ? 'Desativar' : 'Ativar')
                        ->color(fn (CustomerContact $record) => $record->active ? 'danger' : 'primary')->requiresConfirmation()
                        ->modalHeading(fn (CustomerContact $record) => $record->active ? 'Desativar contato' : 'Ativar contato')
                        ->modalDescription(fn (CustomerContact $record) => $record->active ? 'O contato ficará inativo. Seus dados permanecerão no histórico do cliente.' : 'O contato voltará a ficar ativo no cadastro do cliente.')
                        ->modalSubmitActionLabel(fn (CustomerContact $record) => $record->active ? 'Desativar' : 'Ativar')
                        ->action(function (CustomerContact $record, ManageCustomers $manage): void {
                            $manage->changeStatus(Filament::auth()->user(), $this->getOwnerRecord(), ! $record->active, $record);
                            Notification::make()->success()->title('Situação atualizada')->send();
                        }),
                ]),
            ]);
    }

    private function formAction(string $name): Action
    {
        return Action::make($name)->authorize(fn () => ! $this->isReadOnly())
            ->slideOver()->modalWidth(Width::ExtraLarge)->closeModalByClickingAway(false)->unsavedChangesAlert()
            ->schema(CustomerResource::contactFields())->modalSubmitActionLabel('Salvar contato');
    }

    private function saveContact(ManageCustomers $manage, ?CustomerContact $contact, array $data): void
    {
        try {
            $manage->saveContact(Filament::auth()->user(), $this->getOwnerRecord(), $contact, $data);
        } catch (ValidationException $failure) {
            throw CustomerResource::formErrors($failure, (array) $this->getMountedActionSchema()->getRawState(), $this->getMountedActionSchema()->getStatePath());
        }
        Notification::make()->success()->title('Contato salvo')->send();
    }
}
