<?php

namespace App\Services\Integrations;

use App\Enums\DeliveryStatus as Status;

class CommercialChait extends ChaitWebhook
{
    public function send(#[\SensitiveParameter] string $url, string $ip, string $event, #[\SensitiveParameter] array $message, float $deadline): array
    {
        $payload = self::payload($event, $message['address'], $message['name'], $message['body']);
        [$http,$errno,$body] = $this->request($url, $ip, $payload, $deadline);
        $result = json_decode($body, true);
        if ($errno) {
            return [Status::Unknown, 'network'];
        }
        if ($http === 409) {
            return [Status::Attention, 'conflict'];
        }
        if (in_array($http, [400, 401, 403, 404, 410, 422, 429], true)) {
            return [Status::Failed, 'rejected'];
        }
        if ($http !== 200 || ! is_array($result)) {
            return [Status::Unknown, 'network'];
        }
        $receipt = [];
        foreach (['receipt_id', 'original_receipt_id'] as $field) {
            $value = $result[$field] ?? null;
            if ((is_string($value) || is_int($value)) && preg_match('/\A[a-zA-Z0-9_-]{1,128}\z/', (string) $value)) {
                $receipt[$field] = $value;
            }
        }
        $status = $result['status'] ?? null;

        return match (true) {
            ($result['duplicate'] ?? false) === true => [Status::Attention, 'duplicate', $receipt],
            $status === 'received' => [Status::Attention, 'test_mode', $receipt],
            $status === 'ignored' => [Status::Attention, 'ignored', $receipt],
            ! empty($result['warnings']) || ! empty($result['warning']) || ! empty($result['mapping_warnings']) => [Status::Attention, 'mapping', $receipt],
            in_array($status, ['processing', 'conflict', 'in_progress', 'pending'], true) => [Status::Attention, 'conflict', $receipt],
            $status === 'processed' && empty($result['error']) => [Status::Processed, null, $receipt],
            default => [Status::Unknown, 'network', $receipt],
        };
    }
}
