<?php

namespace App\Actions\CustomerRequests;

use App\Actions\Proposals\SaveProposalDraft;
use App\Enums\CustomerRequestStatus;
use App\Models\CustomerRequest;
use App\Models\CustomerRequestItem;
use App\Models\Proposal;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\PlannedMode;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class ConvertCustomerRequest
{
    public function __construct(
        private SaveProposalDraft $drafts,
        private ManageCustomerRequests $requests,
        private AuthorizationTransaction $transaction,
        private TenantContext $context,
    ) {}

    public function prepare(User $actor, int $id): array
    {
        $request = CustomerRequest::query()->findOrFail($id);
        Gate::forUser($actor)->authorize('convert', $request);
        $services = Service::query()->whereKey($request->items->pluck('service_id')->filter()->all())
            ->get(['id', 'name', 'active', 'execution_modes', 'requires_asset', 'commercial_description'])->keyBy('id');
        $missing = $request->items->whereNull('suggested_price')->whereNotNull('classification_hint')->pluck('service_id');
        $services->only($missing->all())->load('classificationPrices');

        return $request->only('default_mode', 'customer_id', 'customer_contact_id', 'customer_location_id') + TenantSetting::proposalDefaults() + [
            'source_version' => $request->version,
            'notes' => null,
            'delivery_terms' => $request->desired_date ? 'Prazo desejado pelo cliente: '.$request->desired_date->format('d/m/Y') : null,
            'items' => $request->items->map(function (CustomerRequestItem $item) use ($services, $request) {
                $original = $services->get($item->service_id);
                $service = $original?->active ? $original : null;
                $notes = [];
                foreach (['measurement_range' => 'Faixa', 'calibration_points' => 'Pontos de calibração'] as $field => $label) {
                    if (filled($item->$field)) {
                        $notes[] = $label.': '.$item->$field;
                    }
                }
                if (filled($item->notes)) {
                    $notes[] = $item->notes;
                }

                $mode = PlannedMode::resolve($service?->execution_modes, $request->default_mode, $item->planned_mode);

                return $item->only('asset_id', 'asset_type_id') + [
                    'customer_location_id' => $mode === 'field' ? $item->customer_location_id : null,
                    'source_request_item_id' => $item->id,
                    'kind' => $item->asset_id ? 'asset' : ($item->asset_type_id || ! $service || $service->requires_asset ? 'type' : 'none'),
                    ...$item->proposalPricing($service),
                    'quantity' => rtrim(rtrim($item->quantity, '0'), '.'),
                    'description' => filled($item->description) ? $item->description : ($service?->commercial_description ?: $original?->name),
                    'notes' => null,
                    'technical_instructions' => $notes ? implode("\n", $notes) : null,
                    'planned_mode' => $mode,
                    'mode_override' => PlannedMode::fixed($service?->execution_modes) ? null : $item->planned_mode,
                    'discount' => '0.00',
                ];
            })->all(),
        ];
    }

    public function start(User $actor, ServiceCase $record): Proposal
    {
        return $this->transaction->run(function () use ($actor, $record) {
            $case = ServiceCase::query()->lockForUpdate()->findOrFail($record->id);
            $gate = Gate::forUser($actor);
            $gate->authorize('view', $case);
            $gate->authorize('generateProposal', CustomerRequest::class);
            abort_unless(ServiceCase::navigation() && $case->allowsChanges() && $case->customer_request_id && ! $case->work_order_id, 403);
            if ($case->proposal_id) {
                throw ValidationException::withMessages(['source' => 'A proposta já foi iniciada. Atualize a ficha para consultá-la.']);
            }

            $draft = $this->prepare($actor, $case->customer_request_id);
            $draft['issue_date'] = now($this->context->tenant()->timezone)->toDateString();

            return $this->drafts->execute($actor, $draft, sourceRequestId: $case->customer_request_id, importing: true);
        });
    }

    public function saveAndGenerate(User $actor, array $input, ?CustomerRequest $record, ?int $version, ?string $registrationKey): CustomerRequest
    {
        return $this->transaction->run(function () use ($actor, $input, $record, $version, $registrationKey) {
            Gate::forUser($actor)->authorize('generateProposal', CustomerRequest::class);
            $pricing = ! ServiceCase::enabled() && $record?->status === CustomerRequestStatus::AwaitingProposal;
            Validator::make($input, ['items' => 'required|array|list|max:100', 'items.*' => 'array'], [
                'items.required' => 'Inclua pelo menos um item para gerar a proposta.',
            ])->validate();

            $rows = $input['items'];
            foreach ($rows as $index => $row) {
                $input['items'][$index] = $pricing
                    ? Arr::only($row, ['id', 'service_id', 'negotiated_price', 'planned_mode'])
                    : Arr::except($row, ['proposal_asset_type_id']);
            }
            $request = match (true) {
                $pricing => $this->requests->price($actor, $record, $version, $input['items']),
                default => $this->requests->saveAndSubmit($actor, $input, $record, $version, $registrationKey),
            };

            if (! $record && ServiceCase::enabled() && $request->proposals()->exists()) {
                return $request->load('proposals');
            }
            $draft = $this->prepare($actor, $request->id);
            $draft['issue_date'] = now($this->context->tenant()->timezone)->toDateString();
            // Existing rows follow the persisted request order. New ones retain their input order.
            $existing = [];
            $added = [];
            foreach ($rows as $index => $row) {
                if (isset($row['id'])) {
                    $existing[$row['id']] = $index;
                } else {
                    $added[] = $index;
                }
            }
            $indices = [];
            foreach ($draft['items'] as $index => &$line) {
                $indices[$index] = $existing[$line['source_request_item_id']] ?? array_shift($added);
                if ($pricing && ! $line['asset_id'] && ! $line['asset_type_id']) {
                    $line['asset_type_id'] = $rows[$indices[$index]]['proposal_asset_type_id'] ?? null;
                }
            }
            unset($line);

            try {
                $this->execute($actor, $request->id, $draft);

                return $request->refresh()->load('proposals');
            } catch (ValidationException $error) {
                throw $this->requestErrors($error, $request, $pricing, $indices);
            }
        });
    }

    private function requestErrors(ValidationException $error, CustomerRequest $request, bool $pricing, array $indices): ValidationException
    {
        $errors = [];
        foreach ($error->errors() as $path => $messages) {
            if (! preg_match('/^items\.(\d+)\.(\w+)$/', $path, $match)) {
                $errors[$path] = $messages;

                continue;
            }
            [, $index, $field] = $match;
            $item = $request->items[$index];
            if ($field === 'service_id' && ! $item->service_id) {
                $messages = ['Selecione o serviço para gerar a proposta.'];
            } elseif ($field === 'unit_price') {
                if (! $item->service_id) {
                    continue;
                }
                $field = 'negotiated_price';
                if ($item->negotiated_price === null && $item->suggested_price === null) {
                    $messages = ['O serviço não tem preço sugerido. Informe o valor negociado.'];
                }
            } elseif ($field === 'asset_type_id') {
                if ($pricing) {
                    $field = $item->asset_id || $item->asset_type_id ? 'service_id' : 'proposal_asset_type_id';
                } elseif ($item->asset_id) {
                    $field = 'asset_id';
                }
            } elseif ($field === 'technical_instructions') {
                $field = 'notes';
            }
            $errors["items.{$indices[$index]}.$field"] = $messages;
        }

        return ValidationException::withMessages($errors);
    }

    public function execute(User $actor, int $id, array $input): Proposal
    {
        return $this->drafts->execute($actor, $input, sourceRequestId: $id);
    }
}
