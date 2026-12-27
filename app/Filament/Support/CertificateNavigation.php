<?php

namespace App\Filament\Support;

use App\Filament\Resources\CertificateResource;
use App\Models\Certificate;
use App\Models\CertificateRevision;
use App\Models\ServiceCase;
use App\Services\Certificates\CertificateWorkQueue;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;

final class CertificateNavigation
{
    /** One form for the entire revision. Fragment links keep unsaved measurements in place. */
    public static function sections(CertificateRevision $revision): array
    {
        $sections = ['geral' => ['Dados gerais', 'heroicon-o-document-text']];
        if ($revision->generation_mode === 'native') {
            $sections += [
                'procedimento' => ['Procedimento', 'heroicon-o-clipboard-document-list'],
                'padroes' => ['Padrões', 'heroicon-o-scale'],
                'resultados' => ['Resultados', 'heroicon-o-table-cells'],
            ];
        } else {
            $sections['importacao'] = ['PDF externo', 'heroicon-o-arrow-up-tray'];
        }

        return $sections + [
            'pdf' => [self::previewLabel($revision), 'heroicon-o-eye'],
            'historico' => ['Revisões e histórico', 'heroicon-o-clock'],
        ];
    }

    public static function previewLabel(CertificateRevision $revision): string
    {
        return $revision->hasHtmlPreview() ? 'Visualizar' : ($revision->status === 'draft' ? 'Prévia PDF' : 'Visualizar PDF');
    }

    public static function register(CertificateRevision $revision, ?ServiceCase $case, array $backLink): void
    {
        $navigation = new NavigationBuilder;
        $navigation->item(NavigationItem::make($backLink[1])
            ->icon('heroicon-o-arrow-left')->extraAttributes(['class' => 'case-back'])->url($backLink[0]));
        $items = [];
        foreach (self::sections($revision) as $key => [$label, $icon]) {
            $items[] = NavigationItem::make($label)->icon($icon)->url('#'.$key)
                ->extraAttributes(['data-certificate-section' => $key]);
        }
        $navigation->group(NavigationGroup::make(new HtmlString(view('filament.certificates.sidebar', compact('revision', 'case'))->render()))
            ->collapsible(false)->extraSidebarAttributes(['class' => 'case-areas certificate-areas'])
            ->items($items));

        request()->attributes->set(self::class, $navigation);
    }

    public static function editorUrl(ListRecords $list, Certificate $certificate, ?int $revision = null): string
    {
        return CertificateResource::getUrl($revision === null ? 'edit' : 'revision', [
            'record' => $certificate,
            'revision' => $revision,
            'origem' => 'certificados',
        ] + self::fromList($list));
    }

    public static function fromList(ListRecords $list): array
    {
        return self::listContext([
            'lista' => $list::getResourcePageName(),
            'search' => $list->getTableSearch(),
            'filters' => $list->tableFilters,
            'page' => $list->getTablePage(),
        ]);
    }

    /** Carry only list controls. The editor resolves the case from the authorized certificate. */
    public static function listContext(array $query): array
    {
        $list = $query['lista'] ?? null;
        $fields = match ($list) {
            'queue', 'unpublished' => ['state.value'],
            'index' => ['customer_id.value', 'origin.value', 'workflow.value', 'recent_publications.isActive'],
            'published' => ['customer_id.value', 'recent_publications.isActive'],
            default => [],
        };
        if (! $fields) {
            return [];
        }

        $context = ['lista' => $list];
        if (is_string($query['search'] ?? null) && filled($query['search'])) {
            $context['search'] = $query['search'];
        }
        foreach ($fields as $field) {
            $value = data_get($query['filters'] ?? [], $field);
            if (is_scalar($value) && filled($value) && $value !== false) {
                Arr::set($context, 'filters.'.$field, $value);
            }
        }
        if ($page = filter_var($query['page'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2]])) {
            $context['page'] = $page;
        }

        return $context;
    }

    public static function backLink(array $context, ?string $caseUrl): array
    {
        $list = Arr::pull($context, 'lista');
        if (in_array($list, ['queue', 'unpublished'], true)
            && (new CertificateWorkQueue(Filament::auth()->user(), $list === 'queue'))->states) {
            return [CertificateResource::getUrl($list, $context), 'Voltar à fila'];
        }
        if (in_array($list, ['index', 'published'], true)) {
            return [CertificateResource::getUrl($list, $context), $list === 'published' ? 'Voltar aos publicados' : 'Voltar aos certificados'];
        }

        return $caseUrl ? [$caseUrl, 'Voltar ao atendimento'] : [CertificateResource::getUrl('index'), 'Voltar aos certificados'];
    }
}
