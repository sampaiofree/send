<?php

namespace App\Filament\Resources\ServiceResource\Pages;

use App\Filament\Resources\ServiceCategoryResource;
use App\Filament\Resources\ServiceResource;
use App\Filament\Support\AuthorizedListRecords;
use App\Models\Service;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Gate;

class ListServices extends AuthorizedListRecords
{
    protected static string $resource = ServiceResource::class;

    protected static ?string $title = 'Catálogo de serviços';

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', Service::class);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('categories')->label('Categorias')->icon('heroicon-o-folder')->color('gray')->url(fn () => ServiceCategoryResource::getUrl()),
            CreateAction::make()->label('Novo serviço')->modalHeading('Cadastrar novo serviço')->slideOver()->modalWidth(Width::ThreeExtraLarge)
                ->closeModalByClickingAway(false)->unsavedChangesAlert()->createAnother(false)
                ->using(fn (Action $action, array $data) => ServiceResource::save($action, $data)),
        ];
    }
}
