<?php

namespace App\Services\ServiceCases;

use App\Models\ProposalItem;
use App\Models\ProposalRevision;
use App\Models\WorkOrderRevision;
use App\Services\Proposals\ProposalTotals;
use Illuminate\Support\Arr;

final class CaseImpact
{
    private const SHARED = ['customer_location_id', 'technical_scope', 'customer_responsibilities', 'supplier_responsibilities', 'purchase_order_reference', 'customer_contact_id'];

    private const COMMERCIAL = ['unit_price', 'discount', 'notes'];

    public const PLAN = ['notes', 'expected_start_date', 'expected_delivery_date', 'coordinator_membership_id'];

    public const LABELS = [
        'unit_price' => 'Valor unitário', 'discount' => 'Desconto', 'service_id' => 'Serviço', 'asset_id' => 'Equipamento', 'asset_type_id' => 'Tipo',
        'quantity' => 'Quantidade', 'technical_instructions' => 'Instruções técnicas', 'description' => 'Descrição', 'notes' => 'Observação',
        'classification_hint' => 'Classificação', 'planned_mode' => 'Modalidade', 'customer_location_id' => 'Local', 'technical_scope' => 'Escopo',
        'supplier_responsibilities' => 'Responsabilidades da empresa', 'customer_responsibilities' => 'Responsabilidades do cliente',
        'purchase_order_reference' => 'Referência do pedido', 'customer_contact_id' => 'Solicitante', 'payment_terms' => 'Pagamento', 'delivery_terms' => 'Prazo',
        'freight_terms' => 'Frete', 'billing_instructions' => 'Faturamento', 'commercial_conditions' => 'Condições comerciais', 'valid_until' => 'Validade', 'issue_date' => 'Data',
        'expected_start_date' => 'Previsão de início', 'expected_delivery_date' => 'Previsão de entrega', 'coordinator_membership_id' => 'Responsável',
    ];

    public static function commercial(ProposalRevision $revision): array
    {
        $data = $revision->formData();
        foreach ($revision->items as $i => $item) {
            $data['items'][$i] += $item->only('line_no', 'classification_hint', 'line_total');
        }

        return $data;
    }

    public static function compare(array $base, array $current, bool $operational = false): array
    {
        $diff = self::fields($base, $current, $operational ? self::SHARED : array_diff(ProposalRevision::FIELDS, ['model_type']));
        $old = collect($base['items'])->keyBy('line_no');
        foreach ($current['items'] as $i => $line) {
            $previous = isset($line['line_no']) ? $old->pull($line['line_no']) : null;
            if (! $previous) {
                $diff[] = ['Item incluído', null, $line['description']];

                continue;
            }
            $fields = [...ProposalItem::FIELDS, 'classification_hint'];
            array_push($diff, ...self::fields($previous, $line, $operational ? array_diff($fields, self::COMMERCIAL) : $fields, 'Item '.$line['line_no'].' · '));
        }
        foreach ($old as $line) {
            $diff[] = ['Item excluído', $line['description'], null];
        }

        return $diff;
    }

    public static function fields(array $base, array $current, array $fields, string $prefix = ''): array
    {
        $diff = [];
        foreach ($fields as $field) {
            $before = trim((string) ($base[$field] ?? ''));
            $after = trim((string) ($current[$field] ?? ''));
            if ($before === $after || (in_array($field, ['quantity', 'unit_price', 'discount']) && is_numeric($before) && is_numeric($after) && bccomp($before, $after, 3) === 0)) {
                continue;
            }
            if (in_array($field, ['unit_price', 'discount'], true)) {
                $before = is_numeric($before) ? ProposalTotals::format($before) : $before;
                $after = is_numeric($after) ? ProposalTotals::format($after) : $after;
            }
            $diff[] = [$prefix.self::LABELS[$field], $before, $after];
        }

        return $diff;
    }

    public static function planning(WorkOrderRevision $revision): array
    {
        return Arr::only($revision->planningData(), self::PLAN);
    }
}
