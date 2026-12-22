<?php

namespace App\Filament\Support;

use App\Models\CustomerRequest;
use Filament\Schemas\Components\Section;

/** Keep the original item schema for validation in both the full form and the row editor. */
final class CaseItemsSection extends Section
{
    public function toEmbeddedHtml(): string
    {
        $page = $this->getLivewire();
        if (! empty($page->proposalCaseId)) {
            // Before conversion the locked source request determines the customer.
            $source = $page->getRecord() ?? CustomerRequest::query()->findOrFail($page->sourceRequestId);

            return view('filament.service-cases.items-table', [
                'editable' => true,
                'editor' => $page,
                'source' => $source,
                'customer' => $source->customer,
                'saveWithProposal' => true,
            ])->render();
        }

        if (method_exists($page, 'caseItemsUrl') && ($url = $page->caseItemsUrl())) {
            if (! $page->getErrorBag()->hasAny(['data.items', 'data.items.*'])) {
                return '';
            }

            return view('filament.service-cases.item-errors', ['url' => $url])->render();
        }

        return parent::toEmbeddedHtml();
    }
}
