<?php

namespace App\Http\Controllers;

use App\Actions\Portal\ClaimCustomerPortalInvite;
use App\Services\Portal\PortalAccess;
use Illuminate\Http\Request;

final class PortalActivationController
{
    use HandlesInviteActivation;

    public function show(string $tenant, PortalAccess $access)
    {
        return $this->page($access->tenant($tenant));
    }

    public function claim(Request $request, string $tenant, PortalAccess $access, ClaimCustomerPortalInvite $claim)
    {
        return $this->activate($request, $access->tenant($tenant), $claim->execute(...));
    }
}
