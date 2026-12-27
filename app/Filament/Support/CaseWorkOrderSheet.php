<?php

namespace App\Filament\Support;

use App\Enums\ServiceClassification;
use App\Models\AssetType;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\WorkOrder;
use App\Models\WorkOrderRevision;
use App\Services\Customers\PhoneNumbers;
use App\Services\PlannedMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

/** Operational fields only. Opening the sheet never creates a plan or assigns a number. */
final class CaseWorkOrderSheet
{
    public static function data(ServiceCase $case, WorkOrder $order, WorkOrderRevision $revision, ?string $draftReviewer = null): array
    {
        Gate::authorize('view', $order);
        $data = $revision->snapshot ?? ($revision->only(WorkOrderRevision::FIELDS) + ['items' => $revision->items->toArray()]);

        $header = CaseSheetHeader::data();
        if ($revision->snapshot !== null) {
            $header['issuer'] = clone $header['issuer'];
            $header['issuer']->state_registration = $data['tenant']['state_registration'] ?? null;
        }
        $customer = $case->customer;
        $contact = $data['contact'] ?? null;
        if ($revision->snapshot === null && ($data['customer_contact_id'] ?? null)) {
            $contact = $customer->contacts()->find($data['customer_contact_id']);
        }
        $phones = PhoneNumbers::display(($contact['phones'] ?? null) ?: $customer->phones, $contact['phone'] ?? $customer->phone);
        $lines = $data['items'];
        $defaultLocation = $data['default_location_id'] ?? $data['customer_location_id'] ?? null;
        $services = Service::whereKey(array_filter(array_column($lines, 'service_id')))->get()->keyBy('id');
        $assets = $customer->assets()->whereKey(array_filter(array_column($lines, 'asset_id')))->get()->keyBy('id');
        $siteIds = [$defaultLocation, ...array_column($lines, 'customer_location_id')];
        $sites = $customer->locations()->whereKey(array_filter($siteIds))->get()->keyBy('id');
        $siteNames = $sites->pluck('name', 'id');
        $types = AssetType::whereKey(array_filter(array_column($lines, 'asset_type_id')))->pluck('name', 'id');
        $places = [];
        $rows = [];
        foreach ($lines as $line) {
            $service = $services->get($line['service_id'] ?? null);
            $asset = $assets->get($line['asset_id'] ?? null);
            $name = $line['service']['name'] ?? $service?->name;
            $type = $line['type']['name'] ?? $types->get($line['asset_type_id'] ?? null);
            $instrument = $line['asset']['name'] ?? $line['type']['name'] ?? $asset?->name ?? $type ?? $line['equipment_label'] ?? null;
            $tag = $line['asset']['tag'] ?? $line['tag'] ?? $asset?->tag;
            $classification = array_key_exists('classification_hint', $line)
                ? ServiceClassification::tryFrom($line['classification_hint'] ?? '') : $service?->default_classification;
            $mode = $line['planned_mode'] ?? null;
            $site = CaseItemRows::siteName($line, $data, $siteNames);
            $place = match ($mode) {
                'laboratory' => 'Instalações permanentes ('.($line['location']['name'] ?? $header['issuer']->getFilamentName()).')',
                'field' => $site ?? PlannedMode::OPTIONS[$mode],
                default => null,
            };
            $places[] = $place;
            $details = array_filter([
                $line['measurement_range'] ?? null, $line['calibration_points'] ?? null,
                $line['technical_instructions'] ?? null, $line['notes'] ?? null,
            ], filled(...));
            $description = $line['description'] ?? null;
            if (filled($description) && ! in_array($description, [$name, $instrument], true)) {
                array_unshift($details, $description);
            }
            if (filled($tag) && ! str_contains(implode(' ', $details), $tag)) {
                $details[] = 'TAG: '.$tag;
            }
            $rows[] = [
                'quantity' => str_replace('.', ',', rtrim(rtrim(bcadd($line['quantity'], '0', 3), '0'), '.')),
                'service' => $name, 'type' => $classification?->getLabel(), 'instrument' => $instrument, 'tag' => $tag,
                'placeLabel' => CaseItemRows::placeLabel($mode, $site),
                'detailGroups' => CaseItemRows::detailGroups($line, [
                    'name' => $line['asset']['name'] ?? ($revision->snapshot === null ? $asset?->name : null) ?? $line['equipment_label'] ?? null,
                    'type' => $type,
                    'tag' => $line['asset']['tag'] ?? $line['tag'] ?? ($revision->snapshot === null ? $asset?->tag : null),
                    'serial' => $line['asset']['serial_number'] ?? ($revision->snapshot === null ? $asset?->serial_number : null),
                    'code' => $line['asset']['internal_code'] ?? ($revision->snapshot === null ? $asset?->internal_code : null),
                ], [
                    'name' => $name,
                    'classification' => $classification?->getLabel(),
                    'mode' => $mode,
                    'site' => $mode === 'laboratory' ? $place : $site,
                    'quantity' => $line['quantity'],
                ]),
                'details' => implode(' | ', array_unique($details)), 'place' => $place,
            ];
        }

        $locations = array_values(array_unique(array_filter($places)));
        $authorizedBy = $data['authorization']['authorized_by_name'] ?? null;
        if ($revision->snapshot === null && $order->latestCommercialAcceptance?->latestApplication?->work_order_revision_id === $revision->id) {
            $authorizedBy = $order->latestCommercialAcceptance->decision->authorized_by_name;
        }

        return $header + [
            'number' => $order->number?->display_number ?? $case->display_number,
            'customer' => $data['customer']['legal_name'] ?? $customer->legal_name,
            'taxId' => $data['customer']['tax_id'] ?? $customer->tax_id,
            'customerAddress' => CaseSheetHeader::address($data['location']['effective_address'] ?? $sites->get($defaultLocation)?->address ?? $customer->primaryLocation?->address),
            'contact' => implode('   |   ', array_filter([$contact['name'] ?? null, $phones[0] ?? null])),
            'email' => $contact['email'] ?? $customer->email,
            'location' => count($locations) > 1 ? 'Conforme os itens' : ($locations[0] ?? ''),
            'multipleLocations' => count($locations) > 1,
            'entry' => $case->created_at->timezone($header['issuer']->timezone)->format('d/m/Y'),
            'delivery' => filled($data['expected_delivery_date'] ?? null) ? CarbonImmutable::parse($data['expected_delivery_date'])->format('d/m/Y') : '',
            'reviewer' => $revision->snapshot === null ? $draftReviewer : ($data['reviewer_name'] ?? null),
            'purchaseOrder' => $data['purchase_order_reference'] ?? null, 'authorizedBy' => $authorizedBy,
            'notes' => $data['notes'] ?? null, 'rows' => $rows,
        ];
    }
}
