# Catálogo de status do atendimento e dos certificados

SEND · Referência da implementação local em 24/12/2026

[Índice](../README.md) · [Atendimento centralizado](../modulos/atendimento/SEND-PRD-Atendimento-Centralizado-v1.0.md) · [Regras de negócio](BRD_2.md)

## Execução e elaboração · 24/12/2026

Em **Certificados e laudos**, **A elaborar** reúne as ocorrências executadas com obrigação documental em aberto e sem documento. Em elaboração, Devolvidos, Para conferir, Para aprovar, Aprovados, Publicados e Cancelados refletem a revisão em trabalho. Uma revisão nova pode coexistir com um PDF publicado vigente. O contador do menu representa A elaborar.

**Aguardando responsável** indica um rascunho devolvido à fila. **Aguardando correção técnica** indica um pedido associado à versão do registro técnico. Nenhum dos dois altera o estado físico **Executado**. Ver [D01–D10](../modulos/atendimento/SEND-PRD-Atendimento-Execucao-Certificados-v1.0.md).

## Status por etapa

A ficha mostra o status do documento mais avançado que o perfil pode consultar. A OS tem prioridade sobre a proposta e a proposta sobre a solicitação. O Atendimento não tem status, cancelamento ou conclusão próprios. O [modelo de Atendimento](../../app/Models/ServiceCase.php) preserva as fichas encerradas no fluxo anterior e bloqueia sua edição. Se o perfil não puder consultar rascunhos de OS, uma OS ainda sem plano liberado não entra no resumo dele.

Ao lado do número, o selo identifica o documento e seu status por texto e cor. A proposta em rascunho ou vencida usa âmbar. Aguardando aprovação usa azul, aprovada usa verde e recusada usa vermelho. A solicitação e a OS seguem as cores dos respectivos estados.

Na negociação, a criação de uma revisão muda o resumo para **Proposta em rascunho**. O PDF e a resposta permanecem vinculados à revisão emitida. O selo cinza **Proposta cancelada** prevalece sobre as revisões. Uma OS cancelada ainda pode ter uma devolução pendente. O Fluxo orienta essa tarefa enquanto o cabeçalho mostra **OS cancelada**.

[Resumo por perfil](../../app/Services/ServiceCases/CaseAccess.php) · [Cancelamento da OS](../../app/Actions/WorkOrders/CancelWorkOrder.php)

## Etapa atual e indicadores do Fluxo

A barra abaixo do resumo e a área **Fluxo** (`?aba=fluxo`) usam o mesmo cálculo da etapa atual para o perfil ativo. O azul indica a etapa em curso, o âmbar sinaliza atenção, o vermelho indica interrupção e o verde indica conclusão. A OS visível orienta a operação. Sem ela, o resumo acompanha a proposta ou a solicitação acessível. Uma revisão comercial pode estar pendente durante a execução. A espera por liberação da OS termina quando o planejamento é liberado.

Após o encaminhamento, **Solicitação concluída** aparece como marco concluído e **Aguardando proposta** indica a tarefa atual do comercial. Ambos começam no mesmo instante. O marco permanece após a criação da proposta. O perfil que só vê a solicitação encontra a conclusão uma única vez, como etapa atual. Preservar a origem das propostas diretas sem inventar um encaminhamento.

| Indicador | Como ler |
|---|---|
| Serviços do plano executados | Quantidades realizadas compatíveis com as linhas da revisão liberada, limitadas ao planejado por linha. Repetições e execuções aproveitadas seguem o mesmo cálculo da OS. Dispensa não soma execução. |
| Equipamentos recebidos | Ativos distintos recebidos sobre o total de recebidos mais os previstos que faltam. Equipamentos identificados contam uma vez. Lotes ainda sem identificação usam as quantidades por tipo, descontando os recebidos disponíveis daquele tipo. |
| Equipamentos devolvidos | Ativos com último evento **Devolvido** sobre os ativos já recebidos. A liberação para devolução mantém a pendência. |
| Certificados publicados | Serviços executados com documento vigente e PDF pronto sobre os que exigem documento. Uma destinação autorizada retira a obrigação pendente. Cada execução conta uma vez, inclusive durante uma correção. |

Os cartões mostram datas e responsáveis disponíveis. A duração usa a entrada na etapa quando existe data confiável. As pendências e os atalhos respeitam o acesso do perfil. Consulte [CaseFlow](../../app/Services/ServiceCases/CaseFlow.php) e [CaseFlowProgress](../../app/Services/ServiceCases/CaseFlowProgress.php).

## Barra de avanço do atendimento

A barra apresenta até uma ação principal. Uma orientação curta explica o próximo passo e aponta quando há uma gravação ou confirmação posterior. Se a ação estiver bloqueada, exibir a pendência. Se estiver oculta pelo perfil, omitir também a orientação. O [cálculo da etapa](../../app/Services/ServiceCases/CaseFlow.php) indica a tarefa e a [ficha](../../app/Filament/Resources/ServiceCaseResource/Pages/ShowsCaseAdvance.php) verifica o acesso e o destino. A navegação não grava transições.

| Etapa visível | Ação e efeito |
|---|---|
| Solicitação em rascunho | **Encaminhar ao comercial** exige cliente e solicitante ativos, ao menos um item salvo e confirmação. |
| Aguardando proposta | **Iniciar proposta** cria e vincula o rascunho ao pedido concluído e abre **Proposta → Informações** para edição. Sair do formulário preserva o rascunho criado. |
| Proposta ou revisão em elaboração | **Gerar proposta** abre a folha salva. Na folha, exige confirmação da emissão. |
| Aguardando aprovação | **Enviar ao cliente** abre a conferência da revisão emitida para quem pode compartilhar. Para quem pode registrar decisões, **Registrar resposta** aparece após o primeiro lote dessa revisão ou desde a emissão se o perfil não puder enviar. **Proposta → Resposta do cliente** permanece acessível independentemente do envio. |
| Avaliar nova proposta | **Preparar nova revisão** exige justificativa e preserva o documento anterior. Uma proposta vencida ainda pode receber recusa em **Resposta do cliente**. |
| Proposta cancelada | A ficha fica em consulta comercial. Se houver equipamento a devolver, orientar **Registrar devolução**. |
| Aguardando abertura da OS | **Abrir OS** exige confirmação e registra quem assumiu a coordenação e quando. |
| OS em planejamento | **Liberar OS** leva à folha e exige confirmação do plano. O responsável, o escopo e a autorização comercial permanecem obrigatórios quando aplicáveis. |
| Aguardando execução ou em execução | **Iniciar execução** abre o registro. **Continuar execução** abre as ocorrências da OS. A gravação operacional governa a etapa. |
| Documentação ou devolução pendente | **Regularizar documentação** e **Registrar devolução** levam à área correspondente. A operação permanece individual. |
| Verificar pendências ou aguardar conclusão da OS | **Conferir pendências da OS** abre os impedimentos. Com o plano apto, **Concluir OS** leva à confirmação na mesma área. |
| OS concluída | A ficha reflete a conclusão da OS automaticamente. |
| Solicitação cancelada ou etapa sem ação autorizada | A barra mantém a etapa em consulta. |

## 1. Solicitação do cliente

| Código | Status exibido | Significado |
|---|---|---|
| `draft` | Rascunho | Pedido salvo. Quem tem permissão de edição pode ajustar os dados e os itens. |
| `completed` | Concluída | Encaminhada ao comercial. A criação da proposta preserva a versão da solicitação. |
| `cancelled` | Cancelada | Pedido encerrado sem gerar proposta. A justificativa permanece registrada. |

Só o rascunho pode ser editado ou cancelado. A [política de acesso](../../app/Policies/CustomerRequestPolicy.php) exige consulta e `customer_requests.cancel` nos dois fluxos. O cancelamento exige justificativa. A ficha centralizada deve permitir alterações e estar sem proposta, OS ou devolução pendente. Para editar e encaminhar, é preciso gerenciar solicitações.

| Código do fluxo anterior | Rótulo anterior | Exibição na ficha centralizada |
|---|---|---|
| `awaiting_proposal` | Aguardando proposta | Concluída |
| `converted` | Convertida em proposta | Concluída |
| `linked` | Vinculada à proposta | Concluída |

Nas empresas ainda sem conciliação, os códigos anteriores continuam em uso. Na ficha, **Aguardando proposta** é uma fila comercial. Inclui os pedidos concluídos ou encaminhados que ainda não têm proposta vinculada. O filtro **Pendentes** de solicitações reúne essa fila e os rascunhos. O [vínculo de recebimento](../../app/Actions/ServiceCases/StartCaseReceipt.php) em uma proposta direta cria uma origem de custódia sem registrar encaminhamento. Ele não faz o pedido voltar à fila.

**Campo** `customer_requests.status` · [Códigos e rótulos](../../app/Enums/CustomerRequestStatus.php) · [Edição e precificação](../../app/Actions/CustomerRequests/ManageCustomerRequests.php)

## 2. Proposta comercial

Cada revisão tem uma situação própria. O aceite vale para a revisão identificada. A negociação inicial termina com aprovação ou cancelamento. O cancelamento é registrado na proposta e preserva as situações anteriores de cada revisão.

| Código | Status exibido | Significado |
|---|---|---|
| `draft` | Rascunho | Revisão em elaboração, com itens e condições comerciais editáveis. |
| `awaiting_approval` | Aguardando aprovação | Revisão emitida, dentro da validade e aguardando decisão do cliente. |
| `approved` | Aprovada | Aceite do cliente registrado para aquela revisão. Em todas as empresas, o primeiro aceite válido cria a OS em **Aguardando abertura**. |
| `rejected` | Recusada | Recusa do cliente registrada para aquela revisão. |
| `expired` | Vencida | O prazo de validade passou enquanto a revisão aguardava aprovação. |
| `cancelled` | Cancelada | Negociação encerrada com justificativa antes do primeiro aceite. O sistema usa `proposals.cancelled_at`, com registro da pessoa responsável. |

O sistema calcula **Vencida** ao exibir uma revisão pendente cuja data de validade já passou no fuso horário da empresa. A data indicada ainda é válida. A partir do dia seguinte, uma consulta mostra **Vencida**, sem rotina agendada nem alteração do código persistido. O vencimento posterior preserva um aceite válido já registrado.

**Resumo e filtros.** A [situação comercial](../../app/Filament/Resources/ProposalResource.php) filtra pela última revisão. Um novo rascunho prevalece sobre a revisão emitida. A confirmação de uma alteração comercial com motivo já cria o rascunho. Antes da primeira OS, bloqueia o envio e o aceite da revisão anterior. Uma pendência legada exige preparar a revisão e mantém os dois bloqueios. A recusa permanece possível enquanto a emitida aguarda decisão. Uma proposta cancelada aparece no filtro **Cancelada** e sai das pendências e dos demais filtros de situação comercial. O filtro **Pendentes** inclui rascunhos para quem elabora propostas e revisões aguardando resposta dentro da validade para quem registra decisões.

**[Resumo da operação](../ux/Mapa_Telas_Navegacao_MVP.md#filas-da-visão-geral).** O filtro **Pendentes de ação** reúne rascunhos, recusadas e vencidas. **Aguardando aprovação** reúne as emitidas dentro da validade que ainda aguardam decisão. **Canceladas** prevalece sobre a situação da revisão. Aprovadas ficam fora dos três grupos. Os cartões respeitam o perfil e a empresa selecionados.

**Pendências do rascunho.** **A confirmar** indica uma classificação pendente na importação. Ao salvar o item na proposta, é obrigatório escolher uma classificação. **A definir** no total indica que falta um preço. Nenhum deles muda o estado da revisão. A [prévia em PDF e a emissão](../../app/Actions/Proposals/IssueProposalRevision.php) exigem a conferência dos itens importados e da classificação. Ver [D1 a D3](../modulos/comercial/SEND-PRD-Precos-por-Classificacao-v1.0.md#8-decisões-em-aberto).

**Campo** `proposal_revisions.status` · [Cálculo e rótulos](../../app/Models/ProposalRevision.php) · [BRD, seção 5.1](BRD_2.md#51-estados-da-revisão-de-proposta)

## 3. Ordem de serviço

| Código | Status exibido | Significado |
|---|---|---|
| `awaiting_opening` | Aguardando abertura | O cliente aprovou a proposta. O laboratório pode consultar e confirmar a abertura. |
| `draft` | Em planejamento | A equipe pode editar o plano. A execução depende de liberação. |
| `open` | Liberada | Planejamento liberado para execução. |
| `in_progress` | Em execução | A execução dos serviços começou. |
| `completed` | Concluída | A OS foi encerrada após a verificação das condições de conclusão. |
| `cancelled` | Cancelada | Interrompe execução e novas entradas, preservando as devoluções, os planos, as execuções e os certificados já existentes. |

O filtro **Ativas** inclui `open` e `in_progress`. A fila distingue **Aguardando abertura** e **Em planejamento**. A revisão do plano continua em rascunho até a liberação. O [cancelamento](../../app/Policies/WorkOrderPolicy.php) exige `work_orders.cancel`, acesso à OS e situação aguardando abertura, em planejamento, liberada ou em execução.

Na [Visão geral](../ux/Mapa_Telas_Navegacao_MVP.md#filas-da-visão-geral), **Aguardando execução** agrupa as OS autorizadas em **Aguardando abertura**, **Em planejamento** e **Liberada**. É um filtro de consulta. A autorização para executar continua dependendo da liberação. **Em execução** e **Concluídas** têm cartões próprios. **Canceladas** aparece somente com resultados visíveis.

**Campo** `work_orders.operational_status` · [Códigos e rótulos](../../app/Enums/WorkOrderStatus.php)

## 4. Revisão da ordem de serviço

A revisão identifica uma versão do planejamento. A equipe pode preparar uma nova revisão enquanto executa os serviços da versão liberada. A ficha identifica as duas revisões para os perfis autorizados. O status operacional da OS continua no cabeçalho.

| Código | Status exibido | Significado |
|---|---|---|
| `draft` | Rascunho | Planejamento em preparação, ainda sem autorização para executar as alterações. |
| `released` | Liberada | Versão do planejamento vigente para a execução. |
| `superseded` | Substituída | Outra revisão foi liberada. A versão anterior permanece no histórico. |
| `abandoned` | Abandonada | A preparação dessa revisão foi encerrada sem liberação. |

**Campo** `work_order_revisions.status` · [Códigos e rótulos](../../app/Enums/WorkOrderRevisionStatus.php)

## 5. Certificado

O status pertence à revisão do certificado. Há **sete códigos e oito rótulos**. A conferência e a aprovação técnica compartilham o código `awaiting_approval`. O registro da conferência em `checked_event_id` determina qual rótulo aparece.

| Código | Status exibido | Significado |
|---|---|---|
| `draft` | Rascunho | Documento em preparação, ainda editável e sem publicação. |
| `awaiting_approval` | Para conferir | Revisão submetida. A conferência ainda não foi registrada. |
| `awaiting_approval` | Para aprovar | Conferência registrada. A aprovação técnica exige autorização vigente para o conteúdo exato. |
| `returned` | Devolvido | A conferência ou a aprovação identificou correções necessárias. O responsável pode retomar o rascunho. |
| `approved` | Aprovado | Conteúdo aprovado tecnicamente, aguardando publicação. Alterar o conteúdo antes da publicação invalida essa aprovação. |
| `published` | Publicado | Revisão vigente no sistema. O PDF e o conteúdo publicado são imutáveis. A demonstração não confere validade técnica oficial. |
| `superseded` | Substituído | Uma nova revisão do mesmo certificado foi publicada. A revisão anterior permanece no histórico. |
| `cancelled` | Cancelado | Publicação cancelada com justificativa. O sistema preserva o PDF e o histórico. O cancelamento não reativa uma revisão anterior. |

**Correções após a publicação.** A nova revisão mantém o número do certificado. A revisão publicada continua vigente durante a preparação da correção, salvo cancelamento. A substituição ocorre quando a nova revisão é publicada.

**Filtros da fila.** “Não iniciados” identifica serviços que ainda precisam de documento. “Para publicar” reúne revisões aprovadas. “Certificados que posso aprovar” exige a permissão de aprovação e, por serviço, a autorização técnica aplicável. Trocar o critério devolve revisões aprovadas ainda não publicadas a **Para aprovar**, mantendo a conferência. Esses filtros não criam novos códigos de status.

**Campo** `certificate_revisions.status` · [Códigos e rótulos](../../app/Enums/CertificateStatus.php) · [Conferência da revisão](../../app/Models/CertificateRevision.php) · [Fila de trabalho](../../app/Services/Certificates/CertificateWorkQueue.php) · [BRD, seções 9.1 e 10](BRD_2.md#91-estados-da-revisão-documental)

## 6. Visitas e itens de execução

Uma visita reúne ocorrências individuais de serviço. Concluir a visita preserva os estados dos itens, da OS e dos certificados.

| Registro | Códigos e rótulos locais | Como interpretar |
|---|---|---|
| [Visita](../../app/Enums/ServiceExecutionStatus.php) | `open` · Aberta, `in_progress` · Em andamento, `completed` · Concluída | O [registro da visita](../../app/Actions/Executions/RecordServiceExecution.php) usa as datas reais de início e término. O lançamento posterior pode registrar uma visita já concluída. |
| [Item](../../app/Enums/ExecutionItemStatus.php) | `pending` · Pendente, `in_progress` · Em execução, `performed` · Executado, `not_performed` · Não realizado, `interrupted` · Interrompido | Os três últimos são estados finais da ocorrência. A [repetição do serviço](../../app/Actions/Executions/RecordExecutionItem.php) preserva a ocorrência anterior. |

## 7. Custódia por equipamento

Na [lista do atendimento](../../app/Livewire/ServiceCases/CaseCustody.php), antes da primeira movimentação física, mostrar **Não se aplica** para modalidade **Externo** e **Não recebido** para as demais. O filtro distingue as duas situações. Somente a segunda admite recebimento. Quando já há movimentação, exibir a última situação registrada e preservar a devolução. A ação **Receber** depende da autorização e da origem de custódia. Não há evento gravado nem entrada para recibo até a confirmação.

O [último evento](../../app/Enums/AssetCustodyEventType.php) determina a situação do equipamento. A liberação para devolução ainda deixa o equipamento sob custódia. O [registro de movimentação](../../app/Actions/Custody/RecordAssetCustody.php) verifica acesso, contexto e pendências do equipamento antes de aceitar o próximo evento.

| Evento | Rótulo | Próximos eventos possíveis |
|---|---|---|
| `received` | Recebido | Conferido, liberado para devolução ou devolvido |
| `condition_checked` | Conferido | Liberado para devolução ou devolvido |
| `released` | Liberado para devolução | Devolvido |
| `returned` | Devolvido | Novo recebimento, quando autorizado |

## Referências de implementação

- A [lista de atendimentos](../../app/Filament/Resources/ServiceCaseResource.php) e o [cabeçalho da ficha](../../app/Filament/Resources/ServiceCaseResource/Pages/ViewServiceCase.php) mostram o status do documento visível mais avançado. “Pendentes” e “Ativas” agrupam situações para pesquisa.
- A [modelagem lógica, seção 11.3](../engenharia/Modelagem_Banco_Dados_MVP.md) menciona `abandoned` para certificados. O [fluxo implementado de revisão documental](../../database/migrations/2026_12_19_000047_enable_certificate_cancellation.php) admite os sete códigos acima. Neste catálogo, **Abandonada** se aplica à revisão da OS.
