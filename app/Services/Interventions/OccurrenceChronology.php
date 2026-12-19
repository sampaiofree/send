<?php

namespace App\Services\Interventions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class OccurrenceChronology
{
    public static function date($item, string $timezone): ?string
    {
        return $item->performed_on ? CarbonImmutable::parse($item->performed_on)->toDateString()
            : ($item->started_at ? CarbonImmutable::parse($item->started_at, 'UTC')->setTimezone($timezone)->toDateString() : null);
    }

    /** Compare actual local service days and time only when recorded for all tied occurrences. */
    public static function latest(Collection $items, string $timezone): array
    {
        $date = fn ($item) => self::date($item, $timezone);
        $latestDate = $items->map($date)->max();
        $candidates = $items->filter(fn ($item) => $date($item) === $latestDate);
        $latest = $candidates->count() === 1 ? $candidates->first() : null;
        $time = function ($item) use ($timezone, $latestDate) {
            $value = $item->ended_at ?? $item->started_at;
            $instant = $value ? CarbonImmutable::parse($value, 'UTC')->setTimezone($timezone) : null;

            return $instant?->toDateString() === $latestDate ? $instant?->format('H:i:s.u') : null;
        };
        if ($candidates->count() > 1 && $candidates->every(fn ($item) => $time($item) !== null)) {
            $latestTime = $candidates->map($time)->max();
            $matches = $candidates->filter(fn ($item) => $time($item) === $latestTime);
            $latest = $matches->count() === 1 ? $matches->first() : null;
        }

        return [$latestDate, $candidates, $latest];
    }
}
