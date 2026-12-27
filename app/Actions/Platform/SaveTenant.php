<?php

namespace App\Actions\Platform;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Company\TenantProfile;
use App\Services\Numbering\NumberingDefaults;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\PermissionSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class SaveTenant
{
    public function __construct(private ActivityRecorder $audit, private TenantContext $context) {}

    /** @return array{tenant: Tenant, email: string, password: string} */
    public function create(User $actor, array $data): array
    {
        Gate::forUser($actor)->authorize('create', Tenant::class);
        $fields = TenantProfile::validate($data, true);
        $owner = Validator::make([
            'owner_name' => is_string($data['owner_name'] ?? null) ? mb_trim($data['owner_name']) : '',
            'owner_email' => is_string($data['owner_email'] ?? null) ? Str::lower(trim($data['owner_email'])) : '',
        ], [
            'owner_name' => 'required|string|max:255',
            'owner_email' => 'required|email|max:255|unique:users,email',
        ], ['owner_email.unique' => 'Este e-mail já possui uma conta. Use um e-mail novo para o primeiro acesso.'])->validate();

        try {
            return DB::transaction(function () use ($actor, $fields, $owner) {
                $operator = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
                Gate::forUser($operator)->authorize('create', Tenant::class);
                $tenant = new Tenant($fields);
                $tenant->setup_required_since = now();
                $tenant->service_case_format = NumberingDefaults::SERVICE_CASE;
                $tenant->save();
                $this->audit->platform($operator, $tenant, 'tenant.created', 'tenant', $tenant->id,
                    after: $tenant->only(['slug', 'legal_name', 'trade_name', 'timezone', 'service_case_format']),
                    context: ['changed_fields' => array_keys($fields)]);

                // The temporary secret is never a valid password for any auth guard.
                $user = new User(['name' => $owner['owner_name'], 'email' => $owner['owner_email'], 'password' => Str::random(48)]);
                $password = app(OwnerFirstAccess::class)->initialize($user);
                app(DefineTenantOwner::class)->register($operator, $tenant, $user);
                try {
                    $this->context->activate($user, $tenant);
                    app(PermissionSeeder::class)->run();
                } finally {
                    $this->context->clear();
                }

                return ['tenant' => $tenant, 'email' => $user->email, 'password' => $password];
            }, 3);
        } catch (UniqueConstraintViolationException $failure) {
            if (Tenant::where('slug', $fields['slug'])->exists()) {
                throw ValidationException::withMessages(['slug' => 'Este identificador já está em uso.']);
            }
            if (User::where('email', $owner['owner_email'])->exists()) {
                throw ValidationException::withMessages(['owner_email' => 'Este e-mail já possui uma conta.']);
            }
            throw $failure;
        }
    }

    public function execute(User $actor, Tenant $tenant, array $data): Tenant
    {
        return DB::transaction(function () use ($actor, $tenant, $data) {
            $tenant = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('update', $tenant);

            $before = $tenant->only(['slug', 'legal_name', 'trade_name', 'timezone']);
            $tenant->fill(TenantProfile::validate($data, current: $tenant));
            $changed = array_keys($tenant->getDirty());
            $tenant->save();

            $this->audit->platform($actor, $tenant, 'tenant.updated', 'tenant', $tenant->id,
                $before, $tenant->only(['slug', 'legal_name', 'trade_name', 'timezone']),
                ['changed_fields' => $changed]);

            return $tenant;
        });
    }
}
