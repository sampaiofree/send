# DEV-031 — Aprovação e conversão em ordem de serviço

Implementação local autorizada após homologação da DEV-030 em 19/12/2026. Referências RN-PRO-006–009, RN-OS-002–008, RN-NUM-006, RN-TEN-005, CT-03, CT-05 e CA-03.

## Homologação na Atlas Metrologia (Demo)

Utilizar a conta anterior de homologação, com a permissão comercial `proposals.record_decision` adicionada na empresa fictícia. A configuração de proposta obrigatória foi ativada na Atlas para os testes.

| Cenário | Acesso | Resultado |
| --- | --- | --- |
| Solicitação sem proposta | [Rascunho de OS](http://send.test/app/ui-preview-atlas/work-orders/29) | Solicitação registrada, recebimento disponível, liberação bloqueada pela configuração |
| Primeiro aceite, com recebimento prévio | [Proposta DEMO-P-0010/26, rev. 01](http://send.test/app/ui-preview-atlas/proposals/2?revision=3) | Rascunho #28 reaproveitado, aceito e liberado como DEMO-OS-00316, rev. 00, 20 equipamentos |
| Alteração somente de preço | [Proposta rev. 02](http://send.test/app/ui-preview-atlas/proposals/2?revision=5) | R$ 3.400,00, mesma OS e revisão operacional 00 |
| Alteração de quantidade | [Proposta rev. 03](http://send.test/app/ui-preview-atlas/proposals/2?revision=6) | 21 equipamentos, nova revisão de OS em elaboração |
| Aceite posterior com revisão de OS em elaboração | [Proposta rev. 04](http://send.test/app/ui-preview-atlas/proposals/2?revision=7) | Adequação do texto à quantidade de 21, mantida a mesma revisão operacional 01 em elaboração após aplicação explícita do aceite |
| Conferência operacional | [DEMO-OS-00316](http://send.test/app/ui-preview-atlas/work-orders/28) e [comparação entre revisões](http://send.test/app/ui-preview-atlas/work-orders/28/revisoes/33?tab=comparison) | Revisão 00 vigente com 20 equipamentos, revisão 01 em elaboração com 21, recebimento original preservado |
| Primeiro aceite sem rascunho vinculado | [DEMO-P-0011/26](http://send.test/app/ui-preview-atlas/proposals/1?revision=1) e [OS gerada](http://send.test/app/ui-preview-atlas/work-orders/30) | OS criada automaticamente em rascunho, pronta para indicação do responsável e liberação |
| Teste livre | [Proposta em rascunho](http://send.test/app/ui-preview-atlas/proposals/3) | Disponível para formalização e registro de decisão |

A proposta DEMO-P-0010/26 mantém todas as revisões, incluindo os dois PDFs formalizados na DEV-030. A OS conserva o vínculo de origem com a revisão 01 e quatro aceites comerciais, com aplicações às revisões operacionais 00 e 01. A revisão 01 da OS permanece em elaboração para a homologação.

## Evidências do navegador

- [Bloqueio de liberação pela política](01-politica.png)
- [Rascunho antes do aceite](02-recebimento-previo.png)
- [Vincular o rascunho](03-vinculo.png)
- [Registrar decisão](04-decisao-2.png)
- [Decisão e vínculo registrados](05-proposta-aprovada.png)
- [OS reaproveitada](06-os-reaproveitada.png)
- [Confirmação de liberação](07-confirmacao-liberacao.png)
- [OS liberada](08-os-liberada.png)
- [OS criada automaticamente](10-os-gerada.png)
- [Mudança somente de preço](12-aceite-preco.png) e [OS na mesma revisão](13-os-mesma-revisao.png)
- [Mudança de quantidade](14-aceite-quantidade.png) e [comparação das revisões](16-comparacao.png)
- [Aceite pendente de aplicação](19-aceite-pendente.png) e [confirmação da aplicação](20-aplicar-planejamento.png)
- [Comparação final após aplicação](22-comparacao-final.png)
- [Consulta móvel da OS](17-mobile-os.png) e [consulta móvel da proposta](25-proposta-mobile-final.png)
- [Recebimento preservado](23-recebimento-preservado.png) e [listagem de propostas](24-listagem.png)

## Implementação

- Migration incremental `2026_12_19_000043_enable_proposal_decisions_and_work_orders.php` aplicada localmente em MySQL. Decisões, aceites e aplicações são registros históricos com FKs compostas. A unicidade por proposta impede que dois aceites gerem duas OS. O vínculo do item planejado conserva sua origem comercial.
- `RecordProposalDecision` valida a revisão vigente, hash do conteúdo, arquivo formalizado e evidência ou referência. Um reenvio idêntico retorna o registro existente. Recusa preserva a decisão e o documento. O PDF e o snapshot conservam seus hashes. Aceite e registro dentro da validade são exigidos nesta homologação (PV-10).
- `LinkProposalDraft` e `CreateWorkOrderFromProposal` integram o atendimento existente à proposta. `ApplyCommercialAcceptance` reaproveita o planejamento e o fluxo de revisão da OS. O primeiro aceite registra a origem, os seguintes preservam a identidade da OS. A mudança exclusivamente de preço vincula uma nova decisão comercial à revisão operacional existente. Mudança de planejamento com revisão em elaboração exige aplicação explícita; ausência de permissão de revisão mantém a pendência disponível ao responsável.
- `CommercialReleaseGuard` verifica a política da empresa, a aplicação do aceite e a conformidade entre escopo e itens. A liberação e a numeração permanecem sob as ações operacionais já existentes. A análise crítica comercial segue externa. A solicitação opcional é registrada no rascunho operacional. Preços e arquivos comerciais exigem permissão comercial.
- Arquivos privados de evidência da decisão usam a finalidade `proposal_decision_evidence`. A autorização de liberação referencia o aceite exato. O histórico comercial mostra a decisão de cada revisão e acesso ao PDF original.

## Validação

- PHP 8.5.1, Composer validate e check-platform-reqs --lock aprovados.
- Regressão completa com PDF e Redis: 245 testes, 3065 asserções, aprovada. Após acrescentar as asserções explícitas de isolamento da decisão e da aplicação do aceite, os testes comerciais finais passaram com 12 testes e 202 asserções.
- Pint, build Vite e git diff --check aprovados.
- Chrome/Herd: vínculo explícito, aceite manual, reutilização da OS com custódia, liberação, criação automática, sucessivas decisões comerciais, aplicação a uma revisão operacional existente, consulta do comparativo e responsividade sem rolagem horizontal. Os PDFs das revisões 00 e 01 foram comparados com os hashes das evidências DEV-030; o banco confirmou os quatro vínculos de aceite, a quantidade vigente e a quantidade em elaboração.

G06 e PV-10 continuam aplicáveis à habilitação oficial. O aceite após vencimento, mesmo quando a decisão externa ocorreu dentro da validade, permanece pendente de definição da política comercial. A demonstração está restrita à empresa fictícia e à base local.
