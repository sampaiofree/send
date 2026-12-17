<?php

namespace App\Providers\Filament;

use App\Filament\Admin\Resources\TenantResource;
use App\Filament\Support\PanelAppearance;
use Filament\Panel;
use Filament\PanelProvider;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return PanelAppearance::apply($panel)
            ->id('admin')
            ->path('admin')
            ->authGuard('platform')
            ->brandName('SEND · SaaS')
            ->login()
            ->resources([TenantResource::class]);
    }
}
