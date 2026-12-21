<?php

namespace App\Filament\Support;

use Closure;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Component;

final class Progressive
{
    /**
     * Annotate the existing wrapper, preserving the schema, validation and submitted state.
     * Resolve paths at render time so each repeater row and mounted action watches its own data.
     *
     * @param  string|list<string>  $keys  Alternative triggers in the enclosing schema.
     */
    public static function after(string|array $keys, ?bool $enabled = null): Closure
    {
        return static function (Component $component) use ($keys, $enabled): void {
            $attributes = static function (Component $component) use ($keys, $enabled): array {
                if ($enabled === false || ($enabled === null && $component->getRecord() !== null)) {
                    return [];
                }

                $path = $component->getContainer()->getStatePath();
                $paths = array_map(fn ($key) => filled($path) ? "$path.$key" : $key, (array) $keys);

                return ['x-cloak' => '', 'x-send-after' => implode(',', $paths)];
            };

            if ($component instanceof Field) {
                $component->extraFieldWrapperAttributes($attributes, merge: true);
            } else {
                $component->extraAttributes($attributes, merge: true);
            }
        };
    }
}
