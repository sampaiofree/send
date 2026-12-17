<?php

namespace App\Services\Documents;

use InvalidArgumentException;

final readonly class DemoDocument
{
    public string $verificationUrl;

    public function __construct(public int $variant)
    {
        throw_unless(in_array($variant, [1, 2], true), InvalidArgumentException::class);
        $this->verificationUrl = app(QrCode::class)->url(config('documents.demo_tokens')[$variant - 1]);
    }

    public function rows(): int
    {
        return $this->variant === 1 ? 6 : 75;
    }

    public function fingerprint(): string
    {
        return hash('sha256', json_encode(['pdf.demo-v1', $this->variant, $this->verificationUrl], JSON_THROW_ON_ERROR));
    }
}
