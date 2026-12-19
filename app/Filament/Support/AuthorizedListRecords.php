<?php

namespace App\Filament\Support;

use Filament\Resources\Pages\ListRecords;

abstract class AuthorizedListRecords extends ListRecords
{
    use RendersPermissionSnapshot;

    protected function authorizeAccess(): void
    {
        abort_unless(static::getResource()::canViewAny(), 403);
    }
}
