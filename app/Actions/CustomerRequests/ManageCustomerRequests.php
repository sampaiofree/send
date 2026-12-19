<?php

namespace App\Actions\CustomerRequests;

use App\Enums\AssetStatus;
use App\Enums\CustomerRequestStatus as Status;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\CustomerRequestItem;
use App\Models\Service;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Proposals\ProposalTotals;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class ManageCustomerRequests
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit) {}

    public function save(User $actor, array $input, ?CustomerRequest $record = null, ?int $version = null): CustomerRequest
    {
        return $this->transaction->run(function () use ($actor, $input, $record, $version) {
            if ($record) {
                $request = $this->locked($actor, $record, 'update', $version);
                $before = $request->draftData();
            } else {
                Gate::forUser($actor)->authorize('create', CustomerRequest::class);
                $request = new CustomerRequest;
                $request->created_by_membership_id = $this->context->membership()->id;
                $before = [];
            }
            $data = $this->validate($input);
            if ($record && $request->customer_id !== (int) $data['customer_id']) {
                $this->invalid('customer_id', 'O cliente da solicitação é permanente.');
            }
            $request->fill(Arr::only($data, CustomerRequest::FIELDS));
            if ($record) {
                $request->version++;
            }
            $request->save();
            $existing = $request->items;
            $newItems = [];
            foreach ($data['items'] as $index => $row) {
                if ($item = $existing->get($index)) {
                    $item->fill($row)->save();
                } else {
                    $newItems[] = ['customer_request_id' => $request->id, 'customer_id' => $request->customer_id] + $row;
                }
            }
            CustomerRequestItem::query()->insert($newItems);
            $removed = $existing->slice(count($data['items']));
            if ($removed->isNotEmpty()) {
                $request->items()->whereKey($removed->modelKeys())->delete();
            }
            $request->refresh();
            $this->audit->current($actor, $record ? 'customer_request.updated' : 'customer_request.created', 'customer_request', $request->id, $before, $request->draftData(), customerId: $request->customer_id);

            return $request;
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
                $this->validate($request->draftData());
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

    private function validate(array $input): array
    {
        $data = Validator::make($input, [
            'tenant_id' => 'missing', 'status' => 'missing', 'created_by_membership_id' => 'missing', 'customer_id' => 'required|integer|min:1',
            'customer_contact_id' => 'nullable|integer|min:1', 'customer_location_id' => 'nullable|integer|min:1', 'desired_date' => 'nullable|date_format:Y-m-d', 'notes' => 'nullable|string|max:10000',
            'items' => 'present|array|list|max:100', 'items.*' => 'array:'.implode(',', CustomerRequestItem::FIELDS),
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
        $items = collect($data['items']);
        $available = [];
        foreach (['service_id' => Service::query()->where('active', true), 'asset_type_id' => AssetType::query()->where('active', true), 'asset_id' => Asset::query()->where('status', AssetStatus::Active)->where('customer_id', $customer->id)] as $key => $query) {
            $available[$key] = $query->whereKey($items->pluck($key)->filter()->all())->lockForUpdate()->pluck('id')->flip();
        }
        foreach ($data['items'] as $index => &$item) {
            $item += array_fill_keys(CustomerRequestItem::FIELDS, null);
            foreach ($available as $key => $ids) {
                if ($item[$key] && ! $ids->has($item[$key])) {
                    $this->invalid("items.$index.$key");
                }
            }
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

        return $data;
    }

    private function invalid(string $field, string $message = 'Selecione um registro ativo e disponível para este cliente.'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
