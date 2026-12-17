<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Overview;
use App\Filament\Pages\Preview\ComponentList;
use App\Filament\Pages\Preview\FormExample;
use App\Filament\Pages\Preview\InterfaceStates;
use App\Filament\Support\LocalInitialsAvatar;
use App\Http\Middleware\ResolveTenantContext;
use App\Models\Tenant;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Http\Middleware\IdentifyTenant;
use Filament\Navigation\NavigationBuilder;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AppPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $pages = [Overview::class];

        if (app()->environment(['local', 'testing']) && config('ui.preview_enabled')) {
            $pages = [...$pages, ComponentList::class, FormExample::class, InterfaceStates::class];
        }

        return $panel
            ->default()
            ->id('app')
            ->path('app')
            ->login()
            ->tenant(Tenant::class, slugAttribute: 'slug')
            ->brandName('SEND')
            ->defaultAvatarProvider(LocalInitialsAvatar::class)
            ->unsavedChangesAlerts()
            ->colors([
                'primary' => [
                    50 => '#F0F4F8',
                    100 => '#DCE7F0',
                    200 => '#BECFDF',
                    300 => '#97B0C6',
                    400 => '#6A8BA8',
                    500 => '#36546E',
                    600 => '#203B56',
                    700 => '#192F46',
                    800 => '#142539',
                    900 => '#0B1B2A',
                    950 => '#07111C',
                ],
                'gray' => Color::Slate,
                'info' => Color::Blue,
                'success' => Color::Green,
                'warning' => Color::Amber,
                'danger' => Color::Red,
            ])
            // Filament 5 already bundles the local Inter Variable font.
            ->viteTheme('resources/css/filament/app/theme.css')
            ->darkMode(false)
            ->maxContentWidth(Width::Full)
            ->sidebarWidth('15rem')
            ->sidebarCollapsibleOnDesktop()
            ->breadcrumbs()
            ->globalSearch(false)
            ->navigation(function (NavigationBuilder $builder) use ($pages): NavigationBuilder {
                $builder->items(Overview::getNavigationItems());
                $previewItems = [];

                foreach ($pages as $page) {
                    if ($page !== Overview::class && $page::canAccess()) {
                        $previewItems = [...$previewItems, ...$page::getNavigationItems()];
                    }
                }

                return $builder->group('Homologação visual', $previewItems);
            })
            ->pages($pages)
            ->renderHook(PanelsRenderHook::TOPBAR_START, fn () => view('filament.components.active-context', ['mobile' => true]))
            ->renderHook(PanelsRenderHook::TOPBAR_LOGO_AFTER, fn () => view('filament.components.active-context'))
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn () => view('filament.components.active-user'))
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([Authenticate::class], isPersistent: true)
            ->tenantMiddleware([ResolveTenantContext::class], isPersistent: true)
            ->persistentMiddleware([IdentifyTenant::class]);
    }
}
