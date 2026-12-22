# Catálogo de status do atendimento e dos certificados

SEND · Referência da implementação em 22/12/2026

[Índice](../README.md) · [Atendimento centralizado](../SEND-PRD-Atendimento-Centralizado-v1.0.md) · [Regras de negócio](BRD_2.md)

## Status global do atendimento

O campo `service_cases.status` registra o ciclo de vida da ficha. A lista e o cabeçalho mostram também a etapa de trabalho conforme as permissões. A proposta emitida tem precedência no resumo quando existe outro rascunho. Cada solicitação, revisão da proposta, OS e certificado conserva sua situação própria.

| Código | Status exibido | Significado |
|---|---|---|
| `open` | Aberto | Estado inicial. Permanece aberto mesmo quando a OS é concluída ou cancelada. |
| `completed` | Concluído | Encerramento manual por usuário autorizado, após conclusão da OS e conferência de devoluções e revisões pendentes. |
| `cancelled` | Cancelado | Cancelamento com justificativa e histórico, sem equipamento pendente de devolução e sem OS ou com OS cancelada. |

Na ficha centralizada, qualquer usuário com acesso ao atendimento pode cancelá-lo antes de existir uma proposta. Desde o primeiro rascunho é necessária a permissão **Cancelar atendimentos com proposta gerada**. O cancelamento da OS é uma operação separada. A equipe pode devolver os equipamentos após interromper a execução.

**Exemplo.** Um atendimento pode estar **Aberto**, com proposta **Aprovada**, OS **Cancelada** e equipamento **Liberado para devolução**. O atendimento só pode ser cancelado depois de registrar a devolução efetiva de todos os equipamentos.

[Status global](../../app/Enums/ServiceCaseStatus.php) · [Encerramento do atendimento](../../app/Actions/ServiceCases/CloseCase.php) · [Cancelamento da OS](../../app/Actions/WorkOrders/CancelWorkOrder.php)

## Etapa atual e indicadores do Fluxo

A área **Fluxo** calcula a etapa ao abrir a ficha pelo endereço com `?aba=fluxo`. O resumo usa o encerramento global quando existir. Nos atendimentos abertos, a OS visível orienta a operação. Sem ela, o resumo acompanha a proposta ou a solicitação acessível. Uma revisão comercial pode estar pendente durante a execução. A espera por liberação da OS termina quando o planejamento é liberado.

| Indicador | Como ler |
|---|---|
| Serviços do plano executados | Quantidades realizadas compatíveis com as linhas da revisão liberada, limitadas ao planejado por linha. Repetições e execuções aproveitadas seguem o mesmo cálculo da OS. Dispensa não soma execução. |
| Equipamentos recebidos | Ativos distintos recebidos sobre o total de recebidos mais os previstos que faltam. Equipamentos identificados contam uma vez. Lotes ainda sem identificação usam as quantidades por tipo, descontando os recebidos disponíveis daquele tipo. |
| Equipamentos devolvidos | Ativos com último evento **Devolvido** sobre os ativos já recebidos. A liberação para devolução mantém a pendência. |
| Certificados publicados | Serviços executados com documento vigente e PDF pronto sobre os que exigem documento. Uma destinação autorizada retira a obrigação pendente. Cada execução conta uma vez, inclusive durante uma correção. |

Os cartões mostram datas e responsáveis disponíveis. A duração usa a entrada na etapa quando existe data confiável. As pendências e os atalhos respeitam o acesso do perfil. Consulte [CaseFlow](../../app/Services/ServiceCases/CaseFlow.php) e [CaseFlowProgress](../../app/Services/ServiceCases/CaseFlowProgress.php).

## 1. Solicitação do cliente

| Código | Status exibido | Significado |
|---|---|---|
| `draft` | Rascunho | Pedido salvo. Quem tem permissão de edição pode ajustar os dados e os itens. |
| `awaiting_proposal` | Aguardando proposta | Pedido encaminhado ao comercial. Na ficha sem proposta ou OS, quem gerencia solicitações pode ajustar os dados e itens sem trocar o cliente. O comercial pode definir serviço, modalidade e valor negociado. |
| `converted` | Convertida em proposta | Uma proposta foi criada a partir do pedido. O aceite do cliente é uma etapa posterior. |
| `linked` | Vinculada à proposta | Situação legada. A proposta já existia quando a solicitação foi aberta para registrar o recebimento dos equipamentos. |
| `cancelled` | Cancelada | Pedido encerrado sem gerar proposta. A justificativa permanece registrada. |

**Campo** `customer_requests.status` · [Códigos e rótulos](../../app/Enums/CustomerRequestStatus.php) · [Edição e precificação](../../app/Actions/CustomerRequests/ManageCustomerRequests.php)

## 2. Proposta comercial

Cada revisão tem uma situação própria. O aceite vale para a revisão identificada.

| Código | Status exibido | Significado |
|---|---|---|
| `draft` | Rascunho | Revisão em elaboração, com itens e condições comerciais editáveis. |
| `awaiting_approval` | Aguardando aprovação | Revisão emitida, dentro da validade e aguardando decisão do cliente. |
| `approved` | Aprovada | Aceite do cliente registrado para aquela revisão. Na configuração padrão da SEND, o primeiro aceite válido cria a OS em rascunho. |
| `rejected` | Recusada | Recusa do cliente registrada para aquela revisão. |
| `expired` | Vencida | O prazo de validade passou enquanto a revisão aguardava aprovação. |

O sistema calcula **Vencida** ao exibir uma revisão pendente cuja data de validade já passou no fuso horário da empresa. O vencimento posterior preserva um aceite válido já registrado.

**Campo** `proposal_revisions.status` · [Cálculo e rótulos](../../app/Models/ProposalRevision.php) · [BRD, seção 5.1](BRD_2.md#51-estados-da-revisão-de-proposta)

## 3. Ordem de serviço

| Código | Status exibido | Significado |
|---|---|---|
| `draft` | Rascunho | OS criada, com planejamento pendente de liberação. A execução ainda não está autorizada. |
| `open` | Liberada | Planejamento liberado para execução. |
| `in_progress` | Em execução | A execução dos serviços começou. |
| `completed` | Concluída | A OS foi encerrada após a verificação das condições de conclusão. |
| `cancelled` | Cancelada | Interrompe execução e novas entradas, preservando as devoluções, os planos, as execuções e os certificados já existentes. |

**Campo** `work_orders.operational_status` · [Códigos e rótulos](../../app/Enums/WorkOrderStatus.php)

## 4. Revisão da ordem de serviço

A revisão identifica uma versão do planejamento. A equipe pode preparar uma nova revisão enquanto executa os serviços da versão liberada.

| Código | Status exibido | Significado |
|---|---|---|
| `draft` | Em elaboração | Planejamento em preparação, ainda sem autorização para executar as alterações. |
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
| `published` | Publicado | Revisão oficial vigente. O PDF e o conteúdo publicado são imutáveis. |
| `superseded` | Substituído | Uma nova revisão do mesmo certificado foi publicada. A revisão anterior permanece no histórico. |
| `cancelled` | Cancelado | Publicação cancelada com justificativa. O sistema preserva o PDF e o histórico. O cancelamento não reativa uma revisão anterior. |

**Correções após a publicação.** A nova revisão mantém o número do certificado. A revisão publicada continua vigente durante a preparação da correção, salvo cancelamento. A substituição ocorre quando a nova revisão é publicada.

**Filtros da fila.** “Não iniciados” identifica serviços que ainda precisam de documento. “Para publicar” reúne revisões aprovadas. “Certificados que posso aprovar” considera as autorizações técnicas do usuário. Esses filtros não criam novos códigos de status.

**Campo** `certificate_revisions.status` · [Códigos e rótulos](../../app/Enums/CertificateStatus.php) · [Conferência da revisão](../../app/Models/CertificateRevision.php) · [Fila de trabalho](../../app/Services/Certificates/CertificateWorkQueue.php) · [BRD, seções 9.1 e 10](BRD_2.md#91-estados-da-revisão-documental)

## Referências de implementação

- A [lista de atendimentos](../../app/Filament/Resources/ServiceCaseResource.php) e o [cabeçalho da ficha](../../app/Filament/Resources/ServiceCaseResource/Pages/ViewServiceCase.php) mostram o status global e o resumo das etapas autorizadas. “Pendentes” e “Ativas” agrupam situações para pesquisa.
- A [modelagem lógica, seção 11.3](../engenharia/Modelagem_Banco_Dados_MVP.md) menciona `abandoned` para certificados. O [fluxo implementado de revisão documental](../../database/migrations/2026_12_19_000047_enable_certificate_cancellation.php) admite os sete códigos acima. Neste catálogo, **Abandonada** se aplica à revisão da OS.
