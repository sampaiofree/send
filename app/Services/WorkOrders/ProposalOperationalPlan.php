<?php

namespace App\Services\WorkOrders;

use App\Models\ProposalRevision;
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
            $location = $field ? ($item['customer_location_id'] ?? $headerLocation) : null;
            $items[] = Arr::only($item, ['service_id', 'asset_type_id', 'asset_id', 'quantity', 'planned_mode', 'description', 'classification_hint']) + [
                'customer_location_id' => $location,
                'location_kind' => $field ? ($location ? 'customer_location' : null) : 'own_laboratory',
                'location_name' => null,
                'notes' => null,
                'technical_instructions' => $item['technical_instructions'] ?? null,
                'source_proposal_item_id' => $item['id'],
            ];
        }

        return [
            'customer_contact_id' => $terms['customer_contact_id'], 'default_location_id' => $headerLocation,
            'default_location_kind' => null, 'default_location_name' => null, 'scope' => $terms['technical_scope'],
            'purchase_order_reference' => $terms['purchase_order_reference'],
            'items' => $items,
        ];
    }

    public static function hash(ProposalRevision $revision): string
    {
        $plan = self::from($revision);
        unset($plan['purchase_order_reference']);
        $plan['items'] = collect($plan['items'])->map(function ($line) {
            // A missing instruction must produce the original, pre-instructions hash.
            if (blank($line['technical_instructions'])) {
                unset($line['technical_instructions']);
            }

            return Arr::except($line, ['source_proposal_item_id', 'classification_hint']);
        })->all();

        return ProposalSnapshot::hash($plan);
    }

    public static function matches(WorkOrderRevision $operational, ProposalRevision $commercial): bool
    {
        $plan = self::from($commercial);
        $fields = ['service_id', 'asset_type_id', 'asset_id', 'quantity', 'planned_mode', 'description', 'technical_instructions'];
        $signature = fn ($line) => ProposalSnapshot::hash(Arr::only($line, $fields));
        $expected = collect($plan['items'])->map($signature)->sort()->values()->all();
        $actual = $operational->items()->get()->map(fn ($line) => $signature($line->only($fields)))->sort()->values()->all();

        return $operational->scope === $plan['scope'] && $expected === $actual;
    }
}
