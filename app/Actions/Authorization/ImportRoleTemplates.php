<?php

namespace App\Actions\Authorization;

use App\Enums\PermissionKey as Key;
use App\Models\Role;
use App\Models\User;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Authorization\PermissionResolver;
use Illuminate\Support\Facades\Gate;

final readonly class ImportRoleTemplates
{
    public const COMMERCIAL = [Key::CustomerRequestsView, Key::CustomerRequestsConvert, Key::CustomersManage, Key::ProposalsManage, Key::ProposalsShare, Key::ProposalsDeliveryHistory, Key::ProposalsRecordDecision, Key::WorkOrdersManage, Key::WorkOrdersRelease, Key::WorkOrdersReconcile];

    private const TEMPLATES = [
        'Atendimento' => [Key::CustomersManage, Key::AssetsManage, Key::CustomerRequestsView, Key::CustomerRequestsManage, Key::CustodyRecord],
        'Comercial' => self::COMMERCIAL,
        'Laboratório' => [Key::AssetsManage, Key::ExecutionsRecord, Key::CertificatesDraft],
    ];

    public function __construct(private AuthorizationTransaction $transaction, private SaveRole $save, private PermissionResolver $permissions) {}

    public function available(User $actor): bool
    {
        if (Gate::forUser($actor)->denies('create', Role::class)) {
            return false;
        }

        $keys = [];
        foreach ($this->missing() as $permissions) {
            $keys = [...$keys, ...array_column($permissions, 'value')];
        }

        return $keys !== [] && $this->permissions->canDelegate($actor, $keys);
    }

    public function execute(User $actor): int
    {
        return $this->transaction->run(function () use ($actor) {
            Gate::forUser($actor)->authorize('create', Role::class);
            $missing = $this->missing();
            foreach ($missing as $name => $keys) {
                // SaveRole enforces delegation of every permission and records the creation.
                $this->save->execute($actor, null, $name, null, true, $keys);
            }

            return count($missing);
        });
    }

    private function missing(): array
    {
        return array_filter(self::TEMPLATES, fn (string $name) => ! Role::query()->where('name', $name)->exists(), ARRAY_FILTER_USE_KEY);
    }
}
