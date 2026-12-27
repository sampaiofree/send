@php
    use App\Enums\AssetCustodyEventType;
    use App\Enums\CertificateStatus;
    use App\Enums\CustomerRequestStatus;
    use App\Enums\ExecutionItemStatus;
    use App\Enums\PermissionKey;
    use App\Enums\ServiceExecutionStatus;
    use App\Enums\WorkOrderRevisionStatus;
    use App\Enums\WorkOrderStatus;
    use App\Models\Certificate;
    use App\Services\ServiceCases\CaseAccess;
    use App\Services\Tenancy\TenantContext;

    $access = new CaseAccess(auth()->user());
    $sections = [];

    if ($access->requests) {
        $sections[] = [
            'title' => 'Solicitação do cliente',
            'icon' => 'heroicon-o-clipboard-document-list',
            'intro' => 'O encaminhamento conclui o pedido. A equipe comercial pode iniciar a proposta depois, sem alterar a solicitação original.',
            'statuses' => [
                [CustomerRequestStatus::Draft, 'É possível editar dados e itens. Para encaminhar, confirme o pedido com cliente e solicitante ativos e pelo menos um item salvo.'],
                [CustomerRequestStatus::Completed, 'O pedido fica disponível para consulta. Os ajustes comerciais passam a ser feitos na proposta.'],
                [CustomerRequestStatus::Cancelled, 'O pedido foi encerrado sem gerar proposta. Só é possível cancelar um rascunho, com justificativa e sem devoluções pendentes.'],
            ],
            'field' => 'customer_requests.status',
            'note' => 'A ficha também exibe os códigos antigos awaiting_proposal, converted e linked como Concluída. O vínculo para recebimento em proposta direta não indica encaminhamento.',
            'rules' => 'RN-CLI-001 · RN-PRO-001',
            'permissions' => [PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage],
        ];
    }

    if ($access->commercial) {
        $sections[] = [
            'title' => 'Proposta comercial',
            'icon' => 'heroicon-o-document-text',
            'intro' => 'Ao iniciar a proposta de uma solicitação concluída, o sistema já cria e vincula a revisão 00. Sair da edição preserva o rascunho. Apenas consultar a ficha não cria proposta.',
            'statuses' => [
                ['draft', 'Complete os itens e as condições comerciais. Confira a prévia e confirme a emissão.', 'Rascunho'],
                ['awaiting_approval', 'A revisão foi emitida. O compartilhamento com o cliente é uma ação separada. Registre a resposta na revisão correspondente.', 'Aguardando aprovação'],
                ['approved', 'O cliente aceitou esta revisão. O primeiro aceite válido coloca a OS na fila de abertura.', 'Aprovada'],
                ['rejected', 'O cliente recusou esta revisão. Para apresentar novas condições, prepare outra revisão com justificativa.', 'Recusada'],
                ['expired', 'A validade terminou sem aceite. Para renovar a oferta, prepare outra revisão. O vencimento não desfaz um aceite anterior.', 'Vencida'],
                ['cancelled', 'A equipe encerrou a negociação com justificativa antes do primeiro aceite. Os equipamentos recebidos ainda podem ser devolvidos.', 'Cancelada'],
            ],
            'field' => 'proposal_revisions.status · proposals.cancelled_at',
            'note' => 'Uma nova revisão começa em Rascunho. Antes da primeira OS, isso impede aprovar a revisão anterior. A resposta anterior permanece no histórico. O cancelamento encerra a proposta inteira. Após valid_until, no fuso da empresa, a revisão pendente aparece como expired, mas mantém o código awaiting_approval. Para iniciar pelo pedido, é preciso poder consultá-lo, convertê-lo e elaborar propostas.',
            'rules' => 'RN-PRO-001 · RN-PRO-003 · RN-PRO-005 · RN-OS-002',
            'permissions' => [PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsConvert, PermissionKey::ProposalsManage, PermissionKey::ProposalsShare, PermissionKey::ProposalsRecordDecision],
        ];
    }

    if ($access->orders) {
        $sections[] = [
            'title' => 'Ordem de serviço',
            'icon' => 'heroicon-o-briefcase',
            'intro' => 'Depois dos serviços, o fluxo indica os documentos pendentes, as devoluções e os demais impedimentos, nessa ordem. Quando tudo estiver resolvido, a equipe pode confirmar a conclusão da OS.',
            'statuses' => [
                [WorkOrderStatus::AwaitingOpening, 'O cliente já autorizou o serviço. Selecione Abrir OS para assumir a coordenação e iniciar o planejamento. Consultar a ficha não altera a situação.'],
                [WorkOrderStatus::Planning, 'A execução ainda não está autorizada. Confira o responsável, o escopo, os itens e a autorização aplicável antes de liberar o plano.'],
                [WorkOrderStatus::Open, 'A equipe pode iniciar os serviços do plano liberado. Abrir a tela de execução não registra o início.'],
                [WorkOrderStatus::InProgress, 'A equipe já iniciou a execução. Registre o trabalho realizado e trate as divergências em relação ao plano.'],
                [WorkOrderStatus::Completed, 'A equipe encerrou a OS após verificar as pendências. A ficha reflete essa conclusão automaticamente.'],
                [WorkOrderStatus::Cancelled, 'Novas execuções e entradas ficam bloqueadas. O histórico permanece e pode ser necessário devolver equipamentos.'],
            ],
            'field' => 'work_orders.operational_status',
            'rules' => 'RN-OS-002 · RN-OS-005 · RN-OS-010 · RN-OS-011',
            'permissions' => [PermissionKey::WorkOrdersManage, PermissionKey::WorkOrdersAssign, PermissionKey::WorkOrdersRelease, PermissionKey::WorkOrdersClose, PermissionKey::WorkOrdersCancel],
        ];
        $sections[] = [
            'title' => 'Revisão da OS',
            'icon' => 'heroicon-o-document-duplicate',
            'intro' => 'A revisão identifica uma versão do planejamento. Enquanto a equipe prepara alterações, a versão já liberada continua valendo.',
            'statuses' => [
                [WorkOrderRevisionStatus::Draft, 'As mudanças ainda precisam de liberação para orientar a execução.'],
                [WorkOrderRevisionStatus::Released, 'Este é o plano vigente para a equipe.'],
                [WorkOrderRevisionStatus::Superseded, 'Uma nova versão foi liberada. A anterior permanece no histórico.'],
                [WorkOrderRevisionStatus::Abandoned, 'A equipe encerrou a preparação desta versão sem liberá-la.'],
            ],
            'field' => 'work_order_revisions.status',
            'rules' => 'RN-OS-005 · RN-OS-010',
            'permissions' => [PermissionKey::WorkOrdersRevise, PermissionKey::WorkOrdersRelease],
        ];
        $sections[] = [
            'title' => 'Execução',
            'icon' => 'heroicon-o-wrench-screwdriver',
            'intro' => 'Cada ocorrência tem suas próprias datas e reúne os serviços realizados. Uma OS pode ter várias ocorrências.',
            'statuses' => [
                [ServiceExecutionStatus::Open, 'A ocorrência foi criada e ainda não tem início registrado.'],
                [ServiceExecutionStatus::InProgress, 'O início foi registrado e o término continua em aberto.'],
                [ServiceExecutionStatus::Completed, 'O término foi registrado. A OS tem sua própria verificação de conclusão.'],
            ],
            'field' => 'service_executions.status',
            'rules' => 'RN-EXE-003 · RN-EXE-007',
            'permissions' => [PermissionKey::ExecutionsRecord],
        ];
        $sections[] = [
            'title' => 'Itens da execução',
            'icon' => 'heroicon-o-queue-list',
            'intro' => 'Cada item registra o que aconteceu com um serviço. Diferenças em relação ao planejamento precisam ser avaliadas. Registrar um serviço extra não autoriza sua execução.',
            'statuses' => [
                [ExecutionItemStatus::Pending, 'O serviço ainda não começou.'],
                [ExecutionItemStatus::InProgress, 'O início foi registrado. Falta informar o resultado.'],
                [ExecutionItemStatus::Performed, 'O serviço foi realizado. Confira se há exigência de documento.'],
                [ExecutionItemStatus::NotPerformed, 'O serviço não foi realizado. O registro exige um motivo.'],
                [ExecutionItemStatus::Interrupted, 'O trabalho começou e foi interrompido. O registro exige justificativa.'],
            ],
            'field' => 'service_execution_items.status',
            'rules' => 'RN-EXE-003 · RN-EXE-004',
            'permissions' => [PermissionKey::ExecutionsRecord, PermissionKey::WorkOrdersReconcile],
        ];
    }

    if ($access->orders || isset($tabs['recebimento'])) {
        $sections[] = [
            'title' => 'Equipamentos',
            'icon' => 'heroicon-o-inbox-arrow-down',
            'intro' => 'Equipamentos identificados ou vinculados aparecem como Não recebido até a primeira entrada física. Depois, a situação indica a última movimentação. O histórico acompanha a passagem da solicitação para a OS. Na modalidade Externo, o recebimento físico é opcional.',
            'statuses' => [
                [AssetCustodyEventType::Received, 'A empresa recebeu o equipamento. A autorização para executar o serviço depende da OS.'],
                [AssetCustodyEventType::ConditionChecked, 'A equipe registrou a conferência do equipamento recebido.'],
                [AssetCustodyEventType::Released, 'O equipamento está pronto para entrega, mas continua sob custódia até o registro da devolução.'],
                [AssetCustodyEventType::Returned, 'A entrega foi registrada. O equipamento pode ser recebido novamente.'],
            ],
            'field' => 'asset_custody_events.event_type',
            'note' => 'É possível devolver o equipamento a partir de Recebido, Conferido ou Liberado para devolução.',
            'rules' => 'RN-EXE-005',
            'permissions' => [PermissionKey::CustodyRecord],
        ];
    }

    if ($access->orders && auth()->user()->can('viewAny', Certificate::class)) {
        $sections[] = [
            'title' => 'Certificados e laudos',
            'icon' => 'heroicon-o-document-check',
            'intro' => 'O fluxo conta cada serviço que exige documento uma vez. “Não iniciado” indica que ainda não há revisão em trabalho. “PDF pendente” indica que o sistema ainda não reconhece a publicação como pronta.',
            'statuses' => [
                [CertificateStatus::Draft, 'O documento está em preparação e pode ser editado.'],
                [CertificateStatus::AwaitingApproval, 'A revisão foi enviada para conferência. Verifique os dados técnicos e registre o resultado.'],
                [CertificateStatus::AwaitingApproval, app(TenantContext::class)->tenant()->usesProfileCertificateApproval()
                    ? 'A conferência foi registrada. Quem tem a permissão Aprovar certificados pode aprovar esta versão e o PDF conferido.'
                    : 'A conferência foi registrada. A aprovação exige autorização técnica vigente para o serviço e a classificação.', CertificateStatus::AwaitingApproval->label(checked: true)],
                [CertificateStatus::Returned, 'Há correções a fazer. Retome o rascunho e envie a revisão novamente.'],
                [CertificateStatus::Approved, 'A aprovação técnica foi registrada. Falta publicar. Alterar o conteúdo invalida a aprovação.'],
                [CertificateStatus::Published, 'O conteúdo e o PDF são imutáveis. Durante uma correção, a publicação continua vigente até a substituição ou o cancelamento.'],
                [CertificateStatus::Superseded, 'Uma nova revisão foi publicada. A anterior continua no histórico.'],
                [CertificateStatus::Cancelled, 'A publicação foi cancelada com justificativa. O PDF fica preservado e nenhuma revisão anterior é reativada.'],
            ],
            'field' => 'certificate_revisions.status',
            'note' => 'Em awaiting_approval, o campo checked_event_id distingue Para conferir (sem conferência) de Para aprovar (com conferência).',
            'rules' => 'RN-CER-001 · RN-CER-008',
            'permissions' => [PermissionKey::CertificatesDraft, PermissionKey::CertificatesReview, PermissionKey::CertificatesApprove, PermissionKey::CertificatesPublish, PermissionKey::CertificatesRevise, PermissionKey::CertificatesCancel],
        ];
    }

    $statusLabel = static fn (array $row): string => $row[2]
        ?? ($row[0] instanceof CertificateStatus ? $row[0]->label() : $row[0]->getLabel());
@endphp

<x-filament::modal id="case-flow-guide" slide-over sticky-header width="2xl">
    <x-slot name="heading">Guia do fluxo de atendimento</x-slot>

    <div class="space-y-5 text-sm leading-6 text-gray-600 dark:text-gray-300 wrap-anywhere">
        <div class="rounded-xl bg-sky-50 p-4 dark:bg-sky-950/50">
            <p class="text-xs font-semibold text-sky-800 dark:text-sky-300">Neste atendimento</p>
            <p class="mt-1 text-base font-semibold text-gray-950 dark:text-white">{{ $current['title'] }}</p>
            @if($advanceDescription)
                <p class="mt-1">{{ $advanceDescription }}</p>
            @elseif($advance?->isDisabled() && $advance->getTooltip())
                <p class="mt-1">{{ $advance->getTooltip() }}</p>
            @endif
        </div>

        <div class="space-y-2">
            <p>O atendimento não tem <strong>status</strong> próprio. Entre os documentos visíveis para seu perfil, o cabeçalho prioriza a OS, depois a proposta e por último a solicitação.</p>
            <p>A <strong>etapa atual</strong> mostra o que fazer ou o resultado alcançado. Por exemplo, uma OS cancelada ainda pode aguardar a devolução de um equipamento.</p>
        </div>

        <div>
            <h3 class="mb-2 font-semibold text-gray-950 dark:text-white">Status por área</h3>
            <div class="divide-y divide-gray-200 rounded-xl border border-gray-200 dark:divide-white/10 dark:border-white/10">
                @foreach($sections as $section)
                    <details class="group">
                        <summary class="flex cursor-pointer list-none items-center gap-3 rounded-lg px-4 py-3 font-medium text-gray-950 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-sky-600 dark:text-white dark:hover:bg-white/5 dark:focus-visible:outline-sky-400">
                            <x-filament::icon :icon="$section['icon']" class="size-5 shrink-0 text-sky-700 dark:text-sky-300" />
                            <span class="flex-1">{{ $section['title'] }}</span>
                            <x-filament::icon icon="heroicon-m-chevron-down" class="size-4 shrink-0 text-gray-500 group-open:rotate-180 dark:text-gray-400" />
                        </summary>
                        <div class="space-y-4 px-4 pt-1 pb-4">
                            <p>{{ $section['intro'] }}</p>
                            <dl class="space-y-3">
                                @foreach($section['statuses'] as $row)
                                    <div>
                                        <dt class="font-semibold text-gray-950 dark:text-white">{{ $statusLabel($row) }}</dt>
                                        <dd>{{ $row[1] }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                            <details class="rounded-lg bg-gray-50 px-3 py-2 dark:bg-white/5">
                                <summary class="cursor-pointer font-medium text-sky-800 dark:text-sky-300">Referência técnica</summary>
                                <div class="mt-3 space-y-3">
                                    <p>Campo <code>{{ $section['field'] }}</code></p>
                                    <dl class="space-y-1">
                                        @foreach($section['statuses'] as $row)
                                            <div class="flex flex-wrap justify-between gap-x-3">
                                                <dt>{{ $statusLabel($row) }}</dt>
                                                <dd><code>{{ $row[0]->value ?? $row[0] }}</code></dd>
                                            </div>
                                        @endforeach
                                    </dl>
                                    @isset($section['note'])
                                        <p>{{ $section['note'] }}</p>
                                    @endisset
                                    <p class="font-semibold">Permissões relacionadas</p>
                                    <dl class="space-y-2">
                                        @foreach($section['permissions'] as $permission)
                                            <div>
                                                <dt>{{ $permission->label() }}</dt>
                                                <dd class="text-xs"><code>{{ $permission->value }}</code></dd>
                                            </div>
                                        @endforeach
                                    </dl>
                                    <p>{{ $section['rules'] }}</p>
                                </div>
                            </details>
                        </div>
                    </details>
                @endforeach
            </div>
        </div>
    </div>
</x-filament::modal>
