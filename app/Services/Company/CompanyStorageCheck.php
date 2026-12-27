<?php

namespace App\Services\Company;

use App\Enums\PermissionKey;
use App\Services\Files\PrivateStorage;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final readonly class CompanyStorageCheck
{
    public function __construct(private TenantContext $context) {}

    public function ready(): bool
    {
        $id = $this->context->tenantId();
        $disk = config('filesystems.private_disk');

        // Remote probes run outside business transactions, via the scheduler or a manual check.
        if ($disk !== 'private') {
            return Cache::get($this->key($id, $disk)) === true;
        }

        return Cache::remember($this->key($id, $disk), 60, fn () => $this->probe($id, $disk));
    }

    public function refresh(): bool
    {
        Gate::authorize(PermissionKey::CompanyManage->value);
        $ready = $this->check($this->context->tenantId());
        app(CompanyReadiness::class)->forget();

        return $ready;
    }

    /** Called only with a tenant ID resolved by the scheduler or the active membership. */
    public function check(int $id): bool
    {
        $disk = config('filesystems.private_disk');
        $ready = $this->probe($id, $disk);
        Cache::put($this->key($id, $disk), $ready, $disk === 'private' ? 60 : 1800);

        return $ready;
    }

    private function key(int $id, string $disk): string
    {
        $config = config($disk === 'r2' ? 'filesystems.r2' : "filesystems.disks.$disk");

        return "setup:storage:$id:$disk:".hash('sha256', serialize($config));
    }

    private function probe(int $id, string $disk): bool
    {
        $path = "tenants/$id/.setup/".Str::uuid();
        $ready = false;
        try {
            $storage = PrivateStorage::disk($disk, $id);
            if ($storage->put($path, 'check')) {
                try {
                    $ready = $storage->get($path) === 'check';
                } finally {
                    $ready = $storage->delete($path) && $ready;
                }
            }
        } catch (Throwable) {
            $ready = false;
        }
        if (! $ready) {
            Log::warning('Private storage check failed', ['tenant_id' => $id, 'disk' => $disk]);
        }

        return $ready;
    }
}
