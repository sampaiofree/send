<?php

namespace App\Services\Proposals;

use App\Enums\FilePurpose;
use App\Models\DocumentNumber;
use App\Models\ProposalItem;
use App\Models\ProposalRevision;
use App\Models\StoredFile;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Services\Files\PrivateFileContents;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final readonly class ProposalSnapshot
{
    public const CURRENT_TEMPLATE = 'pdf.proposal-v8';

    private const SHEETS = [
        'pdf.proposal-v3' => ['proposal-page', 'sheet-brand'],
        'pdf.proposal-v4' => ['proposal-page-v4', 'sheet-brand'],
        'pdf.proposal-v5' => ['proposal-page-v5', 'sheet-brand-v2'],
        'pdf.proposal-v6' => ['proposal-page-v6', 'sheet-brand-v2'],
        'pdf.proposal-v7' => ['proposal-page-v7', 'sheet-brand-v2'],
        self::CURRENT_TEMPLATE => ['proposal-page-v7', 'sheet-brand-v2'],
    ];

    public static function usesSharedSheet(?string $template): bool
    {
        return isset(self::SHEETS[$template]);
    }

    public function __construct(private TenantContext $context) {}

    public function capture(ProposalRevision $revision, ?DocumentNumber $number, bool $includeLogo = true): array
    {
        $tenant = Tenant::query()->findOrFail($this->context->tenantId());
        $revision->load(['proposal.customer', 'contact', 'location', 'items.service', 'items.assetType', 'items.asset', 'items.location']);
        $settings = TenantSetting::query()->when($includeLogo, fn ($query) => $query->with('logo'))->first();
        $logo = $includeLogo ? $settings?->logo : null;
        if ($logo && ($logo->purpose !== FilePurpose::CompanyLogo || $logo->status !== 'ready' || $logo->customer_id !== null)) {
            throw ValidationException::withMessages(['pdf' => 'Confira o logotipo da empresa nas configurações.']);
        }

        $template = self::CURRENT_TEMPLATE;

        return [
            'template' => $template, 'template_checksum' => self::templateChecksum($template),
            'proposal_id' => $revision->proposal_id, 'revision_id' => $revision->id, 'revision_no' => $revision->revision_no,
            'number_id' => $number?->id, 'number' => $number?->display_number, 'case_number' => $number ? null : $revision->proposal->serviceCase?->display_number,
            'issuer' => $tenant->only('id', 'legal_name', 'trade_name', 'tax_id', 'state_registration', 'email', 'phone', 'address', 'timezone') + [
                'logo' => $logo?->only('id', 'sha256'),
            ],
            'customer' => $revision->proposal->customer->only('id', 'legal_name', 'trade_name', 'tax_id', 'email', 'phones', 'phone') + ['person_type' => $revision->proposal->customer->person_type->value],
            'contact' => $revision->contact?->only('id', 'name', 'email', 'phones', 'phone'),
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

    public static function logo(array $snapshot): ?string
    {
        throw_unless($snapshot['issuer']['id'] === app(TenantContext::class)->tenantId(), InvalidArgumentException::class);
        $logo = null;
        if ($reference = $snapshot['issuer']['logo']) {
            $file = StoredFile::query()->where('purpose', FilePurpose::CompanyLogo)->whereNull('customer_id')->where('status', 'ready')->findOrFail($reference['id']);
            throw_unless(hash_equals($reference['sha256'], $file->sha256), InvalidArgumentException::class);
            $bytes = app(PrivateFileContents::class)->read($file->tenant_id, $file->identifier, $file->disk, $file->storage_key, $file->size_bytes, $file->sha256);
            $image = @imagecreatefromstring($bytes);
            throw_unless($image !== false, InvalidArgumentException::class);
            imagesavealpha($image, true);
            ob_start();
            imagepng($image);
            $logo = base64_encode(ob_get_clean());
            unset($image);
        }

        return $logo;
    }

    private static function plannedLocation(ProposalRevision $revision, ProposalItem $item): array
    {
        [$source, $location] = match (true) {
            $item->planned_mode === 'laboratory' => ['laboratory', null],
            $item->customer_location_id !== null => ['item', $item->location],
            default => ['header', $revision->location],
        };

        return ['location_source' => $source, 'location' => $location?->only('id', 'name', 'code', 'address')];
    }

    public static function paginationScript(?string $template): string
    {
        return $template === 'pdf.proposal-v8' ? 'js/proposal-pagination-v8.js' : 'js/proposal-pagination.js';
    }

    public static function templateChecksum(string $template): string
    {
        if (self::usesSharedSheet($template)) {
            [$page, $brand] = self::SHEETS[$template];
            $sources = [
                'views/'.str_replace('.', '/', $template).'.blade.php',
                "views/pdf/{$page}.blade.php",
                "views/filament/service-cases/{$brand}.blade.php",
                'css/filament/app/proposal-sheet.css',
                self::paginationScript($template),
            ];

            return hash('sha256', implode('', array_map(fn ($file) => hash_file('sha256', resource_path($file)), $sources)));
        }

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
