<?php

namespace App\Filament\Support;

use App\Services\Authorization\PermissionResolver;
use Filament\Support\Components\Attributes\Unexposed;

trait RendersPermissionSnapshot
{
    #[Unexposed]
    public function rendering(): void
    {
        app(PermissionResolver::class)->beginListRender();
    }

    #[Unexposed]
    public function rendered(): void
    {
        app(PermissionResolver::class)->endListRender();
    }
}
