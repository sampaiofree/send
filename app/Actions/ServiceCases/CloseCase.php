<?php

namespace App\Actions\ServiceCases;

use App\Enums\AssetCustodyEventType;
use App\Enums\CustomerRequestStatus;
use App\Enums\ServiceCaseStatus;
use App\Enums\WorkOrderStatus;
use App\Models\CustodyHistory;
use App\Models\ServiceCase;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class CloseCase
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit) {}

    public static function blocker(ServiceCase $case, ServiceCaseStatus $target): ?string
    {
        $pending = CustodyHistory::query()->where('customer_id', $case->customer_id)
            ->where(fn ($q) => $q->whereIn('related_request_id', array_filter([$case->customer_request_id]))
                ->orWhereIn('related_order_id', array_filter([$case->work_order_id])))
            ->latestPerAssetAndOrder()->where('event_type', '!=', AssetCustodyEventType::Returned)->count();
        if ($pending) {
            return $pending === 1 ? 'Devolva o equipamento pendente antes de encerrar o atendimento.' : "Devolva os {$pending} equipamentos pendentes antes de encerrar o atendimento.";
        }

        $order = $case->work_order_id ? $case->workOrder()->firstOrFail() : null;
        if ($target === ServiceCaseStatus::Cancelled) {
            return match ($order?->operational_status) {
                null, WorkOrderStatus::Cancelled => null,
                WorkOrderStatus::Completed => 'A OS foi concluída. Use Concluir atendimento.',
                default => 'Cancele a OS antes de cancelar o atendimento.',
            };
        }

        if ($order?->operational_status !== WorkOrderStatus::Completed) {
            return 'Conclua a OS antes de concluir o atendimento.';
        }
        $application = $order->latestCommercialAcceptance?->latestApplication;
        if ($order->latestCommercialAcceptance && (! $application || in_array($application->revision->status, ['draft', 'abandoned'], true))) {
            return 'O aceite comercial ainda tem uma revisão operacional pendente.';
        }
        $proposal = $case->proposal;
        if ($case->commercial_changes || $case->planning_changes || $order->draftRevision()->exists()
            || $proposal?->draftRevision()->exists() || $proposal?->currentRevision?->displayStatus() === 'awaiting_approval') {
            return 'Resolva as revisões e aprovações pendentes antes de concluir o atendimento.';
        }

        return null;
    }

    public function execute(User $actor, int $id, int $version, ServiceCaseStatus $target, ?string $reason = null): void
    {
        $this->transaction->run(function () use ($actor, $id, $version, $target, $reason) {
            $case = ServiceCase::query()->lockForUpdate()->findOrFail($id);
            $cancel = $target === ServiceCaseStatus::Cancelled;
            abort_if($target === ServiceCaseStatus::Open, 403);
            Gate::forUser($actor)->authorize($cancel ? 'cancel' : 'complete', $case);
            if ($case->version !== $version) {
                throw ValidationException::withMessages(['status' => 'O atendimento mudou. Reabra a ficha antes de continuar.']);
            }
            if ($blocker = self::blocker($case, $target)) {
                throw ValidationException::withMessages(['status' => $blocker]);
            }
            if ($cancel) {
                $reason = trim((string) $reason);
                Validator::make(['reason' => $reason], ['reason' => 'required|string|max:2000'])->validate();
                // Standalone requests are cancelled in the same transaction by ManageCustomerRequests.
                abort_if(! $case->proposal_id && $case->customer_request_id && $case->customerRequest->status !== CustomerRequestStatus::Cancelled, 403);
            }
            $case->status = $target;
            $case->closed_at = now('UTC');
            $case->closed_by_membership_id = $this->context->membership()->id;
            $case->closure_reason = $cancel ? $reason : null;
            $case->version++;
            $case->save();
            $this->audit->current($actor, 'service_case.'.$target->value, 'service_case', $case->id, ['status' => 'open'],
                $case->only(['status', 'closed_at', 'closed_by_membership_id', 'closure_reason']), customerId: $case->customer_id);
        });
    }
}
