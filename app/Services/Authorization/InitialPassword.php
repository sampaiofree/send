<?php

namespace App\Services\Authorization;

use App\Enums\MembershipStatus;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class InitialPassword
{
    public function __construct(private ActivityRecorder $audit) {}

    /** Called by the authorized provisioning actions with the identity locked or new. */
    public function issue(User $user): string
    {
        throw_unless(DB::transactionLevel() && ! $user->is_platform_admin && ! $user->disabled_at
            && (! $user->exists || $user->initial_password_hash), AuthorizationException::class);

        $password = Str::random(20);
        $user->initial_password_hash = Hash::make($password);
        $user->initial_password_expires_at = now()->addDay();
        $user->save();

        return $password;
    }

    public function eligibleEmployee(TenantMembership $member, User $user): bool
    {
        return $member->user_id === $user->id && $member->status === MembershipStatus::Active && ! $member->disabled_at
            && $member->tenant->status === TenantStatus::Active && $member->tenant->owner_membership_id !== $member->id
            && ! $user->disabled_at && ! $user->is_platform_admin && $user->initial_password_hash
            && User::whereKey($user->id)->exclusiveForFirstAccess()->exists();
    }

    public function begin(User $user, #[\SensitiveParameter] string $password): ?array
    {
        if (! $user->initial_password_hash || strlen($password) > 72 || ! Hash::check($password, $user->initial_password_hash)
            || ! $user->initial_password_expires_at?->isFuture() || $user->disabled_at || $user->is_platform_admin) {
            return null;
        }
        $member = $user->memberships()->withActiveAccess()->with('tenant')->first();
        if (! $member) {
            return null;
        }
        $owner = $member->tenant->owner_membership_id === $member->id;
        if (! $owner && ! $this->eligibleEmployee($member, $user)) {
            return null;
        }

        return ['user' => $user->id, 'tenant' => $member->tenant_id, 'membership' => $member->id, 'owner' => $owner,
            'version' => hash('sha256', $user->initial_password_hash), 'expires' => now()->addMinutes(10)->timestamp];
    }

    public function complete(#[\SensitiveParameter] array $challenge, #[\SensitiveParameter] array $data): User
    {
        Validator::make($data, [
            'password' => ['required', 'string', 'min:12', 'max:72', function ($attribute, $value, $fail) {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('A senha deve ter no máximo 72 bytes.');
                }
            }],
            'password_confirmation' => 'required|string|same:password',
        ], ['password_confirmation.same' => 'As senhas devem ser iguais.'])->validate();

        return DB::transaction(function () use ($challenge, $data) {
            $tenant = Tenant::whereKey($challenge['tenant'] ?? null)->where('status', TenantStatus::Active)->lockForUpdate()->first();
            $member = $tenant?->memberships()->whereKey($challenge['membership'] ?? null)
                ->where('user_id', $challenge['user'] ?? null)->where('status', MembershipStatus::Active)
                ->whereNull('disabled_at')->lockForUpdate()->first();
            $user = $member?->user()->whereNull('disabled_at')->where('is_platform_admin', false)->lockForUpdate()->first();
            if (! $user?->initial_password_hash || ! $user->initial_password_expires_at?->isFuture()
                || ($challenge['expires'] ?? 0) <= now()->timestamp
                || ! hash_equals(hash('sha256', $user->initial_password_hash), $challenge['version'] ?? '')) {
                $this->expired();
            }
            $member->setRelation('tenant', $tenant);
            $owner = $tenant->owner_membership_id === $member->id;
            if ($owner !== ($challenge['owner'] ?? null) || (! $owner && ! $this->eligibleEmployee($member, $user))) {
                $this->expired();
            }
            if (Hash::check($data['password'], $user->initial_password_hash)) {
                throw ValidationException::withMessages(['password' => 'Escolha uma senha diferente da temporária.']);
            }
            $user->password = $data['password'];
            $user->initial_password_hash = null;
            $user->initial_password_expires_at = null;
            $user->save();
            $this->audit->internal($user, $tenant, $member,
                $owner ? 'tenant.first_access_completed' : 'employee.first_access_completed', 'tenant_user', $member->id);

            return $user;
        });
    }

    private function expired(): never
    {
        throw ValidationException::withMessages(['password' => 'Primeiro acesso expirado. Volte ao login e use a senha temporária vigente.']);
    }
}
