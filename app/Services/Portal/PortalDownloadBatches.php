<?php

namespace App\Services\Portal;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Files\PrivateFileContents;
use App\Services\Files\PrivateStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;
use Throwable;
use ZipArchive;

final readonly class PortalDownloadBatches
{
    public const MAX_ITEMS = 15;

    private const MAX_BYTES = 20 * 1024 * 1024;

    public function __construct(private PortalAccess $access, private PortalCertificates $certificates, private PrivateFileContents $contents, private ActivityRecorder $audit) {}

    public function prepare(User $actor, Tenant $tenant, stdClass $selection, array $ids): string
    {
        $link = $this->access->revalidate($actor, $tenant, $selection);
        abort_unless(count($ids) > 0 && count($ids) <= self::MAX_ITEMS && count(array_unique($ids)) === count($ids), 422);
        $files = collect($ids)->mapWithKeys(fn ($id) => [(int) $id => $this->certificates->file($link, (int) $id)]);
        abort_if($files->sum('size_bytes') > self::MAX_BYTES, 422, 'Selecione menos documentos. O limite é 20 MiB por lote.');
        $manifest = $files->map(fn ($file) => ['policy_version' => $file->policy_version, 'contact_version' => $link->portal_version, 'file_id' => $file->file_id, 'sha256' => $file->sha256])->all();
        $identifier = (string) Str::uuid();
        $disk = config('filesystems.private_disk');
        $storage = PrivateStorage::disk($disk, $tenant->id);
        $key = "tenants/{$tenant->id}/{$identifier}";
        $batchId = DB::table('portal_download_batches')->insertGetId([
            'tenant_id' => $tenant->id, 'customer_id' => $link->customer_id, 'portal_link_id' => $link->id,
            'access_version' => $link->access_version, 'identifier' => $identifier, 'manifest' => json_encode($manifest, JSON_THROW_ON_ERROR),
            'disk' => $disk, 'expires_at' => now()->addMinutes(10), 'created_at' => now(),
        ]);
        $temporary = tempnam(sys_get_temp_dir(), 'send-zip-');
        abort_unless($temporary !== false, 503);
        $zip = new ZipArchive;
        try {
            abort_unless($zip->open($temporary, ZipArchive::OVERWRITE) === true, 503);
            foreach ($files as $revisionId => $file) {
                $bytes = $this->contents->read($tenant->id, $file->identifier, $file->disk, $file->storage_key, $file->size_bytes, $file->sha256);
                $name = Str::slug($file->number).'-rev-'.($file->original_revision ?? str_pad((string) $file->revision_no, 2, '0', STR_PAD_LEFT)).'-'.$revisionId.'.pdf';
                abort_unless($zip->addFromString($name, $bytes), 503);
            }
            abort_unless($zip->close(), 503);
            $bytes = file_get_contents($temporary);
            abort_unless(is_string($bytes) && $storage->put($key, $bytes, 'private'), 503);
            DB::transaction(function () use ($actor, $tenant, $selection, $manifest, $batchId, $bytes) {
                $tenant = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                $link = $this->access->revalidate($actor, $tenant, $selection);
                $this->verify($link, $manifest);
                $updated = DB::table('portal_download_batches')->where('id', $batchId)->where('expires_at', '>', now())
                    ->update(['size_bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes)]);
                abort_unless($updated === 1, 409);
                $this->audit->portal($actor, $tenant, $link->customer_id, $link->id, 'portal.zip_prepared', 'portal_download_batch', $batchId, ['revision_ids' => array_keys($manifest)]);
            });
        } catch (Throwable $failure) {
            DB::table('portal_download_batches')->where('id', $batchId)->update(['expires_at' => now()]);
            throw $failure;
        } finally {
            unset($zip);
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }

        return $identifier;
    }

    public function download(User $actor, Tenant $tenant, stdClass $selection, string $identifier): string
    {
        $link = $this->access->revalidate($actor, $tenant, $selection);
        $batch = DB::table('portal_download_batches')->where('tenant_id', $tenant->id)->where('customer_id', $link->customer_id)
            ->where('portal_link_id', $link->id)->where('access_version', $link->access_version)->where('identifier', $identifier)
            ->where('expires_at', '>', now())->whereNotNull('sha256')->first();
        abort_unless($batch, 404);
        $bytes = $this->contents->read($tenant->id, $identifier, $batch->disk, "tenants/{$tenant->id}/{$identifier}", $batch->size_bytes, $batch->sha256);
        $manifest = json_decode($batch->manifest, true, flags: JSON_THROW_ON_ERROR);
        foreach (array_keys($manifest) as $revisionId) {
            $file = $this->certificates->file($link, $revisionId);
            $this->contents->read($tenant->id, $file->identifier, $file->disk, $file->storage_key, $file->size_bytes, $file->sha256);
        }
        DB::transaction(function () use ($actor, $tenant, $selection, $batch, $manifest) {
            $tenant = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $link = $this->access->revalidate($actor, $tenant, $selection);
            abort_unless(DB::table('portal_download_batches')->where('id', $batch->id)->where('expires_at', '>', now())->exists(), 404);
            $this->verify($link, $manifest);
            $this->audit->portal($actor, $tenant, $link->customer_id, $link->id, 'portal.zip_downloaded', 'portal_download_batch', $batch->id, ['revision_ids' => array_keys($manifest)]);
        });

        return $bytes;
    }

    private function verify(stdClass $link, array $manifest): void
    {
        foreach ($manifest as $revisionId => $expected) {
            $current = $this->certificates->file($link, $revisionId);
            abort_unless(($expected['policy_version'] ?? null) === $current->policy_version && ($expected['contact_version'] ?? null) === $link->portal_version, 404);
            abort_unless($current->file_id === $expected['file_id'] && hash_equals($current->sha256, $expected['sha256']), 409);
        }
    }
}
