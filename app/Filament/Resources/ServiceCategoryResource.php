<?php

namespace App\Filament\Resources;

use App\Actions\Services\SaveServiceCategory;
use App\Filament\Resources\ServiceCategoryResource\Pages\ListServiceCategories;
use App\Filament\Support\CatalogFields;
use App\Filament\Support\FormErrors;
use App\Models\ServiceCategory;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

class ServiceCategoryResource extends Resource
{
    protected static ?string $model = ServiceCategory::class;

    protected static ?string $slug = 'settings/services/categories';

    protected static ?string $modelLabel = 'categoria';

    protected static ?string $pluralModelLabel = 'Categorias de serviços';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')->label('Código interno')->disabled()->dehydrated(false)->visibleOn('edit'),
            ...self::identificationFields(),
            Toggle::make('active')->label('Ativa')->default(true)->visibleOn('create'),
        ])->columns(1);
    }

    public static function identificationFields(bool $quick = false): array
    {
        return [
            TextInput::make('name')->tap(CatalogFields::watch(...))->label('Nome')->required()->maxLength(160),
            ...CatalogFields::review(ServiceCategory::class, $quick),
            Textarea::make('description')->label('Descrição')->maxLength(10000)->rows(3),
        ];
    }

    public static function save(Action $action, array $data, ?ServiceCategory $record = null): ServiceCategory
    {
        $data['active'] ??= $record?->active ?? true;
        try {
            return app(SaveServiceCategory::class)->execute(Filament::auth()->user(), $record, $data);
        } catch (ValidationException $failure) {
            $livewire = $action->getLivewire();
            throw FormErrors::forSchema($failure, $livewire->getSchema($livewire->getMountedActionSchemaName()));
        }
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->withCount('services'))
            ->columns([
                TextColumn::make('name')->weight('semibold')->label('Categoria')->searchable()->sortable()->wrap()->description(fn (ServiceCategory $record) => $record->description),
                TextColumn::make('services_count')->label('Serviços')->sortable(),
                TextColumn::make('active')->label('Situação')->badge()->formatStateUsing(fn ($state) => $state ? 'Ativa' : 'Inativa')->color(fn ($state) => $state ? 'success' : 'gray'),
            ])->filters([
                SelectFilter::make('active')->label('Situação')->options(['1' => 'Ativa', '0' => 'Inativa']),
            ])->recordActions([
                ActionGroup::make([
                    EditAction::make()->slideOver()->modalWidth(Width::ExtraLarge)->closeModalByClickingAway(false)->unsavedChangesAlert()
                        ->using(fn (Action $action, ServiceCategory $record, array $data) => self::save($action, $data, $record)),
                    Action::make('changeStatus')->authorize('update')
                        ->label(fn (ServiceCategory $record) => $record->active ? 'Desativar' : 'Ativar')
                        ->icon(fn (ServiceCategory $record) => $record->active ? 'heroicon-o-no-symbol' : 'heroicon-o-check-circle')
                        ->color(fn (ServiceCategory $record) => $record->active ? 'danger' : 'primary')->requiresConfirmation()
                        ->modalHeading(fn (ServiceCategory $record) => $record->active ? 'Desativar categoria' : 'Ativar categoria')
                        ->modalDescription(fn (ServiceCategory $record) => $record->active ? 'A categoria deixará de estar disponível para novos vínculos. Os serviços já associados serão preservados.' : 'A categoria será disponibilizada para novos vínculos.')
                        ->modalSubmitActionLabel(fn (ServiceCategory $record) => $record->active ? 'Desativar' : 'Ativar')
                        ->action(function (ServiceCategory $record, SaveServiceCategory $save): void {
                            $save->changeStatus(Filament::auth()->user(), $record, ! $record->active);
                            Notification::make()->success()->title('Situação atualizada')->send();
                        }),
                ]),
            ])->defaultSort('name')->loadingSkeleton()->emptyStateHeading('Nenhuma categoria cadastrada');
    }

    public static function getPages(): array
    {
        return ['index' => ListServiceCategories::route('/')];
    }
}
