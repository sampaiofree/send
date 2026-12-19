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
                    ->on('certificate.id', '=', 'revision.certificate_id')
                    ->on('certificate.current_published_revision_id', '=', 'revision.id');
            })
            ->join('document_numbers as number', function (JoinClause $join) {
                $join->on('number.tenant_id', '=', 'certificate.tenant_id')
                    ->on('number.id', '=', 'certificate.document_number_id');
            })
            ->join('tenants as tenant', 'tenant.id', '=', 'revision.tenant_id')
            ->where('revision.public_token', $token)
            ->where('revision.status', 'published')
            ->where('number.document_type', 'certificate')
            ->where('number.state', 'assigned')
            ->where('tenant.status', 'active')
            ->where('tenant.slug', 'like', 'ui-preview-%')
            ->select('number.display_number as number', 'revision.revision_no', 'revision.issue_date')
            ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(revision.issuer_snapshot, '$.legal_name')) AS issuer")
            ->first();
    }
}
