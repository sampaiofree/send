<?php

namespace App\Filament\Resources\CertificateResource\Pages;

use App\Actions\Certificates\PublishCertificateRevision;
use App\Actions\Certificates\ReviewCertificate;
use App\Actions\Certificates\SaveCertificateDraft;
use App\Enums\PermissionKey;
use App\Filament\Resources\AssetResource;
use App\Filament\Resources\CertificateResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\FormErrors;
use App\Models\CertificateRevision;
use App\Services\Certificates\CertificateReviewReadiness;
use App\Services\Certificates\PressureGaugeTemplate;
use App\Services\Interventions\NextIntervention;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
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

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->authorizeDraft();
        $this->fillDraft($this->revision());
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
        return $this->record->workingRevision()->with(['template', 'checkedEvent.actor.user', 'approvedEvent.actor.user'])->firstOrFail();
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
            'draft' => 'Elaborar certificado',
            'returned' => 'Certificado devolvido',
            'approved' => 'Certificado aprovado',
            'published' => 'Certificado publicado',
            default => 'Conferência e aprovação',
        };
    }

    public function getSubheading(): string
    {
        $draft = $this->revision();

        return 'OS '.$draft->service_snapshot['work_order_number'].' · '.$draft->customer_snapshot['legal_name'];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->disabled(fn () => Gate::denies('update', $this->record))->components([
            Tabs::make('Dados do certificado')->persistTabInQueryString()->tabs([
                Tab::make('Procedimento')->columns(2)->schema([
                    TextInput::make('technical.procedure_code')->label('Código do procedimento')->maxLength(160),
                    TextInput::make('technical.test_fluid')->label('Fluido de ensaio')->maxLength(160),
                    Textarea::make('technical.procedure_description')->label('Procedimento utilizado')->rows(2)->maxLength(20000)->columnSpanFull(),
                    TextInput::make('technical.temperature')->label('Temperatura')->suffix('°C')->inputMode('decimal')->maxLength(80),
                    TextInput::make('technical.humidity')->label('Umidade relativa')->suffix('%')->inputMode('decimal')->maxLength(80),
                    Textarea::make('technical.environment_notes')->label('Condições ambientais e observações')->rows(2)->maxLength(20000)->columnSpanFull(),
                ]),
                Tab::make('Padrões e rastreabilidade')->schema([
                    Repeater::make('technical.standards')->label('Padrões utilizados')->defaultItems(0)->maxItems(30)
                        ->addActionLabel('Adicionar padrão')->columns(2)->reorderable(false)->schema([
                            ...collect(PressureGaugeTemplate::STANDARD_FIELDS)->map(fn ($label, $key) => $key === 'due_date'
                                ? DatePicker::make($key)->label($label)
                                : TextInput::make($key)->label($label)->maxLength($key === 'uncertainty' ? 80 : 255))->values()->all(),
                        ])->itemLabel(fn (array $state) => $state['identifier'] ?? 'Padrão de referência'),
                    Textarea::make('technical.standards_notes')->label('Referências complementares')->rows(2)->maxLength(20000),
                ]),
                Tab::make('Resultados de calibração')->columns(2)->schema([
                    TextInput::make('technical.indicated_unit')->label('Unidade indicada')->maxLength(160),
                    TextInput::make('technical.reference_unit')->label('Unidade de referência')->maxLength(160),
                    Repeater::make('technical.rows')->label('Pontos de medição')->defaultItems(0)->maxItems(100)->columns(4)->columnSpanFull()
                        ->addActionLabel('Adicionar ponto de medição')->reorderable(false)->schema(
                            collect(PressureGaugeTemplate::RESULT_FIELDS)->map(fn ($label, $key) => TextInput::make($key)->label($label)->inputMode('decimal')->maxLength(80))->values()->all()
                        )->itemLabel(fn (array $state) => filled($state['indicated'] ?? null) ? 'Indicação '.$state['indicated'] : 'Ponto de medição'),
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

    public function save(): void
    {
        if ($this->saveCurrentDraft()) {
            Notification::make()->success()->title('Rascunho salvo')->send();
        }
    }

    private function saveCurrentDraft(): ?CertificateRevision
    {
        $this->authorizeDraft();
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
            'revision' => $revision,
            'issues' => in_array($revision->status, ['draft', 'awaiting_approval'], true) ? app(CertificateReviewReadiness::class)->issues($revision) : [],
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
            Action::make('submit')->label('Enviar para conferência')->icon('heroicon-o-paper-airplane')
                ->visible(fn () => $this->revision()->status === 'draft' && Gate::allows('submit', $this->record))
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
                ->requiresConfirmation()->modalHeading('Registrar conferência?')->modalDescription('Confirme que conferiu os dados técnicos e o PDF candidato desta versão.')
                ->modalSubmitActionLabel('Confirmar conferência')
                ->action(fn () => $this->runWorkflow(fn () => app(ReviewCertificate::class)->check(Filament::auth()->user(), $this->record, $this->workflowFingerprint), 'Conferência registrada')),
            Action::make('approve')->label('Aprovar certificado')->icon('heroicon-o-check-circle')
                ->visible(fn () => $this->revision()->status === 'awaiting_approval' && $this->revision()->public_token && $this->revision()->checked_event_id && Gate::allows('approve', $this->record))
                ->requiresConfirmation()->modalHeading('Aprovar certificado?')->modalDescription('O aceite da demonstração será registrado para os dados e o PDF candidato exatos desta versão.')
                ->modalSubmitActionLabel('Aprovar')
                ->action(fn () => $this->runWorkflow(fn () => app(ReviewCertificate::class)->approve(Filament::auth()->user(), $this->record, $this->workflowFingerprint), 'Aprovação registrada')),
            Action::make('returnForCorrection')->label('Devolver')->color('danger')
                ->visible(fn () => $this->revision()->status === 'awaiting_approval' && Gate::allows('returnForCorrection', $this->record))
                ->modalHeading('Devolver para correções')->modalSubmitActionLabel('Devolver')
                ->schema([Textarea::make('reason')->label('Correções necessárias')->required()->maxLength(10000)])
                ->action(fn (array $data) => $this->runWorkflow(fn () => app(ReviewCertificate::class)->returnForCorrection(Filament::auth()->user(), $this->record, $this->workflowFingerprint, $data['reason']), 'Certificado devolvido')),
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
                        $request = app(PublishCertificateRevision::class)->request(Filament::auth()->user(), $this->record, $this->workflowFingerprint);

                        return $this->revision();
                    }, 'Publicação solicitada');
                }),
            Action::make('download')->label('Baixar PDF')->icon('heroicon-o-arrow-down-tray')->visible(fn () => $this->revision()->status === 'published')
                ->url(fn () => route('private-files.download', ['tenant' => Filament::getTenant()->slug, 'identifier' => $this->revision()->finalPdf->identifier])),
            Action::make('preview')->label(fn () => match ($this->revision()->status) {
                'draft' => 'Prévia PDF', 'published' => 'Visualizar PDF', default => 'PDF para conferência'
            })
                ->icon('heroicon-o-document-arrow-down')->color('gray')
                ->url(fn () => route('certificates.draft-preview', ['tenant' => Filament::getTenant()->slug, 'certificate' => $this->record->id]), shouldOpenInNewTab: true),
            ActionGroup::make([
                Action::make('history')->label('Histórico')->icon('heroicon-o-clock')->slideOver()->modalWidth(Width::TwoExtraLarge)
                    ->modalHeading('Histórico do certificado')->modalSubmitAction(false)->modalCancelActionLabel('Fechar')
                    ->modalContent(fn () => view('filament.certificates.review-history', ['events' => $this->revision()->reviewEvents()->with(['actor.user', 'candidate'])->latest('id')->get()])),
                Action::make('refreshSpecifications')->label('Atualizar especificações')
                    ->visible(fn () => Gate::allows('update', $this->record))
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
