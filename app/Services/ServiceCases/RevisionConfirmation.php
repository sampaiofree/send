<?php

namespace App\Services\ServiceCases;

use App\Models\ServiceCase;
use RuntimeException;

/** Acknowledgement is valid only for this case, reference revisions and normalized edit. */
final class RevisionConfirmation extends RuntimeException
{
    public function __construct(
        public readonly string $signature,
        public readonly array $changes,
        public readonly bool $proposal,
        public readonly bool $order,
    ) {
        parent::__construct('Confirme o impacto da alteração antes de salvar.');
    }

    public static function check(ServiceCase $case, array $changes, bool $proposal, bool $order, array $references, array $input, ?string $confirmed): void
    {
        $signature = hash('sha256', json_encode([$case->tenant_id, $case->id, $case->version, $references, $proposal, $order, $input], JSON_THROW_ON_ERROR));
        if ($signature !== $confirmed) {
            throw new self($signature, $changes, $proposal, $order);
        }
    }
}
