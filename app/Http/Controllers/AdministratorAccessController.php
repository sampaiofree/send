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
            'password' => ['required', 'string', 'max:72'],
            'password_confirmation' => ['required', 'string', 'same:password'],
        ]);

        if ($validator->fails()) {
            return $this->page(
                'Confira os campos e reabra o link do convite para tentar novamente.',
                status: 422,
                fieldErrors: $validator->errors()->toArray(),
                email: $request->input('email'),
            );
        }

        try {
            $data = $validator->validated();
            $claim->execute($data['token'], $data['email'], $data['password']);
        } catch (ValidationException $exception) {
            $errors = $exception->errors();

            return $this->page(
                $errors['invite'][0] ?? 'Confira os campos e reabra o link do convite para tentar novamente.',
                status: 422,
                fieldErrors: $errors,
                email: $request->input('email'),
            );
        }

        return $this->page(success: true);
    }

    private function page(?string $error = null, bool $success = false, int $status = 200, array $fieldErrors = [], mixed $email = null)
    {
        // No redirect/old-input flash on errors: neither bearer credentials
        // nor passwords go into the session. The user can reopen the link.
        $email = is_string($email) ? mb_substr($email, 0, 255) : '';

        return response()->view('auth.administrator-access', compact('error', 'success', 'fieldErrors', 'email'), $status)
            ->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
