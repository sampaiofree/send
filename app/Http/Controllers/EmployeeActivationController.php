<?php

namespace App\Http\Controllers;

use App\Actions\Authorization\ManageEmployeeAccess;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class EmployeeActivationController
{
    public function show(string $tenant)
    {
        return $this->page($this->tenant($tenant));
    }

    public function claim(Request $request, string $tenant, ManageEmployeeAccess $claim)
    {
        $company = $this->tenant($tenant);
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
            $claim->claim($company, $data['token'], $data['email'], $data['password']);
        } catch (ValidationException $failure) {
            return $this->page($company, $email, $failure->errors(), status: 422);
        }

        return $this->page($company, success: true);
    }

    private function tenant(string $slug): Tenant
    {
        $tenant = Tenant::where('slug', $slug)->firstOrFail();
        abort_unless(ManageEmployeeAccess::available($tenant), 404);

        return $tenant;
    }

    private function page(Tenant $company, string $email = '', array $fieldErrors = [], bool $success = false, int $status = 200)
    {
        return response()->view('portal.activation', compact('company', 'email', 'fieldErrors', 'success') + ['employee' => true], $status)
            ->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }
}
