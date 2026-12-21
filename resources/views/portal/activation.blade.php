@extends('portal.layout')
@section('title', 'Ativar acesso')
@section('content')
<main class="mx-auto max-w-lg px-5 py-10 sm:py-16">
    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        <x-filament::icon icon="heroicon-o-key" class="mb-3 size-10 rounded-lg bg-slate-100 p-2 text-[#203B56]"/>
        <h1 class="text-2xl font-semibold tracking-tight">{{ ($employee ?? false) ? 'Ativar acesso à equipe' : 'Ativar acesso ao portal' }}</h1>
        @if($success)
            <div class="mt-5 flex items-start gap-3 rounded-lg bg-emerald-50 p-4 text-sm text-emerald-900" role="status">
                <x-filament::icon icon="heroicon-o-check-circle" class="size-5 shrink-0"/>
                <p>Seu acesso está ativo. {{ ($employee ?? false) ? 'Entre com seu e-mail e sua senha. Seu administrador atribuirá as permissões de trabalho.' : 'Entre com seu e-mail e sua senha para consultar os certificados.' }}</p>
            </div>
            <a href="{{ ($employee ?? false) ? route('filament.app.auth.login') : route('portal.login', ['tenant' => $company->slug]) }}" class="mt-6 block rounded-lg bg-[#203B56] px-4 py-3 text-center font-medium text-white">{{ ($employee ?? false) ? 'Entrar na empresa' : 'Entrar no portal' }}</a>
        @else
            <p class="mt-2 text-sm leading-relaxed text-slate-600">Confirme o e-mail do convite. Se já possui uma conta, use sua senha atual. Para uma conta nova, escolha uma senha com pelo menos 12 caracteres.</p>
            @if(isset($fieldErrors['invite']) || isset($fieldErrors['token']))<p role="alert" class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-800">{{ $fieldErrors['invite'][0] ?? 'Reabra o link completo recebido para continuar.' }}</p>@endif
            <form novalidate method="post" action="{{ route(($employee ?? false) ? 'employee.claim' : 'portal.claim', ['tenant' => $company->slug]) }}" data-submit-label="Ativando…" id="portal-activate" class="mt-6 space-y-5">
                @csrf
                <input type="hidden" name="token" id="invite-token">
                @foreach(['email' => 'E-mail', 'password' => 'Senha', 'password_confirmation' => 'Confirmar senha'] as $field => $label)
                    <div>
                        <label for="{{ $field }}" class="mb-2 block text-sm font-medium">{{ $label }}</label>
                        <input type="{{ $field === 'email' ? 'email' : 'password' }}" name="{{ $field }}" id="{{ $field }}" autocomplete="{{ $field === 'email' ? 'email' : 'new-password' }}" @if($field === 'email') value="{{ $email }}" @endif required @if(isset($fieldErrors[$field])) aria-invalid="true" aria-describedby="{{ $field }}-error" @endif class="w-full rounded-lg border border-slate-300 px-3 py-3 focus:outline-2 focus:outline-[#203B56] aria-[invalid=true]:border-red-600">
                        @if(isset($fieldErrors[$field]))<p id="{{ $field }}-error" role="alert" class="mt-1 text-sm text-red-700">{{ $fieldErrors[$field][0] }}</p>@endif
                    </div>
                @endforeach
                <p id="missing-token" class="text-sm text-slate-600" hidden>Abra novamente o link completo do convite para continuar.</p>
                <button id="claim-submit" type="submit" disabled class="w-full rounded-lg bg-[#203B56] px-4 py-3 font-medium text-white disabled:opacity-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#203B56]">Ativar acesso</button>
                <noscript><p>Ative JavaScript para ler o convite individual.</p></noscript>
            </form>
            <script>
                (() => {
                    const token = location.hash.slice(1);
                    if (/^[a-f0-9]{64}$/.test(token)) {
                        document.getElementById('invite-token').value = token;
                        document.getElementById('claim-submit').disabled = false;
                        history.replaceState(null, '', location.pathname);
                    } else {
                        document.getElementById('missing-token').hidden = false;
                    }
                })();
            </script>
        @endif
    </div>
</main>
@endsection
