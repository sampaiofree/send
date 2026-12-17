<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Acesso administrativo — SEND</title>
    @vite(['resources/css/app.css'])
    <link rel="stylesheet" href="{{ asset('fonts/filament/filament/inter/index.css') }}">
    <style>body { font-family: "Inter Variable", ui-sans-serif, sans-serif; }</style>
</head>
<body class="min-h-screen bg-[#F5F7FA] text-[#172B3A]">
    <main class="mx-auto max-w-lg px-5 py-12 sm:py-20">
        <p class="mb-6 text-xl font-semibold text-[#203B56]">SEND</p>
        <div class="rounded-xl border border-slate-200 bg-white p-6 sm:p-8">
            <h1 class="text-2xl font-semibold tracking-tight">Acesso administrativo</h1>
            @if ($success)
                <p role="status" class="mt-4 text-sm text-green-800">Convite aceito. Entre no painel empresarial com sua conta.</p>
                <a href="{{ route('filament.app.auth.login') }}" class="mt-6 block rounded-lg bg-[#203B56] px-4 py-3 text-center font-medium text-white">Entrar no painel empresarial</a>
            @else
                <p class="mt-3 text-sm leading-relaxed text-slate-600">Confirme seu e-mail e sua senha atual. Para uma nova conta, defina uma senha exclusiva de pelo menos 12 caracteres.</p>
                @if ($error)
                    <p role="alert" class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-800">{{ $error }}</p>
                @endif
                <form novalidate action="{{ route('administrator-access.claim') }}" method="post" class="mt-6 space-y-5" id="administrator-claim">
                    @csrf
                    <input type="hidden" name="token" id="invite-token">
                    <div>
                        <label class="block text-sm font-medium mb-2" for="email">E-mail</label>
                        <input required type="email" id="email" name="email" autocomplete="email" value="{{ $email }}"
                            @if (isset($fieldErrors['email'])) aria-invalid="true" aria-describedby="email-error" @endif
                            class="w-full rounded-lg border border-slate-300 px-3 py-3 focus:outline-2 focus:outline-[#203B56] aria-[invalid=true]:border-red-600">
                        @if (isset($fieldErrors['email']))
                            <p id="email-error" class="mt-1 text-sm text-red-800">{{ $fieldErrors['email'][0] }}</p>
                        @endif
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-2" for="password">Senha</label>
                        <input required type="password" id="password" name="password" autocomplete="current-password"
                            @if (isset($fieldErrors['password'])) aria-invalid="true" aria-describedby="password-error" @endif
                            class="w-full rounded-lg border border-slate-300 px-3 py-3 focus:outline-2 focus:outline-[#203B56] aria-[invalid=true]:border-red-600">
                        @if (isset($fieldErrors['password']))
                            <p id="password-error" class="mt-1 text-sm text-red-800">{{ $fieldErrors['password'][0] }}</p>
                        @endif
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-2" for="password_confirmation">Confirmar senha</label>
                        <input required type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password"
                            @if (isset($fieldErrors['password_confirmation'])) aria-invalid="true" aria-describedby="password_confirmation-error" @endif
                            class="w-full rounded-lg border border-slate-300 px-3 py-3 focus:outline-2 focus:outline-[#203B56] aria-[invalid=true]:border-red-600">
                        @if (isset($fieldErrors['password_confirmation']))
                            <p id="password_confirmation-error" class="mt-1 text-sm text-red-800">{{ $fieldErrors['password_confirmation'][0] }}</p>
                        @endif
                    </div>
                    <p id="missing-token" class="text-sm text-slate-600" role="status" hidden>Abra o link completo recebido por e-mail para aceitar o convite.</p>
                    <button disabled id="claim-submit" type="submit" class="w-full rounded-lg bg-[#203B56] px-4 py-3 font-medium text-white disabled:opacity-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#203B56]">Aceitar convite</button>
                    <noscript><p>Ative JavaScript para ler o convite individual.</p></noscript>
                </form>
                <script>
                    (() => {
                        const token = location.hash.slice(1);
                        const submit = document.getElementById('claim-submit');
                        if (/^[a-f0-9]{64}$/.test(token)) {
                            document.getElementById('invite-token').value = token;
                            history.replaceState(null, '', location.pathname);
                            submit.disabled = false;
                        } else {
                            document.getElementById('missing-token').hidden = false;
                        }
                        document.getElementById('administrator-claim').addEventListener('submit', () => {
                            submit.disabled = true;
                            submit.textContent = 'Confirmando…';
                        });
                    })();
                </script>
            @endif
        </div>
    </main>
</body>
</html>
