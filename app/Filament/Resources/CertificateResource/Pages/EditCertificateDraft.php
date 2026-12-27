<?php

namespace App\Filament\Resources\CertificateResource\Pages;

use App\Actions\Certificates\AssignCertificateDraft;
use App\Actions\Certificates\CancelCertificateRevision;
use App\Actions\Certificates\CreateCertificateRevision;
use App\Actions\Certificates\ImportCertificatePdf;
use App\Actions\Certificates\PrepareCertificateIdentification;
use App\Actions\Certificates\PublishCertificateRevision;
use App\Actions\Certificates\RequestTechnicalCorrection;
use App\Actions\Certificates\ReviewCertificate;
use App\Actions\Certificates\SaveCertificateDraft;
use App\Actions\Executions\ExecutionDocument;
use App\Enums\PermissionKey;
use App\Filament\Resources\AssetResource;
use App\Filament\Resources\CertificateResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\CertificateNavigation;
use App\Filament\Support\CertificatePortal;
use App\Filament\Support\FormErrors;
use App\Models\CertificateRevision;
use App\Models\CustomerLocation;
use App\Models\ServiceCase;
use App\Services\Authorization\PermissionResolver;
use App\Services\Certificates\CertificateReviewReadiness;
use App\Services\Certificates\PressureGaugeTemplate;
use App\Services\Interventions\NextIntervention;
use App\Services\Locations\AssetLocation;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

class EditCertificateDraft extends Page
{
    use HasUnsavedDataChangesAlert;
    use InteractsWithRecord;

    protected static string $resource = CertificateResource::class;

    protected string $view = 'filament.certificates.edit-draft';

    public ?array $data = [];

    #[Locked]
    public string $fingerprint = '';

    #[Locked]
    public string $workflowFingerprint = '';

    #[Locked]
    public int $viewRevisionNo;

    #[Locked]
    public ?string $caseTab = null;

    #[Locked]
    public array $listContext = [];

    public function mount(int|string $record, ?int $revision = null): void
    {
        $origin = request()->query('origem');
        $this->caseTab = in_array($origin, ['certificados', 'documentos'], true) ? $origin : null;
        $this->listContext = CertificateNavigation::listContext(request()->query());
        $this->record = $this->resolveRecord($record);
        $this->authorizeDraft();
        $this->viewRevisionNo = $revision ?? $this->record->workingRevision()->firstOrFail()->revision_no;
        $this->fillDraft($this->revision());
    }

    private function sourceCase(): ?ServiceCase
    {
        return once(function () {
            if (! $this->caseTab || ! ServiceCase::navigation()) {
                return null;
            }
            $order = $this->record->item->execution->workOrder;

            return Gate::allows('view', $order) ? ServiceCaseResource::sourceQuery($order)?->first() : null;
        });
    }

    private function caseUrl(): ?string
    {
        return ($case = $this->sourceCase()) ? ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => $this->caseTab]) : null;
    }

    public function getBreadcrumbs(): array
    {
        if (! $case = $this->sourceCase()) {
            return parent::getBreadcrumbs();
        }

        return [
            ServiceCaseResource::getUrl('index', session(ServiceCaseResource::listKey(), [])) => 'Voltar aos atendimentos',
            $this->caseUrl() => '#'.$case->display_number.' · '.($this->caseTab === 'documentos' ? 'Documentos' : 'Certificados e laudos'),
            $this->getTitle(),
        ];
    }

    protected function getLayoutData(): array
    {
        $caseUrl = $this->caseUrl();
        $backLink = $caseUrl
            ? [$caseUrl, $this->caseTab === 'documentos' ? 'Documentos' : 'Certificados e laudos']
            : CertificateNavigation::backLink($this->listContext, null);
        CertificateNavigation::register($this->revision(), $this->sourceCase(), $backLink);

        return parent::getLayoutData();
    }

    public function hydrate(): void
    {
        $this->authorizeDraft();
    }

    private function authorizeDraft(): void
    {
        abort_if($this->record->origin === 'archive', 404);
        Gate::authorize('view', $this->record);
    }

    private ?CertificateRevision $loadedRevision = null;

    private function revision(): CertificateRevision
    {
        return $this->loadedRevision ??= $this->record->revisions()->where('revision_no', $this->viewRevisionNo)
            ->with(['template', 'checkedEvent.actor.user', 'approvedEvent.actor.user', 'drafter.user'])->firstOrFail();
    }

    private function fillDraft(CertificateRevision $revision): void
    {
        $this->loadedRevision = null;
        $this->record->unsetRelation('workingRevision');
        $this->fingerprint = $revision->draftFingerprint();
        $this->workflowFingerprint = $revision->workflowFingerprint();
        $this->form->fill([
            'technical' => $revision->technical_snapshot,
            'issue_date' => $revision->issue_date?->toDateString(),
            'next_intervention' => [
                'next_due_date' => $revision->next_due_date?->toDateString(), 'source' => $revision->due_date_source,
                'recurrence_value' => $revision->recurrence_value, 'recurrence_unit' => $revision->recurrence_unit,
                'notes' => $revision->due_date_notes,
            ],
        ]);
        $this->rememberData();
    }

    private function documentName(): string
    {
        return $this->record->document_kind === 'report' ? 'laudo' : 'certificado';
    }

    public function getTitle(): string
    {
        $name = ucfirst($this->documentName());

        return match ($this->revision()->status) {
            'draft' => ($this->canEditRevision() ? 'Elaborar ' : 'Visualizar ').$this->documentName(),
            'returned' => $name.' devolvido para correção',
            'approved' => $name.' aprovado',
            'published' => $name.' publicado',
            'superseded' => $name.' substituído',
            'cancelled' => $name.' cancelado',
            default => 'Conferência e aprovação',
        };
    }

    public function getSubheading(): string
    {
        $draft = $this->revision();
        $number = (string) $draft->service_snapshot['work_order_number'];

        return (str_starts_with($number, 'OS') ? $number : 'OS '.$number).' · '.$draft->customer_snapshot['legal_name'];
    }

    private function editorSection(string $key, string $label): Section
    {
        return Section::make($label)->columnSpanFull()
            ->visibleJs("certificateSection === '{$key}'")
            ->extraAlpineAttributes(['x-on:expand' => "location.hash = '{$key}'"]);
    }

    public function form(Schema $schema): Schema
    {
        $revision = $this->revision();
        $inherited = $revision->revision_no === 0
            ? ExecutionDocument::inherited($this->record->item, $revision->generation_mode === 'native')
            : [];
        $hasTechnicalDeadline = $revision->revision_no === 0 && isset($this->record->item->currentTechnicalRecord?->data['next_intervention']);
        if ($revision->generation_mode === 'imported') {
            return $schema->statePath('data')->disabled(fn () => ! $this->canEditRevision())->components([
                $this->editorSection('geral', 'Dados do documento')->columns(2)->schema([
                    DatePicker::make('issue_date')->label('Data prevista de emissão'),
                    Textarea::make('technical.observations')->disabled(isset($inherited['observations']))->dehydrated()->label('Observações')->rows(2)->maxLength(20000)->columnSpanFull(),
                    ...(! empty($revision->asset_snapshot['id']) ? [
                        DatePicker::make('next_intervention.next_due_date')->disabled($hasTechnicalDeadline)->dehydrated()->label('Próxima intervenção')->placeholder('Não definida'),
                        Select::make('next_intervention.source')->disabled($hasTechnicalDeadline)->dehydrated()->label('Origem do prazo')->options(NextIntervention::SOURCES),
                        TextInput::make('next_intervention.recurrence_value')->disabled($hasTechnicalDeadline)->dehydrated()->label('Periodicidade')->integer()->minValue(1)->maxValue(9999),
                        Select::make('next_intervention.recurrence_unit')->disabled($hasTechnicalDeadline)->dehydrated()->label('Unidade de periodicidade')->options(NextIntervention::UNITS),
                        Textarea::make('next_intervention.notes')->disabled($hasTechnicalDeadline)->dehydrated()->label('Observações ou justificativa do prazo')->rows(2)->maxLength(10000)->columnSpanFull(),
                    ] : []),
                ])->columnSpanFull(),
            ]);
        }
        $reference = PressureGaugeTemplate::isReference($revision->template);
        $fields = PressureGaugeTemplate::schema($reference);

        return $schema->statePath('data')->disabled(fn () => ! $this->canEditRevision())->components([
            $this->editorSection('procedimento', 'Procedimento')->columns(2)->schema([
                TextInput::make('technical.procedure_code')->disabled(isset($inherited['procedure_code']))->dehydrated()->label('Código do procedimento')->maxLength(160),
                TextInput::make('technical.test_fluid')->disabled(isset($inherited['test_fluid']))->dehydrated()->label('Fluido de ensaio')->maxLength(160),
                Textarea::make('technical.procedure_description')->disabled(isset($inherited['procedure_description']))->dehydrated()->label('Procedimento utilizado')->rows(2)->maxLength(20000)->columnSpanFull(),
                TextInput::make('technical.temperature')->disabled(isset($inherited['temperature']))->dehydrated()->label('Temperatura')->suffix('°C')->inputMode('decimal')->maxLength(80),
                TextInput::make('technical.humidity')->disabled(isset($inherited['humidity']))->dehydrated()->label('Umidade relativa')->suffix('%')->inputMode('decimal')->maxLength(80),
                ...($reference ? [
                    TextInput::make('technical.temperature_variation')->disabled(isset($inherited['temperature_variation']))->dehydrated()->label('Variação da temperatura')->suffix('°C')->inputMode('decimal')->maxLength(80),
                    TextInput::make('technical.humidity_variation')->disabled(isset($inherited['humidity_variation']))->dehydrated()->label('Variação da umidade')->suffix('%')->inputMode('decimal')->maxLength(80),
                ] : []),
                Textarea::make('technical.environment_notes')->disabled(isset($inherited['environment_notes']))->dehydrated()->label('Condições ambientais e observações')->rows(2)->maxLength(20000)->columnSpanFull(),
            ]),
            $this->editorSection('padroes', 'Padrões e rastreabilidade')->schema([
                Repeater::make('technical.standards')->disabled(isset($inherited['standards']))->dehydrated()->label('Padrões utilizados')->defaultItems(0)->maxItems(30)
                    ->addActionLabel('Adicionar padrão')->columns(2)->reorderable(false)->schema([
                        ...collect($fields['standards'])->map(fn ($label, $key) => $key === 'due_date'
                            ? DatePicker::make($key)->label($label)
                            : TextInput::make($key)->label($label)->maxLength($key === 'uncertainty' ? 80 : 255))->values()->all(),
                    ])->itemLabel(fn (array $state) => $state['identifier'] ?? 'Padrão de referência'),
                Textarea::make('technical.standards_notes')->disabled(isset($inherited['standards_notes']))->dehydrated()->label('Referências complementares')->rows(2)->maxLength(20000),
            ]),
            $this->editorSection('resultados', 'Resultados de calibração')->columns(2)->schema([
                TextInput::make('technical.indicated_unit')->disabled(isset($inherited['indicated_unit']))->dehydrated()->label('Unidade indicada')->maxLength(160),
                TextInput::make('technical.reference_unit')->disabled(isset($inherited['reference_unit']))->dehydrated()->label('Unidade de referência')->maxLength(160),
                ...($reference ? [
                    TextInput::make('technical.calibrated_range')->disabled(isset($inherited['calibrated_range']))->dehydrated()->label('Faixa calibrada')->maxLength(160),
                    TextInput::make('technical.si_unit')->disabled(isset($inherited['si_unit']))->dehydrated()->label('Unidade SI')->maxLength(160),
                    TextInput::make('technical.uncertainty_unit')->disabled(isset($inherited['uncertainty_unit']))->dehydrated()->label('Unidade da incerteza expandida')->maxLength(160),
                ] : []),
                Repeater::make('technical.rows')->disabled(isset($inherited['rows']))->dehydrated()->label('Pontos de medição')->defaultItems(0)->maxItems(100)->columns(4)->columnSpanFull()
                    ->addActionLabel('Adicionar ponto de medição')->reorderable(false)->schema(
                        collect($fields['rows'])->map(fn ($label, $key) => TextInput::make($key)->label($label)->inputMode('decimal')->maxLength(80))->values()->all()
                    )->itemLabel(fn (array $state) => filled($state['indicated'] ?? null) ? 'Indicação '.$state['indicated'] : 'Ponto de medição'),
                ...($reference ? collect(PressureGaugeTemplate::REFERENCE_FIELDS)->only(['hysteresis', 'repeatability', 'fiducial_error', 'fiducial_error_point', 'curve_intercept', 'curve_slope', 'curve_uncertainty', 'correlation_coefficient'])->map(fn ($label, $key) => TextInput::make('technical.'.$key)->disabled(isset($inherited[$key]))->dehydrated()->label($label)->maxLength(80))->values()->all() : []),
                Textarea::make('technical.results_notes')->disabled(isset($inherited['results_notes']))->dehydrated()->label('Resultados complementares')->rows(2)->maxLength(20000)->columnSpanFull(),
            ]),
            $this->editorSection('geral', 'Observações e datas')->columns(2)->schema([
                Textarea::make('technical.observations')->disabled(isset($inherited['observations']))->dehydrated()->label('Observações')->rows(3)->maxLength(20000)->columnSpanFull(),
                DatePicker::make('issue_date')->label('Data prevista de emissão'),
                DatePicker::make('next_intervention.next_due_date')->disabled($hasTechnicalDeadline)->dehydrated()->label('Próxima intervenção')->placeholder('Não definida'),
                Select::make('next_intervention.source')->disabled($hasTechnicalDeadline)->dehydrated()->label('Origem do prazo')->options(NextIntervention::SOURCES),
                TextInput::make('next_intervention.recurrence_value')->disabled($hasTechnicalDeadline)->dehydrated()->label('Periodicidade')->integer()->minValue(1)->maxValue(9999),
                Select::make('next_intervention.recurrence_unit')->disabled($hasTechnicalDeadline)->dehydrated()->label('Unidade de periodicidade')->options(NextIntervention::UNITS),
                Textarea::make('next_intervention.notes')->disabled($hasTechnicalDeadline)->dehydrated()->label('Observações ou justificativa do prazo')->rows(2)->maxLength(10000)->columnSpanFull(),
            ]),
        ]);
    }

    public function canEditRevision(): bool
    {
        return $this->revision()->status === 'draft' && Gate::allows('update', $this->record);
    }

    public function save(): void
    {
        if ($this->saveCurrentDraft()) {
            Notification::make()->success()->title('Rascunho salvo')->send();
        }
    }

    private function saveCurrentDraft(): ?CertificateRevision
    {
        $this->authorizeDraft();
        if (! $this->canEditRevision()) {
            Notification::make()->danger()->persistent()->title('Edição indisponível')->body('Confira a situação e o responsável atual pelo rascunho.')->send();

            return null;
        }
        try {
            $input = $this->form->getState();
            $revision = app(SaveCertificateDraft::class)->save(Filament::auth()->user(), $this->record, $this->fingerprint, $input);
        } catch (ValidationException $failure) {
            if (! isset($input)) {
                // Schema validation already mapped the fields and dispatched the focus event.
                throw $failure;
            }
            if (isset($failure->errors()['revision'])) {
                Notification::make()->danger()->persistent()->title('Rascunho alterado')->body($failure->errors()['revision'][0])->send();

                return null;
            }
            $this->dispatch('form-validation-error', livewireId: $this->getId());

            throw FormErrors::forSchema($failure, $this->form);
        } catch (AuthorizationException) {
            Notification::make()->danger()->persistent()->title('O rascunho não está disponível para edição')->body('Confira a situação atual do documento antes de editar.')->send();

            return null;
        } catch (Throwable $failure) {
            report($failure);
            Notification::make()->danger()->persistent()->title('Não foi possível salvar')->body('Os dados preenchidos foram mantidos. Confira o documento e tente novamente.')->send();

            return null;
        }
        $this->fillDraft($revision);

        return $revision;
    }

    private function runWorkflow(callable $operation, string $title): void
    {
        try {
            $revision = $operation();
        } catch (ValidationException $failure) {
            if (isset($failure->errors()['membership_id']) || isset($failure->errors()['reason'])) {
                throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
            }
            $messages = collect($failure->errors())->flatten();
            Notification::make()->danger()->persistent()->title('Revise o documento')
                ->body($messages->count() > 3 ? 'Confira as pendências do documento salvo na página.' : $messages->implode(' '))->send();

            return;
        } catch (AuthorizationException) {
            Notification::make()->danger()->persistent()->title('Ação não autorizada')
                ->body(app(TenantContext::class)->tenant()->usesProfileCertificateApproval()
                    ? 'Confira as permissões do seu perfil de acesso.'
                    : 'Confira as permissões e a autorização técnica vigente.')->send();

            return;
        } catch (Throwable $failure) {
            report($failure);
            Notification::make()->danger()->persistent()->title('Não foi possível concluir')->body('Confira o estado do documento e tente novamente.')->send();

            return;
        }
        if ($revision) {
            $this->fillDraft($revision);
        }
        Notification::make()->success()->title($title)->send();
    }

    protected function getViewData(): array
    {
        $revision = $this->revision();

        return [
            'sections' => CertificateNavigation::sections($revision),
            'importIssue' => $revision->generation_mode === 'imported' && $revision->status === 'draft' ? CertificateReviewReadiness::importIssue($revision) : null,
            'previewUrl' => route('certificates.draft-preview', ['tenant' => Filament::getTenant()->slug, 'certificate' => $this->record->id, 'revision' => $this->viewRevisionNo]),
            'events' => $revision->reviewEvents()->with(['actor.user', 'candidate'])->latest('id')->get(),
            'backLink' => CertificateNavigation::backLink($this->listContext, $this->caseUrl()),
            'correctionReason' => $revision->revision_no === 0 && $revision->status === 'draft' ? $this->record->item->technicalCorrectionReason() : null,
            'revision' => $revision,
            'revisions' => $this->record->revisions()->orderByDesc('revision_no')->get(),
            'currentPublishedId' => $this->record->fresh()->current_published_revision_id,
            'issues' => in_array($revision->status, ['draft', 'awaiting_approval'], true) ? app(CertificateReviewReadiness::class)->issues($revision) : [],
            'cancellationEvent' => $revision->status === 'cancelled' ? $revision->reviewEvents()->where('event_type', 'cancelled')->with('actor.user')->latest('id')->first() : null,
            'returnEvent' => $revision->status === 'returned' ? $revision->reviewEvents()->where('event_type', 'returned')->with('actor.user')->latest('id')->first() : null,
            'publication' => $revision->approved_event_id ? $revision->publicationRequests()->where('approved_event_id', $revision->approved_event_id)->first() : null,
            'missingIdentification' => in_array($revision->status, ['awaiting_approval', 'approved'], true) && ! $revision->public_token,
            'missingAuthorization' => $revision->status === 'awaiting_approval' && $revision->checked_event_id
                && ! app(TenantContext::class)->tenant()->usesProfileCertificateApproval()
                && Filament::auth()->user()->hasPermission(PermissionKey::CertificatesApprove) && Gate::denies('approve', $this->record),
        ];
    }

    private function draftAssignment(string $operation, string $label, string $description): Action
    {
        $ability = $operation.'Draft';

        return Action::make($ability)->label($label)
            ->visible(fn () => $this->record->workingRevision?->revision_no === $this->viewRevisionNo && Gate::allows($ability, $this->record))
            ->authorize(fn () => Gate::allows($ability, $this->record))
            ->requiresConfirmation()->modalHeading($label.'?')->modalDescription($description)->modalSubmitActionLabel($label)
            ->schema(fn () => $operation === 'transfer' ? [
                Select::make('membership_id')->label('Novo responsável')->searchable()->required()
                    ->options(fn () => app(PermissionResolver::class)->membersWith(PermissionKey::CertificatesDraft)
                        ->with('user')->get()->except($this->revision()->drafter_membership_id)->pluck('user.name', 'id')->sort()),
            ] : [])
            ->action(function (array $data) use ($operation) {
                if (isset($this->savedDataHash) && $this->savedDataHash !== md5((string) str(json_encode($this->data, JSON_UNESCAPED_UNICODE))->replace('\\', ''))) {
                    Notification::make()->warning()->persistent()->title('Salve as alterações antes de mudar o responsável.')->send();

                    return;
                }
                $this->runWorkflow(fn () => app(AssignCertificateDraft::class)->run(
                    auth()->user(), $this->record, $this->workflowFingerprint, $operation, $data['membership_id'] ?? null
                ), 'Responsável pela elaboração atualizado');
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->draftAssignment('claim', 'Assumir elaboração', 'Você ficará responsável pela edição deste rascunho.'),
            Action::make('createRevision')->label('Nova revisão')->icon('heroicon-o-document-plus')
                ->visible(fn () => in_array($this->revision()->status, ['published', 'cancelled'], true) && $this->record->workingRevision()->firstOrFail()->id === $this->revision()->id && Gate::allows('revise', $this->record))
                ->authorize(fn () => Gate::allows('revise', $this->record))
                ->requiresConfirmation()->modalHeading('Criar nova revisão do documento?')
                ->modalDescription(fn () => $this->revision()->status === 'cancelled' ? 'O número permanecerá vinculado ao histórico. A nova revisão precisa de conferência, aprovação e publicação próprias.' : 'O número será preservado. A versão publicada continuará vigente enquanto a nova revisão passa pela conferência e aprovação.')
                ->modalSubmitActionLabel('Criar revisão')
                ->schema([Textarea::make('reason')->label('Motivo da revisão')->required()->maxLength(10000)->rows(3)])
                ->action(function (array $data) {
                    try {
                        $revision = app(CreateCertificateRevision::class)->execute(Filament::auth()->user(), $this->record, $this->revision()->id, $data['reason']);
                    } catch (ValidationException $failure) {
                        throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                    }
                    Notification::make()->success()->title('Revisão criada')->send();
                    $this->redirect(CertificateResource::getUrl('revision', ['record' => $this->record, 'revision' => $revision->revision_no, 'origem' => $this->caseTab] + $this->listContext));
                }),
            Action::make('prepareIdentification')->label('Preparar número e QR Code')->icon('heroicon-o-identification')
                ->visible(fn () => $this->revision()->generation_mode === 'imported' && ! $this->revision()->public_token && $this->canEditRevision())
                ->requiresConfirmation()->modalHeading('Preparar número e QR Code?')
                ->modalDescription('O número será reservado para este documento e o QR ficará disponível para inclusão no PDF externo.')
                ->modalSubmitActionLabel('Preparar')
                ->action(function () {
                    if ($this->saveCurrentDraft()) {
                        $this->runWorkflow(fn () => app(PrepareCertificateIdentification::class)->execute(Filament::auth()->user(), $this->record, $this->workflowFingerprint), 'Número e QR Code preparados');
                    }
                }),
            Action::make('downloadQr')->label('Baixar QR Code')->icon('heroicon-o-qr-code')->color('gray')
                ->visible(fn () => $this->revision()->status === 'draft' && $this->revision()->public_token && Gate::allows('submit', $this->record))
                ->url(fn () => route('certificates.draft-qr', ['tenant' => Filament::getTenant()->slug, 'certificate' => $this->record->id])),
            Action::make('importPdf')->label('Importar PDF')->icon('heroicon-o-arrow-up-tray')->color('gray')
                ->visible(fn () => $this->revision()->generation_mode === 'imported' && $this->revision()->public_token && $this->canEditRevision())
                ->authorize(fn () => $this->canEditRevision())
                ->slideOver()->unsavedChangesAlert()->modalHeading('Importar PDF da revisão')
                ->modalDescription('Use o arquivo preparado com o número e QR desta revisão. Arquivos assinados ou incompatíveis são preservados e ficam pendentes de tratamento.')
                ->modalSubmitActionLabel('Importar PDF')
                ->schema([
                    FileUpload::make('pdf')->label('PDF original')->storeFiles(false)->acceptedFileTypes(['application/pdf'])->maxSize(10240)->required(),
                    Toggle::make('identity_confirmed')->label('Conferi o número, a revisão, os dados e o QR Code deste documento')->helperText('O responsável pela conferência técnica verificará novamente o PDF e sua correspondência.')->default(false),
                ])->action(function (array $data) {
                    if (! $this->saveCurrentDraft()) {
                        return;
                    }
                    try {
                        $revision = app(ImportCertificatePdf::class)->execute(Filament::auth()->user(), $this->record, $this->workflowFingerprint, $data['pdf'], (bool) ($data['identity_confirmed'] ?? false));
                    } catch (ValidationException $failure) {
                        throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                    }
                    $this->fillDraft($revision);
                    if ($revision->import_status === 'ready') {
                        Notification::make()->success()->title('PDF importado')->send();
                    } else {
                        Notification::make()->warning()->persistent()->title('Original preservado')->body('O PDF aguarda tratamento ou conferência de identidade e QR.')->send();
                    }
                }),
            Action::make('submit')->label('Enviar para conferência')->icon('heroicon-o-paper-airplane')
                ->disabled(fn () => $this->record->item->technicalCorrectionReason() !== null)
                ->visible(fn () => $this->revision()->status === 'draft' && Gate::allows('submit', $this->record) && ($this->revision()->generation_mode === 'native' || CertificateReviewReadiness::importIssue($this->revision()) === null))
                ->requiresConfirmation()->modalHeading('Enviar para conferência?')
                ->modalDescription('As alterações serão salvas e o PDF candidato será registrado. O documento ficará disponível para conferência.')
                ->modalSubmitActionLabel('Enviar para conferência')
                ->action(function () {
                    $saved = $this->saveCurrentDraft();
                    if ($saved) {
                        $this->runWorkflow(fn () => app(ReviewCertificate::class)->submit(Filament::auth()->user(), $this->record, $this->workflowFingerprint), 'Enviado para conferência');
                        // A failed render may already have committed its fixed document identity.
                        $this->loadedRevision = null;
                        $this->fillDraft($this->revision());
                    }
                }),
            Action::make('check')->label('Registrar conferência')->icon('heroicon-o-clipboard-document-check')
                ->visible(fn () => $this->revision()->status === 'awaiting_approval' && $this->revision()->public_token && ! $this->revision()->checked_event_id && Gate::allows('review', $this->record))
                ->requiresConfirmation()->modalHeading('Registrar conferência?')->modalDescription(fn () => $this->revision()->generation_mode === 'imported' ? 'Confirme a correspondência dos dados técnicos, número, revisão, QR Code e PDF original desta versão.' : 'Confirme que conferiu os dados técnicos e o PDF candidato desta versão.')
                ->modalSubmitActionLabel('Confirmar conferência')
                ->action(fn () => $this->runWorkflow(fn () => app(ReviewCertificate::class)->check(Filament::auth()->user(), $this->record, $this->workflowFingerprint), 'Conferência registrada')),
            Action::make('approve')->label(fn () => 'Aprovar '.$this->documentName())->icon('heroicon-o-check-circle')
                ->visible(fn () => $this->revision()->status === 'awaiting_approval' && $this->revision()->public_token && $this->revision()->checked_event_id && Gate::allows('approve', $this->record))
                ->requiresConfirmation()->modalHeading(fn () => 'Aprovar '.$this->documentName().'?')->modalDescription('A aprovação ficará vinculada aos dados e ao PDF exatos desta versão.')
                ->modalSubmitActionLabel('Aprovar')
                ->action(fn () => $this->runWorkflow(fn () => app(ReviewCertificate::class)->approve(Filament::auth()->user(), $this->record, $this->workflowFingerprint), 'Aprovação registrada')),
            Action::make('returnForCorrection')->label('Devolver para correção')->color('danger')
                ->visible(fn () => $this->revision()->status === 'awaiting_approval' && Gate::allows('returnForCorrection', $this->record))
                ->modalHeading('Devolver para correção')->modalSubmitActionLabel('Devolver para correção')
                ->schema([Textarea::make('reason')->label('Correções necessárias')->required()->maxLength(10000)])
                ->action(fn (array $data) => $this->runWorkflow(fn () => app(ReviewCertificate::class)->returnForCorrection(Filament::auth()->user(), $this->record, $this->workflowFingerprint, $data['reason']), ucfirst($this->documentName()).' devolvido para correção')),
            Action::make('reopen')->label(fn () => $this->revision()->status === 'approved' ? 'Reabrir para correções' : 'Iniciar correções')
                ->color(fn () => $this->revision()->status === 'approved' ? 'danger' : 'gray')->visible(fn () => in_array($this->revision()->status, ['returned', 'approved'], true) && Gate::allows('reopen', $this->record))
                ->requiresConfirmation()->modalHeading('Reabrir rascunho?')
                ->modalDescription(fn () => $this->revision()->status === 'approved' ? 'A aprovação desta versão será invalidada. O histórico e o PDF candidato serão preservados.' : 'O rascunho ficará disponível para correções e novo envio.')
                ->schema(fn () => $this->revision()->status === 'approved' ? [Textarea::make('reason')->label('Motivo da reabertura')->required()->maxLength(10000)] : [])
                ->modalSubmitActionLabel('Reabrir rascunho')
                ->action(fn (array $data) => $this->runWorkflow(fn () => app(ReviewCertificate::class)->reopen(Filament::auth()->user(), $this->record, $this->workflowFingerprint, $data['reason'] ?? null), 'Rascunho reaberto')),
            Action::make('publish')->label(fn () => $this->revision()->publicationRequests()->where('approved_event_id', $this->revision()->approved_event_id)->exists() ? 'Tentar publicação novamente' : 'Publicar '.$this->documentName())
                ->icon('heroicon-o-document-check')
                ->visible(fn () => $this->revision()->status === 'approved' && $this->revision()->public_token && Gate::allows('publish', $this->record)
                    && ! $this->revision()->publicationRequests()->where('approved_event_id', $this->revision()->approved_event_id)->first()?->isProcessing())
                ->requiresConfirmation()->modalHeading(fn () => 'Publicar '.$this->documentName().'?')
                ->modalDescription('A publicação verificará as autorizações, a integridade e as pendências do item. A disponibilidade no portal depende da escolha abaixo e das permissões de cada contato.')
                ->schema(fn () => CertificatePortal::publication($this->record))
                ->modalSubmitActionLabel(fn () => 'Publicar '.$this->documentName())
                ->action(function (array $data) {
                    $this->runWorkflow(function () use ($data) {
                        $request = app(PublishCertificateRevision::class)->request(Filament::auth()->user(), $this->record, $this->workflowFingerprint, $this->revision()->id, $data ?: null);

                        $this->loadedRevision = null;

                        return $this->revision();
                    }, 'Publicação solicitada');
                }),
            Action::make('download')->label('Baixar PDF')->icon('heroicon-o-arrow-down-tray')->visible(fn () => in_array($this->revision()->status, ['published', 'superseded', 'cancelled'], true))
                ->url(fn () => route('private-files.download', ['tenant' => Filament::getTenant()->slug, 'identifier' => $this->revision()->finalPdf->identifier])),
            ActionGroup::make([
                $this->draftAssignment('release', 'Devolver à fila', 'Outro elaborador autorizado poderá assumir o rascunho salvo.'),
                $this->draftAssignment('transfer', 'Transferir elaboração', 'O novo responsável poderá continuar a elaboração. O responsável anterior perderá o acesso à edição.'),
                Action::make('requestTechnicalCorrection')->label('Solicitar correção técnica')
                    ->visible(fn () => $this->viewRevisionNo === 0 && Gate::allows('requestTechnicalCorrection', $this->record))
                    ->authorize(fn () => Gate::allows('requestTechnicalCorrection', $this->record))
                    ->slideOver()->unsavedChangesAlert()->modalSubmitActionLabel('Solicitar correção')
                    ->modalDescription('A solicitação aparecerá na execução do serviço. O envio para conferência ficará pendente até a correção técnica.')
                    ->schema([Textarea::make('reason')->label('O que precisa ser corrigido?')->required()->rows(4)->maxLength(10000)])
                    ->action(fn (array $data) => $this->runWorkflow(fn () => app(RequestTechnicalCorrection::class)->run(
                        auth()->user(), $this->record, $this->workflowFingerprint, $data['reason']
                    ), 'Correção técnica solicitada')),
                Action::make('correctLocation')->label(fn () => 'Corrigir localização do '.$this->documentName())
                    ->visible(fn () => $this->canEditRevision() && ! empty($this->revision()->asset_snapshot['id']) && ($this->revision()->generation_mode === 'imported' || PressureGaugeTemplate::supportsLocation($this->revision()->template)))
                    ->authorize(fn () => $this->canEditRevision())
                    ->slideOver()->unsavedChangesAlert()->closeModalByClickingAway(false)
                    ->fillForm(fn () => [
                        'customer_location_id' => $this->revision()->asset_snapshot['installation']['id'] ?? null,
                        'location_detail' => AssetLocation::detail($this->revision()->asset_snapshot),
                    ])
                    ->schema([
                        Select::make('customer_location_id')->label('Instalação')->searchable()
                            ->options(fn () => CustomerLocation::query()->where('customer_id', $this->record->customer_id)->orderBy('name')->pluck('name', 'id')),
                        TextInput::make('location_detail')->label('Complemento da localização')->maxLength(512),
                        Textarea::make('reason')->label('Justificativa da correção')->required()->maxLength(10000),
                    ])
                    ->action(function (array $data) {
                        if (! $this->saveCurrentDraft()) {
                            return;
                        }
                        try {
                            $revision = app(SaveCertificateDraft::class)->correctLocation(Filament::auth()->user(), $this->record, $this->fingerprint, $data);
                        } catch (ValidationException $failure) {
                            throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                        }
                        $this->fillDraft($revision);
                        Notification::make()->success()->title('Localização do rascunho corrigida')->send();
                    }),
                Action::make('refreshSpecifications')->label('Atualizar especificações')
                    ->visible(fn () => $this->canEditRevision() && ! empty($this->revision()->asset_snapshot['id']))
                    ->requiresConfirmation()->modalHeading('Atualizar especificações do rascunho?')
                    ->modalDescription('Os dados técnicos da versão vinculada ao equipamento serão atualizados a partir do cadastro.')
                    ->modalSubmitActionLabel('Atualizar')
                    ->action(function () {
                        $saved = $this->saveCurrentDraft();
                        if ($saved) {
                            $this->runWorkflow(fn () => app(SaveCertificateDraft::class)->refreshSpecifications(Filament::auth()->user(), $this->record, $this->fingerprint), 'Especificações atualizadas');
                        }
                    }),
                Action::make('assetSpecifications')->label('Editar especificações do equipamento')
                    ->visible(fn () => ($asset = $this->record->item?->asset) && Gate::allows('update', $asset))
                    ->url(fn () => AssetResource::getUrl('specifications', ['record' => $this->record->item->asset, 'certificado' => $this->record->id, 'origem' => $this->caseTab, 'revisao' => $this->viewRevisionNo] + $this->listContext)),
                Action::make('execution')->label('Abrir execução em nova aba')->openUrlInNewTab()->color('gray')
                    ->visible(fn () => Gate::allows('view', $this->record->item))
                    ->url(fn () => WorkOrderResource::getUrl('execution-item', ['record' => $this->record->item->work_order_id, 'item' => $this->record->item->id])),
                Action::make('cancelCertificate')->label('Cancelar revisão')->icon('heroicon-o-x-circle')->color('danger')
                    ->visible(fn () => $this->revision()->status === 'published' && $this->record->fresh()->current_published_revision_id === $this->revision()->id && Gate::allows('cancel', $this->record))
                    ->authorize(fn () => Gate::allows('cancel', $this->record))
                    ->requiresConfirmation()->modalHeading('Cancelar esta revisão publicada?')
                    ->modalDescription('O QR indicará cancelamento e o documento sairá da lista de vigentes. O PDF, número e histórico serão preservados.')
                    ->modalSubmitActionLabel('Cancelar revisão')
                    ->schema([Textarea::make('reason')->label('Motivo do cancelamento')->required()->maxLength(10000)->rows(3)])
                    ->action(function (array $data) {
                        try {
                            $revision = app(CancelCertificateRevision::class)->execute(Filament::auth()->user(), $this->record, $this->revision()->id, $data['reason']);
                        } catch (ValidationException $failure) {
                            throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                        }
                        $this->fillDraft($revision);
                        Notification::make()->success()->title('Revisão cancelada')->send();
                    }),
            ])->label('Mais ações')->icon('heroicon-m-ellipsis-vertical')->button()->color('gray'),
        ];
    }
}
