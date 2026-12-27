<?php

namespace App\Filament\Support;

use Filament\Schemas\Components\Section;

/** Keep the original item schema for validation in both the full form and the row editor. */
final class CaseItemsSection extends Section
{
    public const string TITLE = 'Serviços';

    public function toEmbeddedHtml(): string
    {
        $page = $this->getLivewire();
        if (method_exists($page, 'caseItemsUrl') && ($url = $page->caseItemsUrl())) {
            if (! $page->getErrorBag()->hasAny(['data.items', 'data.items.*'])) {
                return '';
            }

            return view('filament.service-cases.item-errors', ['url' => $url])->render();
        }

        return parent::toEmbeddedHtml();
    }
}
