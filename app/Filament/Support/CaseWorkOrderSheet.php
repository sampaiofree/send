<?php

namespace App\Filament\Support;

use App\Enums\ServiceClassification;
use App\Models\AssetType;
use App\Models\CustomerRequest;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\WorkOrder;
use App\Models\WorkOrderRevision;
use App\Services\Customers\PhoneNumbers;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

/** Operational fields only. Opening the sheet never creates a plan or assigns a number. */
final class CaseWorkOrderSheet
{
    public static function data(ServiceCase $case, ?CustomerRequest $request, ?WorkOrder $order, ?WorkOrderRevision $revision, array $commercial): array
    {
        if ($order) {
            Gate::authorize('view', $order);
            $data = $revision->snapshot ?? ($revision->only(WorkOrderRevision::FIELDS) + ['items' => $revision->items->toArray()]);
        } else {
            Gate::authorize('canViewDrafts', WorkOrder::class);
            $data = $commercial ?: ($request->only('customer_contact_id', 'customer_location_id') + ['items' => $request->items->toArray()]);
        }

        $header = CaseSheetHeader::data();
        $customer = $case->customer;
        $contact = $data['contact'] ?? null;
        if (! $revision?->snapshot && ($data['customer_contact_id'] ?? null)) {
            $contact = $customer->contacts()->find($data['customer_contact_id']);
        }
        $phones = PhoneNumbers::display(($contact['phones'] ?? null) ?: $customer->phones, $contact['phone'] ?? $customer->phone);
        $lines = $data['items'];
        $defaultLocation = $data['default_location_id'] ?? $data['customer_location_id'] ?? null;
        $services = Service::whereKey(array_filter(array_column($lines, 'service_id')))->get()->keyBy('id');
        $assets = $customer->assets()->whereKey(array_filter(array_column($lines, 'asset_id')))->get()->keyBy('id');
        $siteIds = [$defaultLocation, ...array_column($lines, 'customer_location_id'), ...$assets->pluck('customer_location_id')];
        $sites = $customer->locations()->whereKey(array_filter($siteIds))->get()->keyBy('id');
        $types = AssetType::whereKey(array_filter(array_column($lines, 'asset_type_id')))->pluck('name', 'id');
        $places = [];
        $rows = [];
        foreach ($lines as $line) {
            $service = $services->get($line['service_id'] ?? null);
            $asset = $assets->get($line['asset_id'] ?? null);
            $name = $line['service']['name'] ?? $service?->name;
            $instrument = $line['asset']['name'] ?? $line['type']['name'] ?? $asset?->name ?? $types->get($line['asset_type_id'] ?? null) ?? $line['equipment_label'] ?? null;
            $tag = $line['asset']['tag'] ?? $line['tag'] ?? $asset?->tag;
            $classification = array_key_exists('classification_hint', $line)
                ? ServiceClassification::tryFrom($line['classification_hint'] ?? '') : $service?->default_classification;
            $mode = $line['planned_mode'] ?? null;
            $siteId = ! $order && $asset ? $asset->customer_location_id : ($line['customer_location_id'] ?? $defaultLocation);
            $place = match ($mode) {
                'laboratory' => 'Instalações permanentes ('.($line['location']['name'] ?? $header['issuer']->getFilamentName()).')',
                'field' => ($line['location_kind'] ?? null) === 'asset_unlocated' ? 'Campo' :
                    ($line['location']['name'] ?? $line['location_name'] ?? $line['execution_location'] ?? $sites->get($siteId)?->name ?? $data['default_location_name'] ?? 'Campo'),
                default => null,
            };
            $places[] = $place;
            $details = array_filter([
                $line['measurement_range'] ?? null, $line['calibration_points'] ?? null,
                $line['technical_instructions'] ?? null, $order ? ($line['notes'] ?? null) : null,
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
                'service' => $name, 'type' => $classification?->getLabel(), 'instrument' => $instrument,
                'details' => implode(' | ', array_unique($details)), 'place' => $place,
            ];
        }

        $locations = array_values(array_unique(array_filter($places)));
        $authorizedBy = $data['authorization']['authorized_by_name'] ?? null;
        if ($order && ! $revision->snapshot && $order->latestCommercialAcceptance?->latestApplication?->work_order_revision_id === $revision->id) {
            $authorizedBy = $order->latestCommercialAcceptance->decision->authorized_by_name;
        }

        return $header + [
            'number' => $order?->number?->display_number ?? $case->display_number,
            'customer' => $data['customer']['legal_name'] ?? $customer->legal_name,
            'taxId' => $data['customer']['tax_id'] ?? $customer->tax_id,
            'customerAddress' => CaseSheetHeader::address($data['location']['effective_address'] ?? $sites->get($defaultLocation)?->address ?? $customer->primaryLocation?->address),
            'contact' => implode('   |   ', array_filter([$contact['name'] ?? null, $phones[0] ?? null])),
            'email' => $contact['email'] ?? $customer->email,
            'location' => count($locations) > 1 ? 'Conforme os itens' : ($locations[0] ?? ''),
            'multipleLocations' => count($locations) > 1,
            'entry' => $case->created_at->timezone($header['issuer']->timezone)->format('d/m/Y'),
            'delivery' => filled($data['expected_delivery_date'] ?? null) ? CarbonImmutable::parse($data['expected_delivery_date'])->format('d/m/Y') : '',
            'purchaseOrder' => $data['purchase_order_reference'] ?? null, 'authorizedBy' => $authorizedBy,
            'notes' => $order ? ($data['notes'] ?? null) : null, 'rows' => $rows,
        ];
    }
}
