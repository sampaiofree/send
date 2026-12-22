<?php

namespace App\Livewire\ServiceCases;

use App\Actions\Certificates\SaveCertificateDraft;
use App\Enums\ExecutionItemStatus;
use App\Enums\PermissionKey;
use App\Filament\Resources\CertificateResource;
use App\Models\Certificate;
use App\Models\ServiceExecutionItem;
use App\Services\Certificates\CertificateDraftEligibility;
use App\Services\Certificates\CertificateWorkQueue;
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

        // Keep issued documents visible even when the obligation already has a final disposition.
        $items = ServiceExecutionItem::query()->where('work_order_id', $order->id)
            ->where('customer_id', $order->customer_id)
            ->where(fn (Builder $items) => $items->whereHas('certificates')
                ->orWhere(fn (Builder $pending) => $pending->where('status', ExecutionItemStatus::Performed)
                    ->where('requires_document', true)->whereDoesntHave('activeDocumentDispositions')))
            ->with(['service.assetTypeLinks', 'service.documentDefaults', 'activeDocumentDispositions',
                'certificates.number', 'certificates.workingRevision', 'certificates.publishedRevision'])
            ->when($actor->hasPermission(PermissionKey::CertificatesApprove), fn ($items) => $items->withExists([
                'certificates as can_approve' => fn ($query) => CertificateWorkQueue::filterWorkflow($query, 'my_approval', $actor),
            ]));

        return $table->heading('Certificados')->query($items)
            ->columns([
                TextColumn::make('equipment')->label('Equipamento e serviço')->visibleFrom('md')->wrap()->weight('semibold')
                    ->state(fn (ServiceExecutionItem $record) => self::equipment($record) ?: 'Sem equipamento')
                    ->description(fn (ServiceExecutionItem $record) => $record->service_snapshot['name'].' · '.$record->performed_on?->format('d/m/Y'))
                    ->searchable(query: CertificateWorkQueue::search(...)),
                ViewColumn::make('documents')->label('Situação')->view('filament.service-cases.certificate-status')
                    ->viewData(fn (ServiceExecutionItem $record) => ['reason' => $reason($record), 'equipment' => self::equipment($record)]),
            ])
            ->recordActions([
                Action::make('start')->label('Elaborar')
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
            ->searchPlaceholder('Equipamento ou serviço')
            ->emptyStateHeading('Nenhum certificado encontrado')
            ->emptyStateDescription('Confira a busca. Os serviços que exigem documento aparecem após o registro da execução.');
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
