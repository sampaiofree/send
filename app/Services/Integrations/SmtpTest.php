<?php

namespace App\Services\Integrations;

use App\Enums\IntegrationError;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

class SmtpTest
{
    public function __construct(private ProbeProcess $process) {}

    public function send(#[\SensitiveParameter] array $settings, string $ip, string $recipient, string $company, float $deadline): ?IntegrationError
    {
        $message = (new Email)
            ->from(new Address($settings['from_address'], $settings['from_name']))
            ->to(new Address($recipient))
            ->subject('Teste de e-mail do SEND')
            ->text("Este é um teste manual da configuração de e-mail da empresa {$company} no SEND.");
        $result = $this->process->run('smtp', [
            'settings' => $settings, 'ip' => $ip, 'recipient' => $recipient, 'message' => $message->toString(),
        ], $deadline);

        return $result === 'success' ? null : (IntegrationError::tryFrom($result) ?? IntegrationError::Connection);
    }
}
