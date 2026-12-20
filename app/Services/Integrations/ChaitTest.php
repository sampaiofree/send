<?php

namespace App\Services\Integrations;

use App\Enums\IntegrationError;

class ChaitTest extends ChaitWebhook
{
    public const SAMPLE = [
        'event' => 'integration.test',
        'event_id' => 'send-test-jqptwazbmdfc',
        'whatsapp' => 'telefone-ficticio',
        'name' => 'Contato de teste',
        'email' => 'teste@example.com',
    ];

    public function send(#[\SensitiveParameter] string $url, string $ip, float $deadline): ?IntegrationError
    {
        $payload = self::SAMPLE;
        $payload['event_id'] = 'send-test-';
        for ($i = 0; $i < 12; $i++) {
            $payload['event_id'] .= chr(random_int(97, 122));
        }

        [$status,$errno,$body] = $this->request($url, $ip, $payload, $deadline);
        if ($errno !== 0) {
            return $errno === CURLE_OPERATION_TIMEDOUT ? IntegrationError::Timeout : IntegrationError::Connection;
        }
        $json = json_decode($body);

        return match (true) {
            $status === 200 && is_object($json) && ($json->status ?? null) === 'received' => null,
            in_array($status, [401, 403, 404], true) => IntegrationError::Webhook,
            $status === 429 => IntegrationError::Limit,
            ($status >= 300 && $status < 400) || json_last_error() !== JSON_ERROR_NONE => IntegrationError::Connection,
            default => IntegrationError::Unexpected,
        };
    }
}
