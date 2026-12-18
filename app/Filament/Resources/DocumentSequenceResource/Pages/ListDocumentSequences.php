<?php

namespace App\Filament\Resources\DocumentSequenceResource\Pages;

use App\Filament\Resources\DocumentSequenceResource;
use App\Models\DocumentSequence;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Gate;

class ListDocumentSequences extends ListRecords
{
    protected static string $resource = DocumentSequenceResource::class;

    protected static ?string $title = 'Numeração de documentos';

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', DocumentSequence::class);
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nova série')->slideOver()->modalWidth(Width::TwoExtraLarge)
                ->closeModalByClickingAway(false)->unsavedChangesAlert()->createAnother(false)
                ->using(fn (Action $action, array $data) => DocumentSequenceResource::save($action, $data)),
        ];
    }
}
