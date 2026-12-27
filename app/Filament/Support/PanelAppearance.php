<?php

namespace App\Filament\Support;

use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

final class PanelAppearance
{
    public static function apply(Panel $panel): Panel
    {
        return $panel
            ->brandName('SEND')
            ->defaultAvatarProvider(LocalInitialsAvatar::class)
            ->unsavedChangesAlerts()
            ->errorNotifications(false)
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
            ->viteTheme('resources/css/filament/app/theme.css')
            ->defaultThemeMode(ThemeMode::Light)
            ->maxContentWidth(Width::Full)
            ->sidebarWidth('15rem')
            ->sidebarCollapsibleOnDesktop()
            ->breadcrumbs()
            ->globalSearch(false)
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.components.registration-masks'))
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn () => view('filament.components.unsaved-changes-setup'))
            ->renderHook(PanelsRenderHook::PAGE_END, fn () => view('filament.components.discard-changes'))
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.components.request-feedback'))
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
            ->authMiddleware([Authenticate::class], isPersistent: true);
    }
}
