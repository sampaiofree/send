<?php

namespace App\Services\Integrations;

use RuntimeException;
use Symfony\Component\Mime\Email;

class SmtpDelivery
{
    public function __construct(private PublicDestination $dns, private ProbeProcess $process) {}

    public function send(#[\SensitiveParameter] array $settings, #[\SensitiveParameter] Email $message): void
    {
        $deadline = hrtime(true) / 1e9 + 12;
        $ip = $this->dns->resolve($settings['host'], $deadline);
        if (! $ip) {
            throw new RuntimeException('Destino SMTP indisponível.');
        }

        $payload = ['settings' => $settings, 'ip' => $ip, 'recipient' => $message->getTo()[0]->getAddress(),
            'message' => $message->toString(), 'commercial' => true];
        try {
            $result = $this->process->run('smtp', $payload, $deadline);
        } catch (\Throwable) {
            $result = 'unknown';
        }

        // A disconnect after DATA can leave a valid delivery without a receipt.
        if (in_array($result, ['tls_failed', 'auth_failed', 'rejected'], true)) {
            throw new RuntimeException('O servidor recusou a transmissão SMTP.');
        }
        if ($result !== 'success') {
            throw new UnconfirmedSmtpDelivery('O servidor SMTP não confirmou o envio.');
        }
    }
}
