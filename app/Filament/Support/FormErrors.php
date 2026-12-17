<?php

namespace App\Filament\Support;

use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;

final class FormErrors
{
    public static function forSchema(ValidationException $failure, Schema $schema): ValidationException
    {
        return self::map($failure, (array) $schema->getRawState(), $schema->getStatePath());
    }

    public static function map(ValidationException $failure, array $state = [], string $path = 'data'): ValidationException
    {
        $errors = [];
        foreach ($failure->errors() as $field => $messages) {
            $parts = explode('.', $field);
            $current = $state;
            foreach ($parts as $index => $part) {
                if (is_array($current) && ctype_digit($part) && ! array_key_exists($part, $current)) {
                    $parts[$index] = array_keys($current)[(int) $part] ?? $part;
                }
                $current = is_array($current) ? ($current[$parts[$index]] ?? null) : null;
            }
            $errors[$path.'.'.implode('.', $parts)] = $messages;
        }

        return ValidationException::withMessages($errors);
    }
}
