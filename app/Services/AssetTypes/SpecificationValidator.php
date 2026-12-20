<?php

namespace App\Services\AssetTypes;

use App\Enums\SpecificationType;
use App\Models\AssetTypeVersion;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SpecificationValidator
{
    public function schema(array $fields, array $currentFields = [], array $requestAttributes = []): array
    {
        $fields = array_values($fields);
        Validator::make(['fields' => $fields], [
            'fields' => ['array', 'max:100'],
            'fields.*' => ['array:key,label,type,required,unit,min,max,max_length,options,show_in_customer_request'],
            'fields.*.show_in_customer_request' => ['sometimes', 'boolean'],
            'fields.*.key' => ['nullable', 'string', 'distinct'],
            'fields.*.label' => ['required', 'string', 'max:160'],
            'fields.*.type' => ['required', Rule::enum(SpecificationType::class)],
            'fields.*.required' => ['required', 'boolean'],
            'fields.*.unit' => ['nullable', 'string', 'max:80'],
            'fields.*.options' => ['nullable', 'array', 'max:100'],
            'fields.*.options.*' => ['required', 'string', 'max:160'],
            'fields.*.max_length' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ])->validate();

        $allowedKeys = array_column($currentFields, 'key');
        $normalized = [];
        foreach ($fields as $index => $field) {
            $key = $field['key'] ?? null;
            if (filled($key) && ! in_array($key, $allowedKeys, true)) {
                $this->fail("fields.$index.label", 'O campo não pertence à versão vigente. Reabra a configuração.');
            }
            $type = SpecificationType::from($field['type']);
            $result = [
                'key' => $key ?: 'field_'.str_replace('-', '', (string) Str::uuid()),
                'label' => $this->plain($field['label'], "fields.$index.label"),
                'type' => $type->value,
                'required' => (bool) $field['required'],
            ];
            if ($field['show_in_customer_request'] ?? false) {
                $result['show_in_customer_request'] = true;
            }
            if (in_array($type, [SpecificationType::Integer, SpecificationType::Decimal], true)) {
                if (filled($field['unit'] ?? null)) {
                    $result['unit'] = $this->plain($field['unit'], "fields.$index.unit");
                }
                foreach (['min', 'max'] as $bound) {
                    if (filled($field[$bound] ?? null)) {
                        $result[$bound] = $this->number($field[$bound], $type, "fields.$index.$bound");
                    }
                }
                if (isset($result['min'], $result['max']) && $this->compare($result['min'], $result['max']) > 0) {
                    $this->fail("fields.$index.max", 'O máximo deve ser maior ou igual ao mínimo.');
                }
            }
            if ($type === SpecificationType::Text && filled($field['max_length'] ?? null)) {
                $result['max_length'] = (int) $field['max_length'];
            }
            if ($type === SpecificationType::Select) {
                $options = array_map(fn ($option) => $this->plain($option, "fields.$index.options"), $field['options'] ?? []);
                if ($options === [] || count(array_unique($options)) !== count($options)) {
                    $this->fail("fields.$index.options", 'Informe opções distintas.');
                }
                $result['options'] = array_values($options);
            }
            $normalized[] = $result;
        }

        $schema = ['fields' => $normalized];
        if ($requestAttributes) {
            $schema['request_attributes'] = array_values(array_intersect(array_keys(AssetTypeVersion::REQUEST_ATTRIBUTES), $requestAttributes));
        }

        return $schema;
    }

    public function values(array $schema, array $values, bool $requireComplete = true): array
    {
        $fields = array_column($schema['fields'], null, 'key');
        foreach (array_diff_key($values, $fields) as $key => $value) {
            $this->fail("specifications.$key", 'Campo desconhecido nesta versão.');
        }
        $result = [];
        foreach ($fields as $key => $field) {
            $path = "specifications.$key";
            $value = $values[$key] ?? null;
            if ($value === null || $value === '') {
                if ($requireComplete && $field['required']) {
                    $this->fail($path, 'Campo obrigatório.');
                }

                continue;
            }
            $type = SpecificationType::from($field['type']);
            switch ($type) {
                case SpecificationType::Integer:
                case SpecificationType::Decimal:
                    $value = $this->number($value, $type, $path);
                    if ((isset($field['min']) && $this->compare($value, $field['min']) < 0) || (isset($field['max']) && $this->compare($value, $field['max']) > 0)) {
                        $this->fail($path, 'Valor fora dos limites permitidos.');
                    }
                    break;
                case SpecificationType::Text:
                    if (! is_string($value) || mb_strlen($value) > ($field['max_length'] ?? 10000)) {
                        $this->fail($path, 'Texto inválido ou acima do limite.');
                    }
                    $value = $this->plain($value, $path);
                    break;
                case SpecificationType::Boolean:
                    if (! in_array($value, [true, false, 0, 1, '0', '1'], true)) {
                        $this->fail($path, 'Selecione Sim ou Não.');
                    }
                    $value = (bool) $value;
                    break;
                case SpecificationType::Date:
                    if (! is_string($value) || ! Validator::make(['value' => $value], ['value' => ['date_format:Y-m-d']])->passes()) {
                        $this->fail($path, 'Informe uma data válida.');
                    }
                    break;
                case SpecificationType::Select:
                    if (! in_array($value, $field['options'], true)) {
                        $this->fail($path, 'Selecione uma opção permitida.');
                    }
                    break;
            }
            $result[$key] = $value;
        }

        return $result;
    }

    private function plain(string $value, string $path): string
    {
        $value = trim($value);
        if ($value === '' || preg_match('/[<>]|\{\{|\<\?/', $value)) {
            $this->fail($path, 'Informe texto simples.');
        }

        return $value;
    }

    private function number(mixed $value, SpecificationType $type, string $path): string
    {
        $pattern = $type === SpecificationType::Integer ? '/^-?\d{1,65}$/D' : '/^-?\d{1,65}(?:\.\d{1,65})?$/D';
        if ((! is_string($value) && ! is_int($value)) || ! preg_match($pattern, (string) $value)) {
            $this->fail($path, 'Informe um número válido usando ponto como separador decimal.');
        }

        return (string) $value;
    }

    private function compare(string $left, string $right): int
    {
        return BigDecimal::of($left)->compareTo($right);
    }

    private function fail(string $path, string $message): never
    {
        throw ValidationException::withMessages([$path => $message]);
    }
}
