<?php

namespace App\Services\Portal;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Files\PrivateFileContents;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use stdClass;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final readonly class PortalCertificates
{
    public function __construct(private PortalAccess $access, private PrivateFileContents $contents, private ActivityRecorder $audit) {}

    public function list(User $actor, Tenant $tenant, stdClass $selection, array $filters = []): LengthAwarePaginator
    {
        $link = $this->access->revalidate($actor, $tenant, $selection);
        $query = $this->published($link);
        $this->filter($query, $filters);

        // Counts must also exclude missing or corrupted immutable objects.
        // Check only the already authorized, filtered files, one at a time.
        $verified = [];
        $files = (clone $query)->select('revision.id', 'file.identifier', 'file.disk', 'file.storage_key', 'file.size_bytes', 'file.sha256');
        foreach ($files->lazyById(200, 'revision.id', 'id') as $file) {
            try {
                $this->contents->read($tenant->id, $file->identifier, $file->disk, $file->storage_key, $file->size_bytes, $file->sha256);
                $verified[] = $file->id;
            } catch (HttpExceptionInterface) {
                continue;
            }
        }
        $current = $this->access->revalidate($actor, $tenant, $link);
        abort_unless($current->portal_version === $link->portal_version, 404);
        $query->whereIntegerInRaw('revision.id', $verified);

        return $this->projection($query)->orderByDesc('revision.issue_date')->orderByDesc('revision.id')->paginate(15)->withQueryString();
    }

    private function projection(Builder $query): Builder
    {
        return $query->select('revision.id', 'number.display_number as number', 'revision.revision_no', 'revision.original_revision', 'revision.issue_date')
            ->selectRaw("COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(revision.asset_snapshot, '$.tag')), 'null'), archived_asset.tag) AS tag")
            ->selectRaw("COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(revision.asset_snapshot, '$.name')), 'null'), archived_asset.name) AS asset_name")
            ->selectRaw("COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(revision.asset_snapshot, '$.serial_number')), 'null'), archived_asset.serial_number) AS serial_number")
            ->selectRaw("COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(revision.asset_snapshot, '$.internal_code')), 'null'), archived_asset.internal_code) AS asset_code")
            ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(revision.service_snapshot, '$.name')) AS service_name")
            ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(revision.service_snapshot, '$.work_order_number')) AS work_order_number");
    }

    private function filter(Builder $query, array $filters): void
    {
        if (filled($filters['q'] ?? null)) {
            $search = '%'.$filters['q'].'%';
            $query->where(fn ($match) => $match->where('number.display_number', 'like', $search)
                ->orWhere('archived_asset.tag', 'like', $search)
                ->orWhere('archived_asset.name', 'like', $search)
                ->orWhere('archived_asset.serial_number', 'like', $search)
                ->orWhere('archived_asset.internal_code', 'like', $search)
                ->orWhere('revision.asset_snapshot->tag', 'like', $search)
                ->orWhere('revision.asset_snapshot->serial_number', 'like', $search)
                ->orWhere('revision.asset_snapshot->name', 'like', $search)
                ->orWhere('revision.asset_snapshot->internal_code', 'like', $search)
                ->orWhere('revision.service_snapshot->work_order_number', 'like', $search));
        }
        foreach (['service' => 'revision.service_snapshot->name', 'os' => 'revision.service_snapshot->work_order_number'] as $key => $column) {
            if (filled($filters[$key] ?? null)) {
                $query->where($column, 'like', '%'.$filters[$key].'%');
            }
        }
        foreach (['issued_from' => '>=', 'issued_to' => '<='] as $key => $operator) {
            if (filled($filters[$key] ?? null)) {
                $query->where('revision.issue_date', $operator, $filters[$key]);
            }
        }
    }

    public function download(User $actor, Tenant $tenant, stdClass $selection, int $revisionId): array
    {
        $link = $this->access->revalidate($actor, $tenant, $selection);
        $file = $this->file($link, $revisionId);
        $bytes = $this->contents->read($link->tenant_id, $file->identifier, $file->disk, $file->storage_key, $file->size_bytes, $file->sha256);

        // Revalidate the exact link, version and published file under the same
        // tenant lock used by revocation and publication, immediately before delivery.
        DB::transaction(function () use ($actor, $tenant, $selection, $revisionId, $file) {
            $tenant = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $link = $this->access->revalidate($actor, $tenant, $selection);
            $current = $this->file($link, $revisionId);
            abort_unless($current->file_id === $file->file_id && hash_equals($current->sha256, $file->sha256), 404);
            $this->audit->portal($actor, $tenant, $link->customer_id, $link->id, 'portal.certificate_downloaded', 'certificate_revision', $revisionId, ['stored_file_id' => $current->file_id]);
        });

        return [$file->number, $file->original_revision ?? $file->revision_no, $bytes];
    }

    public function file(stdClass $link, int $revisionId): stdClass
    {
        $file = $this->published($link)->where('revision.id', $revisionId)
            ->select('policy.version as policy_version', 'file.id as file_id', 'file.identifier', 'file.disk', 'file.storage_key', 'file.size_bytes', 'file.sha256', 'number.display_number as number', 'revision.revision_no', 'revision.original_revision')->first();
        abort_unless($file !== null, 404);

        return $file;
    }

    /** Portal-specific read boundary: the resolved link supplies both owner keys. */
    private function published(stdClass $link): Builder
    {
        return DB::table('certificate_revisions as revision')
            ->join('certificates as certificate', function (JoinClause $join) {
                $join->on('certificate.tenant_id', '=', 'revision.tenant_id')
                    ->on('certificate.customer_id', '=', 'revision.customer_id')
                    ->on('certificate.id', '=', 'revision.certificate_id');
            })
            ->leftJoin('assets as archived_asset', function (JoinClause $join) {
                $join->on('archived_asset.tenant_id', '=', 'certificate.tenant_id')
                    ->on('archived_asset.customer_id', '=', 'certificate.customer_id')
                    ->on('archived_asset.id', '=', 'certificate.asset_id');
            })
            ->join('document_numbers as number', function (JoinClause $join) {
                $join->on('number.tenant_id', '=', 'certificate.tenant_id')->on('number.id', '=', 'certificate.document_number_id');
            })
            ->join('certificate_revision_files as revision_file', function (JoinClause $join) {
                $join->on('revision_file.tenant_id', '=', 'revision.tenant_id')->on('revision_file.customer_id', '=', 'revision.customer_id')
                    ->on('revision_file.certificate_revision_id', '=', 'revision.id')->on('revision_file.stored_file_id', '=', 'revision.final_pdf_file_id');
            })
            ->join('stored_files as file', function (JoinClause $join) {
                $join->on('file.tenant_id', '=', 'revision.tenant_id')->on('file.customer_id', '=', 'revision.customer_id')
                    ->on('file.id', '=', 'revision.final_pdf_file_id')->on('file.sha256', '=', 'revision.pdf_sha256');
            })
            ->where('revision.tenant_id', $link->tenant_id)->where('revision.customer_id', $link->customer_id)
            ->join('portal_certificate_policies as policy', function (JoinClause $join) {
                $join->on('policy.tenant_id', '=', 'certificate.tenant_id')
                    ->on('policy.customer_id', '=', 'certificate.customer_id')
                    ->on('policy.certificate_id', '=', 'certificate.id');
            })
            ->where('policy.available', true)
            ->unless($link->portal_full_access, fn ($query) => $query->whereExists(fn ($grants) => $grants
                ->from('portal_certificate_grants as permission')
                ->whereColumn('permission.tenant_id', 'certificate.tenant_id')
                ->whereColumn('permission.customer_id', 'certificate.customer_id')
                ->whereColumn('permission.certificate_id', 'certificate.id')
                ->where('permission.customer_contact_id', $link->customer_contact_id)
                ->whereNull('permission.revoked_at')))
            ->where('certificate.document_kind', 'certificate')
            ->where('revision.status', 'published')->whereColumn('certificate.current_published_revision_id', 'revision.id')
            ->where('number.state', 'assigned')->whereColumn('number.document_type', 'certificate.document_kind')
            ->where('revision_file.purpose', 'final_pdf')->where('file.purpose', 'certificate_final')->where('file.status', 'ready')->where('file.mime_type', 'application/pdf');
    }
}
