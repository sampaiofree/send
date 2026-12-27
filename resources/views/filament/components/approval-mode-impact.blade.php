<div class="space-y-3 text-sm leading-6 text-gray-600 dark:text-gray-300">
    <p>
        @if($mode === 'profile')
            Quem já tem a permissão <strong>Aprovar certificados</strong> poderá aprovar certificados e laudos de todos os serviços, acreditados ou não. As autorizações por serviço ficarão guardadas.
        @else
            A permissão <strong>Aprovar certificados</strong> passará a exigir também autorização técnica vigente para cada serviço e classificação. As autorizações vigentes voltarão a valer.
        @endif
    </p>
    <p>
        @if($professionals === 1)
            Somente o proprietário em acesso total tem essa permissão.
        @else
            <strong>{{ $professionals }} profissionais ativos</strong> têm essa permissão, incluindo o proprietário em acesso total.
        @endif
    </p>
    <p>
        @if($approvals === 0)
            Não há documentos aprovados aguardando publicação.
        @elseif($approvals === 1)
            <strong>1 documento</strong> ainda não publicado precisará de nova aprovação.
        @else
            <strong>{{ $approvals }} documentos</strong> ainda não publicados precisarão de nova aprovação.
        @endif
        O histórico e os documentos publicados serão preservados.
    </p>
</div>
