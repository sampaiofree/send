<?php

namespace App\Actions\Proposals;

use App\Enums\AssetStatus;
use App\Enums\ProposalModelType;
use App\Enums\ServiceExecutionMode;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Customer;
use App\Models\ProposalItem;
use App\Models\ProposalRevision;
use App\Models\Service;
use App\Services\PlannedMode;
use App\Services\Proposals\ProposalTotals;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ResolveProposalDraft
{
    public function execute(array $input): array
    {
        if (is_array($input['items'] ?? null)) {
            $input['items'] = array_values($input['items']);
        }
        $rules = [
            'customer_id' => 'required|integer|min:1', 'tenant_id' => 'missing', 'status' => 'missing', 'document_number_id' => 'missing',
            'customer_contact_id' => 'nullable|integer|min:1', 'customer_location_id' => 'nullable|integer|min:1',
            'issue_date' => 'nullable|date_format:Y-m-d', 'valid_until' => 'nullable|date_format:Y-m-d',
            'purchase_order_reference' => 'nullable|string|max:120',
            'items' => 'required|array|max:100',
            'items.*.id' => 'nullable|integer|min:1|distinct',
            'items.*.tenant_id' => 'missing', 'items.*.customer_id' => 'missing', 'items.*.proposal_revision_id' => 'missing',
            'items.*.service_id' => 'required|integer|min:1',
            'items.*.asset_type_id' => 'nullable|integer|min:1',
            'items.*.asset_id' => 'nullable|integer|min:1',
            'items.*.customer_location_id' => 'nullable|integer|min:1',
            'default_mode' => 'nullable|in:field,laboratory',
            'items.*.mode_override' => 'nullable|in:field,laboratory',
            'items.*.planned_mode' => 'nullable|in:field,laboratory',
            'items.*.description' => 'nullable|string|max:10000',
            'items.*.notes' => 'nullable|string|max:10000',
            'items.*.technical_instructions' => 'nullable|string|max:10000',
            'items.*.quantity' => ['required', 'regex:'.ProposalTotals::QUANTITY_PATTERN, 'numeric', 'gt:0'],
            'items.*.unit_price' => ['required', 'regex:'.ProposalTotals::MONEY_PATTERN],
            'items.*.discount' => ['nullable', 'regex:'.ProposalTotals::MONEY_PATTERN],
        ];
        foreach (['payment_terms', 'delivery_terms', 'freight_terms', 'billing_instructions', 'technical_scope', 'supplier_responsibilities', 'customer_responsibilities', 'commercial_conditions', 'notes'] as $field) {
            $rules[$field] = 'nullable|string|max:10000';
        }
        $data = Validator::make($input, $rules, [
            'items.required' => 'Inclua pelo menos um item na proposta.',
            'items.*.quantity.regex' => 'Informe até nove dígitos e três casas decimais.',
            'items.*.quantity.gt' => 'Informe uma quantidade positiva.',
            'items.*.unit_price.regex' => 'Informe um preço não negativo com até duas casas decimais.',
            'items.*.discount.regex' => 'Informe um desconto não negativo com até duas casas decimais.',
        ])->validate();

        $customer = Customer::query()->where('active', true)->lockForUpdate()->find($data['customer_id']) ?? $this->invalid('customer_id');
        $revision = array_replace(array_fill_keys(ProposalRevision::FIELDS, null), Arr::only($data, [...ProposalRevision::FIELDS, 'default_mode']));
        foreach (['supplier_responsibilities', 'customer_responsibilities'] as $field) {
            if (blank($revision[$field])) {
                $revision[$field] = null;
            }
        }
        $revision['model_type'] = ProposalModelType::forResponsibilities(
            $revision['supplier_responsibilities'], $revision['customer_responsibilities'],
        )->value;
        if ($revision['issue_date'] && $revision['valid_until'] && $revision['valid_until'] < $revision['issue_date']) {
            $this->invalid('valid_until', 'A validade deve ser igual ou posterior à data da proposta.');
        }
        if ($revision['customer_contact_id']) {
            $contact = $customer->contacts()->where('active', true)->lockForUpdate()->find($revision['customer_contact_id']) ?? $this->invalid('customer_contact_id');
            $revision['customer_contact_id'] = $contact->id;
        }

        $lines = collect($data['items']);
        $locations = $customer->locations()->where('active', true)->whereKey($lines->pluck('customer_location_id')->push($revision['customer_location_id'])->filter()->all())->lockForUpdate()->get()->keyBy('id');
        if ($revision['customer_location_id']) {
            $revision['customer_location_id'] = ($locations->get($revision['customer_location_id']) ?? $this->invalid('customer_location_id'))->id;
        }
        $services = Service::query()->where('active', true)->whereKey($lines->pluck('service_id')->all())->with('assetTypeLinks')->lockForUpdate()
            ->get(['id', 'name', 'commercial_description', 'execution_modes', 'compatibility_mode', 'requires_asset', 'default_classification'])->keyBy('id');
        $assets = Asset::query()->where('customer_id', $customer->id)->where('status', AssetStatus::Active)->whereKey($lines->pluck('asset_id')->filter()->all())->lockForUpdate()->get()->keyBy('id');
        $types = AssetType::query()->where('active', true)->whereKey($lines->pluck('asset_type_id')->concat($assets->pluck('asset_type_id'))->filter()->all())->lockForUpdate()->get()->keyBy('id');

        $items = [];
        $amounts = [];
        foreach ($lines as $index => $line) {
            $originalLine = $line;
            $line = array_replace(array_fill_keys(ProposalItem::FIELDS, null), Arr::only($line, [...ProposalItem::FIELDS, 'id']));
            $service = $services->get($line['service_id']) ?? $this->invalid("items.$index.service_id");
            $asset = $line['asset_id'] ? ($assets->get($line['asset_id']) ?? $this->invalid("items.$index.asset_id")) : null;
            $typeId = $asset?->asset_type_id ?? $line['asset_type_id'];
            $type = $types->get($typeId);
            if ((! $type && ($service->requires_asset || $typeId)) || ($asset && $line['asset_type_id'] && (int) $line['asset_type_id'] !== $typeId)
                || ($type && ! $service->acceptsAssetType($type->id))) {
                $this->invalid("items.$index.asset_type_id", 'Selecione um tipo ou equipamento ativo compatível com o serviço.');
            }
            $quantity = bcadd((string) $line['quantity'], '0', 3);
            if (($type && bccomp($quantity, (string) (int) $quantity, 3) !== 0) || ($asset && bccomp($quantity, '1', 3) !== 0)) {
                $this->invalid("items.$index.quantity", $asset ? 'Use quantidade 1 para um equipamento identificado.' : 'Informe uma quantidade inteira de equipamentos.');
            }
            $mode = $service->execution_modes;
            $line = PlannedMode::line($mode, $revision['default_mode'] ?? null, $originalLine, $index) + $line;
            if (! $line['planned_mode'] || ($mode !== ServiceExecutionMode::Both && $line['planned_mode'] !== $mode->value)) {
                $this->invalid("items.$index.planned_mode", 'Escolha uma modalidade atendida pelo serviço.');
            }
            $locationId = null;
            $locationHash = null;
            if ($line['planned_mode'] === ServiceExecutionMode::Field->value) {
                if ($asset) {
                    // The existing customer link remains valid even after inactivation.
                    $locationId = $asset->customer_location_id;
                    $locationHash = $asset->locationFingerprint();
                } elseif ($line['customer_location_id']) {
                    $locationId = ($locations->get($line['customer_location_id']) ?? $this->invalid("items.$index.customer_location_id"))->id;
                }
            }

            $price = bcadd((string) $line['unit_price'], '0', 2);
            $discount = bcadd((filled($line['discount']) ? (string) $line['discount'] : '0'), '0', 2);
            $amount = ProposalTotals::line($quantity, $price, $discount);
            if (bccomp($amount['gross'], ProposalTotals::MAX_MONEY, 2) > 0) {
                $this->invalid("items.$index.unit_price", 'O valor do item excede o limite monetário permitido.');
            }
            if (bccomp($amount['line_total'], '0', 2) < 0) {
                $this->invalid("items.$index.discount", 'O desconto não pode superar o valor bruto do item.');
            }

            $items[] = array_replace($line, [
                'service_id' => $service->id, 'asset_id' => $asset?->id, 'asset_type_id' => $type?->id, 'customer_location_id' => $locationId,
                'asset_location_hash' => $locationHash,
                'quantity' => $quantity, 'unit_price' => $price, 'discount' => $discount, 'line_total' => $amount['line_total'],
                'technical_instructions' => filled($line['technical_instructions']) ? $line['technical_instructions'] : null,
                'description' => filled($line['description']) ? trim($line['description']) : ($service->commercial_description ?: $service->name),
                'classification_hint' => $service->default_classification?->value,
            ]);
            $amounts[] = $amount;
        }

        $totals = ProposalTotals::sum($amounts);
        if (bccomp($totals['subtotal'], ProposalTotals::MAX_MONEY, 2) > 0) {
            $this->invalid('items', 'A soma dos itens excede o limite monetário permitido.');
        }

        return ['customer_id' => $customer->id, 'revision' => $revision + $totals, 'items' => $items];
    }

    private function invalid(string $field, string $message = 'Selecione um registro ativo e disponível para este cliente.'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
