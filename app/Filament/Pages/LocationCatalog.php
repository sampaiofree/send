<?php

namespace App\Filament\Pages;

use App\Actions\Locations\ManageLocationCatalog;
use App\Enums\PermissionKey;
use App\Filament\Support\FormErrors;
use App\Filament\Support\RendersPermissionSnapshot;
use App\Models\CustomerLocationType;
use App\Models\SectorCatalog;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class LocationCatalog extends Page implements HasTable
{
    use InteractsWithTable;
    use RendersPermissionSnapshot;

    protected static ?string $title = 'Instalações e setores';

    protected static ?string $slug = 'settings/locations';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office';

    protected string $view = 'filament.pages.location-catalog';

    public ?int $typeId = null;

    public static function canAccess(): bool
    {
        return Gate::allows(PermissionKey::LocationCatalogManage->value);
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function showTypes(): void
    {
        $this->typeId = null;
        $this->resetTable();
    }

    public function table(Table $table): Table
    {
        Gate::authorize(PermissionKey::LocationCatalogManage->value);
        $type = $this->typeId ? CustomerLocationType::query()->findOrFail($this->typeId) : null;

        return $table->query($type ? $type->sectors()->getQuery()->withCount('locationLinks') : CustomerLocationType::query()->withCount(['locations', 'sectors']))
            ->heading($type ? 'Setores · '.$type->name : 'Tipos de instalação')
            ->columns([
                TextColumn::make('name')->weight('semibold')->label($type ? 'Nome do setor' : 'Nome do tipo de instalação')->searchable()->sortable(),
                TextColumn::make($type ? 'location_links_count' : 'locations_count')->label('Instalações')->sortable(),
                TextColumn::make('active')->label('Situação')->badge()->formatStateUsing(fn ($state) => $state ? 'Ativo' : 'Inativo')->color(fn ($state) => $state ? 'success' : 'gray'),
            ])->defaultSort('name')->loadingSkeleton()
            ->headerActions([
                Action::make('back')->label('Voltar aos tipos')->visible($type !== null)->action(fn () => $this->showTypes()),
                $this->editor('create', $type)->label($type ? 'Novo setor' : 'Novo tipo')->visible(! $type || $type->active),
            ])->recordActions([
                ActionGroup::make([
                    Action::make('sectors')->label('Gerenciar setores')->visible($type === null)->action(function (CustomerLocationType $record): void {
                        $this->typeId = $record->id;
                        $this->resetTable();
                    }),
                    $this->editor('edit', $type)->label('Editar')->fillForm(fn ($record) => $record->only('name')),
                    Action::make('status')->label(fn ($record) => $record->active ? 'Desativar' : 'Reativar')
                        ->color(fn ($record) => $record->active ? 'danger' : 'primary')->requiresConfirmation()
                        ->modalHeading(fn ($record) => ($record->active ? 'Desativar ' : 'Reativar ').$record->name.'?')
                        ->modalDescription(fn ($record) => $record->active
                            ? 'Os vínculos existentes serão preservados. A inativação impede novas associações.'
                            : 'O cadastro ficará disponível novamente para novas associações.')
                        ->modalSubmitActionLabel(fn ($record) => $record->active ? 'Desativar' : 'Reativar')
                        ->action(fn ($record) => $this->persist($type, $record, ['name' => $record->name, 'active' => ! $record->active])),
                ]),
            ]);
    }

    private function editor(string $name, ?CustomerLocationType $type): Action
    {
        return Action::make($name)->authorize(fn () => static::canAccess())->slideOver()->unsavedChangesAlert()->closeModalByClickingAway(false)
            ->schema([TextInput::make('name')->label($type ? 'Nome do setor' : 'Nome do tipo de instalação')->required()->maxLength(160)])
            ->modalDescription(fn ($record) => $record instanceof SectorCatalog ? 'Instalações vinculadas: '.$record->location_links_count.'. Alterar o nome afeta o catálogo compartilhado.' : null)
            ->action(fn (array $data, $record = null) => $this->persist($type, $name === 'edit' ? $record : null, $data));
    }

    private function persist(?CustomerLocationType $type, CustomerLocationType|SectorCatalog|null $record, array $data): void
    {
        $manage = app(ManageLocationCatalog::class);
        try {
            if ($type) {
                $manage->saveSector(Filament::auth()->user(), $type->id, $record, $data);
            } else {
                $manage->saveType(Filament::auth()->user(), $record, $data);
            }
        } catch (ValidationException $failure) {
            throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
        }
        Notification::make()->success()->title('Catálogo atualizado')->send();
    }
}
