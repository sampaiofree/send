<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\Portal\PortalAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class PortalSessionController
{
    public function show(string $tenant, PortalAccess $access)
    {
        $company = $access->tenant($tenant);

        return $this->loginPage($company);
    }

    public function login(Request $request, string $tenant, PortalAccess $access)
    {
        $company = $access->tenant($tenant);
        $validator = Validator::make($request->only(['email', 'password']), ['email' => ['required', 'email', 'max:255'], 'password' => ['required', 'string', 'max:72']]);
        $email = is_string($request->input('email')) ? mb_substr($request->input('email'), 0, 255) : '';
        if ($validator->fails()) {
            return $this->loginPage($company, $email, $validator->errors()->toArray(), 422);
        }
        $data = $validator->validated();
        $guard = Auth::guard('portal');
        if (strlen($data['password']) > 72 || ! $guard->attemptWhen(['email' => Str::lower(trim($data['email'])), 'password' => $data['password']],
            fn ($actor) => $access->links($actor, $company)->exists())) {
            return $this->loginPage($company, $email, ['email' => ['Não foi possível acessar o portal. Confira os dados e a situação do acesso.']], 422);
        }

        $request->session()->regenerate();
        $request->session()->forget('portal_selection');
        $request->session()->put('portal_password_fingerprint', hash('sha256', $guard->user()->getAuthPassword()));
        $links = $access->links($guard->user(), $company)->get();
        if ($links->count() === 1) {
            $access->select($request, $links->sole());
        }

        return redirect()->route('portal.certificates', ['tenant' => $tenant]);
    }

    public function choose(Request $request, string $tenant, PortalAccess $access)
    {
        $company = $access->tenant($tenant);
        $actor = $access->actor($request);
        if (! $actor) {
            return redirect()->route('portal.login', ['tenant' => $tenant]);
        }
        $selection = $request->session()->get('portal_selection');
        abort_if(($selection['tenant_id'] ?? null) === $company->id && ! $access->selected($request, $company), 403);
        $data = $request->validate(['link' => ['required', 'integer']]);
        $link = $access->links($actor, $company)->where('link.id', $data['link'])->first();
        abort_unless($link, 404);
        $access->select($request, $link);
        $request->session()->regenerate();

        return redirect()->route('portal.certificates', ['tenant' => $tenant]);
    }

    public function logout(Request $request, string $tenant, PortalAccess $access)
    {
        $access->tenant($tenant);
        Auth::guard('portal')->logout();
        $request->session()->forget(['portal_selection', 'portal_password_fingerprint']);
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect()->route('portal.login', ['tenant' => $tenant]);
    }

    private function loginPage(Tenant $company, string $email = '', array $fieldErrors = [], int $status = 200)
    {
        return response()->view('portal.login', compact('company', 'email', 'fieldErrors'), $status)->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }
}
