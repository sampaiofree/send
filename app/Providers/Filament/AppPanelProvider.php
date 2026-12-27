<?php

namespace App\Providers\Filament;

use App\Filament\Pages\AccountProfile;
use App\Filament\Pages\AuditHistory;
use App\Filament\Pages\CompanyLogin;
use App\Filament\Pages\CompanySettings;
use App\Filament\Pages\IntegrationSettings;
use App\Filament\Pages\MessageTemplates;
use App\Filament\Pages\NumberingSettings;
use App\Filament\Pages\Overview;
use App\Filament\Pages\ProposalDefaults;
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
use App\Filament\Support\CertificateNavigation;
use App\Filament\Support\CustomerNavigation;
use App\Filament\Support\PanelAppearance;
use App\Filament\Support\SettingsNotices;
use App\Http\Middleware\ResolveTenantContext;
use App\Models\Tenant;
use Filament\Http\Middleware\IdentifyTenant;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\HtmlString;

class AppPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return PanelAppearance::apply($panel)
            ->default()
            ->id('app')
            ->path('app')
            ->authGuard('web')
            ->login(CompanyLogin::class)
            ->profile(AccountProfile::class)
            ->tenant(Tenant::class, slugAttribute: 'slug')
            ->navigation(function (NavigationBuilder $builder): NavigationBuilder {
                if ($navigation = request()->attributes->get(CertificateNavigation::class) ?? request()->attributes->get(CaseNavigation::class) ?? request()->attributes->get(CustomerNavigation::class)) {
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
                if (AssetTypeResource::canViewAny()) {
                    foreach (AssetTypeResource::getNavigationItems() as $item) {
                        $registries[] = $item->label('Tipos de equipamentos')->extraAttributes(['aria-label' => AssetTypeResource::getNavigationLabel()]);
                    }
                }
                if (ServiceResource::canViewAny()) {
                    $registries = [...$registries, ...ServiceResource::getNavigationItems()];
                }
                if ($registries !== []) {
                    $builder->group('Cadastros', $registries);
                }

                $settings = [];
                $notices = app(SettingsNotices::class)->forNavigation();
                if (CompanySettings::canAccess()) {
                    $settings = $this->settingsItems(CompanySettings::class, 'company', $notices);
                }
                if (ProposalDefaults::canAccess()) {
                    $settings = [...$settings, ...$this->settingsItems(ProposalDefaults::class, 'proposal', $notices)];
                }
                if (IntegrationSettings::canAccess()) {
                    $settings = [...$settings, ...$this->settingsItems(IntegrationSettings::class, 'communications', $notices)];
                } elseif (MessageTemplates::canAccess()) {
                    $settings = [...$settings, ...MessageTemplates::getNavigationItems()];
                }
                if (NumberingSettings::canAccess()) {
                    $settings = [...$settings, ...$this->settingsItems(NumberingSettings::class, 'numbering', $notices)];
                }
                if (TeamSettings::canAccess()) {
                    $settings = [...$settings, ...$this->settingsItems(TeamSettings::class, 'roles', $notices)];
                }
                if (AuditHistory::canAccess()) {
                    $settings = [...$settings, ...AuditHistory::getNavigationItems()];
                }
                if ($settings !== []) {
                    // Keep the group label stable. Filament uses it to persist the collapsed state.
                    $notice = collect($notices)->sortByDesc(fn (array $notice) => match ($notice['level']) {
                        'danger' => 3, 'warning' => 2, default => 1,
                    })->first();
                    $builder->group(NavigationGroup::make('Configurações')->items($settings)
                        ->icon($notice ? $this->settingsIndicator('group', $notice) : 'heroicon-o-cog-6-tooth')
                        ->collapsed()
                        ->extraSidebarAttributes([
                            'class' => 'send-settings',
                            'x-on:transitionend' => <<<'JS'
                                if ($event.propertyName === 'height' && $event.target.matches('.fi-sidebar-group-items') && ! $store.sidebar.groupIsCollapsed(label)) {
                                    $el.scrollIntoView({ block: 'nearest' })
                                }
                                JS,
                        ]));
                }

                return $builder;
            })
            ->resources([ServiceCaseResource::class, CustomerRequestResource::class, ProposalResource::class, WorkOrderResource::class, AssetCustodyEventResource::class, CertificateResource::class, CustomerResource::class, AssetTypeResource::class, AssetResource::class, ServiceResource::class, ServiceCategoryResource::class])
            ->pages([Overview::class, AuditHistory::class, TeamSettings::class, CompanySettings::class, ProposalDefaults::class, IntegrationSettings::class, MessageTemplates::class, NumberingSettings::class])
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_BEFORE, fn () => view('filament.components.acting-mode'))
            ->renderHook(PanelsRenderHook::TOPBAR_AFTER, fn () => view('filament.components.acting-notice'))
            ->renderHook(PanelsRenderHook::TOPBAR_LOGO_AFTER, fn () => view('filament.components.active-context'))
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.components.progressive'))
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.components.postal-code-lookup'))
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.components.validation-focus'))
            ->tenantMiddleware([ResolveTenantContext::class], isPersistent: true)
            ->persistentMiddleware([IdentifyTenant::class]);
    }

    private function settingsItems(string $page, string $key, array $notices): array
    {
        $items = $page::getNavigationItems();
        if (isset($notices[$key])) {
            foreach ($items as $item) {
                $item->label($this->settingsIndicator($key, $notices[$key], $item->getLabel()));
            }
        }

        return $items;
    }

    private function settingsIndicator(string $key, array $notice, ?string $label = null): HtmlString
    {
        return new HtmlString(view('filament.components.settings-indicator', compact('key', 'notice', 'label'))->render());
    }
}
