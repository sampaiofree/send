<?php

namespace Tests\Fixtures;

use App\Actions\WorkOrders\ResolvePlanning;
use App\Actions\WorkOrders\StartWorkOrderPlanning;
use App\Actions\WorkOrders\UpdateWorkOrderDraft;
use App\Models\ProposalDecision;
use App\Models\ServiceCase;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Proposals\ProposalSnapshot;
use App\Services\ServiceCases\CaseRegistry;
use App\Services\Tenancy\TenantContext;
use App\Services\WorkOrders\ProposalOperationalPlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class WorkOrderFixture
{
    // Isolate operational tests from commercial numbering, PDF rendering and delivery.
    // CommercialIntegrationTest exercises the real issuance and acceptance transaction.
    public static function accepted(User $actor, array $input): WorkOrder
    {
        return DB::transaction(function () use ($actor, $input) {
            $plan = app(ResolvePlanning::class)->execute($input, false);
            $member = app(TenantContext::class)->membership();
            $keys = ['tenant_id' => $member->tenant_id, 'customer_id' => $input['customer_id']];
            $author = ['created_by_membership_id' => $member->id];
            $uuid = (string) Str::uuid();
            $hash = hash('sha256', $uuid);
            $file = DB::table('stored_files')->insertGetId($keys + [
                'identifier' => $uuid, 'purpose' => 'proposal_pdf', 'disk' => 'private', 'storage_key' => $uuid,
                'original_name' => 'teste.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 1,
                'sha256' => $hash, 'status' => 'ready', 'created_at' => now(),
            ]);
            $keys['proposal_id'] = DB::table('proposals')->insertGetId($keys + $author + ['registration_key' => $uuid]);
            $snapshot = ['template' => 'pdf.proposal-v2', 'terms' => [
                'model_type' => 'commercial', 'customer_location_id' => $plan['default_location_id'],
                'customer_contact_id' => $plan['customer_contact_id'], 'technical_scope' => $plan['scope'],
                'purchase_order_reference' => $plan['purchase_order_reference'],
            ], 'items' => []];
            foreach ($plan['items'] as $i => $line) {
                $line['id'] = $i + 1;
                $line['quantity'] = number_format((float) $line['quantity'], 3, '.', '');
                $line['location_source'] = 'item';
                $line['location'] = ['id' => $line['customer_location_id']];
                $snapshot['items'][] = $line;
                $input['items'][$i]['location_kind'] = $line['planned_mode'] === 'laboratory' ? 'own_laboratory' : ($line['customer_location_id'] ? 'customer_location' : null);
            }
            $content = ProposalSnapshot::hash($snapshot);
            $keys['proposal_revision_id'] = DB::table('proposal_revisions')->insertGetId($keys + $author + [
                'model_type' => 'commercial', 'status' => 'approved', 'formalized_at' => now(), 'formalized_by_membership_id' => $member->id,
                'issue_date' => today(), 'valid_until' => today()->addMonth(), 'technical_scope' => $plan['scope'] ?? 'Teste',
                'payment_terms' => 'Teste', 'delivery_terms' => 'Teste', 'pdf_file_id' => $file,
                'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'content_hash' => $content,
            ]);
            unset($keys['tenant_id']);
            $decision = ProposalDecision::create($keys + [
                'recorded_by_membership_id' => $member->id, 'decision' => 'approved', 'decided_at' => now(),
                'method' => 'email', 'authorized_by_name' => 'Cliente fictício', 'reference' => 'REF-DEMO',
                'content_hash' => $content, 'pdf_sha256' => $hash,
            ]);
            $order = new WorkOrder($author + ['customer_id' => $input['customer_id'], 'direct_reason' => 'Proposta fictícia']);
            $order->origin = 'proposal';
            $order->source_proposal_id = $decision->proposal_id;
            $order->source_proposal_revision_id = $decision->proposal_revision_id;
            $order->save();
            $revision = $order->revisions()->create($author + ['customer_id' => $order->customer_id]);
            $acceptance = $order->commercialAcceptances()->create($keys + [
                'proposal_decision_id' => $decision->id, 'planning_changed' => true,
                'planning_hash' => ProposalOperationalPlan::hash($decision->revision),
            ]);
            $acceptance->applications()->create(['work_order_id' => $order->id, 'customer_id' => $order->customer_id,
                'work_order_revision_id' => $revision->id, 'actor_membership_id' => $member->id]);

            $order = app(StartWorkOrderPlanning::class)->execute($actor, $order);

            return app(UpdateWorkOrderDraft::class)->execute($actor, $input, $order, $order->fingerprint());
        });
    }

    public static function attachCase(WorkOrder $order): ServiceCase
    {
        $tenant = app(TenantContext::class)->tenant();
        $tenant->service_case_format = ['initial_counter' => 1, 'year_format' => 'none', 'reset_annually' => false, 'padding' => 1];
        $tenant->save();

        return app(CaseRegistry::class)->register(order: $order);
    }

    // Historical direct drafts predate RN-OS-002 and have no creation endpoint.
    public static function legacy(User $actor, array $input): WorkOrder
    {
        $member = app(TenantContext::class)->membership();
        $keys = ['customer_id' => $input['customer_id'], 'created_by_membership_id' => $member->id];
        $id = DB::table('work_orders')->insertGetId($keys + ['tenant_id' => $member->tenant_id,
            'direct_reason' => $input['direct_reason'], 'created_at' => now(), 'updated_at' => now()]);
        $order = WorkOrder::findOrFail($id);
        $order->revisions()->create($keys);

        return app(UpdateWorkOrderDraft::class)->execute($actor, $input, $order, $order->fingerprint());
    }
}
