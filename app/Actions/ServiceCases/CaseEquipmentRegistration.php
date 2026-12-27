<?php

namespace App\Actions\ServiceCases;

use App\Actions\Custody\CustodyRegistration;
use App\Actions\CustomerRequests\RequestRegistration;
use App\Actions\Executions\ExecutionRegistration;
use App\Actions\Proposals\ProposalRegistration;
use App\Actions\Registrations\RegistrationContext;
use App\Actions\WorkOrders\WorkOrderRegistration;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\ServiceCase;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

final readonly class CaseEquipmentRegistration implements RegistrationContext
{
    public function __construct(private ServiceCase $case) {}

    /** Resolve the case from the host document, never from form data. */
    public static function resolve(User $actor, RegistrationContext $origin, bool $lock = false): ?ServiceCase
    {
        if (! ServiceCase::enabled()) {
            return null;
        }
        [$column, $id] = match (true) {
            $origin instanceof self => ['id', $origin->case->id],
            $origin instanceof RequestRegistration => ['customer_request_id', $origin->request?->id],
            $origin instanceof ProposalRegistration => ['proposal_id', $origin->proposal?->id],
            $origin instanceof WorkOrderRegistration, $origin instanceof ExecutionRegistration => ['work_order_id', $origin->order?->id],
            $origin instanceof CustodyRegistration => $origin->requestId
                ? ['customer_request_id', $origin->requestId] : ['work_order_id', $origin->orderId],
            default => [null, null],
        };
        if (! $id) {
            return null;
        }

        $case = ServiceCase::query()->where($column, $id)->whereNull('closed_at')
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        if ($origin instanceof self) {
            return $case && IdentifyCaseEquipment::allowed($actor, $case, adding: true) ? $case : null;
        }
        if (! $case || ! $actor->can('view', $case)) {
            return null;
        }

        // A revision can be edited even when the operator cannot receive equipment.
        $allowed = match (true) {
            $origin instanceof RequestRegistration => $actor->can('update', $case->customerRequest),
            $origin instanceof ProposalRegistration => $actor->canAny(['update', 'revise'], $case->proposal),
            $origin instanceof WorkOrderRegistration => $origin->revision
                ? $actor->can('revise', $case->workOrder) && $case->workOrder->draftRevision()->where('revision_no', '>', 0)->exists()
                : $actor->can('update', $case->workOrder),
            $origin instanceof ExecutionRegistration => $actor->can('recordExecution', $case->workOrder),
            $origin instanceof CustodyRegistration => $actor->can('receive', $origin->requestId ? $case->customerRequest : $case->workOrder),
            default => false,
        };

        return $allowed ? $case : null;
    }

    public function authorize(User $actor, string $model, ?int $customerId = null, ?int $serviceId = null): void
    {
        $case = self::resolve($actor, $this, lock: true);
        throw_unless($case
            && in_array($model, [Asset::class, AssetType::class], true)
            && ($model === AssetType::class || $customerId === $case->customer_id)
            && $serviceId === null, AuthorizationException::class);
    }
}
