<?php

namespace App\Filament\Resources\WorkOrderResource\Pages;

use App\Actions\Executions\ExecutionRegistration;
use App\Actions\Executions\RecordExecutionItem;
use App\Enums\ExecutionItemStatus;
use App\Enums\PermissionKey;
use App\Filament\Resources\AssetCustodyEventResource;
use App\Filament\Resources\AssetResource;
use App\Filament\Resources\CertificateResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\CatalogFields;
use App\Filament\Support\FormErrors;
use App\Filament\Support\OptionalSection;
use App\Filament\Support\Progressive;
use App\Filament\Support\RegistrationActions;
use App\Models\Asset;
use App\Models\Certificate;
use App\Models\CustomerLocation;
use App\Models\Service;
use App\Models\ServiceExecutionItem;
use App\Models\TenantMembership;
use App\Services\Certificates\CertificateDraftEligibility;
use App\Services\Executions\RevisionCoverage;
use App\Services\Files\PrivateFiles;
use App\Services\Interventions\NextIntervention;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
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
use Illuminate\Support\Arr;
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

    #[Locked]
    public array $suggestedIntervention = [];

    public ?array $data = [];

    public function mount(int|string $record, ?int $item = null, ?int $planned = null, ?int $repeat = null): void
    {
        $this->record = $this->resolveRecord($record);
        $this->itemId = $item;
        $this->authorizeItem();
        if ($item) {
            $execution = $this->item();
            $timezone = app(TenantContext::class)->tenant()->timezone;
            $this->fingerprint = app(RecordExecutionItem::class)->fingerprint($execution);
            if ($execution->asset_id && $execution->status === ExecutionItemStatus::Performed) {
                $this->suggestedIntervention = NextIntervention::suggest($execution->service_snapshot, $execution->performed_on?->toDateString());
            }
            $this->form->fill($execution->only('classification', 'non_execution_reason', 'notes') + [
                'status' => $execution->status->value,
                'non_execution_kind' => $execution->discrepancies->contains('kind', 'not_found') ? 'not_found' : 'not_performed',
                'performed_on' => $execution->performed_on?->toDateString(),
                'started_at' => $execution->started_at?->setTimezone($timezone)->format('Y-m-d H:i:s'),
                'ended_at' => $execution->ended_at?->setTimezone($timezone)->format('Y-m-d H:i:s'),
                'technical' => Arr::except($execution->currentTechnicalRecord?->data ?? [], ['next_intervention']),
                'next_intervention' => NextIntervention::fields($execution->currentTechnicalRecord?->data['next_intervention'] ?? []),
            ]);
        } else {
            $this->registrationKey = (string) Str::uuid();
            $revision = $this->record->releasedRevision;
            $planned ??= request()->integer('planned') ?: null;
            $repeat ??= request()->integer('repeat') ?: null;
            $previous = $repeat ? $this->record->executionItems()->findOrFail($repeat) : null;
            abort_if($previous && ! $previous->status->final(), 403);
            $planned = $previous ? app(RevisionCoverage::class)->lineForRepeat($revision, $previous)?->id : $planned;
            $line = $planned ? $revision->items()->findOrFail($planned) : null;
            $modes = collect($revision->snapshot['items'])->pluck('planned_mode')->unique();
            $mode = $previous?->execution->mode->value ?? $line?->planned_mode ?? ($modes->count() === 1 ? $modes->first() : null);
            $local = $previous?->location_snapshot ?? $line?->planning_snapshot['location'] ?? null;
            $locationId = $mode === 'field' ? ($local['id'] ?? null) : null;
            $locationName = ($local['kind'] ?? null) === 'other' ? $local['name'] : null;
            $this->form->fill([
                'customer_id' => $this->record->customer_id, 'planned_item_id' => $line?->id, 'service_id' => $previous?->service_id ?? $line?->service_id,
                'asset_id' => $previous?->asset_id ?? $line?->asset_id, 'quantity' => $previous?->quantity ?? 1, 'repeated_from_item_id' => $previous?->id,
                'mode' => $mode, 'customer_location_id' => $locationId, 'location_name' => $locationName, 'location_kind' => $local['kind'] ?? null, 'responsible_membership_id' => app(TenantContext::class)->membership()->id,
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
        return $this->itemId ? $this->record->executionItems()->with(['currentTechnicalRecord', 'discrepancies', 'plannedItem', 'asset', 'execution', 'responsible.user', 'registeredBy.user', 'attachments.file'])->findOrFail($this->itemId) : null;
    }

    public function getTitle(): string
    {
        return $this->itemId ? 'Execução do serviço' : 'Registrar execução';
    }

    public function getSubheading(): string
    {
        return 'OS '.$this->record->number->display_number.' · '.$this->record->releasedRevision->snapshot['customer']['legal_name'];
    }

    private function refreshIntervention(Get $get, Set $set): void
    {
        // Recalculate only while the technician has kept the suggested values.
        $current = (array) $get('next_intervention');
        $automatic = array_filter(Arr::except($current, ['notes']), filled(...)) == $this->suggestedIntervention;

        $suggestion = [];
        if ($get('status') === ExecutionItemStatus::Performed->value && filled($get('performed_on'))) {
            $item = $this->item();
            if ($item ? $item->asset_id : $get('asset_id')) {
                $service = $item ? $item->service_snapshot : Service::query()
                    ->find($get->integer('service_id'), ['recurrence_value', 'recurrence_unit', 'recurrence_source'])?->toArray();
                $suggestion = NextIntervention::suggest($service ?? [], $get('performed_on'));
            }
        }

        $this->suggestedIntervention = $suggestion;
        if ($automatic) {
            $set('next_intervention', $suggestion + Arr::only($current, ['notes']) + array_fill_keys(NextIntervention::FIELDS, null));
        }
    }

    public function form(Schema $schema): Schema
    {
        $contextSelected = Progressive::after(['planned_item_id', 'service_id'], enabled: ! $this->itemId);
        $sections = [];
        if (! $this->itemId) {
            $registrations = new RegistrationActions(new ExecutionRegistration($this->record));
            $services = Service::query()->orderBy('name')->get(['id', 'name', 'requires_asset'])->keyBy('id');
            $sections[] = Section::make('Equipamento e serviço')->icon('heroicon-o-wrench-screwdriver')->compact()->columns(2)->schema([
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
                            $local = $line->planning_snapshot['location'] ?? null;
                            $set('customer_location_id', $line->planned_mode === 'field' ? ($local['id'] ?? null) : null);
                            $set('location_name', ($local['kind'] ?? null) === 'other' ? $local['name'] : null);
                            $set('location_kind', $local['kind'] ?? null);
                        }
                    })->afterStateUpdated($this->refreshIntervention(...))->columnSpanFull(),
                Select::make('service_id')->tap(CatalogFields::searchable(...))->label('Serviço desta execução')->options($services->pluck('name', 'id'))->required()->live()
                    ->afterStateUpdated(function (Set $set, $state) use ($services) {
                        if ($services->get($state)?->requires_asset === false) {
                            $set('asset_id', null);
                        }
                    })
                    ->afterStateUpdated($this->refreshIntervention(...)),
                Select::make('asset_id')->tap(CatalogFields::searchable(...))->tap($contextSelected)->label('Equipamento')->options(fn () => Asset::query()->where('customer_id', $this->record->customer_id)->orderBy('internal_code')->get()->mapWithKeys(fn ($a) => [$a->id => implode(' · ', array_filter($a->only('internal_code', 'name', 'tag', 'serial_number')))]))
                    ->visible(fn (Get $get) => $services->get($get('service_id'))?->requires_asset !== false)
                    ->live()->belowContent($registrations->asset())->afterStateUpdated(fn (Set $set, $state) => filled($state) ? $set('quantity', 1) : null)
                    ->afterStateUpdated($this->refreshIntervention(...)),
                TextInput::make('quantity')->tap($contextSelected)->label('Quantidade')->required()->default(1)->inputMode('decimal')->dehydrateStateUsing(fn ($state) => str_replace(',', '.', (string) $state))
                    ->readOnly(fn (Get $get) => filled($get('asset_id'))),
                Textarea::make('difference_reason')->tap($contextSelected)->label('Motivo da alteração ou do serviço adicional')->placeholder('O cliente pediu a inclusão de um manômetro no local.')->maxLength(10000)->rows(2)->columnSpanFull(),
            ]);
            $sections[] = Section::make('Local e responsável')->tap($contextSelected)->icon('heroicon-o-map-pin')->compact()->columns(2)->schema([
                Select::make('mode')->label('Modalidade')->options(['field' => 'Campo', 'laboratory' => 'Laboratório'])->required()->live()
                    ->afterStateUpdated(function (Set $set, $state) {
                        $set('customer_location_id', null);
                        $set('location_name', null);
                        $set('location_kind', null);
                    }),
                Select::make('responsible_membership_id')->label('Técnico responsável')->required()->searchable()
                    ->options(fn () => TenantMembership::query()->where('tenant_id', app(TenantContext::class)->tenantId())
                        ->where('status', 'active')->whereNull('disabled_at')->whereHas('user', fn ($q) => $q->whereNull('disabled_at'))
                        ->when(Gate::denies(PermissionKey::WorkOrdersAssign->value), fn ($q) => $q->whereKey(app(TenantContext::class)->membership()->id))
                        ->with('user')->get()->mapWithKeys(fn ($member) => [$member->id => $member->user->name]))
                    ->disabled(fn () => Gate::denies(PermissionKey::WorkOrdersAssign->value))->dehydrated(),
                Select::make('location_kind')->label('Onde ocorreu o atendimento?')->hintIcon('heroicon-o-map-pin', tooltip: 'Confira o local real. Se for diferente do planejado, informe a alteração.')->options(fn (Get $get) => $get('mode') === 'laboratory'
                    ? ['own_laboratory' => 'Laboratório próprio', 'other' => 'Outro local']
                    : ['customer_location' => 'Instalação do cliente', 'other' => 'Outro local'])->live()
                    ->afterStateUpdated(function (Set $set) {
                        $set('customer_location_id', null);
                        $set('location_name', null);
                    }),
                Select::make('customer_location_id')->label('Instalação do cliente')->options(fn () => CustomerLocation::query()->where('active', true)->where('customer_id', $this->record->customer_id)->orderBy('name')->pluck('name', 'id'))->searchable()->live()
                    ->belowContent($registrations->location())
                    ->visible(fn (Get $get) => $get('mode') === 'field' && (blank($get('location_kind')) || $get('location_kind') === 'customer_location')),
                TextInput::make('location_name')->label('Nome do local de atendimento')->maxLength(255)
                    ->visible(fn (Get $get) => $get('location_kind') === 'other' || (blank($get('location_kind')) && ($get('mode') === 'laboratory' || ($get('mode') === 'field' && ! $get('customer_location_id')))))
                    ->required(fn (Get $get) => $get('location_kind') === 'other' || (blank($get('location_kind')) && $get('mode') === 'field' && ! $get('customer_location_id')))
                    ->placeholder(fn (Get $get) => $get('mode') === 'laboratory' ? app(TenantContext::class)->tenant()->getFilamentName() : 'Informe o local da execução'),
            ]);

        }
        $sections[] = Section::make('Situação do serviço')->tap($contextSelected)->icon('heroicon-o-clipboard-document-check')->compact()->columns(2)->schema([
            Select::make('status')->label('Situação')->options(collect(ExecutionItemStatus::cases())->mapWithKeys(fn ($status) => [$status->value => $status->getLabel()])->all())->required()->live()
                ->afterStateUpdated($this->refreshIntervention(...)),
            Select::make('classification')->label('Acreditação do serviço')->options(['accredited' => 'Acreditado', 'non_accredited' => 'Não acreditado']),
            DatePicker::make('performed_on')->label('Data de execução do serviço')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Informe quando o serviço foi realizado, mesmo se estiver registrando depois.')->required(fn (Get $get) => $get('status') === 'performed')
                ->live(onBlur: true)->afterStateUpdated($this->refreshIntervention(...)),
            DateTimePicker::make('started_at')->label('Início real')->required(fn (Get $get) => $get('status') === 'in_progress')->seconds(false)->format('Y-m-d H:i:s'),
            DateTimePicker::make('ended_at')->label('Término real')->seconds(false)->format('Y-m-d H:i:s'),
            Select::make('non_execution_kind')->label('Situação encontrada')->options(['not_performed' => 'Serviço não realizado por outro motivo', 'not_found' => 'Equipamento não localizado'])
                ->default('not_performed')->required()->validationMessages(['required' => 'Selecione a situação encontrada.'])->visible(fn (Get $get) => $get('status') === 'not_performed')
                ->disabled(fn () => $this->itemId && $this->item()?->status->final())->columnSpanFull(),
            Textarea::make('non_execution_reason')->label('Motivo de não realização ou interrupção')->visible(fn (Get $get) => in_array($get('status'), ['not_performed', 'interrupted'], true))->required()->validationMessages(['required' => 'Informe o motivo da não realização ou interrupção.'])->maxLength(10000)->columnSpanFull(),
            OptionalSection::make('Observações', 'heroicon-o-pencil-square', ['notes'])->schema([
                Textarea::make('notes')->label('Observações')->hiddenLabel()->rows(2)->maxLength(10000)->columnSpanFull(),
            ]),
        ]);
        $sections[] = OptionalSection::make('Registro técnico', 'heroicon-o-document-text', ['technical'])->tap($contextSelected)->schema([
            ...collect(RecordExecutionItem::TECHNICAL_FIELDS)->map(fn ($label, $key) => Textarea::make('technical.'.$key)->label($label)->maxLength(20000)->rows(2))->values()->all(),
        ]);
        $sections[] = OptionalSection::make('Próxima intervenção', 'heroicon-o-calendar-days', ['next_intervention'])->key('nextIntervention')->tap($contextSelected)
            ->description(fn () => $this->suggestedIntervention
                ? 'O serviço sugere '.CarbonImmutable::parse($this->suggestedIntervention['next_due_date'])->format('d/m/Y').'. Justifique se escolher outra data.'
                : 'Previsão opcional para este equipamento e serviço.')
            ->visible(fn (Get $get) => $get('status') === 'performed' && filled($this->itemId ? $this->item()?->asset_id : $get('asset_id')))
            ->headerActions([
                Action::make('clearIntervention')->label('Limpar prazo')->color('gray')->link()
                    ->visible(fn () => ! $this->itemId || Gate::allows('record', $this->item()))
                    ->action(fn (Set $set) => $set('next_intervention', array_fill_keys(NextIntervention::FIELDS, null))),
            ])
            ->columns(2)->schema([
                DatePicker::make('next_intervention.next_due_date')->label('Data prevista')->placeholder('Não definida'),
                Select::make('next_intervention.source')->label('Origem do prazo')->options(NextIntervention::SOURCES),
                TextInput::make('next_intervention.recurrence_value')->label('Periodicidade')->integer()->minValue(1)->maxValue(9999),
                Select::make('next_intervention.recurrence_unit')->label('Unidade')->options(NextIntervention::UNITS),
                Textarea::make('next_intervention.notes')->label('Observações ou justificativa')->maxLength(10000)->rows(2)->columnSpanFull(),
            ])->collapsible();
        $sections[] = Textarea::make('change_reason')->label('Motivo da nova versão do registro técnico')->maxLength(10000)->rows(2)
            ->visible(fn () => $this->item()?->current_technical_record_id !== null);

        return $schema->statePath('data')->components($sections)->disabled(fn () => $this->itemId && Gate::denies('record', $this->item()));
    }

    public function save(): void
    {
        $this->authorizeItem();
        $action = app(RecordExecutionItem::class);
        $data = $this->form->getState();
        if (isset($data['next_intervention']) && ! array_filter($data['next_intervention'], filled(...))) {
            if ($this->suggestedIntervention || $this->itemId) {
                $data['next_intervention'] = [];
            } else {
                unset($data['next_intervention']);
            }
        }
        try {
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

        $custody = $item?->asset_id ? $this->record->custodyEvents()->where('asset_id', $item->asset_id)->latest('id')->first() : null;

        $plannedId = $this->data['planned_item_id'] ?? null;
        $line = $item ? $item->plannedItem : (filled($plannedId) ? $this->record->releasedRevision->items()->find($plannedId) : null);

        return ['technicalInstructions' => $line?->planning_snapshot['technical_instructions'] ?? null, 'executionItem' => $item, 'technicalHistory' => $item?->technicalRecords()->latest('version_no')->limit(10)->get(),
            'custody' => $custody, 'custodyUrl' => AssetCustodyEventResource::forSource($this->record)];
    }

    protected function getHeaderActions(): array
    {
        $back = ServiceCaseResource::forSource($this->record, 'execucao');

        return [
            Action::make('case')->label('Voltar ao atendimento')->color('gray')->url($back)->visible((bool) $back),
            Action::make('certificate')->label(fn () => $this->item()?->certificates()->exists() ? 'Abrir certificado' : 'Elaborar certificado')
                ->icon('heroicon-o-document-check')
                ->visible(function () {
                    $item = $this->item();
                    if (! $item || Gate::denies('viewAny', Certificate::class)) {
                        return false;
                    }
                    $certificate = $item->certificates()->first();

                    return $certificate ? Gate::allows('view', $certificate) : Gate::allows('create', Certificate::class) && CertificateDraftEligibility::eligible($item);
                })->url(function () {
                    $item = $this->item();
                    $certificate = $item->certificates()->first();

                    return $certificate ? CertificateResource::getUrl('edit', ['record' => $certificate->id])
                        : CertificateResource::getUrl('index', ['action' => 'createDraft', 'actionArguments' => ['execution_item_id' => $item->id]]);
                }),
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
