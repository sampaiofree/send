<?php

namespace App\Filament\Resources\WorkOrderResource\Pages;

use App\Actions\Executions\ExecutionRegistration;
use App\Actions\Executions\RecordExecutionItem;
use App\Enums\ExecutionItemStatus;
use App\Enums\PermissionKey;
use App\Filament\Resources\AssetResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\FormErrors;
use App\Filament\Support\RegistrationActions;
use App\Models\Asset;
use App\Models\CustomerLocation;
use App\Models\Service;
use App\Models\ServiceExecutionItem;
use App\Services\Files\PrivateFiles;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class ServiceExecutionItemPage extends Page
{
    use HasUnsavedDataChangesAlert;
    use InteractsWithRecord;

    protected static string $resource = WorkOrderResource::class;

    protected string $view = 'filament.work-orders.execution-item';

    #[Locked]
    public ?int $itemId = null;

    #[Locked]
    public string $registrationKey = '';

    #[Locked]
    public string $fingerprint = '';

    public ?array $data = [];

    public function mount(int|string $record, ?int $item = null, ?int $planned = null, ?int $attendance = null, ?int $repeat = null): void
    {
        $this->record = $this->resolveRecord($record);
        $this->itemId = $item;
        $this->authorizeItem();
        if ($item) {
            $execution = $this->item();
            $timezone = app(TenantContext::class)->tenant()->timezone;
            $this->fingerprint = app(RecordExecutionItem::class)->fingerprint($execution);
            $this->form->fill($execution->only('classification', 'non_execution_reason', 'notes') + [
                'status' => $execution->status->value,
                'performed_on' => $execution->performed_on?->toDateString(),
                'started_at' => $execution->started_at?->setTimezone($timezone)->format('Y-m-d H:i:s'),
                'ended_at' => $execution->ended_at?->setTimezone($timezone)->format('Y-m-d H:i:s'),
                'technical' => $execution->currentTechnicalRecord?->data ?? [],
            ]);
        } else {
            $this->registrationKey = (string) Str::uuid();
            $revision = $this->record->releasedRevision;
            $planned ??= request()->integer('planned') ?: null;
            $attendance ??= request()->integer('attendance') ?: null;
            $repeat ??= request()->integer('repeat') ?: null;
            $previous = $repeat ? $this->record->executionItems()->findOrFail($repeat) : null;
            abort_if($previous && ! $previous->status->final(), 403);
            $planned = $previous?->planned_item_id ?? $planned;
            $line = $planned ? $revision->items()->findOrFail($planned) : null;
            $visit = $attendance ? $this->record->executions()->findOrFail($attendance) : null;
            if ($visit) {
                Gate::authorize('record', $visit);
            }
            $modes = collect($revision->snapshot['items'])->pluck('planned_mode')->unique();
            $mode = $visit?->mode->value ?? $line?->planned_mode ?? ($modes->count() === 1 ? $modes->first() : null);
            $locationId = $mode === 'field' ? ($line?->customer_location_id ?? $revision->default_location_id) : null;
            if (! $visit && ($locationId || $mode === 'laboratory')) {
                $visit = $this->record->executions()->where('responsible_membership_id', app(TenantContext::class)->membership()->id)
                    ->where('mode', $mode)->whereIn('status', ['open', 'in_progress'])
                    ->where('customer_location_id', $locationId)
                    ->when($mode === 'laboratory', fn ($q) => $q->where('location_snapshot->name', app(TenantContext::class)->tenant()->getFilamentName()))
                    ->latest('id')->first();
            }
            $this->form->fill([
                'customer_id' => $this->record->customer_id, 'planned_item_id' => $line?->id, 'service_id' => $previous?->service_id ?? $line?->service_id,
                'asset_id' => $previous?->asset_id ?? $line?->asset_id, 'quantity' => 1, 'repeated_from_item_id' => $previous?->id,
                'mode' => $mode, 'service_execution_id' => $visit?->id, 'customer_location_id' => $locationId,
                'status' => ExecutionItemStatus::Pending->value, 'technical' => [],
            ]);
        }
        $this->rememberData();
    }

    public function hydrate(): void
    {
        $this->authorizeItem();
    }

    private function authorizeItem(): void
    {
        Gate::authorize('view', $this->record);
        if ($this->itemId) {
            Gate::authorize('view', $this->item());
        } else {
            Gate::authorize('recordExecution', $this->record);
        }
    }

    protected function item(): ?ServiceExecutionItem
    {
        return $this->itemId ? $this->record->executionItems()->with(['currentTechnicalRecord', 'discrepancies', 'asset', 'execution', 'responsible.user', 'registeredBy.user', 'attachments.file'])->findOrFail($this->itemId) : null;
    }

    public function getTitle(): string
    {
        return $this->itemId ? 'Execução do serviço' : 'Registrar execução';
    }

    public function getSubheading(): string
    {
        return 'OS '.$this->record->number->display_number.' · '.$this->record->releasedRevision->snapshot['customer']['legal_name'];
    }

    public function form(Schema $schema): Schema
    {
        $sections = [];
        if (! $this->itemId) {
            $registrations = new RegistrationActions(new ExecutionRegistration($this->record));
            $sections[] = Section::make('Equipamento e serviço')->columns(2)->schema([
                Hidden::make('customer_id')->dehydrated(false),
                Hidden::make('repeated_from_item_id'),
                Select::make('planned_item_id')->label('Item previsto na OS')->placeholder('Equipamento ou serviço adicional')->searchable()->live()
                    ->options(fn () => $this->record->releasedRevision->items()->get()->mapWithKeys(fn ($line) => [$line->id => $line->line_no.'. '.$line->description.' · '.($line->planning_snapshot['asset']['internal_code'] ?? $line->planning_snapshot['type']['name'] ?? 'Sem equipamento').' ('.$line->quantity.')']))
                    ->afterStateUpdated(function (Set $set, $state) {
                        $line = $this->record->releasedRevision->items()->find($state);
                        if ($line) {
                            $set('service_id', $line->service_id);
                            $set('asset_id', $line->asset_id);
                            $set('mode', $line->planned_mode);
                            $set('service_execution_id', null);
                        }
                    })->columnSpanFull(),
                Select::make('service_id')->label('Serviço real')->options(fn () => Service::query()->orderBy('name')->pluck('name', 'id'))->searchable()->required()->live(),
                Select::make('asset_id')->label('Equipamento')->options(fn () => Asset::query()->where('customer_id', $this->record->customer_id)->orderBy('internal_code')->get()->mapWithKeys(fn ($a) => [$a->id => implode(' · ', array_filter($a->only('internal_code', 'name', 'tag', 'serial_number')))]))
                    ->searchable()->live()->belowContent($registrations->asset())->afterStateUpdated(fn (Set $set, $state) => filled($state) ? $set('quantity', 1) : null),
                TextInput::make('quantity')->label('Quantidade')->required()->default(1)->inputMode('decimal')->dehydrateStateUsing(fn ($state) => str_replace(',', '.', (string) $state))
                    ->readOnly(fn (Get $get) => filled($get('asset_id'))),
                Textarea::make('difference_reason')->label('Motivo de diferença ou adicional')->maxLength(10000)->rows(2)->columnSpanFull(),
            ]);
            $sections[] = Section::make('Local do atendimento')->columns(2)->schema([
                Select::make('service_execution_id')->label('Atendimento existente')->placeholder('Registrar atendimento automaticamente')->searchable()->live()
                    ->options(fn () => $this->record->executions()->when(Gate::denies(PermissionKey::WorkOrdersAssign->value), fn ($q) => $q->where('responsible_membership_id', app(TenantContext::class)->membership()->id))->with('responsible.user')->latest('id')->get()->mapWithKeys(fn ($visit) => [$visit->id => $visit->mode->getLabel().' · '.$visit->location_snapshot['name'].' · '.$visit->status->getLabel().' · '.$visit->responsible->user->name]))
                    ->afterStateUpdated(function (Set $set, $state) {
                        $visit = $this->record->executions()->find($state);
                        if ($visit) {
                            $set('mode', $visit->mode->value);
                            $set('customer_location_id', $visit->customer_location_id);
                        }
                    }),
                Select::make('mode')->label('Modalidade')->options(['field' => 'Campo', 'laboratory' => 'Laboratório'])->required()->live()->afterStateUpdated(function (Set $set) {
                    $set('service_execution_id', null);
                    $set('customer_location_id', null);
                }),
                Select::make('customer_location_id')->label('Instalação do cliente')->options(fn () => CustomerLocation::query()->where('active', true)->where('customer_id', $this->record->customer_id)->orderBy('name')->pluck('name', 'id'))->searchable()->live()
                    ->visible(fn (Get $get) => ! $get('service_execution_id') && $get('mode') === 'field'),
                TextInput::make('location_name')->label('Local efetivo')->maxLength(255)->visible(fn (Get $get) => ! $get('service_execution_id') && ($get('mode') === 'laboratory' || ($get('mode') === 'field' && ! $get('customer_location_id'))))
                    ->placeholder(fn (Get $get) => $get('mode') === 'laboratory' ? app(TenantContext::class)->tenant()->getFilamentName() : 'Informe o local do atendimento'),
            ])->collapsible();
        }
        $sections[] = Section::make('Situação do serviço')->columns(2)->schema([
            Select::make('status')->label('Situação')->options(collect(ExecutionItemStatus::cases())->mapWithKeys(fn ($status) => [$status->value => $status->getLabel()])->all())->required()->live(),
            Select::make('classification')->label('Classificação efetiva')->options(['accredited' => 'Acreditado', 'non_accredited' => 'Não acreditado']),
            DatePicker::make('performed_on')->label('Data real do serviço')->required(fn (Get $get) => $get('status') === 'performed'),
            DateTimePicker::make('started_at')->label('Início real')->required(fn (Get $get) => $get('status') === 'in_progress')->seconds(false)->format('Y-m-d H:i:s'),
            DateTimePicker::make('ended_at')->label('Término real')->seconds(false)->format('Y-m-d H:i:s'),
            Textarea::make('non_execution_reason')->label('Motivo de não realização ou interrupção')->visible(fn (Get $get) => in_array($get('status'), ['not_performed', 'interrupted'], true))->required()->maxLength(10000)->columnSpanFull(),
            Textarea::make('notes')->label('Observações')->maxLength(10000)->columnSpanFull(),
        ]);
        $sections[] = Section::make('Registro técnico')->schema([
            ...collect(RecordExecutionItem::TECHNICAL_FIELDS)->map(fn ($label, $key) => Textarea::make('technical.'.$key)->label($label)->maxLength(20000)->rows(2))->values()->all(),
            Textarea::make('change_reason')->label('Motivo da nova versão')->maxLength(10000)->visible(fn () => $this->item()?->current_technical_record_id !== null),
        ])->collapsible()->collapsed();

        return $schema->statePath('data')->components($sections)->disabled(fn () => $this->itemId && Gate::denies('record', $this->item()));
    }

    public function save(): void
    {
        $this->authorizeItem();
        $action = app(RecordExecutionItem::class);
        try {
            $data = $this->form->getState();
            $item = $this->itemId ? $action->update(Filament::auth()->user(), $this->item(), $this->fingerprint, $data)
                : $action->create(Filament::auth()->user(), $this->record, $this->registrationKey, $data);
        } catch (ValidationException $failure) {
            throw FormErrors::forSchema($failure, $this->form);
        }
        $this->rememberData();
        Notification::make()->success()->title('Execução registrada')->send();
        $this->redirect(WorkOrderResource::getUrl('execution-item', ['record' => $this->record, 'item' => $item->id]));
    }

    protected function getViewData(): array
    {
        $item = $this->item();

        return ['executionItem' => $item, 'technicalHistory' => $item?->technicalRecords()->latest('version_no')->limit(10)->get()];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('attachEvidence')->label('Anexar arquivo')->icon('heroicon-m-paper-clip')->slideOver()->unsavedChangesAlert()
                ->visible(fn () => ($item = $this->item()) && Gate::allows('record', $item))
                ->schema([
                    FileUpload::make('file')->label('Foto, planilha ou PDF')->required()->storeFiles(false)->maxSize(10240),
                    Textarea::make('description')->label('Descrição')->maxLength(10000),
                ])->action(function (array $data) {
                    try {
                        app(PrivateFiles::class)->uploadExecution(Filament::auth()->user(), $this->item(), $data['file'], $data['description'] ?? null);
                    } catch (ValidationException $failure) {
                        throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                    }
                    Notification::make()->success()->title('Arquivo anexado')->send();
                }),
            Action::make('specifications')->label('Complementar especificações')->color('gray')
                ->visible(fn () => ($asset = $this->item()?->asset) && Gate::allows('update', $asset))
                ->url(fn () => AssetResource::getUrl('specifications', ['record' => $this->item()->asset]), shouldOpenInNewTab: true),
            Action::make('repeatExecution')->label('Registrar repetição')->color('gray')
                ->visible(fn () => ($item = $this->item()) && $item->status->final() && Gate::allows('record', $item))
                ->url(fn () => WorkOrderResource::getUrl('execution-item', ['record' => $this->record, 'repeat' => $this->itemId])),
        ];
    }
}
