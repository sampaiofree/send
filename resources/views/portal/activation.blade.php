@extends('portal.layout')
@section('title', 'Ativar acesso')
@section('content')
@php
    $login = $employee ? route('filament.app.auth.login') : route('portal.login', ['tenant' => $company->slug]);
@endphp
<main class="mx-auto max-w-lg px-5 py-10 sm:py-16">
    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        <x-filament::icon icon="heroicon-o-key" class="mb-3 size-10 rounded-lg bg-slate-100 p-2 text-[#203B56]"/>
        <h1 class="text-2xl font-semibold tracking-tight">{{ $employee ? 'Ativar acesso à equipe' : 'Ativar acesso ao portal' }}</h1>
        <div id="claim-success" role="status" tabindex="-1" @if(!$success) hidden @endif class="mt-5 rounded-lg bg-emerald-50 p-4 text-sm text-emerald-900">
            <div class="flex items-start gap-3">
                <x-filament::icon icon="heroicon-o-check-circle" class="size-5 shrink-0"/>
                <p>Seu acesso está ativo. {{ $employee ? 'Entre com seu e-mail e sua senha. Seu administrador atribuirá as permissões de trabalho.' : 'Entre com seu e-mail e sua senha para consultar os certificados.' }}</p>
            </div>
        </div>
        @unless($success)
            <div id="claim-error" role="alert" tabindex="-1" @if(!$fieldErrors) hidden @endif class="mt-4 rounded-lg bg-red-50 p-4 text-sm text-red-800">
                <div class="flex items-start gap-3">
                    <x-filament::icon icon="heroicon-o-exclamation-circle" class="size-5 shrink-0"/>
                    <div id="claim-error-message" class="space-y-2">
                        @foreach(collect($fieldErrors)->flatten()->unique() as $message)
                            <p>{{ $message }}</p>
                        @endforeach
                        @if($fieldErrors && !isset($fieldErrors['token']))
                            <p>Reabra o convite mais recente pelo e-mail para tentar novamente.</p>
                        @endif
                    </div>
                </div>
            </div>
            <div id="missing-token" hidden role="alert" class="mt-5 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm leading-relaxed text-amber-950">
                <div class="flex items-start gap-3">
                    <x-filament::icon icon="heroicon-o-exclamation-triangle" class="size-5 shrink-0 text-amber-700"/>
                    <div class="space-y-2">
                        <p class="font-semibold">Falta o link completo do convite</p>
                        <p>Abra o e-mail de convite mais recente e clique em <strong>{{ $employee ? 'Ativar acesso à equipe' : 'Ativar meu acesso' }}</strong>.</p>
                        <p>O link vale por 30 minutos e só funciona uma vez. Se o prazo passou ou o link não abrir, peça um novo convite à empresa.</p>
                    </div>
                </div>
            </div>
            <noscript>
                <p role="alert" class="mt-5 rounded-lg bg-amber-50 p-4 text-sm text-amber-950">Ative o JavaScript no navegador e reabra o link do convite recebido por e-mail. O convite é de uso único e vale por 30 minutos. Se o prazo passou, peça um novo convite à empresa.</p>
            </noscript>
            <form hidden novalidate method="post" action="{{ route($employee ? 'employee.claim' : 'portal.claim', ['tenant' => $company->slug]) }}" id="portal-activate" class="mt-4 space-y-4">
                @csrf
                <p class="text-sm leading-relaxed text-slate-600">Use o e-mail que recebeu o convite. O link é de uso único e vale por 30 minutos.</p>
                @foreach(['email' => 'E-mail', 'password' => 'Senha', 'password_confirmation' => 'Confirmar senha'] as $field => $label)
                    <div>
                        <label for="{{ $field }}" class="mb-2 block text-sm font-medium">{{ $label }}</label>
                        @if($field === 'password')
                            <p id="password-hint" class="mb-2 text-sm text-slate-600">Já tem conta no SEND? Use sua senha atual. Para uma conta nova, crie uma senha com pelo menos 12 caracteres.</p>
                        @endif
                        <input type="{{ $field === 'email' ? 'email' : 'password' }}" name="{{ $field }}" id="{{ $field }}" required
                            autocomplete="{{ $field === 'email' ? 'email' : 'new-password' }}" @if($field === 'email') value="{{ $email }}" @endif
                            aria-describedby="{{ $field === 'password' ? 'password-hint ' : '' }}{{ $field }}-error"
                            class="w-full rounded-lg border border-slate-300 px-3 py-3 focus:outline-2 focus:outline-[#203B56] aria-[invalid=true]:border-red-600">
                        <p id="{{ $field }}-error" role="alert" class="mt-1 text-sm text-red-700" hidden></p>
                    </div>
                @endforeach
                <button id="claim-submit" type="submit" disabled aria-live="polite" class="w-full rounded-lg bg-[#203B56] px-4 py-3 font-medium text-white disabled:opacity-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#203B56]">Ativar acesso</button>
            </form>
        @endunless
        <div class="mt-4 text-center text-sm text-slate-600">
            <span id="claim-login-hint" @if($success) hidden @endif>Já ativou seu acesso?</span>
            <a href="{{ $login }}" id="claim-login" @if($success) data-primary @endif
               class="justify-center font-medium text-[#203B56] underline data-primary:block data-primary:w-full data-primary:rounded-lg data-primary:bg-[#203B56] data-primary:px-4 data-primary:py-3 data-primary:text-base data-primary:text-white data-primary:no-underline">
                {{ $employee ? 'Entrar na empresa' : 'Entrar no portal' }}
            </a>
        </div>
    </div>
</main>
@unless($success)
    <script>
        (() => {
            const form = document.getElementById('portal-activate');
            const submit = document.getElementById('claim-submit');
            const missing = document.getElementById('missing-token');
            const failure = document.getElementById('claim-error');
            const success = document.getElementById('claim-success');
            const login = document.getElementById('claim-login');
            const loginHint = document.getElementById('claim-login-hint');
            const {email, password, password_confirmation: confirmation} = form.elements;
            const fields = [email, password, confirmation];
            let token = '';
            let sending = false;

            function showError(message) {
                document.getElementById('claim-error-message').textContent = message;
                failure.hidden = false;
                failure.focus();
            }

            function fieldError(input, message) {
                const feedback = document.getElementById(input.id + '-error');
                feedback.textContent = message || '';
                feedback.hidden = !message;
                input.setAttribute('aria-invalid', message ? 'true' : 'false');
            }

            function showErrors(errors) {
                fields.forEach(input => fieldError(input, errors[input.name]?.[0]));
                const first = form.querySelector('[aria-invalid="true"]');
                first?.focus();
                return Boolean(first);
            }

            function readInvitation(event) {
                const fragment = location.hash.slice(1);
                if (location.hash) history.replaceState(null, '', location.pathname);
                if (sending) return;
                if (event) {
                    form.reset();
                    showErrors({});
                    failure.hidden = success.hidden = true;
                    login.removeAttribute('data-primary');
                    loginHint.hidden = false;
                }

                token = /^[a-f0-9]{64}$/.test(fragment) ? fragment : '';
                form.hidden = submit.disabled = !token;
                missing.hidden = Boolean(token) || !failure.hidden;
                if (token) failure.hidden = true;
            }

            window.addEventListener('hashchange', readInvitation);
            readInvitation();

            fields.forEach(input => input.addEventListener('input', () => {
                fieldError(input);
                if (input === password) fieldError(confirmation);
            }));

            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (!token || sending) return;
                failure.hidden = true;

                const errors = {};
                if (!email.value) errors.email = ['Informe o e-mail que recebeu o convite.'];
                else if (email.value.length > 255) errors.email = ['Informe um e-mail com até 255 caracteres.'];
                else if (email.validity.typeMismatch) errors.email = ['Informe um e-mail válido.'];
                if (!password.value) errors.password = ['Informe sua senha.'];
                else if (new TextEncoder().encode(password.value).length > 72) errors.password = ['A senha ultrapassa 72 bytes. Use uma senha mais curta. Acentos e emojis podem ocupar mais de um byte.'];
                if (!confirmation.value) errors.password_confirmation = ['Confirme sua senha.'];
                else if (confirmation.value !== password.value) errors.password_confirmation = ['As senhas não coincidem. Digite a mesma senha nos dois campos.'];
                if (showErrors(errors)) return;

                const body = new URLSearchParams(new FormData(form));
                body.set('token', token);
                sending = submit.disabled = true;
                form.setAttribute('aria-busy', 'true');
                submit.textContent = 'Ativando…';
                fields.forEach(input => input.readOnly = true);

                try {
                    const response = await fetch(form.action, {
                        method: 'POST', headers: {Accept: 'application/json'}, body, redirect: 'error',
                        signal: AbortSignal.timeout?.(30000),
                    });
                    if (response.status === 419) {
                        token = '';
                        form.hidden = true;
                        showError('Sua sessão expirou. Feche esta aba e reabra o convite pelo e-mail mais recente. Se o prazo passou, peça um novo convite à empresa.');
                        return;
                    }
                    if (response.status === 429) {
                        showError('Muitas tentativas. Aguarde alguns minutos e tente novamente. Se o convite expirar, peça outro à empresa.');
                        return;
                    }
                    if (response.status !== 200 && response.status !== 422) {
                        showError('Não foi possível confirmar a ativação. Tente entrar ou repita a operação em alguns minutos.');
                        return;
                    }
                    const result = await response.json();
                    if (response.status === 200 && result?.success === true) {
                        token = '';
                        form.hidden = true;
                        success.hidden = false;
                        login.setAttribute('data-primary', '');
                        loginHint.hidden = true;
                        success.focus();
                    } else if (response.status === 422) {
                        if (!showErrors(result?.errors ?? {})) {
                            showError('Confira o e-mail do convite e, se já tem conta no SEND, use sua senha atual. Se o convite expirou ou foi substituído, peça um novo à empresa.');
                        }
                    } else {
                        showError('Não foi possível confirmar a ativação. Tente entrar ou repita a operação em alguns minutos.');
                    }
                } catch {
                    showError('Não foi possível confirmar a ativação. Verifique sua conexão e tente entrar antes de repetir a ativação.');
                } finally {
                    password.value = confirmation.value = '';
                    fields.forEach(input => input.readOnly = false);
                    sending = false;
                    form.removeAttribute('aria-busy');
                    submit.disabled = !token;
                    submit.textContent = 'Ativar acesso';
                }
            });
        })();
    </script>
@endunless
@endsection
