<?php

namespace App\Actions\CustomerRequests;

use App\Actions\Proposals\SaveProposalDraft;
use App\Enums\CustomerRequestStatus;
use App\Enums\ServiceExecutionMode;
use App\Models\CustomerRequest;
use App\Models\CustomerRequestItem;
use App\Models\Proposal;
use App\Models\Service;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class ConvertCustomerRequest
{
    public function __construct(private AuthorizationTransaction $transaction, private SaveProposalDraft $drafts, private ActivityRecorder $audit) {}

    public function prepare(User $actor, int $id): array
    {
        $request = CustomerRequest::query()->findOrFail($id);
        Gate::forUser($actor)->authorize('convert', $request);
        // Keep commercial fields outside the request resource and its Livewire state.
        $services = Service::query()->whereKey($request->items->pluck('service_id')->filter()->all())->get()->keyBy('id');

        return $request->only('customer_id', 'customer_contact_id', 'customer_location_id', 'notes') + [
            'delivery_terms' => $request->desired_date ? 'Prazo desejado pelo cliente: '.$request->desired_date->format('d/m/Y') : null,
            'items' => $request->items->map(function (CustomerRequestItem $item) use ($services) {
                $original = $services->get($item->service_id);
                $service = $original?->active ? $original : null;
                $notes = [];
                foreach (['measurement_range' => 'Faixa', 'tag' => 'TAG', 'calibration_points' => 'Pontos de calibração', 'execution_location' => 'Local'] as $field => $label) {
                    if (filled($item->$field)) {
                        $notes[] = $label.': '.$item->$field;
                    }
                }
                if (filled($item->notes)) {
                    $notes[] = $item->notes;
                }

                return $item->only('asset_id', 'asset_type_id') + [
                    'source_request_item_id' => $item->id,
                    'kind' => $item->asset_id ? 'asset' : ($item->asset_type_id || ! $service || $service->requires_asset ? 'type' : 'none'),
                    'service_id' => $service?->id,
                    'quantity' => rtrim(rtrim($item->quantity, '0'), '.'),
                    'description' => filled($item->description) ? $item->description : ($service?->commercial_description ?: $original?->name),
                    'notes' => null,
                    'technical_instructions' => $notes ? implode("\n", $notes) : null,
                    'planned_mode' => $service?->execution_modes === ServiceExecutionMode::Both ? null : $service?->execution_modes?->value,
                    'unit_price' => $service?->suggested_price, 'discount' => '0.00',
                ];
            })->all(),
        ];
    }

    public function execute(User $actor, int $id, array $input): Proposal
    {
        return $this->transaction->run(function () use ($actor, $id, $input) {
            $request = CustomerRequest::query()->lockForUpdate()->findOrFail($id);
            $gate = Gate::forUser($actor);
            $gate->authorize('view', $request);
            if ($request->status !== CustomerRequestStatus::AwaitingProposal) {
                throw ValidationException::withMessages(['source' => 'A solicitação não está mais aguardando proposta. Consulte a fila comercial.']);
            }
            $gate->authorize('convert', $request);
            if ((int) ($input['customer_id'] ?? 0) !== $request->customer_id) {
                throw ValidationException::withMessages(['customer_id' => 'Mantenha o cliente da solicitação.']);
            }
            // A browser-supplied registration key must never attach an unrelated existing draft.
            $input['registration_key'] = (string) Str::uuid();
            Validator::make($input, [
                'items' => 'required|array|max:100',
                'items.*.source_request_item_id' => 'nullable|integer|min:1|distinct',
            ])->validate();
            $origins = [];
            $allowed = $request->items->keyBy('id');
            foreach (array_values($input['items']) as $index => $line) {
                if (isset($line['source_request_item_id'])) {
                    $origins[$index] = $allowed->get($line['source_request_item_id'])
                        ?? throw ValidationException::withMessages(["items.$index.service_id" => 'Item de origem indisponível nesta solicitação.']);
                }
            }
            $proposal = $this->drafts->execute($actor, $input, origins: $origins);
            $request->proposals()->attach($proposal->id, $request->only('tenant_id', 'customer_id'));
            $request->status = CustomerRequestStatus::Converted;
            $request->version++;
            $request->save();
            $this->audit->current($actor, 'customer_request.converted', 'customer_request', $id, ['status' => 'awaiting_proposal'], ['status' => 'converted', 'proposal_id' => $proposal->id], customerId: $request->customer_id);

            return $proposal;
        });
    }
}
