<?php

namespace App\Services\Integrations;

use Symfony\Component\HttpFoundation\IpUtils;

final class PublicDestination
{
    public function __construct(private ProbeProcess $process) {}

    public function resolve(string $host, float $deadline): ?string
    {
        $addresses = json_decode($this->process->run('dns', compact('host'), $deadline), true);
        if (! is_array($addresses) || ! array_is_list($addresses)) {
            return null;
        }

        foreach ($addresses as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)
                || IpUtils::checkIp($ip, IpUtils::PRIVATE_SUBNETS)
                || (str_contains($ip, ':') && (! IpUtils::checkIp($ip, '2000::/3') || IpUtils::checkIp($ip, '3fff::/20')))) {
                return null;
            }
        }

        return $addresses[0] ?? null;
    }
}
