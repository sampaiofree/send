<?php

namespace App\Filament\Support;

use App\Services\Tenancy\TenantContext;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

final class PostalCodeField
{
    public static function make(bool $company = false): TextInput
    {
        return TextInput::make($company ? 'address.postal_code' : 'postal_code')
            ->extraFieldWrapperAttributes(fn (TextInput $component, TenantContext $tenantContext) => [
                'x-data' => 'postalCodeLookup',
                'x-on:input' => 'schedule($event.target.value)',
                'data-postal-address' => e(Str::beforeLast($component->getStatePath(), '.')),
                'data-postal-url' => e(route('app.postal-code', [
                    'tenant' => $tenantContext->tenant()->slug,
                    'scope' => $company ? 'company' : 'customers',
                ], absolute: false)),
                'data-postal-company' => $company,
            ])
            ->helperText(new HtmlString('<span data-postal-status role="status" x-text="message"></span>'));
    }
}
