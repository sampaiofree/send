<?php

namespace App\Services\Integrations;

use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

final class IntegrationTestLimit
{
    // Serialized by the channel lock. A sliding window also covers minute boundaries.
    public static function countAttempt(string $key): void
    {
        $now = now()->getTimestampMs();
        $recent = array_values(array_filter(Cache::get($key, []), fn ($time) => $time > $now - 60000));
        if (count($recent) >= 3) {
            $seconds = (int) ceil(($recent[0] + 60000 - $now) / 1000);
            throw ValidationException::withMessages(['test' => "Limite de testes atingido. Tente novamente em {$seconds} s."]);
        }
        $recent[] = $now;
        if (! Cache::put($key, $recent, 61)) {
            throw ValidationException::withMessages(['test' => 'Teste indisponível. Aguarde e tente novamente.']);
        }
    }
}
