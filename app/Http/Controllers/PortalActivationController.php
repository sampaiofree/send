<?php

namespace App\Http\Controllers;

use App\Actions\Portal\ClaimCustomerPortalInvite;
use App\Models\Tenant;
use App\Services\Portal\PortalAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class PortalActivationController
{
    public function show(string $tenant, PortalAccess $access)
    {
        return $this->page($access->tenant($tenant));
    }

    public function claim(Request $request, string $tenant, PortalAccess $access, ClaimCustomerPortalInvite $claim)
    {
        $company = $access->tenant($tenant);
        $email = is_string($request->input('email')) ? mb_substr($request->input('email'), 0, 255) : '';
        $validator = Validator::make($request->only(['email', 'password', 'password_confirmation', 'token']), [
            'email' => ['required', 'email', 'max:255'], 'password' => ['required', 'string', 'max:72'],
            'password_confirmation' => ['required', 'string', 'same:password'], 'token' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]+$/'],
        ]);
        if ($validator->fails()) {
            return $this->page($company, $email, $validator->errors()->toArray(), status: 422);
        }
        try {
            $data = $validator->validated();
            $claim->execute($company, $data['token'], $data['email'], $data['password']);
        } catch (ValidationException $failure) {
            return $this->page($company, $email, $failure->errors(), status: 422);
        }

        return $this->page($company, success: true);
    }

    private function page(Tenant $company, string $email = '', array $fieldErrors = [], bool $success = false, int $status = 200)
    {
        return response()->view('portal.activation', compact('company', 'email', 'fieldErrors', 'success'), $status)
            ->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }
}
