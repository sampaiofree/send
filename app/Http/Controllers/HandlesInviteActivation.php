<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

trait HandlesInviteActivation
{
    private const HEADERS = ['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer'];

    private function activate(Request $request, Tenant $company, Closure $claim, bool $employee = false): Response|JsonResponse
    {
        // Keep validation local so neither the password nor the invitation is flashed to the session.
        try {
            $data = Validator::make($request->only(['email', 'password', 'password_confirmation', 'token']), [
                'email' => ['bail', 'required', 'string', 'max:255', 'email'],
                'password' => ['bail', 'required', 'string', static function (string $attribute, string $value, Closure $fail) {
                    if (strlen($value) > 72) {
                        $fail('A senha ultrapassa 72 bytes. Use uma senha mais curta. Acentos e emojis podem ocupar mais de um byte.');
                    }
                }],
                'password_confirmation' => ['bail', 'required', 'string', 'same:password'],
                'token' => ['bail', 'required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            ], [
                'email.required' => 'Informe o e-mail que recebeu o convite.',
                'email.max' => 'Informe um e-mail com até 255 caracteres.',
                'email' => 'Informe um e-mail válido.',
                'password.required' => 'Informe sua senha.',
                'password.string' => 'Informe uma senha válida.',
                'password_confirmation.same' => 'As senhas não coincidem. Digite a mesma senha nos dois campos.',
                'password_confirmation' => 'Confirme sua senha.',
                'token' => 'Abra o link completo do convite mais recente recebido por e-mail.',
            ])->validate();

            $claim($company, $data['token'], $data['email'], $data['password']);
        } catch (ValidationException $failure) {
            $fieldErrors = $failure->errors();
            if ($request->wantsJson()) {
                return response()->json(['errors' => $fieldErrors], 422, self::HEADERS);
            }

            $email = $request->input('email');

            return $this->page($company, $employee, $fieldErrors, is_string($email) ? mb_substr($email, 0, 255) : '');
        }

        return $request->wantsJson()
            ? response()->json(['success' => true], 200, self::HEADERS)
            : $this->page($company, $employee, success: true);
    }

    private function page(Tenant $company, bool $employee = false, array $fieldErrors = [], string $email = '', bool $success = false): Response
    {
        return response()->view('portal.activation', compact('company', 'employee', 'email', 'fieldErrors', 'success'), $fieldErrors ? 422 : 200, self::HEADERS);
    }
}
