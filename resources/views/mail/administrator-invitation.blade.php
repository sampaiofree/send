@if ($purpose === \App\Enums\AdministratorInvitePurpose::Provision)
    <p>Você recebeu um convite para assumir a propriedade de {{ $tenantName }} no SEND.</p>
    <p>Ao aceitar, você terá acesso total à empresa. A titularidade é única e permanente.</p>
@else
    <p>Você recebeu um convite para recuperar o acesso administrativo a {{ $tenantName }} no SEND. A titularidade da empresa permanece a mesma.</p>
@endif
<p>O convite é individual, de uso único e válido durante 30 minutos.</p>
<p><a href="{{ $acceptUrl }}">Aceitar convite administrativo</a></p>
<p>Se você já possui conta no SEND, confirme a senha atual. Se for uma nova conta, escolha sua senha.</p>
<p>Se não reconhece esta solicitação, ignore esta mensagem.</p>
