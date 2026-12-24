<?php

namespace App\Services\Integrations;

abstract class ChaitWebhook
{
    protected static function payload(
        string $eventId,
        #[\SensitiveParameter] string $phone,
        #[\SensitiveParameter] string $name,
        #[\SensitiveParameter] string $body,
    ): array {
        return ['event_id' => $eventId, 'whatsapp' => $phone, 'nome' => $name, 'mensagem' => $body];
    }

    protected function request(#[\SensitiveParameter] string $url, string $ip, #[\SensitiveParameter] array $payload, float $deadline): array
    {
        $host = parse_url($url, PHP_URL_HOST);
        $address = str_contains($ip, ':') ? "[$ip]" : $ip;
        $timeout = min(5000, (int) (($deadline - hrtime(true) / 1e9) * 1000));
        if ($timeout <= 0) {
            return [0, CURLE_OPERATION_TIMEDOUT, ''];
        }
        $body = '';
        [$status, $errno] = $this->post([
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_RESOLVE => ["{$host}:443:{$address}"],
            CURLOPT_PROXY => '',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT_MS => min(3000, $timeout),
            CURLOPT_TIMEOUT_MS => $timeout,
            CURLOPT_WRITEFUNCTION => static function ($handle, #[\SensitiveParameter] string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > 16384) {
                    return 0;
                }
                $body .= $chunk;

                return strlen($chunk);
            },
        ]);

        return [$status, $errno, $body];
    }

    protected function post(#[\SensitiveParameter] array $options): array
    {
        $handle = curl_init();
        if (! curl_setopt_array($handle, $options)) {
            return [0, CURLE_FAILED_INIT];
        }
        curl_exec($handle);

        return [curl_getinfo($handle, CURLINFO_RESPONSE_CODE), curl_errno($handle)];
    }
}
