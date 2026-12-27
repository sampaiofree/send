<?php

namespace App\Actions\Numbering;

use App\Enums\DocumentType;
use App\Enums\DocumentYearFormat;
use App\Models\DocumentSequence;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Numbering\NumberConflicts;
use App\Services\Numbering\NumberFormat;
use App\Services\Numbering\SequenceCounters;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class SaveDocumentSequence
{
    public function __construct(private AuthorizationTransaction $transaction, private SequenceCounters $counters, private NumberConflicts $conflicts, private ActivityRecorder $audit) {}

    public function execute(User $actor, ?DocumentSequence $record, array $data): DocumentSequence
    {
        return $this->transaction->run(function () use ($actor, $record, $data) {
            $sequence = $record === null ? new DocumentSequence : DocumentSequence::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize($record === null ? 'create' : 'update', $record === null ? DocumentSequence::class : $sequence);
            $before = $record === null ? [] : $sequence->attributesToArray();
            $data['series_key'] ??= $sequence->series_key ?? (string) Str::uuid();
            $validated = self::validateFormat($data);
            if ($record !== null && ($validated['document_type'] !== $sequence->document_type->value || $validated['series_key'] !== $sequence->series_key)) {
                throw ValidationException::withMessages(['series_key' => 'O tipo e a identificação da sequência são permanentes.']);
            }
            if ($record !== null && (int) $validated['initial_counter'] !== $sequence->initial_counter) {
                throw ValidationException::withMessages(['initial_counter' => 'Use a ação Ajustar contador para confirmar a alteração.']);
            }
            if (DocumentSequence::query()->where('document_type', $validated['document_type'])->where('series_key', $validated['series_key'])
                ->when($sequence->exists, fn ($query) => $query->whereKeyNot($sequence->id))->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['series_key' => 'Já existe uma sequência com esta identificação para o tipo de documento.']);
            }
            $sequence->fill($validated);
            if ($sequence->exists && $sequence->isDirty('reset_annually') && ($sequence->counters()->exists() || $sequence->numbers()->exists())) {
                throw ValidationException::withMessages(['reset_annually' => 'O reinício anual não pode mudar após o primeiro uso do contador ou da numeração.']);
            }
            $year = $this->counters->year($this->counters->timezone(lock: true));
            if ($sequence->active) {
                $this->conflicts->validateConfiguration($sequence, $year, $this->counters->next($sequence, $year, lock: true));
            }
            $sequence->save();
            if ($record === null || $sequence->wasChanged()) {
                $this->audit->current($actor, $record === null ? 'document_sequence.created' : 'document_sequence.updated', 'document_sequence', $sequence->id, $before, $sequence->attributesToArray());
            }

            return $sequence;
        });
    }

    public function changeStatus(User $actor, DocumentSequence $record, bool $active): DocumentSequence
    {
        return $this->transaction->run(function () use ($actor, $record, $active) {
            $sequence = DocumentSequence::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('update', $sequence);

            return $this->execute($actor, $sequence, array_replace($sequence->attributesToArray(), ['active' => $active]));
        });
    }

    public function adjustCounter(User $actor, DocumentSequence $record, array $data): DocumentSequence
    {
        return $this->transaction->run(function () use ($actor, $record, $data) {
            $sequence = DocumentSequence::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('update', $sequence);
            $validated = Validator::make($data, [
                'initial_counter' => ['required', 'integer', 'min:1', 'max:4294967295'],
                'next_counter' => ['required', 'integer', 'min:1'],
                'reason' => ['required', 'string', 'max:1000', 'not_regex:/[<>]/'],
                'archive_limit' => ['nullable', 'integer', 'min:0'],
                'expected_period' => ['sometimes', 'required', 'integer', 'between:0,9999'],
            ])->validate();
            $year = $this->counters->year($this->counters->timezone(lock: true));
            if (isset($validated['expected_period']) && (int) $validated['expected_period'] !== NumberFormat::period($sequence, $year)) {
                throw ValidationException::withMessages(['next_counter' => 'O período mudou. Reabra a confirmação para ajustar o contador atual.']);
            }
            $period = NumberFormat::period($sequence, $year);
            $counter = $this->counters->lockExisting($sequence, $year);
            $previousNext = $this->counters->nextAfter($sequence, $counter?->last_allocated ?? 0);
            $next = (int) $validated['next_counter'];
            $initial = (int) $validated['initial_counter'];
            $minimum = $counter === null ? $initial : max($previousNext, $initial);
            if ($next < $minimum) {
                throw ValidationException::withMessages(['next_counter' => 'O próximo contador não pode retroceder nem ser menor que o contador inicial.']);
            }
            $before = ['initial_counter' => $sequence->initial_counter, 'next_counter' => $previousNext, 'period_key' => $period];
            if ($sequence->document_type === DocumentType::Certificate) {
                $prior = $counter?->archive_limit ?? $sequence->initial_counter - 1;
                $numbers = $sequence->numbers()->where('period_key', $period);
                $first = (clone $numbers)->where('source', 'generated')->min('counter_value');
                $cutover = $first === null && $counter?->archive_limit === null
                    && ! (clone $numbers)->where('format_snapshot->origin', 'archive')->exists();
                $limit = (int) ($validated['archive_limit'] ?? ($cutover ? $next - 1 : $prior));
                if ($limit >= min($next, $first ?? $next) || $numbers->where('format_snapshot->origin', 'archive')->where('counter_value', '>', $limit)->exists()) {
                    throw ValidationException::withMessages(['archive_limit' => 'O limite deve incluir o acervo e ficar abaixo da primeira reserva interna e do próximo número.']);
                }
                $before['archive_limit'] = $prior;
            }
            $sequence->initial_counter = $initial;
            $this->conflicts->validateConfiguration($sequence, $year, $next, 'next_counter');
            $sequence->save();
            if ($counter !== null || $next > $initial || (isset($limit) && $limit !== $initial - 1)) {
                $counter ??= $this->counters->lock($sequence, $year);
                $counter->last_allocated = $next - 1;
                $counter->save();
            }
            $after = ['initial_counter' => $sequence->initial_counter, 'next_counter' => $next, 'period_key' => $period];
            if (isset($limit)) {
                $after['archive_limit'] = $limit;
                if ($counter && $counter->archive_limit !== $limit) {
                    DB::table('document_sequence_counters')->where('tenant_id', $sequence->tenant_id)->where('sequence_id', $sequence->id)
                        ->where('period_key', $period)->update(['archive_limit' => $limit]);
                }
            }
            if ($before !== $after) {
                $this->audit->current($actor, 'document_sequence.counter_adjusted', 'document_sequence', $sequence->id, $before, $after, ['reason' => $validated['reason']]);
            }

            return $sequence;
        });
    }

    public static function validateFormat(array $data): array
    {
        foreach (['document_type', 'year_format'] as $field) {
            if (($data[$field] ?? null) instanceof \BackedEnum) {
                $data[$field] = $data[$field]->value;
            }
        }
        foreach (['prefix', 'suffix'] as $field) {
            if (($data[$field] ?? null) === '') {
                $data[$field] = null;
            }
        }
        $validated = Validator::make($data, [
            'document_type' => ['required', Rule::enum(DocumentType::class)],
            'series_key' => ['required', 'string', 'max:80', 'regex:/^[a-zA-Z0-9_-]+$/D'],
            'prefix' => ['nullable', 'string', 'max:40', 'regex:/^[^\p{C}<>]+$/uD'],
            'suffix' => ['nullable', 'string', 'max:40', 'regex:/^[^\p{C}<>]+$/uD'],
            'year_format' => ['required', Rule::enum(DocumentYearFormat::class)],
            'reset_annually' => ['required', 'boolean'],
            'padding' => ['required', 'integer', 'between:1,19'],
            'initial_counter' => ['required', 'integer', 'between:1,4294967295'],
            'active' => ['required', 'boolean'],
        ])->validate();
        if ($validated['reset_annually'] && $validated['year_format'] === 'none') {
            throw ValidationException::withMessages(['year_format' => 'O reinício anual exige que o ano faça parte do número.']);
        }

        $validated += ['prefix' => null, 'suffix' => null];
        $example = new DocumentSequence($validated);
        if (mb_strlen(NumberFormat::normalize(NumberFormat::display($example, PHP_INT_MAX, 9999))) > 160) {
            throw ValidationException::withMessages(['prefix' => 'O prefixo e o sufixo excedem o limite da identificação normalizada.']);
        }

        return $validated;
    }
}
