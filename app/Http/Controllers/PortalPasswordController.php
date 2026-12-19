<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Portal\PortalAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class PortalPasswordController
{
    public function update(Request $request, string $tenant, PortalAccess $access, ActivityRecorder $audit)
    {
        $company = $access->tenant($tenant);
        $actor = $access->actor($request);
        if (! $actor) {
            return redirect()->route('portal.login', ['tenant' => $tenant]);
        }
        $link = $access->selected($request, $company);
        abort_unless($link, 404);
        $validator = Validator::make($request->only(['current_password', 'password', 'password_confirmation']), [
            'current_password' => 'required|string|max:72', 'password' => 'required|string|min:12|max:72|confirmed',
        ]);
        try {
            $data = $validator->validate();
            DB::transaction(function () use ($company, $actor, $link, $access, $audit, $data) {
                $tenant = Tenant::whereKey($company->id)->lockForUpdate()->firstOrFail();
                $access->revalidate($actor, $tenant, $link);
                $user = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
                if (strlen($data['password']) > 72) {
                    throw ValidationException::withMessages(['password' => 'A senha deve ter no máximo 72 bytes.']);
                }
                if (strlen($data['current_password']) > 72 || ! Hash::check($data['current_password'], $user->password)) {
                    throw ValidationException::withMessages(['current_password' => 'Confira sua senha atual.']);
                }
                $user->forceFill(['password' => $data['password'], 'remember_token' => null])->save();
                $audit->portal($user, $tenant, $link->customer_id, $link->id, 'portal.password_changed', 'user', $user->id);
            });
        } catch (ValidationException $failure) {
            return response()->view('portal.account', compact('company', 'actor', 'link') + ['fieldErrors' => $failure->errors(), 'editingPassword' => true], 422)->header('Cache-Control', 'no-store, private');
        }
        Auth::guard('portal')->logout();
        $request->session()->forget(['portal_selection', 'portal_password_fingerprint']);
        $request->session()->regenerate();

        return redirect()->route('portal.login', ['tenant' => $tenant])->with('portal_password_updated', true);
    }
}
