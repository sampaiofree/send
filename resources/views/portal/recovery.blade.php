@extends('portal.layout')
@section('title', 'Recuperar senha')
@section('content')
<main class="mx-auto max-w-lg px-5 py-10 sm:py-16">
    <div class="space-y-5 rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        <h1 class="text-2xl font-semibold">{{ $reset ? 'Redefinir senha' : 'Recuperar senha' }}</h1>
        @if($sent)
            <p role="status">Se houver uma conta com acesso ativo, enviaremos as instruções ao endereço informado.</p>
        @else
            @if($reset)<p>Escolha uma senha com pelo menos 12 caracteres e no máximo 72 bytes. A mudança vale para todos os clientes da conta.</p>@endif
            @if(!empty($fieldErrors))<p role="alert" class="text-red-700">Confira os dados e reabra o link original. Caso tenha expirado, solicite outro.</p>@endif
            <form method="post" class="space-y-4" data-submit-label="Processando…">
                @csrf
                @if($reset)
                    <input type="hidden" id="recovery-token" name="token">
                    <script>
                        document.getElementById('recovery-token').value = location.hash.slice(1);
                        history.replaceState(null, '', location.pathname);
                    </script>
                @endif
                @foreach(['email'=>'E-mail'] + ($reset ? ['password'=>'Nova senha','password_confirmation'=>'Confirmar senha'] : []) as $field=>$label)
                    <div>
                        <label class="text-sm font-medium" for="{{ $field }}">{{ $label }}</label>
                        <input class="mt-1 w-full rounded-lg border border-slate-300 p-3" required name="{{ $field }}" id="{{ $field }}" type="{{ $field === 'email' ? 'email' : 'password' }}" autocomplete="{{ $field === 'email' ? 'email' : 'new-password' }}">
                        @isset($fieldErrors[$field])<p role="alert" class="text-sm text-red-700">{{ $fieldErrors[$field][0] }}</p>@endisset
                    </div>
                @endforeach
                <button class="w-full rounded-lg bg-[#203B56] px-4 py-3 font-medium text-white">{{ $reset ? 'Salvar senha' : 'Enviar instruções' }}</button>
            </form>
        @endif
        <a class="block text-sm underline" href="{{ route('portal.login',['tenant'=>$company->slug]) }}">Voltar ao login</a>
    </div>
</main>
@endsection
