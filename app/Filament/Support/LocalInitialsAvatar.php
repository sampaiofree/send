<?php

namespace App\Filament\Support;

use App\Models\Tenant;
use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class LocalInitialsAvatar implements AvatarProvider
{
    public function get(Model $record): string
    {
        if ($record instanceof Tenant && ($logo = CompanyLogoPreview::forNavigation($record))) {
            return $logo;
        }

        $initials = Str::of(Filament::getNameForDefaultAvatar($record))
            ->trim()->explode(' ')->filter()->take(2)
            ->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))
            ->implode('');

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="12" fill="#203B56"/><text x="32" y="33" font-family="sans-serif" font-size="24" font-weight="600" fill="white" text-anchor="middle" dominant-baseline="middle">'.e($initials).'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
