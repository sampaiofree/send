<?php

namespace App\Services\Interventions;

final class DueDateFilter
{
    public const STATES = [
        'overdue' => 'Vencido', 'due_today' => 'Vence hoje', 'upcoming' => 'A vencer',
        'undefined' => 'Não definido', 'unconfirmed' => 'Pendente de confirmação',
    ];

    public static function active(array $filters): bool
    {
        return filled($filters['due_state'] ?? null) || filled($filters['due_from'] ?? null)
            || filled($filters['due_to'] ?? null) || filled($filters['service'] ?? null);
    }

    public static function matches(array $filters, string $service, string $state, ?string $date): bool
    {
        return (! filled($filters['service'] ?? null) || mb_stripos($service, $filters['service']) !== false)
            && (! filled($filters['due_state'] ?? null) || $filters['due_state'] === $state)
            && (! filled($filters['due_from'] ?? null) || ($date !== null && $date >= $filters['due_from']))
            && (! filled($filters['due_to'] ?? null) || ($date !== null && $date <= $filters['due_to']));
    }
}
