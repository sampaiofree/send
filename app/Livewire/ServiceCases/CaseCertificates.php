<?php

namespace App\Livewire\ServiceCases;

use App\Actions\Certificates\SaveCertificateDraft;
use App\Enums\PermissionKey;
use App\Filament\Resources\CertificateResource;
use App\Models\Certificate;
use App\Models\ServiceExecutionItem;
use App\Services\Certificates\CertificateDraftEligibility;
use App\Services\Certificates\CertificateReviewReadiness;
use App\Services\Certificates\CertificateWorkQueue;
use App\Services\ServiceCases\CaseDocumentQueue;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

final class CaseCertificates extends CaseTable
{
    public string $stage = 'all';

    public function mount(): void
    {
        $this->stage = session($this->stageKey(), 'all');
    }

    private function stageKey(): string
    {
        return 'case-certificates.'.auth()->id().'.'.$this->caseId;
    }

    public function updatedStage(): void
    {
        abort_unless(isset(CaseDocumentQueue::LABELS[$this->stage]), 422);
        session([$this->stageKey() => $this->stage]);
        $this->resetPage();
    }

    public function table(Table $table): Table
    {
        [, , $order] = $this->records();
        abort_unless($order, 403);
        Gate::authorize('view', $order);
        Gate::authorize('viewAny', Certificate::class);

        $actor = auth()->user();
        $canDraft = Gate::allows('create', Certificate::class);
        $eligibility = new CertificateDraftEligibility;
        $reason = fn (ServiceExecutionItem $record) => $canDraft && $record->certificates->isEmpty()
            ? $eligibility->blockingReason($record) : null;

        $queue = new CaseDocumentQueue($order);
        $items = $queue->items()
            ->with(['service.assetTypeLinks', 'service.documentDefaults', 'activeDocumentDispositions', 'latestCorrectionRequest',
                'certificates.number', 'certificates.workingRevision.drafter.user', 'certificates.workingRevision.sourcePdf',
                'certificates.publishedRevision'])
            ->when($actor->hasPermission(PermissionKey::CertificatesApprove), fn ($items) => $items->withExists([
                'certificates as can_approve' => fn ($query) => CertificateWorkQueue::filterWorkflow($query, 'my_approval', $actor),
            ]));

        return $table->identifier($this->stageKey())->persistSearchInSession()->stackedOnMobile()
            ->header(fn () => view('filament.service-cases.certificate-filters', ['labels' => CaseDocumentQueue::LABELS, 'counts' => $queue->counts(), 'active' => $this->stage]))
            ->query(fn () => $queue->filter(clone $items, $this->stage))
            ->columns([
                TextColumn::make('equipment')->label('Equipamento e serviço')->wrap()->weight('semibold')
                    ->state(fn (ServiceExecutionItem $record) => self::equipment($record) ?: 'Sem equipamento')
                    ->description(fn (ServiceExecutionItem $record) => $record->service_snapshot['name'].' · '.$record->performed_on?->format('d/m/Y'))
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $match) => CertificateWorkQueue::search($match, $search)
                        ->orWhereHas('certificates.number', fn ($number) => $number->where('display_number', 'like', '%'.$search.'%')))),
                ViewColumn::make('documents')->label('Documento')->view('filament.service-cases.certificate-status')
                    ->viewData(fn (ServiceExecutionItem $record) => [
                        'reason' => $reason($record),
                        'documents' => $record->certificates->map(fn (Certificate $certificate) => self::document($certificate, $record)),
                    ]),
            ])
            ->recordActions([
                Action::make('start')->button()->icon('heroicon-o-document-plus')
                    ->label(fn (ServiceExecutionItem $record) => CertificateDraftEligibility::documentDefault($record)?->document_kind === 'report' ? 'Elaborar laudo' : 'Elaborar certificado')
                    ->authorize(fn () => Gate::allows('create', Certificate::class))
                    ->visible(fn (ServiceExecutionItem $record) => $record->certificates->isEmpty())
                    ->disabled(fn (ServiceExecutionItem $record) => $reason($record) !== null)
                    ->requiresConfirmation()->modalHeading('Criar rascunho?')
                    ->modalDescription(fn (ServiceExecutionItem $record) => implode(' · ', array_filter([
                        self::equipment($record), $record->service_snapshot['name'],
                    ])).'. O rascunho será criado sem reservar número nem emitir PDF.')
                    ->modalSubmitActionLabel('Criar rascunho')
                    ->action(fn (ServiceExecutionItem $record) => $this->startDraft($record)),
            ])->defaultSort('id', 'desc')->paginated([10, 25, 50])->enforcePaginationPageOptions()->loadingSkeleton()
            ->searchPlaceholder('Equipamento, serviço ou número')
            ->emptyStateHeading('Nenhum certificado ou laudo encontrado')
            ->emptyStateDescription('Confira a busca. Os serviços que exigem documento aparecem após a conclusão da execução.');
    }

    private static function document(Certificate $certificate, ServiceExecutionItem $item): array
    {
        $revision = $certificate->workingRevision;
        $published = $certificate->publishedRevision;
        $kind = $certificate->document_kind === 'report' ? 'laudo' : 'certificado';
        $editable = Gate::allows('update', $certificate);
        $label = match (true) {
            $editable => 'Continuar edição',
            $revision->status === 'draft' && Gate::allows('claimDraft', $certificate) => 'Ver para assumir',
            $revision->status === 'returned' && Gate::allows('reopen', $certificate) => 'Ver correções',
            $revision->status === 'awaiting_approval' && ! $revision->checked_event_id && Gate::allows('review', $certificate) => 'Conferir '.$kind,
            $revision->status === 'awaiting_approval' && $revision->checked_event_id && $item->can_approve => 'Avaliar para aprovação',
            $revision->status === 'approved' && Gate::allows('publish', $certificate) => 'Ver para publicação',
            default => 'Visualizar '.$kind,
        };
        $url = fn (int $number) => CertificateResource::getUrl('revision', [
            'record' => $certificate, 'revision' => $number, 'origem' => 'certificados',
        ]);
        $editor = $url($revision->revision_no);
        $hasPreview = $revision->generation_mode !== 'imported' || $revision->status !== 'draft'
            || CertificateReviewReadiness::importIssue($revision->setRelation('certificate', $certificate)) === null;

        return [
            'revision' => $revision,
            'title' => ucfirst($kind).' '.$certificate->number?->display_number,
            'label' => $label,
            'icon' => $editable ? 'heroicon-o-pencil-square' : 'heroicon-o-eye',
            'editor' => $editor,
            'preview' => $hasPreview ? $editor.'#pdf' : null,
            'published' => $published?->status === 'published' && ! $published->is($revision) ? $url($published->revision_no).'#pdf' : null,
            'publishedNo' => $published?->revision_no,
        ];
    }

    private static function equipment(ServiceExecutionItem $item): string
    {
        $asset = $item->asset_snapshot;

        return implode(' · ', array_filter([$asset['tag'] ?? $asset['internal_code'] ?? null, $asset['name'] ?? null, $asset['serial_number'] ?? null], filled(...)));
    }

    private function startDraft(ServiceExecutionItem $item): void
    {
        try {
            $certificate = app(SaveCertificateDraft::class)->create(auth()->user(), $item->id);
        } catch (AuthorizationException $failure) {
            throw $failure;
        } catch (Throwable $failure) {
            if (! $failure instanceof ValidationException) {
                report($failure);
            }
            Notification::make()->danger()->persistent()->title('Não foi possível abrir o rascunho')
                ->body($failure instanceof ValidationException ? $failure->validator->errors()->first() : 'Atualize o atendimento e tente novamente.')->send();

            return;
        }

        $this->redirect(CertificateResource::getUrl('edit', ['record' => $certificate, 'origem' => 'certificados']));
    }
}
