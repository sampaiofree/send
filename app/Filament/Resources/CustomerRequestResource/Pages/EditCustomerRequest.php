<?php

namespace App\Filament\Resources\CustomerRequestResource\Pages;

use App\Filament\Resources\CustomerRequestResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;

class EditCustomerRequest extends EditRecord
{
    use SavesRequestDraft;

    protected static string $resource = CustomerRequestResource::class;

    protected static ?string $title = 'Editar solicitação';

    #[Locked]
    public int $version;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->version = $this->record->version;

        return $this->record->draftData();
    }

    protected function getSavedNotificationTitle(): string
    {
        return 'Solicitação atualizada';
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->saveDraft($data, $record, $this->version);
    }
}
