<?php

namespace App\Actions\Numbering;

use App\Enums\DocumentType;
use App\Models\DocumentSequence;
use App\Models\ServiceCase;
use App\Models\User;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Numbering\NumberingDefaults;
use Illuminate\Support\Facades\Gate;

final readonly class ImportNumberingDefaults
{
    public function __construct(
        private AuthorizationTransaction $transaction,
        private ConfigureServiceCaseNumbering $cases,
        private ConfigureDocumentNumbering $documents,
    ) {}

    public function execute(User $actor): int
    {
        return $this->transaction->run(function () use ($actor) {
            Gate::forUser($actor)->authorize('viewAny', DocumentSequence::class);
            $count = 0;
            if ($this->cases->pending()) {
                $this->cases->execute($actor, NumberingDefaults::SERVICE_CASE);
                $count++;
            }

            $types = ServiceCase::enabled() ? [DocumentType::Certificate, DocumentType::Report] : DocumentType::cases();
            foreach ($types as $type) {
                // Even inactive, paused or unreconciled sequences must be preserved.
                if (! DocumentSequence::query()->where('document_type', $type)->exists()) {
                    $this->documents->execute($actor, $type, ['default' => NumberingDefaults::format($type)]);
                    $count++;
                }
            }

            return $count;
        });
    }
}
