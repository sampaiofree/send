<?php

namespace App\Actions\Authorization;

use App\Models\Role;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Authorization\PermissionResolver;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class SwitchActingMode
{
    public function __construct(
        private TenantContext $context,
        private PermissionResolver $permissions,
        private AuthorizationTransaction $transaction,
        private ActivityRecorder $audit,
    ) {}

    public function execute(User $actor, ?int $roleId, string $stamp): void
    {
        $this->transaction->run(function () use ($actor, $roleId, $stamp) {
            throw_unless($this->context->isOwner() && $this->permissions->activeMembership($actor), AuthorizationException::class);
            if (! hash_equals($this->context->modeStamp(), $stamp)) {
                throw ValidationException::withMessages(['mode' => 'O modo mudou em outra aba. Confira o acesso atual antes de continuar.']);
            }
            if ($roleId !== null && ! Role::whereKey($roleId)->where('active', true)->exists()) {
                throw ValidationException::withMessages(['mode' => 'Este perfil não está mais disponível.']);
            }
            $this->audit->current($actor, 'acting_mode.changed', 'tenant_user', $this->context->membership()->id,
                ['role_id' => $this->context->actingRoleId()], ['role_id' => $roleId]);
        });
        session()->put($this->context->sessionKey(), ['role_id' => $roleId, 'revision' => (string) Str::uuid()]);
        $this->permissions->endListRender();
        $this->context->resumeMode();
    }
}
