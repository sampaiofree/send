<?php

namespace App\Filament\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Presentation examples only. No asset, customer, case or document identifiers from the database. */
final class AssetMovementPreview
{
    public const COUNTS = [
        'total' => 1280, 'inside' => 86, 'received_today' => 14, 'returned_today' => 9,
        'awaiting_receipt' => 38, 'awaiting_execution' => 24, 'in_progress' => 19,
        'awaiting_certification' => 16, 'certified' => 12, 'awaiting_return' => 10, 'returned' => 1036,
    ];

    public static function examples(string $metric, string $timezone): Collection
    {
        $now = CarbonImmutable::now($timezone);
        $samples = [
            ['MAN-045', 'Manômetro digital', 'Indústria Aurora', 'Liberado para devolução', 12, 'released', ['inside', 'awaiting_return', 'certified']],
            ['TER-018', 'Termômetro de referência', 'Alimentos Horizonte', 'Aguardando certificação', 8, 'condition_checked', ['inside', 'awaiting_certification']],
            ['PAQ-112', 'Paquímetro', 'Oficina das Serras', 'Certificado publicado', 6, 'condition_checked', ['inside', 'certified']],
            ['BAL-032', 'Balança de precisão', 'Indústria Aurora', 'Em execução', 3, 'condition_checked', ['inside', 'in_progress']],
            ['TOR-006', 'Torquímetro', 'Oficina das Serras', 'Aguardando execução', 1, 'received', ['inside', 'awaiting_execution']],
            ['VAC-017', 'Vacuômetro', 'Alimentos Horizonte', 'Proposta sem aceite', 0, 'received', ['inside', 'received_today']],
            ['MIC-038', 'Micrômetro', 'Oficina das Serras', 'Entregue ao cliente', 5, 'returned', ['returned', 'returned_today']],
            ['MAN-024', 'Manômetro analógico', 'Indústria Aurora', 'Aguardando recebimento', null, null, ['awaiting_receipt']],
        ];

        $rows = collect();
        foreach ($samples as [$tag, $name, $customer, $reason, $days, $type, $metrics]) {
            if ($metric !== 'total' && ! in_array($metric, $metrics, true)) {
                continue;
            }
            $rows->push((object) [
                'id' => $tag, 'name' => $name, 'tag' => $tag, 'internal_code' => null, 'serial_number' => null,
                'customer' => (object) ['legal_name' => $customer], 'case_id' => null,
                'movement_type' => $type, 'movement_reason' => $reason,
                'received_at' => match ($days) {
                    null => null,
                    0 => $now,
                    default => $now->subDays($days)->setTime(8 + $days % 9, 5 * ($days % 12)),
                },
                'returned_at' => $type === 'returned' ? $now : null,
            ]);
        }

        return $rows;
    }
}
