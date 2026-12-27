<?php

namespace App\Actions\Certificates;

use App\Models\Certificate;
use App\Models\CertificateRevision;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Certificates\CertificateContent;
use App\Services\Certificates\PressureGaugeTemplate;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class CreateCertificateRevision
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit) {}

    public function execute(User $actor, Certificate $record, int $baseId, string $reason): CertificateRevision
    {
        $reason = trim($reason);
        Validator::make(['reason' => $reason], ['reason' => 'required|string|max:10000'])->validate();

        return $this->transaction->run(function () use ($actor, $record, $baseId, $reason) {
            $certificate = Certificate::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('revise', $certificate);
            $latest = $certificate->workingRevision()->lockForUpdate()->firstOrFail();
            $base = $certificate->revisions()->with('template')->lockForUpdate()->findOrFail($baseId);
            $publishedBase = $certificate->current_published_revision_id === $baseId && $base->status === 'published';
            $cancelledBase = $certificate->current_published_revision_id === null && $base->status === 'cancelled'
                && ($latest->id === $baseId || $latest->base_revision_id === $baseId);
            if (! $publishedBase && ! $cancelledBase) {
                throw ValidationException::withMessages(['reason' => 'A revisão de referência mudou. Consulte a versão mais recente.']);
            }
            if (! in_array($latest->status, ['published', 'cancelled'], true)) {
                if ($latest->status === 'draft' && $latest->base_revision_id === $baseId && $latest->change_reason === $reason) {
                    return $latest;
                }
                throw ValidationException::withMessages(['reason' => 'Já existe uma revisão em andamento. Consulte o documento atual.']);
            }
            $template = $base->generation_mode === 'native' ? PressureGaugeTemplate::draftVersion($base->template) : null;
            if ($template) {
                PressureGaugeTemplate::assertRenderer($template);
            }
            $revision = $certificate->revisions()->make($base->only([
                'customer_id', 'execution_item_id', 'generation_mode', 'classification', 'technical_record_id',
                'issuer_snapshot', 'customer_snapshot', 'asset_snapshot', 'service_snapshot', 'technical_snapshot',
                'due_date_source', 'recurrence_value', 'recurrence_unit', 'due_date_notes',
            ]) + [
                'revision_no' => $latest->revision_no + 1, 'status' => 'draft',
                'drafter_membership_id' => $actor->can('create', Certificate::class) ? $this->context->membership()->id : null,
                'template_version_id' => $template?->id, 'base_revision_id' => $base->id, 'change_reason' => $reason,
                'performed_on' => $base->performed_on, 'issue_date' => now($this->context->tenant()->timezone)->toDateString(),
                'next_due_date' => $base->next_due_date, 'created_by_membership_id' => $this->context->membership()->id,
            ]);
            $revision->setRelation('template', $template);
            $revision->content_hash = CertificateContent::hash($revision);
            $certificate->revisions()->save($revision);
            $this->audit->current($actor, 'certificate.revision_created', 'certificate_revision', $revision->id, after: [
                'certificate_id' => $certificate->id, 'base_revision_id' => $base->id, 'revision_no' => $revision->revision_no, 'reason' => $reason,
            ], customerId: $certificate->customer_id);

            return $revision->refresh();
        });
    }
}
