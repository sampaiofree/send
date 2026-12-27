@extends('portal.layout')
@section('title', 'Minha conta')
@section('content')
<main class="mx-auto max-w-6xl space-y-5 px-5 py-8 sm:px-8 sm:py-10">
    <h1 class="text-2xl font-semibold tracking-tight">Minha conta</h1>
    <h2 class="text-lg font-semibold">Dados pessoais e acesso</h2>
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><dl class="grid gap-5 text-sm sm:grid-cols-2"><div><dt class="text-slate-500">Nome</dt><dd class="mt-1 break-words font-medium">{{ $actor->name }}</dd></div><div><dt class="text-slate-500">E-mail</dt><dd class="mt-1 break-words font-medium">{{ $actor->email }}</dd></div><div><dt class="text-slate-500">Cliente autorizado</dt><dd class="mt-1 break-words font-medium">{{ $link->customer_name }}</dd></div></dl><p class="mt-5 text-sm text-slate-600">Para suporte ao acesso, entre em contato com a empresa emissora.</p></section>
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <details @if($editingPassword ?? false) open @endif>
            <summary class="cursor-pointer font-semibold text-[#203B56]">Alterar senha</summary>
            <p class="mt-2 text-sm text-slate-600">Use a senha atual e escolha uma nova senha de pelo menos 12 caracteres. A senha vale para todos os clientes vinculados a esta conta. Entre novamente após salvar.</p>
            <form method="post" action="{{ route('portal.account.password', ['tenant' => $company->slug]) }}" data-submit-label="Salvando…" class="mt-4 max-w-lg space-y-4">@csrf
                @foreach(['current_password' => 'Senha atual', 'password' => 'Nova senha', 'password_confirmation' => 'Confirmar nova senha'] as $field => $label)
                    <div><label for="{{ $field }}" class="text-sm font-medium">{{ $label }}</label><input type="password" id="{{ $field }}" name="{{ $field }}" required autocomplete="{{ $field === 'current_password' ? 'current-password' : 'new-password' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm" @if(isset($fieldErrors[$field])) aria-invalid="true" aria-describedby="{{ $field }}-error" @endif>@if(isset($fieldErrors[$field]))<p role="alert" id="{{ $field }}-error" class="mt-1 text-sm text-red-700">{{ $fieldErrors[$field][0] }}</p>@endif</div>
                @endforeach
                <button type="submit" class="rounded-lg bg-[#203B56] px-4 py-2.5 text-sm font-medium text-white">Salvar nova senha</button>
            </form>
        </details>
    </section>
</main>
@endsection
