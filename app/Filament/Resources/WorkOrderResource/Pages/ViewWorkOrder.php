<?php

namespace App\Filament\Resources\WorkOrderResource\Pages;

use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Enums\PermissionKey;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\AssetCustodyEventResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\FormErrors;
use App\Models\ActivityLog;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Certificate;
use App\Models\CustomerContact;
use App\Models\CustomerLocation;
use App\Models\Service;
use App\Services\Executions\PlannedItemProgress;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

class ViewWorkOrder extends ViewRecord
{
    use WithPagination;

    #[Url]
    public string $tab = 'summary';

    protected static string $resource = WorkOrderResource::class;

    protected string $view = 'filament.work-orders.view';

    #[Locked]
    public string $fingerprint = '';

    protected function fillForm(): void
    {
        if ($this->record->operational_status === WorkOrderStatus::Draft) {
            $this->fingerprint = $this->record->fingerprint();
        }
    }

    public function getTitle(): string
    {
        return $this->record->releasedRevision?->snapshot['number'] ?? 'Conferir rascunho';
    }

    protected function getViewData(): array
    {
        $order = $this->record;
        $revision = $order->releasedRevision ?? $order->initialRevision;
        if ($revision->snapshot) {
            $canAudit = Gate::allows(PermissionKey::AuditView->value);
            $tab = in_array($this->tab, ['summary', 'planning', 'executions', 'comparison', ...($canAudit ? ['history'] : [])], true) ? $this->tab : 'summary';
            $canCertificates = $tab === 'executions' && Gate::allows('viewAny', Certificate::class);
            $history = $tab === 'history' ? ActivityLog::query()->select('activity_logs.*', 'users.name as actor_name')->leftJoin('users', 'users.id', '=', 'activity_logs.actor_user_id')->where('activity_logs.tenant_id', $order->tenant_id)->where('activity_logs.customer_id', $order->customer_id)
                ->where(fn ($q) => $q->where(fn ($q) => $q->where('subject_type', 'work_order')->where('subject_id', $order->id))
                    ->orWhere(fn ($q) => $q->where('subject_type', 'work_order_revision')->whereIn('subject_id', $order->releasedRevision()->select('id')))
                    ->orWhere(fn ($q) => $q->where('subject_type', 'service_execution_item')->whereIn('subject_id', $order->executionItems()->select('id')))
                    ->orWhere(fn ($q) => $q->where('subject_type', 'execution_discrepancy')->whereIn('subject_id', $order->executionDiscrepancies()->select('id')))
                    ->orWhere(fn ($q) => $q->where('subject_type', 'asset_custody_event')->whereIn('subject_id', $order->custodyEvents()->select('id'))))
                ->latest('activity_logs.id')->paginate(10, pageName: 'historyPage') : null;
            $planned = collect($revision->snapshot['items'])->groupBy(fn ($line) => $line['service']['id'].'|'.($line['type']['name'] ?? $line['service']['billing_unit']))
                ->map(fn ($lines) => ['service' => $lines->first()['service']['name'], 'unit' => $lines->first()['type']['name'] ?? $lines->first()['service']['billing_unit'],
                    'quantity' => $lines->reduce(fn ($total, $line) => bcadd($total, $line['quantity'], 3), '0')]);
            $plannedLines = in_array($tab, ['executions', 'comparison'], true)
                ? $revision->items()->with('executionItems:id,tenant_id,customer_id,work_order_id,planned_item_id,service_id,asset_id,asset_snapshot,repeated_from_item_id,status,quantity')
                    ->orderBy('line_no')->paginate(10, pageName: $tab === 'comparison' ? 'comparisonPage' : 'plannedPage') : null;
            $progress = app(PlannedItemProgress::class);
            $lineProgress = $plannedLines?->getCollection()->mapWithKeys(fn ($line) => [$line->id => $progress->calculate($line, $line->executionItems)]);
            $discrepancies = $tab === 'comparison' ? $order->executionDiscrepancies()->with(['plannedItem', 'executionItem.execution.workOrder', 'detectedBy.user'])->latest('id')->paginate(10, pageName: 'differencesPage') : null;

            return ['plan' => $revision->snapshot, 'draft' => false, 'tab' => $tab, 'canAudit' => $canAudit, 'canCertificates' => $canCertificates, 'planned' => $planned, 'timezone' => app(TenantContext::class)->tenant()->timezone,
                'executionItems' => $tab === 'executions' ? $order->executionItems()->with(['responsible.user', 'execution', 'discrepancies'])
                    ->when($canCertificates, fn ($query) => $query->with(['certificates.workingRevision', 'certificates.number']))
                    ->latest('id')->paginate(10, pageName: 'itemsPage') : null,
                'itemCounts' => $order->executionItems()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
                'plannedLines' => $plannedLines, 'lineProgress' => $lineProgress, 'discrepancies' => $discrepancies,
                'history' => $history];
        }
        $plan = $order->planningData();
        $items = collect($plan['items']);
        $services = Service::query()->whereKey($items->pluck('service_id')->all())->get()->keyBy('id');
        $types = AssetType::query()->whereKey($items->pluck('asset_type_id')->filter()->all())->get()->keyBy('id');
        $assets = Asset::query()->where('customer_id', $order->customer_id)->whereKey($items->pluck('asset_id')->filter()->all())->get()->keyBy('id');
        $locations = CustomerLocation::query()->where('customer_id', $order->customer_id)->get()->keyBy('id');
        foreach ($plan['items'] as &$line) {
            $line['service'] = $services->get($line['service_id']);
            $line['asset'] = $assets->get($line['asset_id']);
            $line['type'] = $types->get($line['asset_type_id']);
            $line['location'] = $locations->get($line['customer_location_id'] ?? $revision->default_location_id);
        }

        return ['draft' => true, 'plan' => $plan + [
            'customer' => $order->customer, 'contact' => CustomerContact::query()->where('customer_id', $order->customer_id)->find($revision->customer_contact_id),
            'location' => $revision->location, 'coordinator' => $order->coordinator?->user->name,
        ]];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('registerExecution')->label('Registrar execução')->icon('heroicon-m-plus')
                ->visible(fn () => $this->tab !== 'executions' && Gate::allows('recordExecution', $this->record))
                ->url(fn () => WorkOrderResource::getUrl('execution-item', ['record' => $this->record])),
            Action::make('equipmentReceipts')->label('Recebimento')->icon('heroicon-o-inbox-arrow-down')->color('gray')
                ->visible(fn () => AssetCustodyEventResource::canViewAny())
                ->url(fn () => AssetCustodyEventResource::getUrl('index', ['filters' => ['work_order_id' => ['value' => $this->record->id]]])),
            EditAction::make()->label('Editar rascunho')->color('gray'),
            Action::make('release')->label('Liberar OS')->icon('heroicon-m-check-circle')
                ->visible(fn () => $this->record->operational_status === WorkOrderStatus::Draft)
                ->authorize('release')->requiresConfirmation()->modalHeading('Liberar a revisão 00?')
                ->modalDescription('Confirme a autorização fictícia para todo o escopo conferido. A OS receberá o número definitivo e esta revisão ficará bloqueada para edição.')
                ->modalSubmitActionLabel('Confirmar liberação')->closeModalByClickingAway(false)->unsavedChangesAlert()
                ->schema([
                    TextInput::make('authorized_by_name')->label('Quem autorizou')->maxLength(255)->required(),
                    Select::make('method')->label('Meio da autorização')->options(ReleaseWorkOrder::METHODS)->required(),
                    DateTimePicker::make('occurred_at')->label(fn () => 'Data e hora da autorização ('.app(TenantContext::class)->tenant()->timezone.')')->seconds(false)->format('Y-m-d H:i:s')->required(),
                    TextInput::make('reference')->label('Referência da autorização')->placeholder('Ex. PED-DEMO-01')->maxLength(255)->required(),
                ])->action(function (Action $action, array $data) {
                    try {
                        $opened = app(ReleaseWorkOrder::class)->execute(Filament::auth()->user(), $this->record, $this->fingerprint, $data);
                    } catch (ValidationException $failure) {
                        if (Arr::only($failure->errors(), ['authorized_by_name', 'occurred_at', 'method', 'reference'])) {
                            throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                        }
                        Notification::make()->danger()->persistent()->title('Não foi possível liberar')->body(implode(' ', Arr::flatten($failure->errors())))->send();
                        $action->halt();
                    }
                    Notification::make()->success()->title('OS liberada')->body($opened->number->display_number.' · Revisão 00')->send();
                    $this->redirect(WorkOrderResource::getUrl('view', ['record' => $opened]));
                }),
        ];
    }
}
