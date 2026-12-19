<?php

namespace App\Services\Certificates;

use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class PublicCertificateVerification
{
    public function find(string $token): ?stdClass
    {
        if (! Str::isUuid($token, 4) || ! app()->environment(['local', 'testing']) || ! config('ui.preview_enabled')) {
            return null;
        }

        // Public read boundary: select only approved public fields by the opaque
        // revision token, with composite joins and no authenticated tenant context.
        return DB::table('certificate_revisions as revision')
            ->join('certificates as certificate', function (JoinClause $join) {
                $join->on('certificate.tenant_id', '=', 'revision.tenant_id')
                    ->on('certificate.customer_id', '=', 'revision.customer_id')
                    ->on('certificate.id', '=', 'revision.certificate_id');
            })
            ->join('document_numbers as number', function (JoinClause $join) {
                $join->on('number.tenant_id', '=', 'certificate.tenant_id')
                    ->on('number.id', '=', 'certificate.document_number_id');
            })
            ->join('tenants as tenant', 'tenant.id', '=', 'revision.tenant_id')
            ->where('revision.public_token', $token)
            ->where(fn ($query) => $query->where(fn ($current) => $current->where('revision.status', 'published')->whereColumn('certificate.current_published_revision_id', 'revision.id'))
                ->orWhereIn('revision.status', ['superseded', 'cancelled']))
            ->whereColumn('number.document_type', 'certificate.document_kind')
            ->where('number.state', 'assigned')
            ->where('tenant.status', 'active')
            ->where('tenant.slug', 'like', 'ui-preview-%')
            ->select('number.display_number as number', 'revision.revision_no', 'revision.issue_date', 'certificate.document_kind', 'revision.status')
            ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(revision.issuer_snapshot, '$.legal_name')) AS issuer")
            ->first();
    }
}
