<?php

namespace App\Actions\CustomerRequests;

use App\Actions\ServiceCases\CloseCase;
use App\Enums\CustomerRequestStatus as Status;
use App\Enums\ServiceCaseStatus;
use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\CustomerRequestItem;
use App\Models\Proposal;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\CustomerRequests\RequestEquipment;
use App\Services\PlannedMode;
use App\Services\Proposals\ProposalTotals;
use App\Services\ServiceCases\CaseRegistry;
use App\Services\Tenancy\TenantContext;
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

    public function save(User $actor, array $input, ?CustomerRequest $record = null, ?int $version = null, ?string $registrationKey = null): CustomerRequest
    {
        return $this->transaction->run(function () use ($actor, $input, $record, $version, $registrationKey) {
            if ($record) {
                $request = $this->locked($actor, $record, 'update', $version);
                $before = $request->draftData(includePrices: true);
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
                $request->created_by_membership_id = $this->context->membership()->id;
                $before = [];
            }
            $data = $this->validate($input, $record ? $request : null, $actor->can('create', Proposal::class));
            if ($record && $request->customer_id !== (int) $data['customer_id']) {
                $this->invalid('customer_id', 'O cliente da solicitação é permanente.');
            }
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
                    $existing->pull($id)->fill($row)->save();
                } else {
                    // Bulk insert bypasses Eloquent casts. Serialize through the same model as updates.
                    $newItems[] = ['customer_request_id' => $request->id]
                        + (new CustomerRequestItem(['customer_id' => $request->customer_id] + $row))->getAttributes();
                }
            }
            CustomerRequestItem::query()->insert($newItems);
            if ($existing->isNotEmpty()) {
                $request->items()->whereKey($existing->modelKeys())->delete();
            }
            $request->refresh();
            $this->audit->current($actor, $record ? 'customer_request.updated' : 'customer_request.created', 'customer_request', $request->id, $before, $request->draftData(includePrices: true), customerId: $request->customer_id);

            return $request;
        });
    }

    /** Change the submitted request in its case without submitting it again or moving custody. */
    public function amend(User $actor, CustomerRequest $record, int $version, array $input): CustomerRequest
    {
        return $this->transaction->run(function () use ($actor, $record, $version, $input) {
            $request = $this->locked($actor, $record, 'amend', $version);
            $before = $request->draftData(includePrices: true);
            $data = $this->validate($input, $request, $actor->can('create', Proposal::class));
            if ((int) $data['customer_id'] !== $request->customer_id) {
                $this->invalid('customer_id', 'O cliente da solicitação é permanente.');
            }
            if (! $data['items']) {
                $this->invalid('items', 'Mantenha pelo menos um item no pedido encaminhado.');
            }
            CustomerRequestItem::query()->amendSubmittedItems($request, $data['items']);
            $request->fill(Arr::only($data, CustomerRequest::FIELDS));
            $request->version++;
            $changes = Arr::only($request->getDirty(), array_diff(CustomerRequest::FIELDS, ['customer_id']));
            $updated = CustomerRequest::query()->whereKey($request->id)->where('status', Status::AwaitingProposal)
                ->where('version', $version)->toBase()->update($changes + ['version' => $request->version, 'updated_at' => now()]);
            if ($updated !== 1) {
                $this->invalid('version', 'A solicitação mudou. Reabra antes de continuar.');
            }
            $request->refresh();
            $this->audit->current($actor, 'customer_request.updated', 'customer_request', $request->id, $before, $request->draftData(includePrices: true), customerId: $request->customer_id);

            return $request;
        });
    }

    /** Pricing alone never grants permission to change the original request. */
    public function price(User $actor, CustomerRequest $record, int $version, array $items): CustomerRequest
    {
        return $this->transaction->run(function () use ($actor, $record, $version, $items) {
            $request = $this->locked($actor, $record, 'convert', $version);
            $before = $request->draftData(includePrices: true);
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
            CustomerRequestItem::query()->priceSubmittedItems($request, $this->prices($items, $request));
            $request->version++;
            $request->save();
            $request->refresh();
            $this->audit->current($actor, 'customer_request.updated', 'customer_request', $request->id, $before, $request->draftData(includePrices: true), customerId: $request->customer_id);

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

            if (! $record && ServiceCase::enabled() && in_array($request->status, [Status::AwaitingProposal, Status::Converted], true)) {
                return $request;
            }

            return $this->submit($actor, $request, $request->version);
        });
    }

    public function submit(User $actor, CustomerRequest $record, int $version): CustomerRequest
    {
        return $this->transition($actor, $record, $version, Status::AwaitingProposal);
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
                $request->cancellation_reason = $reason;
            } else {
                if (! $request->items()->exists()) {
                    $this->invalid('items', 'Inclua pelo menos um item antes de encaminhar.');
                }
                $this->validate($request->draftData(), $request);
            }
            $before = $request->status->value;
            $request->status = $target;
            $request->version++;
            $request->save();
            if ($cancel && ServiceCase::navigation() && $case = ServiceCase::whereCustomerRequestId($request->id)->lockForUpdate()->first()) {
                app(CloseCase::class)->execute($actor, $case->id, $case->version, ServiceCaseStatus::Cancelled, $reason);
            }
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
            'items.*.description' => 'nullable|string|max:10000', 'items.*.notes' => 'nullable|string|max:5000', 'items.*.measurement_range' => 'nullable|string|max:255', 'items.*.tag' => 'nullable|string|max:255', 'items.*.execution_location' => 'nullable|string|max:255', 'items.*.calibration_points' => 'nullable|string|max:2000',
        ], ['items.*.quantity.gt' => 'Informe uma quantidade positiva.', 'items.*.quantity.regex' => 'Use até nove dígitos e três casas decimais.'])->validate();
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
        $data['items'] = $this->equipment->resolve($customer->id, $this->prices($data['items'], $request), $request);

        return $data;
    }

    private function prices(array $items, ?CustomerRequest $request): array
    {
        $saved = $request?->items->keyBy('id') ?? collect();
        $services = Service::query()->where('active', true)->whereKey(collect($items)->pluck('service_id')->filter()->all())
            ->lockForUpdate()->get(['id', 'execution_modes'])->keyBy('id');
        $missing = [];
        foreach ($items as $row) {
            $previous = $saved->get($row['id'] ?? null);
            if ($row['service_id'] && ($previous?->service_id !== (int) $row['service_id'] || $previous->suggested_price === null)) {
                $missing[] = $row['service_id'];
            }
        }
        $suggestions = $missing ? Service::query()->whereKey(array_unique($missing))->pluck('suggested_price', 'id') : collect();
        foreach ($items as $index => &$item) {
            $serviceId = $item['service_id'] ? (int) $item['service_id'] : null;
            if ($serviceId && ! $services->has($serviceId)) {
                $this->invalid("items.$index.service_id");
            }
            $item['service_id'] = $serviceId;
            $fixed = PlannedMode::fixed($services->get($serviceId)?->execution_modes);
            if ($fixed && filled($item['planned_mode'] ?? null) && $item['planned_mode'] !== $fixed) {
                $this->invalid("items.$index.planned_mode", 'Modalidade incompatível com o serviço.');
            }
            if ($fixed) {
                $item['planned_mode'] = null;
            }
            $previous = $saved->get($item['id'] ?? null);
            $same = $serviceId && $previous?->service_id === $serviceId;
            $suggested = ($same ? $previous->suggested_price : null) ?? $suggestions->get($serviceId);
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
