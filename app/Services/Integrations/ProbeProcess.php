<?php

namespace App\Services\Integrations;

use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

class ProbeProcess
{
    // Native DNS and SMTP stream operations can block independently. Bound the
    // entire child by the same monotonic deadline, passing data only via stdin.
    public function run(string $operation, #[\SensitiveParameter] array $data, float $deadline): string
    {
        $php = (new PhpExecutableFinder)->find(false);
        $remaining = $deadline - hrtime(true) / 1e9;
        if (! $php || $remaining <= 0) {
            return 'timeout';
        }
        $process = new Process([$php, '-d', 'display_errors=0', '-d', 'log_errors=0',
            __DIR__.'/probe.php', $operation], base_path(), input: json_encode($data, JSON_THROW_ON_ERROR), timeout: $remaining);
        $process->run();

        return $process->isSuccessful() ? $process->getOutput() : 'connection_failed';
    }
}
