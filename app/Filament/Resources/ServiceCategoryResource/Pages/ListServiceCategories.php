<?php

namespace App\Filament\Resources\ServiceCategoryResource\Pages;

use App\Filament\Resources\ServiceCategoryResource;
use App\Filament\Resources\ServiceResource;
use App\Filament\Support\AuthorizedListRecords;
use App\Models\ServiceCategory;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Gate;

class ListServiceCategories extends AuthorizedListRecords
{
    protected static string $resource = ServiceCategoryResource::class;

    protected static ?string $title = 'Categorias de serviços';

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', ServiceCategory::class);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('catalog')->label('Voltar ao catálogo')->icon('heroicon-o-arrow-left')->color('gray')->url(fn () => ServiceResource::getUrl()),
            CreateAction::make()->label('Nova categoria')->slideOver()->modalWidth(Width::ExtraLarge)
                ->closeModalByClickingAway(false)->unsavedChangesAlert()->createAnother(false)
                ->using(fn (Action $action, array $data) => ServiceCategoryResource::save($action, $data)),
        ];
    }
}
