<?php

namespace App\Services\Proposals;

use App\Enums\FilePurpose;
use App\Models\DocumentNumber;
use App\Models\ProposalItem;
use App\Models\ProposalRevision;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final readonly class ProposalSnapshot
{
    public function __construct(private TenantContext $context) {}

    public function capture(ProposalRevision $revision, ?DocumentNumber $number, bool $includeLogo = true): array
    {
        $tenant = Tenant::query()->findOrFail($this->context->tenantId());
        $revision->load(['proposal.customer', 'contact', 'location', 'items.service', 'items.assetType', 'items.asset', 'items.location']);
        $logo = $includeLogo ? TenantSetting::query()->with('logo')->first()?->logo : null;
        if ($logo && ($logo->purpose !== FilePurpose::CompanyLogo || $logo->status !== 'ready' || $logo->customer_id !== null)) {
            throw ValidationException::withMessages(['pdf' => 'Confira o logotipo da empresa nas configurações.']);
        }

        $template = 'pdf.proposal-v2';

        return [
            'template' => $template, 'template_checksum' => self::templateChecksum($template),
            'proposal_id' => $revision->proposal_id, 'revision_id' => $revision->id, 'revision_no' => $revision->revision_no,
            'number_id' => $number?->id, 'number' => $number?->display_number,
            'issuer' => $tenant->only('id', 'legal_name', 'trade_name', 'tax_id', 'email', 'phone', 'address', 'timezone') + ['logo' => $logo?->only('id', 'sha256')],
            'customer' => $revision->proposal->customer->only('id', 'legal_name', 'trade_name', 'tax_id', 'email', 'phones'),
            'contact' => $revision->contact?->only('id', 'name', 'email', 'phones'),
            'location' => $revision->location?->only('id', 'name', 'address', 'code'),
            'terms' => Arr::except($revision->formData(), ['items', 'default_mode']),
            'totals' => $revision->only('subtotal', 'discount_total', 'grand_total'),
            'items' => $revision->items->map(fn (ProposalItem $item) => $item->only([...ProposalItem::FIELDS, 'id', 'line_no', 'line_total', 'classification_hint']) + [
                'service' => $item->service->only('id', 'code', 'name', 'billing_unit', 'requires_asset', 'requires_document', 'requires_technical_approval'),
                'type' => $item->assetType?->only('id', 'name'),
                'asset' => $item->asset?->only('id', 'internal_code', 'name', 'tag', 'serial_number', 'manufacturer', 'model'),
            ] + self::plannedLocation($revision, $item))->all(),
        ];
    }

    private static function plannedLocation(ProposalRevision $revision, ProposalItem $item): array
    {
        [$source, $location] = match (true) {
            $item->planned_mode === 'laboratory' => ['laboratory', null],
            $item->asset_id !== null => ['asset', $item->location],
            $item->customer_location_id !== null => ['item', $item->location],
            default => ['header', $revision->location],
        };

        return ['location_source' => $source, 'location' => $location?->only('id', 'name', 'code', 'address')];
    }

    public static function templateChecksum(string $template): string
    {
        throw_unless(in_array($template, ['pdf.proposal-commercial-v1', 'pdf.proposal-technical-v1', 'pdf.proposal-v2'], true), InvalidArgumentException::class);

        return hash('sha256', hash_file('sha256', resource_path('views/'.str_replace('.', '/', $template).'.blade.php'))
            .hash_file('sha256', resource_path('views/pdf/proposal-v1.blade.php')));
    }

    public static function hash(array $snapshot): string
    {
        return hash('sha256', json_encode(self::canonical($snapshot), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private static function canonical(array $data): array
    {
        if (! array_is_list($data)) {
            ksort($data);
        }

        return array_map(fn ($value) => is_array($value) ? self::canonical($value) : $value, $data);
    }
}
