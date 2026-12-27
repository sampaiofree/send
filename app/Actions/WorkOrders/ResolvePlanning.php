<?php

namespace App\Actions\WorkOrders;

use App\Enums\AssetStatus;
use App\Enums\PermissionKey;
use App\Enums\ServiceExecutionMode;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Customer;
use App\Models\Service;
use App\Models\TenantMembership;
use App\Models\WorkOrderRevision;
use App\Models\WorkOrderRevisionItem;
use App\Services\Authorization\PermissionResolver;
use App\Services\Locations\ExecutionLocation;
use App\Services\PlannedMode;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

// Resolve all references again under the tenant lock, including at release.
final readonly class ResolvePlanning
{
    public function __construct(private TenantContext $context, private PermissionResolver $permissions) {}

    public function execute(array $input, bool $release, ?WorkOrderRevision $existing = null): array
    {
        $required = $release ? 'required' : 'nullable';
        $id = ['nullable', 'integer', 'min:1'];
        $text = ['nullable', 'string', 'max:10000'];
        Validator::make($input, [
            'tenant_id' => 'missing',
            'customer_id' => 'required|integer|min:1', 'direct_reason' => 'required|string|max:10000',
            'coordinator_membership_id' => [$required, 'integer', 'min:1'],
            'customer_contact_id' => $id, 'default_location_id' => $id, 'default_location_kind' => 'nullable|in:own_laboratory,customer_location,other', 'default_location_name' => 'nullable|string|max:255', 'scope' => [$required, 'string', 'max:10000'],
            'expected_start_date' => 'nullable|date_format:Y-m-d', 'expected_delivery_date' => 'nullable|date_format:Y-m-d',
            'purchase_order_reference' => 'nullable|string|max:120', 'notes' => $text,
            'items' => [$release ? 'required' : 'sometimes', 'array', 'list'],
            'items.*' => 'array', 'items.*.id' => [...$id, 'distinct'], 'items.*.service_id' => 'required|integer|min:1',
            'items.*.asset_id' => $id, 'items.*.asset_type_id' => $id, 'items.*.customer_location_id' => $id, 'items.*.location_kind' => 'nullable|in:inherit,asset_unlocated,own_laboratory,customer_location,other', 'items.*.location_name' => 'nullable|string|max:255',
            'items.*.description' => $text, 'items.*.notes' => $text,
            'items.*.link_ids' => 'sometimes|array|list',
            'items.*.link_ids.*' => 'required|integer|min:1',
            'items.*.quantity' => ['required', 'regex:/^[0-9]{1,9}(\.[0-9]{1,3})?$/D', 'numeric', 'gt:0'],
            'default_mode' => 'nullable|in:field,laboratory',
            'items.*.mode_override' => 'nullable|in:field,laboratory',
            'items.*.planned_mode' => 'nullable|in:field,laboratory',
        ], [
            'items.required' => 'Inclua ao menos um item antes de liberar.',
            'coordinator_membership_id.required' => 'Indique o responsável pela OS.',
            'scope.required' => 'Informe o escopo do serviço.',
            'items.*.quantity.regex' => 'Informe até nove dígitos e três casas decimais.',
            'items.*.quantity.gt' => 'Informe uma quantidade positiva com até três casas decimais.',
        ])->validate();
        $customer = Customer::query()->where('active', true)->lockForUpdate()->find($input['customer_id']) ?? $this->invalid('customer_id');
        $revision = array_replace(array_fill_keys(WorkOrderRevision::FIELDS, null), Arr::only($input, WorkOrderRevision::FIELDS));
        if ($revision['expected_start_date'] && $revision['expected_delivery_date'] && $revision['expected_start_date'] > $revision['expected_delivery_date']) {
            $this->invalid('expected_delivery_date', 'A entrega deve ocorrer a partir do início previsto.');
        }
        $coordinator = isset($input['coordinator_membership_id']) ? $this->coordinator((int) $input['coordinator_membership_id']) : null;
        $contact = $revision['customer_contact_id'] ? ($customer->contacts()->where('active', true)->lockForUpdate()->find($revision['customer_contact_id']) ?? $this->invalid('customer_contact_id')) : null;
        $lines = collect($input['items'] ?? []);
        if ($revision['default_location_kind'] && $revision['default_location_kind'] !== 'customer_location') {
            $revision['default_location_id'] = null;
        }
        if ($revision['default_location_kind'] !== 'other') {
            $revision['default_location_name'] = null;
        }
        $lines = $lines->map(function ($line) {
            if (filled($line['location_kind'] ?? null) && $line['location_kind'] !== 'customer_location') {
                $line['customer_location_id'] = null;
            }
            if (($line['location_kind'] ?? null) !== 'other') {
                $line['location_name'] = null;
            }

            return $line;
        });
        $commercial = $existing?->exists && $existing->workOrder->source_proposal_id;
        $previous = $commercial ? $existing->items->keyBy('id') : null;
        $locations = $customer->locations()->with('customer.primaryLocation')->whereKey($lines->pluck('customer_location_id')->push($revision['default_location_id'])->filter()->all())->lockForUpdate()->get()->keyBy('id');
        $location = $revision['default_location_id'] ? ($locations->get($revision['default_location_id']) ?? $this->invalid('default_location_id')) : null;
        if ($location && ! $location->active && (! $commercial || $existing->default_location_id !== $location->id)) {
            $this->invalid('default_location_id');
        }
        $defaultSnapshot = ExecutionLocation::snapshot($revision['default_location_kind'], $location, $revision['default_location_name'], $this->context->tenant(), 'default_location_kind');
        $services = Service::query()->where('active', true)->whereKey($lines->pluck('service_id')->all())->with(['assetTypeLinks' => fn ($q) => $q->lockForUpdate()])->lockForUpdate()->get()->keyBy('id');
        $assets = Asset::query()->where('customer_id', $customer->id)->where('status', AssetStatus::Active)->whereKey($lines->pluck('asset_id')->filter()->all())->lockForUpdate()->get()->keyBy('id');
        $types = AssetType::query()->where('active', true)->whereKey($lines->pluck('asset_type_id')->concat($assets->pluck('asset_type_id'))->concat($services->map->soleAssetTypeId())->filter()->all())->lockForUpdate()->get()->keyBy('id');

        $items = [];
        foreach ($lines as $i => $line) {
            $originalLine = $line;
            $line = array_replace(array_fill_keys(WorkOrderRevisionItem::FIELDS, null), Arr::only($line, [...WorkOrderRevisionItem::FIELDS, 'id']));
            $service = $services->get($line['service_id']) ?? $this->invalid("items.$i.service_id");
            $asset = $line['asset_id'] ? ($assets->get($line['asset_id']) ?? $this->invalid("items.$i.asset_id")) : null;
            $typeId = $asset?->asset_type_id ?? $line['asset_type_id'] ?? $service?->soleAssetTypeId();
            $type = $types->get($typeId);
            $target = $asset ? 'asset_id' : 'asset_type_id';
            if ((! $type && $typeId) || ($asset && $line['asset_type_id'] && (int) $line['asset_type_id'] !== $typeId)
                || ($type && ! $service->acceptsAssetType($typeId))) {
                $this->invalid("items.$i.$target", 'Selecione um equipamento ou tipo ativo compatível com o serviço.');
            }
            if ((($type || $service->requires_asset) && ! preg_match('/^\d+(\.0+)?$/D', (string) $line['quantity'])) || ($asset && (int) $line['quantity'] !== 1)) {
                $this->invalid("items.$i.quantity", $asset ? 'Use quantidade 1 para equipamento identificado.' : 'Informe uma quantidade inteira de equipamentos.');
            }
            $mode = $service->execution_modes;
            $line['planned_mode'] = PlannedMode::line($mode, $input['default_mode'] ?? null, $originalLine, $i)['planned_mode'];
            if (! $line['planned_mode'] || ($mode !== ServiceExecutionMode::Both && $line['planned_mode'] !== $mode->value)) {
                $this->invalid("items.$i.planned_mode", 'Escolha uma modalidade atendida por este serviço.');
            }
            $local = $line['customer_location_id'] ? ($locations->get($line['customer_location_id']) ?? $this->invalid("items.$i.customer_location_id")) : null;
            $kind = $line['location_kind'];
            $original = $previous?->get($line['id'] ?? null);
            if ($local && ! $local->active && ($original?->customer_location_id !== $local->id || $original->asset_id !== $asset?->id)) {
                $this->invalid("items.$i.customer_location_id");
            }
            if ($kind === 'asset_unlocated' && (! $asset || $line['planned_mode'] !== 'field'
                || $original?->location_kind !== $kind || $original->asset_id !== $asset->id)) {
                $this->invalid("items.$i.location_kind", 'Selecione um local previsto para este item.');
            }
            $localSnapshot = $kind === 'inherit' || ($kind === null && ! $local)
                ? $defaultSnapshot
                : ExecutionLocation::snapshot($kind, $local, $line['location_name'], $this->context->tenant(), "items.$i.location_kind");
            if (($kind || $revision['default_location_kind']) && $localSnapshot) {
                $effectiveKind = $localSnapshot['kind'];
                if (($effectiveKind === 'own_laboratory' && $line['planned_mode'] !== 'laboratory') || ($effectiveKind === 'customer_location' && $line['planned_mode'] !== 'field')) {
                    $this->invalid("items.$i.location_kind", 'Escolha um local compatível com a modalidade do item.');
                }
            }
            $line['asset_type_id'] = $type?->id;
            $line['description'] = filled($line['description']) ? $line['description'] : $service->name;
            $items[] = $line + ['classification_hint' => $original?->source_proposal_item_id && (int) $line['service_id'] === $original->service_id
                    ? $original->classification_hint : $service->default_classification?->value,
                'service' => $service->only('id', 'code', 'name', 'billing_unit', 'requires_asset', 'requires_document', 'requires_technical_approval', 'default_classification'),
                'asset' => $asset?->only('id', 'internal_code', 'name', 'tag', 'serial_number', 'manufacturer', 'model'),
                'type' => $type?->only('id', 'name'), 'location' => $localSnapshot];
        }

        return $revision + [
            'tenant' => $this->context->tenant()->only('id', 'legal_name', 'trade_name', 'state_registration', 'timezone'),
            'customer' => $customer->only('id', 'internal_code', 'legal_name', 'trade_name', 'tax_id'),
            'contact' => $contact?->only('id', 'name', 'phones', 'email'), 'location' => $defaultSnapshot,
            'coordinator_membership_id' => $coordinator?->id, 'coordinator' => $coordinator?->user->name,
            'direct_reason' => $input['direct_reason'], 'items' => $items,
        ];
    }

    public function coordinator(int $membershipId): TenantMembership
    {
        $member = $this->permissions->membersWith(PermissionKey::WorkOrdersManage)
            ->with(['user' => fn ($query) => $query->whereNull('disabled_at')->lockForUpdate()])
            ->lockForUpdate()->find($membershipId);
        if (! $member?->user) {
            $this->invalid('coordinator_membership_id', 'Selecione o proprietário ou uma pessoa ativa com a permissão Preparar ordens de serviço.');
        }

        return $member;
    }

    private function invalid(string $field, string $message = 'Selecione um registro ativo e disponível para esta OS.'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
