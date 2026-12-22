<?php

namespace App\Services;

use App\Enums\ServiceExecutionMode;
use Illuminate\Validation\ValidationException;

final class PlannedMode
{
    public const OPTIONS = ['laboratory' => 'Laboratório', 'field' => 'Campo'];

    public static function fixed(?ServiceExecutionMode $mode): ?string
    {
        return $mode === ServiceExecutionMode::Both ? null : $mode?->value;
    }

    public static function resolve(?ServiceExecutionMode $mode, ?string $default, ?string $override): ?string
    {
        return self::fixed($mode) ?? $override ?? $default;
    }

    // A row without metadata predates inheritance. Preserve its recorded choice.
    public static function line(ServiceExecutionMode $mode, ?string $default, array $row, int $index): array
    {
        $stored = $row['planned_mode'] ?? null;
        if (! $default && empty($row['mode_override'])) {
            return ['planned_mode' => $stored ?? self::fixed($mode)];
        }

        $override = array_key_exists('mode_override', $row) ? $row['mode_override'] : $stored;
        $effective = self::resolve($mode, $default, $override);
        if (($stored && $stored !== $effective) || (self::fixed($mode) && $override && $override !== $effective)) {
            throw ValidationException::withMessages(["items.$index.planned_mode" => 'A modalidade mudou. Confira o serviço e a modalidade deste item.']);
        }

        return ['planned_mode' => $effective, 'mode_override' => self::fixed($mode) ? null : $override];
    }
}
