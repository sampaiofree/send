<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Integrations\TenantMailer;
use App\Services\Portal\PortalAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class PortalPasswordController
{
    public function forgot(Request $request, string $tenant, PortalAccess $access)
    {
        $company = $access->tenant($tenant);
        $sent = $request->isMethod('post');
        if ($sent) {
            $email = is_string($request->input('email')) ? mb_strtolower(trim($request->input('email'))) : '';
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $actor = User::where('email', $email)->first();
                $eligible = $actor && $access->links($actor, $company)->exists();
                Password::sendResetLink(['email' => $email, 'id' => $eligible ? $actor->id : 0], function (User $user, string $token) use ($company, $access) {
                    if ($access->links($user, $company)->exists()) {
                        $url = rtrim(config('app.url'), '/').route('portal.reset', ['tenant' => $company->slug], false).'#'.$token;
                        try {
                            app(TenantMailer::class)->send($company, $user->email, 'Redefinir senha do portal', 'portal.reset-link', compact('company', 'url'));
                        } catch (\Throwable) {
                            Log::warning('portal.reset_delivery_failed', ['tenant_id' => $company->id]);
                        }
                    }
                });
            }
        }

        return response()->view('portal.recovery', compact('company', 'sent') + ['reset' => false])->header('Cache-Control', 'private, no-store');
    }

    public function reset(Request $request, string $tenant, PortalAccess $access, ActivityRecorder $audit)
    {
        $company = $access->tenant($tenant);
        $fieldErrors = [];
        if ($request->isMethod('post')) {
            $validator = Validator::make($request->only(['email', 'password', 'password_confirmation', 'token']), [
                'email' => 'required|email|max:255', 'password' => 'required|string|min:12|max:72|confirmed', 'token' => 'required|string|size:64',
            ]);
            if (! $validator->fails() && strlen($validator->validated()['password']) <= 72) {
                $data = $validator->validated();
                $data['email'] = mb_strtolower(trim($data['email']));
                $success = DB::transaction(function () use ($company, $access, $audit, $data) {
                    $company = Tenant::whereKey($company->id)->lockForUpdate()->firstOrFail();
                    $user = User::where('email', $data['email'])->lockForUpdate()->first();
                    if (! $user || ! ($link = $access->links($user, $company)->first())) {
                        return false;
                    }

                    return Password::reset($data, function (User $user, string $password) use ($audit, $company, $link) {
                        $user->forceFill(['password' => $password, 'remember_token' => null])->save();
                        $audit->portal($user, $company, $link->customer_id, $link->id, 'portal.password_reset', 'user', $user->id);
                    }) === Password::PASSWORD_RESET;
                });
                if ($success) {
                    return redirect()->route('portal.login', ['tenant' => $tenant])->with('portal_password_updated', true);
                }
            }
            $fieldErrors = $validator->errors()->toArray() ?: ['token' => ['Link inválido ou expirado.']];
        }

        return response()->view('portal.recovery', compact('company', 'fieldErrors') + ['reset' => true, 'sent' => false], $fieldErrors ? 422 : 200)->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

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
                Password::deleteToken($user);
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
