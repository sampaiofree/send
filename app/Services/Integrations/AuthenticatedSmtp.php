<?php

namespace App\Services\Integrations;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\RawMessage;
use Throwable;

final class AuthenticatedSmtp extends EsmtpTransport
{
    private bool $authenticated = false;

    public static function forConnection(#[\SensitiveParameter] array $settings, string $ip): self
    {
        $transport = new self(str_contains($ip, ':') ? "[$ip]" : $ip, $settings['port'], $settings['encryption'] === 'tls');
        $transport->getStream()->setTimeout(5)->setStreamOptions(['ssl' => [
            'peer_name' => $settings['host'], 'verify_peer' => true, 'verify_peer_name' => true,
            'SNI_enabled' => true, 'allow_self_signed' => false,
            'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT,
        ]]);
        $transport->setRequireTls(true)->setUsername($settings['username'])->setPassword($settings['password']);

        return $transport;
    }

    public static function deliver(#[\SensitiveParameter] array $data): string
    {
        $settings = $data['settings'];
        $transport = self::forConnection($settings, $data['ip']);
        try {
            $envelope = new Envelope(new Address($settings['from_address']), [new Address($data['recipient'])]);
            $sent = $transport->send(new RawMessage($data['message']), $envelope);

            return $sent ? 'success' : 'connection_failed';
        } catch (Throwable $error) {
            return match (true) {
                preg_match('/timed? out/i', $error->getMessage()) === 1 => 'timeout',
                preg_match('/TLS|SSL|certificate/i', $error->getMessage()) === 1 => 'tls_failed',
                in_array($error->getCode(), [504, 530, 534, 535], true) => 'auth_failed',
                ($data['commercial'] ?? false) && $error->getCode() >= 500 && $error->getCode() <= 599 => 'rejected',
                default => 'connection_failed',
            };
        }
    }

    // Symfony otherwise permits unauthenticated mail if AUTH is absent.
    public function executeCommand(#[\SensitiveParameter] string $command, array $codes): string
    {
        if (str_starts_with($command, 'MAIL FROM:') && ! $this->authenticated) {
            throw new TransportException('AUTH required', 535);
        }
        $response = parent::executeCommand($command, $codes);
        if ($codes === [235]) {
            $this->authenticated = true;
        }

        return $response;
    }
}
