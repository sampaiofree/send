<?php

namespace App\Services\Integrations;

use App\Enums\IntegrationError;

class ChaitTest extends ChaitWebhook
{
    public static function sample(string $eventId = 'send-test-jqptwazbmdfc'): array
    {
        return self::payload($eventId, 'telefone-ficticio', 'Contato de teste', 'Olá! Esta é uma mensagem de teste do SEND.');
    }

    public function send(#[\SensitiveParameter] string $url, string $ip, float $deadline): ?IntegrationError
    {
        $eventId = 'send-test-';
        for ($i = 0; $i < 12; $i++) {
            $eventId .= chr(random_int(97, 122));
        }

        [$status,$errno,$body] = $this->request($url, $ip, self::sample($eventId), $deadline);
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
