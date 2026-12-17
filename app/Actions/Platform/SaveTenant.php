<?php

namespace App\Actions\Platform;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Company\TenantProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class SaveTenant
{
    public function __construct(private ActivityRecorder $audit) {}

    public function execute(User $actor, ?Tenant $tenant, array $data): Tenant
    {
        return DB::transaction(function () use ($actor, $tenant, $data) {
            $creating = $tenant === null;
            if ($creating) {
                Gate::forUser($actor)->authorize('create', Tenant::class);
                $tenant = new Tenant;
            } else {
                $tenant = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                Gate::forUser($actor)->authorize('update', $tenant);
            }

            $fields = TenantProfile::validate($data, $creating);
            $before = $tenant->only(['slug', 'legal_name', 'trade_name', 'timezone']);
            $tenant->fill($fields);
            $changed = array_keys($tenant->getDirty());
            $tenant->save();

            $this->audit->platform($actor, $tenant, $creating ? 'tenant.created' : 'tenant.updated', 'tenant', $tenant->id,
                $creating ? [] : $before, $tenant->only(['slug', 'legal_name', 'trade_name', 'timezone']),
                ['changed_fields' => $changed]);

            return $tenant;
        });
    }
}
