<?php

namespace App\Services\Portal;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use stdClass;

final class PortalAccess
{
    public static function available(Tenant $tenant): bool
    {
        return $tenant->status === TenantStatus::Active && ! DB::table('portal_transition_reports')->where('tenant_id', $tenant->id)->where('blocked', true)->exists();
    }

    public function tenant(string $slug): Tenant
    {
        $tenant = Tenant::query()->where('slug', $slug)->firstOrFail();
        abort_unless(self::available($tenant), 404);

        return $tenant;
    }

    /** Identity boundary: every portal link is selected from its actual actor and tenant. */
    public function links(User $actor, Tenant $tenant): Builder
    {
        abort_unless(self::available($tenant), 404);

        return DB::table('customer_portal_users as link')
            ->join('customers as customer', function (JoinClause $join) {
                $join->on('link.tenant_id', '=', 'customer.tenant_id')->on('link.customer_id', '=', 'customer.id');
            })
            ->join('tenants as tenant', 'link.tenant_id', '=', 'tenant.id')
            ->join('users as user', 'link.user_id', '=', 'user.id')
            ->join('customer_contacts as contact', function (JoinClause $join) {
                $join->on('contact.tenant_id', '=', 'link.tenant_id')->on('contact.customer_id', '=', 'link.customer_id')->on('contact.id', '=', 'link.customer_contact_id');
            })
            ->where('contact.active', true)->whereNull('contact.portal_revoked_at')->where('user.is_platform_admin', false)
            ->whereRaw('LOWER(TRIM(contact.email)) = user.email')
            ->whereNotExists(fn (Builder $q) => $q->from('customer_contacts as duplicate')->whereColumn('duplicate.tenant_id', 'link.tenant_id')->whereColumn('duplicate.customer_id', 'link.customer_id')->whereColumn('duplicate.id', '!=', 'contact.id')->whereRaw('LOWER(TRIM(duplicate.email)) = user.email'))
            ->where('link.tenant_id', $tenant->id)->where('link.user_id', $actor->id)
            ->where('tenant.status', 'active')->where('customer.active', true)->whereNull('user.disabled_at')
            ->where('link.status', 'active')->whereNull('link.disabled_at')
            ->select('link.customer_contact_id', 'contact.portal_full_access', 'contact.portal_version', 'link.id', 'link.tenant_id', 'link.customer_id', 'link.user_id', 'link.access_version', 'customer.legal_name as customer_name');
    }

    public function revalidate(User $actor, Tenant $tenant, stdClass $selection): stdClass
    {
        $link = $this->links($actor, $tenant)->where('link.id', $selection->id)->where('link.access_version', $selection->access_version)->first();
        $passwordHash = DB::table('users')->where('id', $actor->id)->value('password');
        abort_unless($link !== null && is_string($passwordHash) && hash_equals($actor->getAuthPassword(), $passwordHash), 404);

        return $link;
    }

    public function actor(Request $request): ?User
    {
        $actor = Auth::guard('portal')->user();
        $fingerprint = $request->session()->get('portal_password_fingerprint');
        if ($actor && (! is_string($fingerprint) || ! hash_equals(hash('sha256', $actor->getAuthPassword()), $fingerprint))) {
            Auth::guard('portal')->logout();
            $request->session()->forget(['portal_selection', 'portal_password_fingerprint']);
            $request->session()->regenerate();

            return null;
        }

        return $actor;
    }

    public function selected(Request $request, Tenant $tenant): ?stdClass
    {
        $actor = $this->actor($request);
        $selection = $request->session()->get('portal_selection');
        if (! $actor || ! is_array($selection) || ($selection['tenant_id'] ?? null) !== $tenant->id) {
            return null;
        }

        return $this->links($actor, $tenant)->where('link.id', $selection['id'])->where('link.access_version', $selection['version'])->first();
    }

    public function select(Request $request, stdClass $link): void
    {
        $request->session()->put('portal_selection', ['tenant_id' => $link->tenant_id, 'id' => $link->id, 'version' => $link->access_version]);
    }
}
