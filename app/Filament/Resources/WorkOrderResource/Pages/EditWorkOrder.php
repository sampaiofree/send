<?php

namespace App\Filament\Resources\WorkOrderResource\Pages;

use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Resources\WorkOrderResource\DraftForm;
use App\Filament\Support\EditsItemDetails;
use App\Filament\Support\EditsServiceCase;
use App\Filament\Support\FormErrors;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class EditWorkOrder extends EditRecord
{
    use EditsItemDetails;
    use EditsServiceCase;

    protected static string $resource = WorkOrderResource::class;

    protected static ?string $title = 'Editar rascunho';

    public function getTitle(): string
    {
        return ($case = $this->editingCase()) ? 'Editar atendimento #'.$case->display_number.' · Planejamento' : static::$title;
    }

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

        return DraftForm::display($this->record->planningData(), $this->record->initialRevision);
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
        if ($url = ServiceCaseResource::forSource($this->record, $this->caseTab)) {
            return $url;
        }

        return WorkOrderResource::getUrl('view', ['record' => $this->record]);
    }
}
