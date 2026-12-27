<?php

namespace App\Services\Portal;

use Illuminate\Support\Facades\DB;

/** One-time conversion. The private report also marks a completed tenant. */
final class TransitionPortalAccess
{
    public function run(): void
    {
        foreach (DB::table('tenants')->orderBy('id')->lazyById() as $tenant) {
            DB::transaction(fn () => $this->convert($tenant->id));
        }
    }

    public function convert(int $tenantId): void
    {
        $tenant = DB::table('tenants')->lockForUpdate()->find($tenantId);
        if (DB::table('portal_transition_reports')->where('tenant_id', $tenantId)->exists()) {
            return;
        }

        $links = DB::table('customer_portal_users as l')->join('users as u', 'u.id', 'l.user_id')
            ->join('customers as c', 'c.id', 'l.customer_id')->whereColumn('c.tenant_id', 'l.tenant_id')->where('l.tenant_id', $tenantId)->whereNull('l.customer_contact_id')
            ->get(['l.*', 'u.email', 'u.disabled_at as account_disabled', 'c.active as customer_active']);
        $invites = DB::table('customer_portal_invites')->where('tenant_id', $tenantId)->whereNull('customer_contact_id')->whereNull('claimed_at')->whereNull('revoked_at');
        $summary = ['active' => $links->where('status', 'active')->count(), 'inactive' => $links->where('status', 'inactive')->count(),
            'pending' => $invites->count(), 'unresolved' => [], 'duplicate_contacts' => [], 'published' => 0, 'grants' => 0];
        $contacts = DB::table('customer_contacts')->where('tenant_id', $tenantId)->whereNotNull('email')
            ->get()->groupBy(fn ($contact) => $contact->customer_id.':'.strtolower(trim($contact->email)));
        foreach ($contacts as $group) {
            if ($group->count() > 1 && filled($group->first()->email)) {
                $summary['duplicate_contacts'][] = $group->pluck('id')->all();
            }
        }
        $authorized = [];
        foreach ($links as $link) {
            $matches = $contacts->get($link->customer_id.':'.strtolower(trim($link->email)));
            if (! filter_var(trim($link->email), FILTER_VALIDATE_EMAIL) || $matches?->count() !== 1 || ! $matches->first()->active) {
                $summary['unresolved'][] = $link->id;

                continue;
            }
            $id = $matches->first()->id;
            DB::table('customer_portal_users')->where('tenant_id', $tenantId)->where('id', $link->id)->update(['customer_contact_id' => $id]);
            if ($link->status === 'active' && ! $link->account_disabled && $link->customer_active) {
                $authorized[$link->customer_id] = $id;
            } elseif ($link->status === 'inactive') {
                DB::table('customer_contacts')->where('tenant_id', $tenantId)->where('id', $id)->update(['portal_revoked_at' => now()]);
            }
        }
        // Legacy tokens have no verified contact binding.
        $invites->update(['revoked_at' => now()]);
        $documents = DB::table('certificates as c')->join('certificate_revisions as r', 'r.id', 'c.current_published_revision_id')
            ->join('document_numbers as n', 'n.id', 'c.document_number_id')
            ->join('stored_files as f', 'f.id', 'r.final_pdf_file_id')
            ->join('certificate_revision_files as rf', 'rf.certificate_revision_id', 'r.id')
            ->whereColumn('rf.stored_file_id', 'f.id')->whereColumn('f.sha256', 'r.pdf_sha256')
            ->whereColumn('r.tenant_id', 'c.tenant_id')->whereColumn('r.customer_id', 'c.customer_id')
            ->whereColumn('r.certificate_id', 'c.id')->whereColumn('n.tenant_id', 'c.tenant_id')
            ->whereColumn('f.tenant_id', 'c.tenant_id')->whereColumn('f.customer_id', 'c.customer_id')
            ->where('c.tenant_id', $tenantId)->where('c.document_kind', 'certificate')->where('r.status', 'published')
            ->where('n.state', 'assigned')->where('n.document_type', 'certificate')->where('rf.purpose', 'final_pdf')
            ->where('f.purpose', 'certificate_final')->where('f.status', 'ready')->where('f.mime_type', 'application/pdf')
            ->select('c.id', 'c.customer_id');
        foreach ($documents->lazyById(200, 'c.id', 'id') as $document) {
            $summary['published']++;
            $key = ['tenant_id' => $tenantId, 'customer_id' => $document->customer_id, 'certificate_id' => $document->id];
            if (DB::table('portal_certificate_policies')->where($key)->exists()) {
                continue;
            }
            $exposed = isset($authorized[$document->customer_id]) && $tenant->status === 'active';
            $row = $key + ['created_at' => now(), 'updated_at' => now()];
            DB::table('portal_certificate_policies')->insert($row + ['available' => $exposed]);
            if ($exposed) {
                DB::table('portal_certificate_grants')->insert($row + ['customer_contact_id' => $authorized[$document->customer_id]]);
                $summary['grants']++;
            }
        }
        DB::table('portal_transition_reports')->insert(['tenant_id' => $tenantId, 'blocked' => ! empty($summary['unresolved']),
            'summary' => json_encode($summary, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
    }
}
