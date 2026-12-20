<?php

namespace App\Filament\Support;

use Filament\Schemas\Components\Section;
use Illuminate\Support\Arr;

final class OptionalSection
{
    /**
     * Collapse only the presentation. Keep the original field paths, validation and submission.
     *
     * @param  list<string>  $keys  Field names relative to the form or repeater row.
     */
    public static function make(string $title, string $icon, array $keys): Section
    {
        return Section::make($title)->icon($icon)->compact()->columnSpanFull()
            ->collapsed(fn (Section $component): bool => ! self::hasValues($component, $keys))
            ->extraAttributes(['class' => 'send-optional'])
            ->extraAlpineAttributes([
                'x-on:form-validation-error.window' => "\$nextTick(() => \$el.querySelector('[data-validation-error]')?.dispatchEvent(new CustomEvent('expand', { bubbles: true })))",
            ]);
    }

    private static function hasValues(Section $component, array $keys): bool
    {
        $values = Arr::only((array) $component->getContainer()->getRawState(), $keys);

        return collect(Arr::flatten($values))->contains(fn ($value) => filled($value));
    }
}
