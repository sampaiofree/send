<?php

namespace App\Providers\Filament;

use App\Filament\Pages\CompanySettings;
use App\Filament\Pages\NumberingSettings;
use App\Filament\Pages\Overview;
use App\Filament\Pages\Preview\ComponentList;
use App\Filament\Pages\Preview\FormExample;
use App\Filament\Pages\Preview\InterfaceStates;
use App\Filament\Resources\AssetCustodyEventResource;
use App\Filament\Resources\AssetResource;
use App\Filament\Resources\AssetTypeResource;
use App\Filament\Resources\CertificateResource;
use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\ServiceCategoryResource;
use App\Filament\Resources\ServiceResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\PanelAppearance;
use App\Http\Middleware\ResolveTenantContext;
use App\Models\Tenant;
use Filament\Http\Middleware\IdentifyTenant;
use Filament\Navigation\NavigationBuilder;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;

class AppPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $previewPages = [];

        if (app()->environment(['local', 'testing']) && config('ui.preview_enabled')) {
            $previewPages = [ComponentList::class, FormExample::class, InterfaceStates::class];
        }

        return PanelAppearance::apply($panel)
            ->default()
            ->id('app')
            ->path('app')
            ->authGuard('web')
            ->login()
            ->tenant(Tenant::class, slugAttribute: 'slug')
            ->navigation(function (NavigationBuilder $builder) use ($previewPages): NavigationBuilder {
                $builder->items(Overview::getNavigationItems());
                $operations = [];
                if (WorkOrderResource::canViewAny()) {
                    $operations = WorkOrderResource::getNavigationItems();
                }
                if (AssetCustodyEventResource::canViewAny()) {
                    $operations = [...$operations, ...AssetCustodyEventResource::getNavigationItems()];
                }
                if (CertificateResource::canViewAny()) {
                    $operations = [...$operations, ...CertificateResource::getNavigationItems()];
                }
                if ($operations !== []) {
                    $builder->group('Operacional', $operations);
                }
                $registries = [];
                if (CustomerResource::canViewAny()) {
                    $registries = CustomerResource::getNavigationItems();
                }
                if (AssetResource::canViewAny()) {
                    $registries = [...$registries, ...AssetResource::getNavigationItems()];
                }
                if ($registries !== []) {
                    $builder->group('Cadastros', $registries);
                }

                $settings = [];
                if (CompanySettings::canAccess()) {
                    $settings = CompanySettings::getNavigationItems();
                }
                if (AssetTypeResource::canViewAny()) {
                    $settings = [...$settings, ...AssetTypeResource::getNavigationItems()];
                }
                if (ServiceResource::canViewAny()) {
                    $settings = [...$settings, ...ServiceResource::getNavigationItems()];
                }
                if (NumberingSettings::canAccess()) {
                    $settings = [...$settings, ...NumberingSettings::getNavigationItems()];
                }
                if ($settings !== []) {
                    $builder->group('Configurações', $settings);
                }

                $previewItems = [];
                foreach ($previewPages as $page) {
                    if ($page::canAccess()) {
                        $previewItems = [...$previewItems, ...$page::getNavigationItems()];
                    }
                }

                return $builder->group('Homologação visual', $previewItems);
            })
            ->resources([WorkOrderResource::class, AssetCustodyEventResource::class, CertificateResource::class, CustomerResource::class, AssetTypeResource::class, AssetResource::class, ServiceResource::class, ServiceCategoryResource::class])
            ->pages([Overview::class, CompanySettings::class, NumberingSettings::class, ...$previewPages])
            ->renderHook(PanelsRenderHook::TOPBAR_START, fn () => view('filament.components.active-context', ['mobile' => true]))
            ->renderHook(PanelsRenderHook::TOPBAR_LOGO_AFTER, fn () => view('filament.components.active-context'))
            ->tenantMiddleware([ResolveTenantContext::class], isPersistent: true)
            ->persistentMiddleware([IdentifyTenant::class]);
    }
}
