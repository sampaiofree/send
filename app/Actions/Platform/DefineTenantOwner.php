<?php

namespace App\Actions\Platform;

use App\Enums\AdministratorInvitePurpose;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class DefineTenantOwner
{
    public function __construct(private ActivityRecorder $audit) {}

    public function register(User $operator, Tenant $tenant, User $owner): void
    {
        Gate::forUser($operator)->authorize('create', Tenant::class);
        throw_unless(DB::transactionLevel() && $tenant->wasRecentlyCreated && $owner->wasRecentlyCreated
            && $owner->initial_password_hash && ! $owner->is_platform_admin && ! $owner->disabled_at
            && ! $tenant->memberships()->exists() && ! $owner->memberships()->exists(), AuthorizationException::class);
        $member = new TenantMembership(['joined_at' => now()]);
        $member->user()->associate($owner);
        $tenant->memberships()->save($member);
        $this->assign($tenant, $member);
        $this->audit->platform($operator, $tenant, 'tenant.owner_defined', 'tenant_user', $member->id,
            context: ['source' => 'direct']);
    }

    public function resolve(User $operator, Tenant $tenant, int $membershipId, string $reason, #[\SensitiveParameter] string $password): void
    {
        Gate::forUser($operator)->authorize('inviteAdministrator', $tenant);
        $reason = trim($reason);
        Validator::make(['reason' => $reason], ['reason' => 'required|string|max:500'])->validate();
        if (strlen($password) > 72 || ! Hash::check($password, $operator->fresh()->password)) {
            throw ValidationException::withMessages(['current_password' => 'Confirme sua senha administrativa.']);
        }

        DB::transaction(function () use ($operator, $tenant, $membershipId, $reason) {
            $tenant = Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($operator)->authorize('inviteAdministrator', $tenant);
            throw_if($tenant->owner_membership_id !== null || $this->candidate($tenant), AuthorizationException::class);
            $member = $this->eligible($tenant, $membershipId);
            if (! $member) {
                throw ValidationException::withMessages(['membership_id' => 'Selecione um funcionário ativo desta empresa.']);
            }
            $this->assign($tenant, $member);
            $this->audit->platform($operator, $tenant, 'tenant.owner_defined', 'tenant_user', $member->id,
                context: ['source' => 'manual', 'reason' => $reason]);
        });
    }

    // Called inside the acceptance transaction, after locking the company and invitation.
    public function provision(Tenant $tenant, TenantMembership $member): void
    {
        throw_unless(DB::transactionLevel() && $member->tenant_id === $tenant->id
            && $this->candidate($tenant)?->id === $member->id, AuthorizationException::class);
        $this->assign($tenant, $member);
        $this->audit->internal($member->user, $tenant, $member, 'tenant.owner_defined', 'tenant_user', $member->id,
            context: ['source' => 'provision']);
    }

    public function inspect(Tenant $tenant, bool $apply = false): string
    {
        return DB::transaction(function () use ($tenant, $apply) {
            $tenant = Tenant::whereKey($tenant->id)->when($apply, fn ($q) => $q->lockForUpdate())->firstOrFail();
            if ($tenant->owner_membership_id !== null) {
                return 'defined';
            }
            if (! $tenant->memberships()->exists()) {
                return 'empty';
            }
            $member = $this->candidate($tenant, $apply);
            if (! $member) {
                return 'pending';
            }
            if ($apply) {
                $this->assign($tenant, $member);
                $this->audit->ownerIdentified($tenant, $member);
            }

            return 'eligible';
        });
    }

    private function candidate(Tenant $tenant, bool $lock = true): ?TenantMembership
    {
        $claims = $tenant->administratorInvites()->where('purpose', AdministratorInvitePurpose::Provision)
            ->whereNotNull('claimed_at')->whereNull('revoked_at')->when($lock, fn ($q) => $q->lockForUpdate())->limit(2)->get();
        if ($claims->count() !== 1) {
            return null;
        }
        $claim = $claims->first();
        $member = $this->eligible($tenant, $claim->claimed_membership_id, $lock);

        return $member && ($claim->recipient_user_id === null || $claim->recipient_user_id === $member->user_id)
            && $member->user->email === $claim->recipient_email ? $member : null;
    }

    private function eligible(Tenant $tenant, int $id, bool $lock = true): ?TenantMembership
    {
        $member = $tenant->memberships()->whereKey($id)->ownerCandidate()
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $user = $member?->user()->whereNull('disabled_at')->where('is_platform_admin', false)
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();

        return $user ? $member->setRelation('user', $user) : null;
    }

    private function assign(Tenant $tenant, TenantMembership $member): void
    {
        $updated = DB::table('tenants')->where('id', $tenant->id)->whereNull('owner_membership_id')
            ->update(['owner_membership_id' => $member->id, 'updated_at' => now()]);
        throw_unless($updated === 1, AuthorizationException::class);
        $tenant->refresh();
    }
}
