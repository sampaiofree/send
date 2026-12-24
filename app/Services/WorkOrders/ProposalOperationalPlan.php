<?php

namespace App\Services\WorkOrders;

use App\Enums\ProposalModelType;
use App\Models\OperationalAuthorization;
use App\Models\ProposalRevision;
use App\Models\ServiceCase;
use App\Models\WorkOrderCommercialAcceptance;
use App\Models\WorkOrderRevision;
use App\Services\Proposals\ProposalSnapshot;
use Illuminate\Support\Arr;

final class ProposalOperationalPlan
{
    public static function from(ProposalRevision $revision): array
    {
        $snapshot = $revision->snapshot;
        $terms = $snapshot['terms'];
        $headerLocation = $terms['customer_location_id'];
        $items = [];
        foreach ($snapshot['items'] as $item) {
            $field = $item['planned_mode'] === 'field';
            // Snapshots issued before location_source always fell back to the header.
            $location = ! $field ? null : (isset($item['location_source'])
                ? ($item['location']['id'] ?? null)
                : ($item['customer_location_id'] ?? $headerLocation));
            $kind = match (true) {
                ! $field => 'own_laboratory',
                $location !== null => 'customer_location',
                ($item['location_source'] ?? null) === 'asset' => 'asset_unlocated',
                default => null,
            };
            $items[] = Arr::only($item, ['service_id', 'asset_type_id', 'asset_id', 'quantity', 'planned_mode', 'description', 'classification_hint']) + [
                'customer_location_id' => $location,
                'location_kind' => $kind,
                'location_name' => null,
                'notes' => null,
                'technical_instructions' => $item['technical_instructions'] ?? null,
                'source_proposal_item_id' => $item['id'],
            ];
        }

        $responsibilities = self::printedResponsibilities($snapshot);

        return [
            'customer_contact_id' => $terms['customer_contact_id'], 'default_location_id' => $headerLocation,
            'default_location_kind' => null, 'default_location_name' => null, 'scope' => $terms['technical_scope'],
            'purchase_order_reference' => $terms['purchase_order_reference'],
            'items' => $items,
        ] + ($responsibilities ? ['responsibilities' => $responsibilities] : []);
    }

    /** Follow the frozen renderer, never infer what an old customer saw from hidden text. */
    private static function printedResponsibilities(array $snapshot): array
    {
        $terms = $snapshot['terms'];
        $template = $snapshot['template'];
        $printed = $template === 'pdf.proposal-technical-v1'
            || (($template === 'pdf.proposal-v2' || ProposalSnapshot::usesSharedSheet($template))
                && $terms['model_type'] === ProposalModelType::Technical->value);

        return $printed ? array_filter(Arr::only($terms, ['supplier_responsibilities', 'customer_responsibilities']), filled(...)) : [];
    }

    public static function appliedResponsibilities(WorkOrderRevision $revision): array
    {
        return self::appliedTerms($revision)['responsibilities'] ?? [];
    }

    /** Freeze only the approved fields printed on the order, also used for stale draft checks. */
    public static function documentFields(WorkOrderRevision $revision): array
    {
        return array_filter(Arr::only(self::appliedTerms($revision), ['responsibilities', 'reviewer_name']), filled(...));
    }

    /** Only the accepted operational projection may reach the work order view. */
    public static function appliedTerms(WorkOrderRevision $revision): array
    {
        $revisionId = $revision->id;
        $acceptanceId = $revision->snapshot['commercial_acceptance_id'] ?? null;

        // Drafts can receive multiple applications. Released plans retain their release authorization.
        if (! $revision->snapshot) {
            $acceptanceId = WorkOrderCommercialAcceptance::query()
                ->where('work_order_id', $revision->work_order_id)
                ->whereHas('applications', fn ($query) => $query->where('work_order_revision_id', $revisionId))
                ->latest('id')->value('id');
        }
        if (! $acceptanceId && $revision->base_revision_id) {
            // Manual revisions inherit the last agreement in the released chain, skipping abandoned drafts.
            $authorization = OperationalAuthorization::query()->where('work_order_id', $revision->work_order_id)
                ->where('kind', 'proposal_acceptance')
                ->whereIn('work_order_revision_id', WorkOrderRevision::query()->select('id')
                    ->where('work_order_id', $revision->work_order_id)->whereIn('status', ['released', 'superseded'])
                    ->where('revision_no', '<', $revision->revision_no))
                ->latest('id')->first();
            $acceptanceId = $authorization?->commercial_acceptance_id;
            $revisionId = $authorization?->work_order_revision_id;
        }
        if (! $acceptanceId) {
            return [];
        }

        $acceptance = WorkOrderCommercialAcceptance::query()
            ->where('work_order_id', $revision->work_order_id)->where('customer_id', $revision->customer_id)
            ->whereHas('decision', fn ($query) => $query->where('decision', 'approved'))
            ->whereHas('applications', fn ($query) => $query->where('work_order_revision_id', $revisionId))
            ->find($acceptanceId);
        $commercial = $acceptance?->proposalRevision;
        if ($commercial?->status !== 'approved') {
            return [];
        }

        return [
            'revision_id' => $commercial->id, 'revision' => $commercial->displayNumber(),
            'reviewer_name' => $commercial->snapshot['terms']['reviewer_name'] ?? null,
            'delivery_terms' => $commercial->snapshot['terms']['delivery_terms'] ?? null,
            'responsibilities' => self::printedResponsibilities($commercial->snapshot),
        ];
    }

    public static function hash(ProposalRevision $revision): string
    {
        $plan = self::from($revision);
        $central = ServiceCase::enabled();
        if (! $central) {
            unset($plan['purchase_order_reference']);
        }
        $includeClassification = $central || ProposalSnapshot::usesSharedSheet($revision->snapshot['template']);
        $plan['items'] = collect($plan['items'])->map(function ($line) use ($includeClassification) {
            // A missing instruction must produce the original, pre-instructions hash.
            if (blank($line['technical_instructions'])) {
                unset($line['technical_instructions']);
            }

            return Arr::except($line, $includeClassification ? ['source_proposal_item_id'] : ['source_proposal_item_id', 'classification_hint']);
        })->all();

        return ProposalSnapshot::hash($plan);
    }

    public static function matches(WorkOrderRevision $operational, ProposalRevision $commercial): bool
    {
        $plan = self::from($commercial);
        $fields = ['service_id', 'asset_type_id', 'asset_id', 'quantity', 'planned_mode', 'description', 'technical_instructions', 'customer_location_id', 'location_kind', 'location_name'];
        if (ServiceCase::enabled() || ProposalSnapshot::usesSharedSheet($commercial->snapshot['template'])) {
            $fields[] = 'classification_hint';
        }
        if (ServiceCase::enabled()) {
            if ($operational->customer_contact_id !== $plan['customer_contact_id'] || $operational->purchase_order_reference !== $plan['purchase_order_reference']) {
                return false;
            }
        }
        $signature = fn ($line) => ProposalSnapshot::hash(Arr::only($line, $fields));
        $expected = collect($plan['items'])->map($signature)->sort()->values()->all();
        $actual = $operational->items()->get()->map(fn ($line) => $signature($line->only($fields)))->sort()->values()->all();

        return $operational->scope === $plan['scope'] && $expected === $actual
            && $operational->default_location_id === $plan['default_location_id']
            && ($operational->default_location_kind ?? ($operational->default_location_id ? 'customer_location' : null)) === ($plan['default_location_id'] ? 'customer_location' : null)
            && self::appliedResponsibilities($operational) === ($plan['responsibilities'] ?? []);
    }
}
