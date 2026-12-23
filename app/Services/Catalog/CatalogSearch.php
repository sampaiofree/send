<?php

namespace App\Services\Catalog;

use Illuminate\Support\Str;

final class CatalogSearch
{
    public static function normalize(?string $text): string
    {
        $text = strtolower(Str::ascii($text ?? '', 'pt'));
        $words = trim(preg_replace('/[^a-z0-9]+/', ' ', $text));

        return trim(preg_replace('/ +/', ' ', preg_replace('/\b(de|da|do|dos|das)\b/', '', $words))) ?: $words;
    }

    public static function identifier(?string $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower(Str::ascii($value ?? '', 'pt')));
    }

    /** Both arguments are normalized. Only equivalent names require confirmation. */
    public static function score(string $needle, string $name, bool $search = false, bool $exactOnly = false): int
    {
        if ($needle === '' || $name === '') {
            return 0;
        }
        if ($needle === $name || str_replace(' ', '', $needle) === str_replace(' ', '', $name)) {
            return 100;
        }
        $words = explode(' ', $needle);
        $candidates = explode(' ', $name);
        sort($words);
        sort($candidates);
        if ($words === $candidates) {
            return 100;
        }
        if ($exactOnly) {
            return 0;
        }
        if ($search && str_contains(str_replace(' ', '', $name), str_replace(' ', '', $needle))) {
            return 95;
        }

        $matched = 0;
        foreach ($words as $word) {
            foreach ($candidates as $index => $candidate) {
                $length = strlen($word);
                $distance = $length >= 8 ? 2 : 1;
                if ($candidate === $word || ($search && str_starts_with($candidate, $word))
                    || ($length >= 4 && abs($length - strlen($candidate)) <= $distance
                        && levenshtein($word, $candidate) <= $distance)) {
                    $matched++;
                    unset($candidates[$index]);
                    break;
                }
            }
        }
        if ($matched === count($words) && ($search || ! $candidates)) {
            return 85;
        }
        if ($search || $matched === 0 || strlen($needle) < 4) {
            return 0;
        }

        return $matched * 2 >= max(count($words), $matched + count($candidates)) ? 60 : 0;
    }

    /** @param iterable<int|string,string> $options Already restricted by the originating selector. */
    public static function options(iterable $options, string $search, int $limit = 50): array
    {
        $needle = self::normalize(mb_substr($search, 0, 255));
        $scores = $labels = [];
        foreach ($options as $id => $label) {
            $score = $needle === '' ? 1 : self::score($needle, self::normalize($label), true);
            if ($score) {
                $scores[$id] = $score;
                $labels[$id] = $label;
                if (count($scores) >= 2 * $limit) {
                    arsort($scores);
                    $scores = array_slice($scores, 0, $limit, true);
                    $labels = array_intersect_key($labels, $scores);
                }
            }
        }
        arsort($scores);

        $results = [];
        foreach (array_slice($scores, 0, $limit, true) as $id => $score) {
            $results[$id] = $labels[$id];
        }

        return $results;
    }
}
