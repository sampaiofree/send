<?php

namespace App\Filament\Support;

use App\Enums\CustomerRequestStatus;
use App\Filament\Resources\ServiceCaseResource;
use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\ServiceCase;
use App\Models\WorkOrder;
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
        'itens' => 'heroicon-o-queue-list',
        'proposta' => 'heroicon-o-document-text',
        'os' => 'heroicon-o-clipboard-document-check',
        'recebimento' => 'heroicon-o-inbox-arrow-down',
        'execucao' => 'heroicon-o-wrench-screwdriver',
        'certificados' => 'heroicon-o-document-check',
        'documentos' => 'heroicon-o-document-duplicate',
        'historico' => 'heroicon-o-clock',
    ];

    public static function areas(?CustomerRequest $request, ?Proposal $proposal, ?WorkOrder $order, bool $direct = false): array
    {
        $tabs = CaseAccess::tabs($request, $order, $direct);
        $areas = ['fluxo' => 'Fluxo', 'atendimento' => $tabs['atendimento'], 'itens' => 'Itens'];
        if (! $proposal && ! $order && $request?->status === CustomerRequestStatus::Cancelled) {
            return $areas + $tabs;
        }
        if ($proposal || ($request && Gate::allows('generateProposal', CustomerRequest::class))) {
            $areas['proposta'] = 'Proposta';
        }
        if ($order || (($proposal || $request) && Gate::allows('canViewDrafts', WorkOrder::class))) {
            $areas['os'] = 'Ordem de serviço';
        }

        return $areas + $tabs;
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
    public static function register(ServiceCase $case, array $tabs, string $active): void
    {
        $items = [];
        foreach ($tabs as $key => $label) {
            $items[] = NavigationItem::make($label)
                ->icon(self::ICONS[$key])
                ->activeWhen(fn (): bool => $active === $key)
                ->url(ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => $key]));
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
}
