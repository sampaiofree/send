<?php

namespace App\Actions\Proposals;

use App\Enums\AssetStatus;
use App\Enums\ProposalModelType;
use App\Enums\ServiceClassification;
use App\Enums\ServiceExecutionMode;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Customer;
use App\Models\CustomerRequestItem;
use App\Models\ProposalItem;
use App\Models\ProposalRevision;
use App\Models\Service;
use App\Services\PlannedMode;
use App\Services\Proposals\ProposalTotals;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ResolveProposalDraft
{
    public function execute(array $input, bool $importing = false, array $existing = [], array $origins = [], array $confirmedItems = [], array $pendingIndexes = [], array $unchangedIndexes = []): array
    {
        if (is_array($input['items'] ?? null)) {
            $input['items'] = array_values($input['items']);
        }
        $rules = [
            'customer_id' => 'required|integer|min:1', 'tenant_id' => 'missing', 'status' => 'missing', 'document_number_id' => 'missing',
            'customer_contact_id' => 'nullable|integer|min:1', 'customer_location_id' => 'nullable|integer|min:1',
            'issue_date' => 'nullable|date_format:Y-m-d', 'valid_until' => 'nullable|date_format:Y-m-d',
            'reviewer_name' => 'nullable|string|max:255',
            'purchase_order_reference' => 'nullable|string|max:120',
            'items' => 'required|array|max:100',
            'items.*.id' => 'nullable|integer|min:1|distinct',
            'items.*.tenant_id' => 'missing', 'items.*.customer_id' => 'missing', 'items.*.proposal_revision_id' => 'missing',
            'items.*.service_id' => [$importing ? 'nullable' : 'required', 'integer', 'min:1'],
            'items.*.pending_key' => 'nullable|uuid|distinct',
            'items.*.classification_hint' => ['nullable', Rule::enum(ServiceClassification::class)],
            'items.*.price_choice' => 'nullable|in:automatic,manual,keep,pending',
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
            'items.*.unit_price' => [$importing ? 'nullable' : 'required', 'regex:'.ProposalTotals::MONEY_PATTERN],
            'items.*.discount' => ['nullable', 'regex:'.ProposalTotals::MONEY_PATTERN],
        ];
        if ($pendingIndexes) {
            unset($rules['items.*.service_id'], $rules['items.*.unit_price']);
            foreach (array_keys($input['items']) as $index) {
                $required = in_array($index, $pendingIndexes, true) ? 'nullable' : 'required';
                $rules["items.$index.service_id"] = [$required, 'integer', 'min:1'];
                $rules["items.$index.unit_price"] = [$required, 'regex:'.ProposalTotals::MONEY_PATTERN];
            }
        }
        foreach (['payment_terms', 'delivery_terms', 'freight_terms', 'billing_instructions', 'technical_scope', 'general_conditions', 'supplier_responsibilities', 'customer_responsibilities', 'commercial_conditions', 'notes'] as $field) {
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
        foreach (['reviewer_name', 'technical_scope', 'general_conditions', 'supplier_responsibilities', 'customer_responsibilities'] as $field) {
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
        $services = Service::query()->where('active', true)->whereKey($lines->pluck('service_id')->all())->with('assetTypeLinks')
            ->when(! $confirmedItems, fn ($query) => $query->with('classificationPrices'))->lockForUpdate()
            ->get(['id', 'name', 'commercial_description', 'execution_modes', 'compatibility_mode', 'requires_asset', 'default_classification'])->keyBy('id');
        $assets = Asset::query()->where('customer_id', $customer->id)->where('status', AssetStatus::Active)->whereKey($lines->pluck('asset_id')->filter()->all())->lockForUpdate()->get()->keyBy('id');
        $types = AssetType::query()->where('active', true)->whereKey($lines->pluck('asset_type_id')->concat($assets->pluck('asset_type_id'))->filter()->all())->lockForUpdate()->get()->keyBy('id');

        $items = [];
        $amounts = [];
        foreach ($lines as $index => $line) {
            $allowIncomplete = $importing || in_array($index, $pendingIndexes, true);
            $originalLine = $line;
            $line = array_replace(array_fill_keys(ProposalItem::FIELDS, null), Arr::only($line, [...ProposalItem::FIELDS, 'id']));
            $service = $services->get($line['service_id']);
            if (! $service && (! $allowIncomplete || $line['service_id'] || blank($line['description']))) {
                $this->invalid("items.$index.service_id");
            }
            $asset = $line['asset_id'] ? ($assets->get($line['asset_id']) ?? $this->invalid("items.$index.asset_id")) : null;
            $typeId = $asset?->asset_type_id ?? $line['asset_type_id'];
            $type = $types->get($typeId);
            $incompatible = $service && ($type ? ! $service->acceptsAssetType($type->id) : $service->requires_asset);
            if ($type && $service?->requires_asset === false && ! $allowIncomplete) {
                // Only preserve an untouched legacy link while correcting another draft line.
                // Issuance always validates every link.
                if (! in_array($index, $unchangedIndexes, true)) {
                    $this->invalid("items.$index.service_id", 'Este serviço não se aplica a equipamentos. Escolha outro serviço ou selecione Sem equipamento.');
                }
                $incompatible = false;
            }
            if (($typeId && ! $type) || ($asset && $line['asset_type_id'] && (int) $line['asset_type_id'] !== $typeId)
                || ($incompatible && ! $allowIncomplete)) {
                $this->invalid("items.$index.asset_type_id", 'Selecione um tipo ou equipamento ativo compatível com o serviço.');
            }
            $quantity = bcadd((string) $line['quantity'], '0', 3);
            if (($type && bccomp($quantity, (string) (int) $quantity, 3) !== 0) || ($asset && bccomp($quantity, '1', 3) !== 0)) {
                $this->invalid("items.$index.quantity", $asset ? 'Use quantidade 1 para um equipamento identificado.' : 'Informe uma quantidade inteira de equipamentos.');
            }
            $mode = $service?->execution_modes;
            $line = PlannedMode::line($mode ?? ServiceExecutionMode::Both, $revision['default_mode'] ?? null, $originalLine, $index) + $line;
            if ((! $allowIncomplete && ! $line['planned_mode']) || (PlannedMode::fixed($mode) && $line['planned_mode'] !== $mode->value)) {
                $this->invalid("items.$index.planned_mode", 'Escolha uma modalidade atendida pelo serviço.');
            }
            $locationId = null;
            if ($line['planned_mode'] === ServiceExecutionMode::Field->value && $line['customer_location_id']) {
                $locationId = ($locations->get($line['customer_location_id']) ?? $this->invalid("items.$index.customer_location_id"))->id;
            }

            $price = $line['unit_price'] === null ? null : bcadd((string) $line['unit_price'], '0', 2);
            $pending = $originalLine['pending_key'] ?? null;
            if ($pending !== null) {
                if (isset($line['id']) || ! isset($existing[$pending])) {
                    $this->invalid("items.$index.service_id", 'Reabra a proposta para conferir o item em preparação.');
                }
                $line['pending_key'] = $pending;
            }
            $saved = $confirmedItems[$index] ?? $existing[$line['id'] ?? $pending ?? ''] ?? null;
            $allowUnclassified = $allowIncomplete || in_array($index, $unchangedIndexes, true);
            $pricing = $this->pricing($originalLine, $service, $saved, $origins[$index] ?? null, $price, $index, $allowUnclassified);
            $discount = bcadd((filled($line['discount']) ? (string) $line['discount'] : '0'), '0', 2);
            $amount = $price === null ? null : ProposalTotals::line($quantity, $price, $discount);
            if ($amount && bccomp($amount['gross'], ProposalTotals::MAX_MONEY, 2) > 0) {
                $this->invalid("items.$index.unit_price", 'O valor do item excede o limite monetário permitido.');
            }
            if ($amount && bccomp($amount['line_total'], '0', 2) < 0) {
                $this->invalid("items.$index.discount", 'O desconto não pode superar o valor bruto do item.');
            }

            $items[] = array_replace($line, [
                ...($allowIncomplete ? ['needs_completion' => ! $service || $incompatible || ! $line['planned_mode'] || $price === null] : []),
                'service_id' => $service?->id, 'asset_id' => $asset?->id, 'asset_type_id' => $type?->id, 'customer_location_id' => $locationId,
                'asset_location_hash' => null,
                'quantity' => $quantity, 'unit_price' => $price, 'discount' => $discount, 'line_total' => $amount['line_total'] ?? null,
                'technical_instructions' => filled($line['technical_instructions']) ? $line['technical_instructions'] : null,
                'description' => filled($line['description']) ? trim($line['description']) : ($service->commercial_description ?: $service->name),
                ...$pricing,
            ]);
            if ($amount) {
                $amounts[] = $amount;
            }
        }

        $totals = ProposalTotals::sum($amounts);
        if (bccomp($totals['subtotal'], ProposalTotals::MAX_MONEY, 2) > 0) {
            $this->invalid('items', 'A soma dos itens excede o limite monetário permitido.');
        }

        return ['customer_id' => $customer->id, 'revision' => $revision + $totals, 'items' => $items];
    }

    private function pricing(array $input, ?Service $service, ?array $saved, ?CustomerRequestItem $origin, ?string $price, int $index, bool $allowUnclassified): array
    {
        // References come only from the locked document, its request or the tenant catalog.
        if ($origin && $origin->service_id === $service?->id) {
            $saved = $origin->proposalPricing($service);
            // The request form can generate a draft with its original, unclassified quote.
            $allowUnclassified = $allowUnclassified || ($saved['classification_hint'] === null && $saved['unit_price'] === $price);
        }
        if ($saved && $saved['service_id'] !== $service?->id) {
            $saved = null;
        }
        $classification = array_key_exists('classification_hint', $input)
            ? ($input['classification_hint'] ?: null)
            : ($saved ? $saved['classification_hint'] : $service?->default_classification?->value);
        if ($classification === null && ! $allowUnclassified) {
            $this->invalid("items.$index.classification_hint", 'Selecione a classificação prevista para salvar o item.');
        }
        $sameClass = $saved && $saved['classification_hint'] === $classification;
        $reference = $sameClass && array_key_exists('suggested_price', $saved) ? $saved['suggested_price'] : $service?->suggestedPriceFor($classification);
        $choice = $input['price_choice'] ?? null;
        $unchanged = $saved && $price !== null && $price === $saved['unit_price'];
        $previous = $saved['price_source'] ?? 'manual';
        if ($choice === 'pending' || (! $choice && ! $sameClass && $unchanged && $previous === 'manual')) {
            $this->invalid("items.$index.unit_price", 'Confirme se deseja manter o valor negociado ou informe um novo preço.');
        }
        if ($choice === 'automatic' || (! $choice && ! $sameClass && $unchanged && $previous === 'automatic')) {
            if ($price !== $reference) {
                $this->invalid("items.$index.unit_price", 'A sugestão mudou. Confira o preço da classificação ou informe um valor manual.');
            }
            $source = 'automatic';
        } elseif ($choice || ($sameClass && $unchanged)) {
            $source = $choice ? 'manual' : $previous;
        } else {
            $source = $price === $reference && $reference !== null ? 'automatic' : 'manual';
        }

        return ['classification_hint' => $classification, 'suggested_price' => $reference, 'price_source' => $source];
    }

    private function invalid(string $field, string $message = 'Selecione um registro ativo e disponível para este cliente.'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
