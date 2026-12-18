<?php

namespace App\Services\Numbering;

use App\Enums\DocumentYearFormat;
use App\Models\DocumentSequence;
use Illuminate\Support\Str;

final class NumberFormat
{
    public static function normalize(string $number): string
    {
        return self::uppercase(trim($number));
    }

    public static function affixes(DocumentSequence $sequence, int $year): array
    {
        $yearSuffix = match ($sequence->year_format) {
            DocumentYearFormat::None => '',
            DocumentYearFormat::Short => '/'.str_pad((string) ($year % 100), 2, '0', STR_PAD_LEFT),
            DocumentYearFormat::Full => '/'.str_pad((string) $year, 4, '0', STR_PAD_LEFT),
        };

        return [$sequence->prefix ?? '', $yearSuffix.($sequence->suffix ?? '')];
    }

    public static function normalizedAffixes(DocumentSequence $sequence, int $year): array
    {
        [$prefix, $suffix] = self::affixes($sequence, $year);

        return [self::uppercase(ltrim($prefix)), self::uppercase(rtrim($suffix))];
    }

    private static function uppercase(string $value): string
    {
        return \Normalizer::normalize(Str::upper(\Normalizer::normalize($value, \Normalizer::FORM_C)), \Normalizer::FORM_C);
    }

    public static function display(DocumentSequence $sequence, int $counter, int $year): string
    {
        [$prefix, $suffix] = self::affixes($sequence, $year);

        return $prefix.str_pad((string) $counter, $sequence->padding, '0', STR_PAD_LEFT).$suffix;
    }

    public static function period(DocumentSequence $sequence, int $year): int
    {
        return $sequence->reset_annually ? $year : 0;
    }

    public static function counterFor(DocumentSequence $sequence, string $number, int $year): ?int
    {
        [$prefix, $suffix] = self::normalizedAffixes($sequence, $year);
        $normalized = self::normalize($number);
        if (! preg_match('/^'.preg_quote($prefix, '/').'([0-9]+)'.preg_quote($suffix, '/').'$/D', $normalized, $matches)) {
            return null;
        }
        $digits = ltrim($matches[1], '0');
        $counter = filter_var($digits, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($counter === false || self::normalize(self::display($sequence, $counter, $year)) !== $normalized) {
            return null;
        }

        return $counter;
    }

    public static function snapshot(DocumentSequence $sequence, int $year, string $timezone): array
    {
        return [
            'version' => 1,
            'document_type' => $sequence->document_type->value,
            'series_key' => $sequence->series_key,
            'prefix' => $sequence->prefix,
            'suffix' => $sequence->suffix,
            'year_format' => $sequence->year_format->value,
            'reset_annually' => $sequence->reset_annually,
            'padding' => $sequence->padding,
            'initial_counter' => $sequence->initial_counter,
            'calendar_year' => $year,
            'timezone' => $timezone,
        ];
    }
}
