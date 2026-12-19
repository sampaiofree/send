<?php

namespace App\Filament\Pages;

use App\Enums\PermissionKey;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\AssetResource;
use App\Filament\Resources\CertificateResource;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\WorkOrderResource;
use App\Services\Tenancy\TenantContext;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Panel;
use Illuminate\Support\Facades\Gate;

class Overview extends Page
{
    protected static ?string $slug = 'overview';

    protected static ?string $title = 'Visão geral';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.overview';

    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    public function getSubheading(): ?string
    {
        return 'Acompanhe as atividades da empresa selecionada.';
    }

    public function indicators(): array
    {
        $cards = [];
        if (ProposalResource::canViewAny() && Gate::allows(PermissionKey::ProposalsRecordDecision->value)) {
            $today = now(app(TenantContext::class)->tenant()->timezone)->toDateString();
            $cards[] = ['label' => 'Propostas aguardando aceite', 'count' => ProposalResource::getEloquentQuery()->whereHas('latestRevision', fn ($revision) => $revision->where('status', 'awaiting_approval')->where('valid_until', '>=', $today))->count(), 'url' => ProposalResource::getUrl('index', ['filters' => ['status' => ['value' => 'awaiting_approval']]]), 'icon' => 'heroicon-o-document-currency-dollar'];
        }
        if (WorkOrderResource::canViewAny()) {
            $orders = WorkOrderResource::getEloquentQuery();
            $cards[] = ['label' => 'OS liberadas ou em execução', 'count' => (clone $orders)->whereIn('operational_status', [WorkOrderStatus::Open->value, WorkOrderStatus::InProgress->value])->count(), 'url' => WorkOrderResource::getUrl('index', ['filters' => ['active_orders' => ['isActive' => true]]]), 'icon' => 'heroicon-o-clipboard-document-list'];
            if (Gate::allows(PermissionKey::WorkOrdersReconcile->value)) {
                $cards[] = ['label' => 'OS com divergências pendentes', 'count' => (clone $orders)->whereHas('executionDiscrepancies', fn ($query) => $query->where('status', '<>', 'resolved'))->count(), 'url' => WorkOrderResource::getUrl('index', ['filters' => ['pending_discrepancies' => ['isActive' => true]]]), 'icon' => 'heroicon-o-exclamation-triangle'];
            }
        }
        if (CertificateResource::canViewAny()) {
            foreach ([
                [PermissionKey::CertificatesDraft, 'draft', 'Certificados em elaboração'],
                [PermissionKey::CertificatesReview, 'to_check', 'Certificados para conferir'],
                [PermissionKey::CertificatesApprove, 'my_approval', 'Certificados para aprovar'],
                [PermissionKey::CertificatesPublish, 'approved', 'Certificados para publicar'],
            ] as [$permission, $state, $label]) {
                if (filament()->auth()->user()->hasPermission($permission)) {
                    $cards[] = ['label' => $label, 'count' => CertificateResource::filterWorkflow(CertificateResource::getEloquentQuery(), $state)->count(), 'url' => CertificateResource::getUrl('index', ['filters' => ['workflow' => ['value' => $state]]]), 'icon' => 'heroicon-o-document-check'];
                }
            }
            $cards[] = ['label' => 'Publicações vigentes nos últimos 30 dias', 'count' => CertificateResource::getEloquentQuery()->whereHas('publishedRevision', fn ($revision) => $revision->where('status', 'published')->where('published_at', '>=', now()->subDays(30)))->count(), 'url' => CertificateResource::getUrl('index', ['filters' => ['recent_publications' => ['isActive' => true]]]), 'icon' => 'heroicon-o-check-badge'];
        }

        return $cards;
    }

    public function shortcuts(): array
    {
        $links = [];
        foreach ([ProposalResource::class => 'Propostas', WorkOrderResource::class => 'Ordens de serviço', CertificateResource::class => 'Certificados', AssetResource::class => 'Equipamentos e instrumentos'] as $resource => $label) {
            if ($resource::canViewAny()) {
                $links[] = ['label' => $label, 'url' => $resource::getUrl('index')];
            }
        }
        if (AuditHistory::canAccess()) {
            $links[] = ['label' => 'Auditoria', 'url' => AuditHistory::getUrl()];
        }

        return $links;
    }
}
