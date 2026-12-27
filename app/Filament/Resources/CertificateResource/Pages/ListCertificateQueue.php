<?php

namespace App\Filament\Resources\CertificateResource\Pages;

use App\Actions\Certificates\ReviewCertificate;
use App\Actions\Certificates\SaveCertificateDraft;
use App\Filament\Resources\CertificateResource;
use App\Filament\Support\CertificateNavigation;
use App\Models\Certificate;
use App\Models\ServiceExecutionItem;
use App\Services\Certificates\CertificateDraftEligibility;
use App\Services\Certificates\CertificateWorkQueue;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

class ListCertificateQueue extends CertificateList
{
    protected static ?string $title = 'Certificados a elaborar';

    protected static ?string $breadcrumb = 'A elaborar';

    protected static bool $draftsOnly = true;

    #[Locked]
    public string $returnFingerprint = '';

    protected function authorizeAccess(): void
    {
        abort_if($this->queue()->states === [], 403);
    }

    private function queue(): CertificateWorkQueue
    {
        return new CertificateWorkQueue(Filament::auth()->user(), static::$draftsOnly);
    }

    protected function getHeaderActions(): array
    {
        return static::$draftsOnly ? [] : [
            Action::make('all')->label('Todos os certificados')->color('gray')
                ->url(CertificateResource::getUrl('index')),
        ];
    }

    protected function makeTable(): Table
    {
        // This resource page lists execution items, including those without a certificate.
        return $this->makeBaseTable();
    }

    public function table(Table $table): Table
    {
        $eligibility = new CertificateDraftEligibility;
        $reason = fn (ServiceExecutionItem $record) => $record->queue_state === 'not_started' ? $eligibility->blockingReason($record) : null;

        return $table
            ->query(fn () => $this->queue()->query()->orderByRaw("stages.queue_state = 'returned' DESC")->with([
                'execution.workOrder.number', 'execution.workOrder.customer:id,legal_name',
                'service:id,requires_asset,compatibility_mode', 'service.assetTypeLinks', 'service.documentDefaults',
                'activeDocumentDispositions', 'latestCorrectionRequest',
                'certificates.workingRevision' => fn ($revision) => $revision
                    ->select('certificate_revisions.id', 'certificate_revisions.certificate_id', 'status', 'content_hash', 'drafter_membership_id', 'assignment_version', 'candidate_file_id', 'checked_event_id', 'approved_event_id', 'updated_at')
                    ->with('drafter.user', 'latestReturn:certificate_review_events.id,certificate_review_events.certificate_revision_id,reason'),
            ]))
            ->columns([
                TextColumn::make('service')->label('Serviço')->weight('semibold')->wrap()
                    ->state(fn (ServiceExecutionItem $record) => $record->service_snapshot['name'])
                    ->description(fn (ServiceExecutionItem $record) => view('filament.certificates.queue-description', [
                        'record' => $record, 'reason' => $reason($record), 'equipment' => self::equipment($record), 'state' => self::state($record),
                        'drafter' => in_array($record->queue_state, ['draft', 'returned'], true) ? (self::certificate($record)->workingRevision->drafter?->user?->name ?? 'Aguardando responsável') : null,
                        'returnReason' => $record->queue_state === 'returned' ? self::certificate($record)->workingRevision->latestReturn?->reason : null,
                    ]))
                    ->searchable(query: CertificateWorkQueue::search(...)),
                TextColumn::make('execution.workOrder.customer.legal_name')->label('Cliente')->wrap()->visibleFrom('md'),
                TextColumn::make('execution.workOrder.number.display_number')->label('OS')->visibleFrom('md'),
                TextColumn::make('equipment')->label('Equipamento')->wrap()->visibleFrom('lg')
                    ->state(fn (ServiceExecutionItem $record) => self::equipment($record))->placeholder('—'),
                TextColumn::make('state')->label('Situação')->badge()->visibleFrom('md')
                    ->state(fn (ServiceExecutionItem $record) => self::state($record)['label'])
                    ->color(fn (ServiceExecutionItem $record) => self::state($record)['color']),
            ])
            ->filters([
                SelectFilter::make('state')->label('Situação')->options(fn () => $this->queue()->states)
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $items, string $state) => $items->where('stages.queue_state', $state))),
            ])
            ->recordActions([
                Action::make('reopen')->label('Iniciar correções')
                    ->visible(fn (ServiceExecutionItem $record) => $record->queue_state === 'returned'
                        && Gate::allows('reopen', self::certificate($record)))
                    ->requiresConfirmation()->modalHeading('Iniciar correções?')
                    ->modalDescription('O rascunho será reaberto para edição e novo envio. O histórico e o PDF anterior serão preservados.')
                    ->modalContent(fn (ServiceExecutionItem $record) => view('filament.certificates.return-reason', [
                        'reason' => self::certificate($record)->workingRevision->latestReturn?->reason,
                    ]))
                    ->modalSubmitActionLabel('Iniciar correções')
                    ->mountUsing(function (ServiceExecutionItem $record) {
                        $this->returnFingerprint = self::certificate($record)->workingRevision->workflowFingerprint();
                    })
                    ->action(fn (ServiceExecutionItem $record) => $this->openDraft(function () use ($record) {
                        $certificate = self::certificate($record);
                        app(ReviewCertificate::class)->reopen(Filament::auth()->user(), $certificate, $this->returnFingerprint);

                        return $certificate;
                    })),
                Action::make('start')->label('Elaborar')
                    ->visible(fn (ServiceExecutionItem $record) => $record->queue_state === 'not_started')
                    ->disabled(fn (ServiceExecutionItem $record) => $reason($record) !== null)
                    ->requiresConfirmation()->modalHeading('Criar rascunho?')
                    ->modalDescription(fn (ServiceExecutionItem $record) => implode(' · ', array_filter([
                        $record->execution->workOrder->number->display_number, $record->service_snapshot['name'], self::equipment($record),
                    ])).'. O rascunho será criado sem reservar número nem emitir PDF.')
                    ->modalSubmitActionLabel('Criar rascunho')
                    ->action(fn (ServiceExecutionItem $record) => $this->openDraft(
                        fn () => app(SaveCertificateDraft::class)->create(Filament::auth()->user(), $record->id),
                    )),
                Action::make('continue')->label('Continuar')
                    ->visible(fn (ServiceExecutionItem $record) => $record->queue_state === 'draft' && Gate::allows('update', self::certificate($record)))
                    ->url(fn (ServiceExecutionItem $record) => CertificateNavigation::editorUrl($this, self::certificate($record))),
                Action::make('open')->label('Abrir')
                    ->visible(fn (ServiceExecutionItem $record) => match ($record->queue_state) {
                        'draft' => Gate::denies('update', self::certificate($record)),
                        'returned' => Gate::denies('reopen', self::certificate($record)),
                        default => in_array($record->queue_state, ['to_check', 'my_approval', 'approved'], true),
                    })
                    ->url(fn (ServiceExecutionItem $record) => CertificateNavigation::editorUrl($this, self::certificate($record))),
            ])
            ->searchPlaceholder('Pesquisar na fila')
            ->defaultSort('id', 'desc')->paginated([10, 25, 50])->enforcePaginationPageOptions()->loadingSkeleton()
            ->emptyStateHeading(static::$draftsOnly ? 'Nenhum certificado a elaborar' : 'Nenhum certificado pendente')
            ->emptyStateDescription('Confira os filtros ou consulte todos os certificados.');
    }

    private function openDraft(Closure $operation): void
    {
        try {
            $certificate = $operation();
        } catch (AuthorizationException $failure) {
            throw $failure;
        } catch (Throwable $failure) {
            if (! $failure instanceof ValidationException) {
                report($failure);
            }
            Notification::make()->danger()->title('Não foi possível abrir o rascunho')
                ->body($failure instanceof ValidationException ? $failure->validator->errors()->first() : 'Atualize a fila e tente novamente.')
                ->persistent()->send();

            return;
        }

        $this->redirect(CertificateNavigation::editorUrl($this, $certificate));
    }

    private static function state(ServiceExecutionItem $item): array
    {
        return match ($item->queue_state) {
            'returned' => ['label' => 'Devolvido para correção', 'color' => 'danger'],
            'not_started' => ['label' => 'Não iniciado', 'color' => 'gray'],
            'draft' => ['label' => 'Em elaboração', 'color' => 'info'],
            'to_check' => ['label' => 'Para conferir', 'color' => 'info'],
            'my_approval' => ['label' => 'Para aprovar', 'color' => 'info'],
            'approved' => ['label' => 'Para publicar', 'color' => 'success'],
        };
    }

    private static function certificate(ServiceExecutionItem $item): Certificate
    {
        return $item->certificates->firstOrFail(function (Certificate $certificate) use ($item) {
            $revision = $certificate->workingRevision;

            return match ($item->queue_state) {
                'to_check' => $revision?->status === 'awaiting_approval' && ! $revision->checked_event_id,
                'my_approval' => $revision?->status === 'awaiting_approval' && $revision->checked_event_id,
                default => $revision?->status === $item->queue_state,
            };
        });
    }

    private static function equipment(ServiceExecutionItem $item): string
    {
        $asset = $item->asset_snapshot;

        return implode(' · ', array_filter([$asset['tag'] ?? $asset['internal_code'] ?? null, $asset['name'] ?? $asset['serial_number'] ?? null]));
    }
}
