<?php

namespace App\Filament\Resources\CustomerResource\RelationManagers;

use App\Actions\Customers\ManageCustomers;
use App\Actions\Registrations\CatalogRegistration;
use App\Filament\Resources\CustomerResource;
use App\Filament\Support\DrawerDiscard;
use App\Models\Customer;
use App\Models\CustomerLocation;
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

class LocationsRelationManager extends RelationManager
{
    protected static string $relationship = 'locations';

    protected static ?string $title = 'Unidades e instalações';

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
            ->heading('Unidades e instalações adicionais')
            ->modifyQueryUsing(function (Builder $query): Builder {
                Gate::authorize('view', $this->getOwnerRecord());
                $primaryId = $this->getOwnerRecord()->primary_location_id;

                return ($primaryId ? $query->whereKeyNot($primaryId) : $query)->with('locationType');
            })
            ->columns([
                TextColumn::make('name')->label('Unidade ou instalação')->description(fn (CustomerLocation $record) => view('filament.customers.location-description', ['record' => $record]))->searchable()->wrap()->sortable(),
                TextColumn::make('locationType.name')->label('Tipo de instalação')->badge()->description(fn (CustomerLocation $record) => $record->locationType->active ? null : 'Tipo inativo')->visibleFrom('md')->sortable(),
                TextColumn::make('address_summary')->label('Endereço')->state(fn (CustomerLocation $record) => CustomerResource::addressSummary($record->address))->placeholder('—')->wrap()->visibleFrom('lg'),
                TextColumn::make('active')->badge()->label('Situação')->formatStateUsing(fn ($state) => $state ? 'Ativa' : 'Inativa')->color(fn ($state) => $state ? 'success' : 'gray'),
            ])->defaultSort('name')->paginated([10, 25, 50])->defaultPaginationPageOption(10)->loadingSkeleton()
            ->emptyStateHeading('Nenhuma unidade ou instalação adicional')
            ->headerActions([
                $this->formAction('addLocation')->label('Adicionar unidade ou instalação')->icon('heroicon-m-plus')
                    ->action(fn (array $data, ManageCustomers $manage) => $this->saveLocation($manage, null, $data)),
            ])
            ->recordActions([
                ActionGroup::make([
                    $this->formAction('editLocation')->label('Editar')->modalHeading('Editar unidade ou instalação')->icon('heroicon-o-pencil-square')
                        ->fillForm(fn (CustomerLocation $record) => $record->only($record->getFillable()))
                        ->action(fn (CustomerLocation $record, array $data, ManageCustomers $manage) => $this->saveLocation($manage, $record, $data)),
                    Action::make('changeStatus')->authorize(fn () => ! $this->isReadOnly())
                        ->label(fn (CustomerLocation $record) => $record->active ? 'Desativar' : 'Ativar')
                        ->color(fn (CustomerLocation $record) => $record->active ? 'danger' : 'primary')->requiresConfirmation()
                        ->modalHeading(fn (CustomerLocation $record) => $record->active ? 'Desativar instalação' : 'Ativar instalação')
                        ->modalDescription(fn (CustomerLocation $record) => $record->active ? 'A instalação ficará inativa. Seus dados permanecerão no histórico do cliente.' : 'A instalação voltará a ficar ativa no cadastro do cliente.')
                        ->modalSubmitActionLabel(fn (CustomerLocation $record) => $record->active ? 'Desativar' : 'Ativar')
                        ->action(function (CustomerLocation $record, ManageCustomers $manage): void {
                            $manage->changeStatus(Filament::auth()->user(), $this->getOwnerRecord(), ! $record->active, $record);
                            Notification::make()->success()->title('Situação atualizada')->send();
                        }),
                ]),
            ]);
    }

    private function formAction(string $name): Action
    {
        return DrawerDiscard::protect(
            Action::make($name)->authorize(fn () => ! $this->isReadOnly())
                ->slideOver()->modalWidth(Width::TwoExtraLarge)
                ->schema(CustomerResource::locationFields(new CatalogRegistration(Customer::class, $this->getOwnerRecord()->id)))->modalSubmitActionLabel('Salvar instalação'),
            'Descartar alterações da instalação?',
            'As alterações feitas neste painel serão perdidas.',
            'Descartar alterações',
        );
    }

    private function saveLocation(ManageCustomers $manage, ?CustomerLocation $location, array $data): void
    {
        try {
            $manage->saveLocation(Filament::auth()->user(), $this->getOwnerRecord(), $location, $data);
        } catch (ValidationException $failure) {
            throw CustomerResource::formErrors($failure, path: $this->getMountedActionSchema()->getStatePath());
        }
        Notification::make()->success()->title('Instalação salva')->send();
    }
}
