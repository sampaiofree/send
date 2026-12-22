<?php

namespace App\Providers\Filament;

use App\Filament\Pages\AccountProfile;
use App\Filament\Pages\AuditHistory;
use App\Filament\Pages\CompanySettings;
use App\Filament\Pages\IntegrationSettings;
use App\Filament\Pages\LocationCatalog;
use App\Filament\Pages\MessageTemplates;
use App\Filament\Pages\NumberingSettings;
use App\Filament\Pages\Overview;
use App\Filament\Pages\Preview\ComponentList;
use App\Filament\Pages\Preview\FormExample;
use App\Filament\Pages\Preview\InterfaceStates;
use App\Filament\Pages\TeamSettings;
use App\Filament\Resources\AssetCustodyEventResource;
use App\Filament\Resources\AssetResource;
use App\Filament\Resources\AssetTypeResource;
use App\Filament\Resources\CertificateResource;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\ServiceCategoryResource;
use App\Filament\Resources\ServiceResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\CaseNavigation;
use App\Filament\Support\PanelAppearance;
use App\Http\Middleware\ResolveTenantContext;
use App\Models\Tenant;
use Filament\Http\Middleware\IdentifyTenant;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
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
            ->profile(AccountProfile::class)
            ->tenant(Tenant::class, slugAttribute: 'slug')
            ->navigation(function (NavigationBuilder $builder) use ($previewPages): NavigationBuilder {
                if ($navigation = request()->attributes->get(CaseNavigation::class)) {
                    return $navigation;
                }

                $builder->items(Overview::getNavigationItems());
                $commercial = [];
                $central = ServiceCaseResource::canViewAny();
                foreach ($central ? [ServiceCaseResource::class] : [CustomerRequestResource::class, ProposalResource::class] as $resource) {
                    if ($resource::canViewAny()) {
                        $commercial = [...$commercial, ...$resource::getNavigationItems()];
                    }
                }
                if ($commercial !== []) {
                    $builder->group('Comercial', $commercial);
                }
                $operations = [];
                if (! $central && WorkOrderResource::canViewAny()) {
                    $operations = WorkOrderResource::getNavigationItems();
                }
                if (AssetCustodyEventResource::canViewAny()) {
                    foreach (AssetCustodyEventResource::getNavigationItems() as $item) {
                        $operations[] = $item->label('Recebimentos')->extraAttributes(['aria-label' => AssetCustodyEventResource::getNavigationLabel()]);
                    }
                }
                if (CertificateResource::canViewAny()) {
                    $operations = [...$operations, ...CertificateResource::getNavigationItems()];
                }
                if ($operations !== []) {
                    $builder->group('Operações', $operations);
                }
                $registries = [];
                if (CustomerResource::canViewAny()) {
                    $registries = CustomerResource::getNavigationItems();
                }
                if (AssetResource::canViewAny()) {
                    foreach (AssetResource::getNavigationItems() as $item) {
                        $registries[] = $item->label('Equipamentos')->extraAttributes(['aria-label' => AssetResource::getNavigationLabel()]);
                    }
                }
                if ($registries !== []) {
                    $builder->group('Cadastros', $registries);
                }

                $settings = [];
                if (CompanySettings::canAccess()) {
                    $settings = CompanySettings::getNavigationItems();
                }
                if (IntegrationSettings::canAccess()) {
                    $settings = [...$settings, ...IntegrationSettings::getNavigationItems()];
                }
                if (MessageTemplates::canAccess()) {
                    $settings = [...$settings, ...MessageTemplates::getNavigationItems()];
                }
                if (LocationCatalog::canAccess()) {
                    $settings = [...$settings, ...LocationCatalog::getNavigationItems()];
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
                if (TeamSettings::canAccess()) {
                    $settings = [...$settings, ...TeamSettings::getNavigationItems()];
                }
                if (AuditHistory::canAccess()) {
                    $settings = [...$settings, ...AuditHistory::getNavigationItems()];
                }
                $previewItems = [];
                foreach ($previewPages as $page) {
                    if ($page::canAccess()) {
                        $previewItems = [...$previewItems, ...$page::getNavigationItems()];
                    }
                }

                if ($previewItems !== []) {
                    $builder->group(NavigationGroup::make('Homologação visual')->items($previewItems)->collapsed());
                }
                if ($settings !== []) {
                    $builder->group(NavigationGroup::make('Configurações')->items($settings)
                        ->icon('heroicon-o-cog-6-tooth')->collapsed()
                        ->extraSidebarAttributes(['class' => 'send-settings']));
                }

                return $builder;
            })
            ->resources([ServiceCaseResource::class, CustomerRequestResource::class, ProposalResource::class, WorkOrderResource::class, AssetCustodyEventResource::class, CertificateResource::class, CustomerResource::class, AssetTypeResource::class, AssetResource::class, ServiceResource::class, ServiceCategoryResource::class])
            ->pages([Overview::class, AuditHistory::class, TeamSettings::class, CompanySettings::class, IntegrationSettings::class, MessageTemplates::class, LocationCatalog::class, NumberingSettings::class, ...$previewPages])
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_BEFORE, fn () => view('filament.components.acting-mode'))
            ->renderHook(PanelsRenderHook::TOPBAR_AFTER, fn () => view('filament.components.acting-notice'))
            ->renderHook(PanelsRenderHook::TOPBAR_START, fn () => view('filament.components.active-context', ['mobile' => true]))
            ->renderHook(PanelsRenderHook::TOPBAR_LOGO_AFTER, fn () => view('filament.components.active-context'))
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.components.progressive'))
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.components.validation-focus'))
            ->tenantMiddleware([ResolveTenantContext::class], isPersistent: true)
            ->persistentMiddleware([IdentifyTenant::class]);
    }
}
