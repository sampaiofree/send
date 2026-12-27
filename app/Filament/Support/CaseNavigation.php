<?php

namespace App\Filament\Support;

use App\Enums\CustomerRequestStatus;
use App\Filament\Resources\ServiceCaseResource;
use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\ServiceCase;
use App\Models\WorkOrder;
use App\Services\Certificates\CertificateWorkQueue;
use App\Services\ServiceCases\CaseAccess;
use Closure;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\Gate;

final class CaseNavigation
{
    private const ICONS = [
        'fluxo' => 'heroicon-o-arrows-right-left',
        'atendimento' => 'heroicon-o-clipboard-document-list',
        'cliente' => 'heroicon-o-identification',
        'itens' => 'heroicon-o-queue-list',
        'proposta' => 'heroicon-o-document-text',
        'os' => 'heroicon-o-clipboard-document-check',
        'execucao' => 'heroicon-o-wrench-screwdriver',
        'certificados' => 'heroicon-o-document-check',
        'documentos' => 'heroicon-o-document-duplicate',
        'historico' => 'heroicon-o-clock',
    ];

    public static function areas(?CustomerRequest $request, ?Proposal $proposal, ?WorkOrder $order, bool $direct = false): array
    {
        $tabs = CaseAccess::tabs($request, $order, $direct, $proposal);
        $areas = ['fluxo' => 'Fluxo', 'atendimento' => $tabs['atendimento']];
        if (Gate::allows('viewAny', Customer::class)) {
            $areas['cliente'] = 'Cliente';
        }
        $areas['itens'] = 'Equipamentos e serviços';
        if (! $proposal && ! $order && $request?->status === CustomerRequestStatus::Cancelled) {
            return $areas + $tabs;
        }
        if ($proposal || ($request && Gate::allows('generateProposal', CustomerRequest::class))) {
            $areas['proposta'] = 'Proposta';
        }
        if ($order || (! $proposal?->isCancelled() && ($proposal || $request) && Gate::allows('canViewDrafts', WorkOrder::class))) {
            $areas['os'] = 'Ordem de serviço';
        }

        return $areas + $tabs;
    }

    public static function itemSections(array $tabs): array
    {
        return ['servicos' => 'Serviços'] + array_intersect_key($tabs, ['recebimento' => true]);
    }

    /** Jump to the requested block without hiding other fields or splitting validation. */
    public static function editTarget(string $id): Closure
    {
        return static function (Section $section) use ($id): void {
            $section->id($id)->extraAttributes(['tabindex' => '-1', 'class' => 'case-edit-target'], merge: true)
                ->extraAlpineAttributes(['x-init' => <<<'JS'
                    if (location.hash === '#' + $el.id) {
                        $nextTick(() => {
                            $dispatch('expand-section', { id: $el.id })
                            $el.focus({ preventScroll: true })
                            $el.scrollIntoView({ block: 'start' })
                        })
                    }
                    JS], merge: true);
        };
    }

    /**
     * Share only this page's authorized links with the separate Filament sidebar.
     *
     * @param  array<string, string>  $tabs
     */
    public static function register(ServiceCase $case, array $tabs, string $active, ?string $proposalPage = null, bool $canEditProposal = false, bool $showDecision = false, bool $showDelivery = false, ?string $orderPage = null, string $itemSection = 'servicos'): void
    {
        if ($active === 'recebimento') {
            $active = 'itens';
            $itemSection = 'recebimento';
        }
        $items = [];
        foreach ($tabs as $key => $label) {
            if (in_array($key, ['cliente', 'recebimento'], true)) {
                continue;
            }
            $fromProposal = $key === 'atendimento' && $proposalPage === 'informacoes' && $canEditProposal;
            $item = NavigationItem::make($label)
                ->icon(self::ICONS[$key])
                ->activeWhen(fn (): bool => $active === $key)
                ->url(ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => $key, 'retorno' => $fromProposal ? 'proposta' : null]));
            if ($key === 'certificados' && $case->work_order_id) {
                $pending = CertificateWorkQueue::obligations()->where('work_order_id', $case->work_order_id)
                    ->where('customer_id', $case->customer_id)->whereDoesntHave('certificates')->count();
                $item->badge($pending ?: null);
            }
            if ($key === 'atendimento') {
                $pages = [NavigationItem::make('Resumo')
                    ->icon('heroicon-o-document-text')
                    ->activeWhen(fn (): bool => $active === 'atendimento')
                    ->url($item->getUrl())];
                if (isset($tabs['cliente'])) {
                    $pages[] = NavigationItem::make($tabs['cliente'])
                        ->icon(self::ICONS['cliente'])
                        ->activeWhen(fn (): bool => $active === 'cliente')
                        ->url(ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'cliente']));
                }
                $item->childItems($pages);
            }
            if ($key === 'itens' && $active === 'itens') {
                $pages = [];
                foreach (self::itemSections($tabs) as $section => $title) {
                    $pages[] = NavigationItem::make($title)
                        ->icon(match ($section) {
                            'servicos' => 'heroicon-o-clipboard-document-list',
                            'recebimento' => 'heroicon-o-inbox-arrow-down',
                        })
                        ->activeWhen(fn (): bool => $itemSection === $section)
                        ->url(ServiceCaseResource::itemsUrl($case, $section));
                }
                $item->childItems($pages);
            }
            if ($fromProposal) {
                $item->extraAttributes(['data-proposal-destination' => 'atendimento']);
            }
            if ($key === 'proposta' && $proposalPage !== null) {
                $item->childItems(self::proposalPages($case, $proposalPage, $canEditProposal, $showDecision, $showDelivery));
            }
            if ($key === 'os' && $orderPage !== null) {
                $item->childItems([
                    NavigationItem::make('Informações')->icon('heroicon-o-clipboard-document-list')
                        ->activeWhen(fn (): bool => $orderPage === 'informacoes')
                        ->url(ServiceCaseResource::orderUrl($case, 'informacoes')),
                    NavigationItem::make('Visualizar')->icon('heroicon-o-eye')
                        ->activeWhen(fn (): bool => $orderPage === 'visualizar')
                        ->url(ServiceCaseResource::orderUrl($case, 'visualizar')),
                ]);
            }
            $items[] = $item;
        }

        $navigation = (new NavigationBuilder)
            ->item(NavigationItem::make('Voltar aos atendimentos')
                ->icon('heroicon-o-arrow-left')
                ->extraAttributes(['class' => 'case-back'])
                ->url(ServiceCaseResource::getUrl('index', session(ServiceCaseResource::listKey(), []))))
            ->group(NavigationGroup::make('Atendimento #'.$case->display_number)
                ->collapsible(false)
                ->extraSidebarAttributes(['class' => 'case-areas'])
                ->items($items));

        request()->attributes->set(self::class, $navigation);
    }

    /** @return list<NavigationItem> */
    private static function proposalPages(ServiceCase $case, string $active, bool $canEdit, bool $showDecision, bool $showDelivery): array
    {
        $url = fn (string $page) => ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'proposta', 'subaba' => $page]);
        $pages = [];
        if ($canEdit) {
            $pages[] = NavigationItem::make('Informações')
                ->icon('heroicon-o-pencil-square')
                ->activeWhen(fn (): bool => $active === 'informacoes')
                ->extraAttributes(['data-proposal-information' => true])
                ->url($url('informacoes'));
        }
        $pages[] = NavigationItem::make('Visualizar')
            ->icon('heroicon-o-eye')
            ->activeWhen(fn (): bool => $active === 'visualizar')
            ->extraAttributes(['data-proposal-preview' => true])
            ->url($url('visualizar'));
        if ($showDelivery) {
            $cancelled = $case->proposal->isCancelled();
            $pages[] = NavigationItem::make($cancelled ? 'Histórico de envios' : 'Enviar ao cliente')
                ->icon($cancelled ? 'heroicon-o-clock' : 'heroicon-o-paper-airplane')
                ->activeWhen(fn (): bool => $active === 'enviar')
                ->extraAttributes(['data-proposal-delivery' => true])
                ->url($url('enviar'));
        }
        if ($showDecision) {
            $pages[] = NavigationItem::make('Resposta do cliente')
                ->icon('heroicon-o-chat-bubble-left-ellipsis')
                ->activeWhen(fn (): bool => $active === 'resposta')
                ->extraAttributes(['data-proposal-response' => true])
                ->url($url('resposta'));
        }

        return $pages;
    }
}
