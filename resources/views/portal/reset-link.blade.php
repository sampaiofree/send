<p>Recebemos um pedido para redefinir sua senha no portal de {{ $company->getFilamentName() }}. Caso não tenha solicitado, ignore esta mensagem.</p>
<a href="{{ $url }}">Redefinir senha</a>
<p>O link vale por {{ config('auth.passwords.users.expire') }} minutos.</p>
