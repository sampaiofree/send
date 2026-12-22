<?php

namespace App\Filament\Support;

use App\Enums\ServiceClassification;
use App\Models\CustomerRequest;
use App\Models\ProposalRevision;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Services\Customers\PhoneNumbers;
use App\Services\Proposals\ProposalTotals;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

/** Read-only display of the current case, independent of the archived PDFs. */
final class CaseProposalSheet
{
    public static function data(ServiceCase $case, ?CustomerRequest $request, ?ProposalRevision $revision, array $terms, array $lines): array
    {
        $customer = $case->customer;
        if (! $revision) {
            Gate::authorize('generateProposal', CustomerRequest::class);
            $terms = $request->only('customer_contact_id', 'customer_location_id', 'notes');
            $lines = self::requestLines($request);
        }
        $contact = $terms['customer_contact_id'] ? $customer->contacts()->find($terms['customer_contact_id']) : null;
        $phones = PhoneNumbers::display($contact?->phones ?: $customer->phones, $contact?->phone ?: $customer->phone);
        $assets = $customer->assets()->whereKey(array_filter(array_column($lines, 'asset_id')))->get()->keyBy('id');
        $locations = $customer->locations()->whereKey(array_filter([...array_column($lines, 'customer_location_id'), $terms['customer_location_id']]))->pluck('name', 'id');
        $rows = [];
        foreach ($lines as $index => $line) {
            $asset = $assets->get($line['asset_id'] ?? null);
            $tag = $line['tag'] ?? $asset?->tag;
            $classification = ServiceClassification::tryFrom($line['classification_hint'] ?? '');
            $description = $line['description'] ?? $asset?->name;
            $extra = [$line['technical_instructions'] ?? null, $line['notes'] ?? null];
            if ($tag && ! str_contains(implode(' ', [$description, ...$extra]), $tag)) {
                $description .= ' | TAG: '.$tag;
            }
            if (($line['planned_mode'] ?? null) === 'field') {
                $location = $locations->get($line['customer_location_id'] ?? $terms['customer_location_id']);
                $extra[] = $location ? 'Campo · '.$location : 'Campo';
            }
            if (bccomp($line['discount'] ?? '0', '0', 2) > 0) {
                $extra[] = 'Desconto: '.ProposalTotals::format($line['discount']);
            }
            $amount = ProposalTotals::previewLine($line);
            $rows[] = [
                'item' => $index + 1,
                'quantity' => str_replace('.', ',', rtrim(rtrim(bcadd($line['quantity'], '0', 3), '0'), '.')),
                'description' => implode("\n", array_filter([$description, ...$extra], filled(...))),
                'type' => $classification?->getLabel(),
                'price' => $amount ? substr(ProposalTotals::format($line['unit_price']), 3) : '',
                'total' => $amount ? substr(ProposalTotals::format($line['line_total'] ?? $amount['line_total']), 3) : '',
            ];
        }

        $total = $terms['grand_total'] ?? $revision?->grand_total ?? ($lines ? (ProposalTotals::preview($lines)['grand_total'] ?? null) : null);
        $date = filled($terms['issue_date'] ?? null) ? CarbonImmutable::parse($terms['issue_date']) : null;
        $valid = filled($terms['valid_until'] ?? null) ? CarbonImmutable::parse($terms['valid_until']) : null;
        $days = $date && $valid ? (int) $date->diffInDays($valid) : null;

        return CaseSheetHeader::data() + [
            'contact' => $contact?->name, 'phone' => $phones[0] ?? '', 'email' => $contact?->email ?: $customer->email,
            'date' => $date?->format('d/m/Y'), 'validity' => $days === null ? $valid?->format('d/m/Y') : $days.($days === 1 ? ' dia' : ' dias'),
            'rows' => $rows, 'total' => $total !== null ? ProposalTotals::format($total) : '',
            'terms' => $terms,
        ];
    }

    private static function requestLines(CustomerRequest $request): array
    {
        $services = Service::whereKey($request->items->pluck('service_id')->filter()->all())->get()->keyBy('id');

        return $request->items->map(function ($item) use ($services) {
            $service = $services->get($item->service_id);

            return $item->only('asset_id', 'tag', 'quantity', 'notes', 'planned_mode') + [
                'classification_hint' => $service?->default_classification?->value,
                'description' => $item->description ?: ($service?->commercial_description ?: $service?->name ?? $item->equipment_label),
                'technical_instructions' => implode(' · ', array_filter([$item->measurement_range, $item->calibration_points, $item->execution_location])),
                'unit_price' => $item->negotiated_price ?? $item->suggested_price ?? $service?->suggested_price,
            ];
        })->all();
    }
}
