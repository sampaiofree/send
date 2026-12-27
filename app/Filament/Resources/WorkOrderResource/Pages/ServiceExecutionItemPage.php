<?php

namespace App\Filament\Resources\WorkOrderResource\Pages;

use App\Actions\Executions\ExecutionRegistration;
use App\Actions\Executions\RecordExecutionItem;
use App\Enums\ExecutionItemStatus;
use App\Enums\PermissionKey;
use App\Enums\ServiceExecutionMode;
use App\Filament\Resources\AssetCustodyEventResource;
use App\Filament\Resources\AssetResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\CaseNavigation;
use App\Filament\Support\CatalogFields;
use App\Filament\Support\ExecutionConflict;
use App\Filament\Support\FormErrors;
use App\Filament\Support\OptionalSection;
use App\Filament\Support\Progressive;
use App\Filament\Support\RegistrationActions;
use App\Models\Asset;
use App\Models\CustomerLocation;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\ServiceExecutionItem;
use App\Models\TenantMembership;
use App\Services\Executions\RevisionCoverage;
use App\Services\Files\PrivateFiles;
use App\Services\Interventions\NextIntervention;
use App\Services\ServiceCases\CaseAccess;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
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
    use ManagesExecution;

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
        $this->returnFilters = request()->only(['responsavelExecucao', 'filtro', 'busca', 'paginaExecucao']);
        $this->authorizeItem();
        if ($item) {
            $execution = $this->item();
            $timezone = app(TenantContext::class)->tenant()->timezone;
            $this->fingerprint = app(RecordExecutionItem::class)->fingerprint($execution);
            if ($execution->asset_id && $execution->status === ExecutionItemStatus::Performed) {
                $this->suggestedIntervention = NextIntervention::suggest($execution->service_snapshot, $execution->performed_on?->toDateString());
            }
            $this->form->fill($execution->only('classification', 'non_execution_reason', 'notes') + [
                'status' => $execution->status->value, 'asset_id' => $execution->asset_id,
                'non_execution_kind' => $execution->discrepancies->contains('kind', 'not_found') ? 'not_found' : 'not_performed',
                'performed_on' => $execution->performed_on?->toDateString(),
                'started_at' => $execution->started_at?->setTimezone($timezone)->format('Y-m-d H:i:s'),
                'ended_at' => $execution->ended_at?->setTimezone($timezone)->format('Y-m-d H:i:s'),
                'technical' => Arr::except($execution->currentTechnicalRecord?->data ?? [], ['next_intervention', 'document']),
                'document' => ['technical' => $execution->currentTechnicalRecord?->data['document']['technical'] ?? []],
                'next_intervention' => NextIntervention::fields($execution->currentTechnicalRecord?->data['next_intervention'] ?? []),
            ]);
        } else {
            $this->registrationKey = (string) Str::uuid();
            $revision = $this->record->releasedRevision;
            $planned ??= request()->integer('planned') ?: null;
            $repeat ??= request()->integer('repeat') ?: null;
            $previous = $repeat ? $this->record->executionItems()->findOrFail($repeat) : null;
            abort_if($previous && (! $previous->status->final() || $previous->status === ExecutionItemStatus::Cancelled), 403);
            $planned = $previous ? app(RevisionCoverage::class)->lineForRepeat($revision, $previous)?->id : $planned;
            $line = $planned ? $revision->items()->findOrFail($planned) : null;
            $modes = collect($revision->snapshot['items'])->pluck('planned_mode')->unique();
            $mode = $previous?->execution->mode->value ?? $line?->planned_mode ?? ($modes->count() === 1 ? $modes->first() : null);
            $local = $previous?->location_snapshot ?? $line?->planning_snapshot['location'] ?? null;
            $locationId = $mode === 'field' ? ($local['id'] ?? null) : null;
            $locationName = ($local['kind'] ?? null) === 'other' ? $local['name'] : null;
            $this->form->fill([
                'customer_id' => $this->record->customer_id, 'planned_item_id' => $line?->id, 'service_id' => $previous?->service_id ?? $line?->service_id,
                'asset_id' => $previous?->asset_id ?? $line?->asset_id ?? $line?->equipmentLinks()->where('asset_id', request()->integer('equipment'))->value('asset_id'), 'quantity' => $previous?->quantity ?? 1, 'repeated_from_item_id' => $previous?->id,
                'mode' => $mode, 'customer_location_id' => $locationId, 'location_name' => $locationName, 'location_kind' => $local['kind'] ?? null, 'responsible_membership_id' => app(TenantContext::class)->membership()->id,
                'status' => $previous ? ExecutionItemStatus::InProgress->value : ExecutionItemStatus::Pending->value, 'started_at' => $previous ? now(app(TenantContext::class)->tenant()->timezone)->format('Y-m-d H:i:s') : null, 'technical' => [],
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

    private ?ServiceExecutionItem $loadedExecution = null;

    protected function item(): ?ServiceExecutionItem
    {
        return $this->loadedExecution ??= $this->itemId ? $this->record->executionItems()->with(['currentTechnicalRecord', 'discrepancies', 'plannedItem', 'asset', 'execution', 'responsible.user', 'registeredBy.user', 'attachments.file', 'service.documentDefaults'])->findOrFail($this->itemId) : null;
    }

    private function sourceCase(): ?ServiceCase
    {
        return once(fn () => ServiceCaseResource::sourceQuery($this->record)?->first());
    }

    private function caseUrl(): ?string
    {
        return ($case = $this->sourceCase())
            ? ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'execucao'] + $this->returnFilters)
            : null;
    }

    public function getBreadcrumbs(): array
    {
        if (! $case = $this->sourceCase()) {
            return parent::getBreadcrumbs();
        }

        return [
            ServiceCaseResource::getUrl('index', session(ServiceCaseResource::listKey(), [])) => 'Atendimentos',
            $this->caseUrl() => '#'.$case->display_number.' · Execução',
            $this->getTitle(),
        ];
    }

    protected function getLayoutData(): array
    {
        if ($case = $this->sourceCase()) {
            $areas = CaseNavigation::areas(...(new CaseAccess(auth()->user()))->records($case));
            CaseNavigation::register($case, $areas, 'execucao');
        }

        return parent::getLayoutData();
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
            $services = Service::query()->orderBy('name')->pluck('name', 'id');
            $sections[] = Section::make('Equipamento e serviço')->icon('heroicon-o-wrench-screwdriver')->compact()->columns(2)->schema([
                Hidden::make('customer_id')->dehydrated(false),
                Hidden::make('repeated_from_item_id'),
                Select::make('planned_item_id')->disabled(fn (Get $get) => filled($get('repeated_from_item_id')))->dehydrated()->label('Item previsto na OS')->placeholder('Equipamento ou serviço adicional')->searchable()->live()
                    ->options(fn () => $this->record->releasedRevision->items()->get()->mapWithKeys(fn ($line) => [$line->id => $line->line_no.'. '.$line->description.' · '.($line->planning_snapshot['asset']['internal_code'] ?? $line->planning_snapshot['type']['name'] ?? (($line->planning_snapshot['service']['requires_asset'] ?? false) ? 'A identificar' : 'Sem equipamento')).' ('.$line->quantity.')']))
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
                Select::make('service_id')->disabled(fn (Get $get) => filled($get('repeated_from_item_id')))->dehydrated()->tap(CatalogFields::searchable(...))->label('Serviço desta execução')->options($services)->required()->live()
                    ->afterStateUpdated($this->refreshIntervention(...)),
                Select::make('asset_id')->disabled(fn (Get $get) => filled($get('repeated_from_item_id')))->dehydrated()->tap(CatalogFields::searchable(...))->tap($contextSelected)->label('Equipamento')->options(fn () => Asset::query()->where('customer_id', $this->record->customer_id)->orderBy('internal_code')->get()->mapWithKeys(fn ($a) => [$a->id => implode(' · ', array_filter($a->only('internal_code', 'name', 'tag', 'serial_number')))]))
                    ->live()->belowContent($registrations->asset())->afterStateUpdated(fn (Set $set, $state) => filled($state) ? $set('quantity', 1) : null)
                    ->afterStateUpdated($this->refreshIntervention(...)),
                TextInput::make('quantity')->tap($contextSelected)->label('Quantidade')->required()->default(1)->inputMode('decimal')->dehydrateStateUsing(fn ($state) => str_replace(',', '.', (string) $state))
                    ->readOnly(fn (Get $get) => filled($get('asset_id'))),
                ExecutionConflict::field($this->record),
                Textarea::make('difference_reason')->tap($contextSelected)->label(fn (Get $get) => $get('repeated_from_item_id') ? 'Motivo da repetição' : 'Motivo da alteração ou do serviço adicional')->required(fn (Get $get) => filled($get('repeated_from_item_id')))->placeholder('O cliente pediu a inclusão de um manômetro no local.')->maxLength(10000)->rows(2)->columnSpanFull(),
            ]);
            $sections[] = Section::make('Local e responsável')->tap($contextSelected)->icon('heroicon-o-map-pin')->compact()->columns(2)->schema([
                Select::make('mode')->label('Modalidade')->options(ServiceExecutionMode::SINGLE_OPTIONS)->required()->live()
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
                    ->disabled(fn (Get $get) => $get('status') !== 'pending' || Gate::denies(PermissionKey::WorkOrdersAssign->value))->dehydrated(),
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
        if ($this->item()?->status === ExecutionItemStatus::Pending && $this->item()->asset_id) {
            $sections[] = Hidden::make('asset_id')->default($this->item()->asset_id)->dehydrated(false);
            $sections[] = ExecutionConflict::field($this->record, $this->itemId);
        }
        $sections[] = Section::make('Situação do serviço')->tap($contextSelected)->disabled(fn () => $this->item()?->status->final() ?? false)->icon('heroicon-o-clipboard-document-check')->compact()->columns(2)->schema([
            Select::make('status')->label('Situação')
                ->helperText(fn (Get $get) => $get('status') === 'in_progress' ? 'Para concluir, escolha Executado e informe a data e o término do serviço.' : null)
                ->options(collect(ExecutionItemStatus::cases())->reject(fn ($case) => $case === ExecutionItemStatus::Pending && $this->item()?->status === ExecutionItemStatus::InProgress)->reject(fn ($case) => $case === ExecutionItemStatus::Cancelled && $this->item()?->status !== $case)->mapWithKeys(fn ($status) => [$status->value => $status->getLabel()])->all())->required()->live()
                ->afterStateUpdated(function (Get $get, Set $set) {
                    if (! $this->itemId && $get('status') !== 'pending') {
                        $set('responsible_membership_id', app(TenantContext::class)->membership()->id);
                    }
                    $this->refreshIntervention($get, $set);
                }),
            Select::make('classification')->live()->label('Acreditação do serviço')->options(['accredited' => 'Acreditado', 'non_accredited' => 'Não acreditado']),
            ...($this->itemId ? [Textarea::make('difference_reason')->label('Justificativa da divergência de classificação')->required()->rows(2)->columnSpanFull()
                ->visible(fn (Get $get) => filled($get('classification')) && in_array($this->item()?->plannedItem?->classification_hint, ['accredited', 'non_accredited'], true) && $get('classification') !== $this->item()?->classification && $get('classification') !== $this->item()?->plannedItem?->classification_hint)] : []),
            DatePicker::make('performed_on')->label('Data de execução do serviço')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Informe quando o serviço foi realizado, mesmo se estiver registrando depois.')->required(fn (Get $get) => $get('status') === 'performed')
                ->live(onBlur: true)->afterStateUpdated($this->refreshIntervention(...)),
            DateTimePicker::make('started_at')->label('Início real')->required(fn (Get $get) => $get('status') === 'in_progress')->seconds(false)->format('Y-m-d H:i:s'),
            DateTimePicker::make('ended_at')->label('Término real')
                ->required(fn (Get $get) => $this->item()?->status === ExecutionItemStatus::InProgress && $get('status') === 'performed')
                ->seconds(false)->format('Y-m-d H:i:s'),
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
        if ($execution = $this->item()) {
            $sections[] = $this->measurements($execution);
        }
        $sections[] = Textarea::make('change_reason')->label('Motivo da nova versão do registro técnico')->maxLength(10000)->rows(2)
            ->visible(fn () => $this->item()?->status->final() && Gate::allows('record', $this->item()))->required();

        return $schema->statePath('data')->components($sections)->disabled(fn () => $this->itemId && Gate::denies('record', $this->item()));
    }

    public function save(): void
    {
        $this->authorizeItem();
        $correcting = $this->item()?->status->final() ?? false;
        $action = app(RecordExecutionItem::class);
        $data = $this->form->getState();
        if ($correcting) {
            $item = $this->item();
            $zone = app(TenantContext::class)->tenant()->timezone;
            $data = $item->only('classification', 'non_execution_reason', 'notes') + [
                'status' => $item->status->value,
                'performed_on' => $item->performed_on?->toDateString(),
                'started_at' => $item->started_at?->setTimezone($zone)->format('Y-m-d H:i:s'),
                'ended_at' => $item->ended_at?->setTimezone($zone)->format('Y-m-d H:i:s'),
            ] + $data;
        }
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
            throw $this->executionErrors($failure);
        }
        if ($correcting && $item->current_technical_record_id === $this->item()->current_technical_record_id) {
            throw ValidationException::withMessages(['data.change_reason' => 'Altere o registro técnico ou a próxima intervenção antes de salvar uma nova versão.']);
        }
        $this->rememberData();
        $completed = ! $correcting && $item->status === ExecutionItemStatus::Performed;
        Notification::make()->success()
            ->title($correcting ? 'Registro técnico atualizado' : ($completed ? 'Serviço concluído' : 'Execução registrada'))
            ->body($completed && $item->requires_document ? 'O serviço está disponível para elaboração em Certificados e laudos.' : null)
            ->send();
        $this->redirect($this->executionUrl($item));
    }

    protected function getViewData(): array
    {
        $item = $this->item();

        $custody = $item?->asset_id ? $this->record->custodyEvents()->where('asset_id', $item->asset_id)->latest('id')->first() : null;

        $plannedId = $this->data['planned_item_id'] ?? null;
        $line = $item ? $item->plannedItem : (filled($plannedId) ? $this->record->releasedRevision->items()->find($plannedId) : null);

        return ['caseUrl' => $this->caseUrl(), 'correctionReason' => $item?->status === ExecutionItemStatus::Performed ? $item->technicalCorrectionReason() : null, 'technicalInstructions' => $line?->planning_snapshot['technical_instructions'] ?? null, 'executionItem' => $item, 'technicalHistory' => $item?->technicalRecords()->latest('version_no')->limit(10)->get(),
            'custody' => $custody, 'custodyUrl' => AssetCustodyEventResource::forSource($this->record)];
    }

    protected function getHeaderActions(): array
    {
        $back = $this->caseUrl();

        return [
            $this->assignment('claim', 'Assumir', 'Você passará a responder por esta execução.'),
            ActionGroup::make([
                $this->assignment('release', 'Devolver à fila', 'O rascunho será salvo. Outro técnico poderá assumir o trabalho com os registros e anexos.'),
                $this->assignment('reclaim', 'Recolher para a fila', 'O responsável atual perderá a edição. Alterações locais ainda não salvas serão perdidas.'),
                $this->assignment('change_asset', 'Trocar equipamento', 'A troca ficará no histórico desta execução.'),
                $this->assignment('cancel', 'Cancelar execução por engano', 'A ficha ficará disponível para consulta. Inicie outra execução para o equipamento correto.'),
            ])->button()->label('Mais ações')->color('gray'),
            Action::make('case')->label('Voltar ao atendimento')->color('gray')->url($back)->visible((bool) $back),
            Action::make('attachEvidence')->label('Anexar arquivo')->icon('heroicon-m-paper-clip')->slideOver()->unsavedChangesAlert()
                ->visible(fn () => ($item = $this->item()) && Gate::allows('record', $item))
                ->schema([
                    FileUpload::make('file')->label('Foto, planilha ou PDF')->required()->storeFiles(false)->maxSize(10240),
                    Textarea::make('description')->label('Descrição')->maxLength(10000),
                ])->action(function (array $data) {
                    try {
                        app(PrivateFiles::class)->uploadExecution(Filament::auth()->user(), $this->item(), $data['file'], $data['description'] ?? null, $this->fingerprint);
                    } catch (ValidationException $failure) {
                        throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                    }
                    $this->loadedExecution = null;
                    Notification::make()->success()->title('Arquivo anexado')->send();
                }),
            Action::make('specifications')->label('Complementar especificações')->color('gray')
                ->visible(fn () => ($asset = $this->item()?->asset) && Gate::allows('update', $asset))
                ->url(fn () => AssetResource::getUrl('specifications', ['record' => $this->item()->asset, 'execucao' => $this->itemId] + $this->returnFilters)),
            Action::make('repeatExecution')->label('Registrar repetição')->color('gray')
                ->visible(fn () => ($item = $this->item()) && $item->status->final() && $item->status !== ExecutionItemStatus::Cancelled && Gate::allows('recordExecution', $this->record))
                ->url(fn () => WorkOrderResource::getUrl('execution-item', ['record' => $this->record, 'repeat' => $this->itemId] + $this->returnFilters)),
        ];
    }
}
