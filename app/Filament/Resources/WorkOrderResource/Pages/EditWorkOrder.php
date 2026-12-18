<?php

namespace App\Filament\Resources\WorkOrderResource\Pages;

use App\Filament\Resources\WorkOrderResource;
use App\Filament\Resources\WorkOrderResource\DraftForm;
use App\Filament\Support\FormErrors;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class EditWorkOrder extends EditRecord
{
    protected static string $resource = WorkOrderResource::class;

    protected static ?string $title = 'Editar rascunho';

    #[Locked]
    public string $fingerprint;

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label('Salvar rascunho');
    }

    protected function getSavedNotificationTitle(): string
    {
        return 'Rascunho atualizado';
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->fingerprint = $this->record->fingerprint();
        $data = $this->record->planningData();
        foreach ($data['items'] as &$item) {
            $item['kind'] = $item['asset_id'] ? 'asset' : ($item['asset_type_id'] ? 'type' : 'none');
            $item['asset_ids'] = $item['asset_id'] ? [$item['asset_id']] : [];
            unset($item['asset_id']);
            $item['quantity'] = rtrim(rtrim($item['quantity'], '0'), '.');
        }

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return DraftForm::save($data, $record, $this->fingerprint);
        } catch (ValidationException $failure) {
            if (isset($failure->errors()['revision'])) {
                Notification::make()->danger()->persistent()->title('Rascunho desatualizado')->body($failure->getMessage())->send();
                $this->halt();
            }
            throw FormErrors::forSchema($failure, $this->form);
        }
    }

    protected function getRedirectUrl(): string
    {
        return WorkOrderResource::getUrl('view', ['record' => $this->record]);
    }
}
