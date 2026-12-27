<?php

namespace App\Http\Controllers;

use App\Actions\Authorization\ManageEmployeeAccess;
use App\Models\Tenant;
use Illuminate\Http\Request;

final class EmployeeActivationController
{
    use HandlesInviteActivation;

    public function show(string $tenant)
    {
        return $this->page($this->tenant($tenant), employee: true);
    }

    public function claim(Request $request, string $tenant, ManageEmployeeAccess $claim)
    {
        return $this->activate($request, $this->tenant($tenant), $claim->claim(...), employee: true);
    }

    private function tenant(string $slug): Tenant
    {
        $tenant = Tenant::where('slug', $slug)->firstOrFail();
        abort_unless(ManageEmployeeAccess::available($tenant), 404);

        return $tenant;
    }
}
