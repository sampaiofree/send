<?php

namespace App\Services\Executions;

use App\Services\Locations\ExecutionLocation;
use Illuminate\Support\Arr;

final class WorkOrderRevisionDiff
{
    public function compare(?array $before, array $after): array
    {
        $oldItems = collect($before['items'] ?? [])->keyBy('lineage_key');
        $newItems = collect($after['items'] ?? [])->keyBy('lineage_key');
        $rows = [];
        foreach ($oldItems->keys()->merge($newItems->keys())->unique() as $key) {
            $old = $oldItems->get($key);
            $new = $newItems->get($key);
            $changes = $this->changes($this->line($old ?? []), $this->line($new ?? []));
            if ($old && $new && ! $changes) {
                continue;
            }
            $rows[] = ['type' => ! $old ? 'added' : (! $new ? 'removed' : 'changed'), 'title' => 'Item '.($new['line_no'] ?? $old['line_no']).' · '.($new['service']['name'] ?? $old['service']['name']), 'changes' => $changes];
        }

        return ['general' => $this->changes($this->general($before ?? []), $this->general($after)), 'items' => $rows];
    }

    private function changes(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $field => $value) {
            if ($before[$field] !== $value) {
                $changes[] = ['field' => $field, 'before' => $before[$field], 'after' => $value];
            }
        }

        return $changes;
    }

    private function general(array $snapshot): array
    {
        return ['Cliente' => $this->identity($snapshot['customer'] ?? null, 'legal_name', 'internal_code'), 'Responsável' => isset($snapshot['coordinator']) ? $snapshot['coordinator'].' (#'.$snapshot['coordinator_membership_id'].')' : null,
            'Contato' => $this->identity($snapshot['contact'] ?? null, 'name', 'email', 'phones'), 'Endereço ou instalação' => $this->location($snapshot['location'] ?? null),
            'Início previsto' => $snapshot['expected_start_date'] ?? null, 'Entrega prevista' => $snapshot['expected_delivery_date'] ?? null,
            'Análise crítica por' => $snapshot['reviewer_name'] ?? null,
            'Responsabilidades da empresa' => $snapshot['responsibilities']['supplier_responsibilities'] ?? null,
            'Responsabilidades do cliente' => $snapshot['responsibilities']['customer_responsibilities'] ?? null,
            'Pedido do cliente' => $snapshot['purchase_order_reference'] ?? null, 'Escopo' => $snapshot['scope'] ?? null, 'Observações' => $snapshot['notes'] ?? null];
    }

    private function line(array $line): array
    {
        return ['Serviço' => $this->identity($line['service'] ?? null, 'code', 'name'), 'Equipamento' => $this->identity($line['asset'] ?? null, 'internal_code', 'tag', 'name', 'serial_number', 'manufacturer', 'model'),
            'Tipo' => $this->identity($line['type'] ?? null, 'name'), 'Quantidade' => isset($line['quantity']) ? rtrim(rtrim(bcadd($line['quantity'], '0', 3), '0'), '.') : null,
            'Modalidade' => match ($line['planned_mode'] ?? null) {
                'field' => 'Campo', 'laboratory' => 'Laboratório', default => null
            },
            'Local' => $this->location($line['location'] ?? null), 'Descrição' => $line['description'] ?? null, 'Instruções técnicas' => $line['technical_instructions'] ?? null, 'Observações' => $line['notes'] ?? null];
    }

    private function location(?array $location): ?string
    {
        if (! $location) {
            return null;
        }
        $kind = $location['kind'] ?? (isset($location['id']) ? 'customer_location' : 'other');
        $label = ExecutionLocation::OPTIONS[$kind] ?? $kind;
        $address = implode(' · ', array_filter(Arr::flatten($location['address'] ?? []), fn ($value) => filled($value)));

        return implode(' · ', array_filter([$label, $location['name'] ?? null, $location['code'] ?? null, $address, isset($location['id']) ? '#'.$location['id'] : null]));
    }

    private function identity(?array $record, string ...$fields): ?string
    {
        return $record ? implode(' · ', array_filter(Arr::flatten(array_map(fn ($field) => $record[$field] ?? null, $fields)), fn ($value) => filled($value))).' (#'.$record['id'].')' : null;
    }
}
