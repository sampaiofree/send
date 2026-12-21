<?php

namespace App\Services\Numbering;

use App\Models\DocumentNumber;
use App\Models\DocumentSequence;
use App\Models\ServiceCase;
use Illuminate\Validation\ValidationException;

final readonly class NumberConflicts
{
    public function __construct(private SequenceCounters $counters) {}

    public function ensureAvailable(DocumentSequence $sequence, string $number, string $field = 'next_counter'): void
    {
        if (in_array($sequence->document_type->value, ['proposal', 'work_order'], true) && ServiceCase::enabled() &&
            ServiceCase::query()->where('normalized_number', NumberFormat::normalize($number))->exists()) {
            throw ValidationException::withMessages([$field => 'Identificação já reservada a um atendimento.']);
        }
        if (DocumentNumber::query()->where('document_type', $sequence->document_type->value)
            ->where('normalized_number', NumberFormat::normalize($number))->lockForUpdate()->first()) {
            throw ValidationException::withMessages([$field => 'O número já está registrado neste tipo documental. Revise o formato ou avance o contador.']);
        }
    }

    public function validateConfiguration(DocumentSequence $sequence, int $year, int $next, string $field = 'prefix'): void
    {
        if (! $sequence->active) {
            return;
        }
        $number = NumberFormat::display($sequence, $next, $year);
        $this->ensureAvailable($sequence, $number, $field);

        [$prefix, $suffix] = NumberFormat::normalizedAffixes($sequence, $year);
        $escape = fn (string $value) => strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']);
        $pattern = $escape($prefix).'%'.$escape($suffix);
        // Detect historical numbers colliding later in the currently configured period.
        $history = DocumentNumber::query()->where('document_type', $sequence->document_type->value)
            ->whereRaw("normalized_number LIKE ? ESCAPE '!'", [$pattern])->select('normalized_number')->lockForUpdate()->cursor();
        foreach ($history as $record) {
            $value = NumberFormat::counterFor($sequence, $record->normalized_number, $year);
            if ($value !== null && $value >= $next) {
                throw ValidationException::withMessages([$field => 'O formato alcança números já registrados. Altere o formato ou avance o contador.']);
            }
        }

        $others = DocumentSequence::query()->where('document_type', $sequence->document_type->value)->where('active', true)
            ->when($sequence->exists, fn ($query) => $query->whereKeyNot($sequence->id))->lockForUpdate()->get();
        foreach ($others as $other) {
            try {
                $otherNext = $this->counters->next($other, $year, lock: true);
            } catch (ValidationException) {
                continue;
            }
            $otherNumber = NumberFormat::display($other, $otherNext, $year);
            $otherAffixes = NumberFormat::normalizedAffixes($other, $year);
            $hereInOther = NumberFormat::counterFor($other, $number, $year);
            $otherInHere = NumberFormat::counterFor($sequence, $otherNumber, $year);
            if ([$prefix, $suffix] === $otherAffixes
                || ($hereInOther !== null && $hereInOther >= $otherNext)
                || ($otherInHere !== null && $otherInHere >= $next)) {
                throw ValidationException::withMessages([$field => 'O formato entra em conflito com outra sequência de numeração ativa.']);
            }
        }
    }
}
