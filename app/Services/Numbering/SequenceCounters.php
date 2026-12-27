<?php

namespace App\Services\Numbering;

use App\Enums\DocumentType;
use App\Models\DocumentSequence;
use App\Models\DocumentSequenceCounter;
use App\Models\Tenant;
use App\Services\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;

final readonly class SequenceCounters
{
    public function __construct(private TenantContext $context) {}

    public function timezone(bool $lock = false): string
    {
        return $lock
            ? Tenant::query()->whereKey($this->context->tenantId())->lockForUpdate()->firstOrFail()->timezone
            : $this->context->tenant()->timezone;
    }

    public function year(?string $timezone = null): int
    {
        return (int) now($timezone ?? $this->timezone())->format('Y');
    }

    public function next(DocumentSequence $sequence, int $year, bool $lock = false): int
    {
        $last = $sequence->exists
            ? $sequence->counters()->where('period_key', NumberFormat::period($sequence, $year))->when($lock, fn ($query) => $query->lockForUpdate())->first()?->last_allocated ?? 0
            : 0;

        return $this->nextAfter($sequence, $last);
    }

    public function nextAfter(DocumentSequence $sequence, int $last): int
    {
        if ($last === PHP_INT_MAX) {
            throw ValidationException::withMessages(['next_counter' => 'O contador atingiu o limite numérico. Solicite a revisão da numeração.']);
        }

        return max($sequence->initial_counter, $last + 1);
    }

    public function lockExisting(DocumentSequence $sequence, int $year): ?DocumentSequenceCounter
    {
        return $sequence->counters()->where('period_key', NumberFormat::period($sequence, $year))->lockForUpdate()->first();
    }

    // The caller holds the tenant and sequence locks before initializing a period.
    public function lock(DocumentSequence $sequence, int $year): DocumentSequenceCounter
    {
        return $this->lockExisting($sequence, $year) ?? $sequence->counters()->create([
            'period_key' => NumberFormat::period($sequence, $year),
            'archive_limit' => $sequence->document_type === DocumentType::Certificate ? $sequence->initial_counter - 1 : null,
            'last_allocated' => $sequence->initial_counter - 1,
        ]);
    }
}
