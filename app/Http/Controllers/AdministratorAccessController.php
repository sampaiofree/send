<?php

namespace App\Http\Controllers;

use App\Actions\Platform\ClaimAdministratorInvite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AdministratorAccessController
{
    public function show()
    {
        return $this->page();
    }

    public function claim(Request $request, ClaimAdministratorInvite $claim)
    {
        $validator = Validator::make($request->only(['token', 'email', 'password', 'password_confirmation']), [
            'token' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]+$/'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:72', 'confirmed'],
        ]);

        if ($validator->fails()) {
            return $this->page('Preencha os dados corretamente e confirme a senha. Abra o link do convite novamente.', false, 422);
        }

        try {
            $data = $validator->validated();
            $claim->execute($data['token'], $data['email'], $data['password']);
        } catch (ValidationException $exception) {
            return $this->page($exception->validator->errors()->first(), false, 422);
        }

        return $this->page(success: true);
    }

    private function page(?string $error = null, bool $success = false, int $status = 200)
    {
        // No redirect/old-input flash on errors: neither bearer credentials
        // nor passwords go into the session. The user can reopen the link.
        return response()->view('auth.administrator-access', compact('error', 'success'), $status)
            ->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
