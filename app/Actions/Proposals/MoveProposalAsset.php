<?php

namespace App\Actions\Proposals;

use App\Actions\Assets\SaveAsset;
use App\Enums\AssetStatus;
use App\Enums\ServiceExecutionMode;
use App\Models\Asset;
use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\Service;
use App\Models\User;
use App\Services\Authorization\AuthorizationTransaction;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class MoveProposalAsset
{
    public function __construct(private AuthorizationTransaction $transaction, private SaveAsset $assets) {}

    public function execute(User $actor, ?Proposal $proposal, ?int $requestId, int $customerId, array $item, string $expectedLocation, array $data): void
    {
        $this->transaction->run(function () use ($actor, $proposal, $requestId, $customerId, $item, $expectedLocation, $data) {
            $serviceId = (int) ($item['service_id'] ?? 0);
            (new ProposalRegistration($proposal))->authorize($actor, Asset::class, $customerId, $serviceId);
            if ($requestId) {
                $request = CustomerRequest::query()->where('customer_id', $customerId)->lockForUpdate()->findOrFail($requestId);
                Gate::forUser($actor)->authorize('convert', $request);
            }

            $asset = Asset::query()->where('customer_id', $customerId)->where('status', AssetStatus::Active)
                ->whereHas('customer', fn ($q) => $q->where('active', true))
                ->whereHas('assetType', fn ($q) => $q->where('active', true))
                ->lockForUpdate()->findOrFail((int) ($item['asset_id'] ?? 0));
            Gate::forUser($actor)->authorize('update', $asset);
            $service = Service::query()->where('active', true)->lockForUpdate()->find($serviceId);
            if (($item['kind'] ?? null) !== 'asset' || ($item['planned_mode'] ?? null) !== 'field'
                || ! $service || $service->execution_modes === ServiceExecutionMode::Laboratory
                || ! $service->acceptsAssetType($asset->asset_type_id) || $expectedLocation !== $asset->locationFingerprint()) {
                throw ValidationException::withMessages(['customer_location_id' => 'O item ou a localização mudou. Confira o equipamento e reabra o painel.']);
            }

            $this->assets->move($actor, [$asset->id], $data);
        });
    }
}
