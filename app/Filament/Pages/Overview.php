<?php

namespace App\Filament\Pages;

use App\Enums\CustomerRequestStatus;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\AssetTypeResource;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\ServiceResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\HasDemonstration;
use App\Filament\Support\OperationMetrics;
use App\Filament\Support\RendersPermissionSnapshot;
use App\Filament\Support\SettingsNotices;
use App\Filament\Support\StartServiceCase;
use App\Models\ServiceCase;
use App\Models\TenantSetting;
use App\Services\Company\CompanyReadiness;
use App\Services\Company\CompanyStorageCheck;
use App\Services\ServiceCases\CaseAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Panel;

class Overview extends Page
{
    use HasDemonstration;
    use RendersPermissionSnapshot;

    // Both views follow the same path, with cancellations after completion.
    private const CARDS = [
        'requests' => ['label' => 'Solicitações', 'icon' => 'heroicon-o-inbox'],
        'action_required' => ['group' => 'Propostas', 'label' => 'Pendentes de ação', 'icon' => 'heroicon-o-pencil-square', 'color' => 'warning'],
        'awaiting_approval' => ['group' => 'Propostas', 'label' => 'Aguardando aprovação', 'icon' => 'heroicon-o-clock', 'color' => 'primary'],
        'awaiting_execution' => ['group' => 'Ordens de serviço', 'label' => 'Aguardando execução', 'icon' => 'heroicon-o-clipboard-document-list', 'color' => 'warning'],
        'in_progress' => ['group' => 'Ordens de serviço', 'label' => 'Em execução', 'icon' => 'heroicon-o-wrench-screwdriver', 'color' => 'primary'],
        'completed' => ['group' => 'Ordens de serviço', 'label' => 'Concluídas', 'icon' => 'heroicon-o-check-circle', 'color' => 'success', 'stage' => null],
        'cancelled' => ['label' => 'Atendimentos cancelados', 'icon' => 'heroicon-o-x-circle', 'color' => 'gray', 'stage' => null, 'cancelled' => true],
        // Companies without central service cases still use their separate document lists.
        'proposal_cancelled' => ['group' => 'Propostas', 'label' => 'Canceladas', 'icon' => 'heroicon-o-x-circle', 'color' => 'gray', 'stage' => null, 'cancelled' => true],
        'order_cancelled' => ['group' => 'Ordens de serviço', 'label' => 'Canceladas', 'icon' => 'heroicon-o-x-circle', 'color' => 'gray', 'stage' => null, 'cancelled' => true],
    ];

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
        return [
            $this->demonstrationToggle(),
            StartServiceCase::make('newRequest')->hidden(fn () => $this->demonstrating),
        ];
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
            ->authorize(fn () => ! $this->demonstrating && CompanySettings::canAccess() && app(CompanyReadiness::class)->required())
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
        $demo = $this->isDemonstrating();
        $data = $demo ? $this->demonstrationData() : $this->operationData();
        $cards = [];
        foreach (self::CARDS as $key => $card) {
            if (isset($data[$key])) {
                $cards[] = $card + $data[$key] + ['stage' => $key, 'url' => null];
            }
        }

        return $demo ? $cards : app(OperationMetrics::class)->annotate($cards);
    }

    private function demonstrationData(): array
    {
        $sample = static fn (int $count, string $duration, string $average) => [
            'count' => $count,
            'metrics' => ['longest' => $duration, 'average' => $average],
        ];

        return [
            'requests' => $sample(18, '2 dias', '5h e 32min'),
            'action_required' => $sample(12, '4 dias', '1 dia e 3h'),
            'awaiting_approval' => $sample(27, '12 dias', '3 dias e 6h'),
            'awaiting_execution' => $sample(34, '8 dias', '2 dias e 4h'),
            'in_progress' => $sample(16, '6 dias', '1 dia e 8h'),
            'completed' => ['count' => 348],
            'cancelled' => ['count' => 12],
        ];
    }

    private function operationData(): array
    {
        $cards = [];
        if (CustomerRequestResource::canViewAny()) {
            $cards['requests'] = $this->requestCard();
        }
        if (ProposalResource::canViewAny()) {
            $statuses = ProposalResource::workStatuses();
            if (isset($statuses['draft'])) {
                $cards['action_required'] = $this->proposalCard('action_required');
            }
            if (isset($statuses['awaiting_approval'])) {
                $cards['awaiting_approval'] = $this->proposalCard('awaiting_approval');
            }
            if (! ServiceCase::navigation()) {
                $cards['proposal_cancelled'] = $this->proposalCard('cancelled');
            }
        }
        if (WorkOrderResource::canViewAny()) {
            $cards += $this->workOrderCards();
        }
        if (ServiceCaseResource::canViewAny()) {
            $access = new CaseAccess(Filament::auth()->user());
            $cards['cancelled'] = [
                'count' => $access->cancelled(ServiceCaseResource::getEloquentQuery())->count(),
                'url' => ServiceCaseResource::getUrl('index', ['filters' => ['cancelled' => ['isActive' => true]]]),
            ];
        }

        return $cards;
    }

    private function requestCard(): array
    {
        $includeQueue = ! ServiceCase::enabled() || ProposalResource::canViewAny();
        $count = CustomerRequestResource::getEloquentQuery()
            ->where(fn ($requests) => $requests->where('status', CustomerRequestStatus::Draft)
                ->when($includeQueue, fn ($query) => $query->orWhere(fn ($waiting) => $waiting->waitingForProposal())))
            ->count();

        return [
            'count' => $count,
            'url' => CustomerRequestResource::getUrl('index', ['tab' => 'pending']),
        ];
    }

    private function proposalCard(string $status): array
    {
        $filter = fn ($query) => ProposalResource::filterStatus($query, $status);
        $central = ServiceCase::navigation();

        return [
            'count' => $central
                ? ServiceCaseResource::getEloquentQuery()->whereHas('proposal', $filter)->count()
                : $filter(ProposalResource::getEloquentQuery())->count(),
            'url' => $central
                ? ServiceCaseResource::getUrl('index', ['filters' => ['commercial' => ['value' => $status]]])
                : ProposalResource::getUrl('index', ['filters' => ['status' => ['value' => $status]]]),
        ];
    }

    private function workOrderCards(): array
    {
        $central = ServiceCase::navigation();
        $counts = WorkOrderResource::getEloquentQuery()
            ->when($central, fn ($query) => $query->whereIn('id', ServiceCaseResource::getEloquentQuery()->select('work_order_id')))
            ->selectRaw('operational_status, COUNT(*) AS total')
            ->groupBy('operational_status')->toBase()->pluck('total', 'operational_status');

        $card = fn (string $status, int $count) => [
            'count' => $count,
            'url' => $central
                ? ServiceCaseResource::getUrl('index', ['filters' => ['operation' => ['value' => $status]]])
                : WorkOrderResource::getUrl('index', ['filters' => ['operational_status' => ['value' => $status]]]),
        ];

        $waiting = $counts->only(array_column(WorkOrderResource::AWAITING_EXECUTION, 'value'))->sum();
        $cards = [
            'awaiting_execution' => $card('awaiting_execution', $waiting),
            'in_progress' => $card('in_progress', $counts->get(WorkOrderStatus::InProgress->value, 0)),
            'completed' => $card('completed', $counts->get(WorkOrderStatus::Completed->value, 0)),
        ];
        if (! $central && ($cancelled = $counts->get(WorkOrderStatus::Cancelled->value))) {
            $cards['order_cancelled'] = $card('cancelled', $cancelled);
        }

        return $cards;
    }
}
