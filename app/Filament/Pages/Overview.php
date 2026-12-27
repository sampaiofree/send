<?php

namespace App\Filament\Pages;

use App\Enums\CustomerRequestStatus;
use App\Enums\PermissionKey;
use App\Filament\Resources\AssetTypeResource;
use App\Filament\Resources\CertificateResource;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ServiceResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\RendersPermissionSnapshot;
use App\Filament\Support\SettingsNotices;
use App\Filament\Support\StartServiceCase;
use App\Models\Certificate;
use App\Models\ServiceCase;
use App\Models\TenantSetting;
use App\Services\Certificates\CertificateWorkQueue;
use App\Services\Company\CompanyReadiness;
use App\Services\Company\CompanyStorageCheck;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Panel;
use Illuminate\Support\Facades\Gate;

class Overview extends Page
{
    use RendersPermissionSnapshot;

    protected static ?string $slug = 'overview';

    protected static ?string $title = 'Visão geral';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.overview';

    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    protected function getHeaderActions(): array
    {
        return [StartServiceCase::make('newRequest')];
    }

    protected function companySetup(): ?array
    {
        $readiness = app(CompanyReadiness::class);
        if (! $readiness->required()) {
            return null;
        }

        $checks = $readiness->steps();
        $ready = $readiness->canStart();
        $company = CompanySettings::canAccess();
        $steps = array_filter([
            'company' => $company ? [
                'title' => 'Dados da empresa',
                'description' => $checks['company'] ? '' : SettingsNotices::companyGuidance($readiness),
                'url' => CompanySettings::getUrl(),
            ] : null,
            'numbering' => NumberingSettings::canAccess() ? [
                'title' => 'Numeração de documentos',
                'description' => 'Confira e confirme a numeração antes de criar o primeiro atendimento.',
                'url' => NumberingSettings::getUrl(),
            ] : null,
            'services' => ServiceResource::canViewAny() ? [
                'title' => 'Catálogo de serviços',
                'description' => 'Cadastre ao menos um serviço ativo em uma categoria ativa.',
                'url' => ServiceResource::getUrl(),
            ] : null,
            'equipment' => AssetTypeResource::canViewAny() ? [
                'title' => 'Tipos de equipamentos',
                'description' => 'Se todos os serviços aceitarem apenas tipos específicos, mantenha pelo menos um tipo compatível ativo.',
                'url' => AssetTypeResource::getUrl(),
            ] : null,
            'storage' => $company ? [
                'title' => 'Armazenamento privado',
                'description' => 'A plataforma precisa verificar o armazenamento privado. Avise o administrador do sistema.',
            ] : null,
        ]);

        if (! $steps) {
            return $ready ? null : ['steps' => []];
        }

        $visible = array_intersect_key($checks, $steps);
        if (isset($visible['services'], $visible['equipment']) && ! $visible['services']) {
            $visible['equipment'] = null;
        }
        $completed = count(array_filter($visible));
        $otherPending = in_array(false, array_diff_key($checks, $visible), true);
        $recommendations = [];
        $notices = app(SettingsNotices::class)->forNavigation();
        if ($company) {
            if (! TenantSetting::query()->whereNotNull('logo_file_id')->exists()) {
                $recommendations['Logotipo'] = CompanySettings::getUrl();
            }
            if (isset($notices['proposal'])) {
                $recommendations['Padrões da proposta'] = ProposalDefaults::getUrl();
            }
            if (isset($notices['communications'])) {
                $recommendations['Comunicações'] = IntegrationSettings::getUrl();
            }
        }
        if (isset($notices['roles'])) {
            $recommendations['Perfis da equipe'] = TeamSettings::getUrl(['tab' => 'roles']);
        }

        return compact('ready', 'steps', 'visible', 'completed', 'otherPending', 'recommendations');
    }

    public function checkStorageAction(): Action
    {
        return Action::make('checkStorage')->label('Verificar novamente')->outlined()->color('gray')
            ->icon('heroicon-o-arrow-path')
            ->authorize(fn () => CompanySettings::canAccess() && app(CompanyReadiness::class)->required())
            ->action(function (CompanyStorageCheck $storage) {
                $verified = $storage->refresh();
                app(SettingsNotices::class)->forget();
                $this->dispatch('refresh-sidebar');

                if ($verified) {
                    Notification::make()->success()->title('Armazenamento verificado')->send();
                } else {
                    Notification::make()->danger()->persistent()->title('Não foi possível verificar o armazenamento')
                        ->body('Avise o administrador do sistema e tente novamente após a correção.')->send();
                }
            });
    }

    public function indicators(): array
    {
        $cards = [];
        if (CustomerRequestResource::canViewAny()) {
            $cards[] = $this->requestCard();
        }
        if (ProposalResource::canViewAny() && ($statuses = ProposalResource::workStatuses())) {
            $cards[] = $this->proposalCard($statuses);
        }
        if (WorkOrderResource::canViewAny()) {
            $cards[] = $this->workOrderCard();
        }
        if (Gate::allows('viewAny', Certificate::class)) {
            $queue = new CertificateWorkQueue(filament()->auth()->user());
            if ($queue->states) {
                $cards[] = $this->unpublishedCard($queue);
            }
            $cards[] = $this->publishedCard();
        }

        return $cards;
    }

    private function requestCard(): array
    {
        $includeQueue = ! ServiceCase::enabled() || ProposalResource::canViewAny();
        $counts = CustomerRequestResource::getEloquentQuery()
            ->where(fn ($q) => $q->where('status', 'draft')->when($includeQueue, fn ($q) => $q->orWhere(fn ($q) => $q->waitingForProposal())))
            ->selectRaw("IF(status='draft','draft','awaiting_proposal') AS queue, COUNT(*) AS total")->groupBy('queue')->toBase()->pluck('total', 'queue');
        $segments = [];
        foreach ($includeQueue ? CustomerRequestStatus::PENDING : [CustomerRequestStatus::Draft] as $status) {
            $segments[$status->value] = [
                'label' => $status === CustomerRequestStatus::Draft ? 'Rascunhos' : $status->getLabel(),
                'count' => $counts->get($status->value, 0),
                'url' => CustomerRequestResource::getUrl('index', ['tab' => $status->value]),
            ];
        }

        return [
            'label' => 'Solicitações', 'count' => $counts->sum(), 'segments' => $segments,
            'url' => CustomerRequestResource::getUrl('index', ['tab' => 'pending']), 'icon' => 'heroicon-o-inbox',
        ];
    }

    private function proposalCard(array $statuses): array
    {
        $segments = [];
        foreach ($statuses as $status => $label) {
            $segments[$status] = [
                'label' => $label,
                'count' => ProposalResource::filterStatus(ProposalResource::getEloquentQuery(), $status)->count(),
                'url' => $this->proposalUrl($status),
            ];
        }

        return [
            'label' => 'Propostas', 'count' => array_sum(array_column($segments, 'count')), 'segments' => $segments,
            'url' => $this->proposalUrl(count($segments) > 1 ? 'pending' : array_key_first($segments)),
            'icon' => 'heroicon-o-document-currency-dollar',
        ];
    }

    private function workOrderCard(): array
    {
        $active = WorkOrderResource::activeOrders(WorkOrderResource::getEloquentQuery());
        $count = $active->count();
        $url = WorkOrderResource::getUrl('index', ['filters' => ['active_orders' => ['isActive' => true]]]);
        $segments = [
            'active_orders' => ['label' => 'Liberadas ou em execução', 'count' => $count, 'url' => $url],
        ];
        if (Gate::allows(PermissionKey::WorkOrdersReconcile->value)) {
            // An order with one or more unresolved discrepancies is already in the active total.
            $segments['pending_discrepancies'] = [
                'label' => 'Com divergências pendentes', 'subset' => true,
                'count' => WorkOrderResource::withPendingDiscrepancies($active)->count(),
                'url' => WorkOrderResource::getUrl('index', ['filters' => [
                    'active_orders' => ['isActive' => true], 'pending_discrepancies' => ['isActive' => true],
                ]]),
            ];
        }

        return [
            'label' => 'Ordens de serviço', 'count' => $count, 'segments' => $segments,
            'url' => $url, 'icon' => 'heroicon-o-clipboard-document-list',
        ];
    }

    private function unpublishedCard(CertificateWorkQueue $queue): array
    {
        $counts = $queue->counts();
        $segments = [];
        foreach ($queue->states as $state => $label) {
            $segments[$state] = [
                'label' => $label, 'count' => $counts[$state], 'priority' => $state === 'returned',
                'url' => CertificateResource::getUrl('unpublished', ['filters' => ['state' => ['value' => $state]]]),
            ];
        }

        return [
            'label' => 'Certificados não publicados', 'count' => array_sum($counts), 'segments' => $segments,
            'url' => CertificateResource::getUrl('unpublished'), 'icon' => 'heroicon-o-document-check',
        ];
    }

    private function publishedCard(): array
    {
        $published = CertificateResource::publishedQuery();

        return [
            'label' => 'Certificados publicados', 'count' => $published->count(),
            'url' => CertificateResource::getUrl('published'), 'icon' => 'heroicon-o-check-badge',
            'segments' => [
                'recent_publications' => [
                    'label' => 'Nos últimos 30 dias', 'count' => CertificateResource::recentPublications($published)->count(),
                    'url' => CertificateResource::getUrl('published', ['filters' => ['recent_publications' => ['isActive' => true]]]),
                ],
            ],
        ];
    }

    private function proposalUrl(string $status): string
    {
        return ProposalResource::getUrl('index', ['filters' => ['status' => ['value' => $status]]]);
    }
}
