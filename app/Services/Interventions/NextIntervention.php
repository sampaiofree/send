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

    public function validate(ServiceExecutionItem $item, mixed $input): array
    {
        return $this->validateForDate($item->asset_id && $item->status === ExecutionItemStatus::Performed ? $item->performed_on : null, $input);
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
            $suggested = match ($data['recurrence_unit']) {
                'days' => $performed->addDays($data['recurrence_value']),
                'months' => $performed->addMonthsNoOverflow($data['recurrence_value']),
                'years' => $performed->addYearsNoOverflow($data['recurrence_value']),
            };
            if ($date && $suggested->toDateString() !== $date && blank($data['notes'] ?? null)) {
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
