<?php

namespace App\Services\Interventions;

use App\Enums\ExecutionItemStatus;
use App\Models\ServiceExecutionItem;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class NextIntervention
{
    public const SOURCES = [
        'customer' => 'Cliente',
        'procedure' => 'Procedimento aplicável',
        'technical' => 'Definição técnica documentada',
    ];

    public const UNITS = ['days' => 'Dias', 'months' => 'Meses', 'years' => 'Anos'];

    public const FIELDS = ['next_due_date', 'source', 'recurrence_value', 'recurrence_unit', 'notes'];

    public const DATE_STATES = [
        'overdue' => 'Vencido',
        'due_today' => 'Vence hoje',
        'upcoming' => 'A vencer',
        'undefined' => 'Não definido',
        'unconfirmed' => 'Sem confirmação',
    ];

    public static function suggest(array $serviceSnapshot, ?string $performedOn): array
    {
        if (empty($serviceSnapshot['recurrence_value']) || ! $performedOn
            || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $performedOn, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return [];
        }
        $value = (int) $serviceSnapshot['recurrence_value'];
        $unit = $serviceSnapshot['recurrence_unit'];
        $date = self::dueDate(CarbonImmutable::createFromFormat('!Y-m-d', $performedOn), $value, $unit);
        if ($date === null) {
            return [];
        }

        return [
            'next_due_date' => $date, 'source' => $serviceSnapshot['recurrence_source'],
            'recurrence_value' => $value, 'recurrence_unit' => $unit,
        ];
    }

    private static function dueDate(CarbonImmutable $performed, int $value, string $unit): ?string
    {
        $date = match ($unit) {
            'days' => $performed->addDays($value),
            'months' => $performed->addMonthsNoOverflow($value),
            'years' => $performed->addYearsNoOverflow($value),
        };

        return $date->year <= 9999 ? $date->toDateString() : null;
    }

    public function forExecution(ServiceExecutionItem $item, array $input, array $previous): array
    {
        $performed = $item->asset_id && in_array($item->status, [ExecutionItemStatus::Performed, ExecutionItemStatus::InProgress], true) ? $item->performed_on : null;
        $snapshot = $item->service_snapshot;
        $suggestion = self::suggest($snapshot, $performed?->toDateString());
        $fields = self::fields($previous);
        if (array_key_exists('next_intervention', $input)) {
            // Explicit clearing must survive subsequent saves of the execution.
            $fields = $input['next_intervention'];
        } elseif ($item->wasRecentlyCreated || $item->wasChanged('status')) {
            $fields = $suggestion;
        } elseif ($item->wasChanged('performed_on') && $suggestion
            && Arr::except($fields, ['notes']) == self::suggest($snapshot, $previous['performed_on'] ?? null)) {
            $fields = $suggestion + Arr::only($fields, ['notes']);
        }

        $due = $this->validateForDate($performed, $fields);
        if ($suggestion && $due && ($due['next_due_date'] ?? null) !== $suggestion['next_due_date'] && blank($due['notes'] ?? null)) {
            throw ValidationException::withMessages(['next_intervention.notes' => 'Justifique a alteração do prazo sugerido pelo serviço.']);
        }

        return $due;
    }

    public function validateForDate(?CarbonImmutable $performed, mixed $input): array
    {
        $data = Validator::make(['next_intervention' => $input], [
            'next_intervention' => 'nullable|array:'.implode(',', self::FIELDS),
            'next_intervention.next_due_date' => 'nullable|date_format:Y-m-d',
            'next_intervention.source' => 'nullable|in:customer,procedure,technical|required_with:next_intervention.next_due_date,next_intervention.recurrence_value',
            'next_intervention.recurrence_value' => 'nullable|integer|min:1|max:9999|required_with:next_intervention.recurrence_unit',
            'next_intervention.recurrence_unit' => 'nullable|in:days,months,years|required_with:next_intervention.recurrence_value',
            'next_intervention.notes' => 'nullable|string|max:10000',
        ])->validate()['next_intervention'] ?? [];
        $data = array_filter($data, fn ($value) => filled($value));
        if ($data === []) {
            return [];
        }

        if (! $performed) {
            throw ValidationException::withMessages(['next_intervention.next_due_date' => 'A previsão de próxima intervenção pertence a um serviço executado em equipamento identificado.']);
        }

        $date = $data['next_due_date'] ?? null;
        if ($date && ($date < $performed->toDateString() || CarbonImmutable::parse($date)->year > 9999)) {
            throw ValidationException::withMessages(['next_intervention.next_due_date' => 'Informe uma data igual ou posterior à data real do serviço.']);
        }

        if (isset($data['recurrence_value'])) {
            $data['recurrence_value'] = (int) $data['recurrence_value'];
            $suggested = self::dueDate($performed, $data['recurrence_value'], $data['recurrence_unit']);
            if ($suggested === null) {
                throw ValidationException::withMessages(['next_intervention.recurrence_value' => 'A periodicidade ultrapassa o ano 9999. Informe um período menor.']);
            }
            if ($date && $suggested !== $date && blank($data['notes'] ?? null)) {
                throw ValidationException::withMessages(['next_intervention.notes' => 'Justifique a diferença entre a data informada e a periodicidade.']);
            }
        }

        $data['performed_on'] = $performed->toDateString();
        ksort($data);

        return $data;
    }

    public static function fields(?array $data): array
    {
        return Arr::only($data ?? [], self::FIELDS);
    }

    public static function dateState(?string $date, ?string $timezone = null): string
    {
        if (! $date) {
            return 'undefined';
        }
        $today = now($timezone ?? app(TenantContext::class)->tenant()->timezone)->toDateString();

        return match (true) {
            $date < $today => 'overdue',
            $date === $today => 'due_today',
            default => 'upcoming',
        };
    }
}
