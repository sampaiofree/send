<?php

namespace App\Services\Executions;

use App\Enums\PermissionKey;
use App\Models\ExecutionDiscrepancy;
use App\Services\Authorization\PermissionResolver;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

final readonly class CommercialNotices
{
    public function __construct(private PermissionResolver $permissions, private TenantContext $context) {}

    public function deliver(int $id): void
    {
        $difference = ExecutionDiscrepancy::query()->where('commercial_addition', true)->where('status', 'pending')->find($id);
        if (! $difference) {
            return;
        }
        $rows = $this->permissions->membersWith(PermissionKey::WorkOrdersReconcile)->pluck('id')->map(fn ($member) => [
            'tenant_id' => $this->context->tenantId(), 'membership_id' => $member, 'discrepancy_id' => $id, 'delivered_at' => now('UTC'),
        ])->all();
        if ($rows) {
            DB::table('execution_notices')->upsert($rows, ['discrepancy_id', 'membership_id'], ['membership_id']);
        }
    }

    public function inbox(int $orderId)
    {
        $differences = ExecutionDiscrepancy::query()->where('work_order_id', $orderId)->where('commercial_addition', true)->where('status', 'pending')->with(['executionItem', 'detectedBy.user'])->get();
        if ($differences->isEmpty()) {
            return $differences;
        }
        $membership = $this->context->membership()->id;
        $receipts = DB::table('execution_notices')->where('tenant_id', $this->context->tenantId())->where('membership_id', $membership)->whereIn('discrepancy_id', $differences->modelKeys())->pluck('read_at', 'discrepancy_id');
        foreach ($differences as $difference) {
            $difference->delivered = $receipts->has($difference->id);
            $difference->unread = $difference->delivered && $receipts->get($difference->id) === null;
        }

        return $differences;
    }

    public function read(int $id): void
    {
        DB::table('execution_notices')->where('tenant_id', $this->context->tenantId())->where('membership_id', $this->context->membership()->id)->where('discrepancy_id', $id)->whereNull('read_at')->update(['read_at' => now('UTC')]);
    }
}
