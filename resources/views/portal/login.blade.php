@extends('portal.layout')
@section('title', 'Entrar')
@section('content')
<main class="mx-auto max-w-lg px-5 py-10 sm:py-16">
    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        <x-filament::icon icon="heroicon-o-lock-closed" class="mb-3 size-10 rounded-lg bg-slate-100 p-2 text-[#203B56]"/>
        <h1 class="text-2xl font-semibold tracking-tight">Acesse seus certificados</h1>
        <p class="mt-2 text-sm leading-relaxed text-slate-600">Entre com o e-mail e a senha da sua conta de cliente.</p>
        @if(session('portal_password_updated'))<p role="status" class="mb-4 rounded-lg bg-green-50 p-3 text-sm text-green-800">Senha alterada. Entre com a nova senha.</p>@endif
            <form novalidate method="post" action="{{ route('portal.authenticate', ['tenant' => $company->slug]) }}" data-submit-label="Entrando…" class="mt-6 space-y-5">
            @csrf
            <div>
                <label for="email" class="mb-2 block text-sm font-medium">E-mail</label>
                <input type="email" id="email" name="email" autocomplete="email" value="{{ $email }}" required @if(isset($fieldErrors['email'])) aria-invalid="true" aria-describedby="email-error" @endif class="w-full rounded-lg border border-slate-300 px-3 py-3 focus:outline-2 focus:outline-[#203B56] aria-[invalid=true]:border-red-600">
                @if(isset($fieldErrors['email']))<p id="email-error" class="mt-1 text-sm text-red-700" role="alert">{{ $fieldErrors['email'][0] }}</p>@endif
            </div>
            <div>
                <label for="password" class="mb-2 block text-sm font-medium">Senha</label>
                <div class="relative">
                    <input type="password" id="password" name="password" autocomplete="current-password" required @if(isset($fieldErrors['password'])) aria-invalid="true" aria-describedby="password-error" @endif class="w-full rounded-lg border border-slate-300 px-3 py-3 pr-24 focus:outline-2 focus:outline-[#203B56] aria-[invalid=true]:border-red-600">
                    <button id="toggle-password" type="button" aria-controls="password" aria-pressed="false" class="absolute inset-y-1 right-1 rounded-md px-3 text-sm font-medium text-[#203B56] hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-[#203B56]">Mostrar</button>
                </div>
                @if(isset($fieldErrors['password']))<p id="password-error" class="mt-1 text-sm text-red-700" role="alert">{{ $fieldErrors['password'][0] }}</p>@endif
            </div>
            <button type="submit" class="w-full rounded-lg bg-[#203B56] px-4 py-3 font-medium text-white hover:bg-[#172B3A] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#203B56] disabled:opacity-60">Entrar</button>
        </form>
        <a class="mt-4 inline-block text-sm font-medium underline" href="{{ route('portal.forgot',['tenant'=>$company->slug]) }}">Esqueci minha senha</a>
        <p class="mt-5 border-t border-slate-200 pt-4 text-sm leading-relaxed text-slate-600">Precisa de um acesso ou de ajuda com a sua conta? Entre em contato com a empresa emissora.</p>
    </div>
</main>
<script>
    document.getElementById('toggle-password').addEventListener('click', (event) => {
        const button = event.currentTarget;
        const password = document.getElementById('password');
        const show = password.type === 'password';
        password.type = show ? 'text' : 'password';
        button.textContent = show ? 'Ocultar' : 'Mostrar';
        button.setAttribute('aria-pressed', String(show));
    });
</script>
@endsection
