<?php

namespace App\Actions\CustomerRequests;

use App\Actions\ServiceCases\ItemEquipment;
use App\Enums\AssetCustodyEventType;
use App\Enums\CustomerRequestStatus as Status;
use App\Models\Asset;
use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\CustomerRequestItem;
use App\Models\Proposal;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Company\CompanyReadiness;
use App\Services\CustomerRequests\RequestEquipment;
use App\Services\PlannedMode;
use App\Services\Proposals\ProposalTotals;
use App\Services\ServiceCases\CaseRegistry;
use App\Services\ServiceCases\EquipmentMode;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class ManageCustomerRequests
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit, private RequestEquipment $equipment) {}

    public function startCase(User $actor, array $input, string $registrationKey): CustomerRequest
    {
        if (blank($input['customer_contact_id'] ?? null)) {
            $this->invalid('customer_contact_id', 'Selecione um solicitante para abrir o atendimento.');
        }

        $input['items'] = [];

        return $this->save($actor, $input, registrationKey: $registrationKey);
    }

    public function saveCaseDetails(User $actor, CustomerRequest $request, int $version, array $input): CustomerRequest
    {
        if (blank($input['customer_contact_id'] ?? null)) {
            $this->invalid('customer_contact_id', 'Selecione um solicitante para salvar o atendimento.');
        }

        // Only persisted rows participate in mode and location validation.
        $data = Arr::only($input, ['customer_contact_id', 'customer_location_id', 'default_mode', 'notes']) + $request->draftData();

        return $this->save($actor, $data, $request, $version);
    }

    public function save(User $actor, array $input, ?CustomerRequest $record = null, ?int $version = null, ?string $registrationKey = null): CustomerRequest
    {
        return $this->transaction->run(function () use ($actor, $input, $record, $version, $registrationKey) {
            if ($record) {
                $request = $this->locked($actor, $record, 'update', $version);
                $before = $request->auditData();
            } else {
                Gate::forUser($actor)->authorize('create', CustomerRequest::class);
                $request = new CustomerRequest;
                if ($registrationKey !== null) {
                    Validator::make(['registration_key' => $registrationKey], ['registration_key' => 'required|uuid'])->validate();
                    if ($existingRequest = CustomerRequest::query()->where('registration_key', $registrationKey)->lockForUpdate()->first()) {
                        if (ServiceCase::enabled() && $existingRequest->created_by_membership_id === $this->context->membership()->id && $existingRequest->customer_id === (int) ($input['customer_id'] ?? 0)) {
                            return $existingRequest;
                        }
                        $this->invalid('registration_key', 'Este formulário já foi salvo. Consulte as solicitações antes de continuar.');
                    }
                    $request->registration_key = $registrationKey;
                }
                app(CompanyReadiness::class)->assertCanStart();
                $request->created_by_membership_id = $this->context->membership()->id;
                $before = [];
            }
            $data = $this->validate($input, $record ? $request : null, $actor->can('create', Proposal::class));
            if ($record && $request->customer_id !== (int) $data['customer_id']) {
                $this->invalid('customer_id', 'O cliente da solicitação é permanente.');
            }
            EquipmentMode::assertPlan($request, $data['items'], $data['default_mode']);
            $request->fill(Arr::only($data, CustomerRequest::FIELDS));
            if ($record) {
                $request->version++;
            }
            $request->save();
            app(CaseRegistry::class)->register(request: $request);
            $existing = $request->items->keyBy('id');
            $newItems = [];
            foreach ($data['items'] as $row) {
                $id = Arr::pull($row, 'id');
                if ($id) {
                    $item = $existing->pull($id);
                    $item->fill($row);
                    // A legacy manual tag belongs only to the original equipment selection.
                    if ($item->isDirty(['asset_id', 'asset_type_id'])) {
                        $item->tag = null;
                    }
                    $item->save();
                    ItemEquipment::add($item);
                } else {
                    // Bulk insert bypasses Eloquent casts. Serialize through the same model as updates.
                    $newItems[] = ['customer_request_id' => $request->id]
                        + (new CustomerRequestItem(['customer_id' => $request->customer_id] + $row))->getAttributes();
                }
            }
            CustomerRequestItem::query()->insert($newItems);
            if ($existing->isNotEmpty()) {
                ItemEquipment::guardRemoval($existing);
                $request->items()->whereKey($existing->modelKeys())->delete();
            }
            $request->refresh();
            $this->audit->current($actor, $record ? 'customer_request.updated' : 'customer_request.created', 'customer_request', $request->id, $before, $request->auditData(), customerId: $request->customer_id);

            return $request;
        });
    }

    /** Pricing alone never grants permission to change the original request. */
    public function price(User $actor, CustomerRequest $record, int $version, array $items): CustomerRequest
    {
        return $this->transaction->run(function () use ($actor, $record, $version, $items) {
            throw_if(ServiceCase::enabled(), AuthorizationException::class);
            $request = $this->locked($actor, $record, 'convert', $version);
            $before = $request->auditData();
            Validator::make(['items' => $items], [
                'items' => 'required|array|list|size:'.$request->items->count(),
                'items.*' => 'array:id,service_id,planned_mode,negotiated_price',
                'items.*.id' => 'required|integer|distinct',
                'items.*.planned_mode' => 'nullable|in:field,laboratory',
                'items.*.service_id' => 'nullable|integer|min:1',
            ])->validate();
            foreach ($items as $index => &$item) {
                $original = $request->items[$index];
                if ((int) $item['id'] !== $original->id) {
                    $this->invalid("items.$index.service_id", 'Reabra a solicitação para conferir os itens.');
                }
                $item['quantity'] = $original->quantity;
                $item += ['service_id' => $original->service_id];
                $item += ['planned_mode' => (int) $item['service_id'] === $original->service_id ? $original->planned_mode : null];
                if (! $item['service_id'] && blank($original->description)) {
                    $this->invalid("items.$index.service_id", 'Mantenha um serviço para o item sem descrição.');
                }
            }
            unset($item);
            $resolved = $this->resolveItems($items, $request, $request->default_mode, $request->customer_id);
            EquipmentMode::assertPlan($request, $resolved, $request->default_mode);
            CustomerRequestItem::query()->priceSubmittedItems($request, $resolved);
            $request->version++;
            $request->save();
            $request->refresh();
            $this->audit->current($actor, 'customer_request.updated', 'customer_request', $request->id, $before, $request->auditData(), customerId: $request->customer_id);

            return $request;
        });
    }

    public function saveAndSubmit(User $actor, array $input, ?CustomerRequest $record, ?int $version, ?string $registrationKey): CustomerRequest
    {
        return $this->transaction->run(function () use ($actor, $input, $record, $version, $registrationKey) {
            if (! $record && ! $registrationKey) {
                $this->invalid('registration_key', 'Reabra o formulário para registrar a solicitação.');
            }
            $request = $this->save($actor, $input, $record, $version, $registrationKey);

            if (! $record && ServiceCase::enabled() && in_array($request->status, [Status::Completed, Status::AwaitingProposal, Status::Converted], true)) {
                return $request;
            }

            return $this->submit($actor, $request, $request->version);
        });
    }

    public static function submissionBlockers(CustomerRequest $request): array
    {
        $errors = [];
        if (! $request->customer?->active) {
            $errors['customer_id'] = 'Confira se o cliente está ativo.';
        }
        if (ServiceCase::enabled() && (! $request->contact?->active || $request->contact->customer_id !== $request->customer_id)) {
            $errors['customer_contact_id'] = 'Selecione um solicitante ativo em Atendimento antes de encaminhar.';
        }
        if ($request->items->isEmpty()) {
            $errors['items'] = 'Inclua pelo menos um item em Equipamentos e serviços antes de encaminhar.';
        }

        return $errors;
    }

    public static function cancellationBlocker(CustomerRequest $request): ?string
    {
        $pending = $request->custodyEvents()->latestPerAssetAndOrder()->where('event_type', '!=', AssetCustodyEventType::Returned)->count();

        return match ($pending) {
            0 => null,
            1 => 'Devolva o equipamento pendente antes de cancelar a solicitação.',
            default => "Devolva os {$pending} equipamentos pendentes antes de cancelar a solicitação.",
        };
    }

    public function submit(User $actor, CustomerRequest $record, int $version): CustomerRequest
    {
        return $this->transition($actor, $record, $version, ServiceCase::enabled() ? Status::Completed : Status::AwaitingProposal);
    }

    public function cancel(User $actor, CustomerRequest $record, int $version, string $reason): CustomerRequest
    {
        return $this->transition($actor, $record, $version, Status::Cancelled, trim($reason));
    }

    private function transition(User $actor, CustomerRequest $record, int $version, Status $target, ?string $reason = null): CustomerRequest
    {
        return $this->transaction->run(function () use ($actor, $record, $version, $target, $reason) {
            $cancel = $target === Status::Cancelled;
            $request = $this->locked($actor, $record, $cancel ? 'cancel' : 'update', $version);
            if ($cancel) {
                Validator::make(['reason' => $reason], ['reason' => 'required|string|max:2000'])->validate();
                if (ServiceCase::enabled() && $blocker = self::cancellationBlocker($request)) {
                    $this->invalid('reason', $blocker);
                }
                $request->cancellation_reason = $reason;
            } else {
                if ($errors = self::submissionBlockers($request)) {
                    throw ValidationException::withMessages($errors);
                }
                $this->validate($request->draftData(), $request);
            }
            $before = $request->status->value;
            $request->status = $target;
            $request->version++;
            $request->save();
            $this->audit->current($actor, $cancel ? 'customer_request.cancelled' : 'customer_request.submitted', 'customer_request', $request->id, ['status' => $before], ['status' => $target->value, 'reason' => $reason], customerId: $request->customer_id);

            return $request;
        });
    }

    private function locked(User $actor, CustomerRequest $record, string $ability, ?int $version): CustomerRequest
    {
        $request = CustomerRequest::query()->lockForUpdate()->findOrFail($record->id);
        Gate::forUser($actor)->authorize($ability, $request);
        if ($request->version !== $version) {
            $this->invalid('version', 'A solicitação mudou. Reabra antes de continuar.');
        }

        return $request;
    }

    private function validate(array $input, ?CustomerRequest $request, bool $commercial = false): array
    {
        if ($request?->customer_contact_id && ServiceCase::navigation() && blank($input['customer_contact_id'] ?? null)) {
            $this->invalid('customer_contact_id', 'Selecione um solicitante para salvar o atendimento.');
        }

        $data = Validator::make($input, [
            'default_mode' => 'nullable|in:field,laboratory',
            'tenant_id' => 'missing', 'status' => 'missing', 'created_by_membership_id' => 'missing', 'customer_id' => 'required|integer|min:1',
            'customer_contact_id' => 'nullable|integer|min:1', 'customer_location_id' => 'nullable|integer|min:1', 'desired_date' => 'nullable|date_format:Y-m-d', 'notes' => 'nullable|string|max:10000',
            'items' => 'present|array|list|max:100', 'items.*' => 'array:id,'.implode(',', CustomerRequestItem::FIELDS).($commercial ? ',negotiated_price' : ''),
            'items.*.id' => 'nullable|integer|min:1|distinct',
            'items.*.asset_type_version_id' => 'nullable|integer|min:1',
            'items.*.equipment_data' => 'nullable|array|max:102',
            'items.*.planned_mode' => 'nullable|in:field,laboratory',
            'items.*.service_id' => 'nullable|integer|min:1', 'items.*.asset_id' => 'nullable|integer|min:1', 'items.*.asset_type_id' => 'nullable|integer|min:1',
            'items.*.quantity' => ['required', 'regex:'.ProposalTotals::QUANTITY_PATTERN, 'numeric', 'gt:0'],
            'items.*.description' => 'nullable|string|max:10000', 'items.*.notes' => 'nullable|string|max:5000', 'items.*.measurement_range' => 'nullable|string|max:255', 'items.*.customer_location_id' => 'nullable|integer|min:1', 'items.*.calibration_points' => 'nullable|string|max:2000',
        ], [
            'items.*.array' => 'O item contém campos inválidos. Reabra a solicitação e confira os dados.',
            'items.*.quantity.gt' => 'Informe uma quantidade positiva.',
            'items.*.quantity.regex' => 'Use até nove dígitos e três casas decimais.',
        ])->validate();
        $data += array_fill_keys(CustomerRequest::FIELDS, null);
        $customer = Customer::query()->where('active', true)->lockForUpdate()->find($data['customer_id']) ?? $this->invalid('customer_id');
        foreach (['customer_contact_id' => 'contacts', 'customer_location_id' => 'locations'] as $key => $relation) {
            if ($data[$key] && ! $customer->$relation()->where('active', true)->lockForUpdate()->find($data[$key])) {
                $this->invalid($key);
            }
        }
        foreach ($data['items'] as $index => &$item) {
            $item += array_fill_keys(CustomerRequestItem::FIELDS, null);
            if (! $item['service_id'] && blank($item['description'])) {
                $this->invalid("items.$index.description", 'Descreva a necessidade ou selecione um serviço.');
            }
            if ($item['asset_id'] && $item['asset_type_id']) {
                $this->invalid("items.$index.asset_type_id", 'Escolha um tipo ou um equipamento identificado.');
            }
            if ($item['asset_id'] && bccomp((string) $item['quantity'], '1', 3) !== 0) {
                $this->invalid("items.$index.quantity", 'Use quantidade 1 para equipamento identificado.');
            }
            if ($item['asset_type_id'] && bccomp((string) $item['quantity'], (string) (int) $item['quantity'], 3) !== 0) {
                $this->invalid("items.$index.quantity", 'Informe uma quantidade inteira de equipamentos.');
            }
        }

        unset($item);
        $items = $this->resolveItems($data['items'], $request, $data['default_mode'], $customer->id);
        $ids = array_filter(array_column($items, 'customer_location_id'));
        if ($ids) {
            $locations = $customer->locations()->whereKey($ids)->lockForUpdate()->get(['id', 'active'])->keyBy('id');
            $existing = $request?->items->keyBy('id');
            foreach ($items as $index => $row) {
                if ($id = $row['customer_location_id']) {
                    $location = $locations->get($id);
                    if (! $location || (! $location->active && $existing?->get($row['id'] ?? null)?->customer_location_id !== $location->id)) {
                        $this->invalid("items.$index.customer_location_id");
                    }
                }
            }
        }
        $data['items'] = $this->equipment->resolve($customer->id, $items, $request);

        return $data;
    }

    private function resolveItems(array $items, ?CustomerRequest $request, ?string $defaultMode, int $customerId): array
    {
        $saved = $request?->items->keyBy('id') ?? collect();
        $services = Service::query()->where('active', true)->whereKey(collect($items)->pluck('service_id')->filter()->all())
            ->with('assetTypeLinks')->lockForUpdate()->get(['id', 'execution_modes', 'default_classification', 'requires_asset', 'compatibility_mode'])->keyBy('id');
        $assetIds = collect($items)->pluck('asset_id')->concat($saved->pluck('asset_id'))->filter()->unique();
        $assetTypes = Asset::where('customer_id', $customerId)->whereKey($assetIds->all())->lockForUpdate()->pluck('asset_type_id', 'id');
        $newServices = [];
        foreach ($items as $row) {
            $previous = $saved->get($row['id'] ?? null);
            if ($row['service_id'] && $previous?->service_id !== (int) $row['service_id']) {
                $newServices[] = $row['service_id'];
            }
        }
        $services->only($newServices)->load('classificationPrices');
        foreach ($items as $index => &$item) {
            $serviceId = $item['service_id'] ? (int) $item['service_id'] : null;
            if ($serviceId && ! $services->has($serviceId)) {
                $this->invalid("items.$index.service_id");
            }
            $item['service_id'] = $serviceId;
            $service = $services->get($serviceId);
            $previous = $saved->get($item['id'] ?? null);
            $assetId = array_key_exists('asset_id', $item) ? $item['asset_id'] : $previous?->asset_id;
            $typeId = array_key_exists('asset_type_id', $item) ? $item['asset_type_id'] : $previous?->asset_type_id;
            if ($assetId && ! $assetTypes->has($assetId)) {
                $this->invalid("items.$index.asset_id", 'Selecione um equipamento deste cliente.');
            }
            if ($service && $assetId && ! $service->acceptsAssetType($assetTypes->get($assetId))
                && ($serviceId !== $previous?->service_id || (int) $assetId !== (int) $previous?->asset_id)) {
                $this->invalid("items.$index.asset_id", 'Equipamento incompatível com o serviço.');
            }
            if ($service?->requires_asset && isset($item['quantity'])) {
                if (bccomp((string) $item['quantity'], (string) (int) $item['quantity'], 3)) {
                    $this->invalid("items.$index.quantity", 'Informe uma quantidade inteira de equipamentos.');
                }
                if (! $assetId && ! $typeId) {
                    $item['asset_type_id'] = $service->soleAssetTypeId();
                }
            }
            if ($service && $typeId && ! $service->acceptsAssetType((int) $typeId) && ($previous?->service_id !== $serviceId || $previous?->asset_type_id != $typeId)) {
                $this->invalid("items.$index.asset_type_id", 'Tipo incompatível com o serviço.');
            }
            $modes = $service?->execution_modes;
            $fixed = PlannedMode::fixed($modes);
            if ($fixed && filled($item['planned_mode'] ?? null) && $item['planned_mode'] !== $fixed) {
                $this->invalid("items.$index.planned_mode", 'Modalidade incompatível com o serviço.');
            }
            if ($fixed) {
                $item['planned_mode'] = null;
            }
            // Only an explicit field override is stored. Pricing can clear an incompatible
            // location through a mode change, but cannot select a different one.
            if (PlannedMode::resolve($modes, $defaultMode, $item['planned_mode'] ?? null) !== 'field') {
                $item['customer_location_id'] = null;
            }
            $same = $serviceId && $previous?->service_id === $serviceId;
            $item['classification_hint'] = $same ? $previous->classification_hint : $service?->default_classification?->value;
            $suggested = $same ? $previous->suggested_price : $service?->suggestedPriceFor($item['classification_hint']);
            $price = array_key_exists('negotiated_price', $item) ? $item['negotiated_price'] : ($same ? $previous->negotiated_price : null);
            if ($price === null || (is_string($price) && blank($price))) {
                $price = null;
            } elseif (! $serviceId || (! is_string($price) && ! is_int($price)) || ! preg_match(ProposalTotals::MONEY_PATTERN, (string) $price)) {
                $this->invalid("items.$index.negotiated_price", $serviceId ? 'Informe um valor não negativo com até duas casas decimais.' : 'Selecione um serviço antes de negociar o valor.');
            }
            $item['suggested_price'] = $suggested;
            $item['negotiated_price'] = $price === null ? null : bcadd((string) $price, '0', 2);
            $unit = $item['negotiated_price'] ?? $suggested;
            if ($unit !== null && ! ProposalTotals::previewLine(['quantity' => $item['quantity'], 'unit_price' => $unit])) {
                $field = $request?->status === Status::AwaitingProposal ? 'negotiated_price' : 'quantity';
                $this->invalid("items.$index.$field", 'O total do item excede o limite. Confira a quantidade e o serviço.');
            }
        }

        return $items;
    }

    private function invalid(string $field, string $message = 'Selecione um registro ativo e disponível para este cliente.'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
