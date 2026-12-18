<?php

namespace App\Services\Numbering;

use App\Enums\DocumentNumberSource;
use App\Enums\DocumentNumberState;
use App\Enums\DocumentType;
use App\Models\DocumentNumber;
use App\Models\DocumentSequence;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class DocumentNumberAllocator
{
    public function __construct(
        private AuthorizationTransaction $transaction,
        private SequenceCounters $counters,
        private NumberConflicts $conflicts,
        private TenantContext $context,
        private ActivityRecorder $audit,
    ) {}

    public function reserve(User $actor, DocumentSequence $record, string $requestKey): DocumentNumber
    {
        return $this->transaction->run(function () use ($actor, $record, $requestKey) {
            $sequence = $this->authorizedSequence($actor, $record);
            $this->validateKey($requestKey);
            $existing = $this->existing($sequence, $requestKey, DocumentNumberSource::Generated);
            if ($existing !== null) {
                return $existing;
            }
            if (! $sequence->active) {
                throw ValidationException::withMessages(['sequence' => 'A série está inativa.']);
            }

            $timezone = $this->counters->timezone(lock: true);
            $year = $this->counters->year($timezone);
            $counter = $this->counters->lock($sequence, $year);
            $next = $this->counters->nextAfter($sequence, $counter->last_allocated);
            $display = NumberFormat::display($sequence, $next, $year);
            $this->conflicts->ensureAvailable($sequence, $display);
            $number = $this->persist($actor, $sequence, $year, $next, $display, DocumentNumberSource::Generated, $requestKey, $timezone);
            $counter->last_allocated = $next;
            $counter->save();

            return $number;
        });
    }

    // Historical year and exact displayed identification come from the import
    // source. No document is created and no legacy identifier is reformatted.
    public function import(User $actor, DocumentSequence $record, string $requestKey, string $displayNumber, int $calendarYear): DocumentNumber
    {
        return $this->transaction->run(function () use ($actor, $record, $requestKey, $displayNumber, $calendarYear) {
            $sequence = $this->authorizedSequence($actor, $record);
            $this->validateKey($requestKey);
            Validator::make(['display_number' => $displayNumber, 'calendar_year' => $calendarYear], [
                'display_number' => ['required', 'string', 'max:160', 'not_regex:/[\p{C}<>]/u'],
                'calendar_year' => ['required', 'integer', 'between:1,9999'],
            ])->validate();
            if (! mb_check_encoding($displayNumber, 'UTF-8') || mb_strlen(NumberFormat::normalize($displayNumber)) > 160 || NumberFormat::normalize($displayNumber) === '') {
                throw ValidationException::withMessages(['display_number' => 'Identificação externa inválida.']);
            }
            $existing = $this->existing($sequence, $requestKey, DocumentNumberSource::Imported);
            if ($existing !== null) {
                if ($existing->display_number !== $displayNumber || $existing->format_snapshot['calendar_year'] !== $calendarYear) {
                    throw ValidationException::withMessages(['request_key' => 'A solicitação já está vinculada a outro número externo.']);
                }

                return $existing;
            }
            $this->conflicts->ensureAvailable($sequence, $displayNumber, 'display_number');
            $value = NumberFormat::counterFor($sequence, $displayNumber, $calendarYear);
            $period = NumberFormat::period($sequence, $calendarYear);
            $previousCounter = null;
            if ($value !== null) {
                $counter = $this->counters->lock($sequence, $calendarYear);
                if ($sequence->numbers()->where('period_key', $period)->where('counter_value', $value)->lockForUpdate()->first()) {
                    throw ValidationException::withMessages(['display_number' => 'O contador informado já foi reservado neste período.']);
                }
                if ($value > $counter->last_allocated) {
                    $previousCounter = $counter->last_allocated;
                    $counter->last_allocated = $value;
                    $counter->save();
                }
            }

            $number = $this->persist($actor, $sequence, $calendarYear, $value, $displayNumber, DocumentNumberSource::Imported, $requestKey, $this->counters->timezone(lock: true));
            if ($previousCounter !== null) {
                $this->audit->current($actor, 'document_sequence.legacy_counter_advanced', 'document_sequence', $sequence->id,
                    ['period_key' => $period, 'last_allocated' => $previousCounter],
                    ['period_key' => $period, 'last_allocated' => $value],
                    ['document_number_id' => $number->id]);
            }

            return $number;
        });
    }

    public function assign(User $actor, DocumentNumber $record, DocumentType $expectedType): DocumentNumber
    {
        return $this->transition($actor, $record, DocumentNumberState::Assigned, $expectedType);
    }

    public function abandon(User $actor, DocumentNumber $record, string $reason): DocumentNumber
    {
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:1000', 'not_regex:/[<>]/']])->validate();

        return $this->transition($actor, $record, DocumentNumberState::Abandoned, null, $reason);
    }

    private function transition(User $actor, DocumentNumber $record, DocumentNumberState $state, ?DocumentType $expectedType, ?string $reason = null): DocumentNumber
    {
        return $this->transaction->run(function () use ($actor, $record, $state, $expectedType, $reason) {
            $number = DocumentNumber::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('update', $number->sequence);
            if ($expectedType !== null && $number->document_type !== $expectedType) {
                throw ValidationException::withMessages(['document_type' => 'O número pertence a outro tipo documental.']);
            }
            if ($number->state === $state) {
                return $number;
            }
            if ($number->state !== DocumentNumberState::Reserved) {
                throw ValidationException::withMessages(['state' => 'A reserva já foi atribuída ou abandonada.']);
            }
            $number->state = $state;
            $number->save();
            $this->audit->current($actor, 'document_number.'.$state->value, 'document_number', $number->id,
                ['state' => 'reserved'], ['state' => $state->value], $reason === null ? [] : ['reason' => $reason]);

            return $number;
        });
    }

    private function authorizedSequence(User $actor, DocumentSequence $record): DocumentSequence
    {
        $sequence = DocumentSequence::query()->lockForUpdate()->findOrFail($record->id);
        Gate::forUser($actor)->authorize('update', $sequence);

        return $sequence;
    }

    private function validateKey(string $key): void
    {
        Validator::make(['request_key' => $key], ['request_key' => ['required', 'string', 'max:128', 'regex:/^[a-zA-Z0-9_.:-]+$/D']])->validate();
    }

    private function existing(DocumentSequence $sequence, string $key, DocumentNumberSource $source): ?DocumentNumber
    {
        $existing = DocumentNumber::query()->where('request_key', $key)->lockForUpdate()->first();
        if ($existing !== null && ($existing->sequence_id !== $sequence->id || $existing->source !== $source)) {
            throw ValidationException::withMessages(['request_key' => 'A solicitação já está vinculada a outra série ou origem.']);
        }

        return $existing;
    }

    private function persist(User $actor, DocumentSequence $sequence, int $year, ?int $counter, string $display, DocumentNumberSource $source, string $requestKey, string $timezone): DocumentNumber
    {
        $number = $sequence->numbers()->create([
            'document_type' => $sequence->document_type,
            'period_key' => NumberFormat::period($sequence, $year),
            'counter_value' => $counter,
            'display_number' => $display,
            'normalized_number' => NumberFormat::normalize($display),
            'format_snapshot' => NumberFormat::snapshot($sequence, $year, $timezone),
            'source' => $source,
            'reserved_by_membership_id' => $this->context->membership()->id,
            'reserved_at' => now('UTC'),
            'state' => DocumentNumberState::Reserved,
            'request_key' => $requestKey,
        ]);
        $this->audit->current($actor, $source === DocumentNumberSource::Generated ? 'document_number.reserved' : 'document_number.imported',
            'document_number', $number->id, after: $number->attributesToArray());

        return $number;
    }
}
