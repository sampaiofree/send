<?php

namespace App\Filament\Pages\Preview;

use App\Enums\PermissionKey;
use App\Filament\Pages\Overview;
use App\Services\Tenancy\TenantContext;
use Filament\Pages\Page;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

abstract class PreviewPage extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Homologação visual';

    protected static function permission(): PermissionKey
    {
        return PermissionKey::CompanyManage;
    }

    public static function canAccess(): bool
    {
        if (! app()->environment(['local', 'testing']) || ! config('ui.preview_enabled')) {
            return false;
        }

        try {
            $tenant = app(TenantContext::class)->tenant();
        } catch (AuthorizationException) {
            return false;
        }

        return str_starts_with($tenant->slug, 'ui-preview-')
            && Gate::allows(static::permission()->value);
    }

    public function getBreadcrumbs(): array
    {
        return [Overview::getUrl() => 'Visão geral', static::getNavigationLabel()];
    }

    protected function authorizePreview(): void
    {
        abort_unless(static::canAccess(), 403);
    }
}
