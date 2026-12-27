<?php

namespace App\Actions\Certificates;

use App\Models\Certificate;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class RequestTechnicalCorrection
{
    public function __construct(private AuthorizationTransaction $transaction, private ActivityRecorder $audit) {}

    public function run(User $actor, Certificate $certificate, string $workflowFingerprint, string $reason): void
    {
        $this->transaction->run(function () use ($actor, $certificate, $workflowFingerprint, $reason) {
            $certificate = Certificate::query()->lockForUpdate()->findOrFail($certificate->id);
            Gate::forUser($actor)->authorize('requestTechnicalCorrection', $certificate);
            $revision = $certificate->workingRevision;
            if (! hash_equals($revision->workflowFingerprint(), $workflowFingerprint)) {
                throw ValidationException::withMessages(['revision' => 'O rascunho mudou. Confira a versão atual.']);
            }
            Validator::make(['reason' => $reason], ['reason' => 'required|string|max:10000'])->validate();
            $this->audit->current($actor, 'execution.correction_requested', 'service_execution_item', $certificate->item->id,
                after: ['reason' => trim($reason), 'revision_id' => $revision->id, 'technical_record_id' => $certificate->item->current_technical_record_id],
                customerId: $certificate->customer_id);
        });
    }
}
