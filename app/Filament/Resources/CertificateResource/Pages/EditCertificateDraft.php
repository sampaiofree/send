<?php

namespace App\Filament\Resources\CertificateResource\Pages;

use App\Actions\Certificates\CancelCertificateRevision;
use App\Actions\Certificates\CreateCertificateRevision;
use App\Actions\Certificates\ImportCertificatePdf;
use App\Actions\Certificates\PrepareCertificateIdentification;
use App\Actions\Certificates\PublishCertificateRevision;
use App\Actions\Certificates\ReviewCertificate;
use App\Actions\Certificates\SaveCertificateDraft;
use App\Enums\PermissionKey;
use App\Filament\Resources\AssetResource;
use App\Filament\Resources\CertificateResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\CaseNavigation;
use App\Filament\Support\FormErrors;
use App\Models\CertificateRevision;
use App\Models\CustomerLocation;
use App\Models\CustomerLocationSector;
use App\Models\ServiceCase;
use App\Services\Certificates\CertificateReviewReadiness;
use App\Services\Certificates\PressureGaugeTemplate;
use App\Services\Interventions\NextIntervention;
use App\Services\ServiceCases\CaseAccess;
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
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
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

    public function mount(int|string $record, ?int $revision = null): void
    {
        $origin = request()->query('origem');
        $this->caseTab = in_array($origin, ['certificados', 'documentos'], true) ? $origin : null;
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
            ServiceCaseResource::getUrl('index', session(ServiceCaseResource::listKey(), [])) => 'Atendimentos',
            $this->caseUrl() => '#'.$case->display_number,
            $this->getTitle(),
        ];
    }

    protected function getLayoutData(): array
    {
        if ($case = $this->sourceCase()) {
            [$request, $proposal, $order] = (new CaseAccess(auth()->user()))->records($case);
            CaseNavigation::register($case, CaseNavigation::areas($request, $proposal, $order), $this->caseTab);
        }

        return parent::getLayoutData();
    }

    public function hydrate(): void
    {
        $this->authorizeDraft();
    }

    private function authorizeDraft(): void
    {
        Gate::authorize('view', $this->record);
    }

    private function revision(): CertificateRevision
    {
        return $this->record->revisions()->where('revision_no', $this->viewRevisionNo)->with(['template', 'checkedEvent.actor.user', 'approvedEvent.actor.user'])->firstOrFail();
    }

    private function fillDraft(CertificateRevision $revision): void
    {
        $this->fingerprint = $revision->content_hash;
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

    public function getTitle(): string
    {
        return match ($this->revision()->status) {
            'draft' => $this->record->document_kind === 'report' ? 'Elaborar laudo' : 'Elaborar certificado',
            'returned' => 'Certificado devolvido para correção',
            'approved' => 'Certificado aprovado',
            'published' => 'Certificado publicado',
            'superseded' => 'Certificado substituído',
            'cancelled' => 'Certificado cancelado',
            default => 'Conferência e aprovação',
        };
    }

    public function getSubheading(): string
    {
        $draft = $this->revision();
        $number = (string) $draft->service_snapshot['work_order_number'];

        return (str_starts_with($number, 'OS') ? $number : 'OS '.$number).' · '.$draft->customer_snapshot['legal_name'];
    }

    public function form(Schema $schema): Schema
    {
        $revision = $this->revision();
        if ($revision->generation_mode === 'imported') {
            return $schema->statePath('data')->disabled(fn () => ! $this->canEditRevision())->components([
                Section::make('Dados do documento')->columns(2)->schema([
                    DatePicker::make('issue_date')->label('Data prevista de emissão'),
                    Textarea::make('technical.observations')->label('Observações')->rows(2)->maxLength(20000)->columnSpanFull(),
                    ...(! empty($revision->asset_snapshot['id']) ? [
                        DatePicker::make('next_intervention.next_due_date')->label('Próxima intervenção')->placeholder('Não definida'),
                        Select::make('next_intervention.source')->label('Origem do prazo')->options(NextIntervention::SOURCES),
                        TextInput::make('next_intervention.recurrence_value')->label('Periodicidade')->integer()->minValue(1)->maxValue(9999),
                        Select::make('next_intervention.recurrence_unit')->label('Unidade de periodicidade')->options(NextIntervention::UNITS),
                        Textarea::make('next_intervention.notes')->label('Observações ou justificativa do prazo')->rows(2)->maxLength(10000)->columnSpanFull(),
                    ] : []),
                ])->columnSpanFull(),
            ]);
        }
        $reference = PressureGaugeTemplate::isReference($revision->template);
        $fields = PressureGaugeTemplate::schema($reference);

        return $schema->statePath('data')->disabled(fn () => ! $this->canEditRevision())->components([
            Tabs::make('Dados do certificado')->persistTabInQueryString()->tabs([
                Tab::make('Procedimento')->columns(2)->schema([
                    TextInput::make('technical.procedure_code')->label('Código do procedimento')->maxLength(160),
                    TextInput::make('technical.test_fluid')->label('Fluido de ensaio')->maxLength(160),
                    Textarea::make('technical.procedure_description')->label('Procedimento utilizado')->rows(2)->maxLength(20000)->columnSpanFull(),
                    TextInput::make('technical.temperature')->label('Temperatura')->suffix('°C')->inputMode('decimal')->maxLength(80),
                    TextInput::make('technical.humidity')->label('Umidade relativa')->suffix('%')->inputMode('decimal')->maxLength(80),
                    ...($reference ? [
                        TextInput::make('technical.temperature_variation')->label('Variação da temperatura')->suffix('°C')->inputMode('decimal')->maxLength(80),
                        TextInput::make('technical.humidity_variation')->label('Variação da umidade')->suffix('%')->inputMode('decimal')->maxLength(80),
                    ] : []),
                    Textarea::make('technical.environment_notes')->label('Condições ambientais e observações')->rows(2)->maxLength(20000)->columnSpanFull(),
                ]),
                Tab::make('Padrões e rastreabilidade')->schema([
                    Repeater::make('technical.standards')->label('Padrões utilizados')->defaultItems(0)->maxItems(30)
                        ->addActionLabel('Adicionar padrão')->columns(2)->reorderable(false)->schema([
                            ...collect($fields['standards'])->map(fn ($label, $key) => $key === 'due_date'
                                ? DatePicker::make($key)->label($label)
                                : TextInput::make($key)->label($label)->maxLength($key === 'uncertainty' ? 80 : 255))->values()->all(),
                        ])->itemLabel(fn (array $state) => $state['identifier'] ?? 'Padrão de referência'),
                    Textarea::make('technical.standards_notes')->label('Referências complementares')->rows(2)->maxLength(20000),
                ]),
                Tab::make('Resultados de calibração')->columns(2)->schema([
                    TextInput::make('technical.indicated_unit')->label('Unidade indicada')->maxLength(160),
                    TextInput::make('technical.reference_unit')->label('Unidade de referência')->maxLength(160),
                    ...($reference ? [
                        TextInput::make('technical.calibrated_range')->label('Faixa calibrada')->maxLength(160),
                        TextInput::make('technical.si_unit')->label('Unidade SI')->maxLength(160),
                        TextInput::make('technical.uncertainty_unit')->label('Unidade da incerteza expandida')->maxLength(160),
                    ] : []),
                    Repeater::make('technical.rows')->label('Pontos de medição')->defaultItems(0)->maxItems(100)->columns(4)->columnSpanFull()
                        ->addActionLabel('Adicionar ponto de medição')->reorderable(false)->schema(
                            collect($fields['rows'])->map(fn ($label, $key) => TextInput::make($key)->label($label)->inputMode('decimal')->maxLength(80))->values()->all()
                        )->itemLabel(fn (array $state) => filled($state['indicated'] ?? null) ? 'Indicação '.$state['indicated'] : 'Ponto de medição'),
                    ...($reference ? collect(PressureGaugeTemplate::REFERENCE_FIELDS)->only(['hysteresis', 'repeatability', 'fiducial_error', 'fiducial_error_point', 'curve_intercept', 'curve_slope', 'curve_uncertainty', 'correlation_coefficient'])->map(fn ($label, $key) => TextInput::make('technical.'.$key)->label($label)->maxLength(80))->values()->all() : []),
                    Textarea::make('technical.results_notes')->label('Resultados complementares')->rows(2)->maxLength(20000)->columnSpanFull(),
                ]),
                Tab::make('Observações e datas')->columns(2)->schema([
                    Textarea::make('technical.observations')->label('Observações')->rows(3)->maxLength(20000)->columnSpanFull(),
                    DatePicker::make('issue_date')->label('Data prevista de emissão'),
                    DatePicker::make('next_intervention.next_due_date')->label('Próxima intervenção')->placeholder('Não definida'),
                    Select::make('next_intervention.source')->label('Origem do prazo')->options(NextIntervention::SOURCES),
                    TextInput::make('next_intervention.recurrence_value')->label('Periodicidade')->integer()->minValue(1)->maxValue(9999),
                    Select::make('next_intervention.recurrence_unit')->label('Unidade de periodicidade')->options(NextIntervention::UNITS),
                    Textarea::make('next_intervention.notes')->label('Observações ou justificativa do prazo')->rows(2)->maxLength(10000)->columnSpanFull(),
                ]),
            ])->columnSpanFull(),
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
            return null;
        }
        try {
            $revision = app(SaveCertificateDraft::class)->save(Filament::auth()->user(), $this->record, $this->fingerprint, $this->form->getState());
        } catch (ValidationException $failure) {
            if (isset($failure->errors()['revision'])) {
                Notification::make()->danger()->persistent()->title('Rascunho alterado')->body($failure->errors()['revision'][0])->send();

                return null;
            }
            throw FormErrors::forSchema($failure, $this->form);
        } catch (AuthorizationException) {
            Notification::make()->danger()->persistent()->title('O rascunho não está disponível para edição')->body('Confira a situação atual do certificado antes de editar.')->send();

            return null;
        } catch (Throwable $failure) {
            report($failure);
            Notification::make()->danger()->persistent()->title('Não foi possível salvar')->body('Os dados preenchidos foram mantidos. Confira o certificado e tente novamente.')->send();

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
            $messages = collect($failure->errors())->flatten();
            Notification::make()->danger()->persistent()->title('Revise o certificado')
                ->body($messages->count() > 3 ? 'Confira as pendências do certificado salvo na página.' : $messages->implode(' '))->send();

            return;
        } catch (AuthorizationException) {
            Notification::make()->danger()->persistent()->title('Ação não autorizada')->body('Confira as permissões e a autorização técnica vigente.')->send();

            return;
        } catch (Throwable $failure) {
            report($failure);
            Notification::make()->danger()->persistent()->title('Não foi possível concluir')->body('Confira o estado do certificado e tente novamente.')->send();

            return;
        }
        if ($revision) {
            $this->fillDraft($revision);
            Notification::make()->success()->title($title)->send();
        }
    }

    protected function getViewData(): array
    {
        $revision = $this->revision();

        return [
            'caseUrl' => $this->caseUrl(),
            'revision' => $revision,
            'revisions' => $this->record->revisions()->orderByDesc('revision_no')->get(),
            'currentPublishedId' => $this->record->fresh()->current_published_revision_id,
            'issues' => in_array($revision->status, ['draft', 'awaiting_approval'], true) ? app(CertificateReviewReadiness::class)->issues($revision) : [],
            'cancellationEvent' => $revision->status === 'cancelled' ? $revision->reviewEvents()->where('event_type', 'cancelled')->with('actor.user')->latest('id')->first() : null,
            'returnEvent' => $revision->status === 'returned' ? $revision->reviewEvents()->where('event_type', 'returned')->with('actor.user')->latest('id')->first() : null,
            'publication' => $revision->approved_event_id ? $revision->publicationRequests()->where('approved_event_id', $revision->approved_event_id)->first() : null,
            'missingIdentification' => in_array($revision->status, ['awaiting_approval', 'approved'], true) && ! $revision->public_token,
            'missingAuthorization' => $revision->status === 'awaiting_approval' && $revision->checked_event_id
                && Filament::auth()->user()->hasPermission(PermissionKey::CertificatesApprove) && Gate::denies('approve', $this->record),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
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
                    $this->redirect(CertificateResource::getUrl('revision', ['record' => $this->record, 'revision' => $revision->revision_no, 'origem' => $this->caseTab]));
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
                ->visible(fn () => $this->revision()->status === 'draft' && Gate::allows('submit', $this->record) && ($this->revision()->generation_mode === 'native' || $this->revision()->import_status === 'ready'))
                ->requiresConfirmation()->modalHeading('Enviar para conferência?')
                ->modalDescription('As alterações serão salvas e o PDF candidato será registrado. O certificado ficará disponível para conferência.')
                ->modalSubmitActionLabel('Enviar para conferência')
                ->action(function () {
                    $saved = $this->saveCurrentDraft();
                    if ($saved) {
                        $this->runWorkflow(fn () => app(ReviewCertificate::class)->submit(Filament::auth()->user(), $this->record, $this->workflowFingerprint), 'Enviado para conferência');
                        // A failed render may already have committed its fixed document identity.
                        $this->fillDraft($this->revision());
                    }
                }),
            Action::make('check')->label('Registrar conferência')->icon('heroicon-o-clipboard-document-check')
                ->visible(fn () => $this->revision()->status === 'awaiting_approval' && $this->revision()->public_token && ! $this->revision()->checked_event_id && Gate::allows('review', $this->record))
                ->requiresConfirmation()->modalHeading('Registrar conferência?')->modalDescription(fn () => $this->revision()->generation_mode === 'imported' ? 'Confirme a correspondência dos dados técnicos, número, revisão, QR Code e PDF original desta versão.' : 'Confirme que conferiu os dados técnicos e o PDF candidato desta versão.')
                ->modalSubmitActionLabel('Confirmar conferência')
                ->action(fn () => $this->runWorkflow(fn () => app(ReviewCertificate::class)->check(Filament::auth()->user(), $this->record, $this->workflowFingerprint), 'Conferência registrada')),
            Action::make('approve')->label('Aprovar certificado')->icon('heroicon-o-check-circle')
                ->visible(fn () => $this->revision()->status === 'awaiting_approval' && $this->revision()->public_token && $this->revision()->checked_event_id && Gate::allows('approve', $this->record))
                ->requiresConfirmation()->modalHeading('Aprovar certificado?')->modalDescription('O aceite da demonstração será registrado para os dados e o PDF candidato exatos desta versão.')
                ->modalSubmitActionLabel('Aprovar')
                ->action(fn () => $this->runWorkflow(fn () => app(ReviewCertificate::class)->approve(Filament::auth()->user(), $this->record, $this->workflowFingerprint), 'Aprovação registrada')),
            Action::make('returnForCorrection')->label('Devolver para correção')->color('danger')
                ->visible(fn () => $this->revision()->status === 'awaiting_approval' && Gate::allows('returnForCorrection', $this->record))
                ->modalHeading('Devolver para correção')->modalSubmitActionLabel('Devolver para correção')
                ->schema([Textarea::make('reason')->label('Correções necessárias')->required()->maxLength(10000)])
                ->action(fn (array $data) => $this->runWorkflow(fn () => app(ReviewCertificate::class)->returnForCorrection(Filament::auth()->user(), $this->record, $this->workflowFingerprint, $data['reason']), 'Certificado devolvido para correção')),
            Action::make('reopen')->label(fn () => $this->revision()->status === 'approved' ? 'Reabrir para correções' : 'Iniciar correções')
                ->color(fn () => $this->revision()->status === 'approved' ? 'danger' : 'gray')->visible(fn () => in_array($this->revision()->status, ['returned', 'approved'], true) && Gate::allows('reopen', $this->record))
                ->requiresConfirmation()->modalHeading('Reabrir rascunho?')
                ->modalDescription(fn () => $this->revision()->status === 'approved' ? 'A aprovação desta versão será invalidada. O histórico e o PDF candidato serão preservados.' : 'O rascunho ficará disponível para correções e novo envio.')
                ->schema(fn () => $this->revision()->status === 'approved' ? [Textarea::make('reason')->label('Motivo da reabertura')->required()->maxLength(10000)] : [])
                ->modalSubmitActionLabel('Reabrir rascunho')
                ->action(fn (array $data) => $this->runWorkflow(fn () => app(ReviewCertificate::class)->reopen(Filament::auth()->user(), $this->record, $this->workflowFingerprint, $data['reason'] ?? null), 'Rascunho reaberto')),
            Action::make('publish')->label(fn () => $this->revision()->publicationRequests()->where('approved_event_id', $this->revision()->approved_event_id)->exists() ? 'Tentar publicação novamente' : 'Publicar certificado')
                ->icon('heroicon-o-document-check')
                ->visible(fn () => $this->revision()->status === 'approved' && $this->revision()->public_token && Gate::allows('publish', $this->record)
                    && ! $this->revision()->publicationRequests()->where('approved_event_id', $this->revision()->approved_event_id)->first()?->isProcessing())
                ->requiresConfirmation()->modalHeading('Publicar certificado de demonstração?')
                ->modalDescription('A publicação verificará as autorizações, a integridade e as pendências do item. O PDF preservado será disponibilizado no ambiente de homologação.')
                ->modalSubmitActionLabel('Publicar')
                ->action(function () {
                    $this->runWorkflow(function () {
                        $request = app(PublishCertificateRevision::class)->request(Filament::auth()->user(), $this->record, $this->workflowFingerprint, $this->revision()->id);

                        return $this->revision();
                    }, 'Publicação solicitada');
                }),
            Action::make('download')->label('Baixar PDF')->icon('heroicon-o-arrow-down-tray')->visible(fn () => in_array($this->revision()->status, ['published', 'superseded', 'cancelled'], true))
                ->url(fn () => route('private-files.download', ['tenant' => Filament::getTenant()->slug, 'identifier' => $this->revision()->finalPdf->identifier])),
            Action::make('preview')->label(fn () => match ($this->revision()->status) {
                'draft' => 'Prévia PDF', 'published', 'superseded', 'cancelled' => 'Visualizar PDF', default => 'PDF para conferência'
            })
                ->icon('heroicon-o-document-arrow-down')->color('gray')
                ->visible(fn () => $this->revision()->generation_mode === 'native' || $this->revision()->status !== 'draft' || $this->revision()->import_status === 'ready')
                ->url(fn () => route('certificates.draft-preview', ['tenant' => Filament::getTenant()->slug, 'certificate' => $this->record->id, 'revision' => $this->viewRevisionNo]), shouldOpenInNewTab: true),
            ActionGroup::make([
                Action::make('history')->label('Histórico')->icon('heroicon-o-clock')->slideOver()->modalWidth(Width::TwoExtraLarge)
                    ->modalHeading('Histórico do certificado')->modalSubmitAction(false)->modalCancelActionLabel('Fechar')
                    ->modalContent(fn () => view('filament.certificates.review-history', ['events' => $this->revision()->reviewEvents()->with(['actor.user', 'candidate'])->latest('id')->get()])),
                Action::make('correctLocation')->label('Corrigir localização do certificado')
                    ->visible(fn () => $this->canEditRevision() && ! empty($this->revision()->asset_snapshot['id']) && ($this->revision()->generation_mode === 'imported' || PressureGaugeTemplate::supportsLocation($this->revision()->template)))
                    ->authorize(fn () => $this->canEditRevision())
                    ->slideOver()->unsavedChangesAlert()->closeModalByClickingAway(false)
                    ->fillForm(fn () => [
                        'customer_location_id' => $this->revision()->asset_snapshot['installation']['id'] ?? null,
                        'customer_location_sector_id' => $this->revision()->asset_snapshot['sector']['id'] ?? null,
                        'location_detail' => $this->revision()->asset_snapshot['location_detail'] ?? null,
                    ])
                    ->schema([
                        Select::make('customer_location_id')->label('Instalação')->searchable()->live()
                            ->options(fn () => CustomerLocation::query()->where('customer_id', $this->record->customer_id)->orderBy('name')->pluck('name', 'id'))
                            ->afterStateUpdated(fn (Set $set) => $set('customer_location_sector_id', null)),
                        Select::make('customer_location_sector_id')->label('Setor')->searchable()
                            ->options(fn (Get $get) => CustomerLocationSector::query()
                                ->where('customer_id', $this->record->customer_id)->where('customer_location_id', $get('customer_location_id'))
                                ->with('catalog')->get()->mapWithKeys(fn ($sector) => [$sector->id => $sector->catalog->name])),
                        TextInput::make('location_detail')->label('Localização complementar')->maxLength(255),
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
                    ->url(fn () => AssetResource::getUrl('specifications', ['record' => $this->record->item->asset]), shouldOpenInNewTab: true),
                Action::make('execution')->label('Abrir execução')->color('gray')
                    ->visible(fn () => Gate::allows('view', $this->record->item))
                    ->url(fn () => WorkOrderResource::getUrl('execution-item', ['record' => $this->record->item->work_order_id, 'item' => $this->record->item->id])),
            ])->label('Mais ações')->icon('heroicon-m-ellipsis-vertical')->button()->color('gray'),
        ];
    }
}
