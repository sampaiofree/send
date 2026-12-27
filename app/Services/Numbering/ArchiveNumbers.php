<?php

namespace App\Services\Numbering;

use App\Enums\DocumentType;
use App\Enums\DocumentYearFormat;
use App\Enums\IssuanceScope;
use App\Models\Certificate;
use App\Models\DocumentSequence;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class ArchiveNumbers
{
    public function __construct(private SequenceCounters $counters, private NumberConflicts $conflicts) {}

    public function options(string $classification, string $number, string $issueDate): array
    {
        return $this->choices($classification, $number, (int) substr($issueDate, 0, 4), false)
            ->map(fn ($entry) => ($entry[0]->prefix ?: $entry[0]->series_key).' · '.($entry[0]->issuance_scope?->label() ?? $entry[0]->series_key))->all();
    }

    private function choices(string $classification, string $number, int $year, bool $lock): Collection
    {
        $all = DocumentSequence::query()->where('document_type', DocumentType::Certificate)
            ->when($lock, fn ($query) => $query->lockForUpdate())->get()->keyBy('id')
            ->map(fn ($sequence) => [$sequence, ...$this->parse($sequence, $number, $year)]);
        $matched = $all->filter(fn ($row) => $row[2] !== null);

        return ($matched->isEmpty() ? $all : $matched)->filter(fn ($row) => $row[0]->active &&
            in_array($row[0]->issuance_scope?->value, [null, IssuanceScope::Shared->value, $classification], true));
    }

    // Match the complete configured affixes. Padding may differ on older originals.
    private function parse(DocumentSequence $sequence, string $number, int $year): array
    {
        [$prefix, $suffix] = NumberFormat::normalizedAffixes($sequence, $year);
        $digits = match ($sequence->year_format) {
            DocumentYearFormat::None => 0, DocumentYearFormat::Short => 2, DocumentYearFormat::Full => 4,
        };
        $tail = $digits ? '/([0-9]{'.$digits.'})'.preg_quote(substr($suffix, $digits + 1), '~') : preg_quote($suffix, '~');
        if (! preg_match('~^'.preg_quote($prefix, '~').'([0-9]+)'.$tail.'$~D', NumberFormat::normalize($number), $parts)) {
            return [$year, null];
        }
        if ($digits) {
            $year = $digits === 4 ? (int) $parts[2] : intdiv($year, 100) * 100 + (int) $parts[2];
        }

        return [$year, ltrim($parts[1], '0') ?: '0'];
    }

    public function resolve(User $actor, array $data): array
    {
        abort_unless(DB::transactionLevel() > 0, 403);
        Gate::forUser($actor)->authorize('importExisting', Certificate::class);
        $display = trim($data['number']);
        $choices = $this->choices($data['classification'], $display, (int) substr($data['issue_date'], 0, 4), true);
        $choice = $choices->get($data['sequence_id'] ?? ($choices->count() === 1 ? $choices->keys()->first() : null));
        if (! $choice) {
            throw ValidationException::withMessages($choices->isEmpty() ? ['number' => 'Confira a classificação e configure a série de certificados correspondente.'] : ['sequence_id' => 'Selecione a série correspondente ao original.']);
        }
        [$sequence, $year, $raw] = $choice;
        $this->conflicts->ensureAvailable($sequence, $display, 'number');
        $counter = null;
        if ($raw !== null) {
            $counter = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $period = NumberFormat::period($sequence, $year);
            $record = $this->counters->lockExisting($sequence, $year);
            $limit = $record?->archive_limit ?? $sequence->initial_counter - 1;
            if ($record && $record->archive_limit === null) {
                // Older counters may predate cutover tracking and later configuration edits.
                $first = $sequence->numbers()->where('period_key', $period)->where('source', 'generated')->min('counter_value');
                if ($first !== null) {
                    $limit = min($limit, $first - 1);
                }
            }
            $closed = $period > 0 && $period < $this->counters->year() && ! $record;
            if (! $counter || $year < 1 || $year > $this->counters->year() || (! $closed && $counter > $limit)) {
                throw ValidationException::withMessages(['number' => 'Número fora da faixa histórica. Confira a série e solicite a revisão do limite em Numeração de documentos.']);
            }
            if ($sequence->numbers()->where('period_key', $period)->where('counter_value', $counter)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['number' => 'Este contador já foi reservado na série e no período.']);
            }
        }

        return [$sequence, $year, $counter, $display];
    }
}
