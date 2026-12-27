<?php

namespace App\Actions\ServiceCases;

use App\Models\CustomerRequest;
use App\Models\ProposalRevision;
use App\Models\ServiceCase;
use App\Models\WorkOrder;
use App\Models\WorkOrderRevision;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\ServiceCases\CaseAccess;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class AddCaseEquipment
{
    public function __construct(private AuthorizationTransaction $transaction, private IdentifyCaseEquipment $identify) {}

    public static function canIdentify(ServiceCase $case): bool
    {
        return IdentifyCaseEquipment::allowed(app(TenantContext::class)->actor(), $case, adding: true);
    }

    public static function canReceive(ServiceCase $case): bool
    {
        return self::receiptSource($case) !== null;
    }

    public static function receiptSource(ServiceCase $case): CustomerRequest|WorkOrder|null
    {
        if (! $case->allowsChanges() || Gate::denies('view', $case)) {
            return null;
        }
        $source = $case->work_order_id ? $case->workOrder : $case->customerRequest;

        return $source && $source->customer_id === $case->customer_id && Gate::allows('receive', $source) ? $source : null;
    }

    /** The optional assignment uses the same revision with or without a physical receipt. */
    public static function assignmentDocument(ServiceCase $case): CustomerRequest|ProposalRevision|WorkOrderRevision|null
    {
        if ($case->proposal_id && $case->customer_request_id && ! $case->work_order_id) {
            $request = self::receiptSource($case);
            if ($request instanceof CustomerRequest) {
                $revision = ItemEquipment::receiptDocument($request);

                return $revision instanceof ProposalRevision && $revision->proposal_id === $case->proposal_id ? $revision : null;
            }
        }
        if (! $case->allowsChanges() || Gate::denies('view', $case)) {
            return null;
        }
        if ($case->proposal_id && ! $case->work_order_id) {
            $proposal = $case->proposal;
            if (! $proposal || $proposal->customer_id !== $case->customer_id || Gate::denies('assignEquipment', $proposal)) {
                return null;
            }
            $revision = $proposal->draftRevision ?? $proposal->currentRevision;

            return $revision?->setRelation('proposal', $proposal->withoutRelations());
        }

        $access = new CaseAccess(app(TenantContext::class)->actor());
        [$owner, $document] = CaseAccess::equipmentSource($case, ...$access->records($case));

        return $owner && $owner->customer_id === $case->customer_id && CaseAccess::mayLink($case, $owner) ? $document : null;
    }

    public function identify(ServiceCase $case, int $assetId, array $keys): void
    {
        $actor = app(TenantContext::class)->actor();
        if (! $keys) {
            $this->identify->execute($actor, $case, [$assetId]);

            return;
        }
        $this->transaction->run(function () use ($actor, $case, $assetId, $keys) {
            $this->identify->execute($actor, $case, [$assetId]);
            // IdentifyCaseEquipment holds the case lock. Resolve the plan again in case it changed.
            $case = ServiceCase::query()->findOrFail($case->id);
            $document = self::assignmentDocument($case);
            $ids = array_map(fn (string $key) => (int) Str::after($key, '-'), $keys);
            // Typed item IDs must still belong to the effective revision. Custody never needs prices.
            $columns = $document instanceof ProposalRevision
                ? ['id', 'proposal_revision_id', 'customer_id', 'service_id', 'asset_id', 'asset_type_id', 'quantity', 'planned_mode']
                : ['*'];
            $lines = $document?->items()->whereKey($ids)->where('customer_id', $case->customer_id)->whereNotNull('service_id')
                ->whereNull('asset_id')->lockForUpdate()->get($columns);
            if (! $lines || $lines->count() !== count($keys)
                || $lines->contains(fn ($item) => ! in_array(class_basename($item).'-'.$item->id, $keys, true))) {
                throw ValidationException::withMessages(['service_lines' => 'Confira os serviços disponíveis para este atendimento.']);
            }
            foreach ($lines as $line) {
                ItemEquipment::add($line, [$assetId], 'assignment', 'service_lines');
            }
        });
    }
}
