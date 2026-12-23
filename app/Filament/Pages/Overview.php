<?php

namespace App\Filament\Pages;

use App\Enums\CustomerRequestStatus;
use App\Enums\PermissionKey;
use App\Filament\Resources\CertificateResource;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\RendersPermissionSnapshot;
use App\Models\ServiceCase;
use App\Services\Certificates\CertificateWorkQueue;
use BackedEnum;
use Filament\Actions\Action;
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
        return CustomerRequestResource::canCreate() ? [
            Action::make('newRequest')->label('Nova solicitação')->icon('heroicon-o-plus')
                ->url(CustomerRequestResource::getUrl('create')),
        ] : [];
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
        if (CertificateResource::canViewAny()) {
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
