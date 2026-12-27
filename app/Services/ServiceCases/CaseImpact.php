<?php

namespace App\Services\ServiceCases;

use App\Enums\ServiceClassification;
use App\Models\ProposalItem;
use App\Models\ProposalRevision;
use App\Models\WorkOrderRevision;
use App\Services\PlannedMode;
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
        'classification_hint' => 'Classificação', 'planned_mode' => 'Modalidade', 'customer_location_id' => 'Local', 'technical_scope' => 'Condições técnicas para realização dos serviços',
        'general_conditions' => 'Condições gerais', 'reviewer_name' => 'Analisado criticamente por',
        'supplier_responsibilities' => 'Responsabilidades da empresa', 'customer_responsibilities' => 'Responsabilidades do cliente',
        'purchase_order_reference' => 'Ordem de compra do cliente', 'customer_contact_id' => 'Solicitante', 'payment_terms' => 'Pagamento', 'delivery_terms' => 'Prazo',
        'freight_terms' => 'Frete', 'billing_instructions' => 'Faturamento', 'commercial_conditions' => 'Condições comerciais', 'valid_until' => 'Validade', 'issue_date' => 'Data',
        'expected_start_date' => 'Previsão de início', 'expected_delivery_date' => 'Previsão de entrega', 'coordinator_membership_id' => 'Responsável',
    ];

    public static function commercial(ProposalRevision $revision, ?array $pending = null): array
    {
        $data = $revision->formData();
        if ($pending !== null) {
            $pending['notes'] = $revision->draftNotes($pending['notes'] ?? null);

            return $pending + ['general_conditions' => $data['general_conditions']];
        }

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
            array_push($diff, ...self::fields($previous, $line, $operational ? array_diff($fields, self::COMMERCIAL) : $fields, 'Item '.($i + 1).' · '));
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
            $diff[] = [$prefix.self::LABELS[$field], self::display($field, $before), self::display($field, $after)];
        }

        return $diff;
    }

    private static function display(string $field, string $value): string
    {
        if ($value === '') {
            return '';
        }

        return match ($field) {
            'unit_price', 'discount' => is_numeric($value) ? ProposalTotals::format($value) : $value,
            'quantity' => str_contains($value, '.') ? str_replace('.', ',', rtrim(rtrim($value, '0'), '.')) : $value,
            'planned_mode' => PlannedMode::OPTIONS[$value] ?? $value,
            'classification_hint' => ServiceClassification::tryFrom($value)?->getLabel() ?? $value,
            'expected_start_date', 'expected_delivery_date', 'issue_date', 'valid_until' => implode('/', array_reverse(explode('-', $value))),
            default => str_ends_with($field, '_id') ? '#'.$value : $value,
        };
    }

    public static function planning(WorkOrderRevision $revision): array
    {
        return Arr::only($revision->planningData(), self::PLAN);
    }
}
