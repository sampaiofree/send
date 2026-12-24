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
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class EditWorkOrder extends EditRecord
{
    use EditsItemDetails;
    use EditsServiceCase {
        getView as private caseEditorView;
        getCancelFormAction as private caseCancelAction;
    }

    #[Locked]
    public ?int $orderCaseId = null;

    #[Locked]
    public array $orderSummary = [];

    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();
        if ($this->orderCaseId !== null) {
            $case = $this->editingCase();
            abort_unless(! $this->caseItemsOnly && $case?->id === $this->orderCaseId && $case->allowsChanges(), 403);
            Gate::authorize('view', $case);
        }
    }

    public function getView(): string
    {
        return $this->orderCaseId ? 'filament.service-cases.order-editor' : $this->caseEditorView();
    }

    protected function getCancelFormAction(): Action
    {
        return $this->orderCaseId
            ? Action::make('cancel')->label('Cancelar')->color('gray')->url(ServiceCaseResource::orderUrl($this->editingCase(), 'visualizar'))
            : $this->caseCancelAction();
    }

    protected static string $resource = WorkOrderResource::class;

    protected static ?string $title = 'Editar planejamento';

    public function getTitle(): string
    {
        return ($case = $this->editingCase()) ? 'Editar atendimento #'.$case->display_number.' · Planejamento' : static::$title;
    }

    #[Locked]
    public string $fingerprint;

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label('Salvar planejamento');
    }

    protected function getSavedNotificationTitle(): string
    {
        return 'Planejamento atualizado';
    }

    private function planningFields(): array
    {
        $fields = [
            'coordinator_membership_id', 'expected_start_date', 'expected_delivery_date',
            'purchase_order_reference', 'customer_request', 'notes',
        ];

        return $this->record->source_proposal_id ? $fields : [...$fields, 'direct_reason', 'scope'];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (! $this->orderCaseId && ! $this->caseItemsOnly && request()->query('aba') !== 'itens' && ($case = $this->editingCase())) {
            $this->redirect(ServiceCaseResource::orderUrl($case, 'informacoes'));
        }
        $this->fingerprint = $this->record->fingerprint();

        $data = DraftForm::display($this->record->planningData(), $this->record->initialRevision);
        if ($this->orderCaseId) {
            return Arr::only($data, ['customer_id', ...$this->planningFields()]);
        }

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            if ($this->orderCaseId) {
                // Restore the saved items, modes and locations from the plan, including inherited defaults.
                $base = DraftForm::display($record->planningData(), $record->initialRevision);
                $data = Arr::only($data, $this->planningFields()) + $base;
            }

            return DraftForm::save($data, $record, $this->fingerprint);
        } catch (ValidationException $failure) {
            if (isset($failure->errors()['revision'])) {
                Notification::make()->danger()->persistent()->title('Planejamento desatualizado')->body($failure->getMessage())->send();
                $this->halt();
            }
            throw FormErrors::forSchema($failure, $this->form);
        }
    }

    protected function getRedirectUrl(): string
    {
        if ($this->orderCaseId) {
            return ServiceCaseResource::orderUrl($this->editingCase(), 'visualizar');
        }
        if ($url = ServiceCaseResource::forSource($this->record, $this->caseTab)) {
            return $url;
        }

        return WorkOrderResource::getUrl('view', ['record' => $this->record]);
    }
}
