# Atendimento centralizado · DEV-ATD

[Índice de evidências](../README.md) · [Estado atual](../../planejamento/estado-atual.md#atendimento-centralizado) · [Roteiro de homologação](../../planejamento/homologacao.md)

| Procurando por | Seções do relatório |
|---|---|
| Ficha | [Etapas da lista](#etapas-e-pendências-na-lista) · [Fluxo](#fluxo-compacto) · [Resumo](#resumo-do-atendimento) · [Cliente](#contatos-e-unidades-na-aba-cliente) |
| Proposta | [Conferência](#conferência-do-rascunho) · [Envio e resposta](#envio-e-resposta-da-proposta) · [Revisão](#revisão-na-confirmação) · [Aceite pendente](#revisão-antes-do-aceite) · [Cancelamento](#cancelamento-da-proposta) |
| OS e custódia | [Planejamento](#planejamento-e-análise-crítica-da-os) · [Folha](#folha-da-ordem-de-serviço-no-atendimento) · [Impressão e número](#impressão-da-os-e-numeração-centralizada) · [Recibos](recibos-de-entrega.md) |

[PRD aprovado](../../modulos/atendimento/SEND-PRD-Atendimento-Centralizado-v1.0.md) · base 276db8f, 21/12/2026. O inventário encontrou a reorganização local da documentação e alterações em Perfis, mantidas separadas.

**Guia de leitura de 23/12/2026.** As verificações abaixo foram feitas em etapas. O inventário inicial descreve o ponto de partida. Para o comportamento mais recente, veja [status por etapa](#status-por-etapa), [início da proposta](#iniciar-proposta), [preços e folha v3](../Precos-por-classificacao/README.md) e [revisão visual por perfil](../UX-por-perfil/README.md). A previsão na proposta em rascunho passou a ser editável por linha.

## Revisão na confirmação

**27/12/2026 · ATD-08, CA-ATD-07/08/11, RN-PRO-005/006, RN-COM-01 e RN-OS-007.** A equipe confere a mudança e informa o motivo antes de **Salvar e criar revisão**. O [editor](../../../app/Filament/Resources/ProposalResource/Pages/EditCaseProposal.php) envia a confirmação de impacto e o [salvamento](../../../app/Actions/ServiceCases/EditCase.php) verifica a versão e cria o rascunho com os dados alterados na mesma transação. O teste no Chrome mudou o preço unitário de R$ 165,50 para R$ 200,00 e depois para R$ 201,00. A emissão anterior manteve o preço original. As duas edições ficaram na revisão 01. Os valores e o cliente são fictícios.

| Etapa | Desktop | Tablet | Celular |
| --- | --- | --- | --- |
| Valor anterior, novo valor e motivo | [1366 px](revisao-na-confirmacao/itens-preco-revisao-1366.png) | [820 px](revisao-na-confirmacao/itens-preco-revisao-820.png) | [390 px](revisao-na-confirmacao/itens-preco-revisao-390.png) |
| Visualizar em rascunho | [1366 px](revisao-na-confirmacao/proposta-revisao-preco-1366.png) | [820 px](revisao-na-confirmacao/proposta-revisao-preco-820.png) | [390 px](revisao-na-confirmacao/proposta-revisao-preco-390.png) |
| Comparação aberta pelo teclado | [1366 px](revisao-na-confirmacao/alteracoes-proposta-1366.png) | [820 px](revisao-na-confirmacao/alteracoes-proposta-820.png) | [390 px](revisao-na-confirmacao/alteracoes-proposta-390.png) |

Na [aba Serviços após a confirmação](revisao-na-confirmacao/itens-apos-revisao-1366.png), o selo e a barra de avanço já mostram **Proposta em rascunho** e **Gerar proposta**. A comparação permanece recolhida e a ficha preserva alertas operacionais aplicáveis. No celular e no tablet, Escape preservou o preço digitado. A emissão continua explícita.

**Propostas comerciais** mantém `proposals.manage` para edição e revisão, `proposals.share` para envio e `proposals.record_decision` para resposta. A [elegibilidade do envio](../../../app/Actions/Proposals/ShareProposal.php) bloqueia a revisão anterior antes da primeira OS também na fila e na cópia de link. O link já distribuído continua com as regras de RF-COM-06. Pendências anteriores em `commercial_changes` usam a ação de preparação com motivo e preservam os mesmos bloqueios. A OS liberada continua disponível. Não houve migração nem alteração de permissões.

**Validação local.** PHP 8.5.1, MySQL de teste e Chrome. Foram aprovados 72 testes distintos em execuções sobrepostas. O teste inicial identificou um objeto da ficha com o preço anterior em memória. A correção atualiza a relação com o rascunho salvo. O teste de integração também passou a esperar o botão **Salvar rascunho**. A última execução dos 21 cenários de integração e domínio passou com 743 asserções. As duas verificações com captura passaram com 62 asserções. Pint em 12 arquivos PHP, compilação do frontend, sintaxe do roteiro de navegador e verificação do diff passaram. A homologação da SEND permanece aberta.

```sh
vendor/bin/phpunit tests/Feature/Proposals/ProposalIssuanceTest.php tests/Feature/Proposals/ProposalSharingTest.php tests/Feature/Proposals/ProposalCancellationTest.php
vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php tests/Feature/Proposals/ProposalIssuanceTest.php --filter 'case_commercial_revision|case_shared_number_and_independent_revisions|case_response_|case_order_revision_badge|case_flow_tracks|case_advance_uses|case_legacy_pending|case_changes_confirm|case_contact_block_shows|pricing_new_line_keeps|pricing_classification_alone|case_revision_confirmation_keeps|contact_drawer_requires|case_proposal_form_completes|case_identified_gauge_keeps'
CASE_REVISION_SCREENSHOTS=1 CASE_CAPTURE_DIR="$(mktemp -d)" vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php --filter 'case_revision_confirmation_keeps|case_price_revision_in_the_browser'
```

## Revisão antes do aceite

**27/12/2026 · RF-05, RN-PRO-006, RN-OS-002/007 e CA-ATD-11/12.** A ficha indica **Proposta em rascunho** assim que a equipe prepara a revisão 01. Antes da primeira OS, a revisão 00 emitida ainda pode receber recusa. O [registro da decisão](../../../app/Actions/Proposals/RecordProposalDecision.php) revalida o bloqueio sob trava da proposta, inclusive com comprovante ou formulário aberto antes da criação do rascunho. A [geração da OS](../../../app/Actions/Proposals/CreateWorkOrderFromProposal.php) verifica a mesma regra. Emitir e aprovar a 01 cria uma única OS. A ficha distingue a revisão liberada da OS e a nova em rascunho. A folha e a execução continuam usando a liberada.

As permissões permanecem em **Propostas comerciais** (`proposals.manage` e `proposals.record_decision`) e **Ordens de serviço** (`work_orders.revise` para revisar). O perfil exclusivo de execução consulta a versão liberada. Nenhuma migração ou permissão nova.

| Cenário fictício | Desktop | Tablet | Celular |
| --- | --- | --- | --- |
| Resposta à proposta com revisão em rascunho | [1366 px](revisao-antes-do-aceite/resposta-revisao-1366.png) | [820 px](revisao-antes-do-aceite/resposta-revisao-820.png) | [390 px](revisao-antes-do-aceite/resposta-revisao-390.png) |
| OS liberada com revisão em rascunho | [1366 px](revisao-antes-do-aceite/os-revisao-1366.png) | [820 px](revisao-antes-do-aceite/os-revisao-820.png) | [390 px](revisao-antes-do-aceite/os-revisao-390.png) |

**Verificação local com PHP 8.5.1, MySQL e Chrome.** 49 testes distintos aprovados. A execução com capturas repetiu quatro dos testes comerciais e conferiu navegação por teclado, recusa, descarte, largura da tela e revisão da folha. Pint nos dez arquivos PHP, `node --check tests/Browser/service-cases.cjs`, `npm run build` e `git diff --check` passaram. A homologação com o cliente permanece aberta.

```sh
vendor/bin/phpunit tests/Feature/Proposals/ProposalIssuanceTest.php tests/Feature/Proposals/ProposalCancellationTest.php
vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php --filter 'case_response_|case_order_revision_badge|case_order_sheet|case_flow_tracks|case_advance_uses|case_proposal_cancellation|commercial_acceptance|approval.*revision|test_policy_receipt_before_approval|case_shared_number_and_independent_revisions|case_revision_confirmation|proposal_revisions_separate|case_flow_respects|approval_cannot_be_disabled'
vendor/bin/phpunit tests/Feature/Executions/ExecutionItemTest.php --filter 'test_revision_permission_and_interface|test_revised_order_preserves_occurrences|test_revision_comparison_quantities|test_reconciliation_preserves_independent_revision|test_execution_is_recorded_from_order_interface'
CASE_RESPONSE_SCREENSHOTS=1 ORDER_SHEET_SCREENSHOTS=1 CASE_CAPTURE_DIR="$(mktemp -d)" vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php --filter 'case_response_uses_the_issued_pdf|case_response_accepts_only_refusal|case_order_revision_badge|case_response_legacy_action'
```

## Cancelamento da proposta

**27/12/2026 · RF-05, RN-PRO-005 a 010, RN-OS-002, CA-ATD-05 e 11.** Na ficha, uma nova revisão da proposta recusada muda imediatamente o selo para **Proposta em rascunho**. A revisão anterior continua com sua decisão e o PDF original. A emissão da nova revisão volta a **Aguardando aprovação**. A ação em **Proposta → Visualizar → Mais opções da proposta → Cancelar proposta** encerra a negociação inteira com justificativa. A lista oferece o filtro **Cancelada**. As pendências comerciais deixam a fila. O histórico permanece consultável e a devolução continua disponível quando há custódia.

A [política](../../../app/Policies/ProposalPolicy.php) reutiliza `proposals.manage` em **Propostas comerciais**. O [cancelamento](../../../app/Actions/Proposals/CancelProposal.php) exige ausência de aceite em todas as revisões, registra responsável, hora e motivo e revoga links e envios pendentes. A [confirmação](../../../app/Filament/Support/CancelProposalAction.php) também atende a navegação anterior. A [migração incremental](../../../database/migrations/2026_12_27_000003_add_proposal_cancellation.php) foi aplicada em `send_test` pelo teste de integração e em `send_dev` pelo comando `php artisan migrate --path=database/migrations/2026_12_27_000003_add_proposal_cancellation.php --no-interaction`.

| Cenário fictício | Desktop | Tablet | Celular |
| --- | --- | --- | --- |
| Nova revisão e confirmação | [1366 px](cancelamento-proposta/proposta-cancelar-1366.png) | [820 px](cancelamento-proposta/proposta-cancelar-820.png) | [390 px](cancelamento-proposta/proposta-cancelar-390.png) |
| Dados do cancelamento e rascunho arquivado | [1366 px](cancelamento-proposta/proposta-cancelada-1366.png) | [820 px](cancelamento-proposta/proposta-cancelada-820.png) | [390 px](cancelamento-proposta/proposta-cancelada-390.png) |

**Verificação local.** PHP 8.5.1, MySQL 8.4 e Chrome. Foram 101 testes distintos aprovados em execuções sobrepostas. As provas usam dados fictícios, arquivos isolados e transporte simulado.

- [CommercialIntegrationTest](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) com `--filter 'proposal_cancellation|case_list_shows_the_visible|case_flow_|case_response_|case_advance_uses|case_sidebar_|case_proposal_|case_start_proposal|receipt_policy_refusal|case_direct_proposal_receipt|test_policy_receipt_before_approval|test_case_.*cancel'` passou com 39 testes e 1.306 asserções antes da inclusão do último cenário de consulta após cancelamento.
- [ProposalCancellationTest](../../../tests/Feature/Proposals/ProposalCancellationTest.php), ProposalDraftTest, ProposalIssuanceTest e ProposalSharingTest passaram com 60 testes e 1.142 asserções. A cobertura inclui acesso total e restrito, isolamento por empresa, recusa preservada, revogação de links e entregas pendentes, PDF emitido, bloqueio de escrita e devoluções.
- A verificação final de cancelamento, emissão, fluxo e prévia incluiu o cenário adicional de consulta do histórico, sem decisão, envio nem vencimento posterior ao cancelamento. Foram 25 testes e 649 asserções com o filtro `ProposalCancellationTest|ProposalIssuanceTest|proposal_cancellation|case_flow_tracks|case_proposal_sheet_shows_saved`.
- O [navegador](../../../tests/Browser/service-cases.cjs) verificou teclado, foco, erros de justificativa, Escape, dimensões e estado de consulta. O teste Livewire confirmou a gravação, a volta à ficha e a retirada das ações. A execução com `PROPOSAL_SHEET_SCREENSHOTS=1` para `test_case_proposal_cancellation` passou com 2 testes e 83 asserções antes da inclusão do cenário adicional.
- Passaram `vendor/bin/phpunit tests/Unit/PermissionGroupsTest.php`, `vendor/bin/pint --test` nos arquivos PHP da alteração, `node --check tests/Browser/service-cases.cjs`, `npm run build`, `composer validate`, `composer check-platform-reqs --lock` e `git diff --check`.

A [análise do fluxo após aceite](../../planejamento/pendencias.md#decisões-prioritárias) e a homologação com a SEND continuam pendentes.

## Envio e resposta da proposta

**27/12/2026 · RN-COM-02, RN-PRO-006, RN-OS-002, CA-ATD-11/12 e UX-16.** As abas **Enviar** e **Resposta** mostram a mesma revisão emitida, com validade, valor total e acesso ao PDF. O título não presume que o documento foi enviado. As permissões de **Propostas comerciais** permanecem separadas para enviar (`proposals.share`), consultar o histórico (`proposals.delivery_history`) e registrar a decisão (`proposals.record_decision`).

- [Envio em 1440 px](envio-resposta/enviar-1440.png) · [Canais e histórico em 390 px](envio-resposta/enviar-390.png) · [Destinatários](envio-resposta/destinatarios-390.png). É possível selecionar um ou ambos os canais disponíveis. No celular, a barra de ações só fica fixa após a seleção.
- [Resposta em 1366 px](envio-resposta/resposta-1366.png) · [Decisão em 390 px](envio-resposta/resposta-390.png) · [Meio de comunicação e comprovante](envio-resposta/evidencia-390.png). A escolha muda o texto da ação. A primeira aprovação válida cria a OS em **Aguardando abertura**.

**Verificação local em PHP 8.5.1, MySQL e Chrome.** Passaram 15 testes com 301 asserções na seleção de `CommercialIntegrationTest`, `ProposalSharingTest` e `PermissionGroupsTest`, incluindo restrições por perfil e empresa, validade e revisão vigente. Os roteiros de [envio](../../../tests/Browser/proposal-sharing.cjs) e [resposta](../../../tests/Browser/service-cases.cjs) usaram dados fictícios e canais simulados. Foram verificados seleção por teclado, conferência, filtros, detalhes do envio e proteção contra descarte. O build do Vite e o Pint nos arquivos PHP alterados passaram. Homologação pela SEND pendente.

## Conferência do rascunho

**27/12/2026 · RF-05, RN-PRO-001/003/004/005 e UX-16.** Em **Proposta → Informações**, o cartão inicial agrupa as datas, o responsável pela análise e os prazos. O [resumo](../../../resources/views/filament/service-cases/proposal-items.blade.php) usa os cálculos de Serviços para todos os itens e exibe até três linhas. A [barra inferior](../../../resources/views/filament/service-cases/proposal-readiness.blade.php) reúne as pendências, a gravação e a passagem para Visualizar. A emissão permanece separada. A [política da proposta](../../../app/Policies/ProposalPolicy.php) mantém `proposals.manage` na categoria **Propostas comerciais**. A consulta sem gestão continua em Visualizar.

Capturas locais com dados fictícios em Chrome · [Rascunho em 1366 px](conferencia-rascunho/proposta-observacoes-inicio-1366.png) · [Resumo em 820 px](conferencia-rascunho/servicos-proposta-820.png) · [Serviços em 390 px](conferencia-rascunho/servicos-proposta-390.png) · [Pendências](conferencia-rascunho/proposta-informacoes-inicio-390.png) · [Notas internas e texto do PDF](conferencia-rascunho/proposta-observacoes-390.png).

**Verificação local em PHP 8.5.1 e MySQL 8.4.** Passaram 27 testes com 644 asserções em `CommercialIntegrationTest` (edição, acesso, revisão e emissão), `ProposalDraftTest`, `PermissionGroupsTest` e no descarte com navegação lenta de `FeedbackTest`. O [roteiro do navegador](../../../tests/Browser/service-cases.cjs) verificou atalhos, restauração dos padrões, foco, Escape e descarte em 1366, 820 e 390 px. O cenário de troca do seletor de equipamento passou nas três larguras depois de corrigir a expectativa de teste sobre a manutenção do serviço compatível e da classificação. O retorno à proposta após salvar um item foi exercitado em 1366 px. Também passaram o build do Vite, o Pint nos arquivos PHP alterados e a verificação de sintaxe do roteiro. Homologação pela SEND pendente.

## Nomes das modalidades

**27/12/2026 · RN-PRO-005, RN-OS-005 e RN-EXE-005.** A ficha, o guia de recebimento e a mensagem de validação da execução usam **Externo** para `field` e **Laboratório** para `laboratory`. A opção combinada continua como **Externo e laboratório**. As regras de planejamento, recebimento e execução permanecem iguais.

O [teste de integração comercial](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) confere a prévia e a emissão da proposta e o PDF da OS v4 com serviços nas duas modalidades. A verificação inclui os nomes das instalações e os códigos internos. Novas propostas guardam os rótulos em `mode_labels`. O teste também verifica que a apresentação de propostas anteriores sem essa chave e o modelo da OS v3 preservam **Campo**. Nenhum documento emitido foi alterado.

O [teste de execução](../../../tests/Feature/Executions/ServiceExecutionTest.php) cobre a mensagem para combinações inválidas de modalidade e instalação. Mantidas as permissões de Propostas comerciais (`proposals.manage`), Ordens de serviço (`work_orders.release`) e Recebimento e execução (`executions.record`).

Validação local em PHP 8.5.1 e MySQL 8.4 (`send_test`), com Chrome e extração de texto dos PDFs por `pdftotext`. Passaram 46 testes com 754 verificações na seleção de modalidades, execução, propostas, OS e grupos de permissões. Pint nos arquivos PHP alterados, `npm run build` e `git diff --check` passaram. A conferência com a SEND continua [pendente](../../planejamento/homologacao.md).

## Observações do atendimento e da proposta

**27/12/2026 · RF-05, RN-PRO-001/005, RN-ACL-001, CA-ATD-03/17 e UX-16.** Na [conversão](../../../app/Actions/CustomerRequests/ConvertCustomerRequest.php), a observação interna fica na solicitação e a nota comercial inicia vazia. O [editor](../../../app/Filament/Resources/ProposalResource.php) mostra a nota interna em leitura quando autorizada. A observação do item continua a compor as instruções técnicas.

**Permissões mantidas.** Em **Solicitações**, consultar a origem exige `customer_requests.view`, editar o rascunho exige também `customer_requests.manage` e converter exige `customer_requests.convert` e autorização para elaborar propostas. Em **Propostas comerciais**, `proposals.manage` permite elaborar, revisar e emitir. Esse acesso sozinho não exibe a nota interna no editor.

**Verificação local com dados fictícios.** O [teste da ficha](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) reproduz uma cópia anterior, consulta a nota com o perfil autorizado, grava um texto comercial distinto e confere a folha, o acesso do proprietário e o modo restrito. O [teste de emissão](../../../tests/Feature/Proposals/ProposalIssuanceTest.php) confere o snapshot, a prévia e o PDF com `pdftotext`, com e sem observação comercial, e a revisão seguinte. O [cenário de navegador](../../../tests/Browser/service-cases.cjs) usa `CASE_NOTES_SCREENSHOTS=1` e `CASE_CAPTURE_DIR=docs/evidencias/DEV-ATD/observacoes`. Confere a edição por teclado, Escape, continuação, descarte com navegação lenta e saída sem alterações.

[Desktop, 1366 px](observacoes/proposta-observacoes-1366.png) · [Tablet, 820 px](observacoes/proposta-observacoes-820.png) · [Celular, 390 px](observacoes/proposta-observacoes-390.png)

**Resultados locais de 27/12/2026.** PHP 8.5.1, MySQL 8.4 em `send_test` e Chrome local. Passaram 105 testes com 2.285 asserções na seleção de `PermissionGroupsTest`, `ProposalDraftTest`, `CommercialIntegrationTest`, `ProposalIssuanceTest`, `CustomerRequestTest` e `SaveAndGenerateProposalTest` com `php -d memory_limit=1536M vendor/bin/phpunit`. A seleção inclui a recuperação de falha na leitura da origem. A repetição dos três cenários de observações, após ampliar as verificações de erro de campo e de acesso na revisão, passou com 60 asserções. Passaram também `composer validate`, `composer check-platform-reqs --lock`, `vendor/bin/pint --test` nos arquivos PHP da alteração, `node --check tests/Browser/service-cases.cjs`, `npm run build` e `git diff --check`.

**Limites.** A comparação ignora espaços externos e diferenças de quebra de linha. Conferir textos parcialmente modificados antes de emitir. Uma correção em proposta emitida exige nova revisão. A homologação com a SEND continua pendente.

## Fluxo compacto

**27/12/2026 · ATD-03, RN-ACL-001, CA-ATD-12/17.** Na [aba Fluxo](../../../resources/views/filament/service-cases/flow.blade.php), o cartão da etapa atual indica a ação disponível. Progresso e pendências aparecem antes da sequência de etapas, com atalhos para as áreas autorizadas. A [seleção do resumo](../../../app/Services/ServiceCases/CaseFlow.php) mantém a etapa atual entre até três cartões consecutivos. Para fluxos maiores, **Ver todas as etapas** exibe a sequência completa permitida e **Recolher etapas** restaura o resumo. Ambas as ações devolvem o foco à lista.

| Cenário | Capturas locais com dados fictícios |
|---|---|
| Comercial | [Aguardando proposta](fluxo-compacto/fluxo-proposta-1366.png) · [Aprovação no celular](fluxo-compacto/fluxo-aprovacao-390.png) |
| Execução no desktop | [Resumo](fluxo-compacto/fluxo-execucao-1366.png) · [Todas as etapas](fluxo-compacto/fluxo-execucao-expandido-1366.png) |
| Execução em telas menores | [Tablet](fluxo-compacto/fluxo-execucao-820.png) · [Celular](fluxo-compacto/fluxo-execucao-390.png) · [Tema escuro](fluxo-compacto/escuro-390.png) |

A seleção de [testes de integração](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) passou no MySQL de testes com 14 testes e 709 asserções. No [Chrome local](../../../tests/Browser/service-cases.cjs), as verificações em 1366, 820 e 390 px cobriram navegação por teclado, foco, numeração, expansão e retorno ao resumo. O cenário de execução também passou no tema escuro. Os testes preservam as restrições do perfil e os destinos das ações. A homologação com a equipe da SEND continua pendente.

## Etapas e pendências na lista

**27/12/2026 · ATD-01, RN-ACL-001, CA-ATD-12/17/18.** A [lista de Atendimentos](../../../app/Filament/Resources/ServiceCaseResource.php) identifica a etapa com o selo do documento mais avançado que o perfil pode consultar. A pendência combina texto com relógio para esperas e prancheta em âmbar para tarefas. A quantidade fica à direita e o horário abaixo da data na coluna Atualização. **Filtros** indica o total apenas quando há filtros ativos. **Abrir** e a linha mantêm o destino da ficha.

| Largura | Capturas com dados fictícios | Disposição |
|---|---|---|
| Computador | [1366](lista-etapas/lista-etapas-1366.png) · [1280](lista-etapas/lista-etapas-1280.png) · [Escuro](lista-etapas/escuro-1366.png) | Colunas separadas para etapa, pendência, responsável e atualização. |
| Intermediária | [1024](lista-etapas/lista-etapas-1024.png) · [820](lista-etapas/lista-etapas-820.png) | Pendência e responsável abaixo do cliente. Em 1024 px a atualização continua em coluna ordenável. |
| Celular | [390](lista-etapas/lista-etapas-390.png) · [360](lista-etapas/lista-etapas-360.png) · [Escuro](lista-etapas/escuro-390.png) | Número separado da etapa, botão de filtro com ícone e ação Abrir junto ao nome do cliente. |

**Permissões.** A consulta, a busca e os filtros continuam sujeitos ao [acesso aos documentos](../../../app/Services/ServiceCases/CaseAccess.php), conforme o perfil ativo nas áreas de Solicitações, Propostas comerciais e Ordens de serviço. A ação [Novo atendimento](../../../app/Filament/Support/StartServiceCase.php) preserva a autorização e a configuração exigidas para iniciar uma solicitação ou proposta. Sem novas permissões ou mudanças de banco.

**Validação local.** No PHP 8.5.1 com MySQL de testes, passaram 11 testes selecionados de integração comercial e configuração inicial com 388 asserções. O teste de retorno à lista passou separadamente com 230 asserções. O novo [cenário de cinco atendimentos](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) verifica etapas, tarefas, perfil restrito, ordenação por número, pesquisa combinada com filtro e contagem ao aplicar e remover o filtro.

O [roteiro do Chrome](../../../tests/Browser/service-cases.cjs) executou `lista-etapas` nos temas claro e escuro com `CASE_LIST_SCREENSHOTS=1` e diretórios de captura separados. Nas seis larguras, verificou um selo visível por linha, destino de Abrir, largura da tabela, ausência do contador zero e abertura e fechamento dos filtros com Enter e Escape. Passaram também o build Vite, Pint nos dois arquivos PHP alterados e a verificação de sintaxe do roteiro. A [homologação com a SEND](../../planejamento/homologacao.md) permanece pendente.

## Destinos das telas anteriores

**23/12/2026 · ATD-03, ATD-04, ATD-10 e ATD-11.** A revisão cruzou as rotas do painel, os recursos Filament, os componentes Livewire e as referências Blade. A raiz já redireciona a `/app`, por isso foi removida a página inicial padrão `welcome.blade.php`. Dos 155 templates restantes, 110 têm referência literal em PHP fora de `resources/views` e os demais são alcançados seguindo as referências entre templates. As 36 classes de páginas encontradas em `app/Filament/Resources/**/Pages` têm referência nos recursos. Essa análise estática indica uso potencial. A disponibilidade em cada empresa também depende das permissões, do vínculo e da etapa.

| Área | Resultado da revisão |
| --- | --- |
| Listas e abertura | [Listas anteriores](../../../app/Filament/Support/AuthorizedListRecords.php) encaminham à lista de atendimentos quando a navegação está ativa. [Novo atendimento](../../../app/Filament/Resources/ServiceCaseResource/Pages/ListServiceCases.php) ainda utiliza a criação de solicitação ou de proposta conforme o acesso. |
| Solicitação | [Documentos](../../../resources/views/filament/service-cases/documents.blade.php) oferece o pedido registrado, inclusive depois de iniciar a proposta. A [consulta compartilhada](../../../resources/views/filament/customer-requests/details.blade.php) reúne o cabeçalho e o antigo parcial de itens, com os campos técnicos, faixa, pontos de calibração e âncoras por item. Os anexos usam o mesmo componente e a mesma rota privada. Consulta em rascunho e edição geral voltam ao resumo. |
| Proposta | O rascunho abre **Visualizar**. A prévia PDF fica em **Documentos → Em preparação** quando disponível. A edição geral abre **Informações**. Permanecem os editores de itens e solicitante. [Revisões emitidas](../../../app/Filament/Resources/ProposalResource/Pages/ViewProposal.php) mantêm seleção por revisão, arquivo original, histórico e ações autorizadas dentro da navegação da ficha. |
| OS | [Execução](../../../resources/views/filament/work-orders/view.blade.php) aponta para o resumo e o planejamento da ficha. As contagens e quantidades planejadas continuam disponíveis em seções recolhíveis. As abas anteriores de resumo e planejamento permanecem no fluxo sem ficha. Comparativo, revisões, encerramento e histórico conservam seus destinos. |
| Custódia e certificados | A ficha já utiliza a tabela de custódia da área de recebimentos e devoluções. A lista independente continua no fluxo anterior. Certificados por execução e a central global atendem consultas diferentes. Os modelos versionados de PDF continuam necessários. |

**Acesso.** A consulta exige o atendimento autorizado e `customer_requests.view` para a solicitação, com os valores reservados a quem pode elaborar propostas. As ações continuam protegidas pelas políticas de solicitação, proposta e OS. Nenhuma permissão ou categoria nova, migração ou alteração de documentos emitidos.

**Chrome com dados fictícios.** O [roteiro](../../../tests/Browser/service-cases.cjs) verifica os destinos de retorno e a largura da página. Para reproduzir, usar `CASE_NAVIGATION_SCREENSHOTS=1` com `CASE_CAPTURE_DIR` apontando para um diretório de teste e o filtro `test_case_(attachments_obey|order_sheet_waits)` no [teste de integração](../../../tests/Feature/Proposals/CommercialIntegrationTest.php).

| Consulta | Desktop | Tablet | Celular |
| --- | --- | --- | --- |
| Solicitação do cliente | [1366](navegacao/solicitacao-1366.png) | [820](navegacao/solicitacao-820.png) | [390](navegacao/solicitacao-390.png) |
| Execuções da OS | [1366](navegacao/execucoes-1366.png) | [820](navegacao/execucoes-820.png) | [390](navegacao/execucoes-390.png) |

**Verificação local em PHP 8.5.1 e MySQL de testes.** A rodada de `vendor/bin/phpunit` com filtros de navegação, permissões, anexos, custódia, proposta, OS e compatibilidade passou com 27 testes e 1.131 asserções. A rodada complementar com `test_case_(changes_confirm_header|order_sheet_waits|response_uses_the_issued)` passou com 3 testes e 156 asserções, dois deles repetidos com verificações adicionais. Foram conferidos o editor após emissão, o acesso ao PDF da OS e a seleção de uma revisão emitida quando existe outro rascunho. Passaram também `composer validate`, `composer check-platform-reqs --lock`, `vendor/bin/pint --test` nos arquivos PHP da alteração, `node --check tests/Browser/service-cases.cjs`, `npm run build` e `git diff --check` nos arquivos afetados. A homologação com usuários da SEND permanece pendente.

## Detalhes do item

**24/12/2026 · RF-06, RN-OS-003/004/007, RN-LOC-001, CA-ATD-17/19 e UX-16.** **Ver detalhes** abre a consulta da linha em um modal do Filament no resumo de Informações da OS e na lista de Equipamentos e serviços. A consulta reúne os dados de identificação, serviço e instruções que estiverem preenchidos. Em propostas e ordens, faixa e pontos oriundos da solicitação podem constar no texto das instruções técnicas. A OS apresenta a revisão exibida. [Componente do modal](../../../resources/views/filament/service-cases/item-details-dialog.blade.php)

Para consultar a OS, valem os perfis autorizados pela política de Ordens de serviço, incluindo `work_orders.manage` para planejamento e `executions.record` para a consulta operacional da revisão liberada. Na lista, a ficha respeita a etapa e a permissão de acesso à solicitação, à proposta ou à OS. O modal recebe apenas campos de consulta da linha. **Editar** segue as autorizações da fonte. [Política da OS](../../../app/Policies/WorkOrderPolicy.php)

| Consulta | Desktop | Tablet | Celular |
| --- | --- | --- | --- |
| Resumo da OS | [1366](detalhes-item/os-locais-detalhes-1366.png) | [820](detalhes-item/os-locais-detalhes-820.png) | [390](detalhes-item/os-locais-detalhes-390.png) |
| Lista de Equipamentos e serviços | [1366](detalhes-item/os-locais-itens-detalhes-1366.png) | [820](detalhes-item/os-locais-itens-detalhes-820.png) | [390](detalhes-item/os-locais-itens-detalhes-390.png) |

O teste de navegador abre o segundo item pelo teclado, confere série, TAG, unidade e instrução, fecha com Escape e verifica o retorno do foco. Ao abrir o terceiro item, confere que o modal passou a mostrar o serviço em laboratório. A consulta no formulário externo preserva a observação ainda em edição. O teste de integração confere o acesso do técnico à revisão liberada. [Teste de navegador](../../../tests/Browser/service-cases.cjs) · [Integração](../../../tests/Feature/Proposals/CommercialIntegrationTest.php)

**Resultados locais.** PHP 8.5.1 e MySQL 8.4 de testes. A regressão de Atendimento, proposta e OS passou com 18 testes e 807 asserções, incluindo autorização e isolamento entre empresas. No Chrome, passaram a consulta por item nas duas telas em 1366, 820 e 390 px, a rolagem até as instruções no celular e a consulta com observações ainda em edição na OS. O cenário da solicitação passou com 76 asserções, com um serviço de teste elegível para reutilização em um item sem equipamento. A página preservou as ações de editar, salvar e descartar.

As capturas do modal usam `ORDER_SHEET_SCREENSHOTS=1` e o filtro `case_request_locations`. Passaram `npm run build`, `node --check tests/Browser/service-cases.cjs`, `vendor/bin/pint --test` nos arquivos PHP alterados e `git diff --check` nos caminhos da entrega. A homologação com a SEND segue pendente.

## Local previsto por item na OS

**23/12/2026 · RF-06, RN-LOC-001/002, RN-MOV-006, RN-PRO-005 e UX-16.** A aba [Informações](../../../resources/views/filament/service-cases/order-information.blade.php) concentra planejamento operacional, equipamentos e serviços e observações. O [editor](../../../app/Filament/Resources/WorkOrderResource/Pages/EditWorkOrder.php) recupera do servidor a modalidade e o local de cada linha, inclusive os padrões herdados. Ignora tentativas de substituir esses dados pelo formulário da OS. A [lista completa](../../../resources/views/filament/service-cases/items-table.blade.php) mostra o local em cada linha na ficha com OS, respeitando o fluxo existente de alterações na proposta.

| Cenário | Desktop | Tablet | Celular |
| --- | --- | --- | --- |
| Informações da OS | [1366](os-locais/os-informacoes-1366.png) | [820](os-locais/os-informacoes-820.png) | [390](os-locais/os-informacoes-390.png) |
| Resumo com duas embarcações e laboratório | [1366](os-locais/os-locais-1366.png) | [820](os-locais/os-locais-820.png) | [390](os-locais/os-locais-390.png) |
| Equipamentos e serviços | [1366](os-locais/os-locais-itens-1366.png) | [820](os-locais/os-locais-itens-820.png) | [390](os-locais/os-locais-itens-390.png) |
| Folha liberada | [1366](os-locais/os-liberada-1366.png) · [1920](os-locais/os-liberada-1920.png) | [820](os-locais/os-liberada-820.png) | [390](os-locais/os-liberada-390.png) |

**Verificação.** O [teste de integração](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) usa um equipamento em três serviços, com unidade herdada, outra unidade escolhida na linha e laboratório. Confere o plano aprovado antes e depois de salvar, a liberação e a localização permanente do equipamento. O [teste de navegador](../../../tests/Browser/service-cases.cjs) confere as três seções, a ordem dos locais na lista e no resumo, a largura da página e a confirmação de descarte. Usar `ORDER_SHEET_SCREENSHOTS=1` e `CASE_CAPTURE_DIR=docs/evidencias/DEV-ATD/os-locais` com o filtro `case_request_locations|case_order_sheet_waits`. A homologação da SEND continua pendente.

**Permissões.** Consulta e alteração do planejamento continuam protegidas pelas políticas existentes, com `work_orders.manage` e `work_orders.assign` na categoria **Ordens de serviço**. A edição por item segue as autorizações da etapa. Este ajuste não cria tabelas, permissões ou perfis.

**Resultados locais.** PHP 8.5.1 e MySQL 8.4 de testes. A seleção do PHPUnit em `WorkOrderTest`, `PermissionGroupsTest` e `CommercialIntegrationTest` teve 38 sucessos e dois bloqueios concorrentes no MySQL. A repetição isolada de `legacy_direct_order_keeps` e `planned_locations_in_preview` passou com 73 asserções. Os 40 cenários passaram considerando as duas execuções. A consulta do técnico preservou o nome registrado mesmo após renomear uma instalação. Os dois cenários com Chrome passaram com 185 asserções após repetir a execução sem concorrência. Passaram `vendor/bin/pint --test` nos arquivos PHP alterados, `npm run build`, `node --check tests/Browser/service-cases.cjs` e `git diff --check` nos caminhos da entrega.

## Planejamento e análise crítica da OS

**23/12/2026 · RF-06, RN-PRO-005, RN-OS-002/005/006/007, CA-ATD-03/09/11/12/17 e UX-16.** Em [Informações](../../../resources/views/filament/service-cases/order-information.blade.php), o solicitante continua no Atendimento e o escopo e as responsabilidades ficam na proposta. O [editor](../../../app/Filament/Resources/WorkOrderResource/Pages/EditWorkOrder.php) restringe os campos aceitos no servidor e preserva os dados do plano ao salvar. O escopo continua editável na OS direta para permitir a liberação.

A [projeção operacional](../../../app/Services/WorkOrders/ProposalOperationalPlan.php) obtém o nome da análise crítica da revisão aceita e aplicada. A liberação grava esse nome na OS para a folha, a impressão e o [PDF v3](../../../resources/views/pdf/work-order-v3.blade.php). O modelo anterior e as revisões liberadas sem nome permanecem inalterados. A categoria **Ordens de serviço** mantém as permissões de planejamento (`work_orders.manage`), atribuição (`work_orders.assign`), liberação (`work_orders.release`) e revisão (`work_orders.revise`). Não houve alteração de perfis ou do banco.

| Cenário | Desktop | Tablet | Celular |
| --- | --- | --- | --- |
| Aguardando aceite | [1366](os-analise-critica/os-pendente-1366.png) | [820](os-analise-critica/os-pendente-820.png) | [390](os-analise-critica/os-pendente-390.png) |
| Informações | [1366](os-analise-critica/os-informacoes-1366.png) | [820](os-analise-critica/os-informacoes-820.png) | [390](os-analise-critica/os-informacoes-390.png) |
| Prévia com análise crítica | [1366](os-analise-critica/os-rascunho-1366.png) | [820](os-analise-critica/os-rascunho-820.png) | [390](os-analise-critica/os-rascunho-390.png) |
| Folha liberada | [1366](os-analise-critica/os-liberada-1366.png) · [1920](os-analise-critica/os-liberada-1920.png) | [820](os-analise-critica/os-liberada-820.png) | [390](os-analise-critica/os-liberada-390.png) |

**Verificação local.** PHP 8.5.1, MySQL de testes, Chrome e dados fictícios. O [teste de integração](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) verifica o envio indevido de campos, a proteção do histórico, a impressão e o texto extraído do PDF com `pdftotext`. O [teste de navegador](../../../tests/Browser/service-cases.cjs) verifica a ausência dos três campos, o nome na folha, a navegação e o descarte de alterações. As capturas usam `ORDER_SHEET_SCREENSHOTS=1` e `CASE_CAPTURE_DIR=docs/evidencias/DEV-ATD/os-analise-critica` com o filtro `case_order_sheet_waits`. A homologação da SEND continua pendente.

**Resultados.** A seleção do PHPUnit em `WorkOrderTest`, `PermissionGroupsTest` e `CommercialIntegrationTest` passou com 54 testes e 1.469 asserções, incluindo acesso restrito e isolamento entre empresas. O cenário repetido com Chrome passou com 123 asserções. Passaram também `vendor/bin/pint --test` nos arquivos PHP alterados, `node --check tests/Browser/service-cases.cjs`, `npm run build` e `git diff --check` nos caminhos da entrega.

## Ordem de serviço na ficha

**23/12/2026 · RF-06, RN-OS-002/005/006/007, CA-ATD-03/09/11/12/13/17 e UX-16.** A [área da OS](../../../resources/views/filament/service-cases/work-order.blade.php) separa o planejamento da folha. A mudança preserva a revisão aceita, as regras de autorização e a edição independente das linhas. A consulta antiga e o editor de planejamento encaminham para a ficha nas empresas conciliadas. O acesso por empresa e perfil é verificado no servidor.

| Cenário | Desktop | Tablet | Celular |
| --- | --- | --- | --- |
| Antes do aceite | [1366](os-na-ficha/os-pendente-1366.png) | [820](os-na-ficha/os-pendente-820.png) | [390](os-na-ficha/os-pendente-390.png) |
| Informações do rascunho | [1366](os-na-ficha/os-informacoes-1366.png) | [820](os-na-ficha/os-informacoes-820.png) | [390](os-na-ficha/os-informacoes-390.png) |
| Visualizar antes da liberação | [1366](os-na-ficha/os-rascunho-1366.png) | [820](os-na-ficha/os-rascunho-820.png) | [390](os-na-ficha/os-rascunho-390.png) |
| Via operacional | [1366](os-na-ficha/os-liberada-1366.png) · [1920](os-na-ficha/os-liberada-1920.png) | [820](os-na-ficha/os-liberada-820.png) | [390](os-na-ficha/os-liberada-390.png) |
| Paginação com 21 itens | [1366](os-na-ficha/os-longa-1366.png) | [820](os-na-ficha/os-longa-820.png) | [390](os-na-ficha/os-longa-390.png) |
| Confirmação de cancelamento | [1366](os-na-ficha/os-cancelar-1366.png) | [820](os-na-ficha/os-cancelar-820.png) | [390](os-na-ficha/os-cancelar-390.png) |

**Acesso.** A categoria **Ordens de serviço** mantém `work_orders.manage`, `work_orders.assign`, `work_orders.release`, `work_orders.revise` e `work_orders.cancel`. O [controle de acesso à OS](../../../app/Policies/WorkOrderPolicy.php) continua distinguindo consulta de rascunho, planejamento, atribuição, liberação e revisão. Nenhuma permissão, atribuição ou tabela nova.

**Verificação local.** PHP 8.5.1, MySQL 8.4 de testes, Chrome em modo headless e dados fictícios. O [teste de integração](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) cobre os destinos antigos, a edição, o conflito de versão, a aplicação do aceite, a liberação e a impressão com PDF pendente. O [teste de navegador](../../../tests/Browser/service-cases.cjs) verifica a seleção do submenu, ausência de rolagem horizontal da página, saída sem mudanças, Escape, continuação da edição e descarte com navegação lenta. As capturas usam a opção `ORDER_SHEET_SCREENSHOTS=1` com `CASE_CAPTURE_DIR=docs/evidencias/DEV-ATD/os-na-ficha`. A homologação funcional e gráfica da SEND continua pendente.

**Resultados.** A seleção de regressão do PHPUnit passou com 45 testes e 1.179 asserções em `WorkOrderTest`, `PermissionGroupsTest` e `CommercialIntegrationTest`. A execução de navegador com capturas passou com 3 testes e 167 asserções. A última verificação de desktop e dos perfis de liberação e navegação anterior passou com 3 testes e 140 asserções. As seleções se sobrepõem. O Pint dos arquivos PHP alterados e o build do Vite passaram. Os testes usaram o Chrome instalado no macOS por meio de `PUPPETEER_EXECUTABLE_PATH`.

## Resumo do atendimento

**23/12/2026 · ATD-02/03/04, CA-ATD-03/10/13/17, RN-CLI-001, RN-ACL-001, RN-PRO-005 e UX-16.** A ficha continua abrindo em Fluxo. Selecionar **Atendimento** no [menu lateral](../../../app/Filament/Support/CaseNavigation.php) abre o [Resumo](../../../resources/views/filament/service-cases/summary.blade.php). O submenu mostra [Cliente](#cadastro-do-cliente-na-ficha) para quem tem a permissão de cadastro. Os links existentes com `aba=atendimento` e `aba=cliente` permanecem válidos.

| Para fazer isso | Caminho na ficha |
| --- | --- |
| Consultar a etapa e a próxima ação | Barra acima do resumo |
| Ajustar solicitante, local ou modalidade | Atendimento → Resumo → Informações do atendimento → Editar |
| Alterar dados de uma pessoa ou empresa | Atendimento → Cliente |
| Consultar itens e valores autorizados | Equipamentos e serviços |
| Conferir condições, análise crítica e resposta | Proposta |
| Conferir planejamento ou acompanhamento interno | Ordem de serviço |
| Anexar ou baixar arquivos privados do pedido | Documentos → Anexos da solicitação |

A [página](../../../app/Filament/Resources/ServiceCaseResource/Pages/ViewServiceCase.php) usa os documentos autorizados e os indicadores do Fluxo. A consulta distingue a quantidade pedida das unidades identificadas, o valor em preparação do último aceite e a execução real do plano liberado. O menu de três pontos preserva o cancelamento da solicitação em rascunho. Não houve mudança de banco, de ações de negócio ou de permissões. A edição do cliente continua exigindo **Cadastros → Gerenciar clientes**.

| Cenário local com dados fictícios | Computador | Tablet | Celular |
| --- | --- | --- | --- |
| Solicitação em rascunho | [1366 px](resumo/pedido-1366.png) | [820 px](resumo/pedido-820.png) | [390 px](resumo/pedido-390.png) |
| OS liberada | [1366 px](resumo/liberada-1366.png) | [820 px](resumo/liberada-820.png) | [390 px](resumo/liberada-390.png) |
| Execução parcial | [1366 px](resumo/execucao-1366.png) | [820 px](resumo/execucao-820.png) | [390 px](resumo/execucao-390.png) |
| OS concluída | [1366 px](resumo/concluido-1366.png) | [820 px](resumo/concluido-820.png) | [390 px](resumo/concluido-390.png) |
| Anexos em Documentos | [1366 px](resumo/documentos-1366.png) | [820 px](resumo/documentos-820.png) | [390 px](resumo/documentos-390.png) |
| Submenu | [1366 px](resumo/liberada-1366.png) | [820 px](resumo/menu-820.png) | [390 px](resumo/menu-390.png) |

**Verificação local em PHP 8.5.1 e MySQL 8.4.** Passaram 21 cenários distintos de [integração](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) em grupos, incluindo os casos repetidos após disputa de locks no banco de testes e a atualização dos arquivos do Vite durante uma captura. A verificação cobriu acesso restrito, cadastro compartilhado, OS direta, um ativo com três serviços, revisão de valores e progresso de execução e devoluções. Pint, build Vite e sintaxe do roteiro de navegador passaram.

O [roteiro de navegador](../../../tests/Browser/service-cases.cjs) usa `CASE_SUMMARY_SCREENSHOTS=1` para a consulta e `CASE_ATTACHMENTS_SCREENSHOTS=1` para o painel de anexos. No Chrome, verificamos navegação por teclado, margens dos cartões, edição sob demanda e confirmação de descarte. A [homologação com a SEND](../../planejamento/pendencias.md) continua pendente. As capturas abaixo desta seção registram as versões anteriores.

## Contatos e unidades na aba Cliente

**27/12/2026 · RF-02, RN-CLI-001/002, RN-ACL-001, CA-ATD-03 e UX-16.** Em **Atendimento → Cliente**, cada seção mostra a contagem e uma linha por registro. O contato reúne nome, cargo, primeiro telefone e e-mail. O indicador ao lado do telefone conta os números adicionais. A unidade mostra nome, tipo e cidade/UF. O endereço principal permanece em Dados cadastrais. Os selos identificam solicitante, local do atendimento, contato principal e registros inativos.

[Computador](cliente-na-ficha/tabelas/cliente-1366.png) · [Tablet](cliente-na-ficha/tabelas/cliente-820.png) · [Celular](cliente-na-ficha/tabelas/cliente-390.png) · [Celular em tema escuro](cliente-na-ficha/tabelas/cliente-390-escuro.png)

- **Ver** abre o [contato](cliente-na-ficha/tabelas/ver-contato-1366.png) ou a [instalação](cliente-na-ficha/tabelas/ver-unidade-390.png) em um modal de leitura. O detalhe inclui os telefones, e-mail e observações. Para instalações, inclui também os códigos, responsável, dados da embarcação e endereço informados.
- **Editar** mantém o painel lateral e atualiza o cadastro compartilhado. Para trocar o vínculo do pedido, usar **Atendimento → Resumo → Informações do atendimento → Editar** quando a etapa permitir.
- **Acesso.** A [consulta e a edição](../../../app/Filament/Resources/ServiceCaseResource/Pages/ManagesCaseCustomer.php) exigem acesso ao atendimento e `customers.manage` em **Cadastros**. O servidor restringe a consulta ao cliente da ficha e rejeita o endereço principal como unidade adicional. Nenhuma permissão, tabela de banco ou regra de negócio mudou.

**Verificação local.** No PHP 8.5.1 com MySQL de testes, passaram quatro [testes da ficha](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) com 220 asserções. Cobertura de leitura, edição, manutenção do pedido, identificadores inválidos, outro cliente, perfil restrito e outra empresa. O [roteiro do Chrome](../../../tests/Browser/service-cases.cjs) com `CASE_CUSTOMER_SCREENSHOTS=1` em `test_case_attachments_obey_request_view_and_manage_permissions` conferiu 1366, 820 e 390 px com dados fictícios. Incluiu atalhos de telefone e e-mail, Enter, Escape, Fechar, ausência de campos editáveis na consulta, descarte e salvamento. Passaram o Pint nos arquivos PHP alterados, a verificação de sintaxe do roteiro e o build Vite. A [homologação com a SEND](../../planejamento/homologacao.md) continua pendente.

## Cadastro do cliente na ficha

**23/12/2026 · RF-02, RN-CLI-001/002, RN-ACL-001, RN-PRO-005, CA-ATD-03/10/13/17 e UX-16.** A [aba Cliente](../../../resources/views/filament/service-cases/customer-details.blade.php) substitui o painel de consulta da entrega anterior. O [menu da ficha](cliente-na-ficha/menu-cliente-1366.png) mantém a identificação do atendimento e o caminho de volta à lista.

| Tarefa | Onde fazer | Alcance |
| --- | --- | --- |
| Corrigir nome, documento, e-mail, telefones ou endereço principal | Cliente → Editar cadastro | Cadastro compartilhado do cliente |
| Atualizar o telefone do solicitante | Cliente → Pessoas de contato → Editar contato | Cadastro da pessoa, mantendo o vínculo do pedido |
| Cadastrar ou corrigir uma unidade ou embarcação | Cliente → Unidades e instalações | Cadastro de locais do cliente |
| Escolher outra pessoa ou unidade para o pedido | Atendimento → Solicitante e local → Editar | Solicitação ou proposta, conforme etapa e autorização |

O acesso exige consulta ao atendimento e **Cadastros → Gerenciar clientes** (`customers.manage`). As [ações da ficha](../../../app/Filament/Resources/ServiceCaseResource/Pages/ManagesCaseCustomer.php) reutilizam os formulários de [Clientes](../../../app/Filament/Resources/CustomerResource.php) e a gravação por [ManageCustomers](../../../app/Actions/Customers/ManageCustomers.php). O servidor obtém o cliente pelo atendimento e busca os contatos e instalações nas relações desse cliente. Não houve mudança de banco, perfil, permissão ou autorização documental.

| Consulta ou edição | Computador | Tablet | Celular |
| --- | --- | --- | --- |
| Atendimento | [1366 px](cliente-na-ficha/pedido-1366.png) | [820 px](cliente-na-ficha/pedido-820.png) | [390 px](cliente-na-ficha/pedido-390.png) |
| Cliente | [1366 px](cliente-na-ficha/cliente-1366.png) | [820 px](cliente-na-ficha/cliente-820.png) | [390 px](cliente-na-ficha/cliente-390.png) |
| Editar cadastro | [1366 px](cliente-na-ficha/editar-cliente-1366.png) | [820 px](cliente-na-ficha/editar-cliente-820.png) | [390 px](cliente-na-ficha/editar-cliente-390.png) |

**Verificação local com dados fictícios.** Em PHP 8.5.1 com MySQL de testes, passaram 15 testes de [integração da ficha](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) com 842 asserções, incluindo edição sem alteração do pedido, revisão emitida preservada, perfis restritos, rejeição de identificadores de outro cliente e isolamento entre empresas. Os testes de `tests/Feature/Customers` e `tests/Unit/PermissionGroupsTest.php` passaram com 20 testes e 326 asserções. O build Vite e o Pint passaram.

O [roteiro de navegador](../../../tests/Browser/service-cases.cjs) usa `CASE_CUSTOMER_SCREENSHOTS=1` para a aba Cliente e `CASE_SCREENSHOTS=1` para o pedido em `test_case_attachments_obey_request_view_and_manage_permissions`. O Chrome verificou as três larguras, os links de telefone e e-mail, a abertura dos três editores, a preservação ao continuar editando, o descarte e o salvamento de um contato na ficha. A avaliação com pessoas da SEND está [pendente](../../planejamento/pendencias.md).

## Envio da proposta na ficha

**23/12/2026 · DEV-INT-02, RF-COM-01, RF-COM-02, RF-COM-09, CA-COM-01, 02 e 10, UX-16.** O [fluxo](../../../app/Services/ServiceCases/CaseFlow.php) oferece **Enviar ao cliente** para uma revisão emitida válida aguardando aprovação. Depois do primeiro lote da revisão, prioriza **Registrar resposta** para quem pode registrar decisões. A resposta continua acessível no submenu sem exigir lote.

A [página de envio](../../../app/Livewire/ServiceCases/CaseProposalDelivery.php) verifica o atendimento e a revisão vigente no contexto da empresa. Reutiliza a [composição](../../../app/Filament/Resources/ProposalResource/Pages/SharesProposals.php) e a [confirmação](../../../app/Actions/Proposals/SendProposal.php) existentes. **Propostas comerciais** mantém `proposals.share` para copiar, revogar e enviar e `proposals.delivery_history` para consultar. Reenviar exige ambas. A personalização depende da configuração da empresa. Nenhuma permissão ou tabela nova.

| Dados fictícios em navegador | Computador | Celular |
| --- | --- | --- |
| Revisão e canais | [1440 px](envio-proposta/enviar-1440.png) | [390 px](envio-proposta/enviar-390.png) |
| Destinatários e histórico | [1440 px](envio-proposta/destinatarios-1440.png) | [390 px](envio-proposta/destinatarios-390.png) |
| Conferência por destino | [1440 px](envio-proposta/confirmar-envio-1440.png) | [390 px](envio-proposta/confirmar-envio-390.png) |

O [teste de navegador](../../../tests/Browser/proposal-sharing.cjs) verificou a saída sem alterações, a seleção pelo teclado, **Continuar editando**, Escape, o descarte durante navegação lenta, a largura dos campos, o retorno da conferência e a confirmação. A execução isolada de `test_browser_case_delivery_with_keyboard_and_discard` passou com 22 asserções. A fila e os provedores são simulados. A validação de entrega externa e CA-COM-23 permanecem pendentes.

Resultados locais com PHP 8.5.1 e MySQL de teste, em 23/12/2026. O teste isolado de navegador já está incluído na primeira suíte.

| Verificação | Resultado |
| --- | --- |
| `vendor/bin/phpunit tests/Feature/Proposals/ProposalSharingTest.php` | 26 testes, 370 asserções. Inclui os dois canais, personalização, conferência, envio e consulta separados por perfil, isolamento entre empresas, reenvio e navegação anterior. |
| `vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php` com o filtro abaixo | 9 testes, 520 asserções de navegação, emissão, avanço e decisão. |
| `vendor/bin/pint --test` nos dez arquivos PHP desta entrega, `node --check tests/Browser/proposal-sharing.cjs`, `npm run build`, `git diff --check`, `composer validate` e `composer check-platform-reqs --lock` | Aprovados. |

Filtro da segunda execução

```sh
--filter 'case_response_|case_flow_tracks|case_advance_uses|case_sidebar_|case_proposal_sheet_shows_saved'
```

## Resposta do cliente na ficha

**23/12/2026 · RF-05, RN-PRO-005 a 009, CA-ATD-11 e 12, UX-16.** A [navegação da ficha](../../../app/Filament/Support/CaseNavigation.php) acrescenta **Resposta do cliente** após a emissão. A barra de avanço e **Atendimento → Aprovação do cliente** chegam à mesma página. O [resumo](../../../resources/views/filament/service-cases/proposal-response.blade.php) utiliza o valor e o PDF da revisão emitida vigente, mesmo se houver um rascunho diferente. O [formulário](../../../app/Livewire/ServiceCases/CaseProposalDecision.php) mantém a revisão e o hash protegidos e delega a gravação a [RecordProposalDecision](../../../app/Actions/Proposals/RecordProposalDecision.php).

**Acesso.** Em **Propostas comerciais**, `proposals.manage` ou `proposals.record_decision` permitem consultar a proposta conforme a política. O registro exige `proposals.record_decision`. Criar revisão requer autorização para revisar. Comprovantes e PDF seguem as políticas dos arquivos privados. O acesso à OS depende de sua visibilidade em **Ordens de serviço**. Sem nova permissão, migração ou alteração de PDF emitido.

**Validação local.** PHP 8.5.1 e MySQL 8.4. A seleção de [CommercialIntegrationTest](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) passou em 24 testes com 851 asserções. Inclui aceite com referência ou comprovante, criação de uma OS em rascunho, recusa, vencimento, nova revisão, formulário desatualizado, perfis e acesso entre empresas. Composer, Pint nos PHP alterados, `node --check tests/Browser/service-cases.cjs`, `npm run build` e `git diff --check` passaram.

O [Chrome local](../../../tests/Browser/service-cases.cjs) verificou o submenu ativo, os dois cartões, a largura da página, Escape, continuar editando e o descarte pelo menu com navegação lenta e sem diálogo nativo. Capturas com dados fictícios em [1366 px](resposta-cliente/resposta-1366.png), [820 px](resposta-cliente/resposta-820.png) e [390 px](resposta-cliente/resposta-390.png). Para repetir a captura em um diretório temporário próprio, usar `CASE_RESPONSE_SCREENSHOTS=1` e `CASE_CAPTURE_DIR` com o filtro `case_response_registers`.

## Cabeçalho da ficha

**23/12/2026 · ATD-02, ATD-03, CA-ATD-03 e CA-ATD-12.** A [ficha](../../../app/Filament/Resources/ServiceCaseResource/Pages/ViewServiceCase.php) mostra um selo junto ao número e o nome do cliente abaixo. A [seleção do documento](../../../app/Services/ServiceCases/CaseAccess.php) usa os registros autorizados pelas políticas de **Solicitações**, **Propostas comerciais** e **Ordens de serviço**, inclusive as restrições de rascunho. Sem alteração de permissões ou de documentos emitidos. A barra de avanço continua indicando a tarefa do perfil.

Em **Atendimento → Cliente e solicitante**, a data e hora de abertura no fuso da empresa e o responsável ficam abaixo dos dados de contato. Em **Proposta → Informações**, o formulário começa em **Dados da proposta**. Para editar o solicitante, local ou modalidade, usar **Atendimento** pela lateral e **Editar** no bloco do cliente. O editor mantém o retorno à proposta. O cliente aparece no cabeçalho e continua na folha da proposta.

| Chrome local com dados fictícios | Desktop | Tablet | Celular |
|---|---|---|---|
| Atendimento e abertura | [1366](cabecalho-ficha/pedido-1366.png) | [820](cabecalho-ficha/pedido-820.png) | [390](cabecalho-ficha/pedido-390.png) |
| Proposta em rascunho | [1366](cabecalho-ficha/proposta-retorno-1366.png) | [820](cabecalho-ficha/proposta-retorno-820.png) | [390](cabecalho-ficha/proposta-retorno-390.png) |
| Atendimento acessado pela proposta | [1366](cabecalho-ficha/atendimento-proposta-1366.png) | [820](cabecalho-ficha/atendimento-proposta-820.png) | [390](cabecalho-ficha/atendimento-proposta-390.png) |

Os cenários `case_attachments_obey` e `case_proposal_has_links` de [CommercialIntegrationTest](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) geraram as capturas com `CASE_STATUS_SCREENSHOTS=1` e `CASE_RETURN_SCREENSHOTS=1`, respectivamente, usando diretórios temporários em `CASE_CAPTURE_DIR`. Após remover o resumo do solicitante e o link de edição, o segundo cenário passou com 94 asserções. O [teste de navegador](../../../tests/Browser/service-cases.cjs) conferiu o espaço para o selo, o acesso pela lateral, a confirmação de saída, o retorno dos dois editores e o uso do teclado.

No MySQL 8.4 de testes com PHP 8.5.1, `vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php --filter test_case_` passou em 65 dos 66 casos. O último teste ainda exigia contato e local em Informações. Após corrigir essa expectativa para verificar a ausência na proposta e a presença em Atendimento, a reexecução de `case_contact_editor_cannot|case_proposal_has_links|case_proposal_shows_read_only|case_request_locations_reach` passou nos quatro casos, com 100 asserções. Sem mudança de código da aplicação entre essas duas execuções. Pint nos PHP alterados, verificação do JavaScript, build e `git diff --check` passaram.

## Submenu e formulário da proposta

**23/12/2026 · RF-05, RN-PRO-001/004/005 e UX-16.** O [menu do atendimento](../../../app/Filament/Support/CaseNavigation.php) mantém **Proposta** como entrada e mostra os destinos autorizados quando a área está ativa. Antes de criar o documento, só há a entrada principal. O rascunho abre [Informações](../../../resources/views/filament/service-cases/proposal-information.blade.php). A consulta sem edição e a proposta emitida abrem [Visualizar](../../../resources/views/filament/service-cases/proposal.blade.php). As duas páginas preservam os links existentes. O editor incorporado deixa a ficha controlar a navegação lateral.

**Informações.** A identificação do cliente está no cabeçalho. O acesso a **Atendimento** fica na lateral. O resumo mostra quantidade e valor de até três itens e oferece acesso à lista completa. O resumo financeiro soma todos os itens. Os [cinco cartões](../../../app/Filament/Support/ProposalCondition.php) indicam campos obrigatórios em branco, texto igual ao padrão atual da empresa, texto personalizado e presença de dados opcionais. A comparação ignora espaços nas pontas e diferenças de quebra de linha. Nenhum texto é substituído por essa comparação. O rascunho guarda os dois textos e mantém a confirmação de restauração.

**Pendências.** A [faixa de preparação](../../../resources/views/filament/service-cases/proposal-readiness.blade.php) acompanha o preenchimento dos seis campos e os avisos do rascunho. Cada pendência permite abrir o campo ou acessar a edição dos itens. O [servidor](../../../app/Actions/Proposals/IssueProposalRevision.php) confere as regras de emissão, inclusive datas na empresa, itens atuais e totais. A mensagem de prontidão orienta a conferência. O documento só é emitido quando o usuário confirma em Visualizar.

**Acesso.** Sem migração ou nova permissão. Na categoria Propostas comerciais, elaborar e emitir continuam com `proposals.manage`. O perfil com apenas `proposals.record_decision` na categoria pode consultar a proposta e não vê Informações. Somente `company.manage` permite abrir a configuração de padrões. A mudança de tela com edição pendente passa pela confirmação compartilhada. A ação de editar itens ou atendimento preserva o destino de retorno e os dados salvos.

**Conferência no Chrome com dados fictícios.** Informações em [1366 px](proposta-compacta/proposta-retorno-1366.png), [820 px](proposta-compacta/proposta-retorno-820.png) e [390 px](proposta-compacta/proposta-retorno-390.png). Também foram registradas as [pendências](proposta-compacta/pendencias-1366.png), a [restauração dos dois textos](proposta-compacta/proposta-padroes-390.png), a [confirmação de saída](proposta-compacta/proposta-retorno-confirmacao-390.png) e a [página Visualizar](proposta-compacta/proposta-1366.png). A largura dos valores no resumo foi corrigida no celular. Os [testes de navegador](../../../tests/Browser/service-cases.cjs) conferem os links laterais, pendências, restauração de textos, cancelamento por Escape e retorno com os valores atualizados.

**Resultado local.** PHP 8.5.1 e MySQL de teste. Passaram 52 testes com 1.839 asserções nos cenários selecionados de `CommercialIntegrationTest`, `ProposalIssuanceTest` e `ProposalSheetTest`. Quatro cenários foram executados também com o Chrome, com 225 asserções. A correção da navegação preserva o menu da ficha durante a renderização do editor. O estado inicial dos cartões usa os dados salvos para que restaurar um texto não feche o outro. Na emulação móvel, os testes usam toque desde a abertura do cartão até o fechamento da dica. Composer, Pint, `npm run build`, `node --check` e `git diff --check` passaram.

## Paginação da proposta

**23/12/2026 · RF-05 e RN-PRO-001/004/005.** Nas novas propostas e nos rascunhos, a [folha v8](../../../resources/views/pdf/proposal-v8.blade.php) mantém a tipografia e os campos do formulário. O [paginador](../../../resources/js/proposal-pagination-v8.js) mede as linhas preenchidas, o total, as condições e a autorização. A tabela recebe até doze linhas contando as vazias, desde que caibam. Doze não é limite para os itens reais. Se necessário, o sistema reduz as áreas reservadas para escrita antes de abrir outra folha. Cada continuação recebe o cabeçalho e a numeração atualizada.

A prévia e o PDF escolhem o paginador pela versão em [ProposalSnapshot](../../../app/Services/Proposals/ProposalSnapshot.php). A OS e as propostas v3 a v7 mantêm o script anterior. Os documentos emitidos continuam associados aos arquivos originais. A edição e a emissão continuam protegidas por `proposals.manage` em Propostas comerciais, sem alteração no banco ou no catálogo de permissões.

**Conferência local.** No rascunho indicado, a tabela tinha dois itens reais e dez linhas vazias. A autorização ficava sozinha na segunda folha. Com a v8, a prévia e a renderização do PDF de rascunho em memória mostraram uma página. A verificação não emitiu o documento. As capturas anexadas usam somente dados fictícios. O [teste de navegador](../../../tests/Browser/service-cases.cjs) cobre a proposta com dois itens em [1366 px](paginacao-proposta/proposta-compacta-1366.png), [820 px](paginacao-proposta/proposta-compacta-820.png) e [390 px](paginacao-proposta/proposta-compacta-390.png), a [proposta de trinta itens](paginacao-proposta/proposta-longa-820.png) e a conservação dos textos longos. O [teste de emissão](../../../tests/Feature/Proposals/ProposalSheetTest.php) confere a contagem de páginas físicas, os valores, a autorização e a cópia compartilhada.

**Outras condições comerciais.** A [dica](../../../app/Filament/Support/ProposalCondition.php) exemplifica condições negociadas e explica que o conteúdo é enviado ao cliente. O campo continua opcional. Ver [mouse](paginacao-proposta/outras-condicoes-1366.png), [teclado](paginacao-proposta/outras-condicoes-820.png) e [toque emulado](paginacao-proposta/outras-condicoes-390.png).

**Validação técnica.** PHP 8.5.1 e MySQL de teste. A primeira rodada no Chrome expôs expectativas de altura fixa, a troca do nome de teste após criar o rascunho e uma rota ausente na captura. Depois dos ajustes, passaram seis cenários da ficha com 147 asserções, 19 de emissão, consulta, OS e ajuda com 786 asserções, além de dois de impressão e paginação da OS com 30 asserções. O último grupo repete a OS longa com captura. Passaram também as verificações do Composer, Pint, `node --check`, `npm run build` e `git diff --check`.

## Instruções de faturamento

**23/12/2026 · RN-TEN-001 e RN-PRO-004.** O [formulário de condições comerciais](../../../app/Filament/Support/ProposalCondition.php) orienta a equipe a informar instruções para a nota fiscal ou dados da empresa responsável pelo faturamento. O ícone de informação avisa que o conteúdo preenchido será exibido ao cliente. O campo continua opcional, com edição por `proposals.manage` em Propostas comerciais. A dica fica apenas no formulário. A [folha da proposta](../../../resources/views/pdf/proposal-page-v7.blade.php) continua exibindo o texto salvo abaixo do pagamento e da validade.

**Validação local.** Quatro testes de integração passaram com 146 asserções no MySQL de teste, incluindo consulta com acesso restrito, edição, prévia e emissão. Após ajustar o fechamento por toque, o [teste no Chrome](../../../tests/Browser/service-cases.cjs) confirmou a dica por [mouse](faturamento/faturamento-1366.png), [teclado](faturamento/faturamento-820.png) e [toque emulado](faturamento/faturamento-390.png). Pint e `node --check` passaram.

## Ordem de compra do cliente

**23/12/2026 · RF-05 e RN-PRO-001.** Em **Proposta → Informações → Dados da proposta**, o [formulário](../../../app/Filament/Resources/ProposalResource.php) identifica o campo opcional `purchase_order_reference` como **Ordem de compra do cliente**. A consulta e a comparação de revisões usam o mesmo rótulo. A dica mostra um exemplo e orienta a deixar o campo em branco se o cliente ainda não enviou a ordem. Continuam valendo a permissão `proposals.manage` (Propostas comerciais), a exibição no PDF e a transferência para a OS após o aceite.

**Validação local.** Seis testes de integração passaram com 256 asserções no MySQL de teste. O [teste no Chrome](../../../tests/Browser/service-cases.cjs) abriu a dica por [mouse](ordem-compra/ordem-compra-1366.png), [teclado](ordem-compra/ordem-compra-820.png) e [toque emulado](ordem-compra/ordem-compra-390.png) e verificou seu fechamento ao selecionar o campo. Pint e `node --check` passaram.

## Campos de condições comerciais

**23/12/2026 · RF-05 e RN-PRO-004.** O [editor da proposta](../../../app/Filament/Resources/ProposalResource.php) reúne prazo de entrega, transporte/frete, condições de pagamento, validade, instruções de faturamento e outras condições comerciais no [bloco aberto](../../../app/Filament/Support/ProposalCondition.php) identificado por `#case-terms`. O atalho de edição no Atendimento leva a esse bloco. A referência do pedido pertence a Dados da proposta. As observações têm seção própria. Os textos técnicos e gerais continuam em Escopo e condições, com acesso aos padrões para o perfil autorizado.

**Validação local.** PHP 8.5.1, MySQL de teste e dados fictícios. Passaram 20 testes de proposta e atendimento com 620 asserções, incluindo gravação, prévia, permissões e emissão. A verificação no Chrome com `CASE_CONDITIONS_SCREENSHOTS=1` foi repetida após um timeout e passou com 57 asserções. O [teste de navegador](../../../tests/Browser/service-cases.cjs) confere os seis campos e a posição do título em [1366 px](condicoes-comerciais/comerciais-1366.png), [820 px](condicoes-comerciais/comerciais-820.png) e [390 px](condicoes-comerciais/comerciais-390.png). Pint nos arquivos PHP alterados, `node --check`, `npm run build` e `git diff --check` passaram.

A elaboração continua com `proposals.manage` em Propostas comerciais. Sem mudanças em permissões, banco de dados, regras de emissão, modelo do PDF ou documentos emitidos.


## Página de padrões da proposta

**23/12/2026 · RF-01, RF-05, RN-PRO-004 e RN-PRO-005.** A página **Configurações → Padrões da proposta** em `/settings/proposal-defaults` fica logo após **Empresa**. A [página](../../../app/Filament/Pages/ProposalDefaults.php) e a [gravação](../../../app/Actions/Company/UpdateProposalDefaults.php) reutilizam `company.manage` em Configurações da empresa. Os valores continuam em `tenant_settings.document_defaults`. As duas telas preservam os campos da outra ao salvar. A auditoria registra `company.proposal_defaults_updated`. Sem novas permissões ou migrations.

**Escopo e condições** permanece no editor. O atalho abre a página específica em nova aba para quem a administra. **Restaurar padrão** é a única ação em cada campo e usa o acesso de elaboração da proposta, `proposals.manage` em Propostas comerciais. Substituir exige confirmação. A equipe ainda precisa salvar a proposta. As capturas anteriores com inserção no cursor ou edição na página Empresa registram a etapa anterior.

**Chrome com dados fictícios.** Conferidos preenchimento, Tab, gravação e reabertura em [1366 px](padroes-proposta/padroes-1366.png) e [390 px](padroes-proposta/padroes-390.png). Em [1366 px](padroes-proposta/proposta-padroes-1366.png), [820 px](padroes-proposta/proposta-padroes-820.png) e [390 px](padroes-proposta/proposta-padroes-390.png), o [teste da proposta](../../../tests/Browser/service-cases.cjs) confirmou restauração independente, cancelamento por Escape e ausência de inserção no cursor. O recorte com `CASE_CONDITIONS_SCREENSHOTS=1` passou com 57 asserções. O [menu aberto](padroes-proposta/menu-padroes.png) mostra a nova entrada entre Empresa e Integrações.

**Verificação local em PHP 8.5.1 e MySQL 8.4.** A seleção de PHPUnit passou com 23 testes e 613 asserções. Incluiu autorização e isolamento por empresa, persistência independente, restauração, emissão, PDF e [proteção contra descarte durante navegação lenta](../../../tests/Browser/discard-changes.cjs). Também passaram Composer, Pint nos arquivos PHP alterados, `node --check` nos dois testes de navegador, `npm run build` e `git diff --check`.

## Nome na proposta

**23/12/2026 · RF-05, RN-PRO-001/005.** Em **Proposta → Informações → Dados da proposta**, “Analisado criticamente por” começa com o nome de quem iniciou a proposta. Pode ser alterado ou apagado, inclusive antes da primeira emissão. Uma nova revisão criada diretamente sugere o nome de quem a iniciou. Ao preparar uma revisão a partir de alterações comerciais já salvas, vale o texto salvo na ficha. A [folha v7](../../../resources/views/pdf/proposal-page-v7.blade.php) usa o valor da revisão. O nome não cria aprovação nem altera a OS.

**Acesso.** A edição utiliza `proposals.manage` em Propostas comerciais. A conversão mantém `customer_requests.convert` em Solicitações e o envio mantém `proposals.share`. O texto impresso é independente dos registros de autoria.

**Dados locais.** A [migration 000111](../../../database/migrations/2026_12_23_000111_add_reviewer_name_to_proposal_revisions.php) foi aplicada em `send_dev` no lote 60 e em `send_test` no lote 69. A consulta após a migração local encontrou os três rascunhos com o nome do criador e as dez revisões emitidas sem preenchimento retroativo.

**Verificação em PHP 8.5.1 e MySQL 8.4.** Passaram 47 testes com 1.300 asserções na seleção de [conversão](../../../tests/Feature/CustomerRequests/SaveAndGenerateProposalTest.php), [propostas](../../../tests/Feature/Proposals) e [permissões](../../../tests/Unit/PermissionGroupsTest.php). Os cenários incluem pessoas diferentes na solicitação, início e edição, exclusão do texto, conflito de edição, isolamento, emissão, nova revisão, PDF e compartilhamento. Pint e build passaram. Foi usado o Chrome local, com a execução de navegador separada da regressão para evitar interferência nas fixtures.

**Chrome local e Livewire.** Três testes e 105 asserções com dados fictícios. A edição por teclado foi preservada ao fechar a confirmação com Escape. A folha aceitou 255 caracteres sem espaços ao lado do total. O teste também percorreu a edição após a emissão e a preparação da revisão com outro nome.

| Tela | Desktop | Tablet | Celular |
|---|---|---|---|
| Dados da proposta | [1366 px](nome-proposta/proposta-informacoes-1366.png) | [820 px](nome-proposta/proposta-informacoes-820.png) | [390 px](nome-proposta/proposta-informacoes-390.png) |
| Visualizar | [1366 px](nome-proposta/proposta-1366.png) · [1920 px](nome-proposta/proposta-1920.png) | [820 px](nome-proposta/proposta-820.png) | [390 px](nome-proposta/proposta-390.png) |

## Condições e validade da proposta

**Atualização de 23/12/2026 · RF-05, RN-PRO-004 e RN-PRO-005.** As condições técnicas e gerais são obrigatórias para gerar o documento. Os padrões da empresa continuam opcionais. **Escopo e condições** permite inserir o texto atual no cursor ou substituí-lo após confirmação. Sem padrão, as ações preservam o conteúdo. O atalho para [Padrões da proposta](condicoes-proposta/padroes-vazios.png) usa `company.manage` na categoria Configurações da empresa e abre a seção em outra aba. Importar, salvar e emitir continuam com `proposals.manage` em Propostas comerciais, respeitando o acesso à proposta. Sem nova permissão ou migration nesta etapa.

- PHP 8.5.1 e MySQL 8.4. O recorte de PHPUnit passou em 29 testes e 701 asserções. Cobriu empresa, proposta direta e por solicitação, edição, permissões, confirmação, falta de modelo, rascunho incompleto, bloqueio antes da reserva, revisão, emissão, PDF e compartilhamento.
- Chrome com dados fictícios. O teste de `CASE_CONDITIONS_SCREENSHOTS=1` passou com 56 asserções em [1366 px](condicoes-proposta/proposta-padroes-1366.png), [820 px](condicoes-proposta/proposta-padroes-820.png) e [390 px](condicoes-proposta/proposta-padroes-390.png). Verificou inserção no meio de um texto sem remover a seleção, posição do cursor, cancelamento por Escape, substituição isolada e visibilidade do título. A abertura da seção vazia por `#padroes-proposta`, a gravação e a reabertura dos valores foram verificadas no navegador em teste separado.
- Passaram `composer validate`, `composer check-platform-reqs --lock`, Pint nos PHP alterados, `node --check tests/Browser/service-cases.cjs`, `npm run build` e `git diff --check`. São verificações locais com dados de teste.

### Primeira entrega dos padrões


**23/12/2026 · RF-01, RF-05, RN-PRO-004 e RN-PRO-005.** Em **Configurações → Empresa → Padrões da proposta**, os textos opcionais são **Condições técnicas para realização dos serviços** e **Condições gerais**. Esses títulos também aparecem em **Proposta → Informações → Escopo e condições** e na visualização. O padrão é copiado na criação. A edição individual, inclusive a limpeza do texto, fica restrita à proposta. As condições comerciais permanecem independentes.

A [migration 000110](../../../database/migrations/2026_12_23_000110_add_general_conditions_to_proposal_revisions.php) foi aplicada em desenvolvimento no lote 59 e na base dedicada de testes. Ela preserva no rascunho as condições gerais exibidas anteriormente. Os documentos emitidos mantêm os dados congelados e o PDF original. O teste de compatibilidade usa uma cópia em memória do formato anterior.

**Acesso.** Configurações da empresa usa `company.manage`. Propostas comerciais usa `proposals.manage`. A conversão continua sujeita a `customer_requests.convert` em Solicitações e aos demais requisitos de consulta e elaboração. Nenhuma chave ou categoria nova.

**Validação local.** PHP 8.5.1, MySQL 8.4 e dados fictícios. O teste de validade confirmou que é possível salvar e visualizar sem data. **Gerar proposta** fica desabilitado e a emissão no servidor recusa a tentativa antes de reservar número. Após preencher **Válida até** com uma data vigente, foi possível emitir.

- PHPUnit passou em dois recortes com 39 testes e 977 asserções. O primeiro reuniu 21 testes de configurações, isolamento, conversão, rascunho e emissão com PDF. O segundo reuniu 18 testes de Atendimento, permissões, revisões, leitura de dados anteriores e validade. Os testes foram selecionados em `FeedbackTest`, `PlatformAdministrationTest`, `ProposalDraftTest`, `ProposalIssuanceTest`, `SaveAndGenerateProposalTest` e `CommercialIntegrationTest`.
- Chrome e Livewire com configuração de teste. A seção abriu, aceitou os dois textos com navegação por Tab, salvou e reabriu com os valores persistidos em [1366 px](condicoes-proposta/padroes-1366.png) e [390 px](condicoes-proposta/padroes-390.png). A visualização da proposta passou em 390, 820, 1366 e 1920 px com `PROPOSAL_SHEET_SCREENSHOTS=1`. Após uma falha na verificação da logo durante execuções simultâneas, a repetição com armazenamento de teste isolado passou.
- `composer validate`, `composer check-platform-reqs --lock`, `vendor/bin/pint --test` nos PHP da alteração, `npm run build` e `git diff --check` passaram. A redação real dos textos fica a cargo da empresa. Falta conferir a paginação com os textos da SEND.

## Erro de validação ao salvar um item

**23/12/2026 · UX-11 e UX-16.** Ao falhar a validação no [painel de item](../../../resources/views/filament/service-cases/item-drawer.blade.php), [SavesCaseItems](../../../app/Filament/Support/SavesCaseItems.php) envia uma notificação vermelha persistente do Filament com o primeiro erro. A mensagem junto ao campo e os valores digitados permanecem no painel. Outra tentativa atualiza a mesma notificação. O usuário pode fechá-la, e o fechamento do painel ao salvar ou descartar também a dispensa. O ajuste preserva as validações e permissões da solicitação, da proposta e da OS.

No [teste do Chrome](../../../tests/Browser/service-cases.cjs), o operador rolou o painel até o fim e tentou salvar duas vezes sem confirmar um preço negociado. O teste verificou a presença de um único alerta visível, a mensagem no campo, a preservação do preço, o fechamento manual no celular e o descarte. Os cinco cenários de [CommercialIntegrationTest](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) passaram com 169 asserções. Pint, verificação de sintaxe do Node e conferência de espaços do Git passaram.

[Desktop](erro-item/erro-item-1366.png) · [Tablet](erro-item/erro-item-820.png) · [Celular](erro-item/erro-item-390.png)

## Rodapé do item na proposta

**23/12/2026 · RF-05.** No [painel de item](../../../resources/views/filament/service-cases/item-drawer.blade.php) aberto pela proposta, **Cancelar** fica à esquerda e as duas ações de salvar ficam juntas à direita. Até 32 rem, **Salvar e voltar à proposta** ocupa toda a segunda linha. A variante de layout é exclusiva do retorno à proposta. Permanecem as mesmas ações, permissões e regras de gravação.

O [teste no Chrome](../../../tests/Browser/service-cases.cjs) conferiu os rótulos, o agrupamento, os limites dos botões e o retorno à proposta com o total atualizado após editar o preço. A execução local de quatro testes em CommercialIntegrationTest passou com 124 asserções. O build do Vite e a verificação de sintaxe do Node passaram.

[Desktop](rodape-item/editar-item-rodape-1366.png) · [Tablet](rodape-item/editar-item-rodape-820.png) · [Celular](rodape-item/editar-item-rodape-390.png)

## Aviso de serviço único

**23/12/2026 · RN-SRV-002.** O [painel compartilhado](../../../app/Filament/Support/CaseItemFields.php) da solicitação e da proposta orienta a alterar o equipamento quando o campo **Serviço** oferece uma única opção. O aviso desaparece quando a seleção está incompleta, não há serviço disponível ou há mais de uma opção. As regras de compatibilidade, seleção, preço e autorização permanecem iguais.

O [teste de integração](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) reproduziu o fluxo com dados fictícios. A conversão preservou o tipo informado na solicitação. Ao escolher **Sem equipamento** e salvar, o rascunho ficou sem tipo e com o único serviço que dispensava equipamento, pelo preço sugerido. A descrição e a solicitação de origem foram preservadas. Com a regra atual, ao voltar para **Por tipo** e informar o tipo original, o formulário retira o serviço sem equipamento e oferece as duas opções compatíveis do teste. Trocar apenas o serviço manteve o tipo.

O aviso usa o componente nativo `Callout` do Filament com ícone de atenção, fundo e borda em âmbar e `role="status"`. A primeira frase aparece em destaque e a segunda explica como consultar outros serviços. Veja as capturas no [celular em tema claro](inclusao-progressiva/aviso-servico-unico-390.png) e no [desktop em tema escuro](inclusao-progressiva/aviso-servico-unico-1366.png).

O PHPUnit local passou com 8 testes e 329 asserções em CommercialIntegrationTest e CustomerRequestTest. A [verificação no Chrome](../../../tests/Browser/service-cases.cjs) conferiu o ícone e os textos no painel da solicitação em 1366, 820 e 390 px. A repetição em tema escuro passou com 43 asserções. Pint passou nos dois arquivos PHP alterados e o Node validou a sintaxe do teste de navegador.

## Aviso de modalidade fixa

**23/12/2026 · RN-SRV-001.** Na aba **Itens**, o [campo Modalidade](../../../app/Filament/Support/ItemModes.php) mostra um cadeado e explica se o serviço é exclusivo de campo ou laboratório. Preservadas as regras de edição e as permissões existentes.

O PHPUnit local passou com 4 testes e 130 asserções em [CommercialIntegrationTest](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) e [CustomerRequestTest](../../../tests/Feature/CustomerRequests/CustomerRequestTest.php). Os cenários cobrem a troca entre serviços de laboratório e campo na proposta, a remoção do aviso com ambas as modalidades permitidas na solicitação, o cadastro rápido e o painel da OS. Pint passou nos três arquivos PHP alterados.

## Resumo financeiro abaixo dos itens

**23/12/2026 · RF-05 e RF-16.** Em Proposta → Informações, o resumo financeiro fica entre a tabela de equipamentos e serviços e a seção Escopo e condições. O teste de navegador verifica a posição dos três blocos e confere o total após editar o preço e retornar. As capturas desta seção mostram a ordem atual.

[Desktop](resumo-financeiro/proposta-atualizada-1366.png) · [Tablet](resumo-financeiro/proposta-retorno-820.png) · [Celular](resumo-financeiro/proposta-retorno-390.png)

No PHP 8.5.1 com MySQL 8.4 e Chrome local, passaram 3 testes com 138 asserções em `CommercialIntegrationTest` e `ProposalDraftTest`, com `CASE_RETURN_SCREENSHOTS=1` e filtro `case_proposal_(has_links|shows_read_only)|test_filament_create_view_edit_and_navigation`. Passaram também Pint nos dois arquivos PHP alterados, build, verificação de sintaxe do roteiro de navegador e `git diff --check`.

## Edição comercial por aba

**23/12/2026 · RF-05 e RF-16 · RN-PRO-001/003/005 · ATD-03/04 · UX-16.** Verificação local com dados fictícios. A [divisão de campos](../../ux/Mapa_Telas_Navegacao_MVP.md#proposta-e-ordem-de-serviço) substitui o uso anterior de **Aplicar** na tabela de **Proposta → Informações**. Os registros mais antigos desta página descrevem a interface da época.

| Percurso | Critério |
|---|---|
| Proposta → Atendimento | O cartão mostra o cliente, solicitante, local e modalidade padrão. O editor mantém o cliente vinculado e preserva datas, condições e itens. |
| Proposta → Equipamentos e serviços | O cartão apresenta a tabela para consulta. O painel permite salvar e voltar à proposta. A gravação de uma linha preserva alterações pendentes em outras linhas. |
| Edição comercial | A alteração de validade sobrevive à saída com gravação. Ao voltar da tabela, o valor total reflete o preço salvo. Escape e Continuar editando preservam a digitação. |
| Solicitação concluída | É possível completar um item por vez. A emissão e a prévia PDF continuam bloqueadas se houver pendências impeditivas. |
| Proposta emitida | A primeira alteração exige confirmação de impacto. Preço e condições da revisão original permanecem preservados. |

A [suíte de integração](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) e o [roteiro do Chrome](../../../tests/Browser/service-cases.cjs) usam o MySQL de testes. Em `proposta-retorno`, a navegação passa pelas rotas Laravel da mesma empresa e os formulários usam as requisições Livewire. Em `proposta-informacoes`, a navegação após descartar alterações usa uma resposta simulada com 1,2 segundo de atraso para verificar a ausência de um segundo aviso.

**Regressão.** Em PHP 8.5.1, MySQL 8.4 e Chrome local, passaram 43 testes com 1.269 asserções. A seleção inclui o descarte com navegação lenta, a criação direta, os perfis com e sem gestão comercial, o isolamento entre empresas, a preservação das linhas ainda em edição e a confirmação de impacto. A verificação de `PermissionGroupsTest` está incluída. O catálogo e as categorias de permissões permaneceram iguais. Também passaram `composer validate`, `composer check-platform-reqs --lock`, `npm run build`, `vendor/bin/pint --test --dirty`, `node --check tests/Browser/service-cases.cjs` e `git diff --check`.

```sh
export PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
php -d memory_limit=768M vendor/bin/phpunit --colors=never \
  tests/Feature/Proposals/CommercialIntegrationTest.php tests/Feature/Proposals/ProposalDraftTest.php \
  tests/Feature/CustomerRequests/CustomerRequestTest.php tests/Feature/Filament/FeedbackTest.php \
  tests/Unit/PermissionGroupsTest.php \
  --filter 'PermissionGroupsTest|ProposalDraftTest|test_new_case_saves|test_discard_confirmation|test_pricing_drawer|test_case_(revision_confirmation|contact_editor|proposal_read_only|item_type_registration|items_quick_changes|items_reject|items_draft_order|direct_proposal_receipt|editor_inherits|shared_number|item_preserves|imported_rows|changes_confirm|start_proposal|sidebar|item_proposal|items_accept|items_draft_proposal|proposal_)'
```

**Chrome com dados fictícios.** Para repetir as verificações de 1366, 820 e 390 px, mantenha as variáveis de Chrome acima. O roteiro usa uma pasta temporária para preservar as capturas anteriores.

```sh
CASE_CAPTURE_DIR="$(mktemp -d)" CASE_RETURN_SCREENSHOTS=1 PROPOSAL_SHEET_SCREENSHOTS=1 \
  php -d memory_limit=768M vendor/bin/phpunit --colors=never \
  tests/Feature/Proposals/CommercialIntegrationTest.php \
  --filter 'case_proposal_(has_links|form_completes|shows_read_only)'
```

Os três cenários passaram nas três larguras em execuções com sobreposição. A primeira rodada detectou a classificação ainda visível ao trocar a identificação do equipamento. Após a correção, passaram os cenários de troca e de descarte. O processo de captura do retorno foi interrompido após a janela do Chrome fechar. A repetição apontou tempo excedido na espera do navegador. O roteiro passou a aguardar a conclusão das animações para capturar a tela. Na repetição isolada com `CASE_RETURN_SCREENSHOTS=1` e `--filter case_proposal_has_links`, o percurso de edição e retorno passou com 70 asserções. Em 1366 px, o preço de 20 unidades passou de R$ 165,50 para R$ 180,00. O desconto de R$ 100,00 foi preservado e o total passou de R$ 3.210,00 para R$ 3.500,00.

| Largura | Capturas da ficha |
|---|---|
| 1366 px | [Dados da proposta](edicao-comercial/proposta-retorno-1366.png) · [Preço e total após o retorno](edicao-comercial/proposta-atualizada-1366.png) · [Edição no Atendimento](edicao-comercial/solicitante-1366.png) |
| 820 px | [Ficha completa](edicao-comercial/proposta-retorno-820.png) |
| 390 px | [Proposta](edicao-comercial/proposta-retorno-390.png) · [Solicitante e local](edicao-comercial/solicitante-390.png) |

[Item importado com pendência](edicao-comercial/proposta-informacoes-390.png) · [Confirmação de saída](edicao-comercial/proposta-informacoes-confirmacao-390.png) · [Troca de identificação do equipamento](edicao-comercial/equipamentos-asset-390.png)

## 00 · Mapa de impacto

| Ponto | Estado de partida e transição |
|---|---|
| RF-05/06 e DEV-029A | Em `/app/{tenant}`, `customer-requests`, `proposals` e `work-orders` têm listas, criação, consulta e edição. Manter rotas privadas para formulários, favoritos e ações especializadas. Centralizar a fila e o retorno em `atendimentos`. Conferir também Visão geral, recebimentos, itens de execução e revisões. |
| Proposta direta | A descrição anterior diverge do código. CreateProposal exige source_request, SaveProposalDraft recusa criação sem origem e ProposalBuilder exige conversão. O vínculo receipt existe no banco para legados. |
| RN-NUM-001–008 | DocumentNumberAllocator reserva na emissão e atribui na liberação. A fila nova exige um contador independente, chave de origem, duas referências tipadas e tratamento das reservas anteriores. Manter séries de laudos e certificados. |
| RN-PRO-005–009 e RN-OS-001–013 | Preservar fingerprint, snapshot, PDF e decisão da revisão, aplicação pelo plano aceito e liberação independente. A OS local tem snapshot e não tem PDF original. O número do formulário não é a revisão do documento. |
| RN-EXE-005 e DEV-INT-02 | Preservar customer_request_conversions (inclusive receipt), source_proposal_id, custódia, anexos, execução e certificados. /p/{token} e proposal-documents continuam vinculados à revisão. Não reenviar mensagens. |
| Perfis | CustomerRequestPolicy exige consulta, ProposalPolicy permite gestão ou decisão, WorkOrderPolicy restringe rascunhos e permite execução sem proposta. Reusar categorias e chaves de Perfis e restringir projeções no servidor. |
| Referência de testes | CustomerRequests, Proposals/CommercialIntegrationTest, ProposalSharingTest, Numbering, WorkOrders, Custody, Executions, Certificates, Filament e Authorization em send_test. |

A conciliação usa somente vínculos explícitos no mesmo cliente e empresa. Nunca unir pelo número. Simular antes da ativação, comparar totais e hashes, bloquear exceções e manter consulta pelos identificadores anteriores. Para retorno, ocultar a entrada central sem apagar estruturas, arquivos ou eventos. Manter a alocação central e as travas dos registros já migrados.

## 01 · Identidade e transição

- A migration [000061](../../../database/migrations/2026_12_21_000061_create_service_cases.php) cria a configuração da empresa, a sequência por período e a ficha com chaves compostas. A alocação ocorre na transação do primeiro salvamento válido. A proposta e a OS herdam o número em registros tipados distintos. Certificados e laudos continuam nas suas próprias séries.
- A [conciliação](../../../app/Actions/ServiceCases/TransitionCases.php) percorre as propostas em lotes de 200, agrupa pelos vínculos e detecta reservas não conciliadas e colisões. A verificação global e a gravação permanecem sob trava da empresa. Medir memória e duração com o volume do piloto antes de qualquer uso fora da demonstração.
- Para uma empresa local autorizada, com prévia habilitada e proprietário vinculado, executar primeiro `php artisan send:service-cases <slug-ui-preview> <inicial>`. Os parâmetros opcionais são `--prefix`, `--suffix`, `--year=none|yy|yyyy`, `--annual` e `--padding`. Conferir as contagens de pedidos, propostas, OS, números, arquivos e grupos. O manifesto é SHA-256 da relação ordenada entre IDs de arquivos e hashes registrados. A conferência dos objetos de armazenamento é separada.
- Em demonstração, repetir com os mesmos parâmetros e `--apply` para gravar se não houver exceções. A aplicação repete as verificações. A simulação e a aplicação desta entrega ocorreram apenas nas fixtures de teste. A série do piloto e o ponto de corte dependem da SEND.
- Para ocultar a entrada, usar `SERVICE_CASE_NAVIGATION=false`. Os vínculos e a numeração continuam preservados. A reversão de menu mantém os bloqueios de edição das revisões pendentes. Não desfazer as migrations. Uma proposta direta e uma OS direta já numeradas em atendimentos distintos não são unidas. O vínculo legado existente é preservado.

## 02 e 03 · Consulta e edição

A lista reúne os pedidos pela identidade persistente. A busca e os filtros dependem dos registros autorizados. A ficha reaproveita os formulários de pedido, proposta e planejamento nas rotas privadas, com contexto de atendimento e retorno à consulta. Antes da emissão, o rascunho é a fonte de edição. Depois dela, o editor grava alterações separadas com a versão e a revisão de referência. O preparo pede justificativa e utiliza as Actions de revisão. Uma solicitação convertida continua protegida.

A área comercial pode conferir os valores em elaboração e o aceite anterior. O operador exclusivo de execução recebe o plano liberado. O teste compara HTML, estado e efeitos de atualização Livewire em lista, ficha, Documentos e Histórico. Procura preços, campos financeiros, justificativa comercial, links de proposta e a nota do rascunho operacional. A autorização das ações é reavaliada no servidor.

| Categoria em Perfis | Ações protegidas |
|---|---|
| Solicitações | Consultar, criar, editar e converter pedido |
| Propostas comerciais | Elaborar, emitir, responder, enviar e consultar histórico de envios conforme a chave específica |
| Ordens de serviço | Gerir plano, atribuir, revisar, liberar, reconciliar e concluir. A recuperação de PDF exige autorização de liberação |
| Recebimento e execução | Movimentar equipamento e registrar execução |
| Certificados | Acesso próprio a cada etapa e exigências técnicas preservadas |
| Configurações da empresa | Numeração e conciliação em demonstração |

Nenhuma chave ou concessão nova. O acesso à ficha não concede acesso automático às demais ações.

## 04 · Documentos e roteiro 14757

A [migration 000062](../../../database/migrations/2026_12_21_000062_create_work_order_documents.php) vincula a saída privada da OS à revisão liberada. O modelo de demonstração recebe somente o planejamento congelado. Os hashes de entrada e do modelo são conferidos antes de vincular o PDF, com validação dos bytes no armazenamento privado. Uma falha de renderização deixa o arquivo pendente para nova tentativa. O download usa a permissão da OS. As revisões antigas sem PDF conservam a consulta. A proposta mantém seu fluxo de emissão, envio manual e links por revisão.

Para reproduzir em teste, usar o comando de captura abaixo. O teste cria dados fictícios e percorre a sequência sem enviar mensagens externas.

| Etapa observável | Desktop 1366 × 768 | Tablet 820 × 1024 | Celular 390 × 844 |
|---|---|---|---|
| 1. Conferir a proposta aceita de R$ 120,00 e a OS liberada na revisão 00 | [Abrir](liberada-1366.png) | [Abrir](liberada-820.png) | [Abrir](liberada-390.png) |
| 2. Salvar R$ 150,00 e comparar com o aceite anterior. Apenas a proposta exige revisão | [Abrir](preco-1366.png) | [Abrir](preco-820.png) | [Abrir](preco-390.png) |
| 3. Preparar, emitir e aceitar a proposta 01. Manter a OS 00 e acrescentar uma manutenção separada. Conferir o impacto nos dois documentos | [Abrir](escopo-1366.png) | [Abrir](escopo-820.png) | [Abrir](escopo-390.png) |
| 4. Emitir e aceitar a proposta 02. Confirmar que só a liberação da OS 01 altera o plano executável | [Abrir](revisada-1366.png) | [Abrir](revisada-820.png) | [Abrir](revisada-390.png) |

O navegador usa a página renderizada pelo Laravel, os recursos locais e as requisições Livewire processadas pela aplicação de teste. O script verifica cinco abas, passagem de foco com Tab, ausência do alerta de falha e largura da página. As imagens mostram a página completa. O cenário alterna entre Actions e componentes Livewire. A emissão comercial no teste de integração usa um PDF fictício. A renderização da OS usa o Chrome real.

## 05 · Compatibilidade, acesso e regressão

| Cenário | Verificação local |
|---|---|
| CA-ATD-01 e 16 | Dois processos MySQL simultâneos gravam 100 e 101. A repetição com a mesma chave retorna 102 para ambos. Simulação, colisão com série da proposta, repetição da transição e mudança de período estão no teste de integração. |
| CA-ATD-02 e 04 | Proposta direta, início da custódia e repetição do salvamento. OS direta bloqueada na configuração SEND. Com política permissiva, a ausência de justificativa é rejeitada e a chave repetida devolve a mesma OS. Ocultar o menu preserva a alocação central. |
| CA-ATD-06 a 09 | O preço alterado e revertido dispensa nova revisão. A nota interna gera pendência operacional. A edição com versão obsoleta é recusada. A proposta emitida pode ser aceita com outro preço em preparo, sem usar o valor pendente. |
| CA-ATD-12 e 13 | Acesso do laboratório comparado ao comercial e nova empresa fictícia sem acesso ao atendimento da primeira. A suíte também exercita autorização, arquivos e rotas especializadas. |
| CA-ATD-15 | Falha simulada no primeiro PDF da OS, recuperação e nova tentativa sobre a mesma saída. Conferência do SHA-256 dos bytes privados. |
| CA-ATD-19 · 14756 | Manômetro com TAG, busca, classificação, instrução técnica e projeção de impressão sem o preço aceito ou em preparo. |
| CA-ATD-19 · 14744 | Dois paquímetros em uma linha de R$ 60,00 por unidade. Total de R$ 120,00, duas entradas antes do aceite, custódia acessível na OS e duas execuções individuais da mesma linha. |

Os cenários 14756 e 14744 usam uma saída de PDF simulada para isolar o fluxo de negócio. A classificação usa o catálogo atual do sistema. RBC e RBLE nos exemplos identificam descrições fictícias, sem outorga de acreditação.

### Como reproduzir

Usar PHP 8.5, MySQL isolado de testes e Chrome local. A partir da raiz do repositório, executar em sequência.

```sh
export PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
export PDF_TEST_REDIS=true PDF_TEST_REDIS_PORT=6380
npm run build
php -d memory_limit=768M vendor/bin/phpunit tests/Feature/CustomerRequests/RequestConversionConcurrencyTest.php
CASE_SCREENSHOTS=true php -d memory_limit=768M vendor/bin/phpunit --filter test_case_
php -d memory_limit=768M vendor/bin/phpunit
```

A suíte cria os registros fictícios na base `send_test`. Evitar duas suítes usando a mesma base ao mesmo tempo. A flag de captura grava imagens neste diretório.

### Resultados e limites

- PHP 8.5.1 no Herd, módulos conferidos com `php -m`. `composer validate` e `composer check-platform-reqs --lock` concluídos com sucesso. Nenhum pacote adicionado. Build de produção dos recursos locais concluído com `npm run build`.
- `vendor/bin/phpunit tests/Unit/PermissionGroupsTest.php tests/Feature/DatabaseEnvironmentTest.php` passou com 2 testes e 6 asserções. A verificação do Pint nos 64 arquivos PHP novos ou modificados passou. `git diff --check` passou nos arquivos de implementação rastreados.
- A primeira rodada encontrou disputa de travas com uma captura paralela, uma tela carregada durante uma edição e um timeout do navegador em ProposalSharingTest. A repetição sequencial com Chrome e Redis dedicado passou com **409 testes e 6.714 asserções em 6 min 36 s**. Depois do início desta execução, foram ampliados os testes de Atendimento e ajustados a edição, a projeção da lista e o teste de navegador. Os resultados da bateria complementar estão separados abaixo.
- Para homologação com a SEND ainda faltam a conferência dos dados e objetos históricos em cópia autorizada, a série inicial, a revisão do modelo de OS, a conferência visual pelo produto e a análise crítica externa. A validação local não cobre a implantação, a assinatura técnica, a reprodução integral dos formulários FM ou a aprovação de marcas de acreditação.
- Os controles de emissão, envio, revisão operacional, registro de visita e certificação continuam nas páginas especializadas. As verificações de integração não substituem a validação manual de todos os perfis, atalhos e combinações dos 20 critérios. Em especial, não foi feita uma nova homologação completa com certificado publicado no fluxo central.

### Verificação complementar de interface

| Área | Desktop | Tablet | Celular |
|---|---|---|---|
| Fila, filtros e ação Abrir | [1366](lista-1366.png) | [820](lista-820.png) | [390](lista-390.png) |
| Edição do item na proposta | [1366](edicao-1366.png) | [820](edicao-820.png) | [390](edicao-390.png) |

Na edição, as capturas mostram a área visível da tabela. O [roteiro de navegador](../../../tests/Browser/service-cases.cjs) modifica o valor unitário, tenta navegar para Recebimento e verifica Escape, Continuar editando e Descartar e sair, incluindo uma espera de 1,2 s pela navegação e a ausência de diálogos nativos. O destino após o descarte é uma resposta simulada. As consultas das abas são verificadas em Livewire no [teste de integração](../../../tests/Feature/Proposals/CommercialIntegrationTest.php).

A bateria de sete testes de Atendimento com capturas passou com 175 asserções. O teste de navegador foi corrigido para encaminhar os POST do Livewire, aguardar o fechamento do modal e servir a resposta simulada em UTF-8. A revisão das capturas levou ao ajuste do resumo financeiro, da lista compacta e da largura do seletor de serviço na edição por celular.

**Rodada final após o ajuste móvel.** O primeiro processo de captura de `liberada` excedeu 60 segundos. A repetição do build e de `CASE_SCREENSHOTS=true php -d memory_limit=768M vendor/bin/phpunit --filter 'test_case_|RequestConversionConcurrencyTest|PermissionGroupsTest|DatabaseEnvironmentTest'` passou com **10 testes e 269 asserções** em 59,765 s. As 18 imagens representam esta rodada. Esses testes se sobrepõem aos da regressão. Os totais não devem ser somados.

### ATD-01 · Abertura de atendimento

O teste unitário [ServiceCaseEntryTest](../../../tests/Unit/ServiceCaseEntryTest.php) verifica as ações da lista com decisões de acesso simuladas. Quem pode cadastrar pedidos abre o formulário de solicitação, inclusive quando também pode elaborar propostas. Quem só elabora propostas abre o formulário comercial. Quem apenas consulta não recebe a ação de criação. Permanecem as permissões das categorias Solicitações e Propostas comerciais. A OS direta conserva a regra da empresa.

Execução local com PHP 8.5.1, sem banco de dados, de `vendor/bin/phpunit tests/Unit/ServiceCaseEntryTest.php`. Passaram 4 cenários e 10 asserções.

### Modalidade padrão e painel de itens · CA-ATD-02 e CA-ATD-03

**22/12/2026 · Rótulos na criação da solicitação.** O [teste de navegador](../../../tests/Browser/discard-changes.cjs) conferiu em 1440 e 390 px os rótulos “Laboratório (dentro da SEND)” e “Campo (fora da SEND)”, os valores originais `laboratory` e `field` e os rótulos curtos na edição. Passaram 31 testes com 81 asserções, incluindo `PlannedModeTest`, o fluxo de criação e conversão e o descarte com navegação lenta.

Conferir uma solicitação com três itens, um herdado, um manual e um serviço de modalidade fixa. Alterar o padrão e confirmar que apenas o herdado acompanha a mudança. Em **Editar**, cancelar uma troca de equipamento, conferir os dados originais e aplicar uma nova instrução. Reabrir o pedido e conferir a conversão em proposta, a revisão e o planejamento da OS sem preços. A migração 000063 adiciona campos opcionais. A conferência visual no Herd continua pendente.

**Verificação local em 21/12/2026.** O patch foi aplicado sobre a edição local de Itens solicitados. Após conferir o SQL com `--pretend`, foi executado `php artisan migrate --path=database/migrations/2026_12_21_000063_add_execution_mode_defaults.php` em `send_dev` (lote 48). A consulta ao [esquema](../../engenharia/schema.md) confirmou as seis colunas opcionais e `php artisan migrate:status` não indicou pendências.

RN-SRV-001, RN-LOC-001, RN-PRO-005/009 e RN-OS-006/007 orientam a escolha da modalidade e a preservação das revisões. Mantêm-se as permissões de **Solicitações** (`customer_requests.view`, `customer_requests.manage`, `customer_requests.convert`), **Propostas comerciais** (`proposals.manage`, `proposals.record_decision`) e **Ordens de serviço** (`work_orders.manage`, `work_orders.revise`, `work_orders.release`). Nenhuma chave nova.

Passaram `composer validate`, `composer check-platform-reqs --lock`, `npm run build`, `vendor/bin/pint --test --dirty`, Pint nos arquivos PHP novos, `node --check tests/Browser/discard-changes.cjs` e `git diff --check`. Com PHP 8.5.1, MySQL `send_test` e Chrome configurado conforme o roteiro acima, a seleção abaixo passou com **188 testes e 2.733 asserções**. O teste de navegador usa páginas renderizadas em teste e arquivos locais. A interação com o servidor Livewire é coberta pelos testes de integração. A homologação pela SEND continua pendente.

```sh
php -d memory_limit=768M vendor/bin/phpunit tests/Feature/CustomerRequests tests/Feature/Proposals tests/Feature/WorkOrders tests/Feature/Filament/FeedbackTest.php tests/Feature/Authorization/ActingModeTest.php tests/Feature/Authorization/OwnerAccessTest.php tests/Unit/ServiceCaseEntryTest.php tests/Unit/PermissionGroupsTest.php
```

### Registro anterior de Itens solicitados · CA-ATD-02 e CA-ATD-03

No [formulário de demonstração](https://send.test/app/ui-preview-atlas/customer-requests/create), selecionar o cliente e conferir a coluna **Tipo de equipamento** entre **Equipamento** e **Qtd.**. O pedido admite texto livre, escolha do tipo ou seleção de equipamento cadastrado. Os dados técnicos e as instruções ficam na linha do item. A consulta conserva a identificação salva e mostra os dados informados abaixo da linha. O botão **Detalhes** permanece no editor de propostas.

- [Testes de solicitações](../../../tests/Feature/CustomerRequests) cobrem seleção, troca cancelada, versões, correção de erros por item, histórico, preços, isolamento e conversão. A precificação preserva o tipo original. Quando necessário, o tipo escolhido para gerar a proposta vale só para ela.
- [Teste de navegador](../../../tests/Browser/discard-changes.cjs) com [páginas de teste autenticadas](../../../tests/Feature/Filament/FeedbackTest.php) confere o item fictício **Manômetro digital**, a ausência do painel, a navegação por teclado e o descarte com navegação lenta. A edição é verificada em 1440, 1366, 1280, 820 e 390 px. A criação e a consulta são verificadas em 1440 e 390 px. O Chrome recebe HTML estático, sem servidor Livewire. A gravação e as validações são exercitadas pelos testes de integração.
- RN-TEN-002/003 e RN-ACL-001/006 permanecem sob as políticas existentes. Em **Solicitações**, a consulta usa `customer_requests.view`, o rascunho usa `customer_requests.manage` e a conversão exige `customer_requests.convert` e criação de proposta. Em **Propostas comerciais**, `proposals.manage` mantém o acesso a preços. Sem novas permissões ou migrações.

Verificação local em PHP 8.5.1, MySQL `send_test` e Chrome instalado, com `PDF_CHROME_PATH` conforme o roteiro acima. Passaram `composer validate`, `composer check-platform-reqs --lock`, `npm run build`, `vendor/bin/pint --test --dirty` e `git diff --check`. A seleção abaixo passou com 43 testes e 704 asserções. A homologação pela SEND permanece pendente.

```sh
php -d memory_limit=768M vendor/bin/phpunit tests/Feature/CustomerRequests tests/Unit/ServiceCaseEntryTest.php tests/Unit/PermissionGroupsTest.php tests/Feature/Filament/FeedbackTest.php tests/Feature/Proposals/CommercialIntegrationTest.php tests/Feature/Authorization/ActingModeTest.php --filter 'CustomerRequests|ServiceCaseEntryTest|PermissionGroupsTest|test_discard_confirmation_remains_valid_during_slow_browser_navigation|test_case_direct_proposal_receipt_and_ui|test_mode_replaces_even_attached_grants'
```

## Menu lateral do Atendimento

**22/12/2026 · ATD-03, CA-ATD-03, 12, 13, 17 e 18, UX-16.** A ficha e os editores vinculados fornecem ao menu nativo do Filament somente os links autorizados para a requisição. A área selecionada acompanha `aba`. A consulta reúne os atalhos em **Ações**. Salvar e Cancelar ficam no formulário. A listagem e os editores fora desse contexto mantêm o menu empresarial.

| Tela | Desktop | Tablet | Celular |
|---|---|---|---|
| Menu aberto | [Ficha](menu-lateral/liberada-1366.png) | [Menu](menu-lateral/menu-820.png) | [Menu](menu-lateral/menu-390.png) |
| Ficha | [OS liberada](menu-lateral/liberada-1366.png) | [OS liberada](menu-lateral/liberada-820.png) | [OS liberada](menu-lateral/liberada-390.png) |
| Edição | [Formulário](menu-lateral/edicao-1366.png) | [Formulário](menu-lateral/edicao-820.png) | [Formulário](menu-lateral/edicao-390.png) |
| Alerta de revisão | [Escopo](menu-lateral/escopo-1366.png) | [Escopo](menu-lateral/escopo-820.png) | [Escopo](menu-lateral/escopo-390.png) |
| Lista | [Atendimentos](menu-lateral/lista-1366.png) | [Atendimentos](menu-lateral/lista-820.png) | [Atendimentos](menu-lateral/lista-390.png) |

**Acesso.** Mantidas as categorias Solicitações (consulta, edição e conversão), Propostas comerciais (consulta, gestão e decisão), Ordens de serviço (consulta, planejamento e revisão), Recebimento e execução (custódia e execução) e Certificados (acesso aos documentos). A seleção de áreas usa `CaseAccess`, os links de ação mantêm os Gates e as Policies existentes e os destinos revalidam o acesso. Nenhuma alteração no catálogo, nas atribuições ou no banco.

**Ambiente.** PHP 8.5.1 do Herd, MySQL 8.4 em `send_test` e Chrome local com Puppeteer. Dados fictícios. O navegador usa HTML renderizado pela aplicação com as chamadas Livewire encaminhadas ao teste. A navegação lenta tem destino simulado. Os testes HTTP conferem o conteúdo das páginas e o link de retorno com estado da lista. A homologação interativa pela SEND continua pendente.

**Resultado local.** Passaram 65 testes com 955 asserções em 2 min 21,762 s. O teste de navegador conferiu as cinco áreas do cenário 14757, o destaque, a ordem de foco, a abertura e o fechamento do menu móvel e a saída com ou sem alterações. Escape e **Continuar editando** preservaram o valor informado. O descarte permitiu a navegação lenta com uma única confirmação. Os testes de acesso incluíram perfil de execução, empresa diferente e edição com navegação centralizada desativada. Foram geradas 20 capturas em pasta própria.

```sh
export PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
CASE_SCREENSHOTS=true php -d memory_limit=768M vendor/bin/phpunit \
  tests/Feature/Proposals/CommercialIntegrationTest.php \
  tests/Feature/Filament/{ShellAccessTest,FeedbackTest}.php \
  tests/Feature/Authorization/{ActingModeTest,OwnerAccessTest}.php \
  tests/Unit/{PermissionGroupsTest,ServiceCaseEntryTest}.php
```

Também passaram `composer validate`, `composer check-platform-reqs --lock`, `npm run build`, `vendor/bin/pint --test --dirty`, o Pint do novo componente de navegação e `git diff --check`.

## Largura das prévias

23/12/2026 · CA-ATD-17, RN-PRO-005 e RN-OS-002/005/007. Em **Proposta → Visualizar** e **Ordem de serviço**, a folha ocupa toda a largura útil da ficha. O limite anterior de 62 rem foi removido. A altura acompanha a largura na proporção A4. A paginação é feita no tamanho original antes do ajuste de escala.

| Prévia | Monitor amplo | Computador | Tablet | Celular |
| --- | --- | --- | --- | --- |
| Proposta | [1920 px](largura-previas/proposta-1920.png) | [1366 px](largura-previas/proposta-1366.png) | [820 px](largura-previas/proposta-820.png) | [390 px](largura-previas/proposta-390.png) |
| OS liberada | [1920 px](largura-previas/os-liberada-1920.png) | [1366 px](largura-previas/os-liberada-1366.png) | [820 px](largura-previas/os-liberada-820.png) | [390 px](largura-previas/os-liberada-390.png) |

O [teste no navegador](../../../tests/Browser/service-cases.cjs) compara a largura da prévia com a área útil da ficha e a de cada folha com o espaço interno da prévia. A tolerância é de 1 px para arredondamento. A OS permite **Ampliar** também em monitor amplo. **Ajustar à largura** volta a exibir a folha sem rolagem horizontal. A apresentação usa as mesmas permissões de consulta, sem alterações na emissão, nas revisões ou nos arquivos.

**Verificação local.** O build Vite passou. No PHP 8.5.1, com Chrome e as capturas de proposta e OS habilitadas, passaram cinco dos seis testes de `test_case_(proposal|order)_sheet_` em `CommercialIntegrationTest` na primeira execução. Uma disputa por bloqueios no MySQL de testes interrompeu a criação do rascunho de textos longos. O teste passou isoladamente com 10 asserções. Os dois cenários de `ProposalSheetTest` passaram com 90 asserções, incluindo a conferência dos PDFs A4 de uma e duas páginas.

## Revisão comercial na faixa da proposta

**23/12/2026 · RN-PRO-005 e CA-ATD-17.** A [prévia e o PDF v6](../../../resources/views/pdf/proposal-page-v6.blade.php) mostram a revisão comercial na faixa FM-COM-001, sem repetir o número ao lado do título. A OS conserva seu próprio modelo. O código FM-COM-001 aguarda confirmação com o cliente.

A execução final de `ProposalSheetTest`, do cenário de nova revisão de `ProposalIssuanceTest` e da prévia paginada de `CommercialIntegrationTest` passou com quatro testes e 205 asserções. A extração com `pdftotext` confirmou **Rev. 00** e **Rev. 01** em dois PDFs do mesmo número de proposta. O primeiro arquivo foi preservado. O Chrome verificou o indicador de revisão e a sequência de folhas em 1366, 820 e 390 px. Também passaram Pint, `node --check tests/Browser/service-cases.cjs`, `npm run build` e `git diff --check`.

[Proposta em duas folhas no desktop](revisao-comercial/proposta-longa-1366.png) · [Celular](revisao-comercial/proposta-longa-390.png)

## Paginação da proposta

**23/12/2026 · CA-ATD-17.** A [verificação no Chrome](../../../tests/Browser/service-cases.cjs) confere o indicador de todas as folhas, inclusive quando o texto de um item ou do escopo ocupa mais de uma página. O [teste da proposta emitida](../../../tests/Feature/Proposals/ProposalSheetTest.php) extrai o texto do PDF por página com `pdftotext` e verifica a posição e o total em cada uma. Uma folha recebe **Folha 1/1**. Duas recebem **Folha 1/2** e **Folha 2/2**.

Com `PROPOSAL_SHEET_SCREENSHOTS=1`, passaram os dois casos de `ProposalSheetTest` e os cenários de 13 itens e de texto extenso de `CommercialIntegrationTest` em 1366, 820 e 390 px. Foram quatro testes e 141 asserções nas duas execuções locais, com PHP 8.5.1, MySQL de testes e Chrome.

## Folha da proposta no atendimento

Verificação local de 22/12/2026 · ATD-03, CA-ATD-17 e RN-PRO-001/003/004/005. A área **Proposta** abre **Informações** durante a preparação e **Visualizar** após a emissão ou em acesso de consulta. O código FM-COM-001 e a revisão 07 identificam o formulário de referência. O selo acima da folha indica o estado da proposta. O PDF oficial e os arquivos já emitidos continuam no fluxo original.

| Cenário fictício | Desktop | Tablet | Celular |
|---|---|---|---|
| Informações | [1366 px](abas-proposta/proposta-informacoes-1366.png) | [820 px](abas-proposta/proposta-informacoes-820.png) | [390 px](abas-proposta/proposta-informacoes-390.png) |
| Equipamentos e serviços | [1366 px](abas-proposta/proposta-itens-1366.png) | [820 px](abas-proposta/proposta-itens-820.png) | [390 px](abas-proposta/proposta-itens-390.png) |
| Painel de edição | [1366 px](abas-proposta/proposta-editar-1366.png) | [820 px](abas-proposta/proposta-editar-820.png) | [390 px](abas-proposta/proposta-editar-390.png) |
| Dados pendentes | [1366 px](abas-proposta/confirmacao-1366.png) | [820 px](abas-proposta/confirmacao-820.png) | [390 px](abas-proposta/confirmacao-390.png) |
| Visualizar | [1366 px](abas-proposta/proposta-1366.png) | [820 px](abas-proposta/proposta-820.png) | [390 px](abas-proposta/proposta-390.png) |
| Treze itens | [1366 px](abas-proposta/proposta-longa-1366.png) | [820 px](abas-proposta/proposta-longa-820.png) | [390 px](abas-proposta/proposta-longa-390.png) |
| Navegação | [Ficha](proposta/liberada-1366.png) | [Menu](proposta/menu-820.png) | [Menu](proposta/menu-390.png) |

### Dados na tela

A folha considera primeiro as alterações comerciais salvas, depois o rascunho ou a revisão vigente. Antes da proposta, utiliza a solicitação autorizada. A apresentação usa os cadastros atuais e pode divergir de um documento histórico.

| Campo | Origem |
|---|---|
| Emitente | Logo privada da empresa, razão social, endereço com CEP, CNPJ, e-mail e telefone. |
| Número e datas | Referência da proposta ou do atendimento, data de emissão, validade e ordem de compra quando disponíveis. |
| Cliente e solicitante | Nome do cliente em ambos, conforme a referência. CPF ou CNPJ do cliente. Nome do contato selecionado, telefone e e-mail do contato com alternativa nos dados do cliente. |
| Itens | Ordem, quantidade, descrição, TAG, instruções, notas, local em campo, classificação cadastrada, preço, desconto e total. A tela preserva a classificação do serviço. |
| Condições | Escopo técnico, responsabilidades aplicáveis, condições gerais configuradas pela empresa, entrega, frete, pagamento, faturamento, condições comerciais e observações. |
| Sem valor automático | Inscrição estadual, site, segundo telefone do emitente e responsável pela análise crítica. Conferência, autorização, assinatura e retirada permanecem sem marcações. |

**Acesso e ação.** Em Solicitações, a consulta exige `customer_requests.view`. A preparação usa `customer_requests.convert` com permissão para criar proposta e a edição do pedido usa `customer_requests.manage`. Em Propostas comerciais, `proposals.manage` ou `proposals.record_decision` permitem a consulta conforme a Policy. Apenas a gestão permite emitir pelo Gate `issue`. Nenhuma permissão nova. Antes do rascunho, **Gerar proposta** conduz a **Informações** quando a conversão é permitida. A conversão acontece ao salvar o rascunho. Em rascunho apto, a confirmação usa a mesma ação de emissão. Uma revisão emitida permanece preservada.

**Equipamentos e serviços.** A tabela compacta e o painel lateral são compartilhados entre **Itens** e **Proposta → Informações**. Na proposta, a quantidade, o valor unitário e o desconto integram o estado do formulário. **Aplicar** fecha o painel e atualiza os totais. **Salvar rascunho**, **Salvar alterações** e **Salvar e visualizar** mantêm o fluxo de gravação e revisão. Em **Itens**, **Salvar item** persiste a linha individualmente. As permissões e os vínculos com a solicitação permanecem os mesmos.

No Chrome, duas unidades a R$ 15,50 deram R$ 31,00. Ao aplicar um desconto de R$ 1,00 no painel da proposta, a linha e o resumo financeiro passaram a mostrar R$ 30,00. O teste de integração também conferiu que a quantidade, o desconto, a exclusão e o prazo de pagamento só chegam ao rascunho após salvar o formulário. A regressão do atendimento passou com 15 testes e 543 asserções. Nas duas abas, o teste de navegador verificou que a coluna Ações permanece dentro da tela e tem fundo opaco em 390, 820 e 1366 px.

**Largura das abas.** A barra acompanha as bordas da ficha em **Informações** e **Visualizar**. Na verificação anterior a folha ainda tinha o limite de 62 rem, removido no [ajuste das prévias](#largura-das-prévias). Na medição local do Chrome, a barra ocupou 1616 px nas duas abas em uma tela de 1920 px e 1062 px em uma tela de 1366 px. Antes do ajuste, a barra de **Visualizar** ficava com 992 px nas duas telas. A verificação de 320 a 1920 px cobriu dez larguras sem rolagem horizontal da página ou da barra. O teste de navegador compara as bordas das abas com as da ficha.

**Verificação das abas.** No Chrome local, a troca para **Visualizar** sem mudanças foi direta. Com alterações, Escape e **Continuar editando** preservaram os campos. A tentativa de salvar sem serviço manteve o formulário e exibiu a validação. O descarte levou à folha sem segundo aviso. Foram conferidos a geometria A4, o ajuste à largura sem **Ampliar**, a paginação e os textos extensos. A ampliação da OS foi verificada separadamente. As capturas usam dados fictícios. A ação de emissão na ficha usa um renderizador simulado no teste.

**Integração.** A preparação, a edição do rascunho e a alteração após emissão reutilizam o formulário e a tabela comercial. O teste de **Salvar e visualizar** verifica o destino, a conversão somente na primeira gravação válida e a manutenção da revisão emitida após a confirmação de impacto. O perfil com permissão apenas de decisão vê a folha mesmo se pedir a aba de edição pela URL. O botão de emissão fica oculto. Na rodada de 62 testes de integração comercial e feedback, um teste ainda esperava a folha como primeira aba durante a revisão. Após atualizar a expectativa, a reexecução dos 10 cenários de ficha, proposta e OS passou com 399 asserções.

```sh
export PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
CASE_SCREENSHOTS=true PROPOSAL_SHEET_SCREENSHOTS=true php -d memory_limit=768M vendor/bin/phpunit \
  --filter 'test_case_|ServiceCaseEntryTest|PermissionGroupsTest|ShellAccessTest|SaveAndGenerateProposalTest' \
  tests/Feature/Proposals/CommercialIntegrationTest.php \
  tests/Feature/CustomerRequests/SaveAndGenerateProposalTest.php tests/Feature/Filament/ShellAccessTest.php \
  tests/Unit/{PermissionGroupsTest,ServiceCaseEntryTest}.php
```

A execução mais ampla em PHP 8.5.1 e MySQL passou em 95 testes com 1.691 asserções. Há sobreposição com o conjunto anterior. Também passaram `npm run build`, `vendor/bin/pint --test --dirty`, o Pint dos três componentes novos em `app/Filament/Support`, `node --check tests/Browser/service-cases.cjs` e `git diff --check`.

```sh
php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Proposals/ \
  tests/Feature/CustomerRequests/SaveAndGenerateProposalTest.php tests/Feature/Filament/ShellAccessTest.php \
  tests/Unit/{PermissionGroupsTest,ServiceCaseEntryTest}.php
```

## Folha da ordem de serviço no atendimento

Verificação local de 22/12/2026 · ATD-03, CA-ATD-17, RN-OS-002/005/007 e RN-NUM-006. A página `?aba=os` reproduz a folha FM-COM-002, rev. 07. O selo acima do documento identifica a prévia ou a revisão operacional. A referência do atendimento aparece antes da numeração da OS. A consulta preserva o modelo de emissão e os arquivos oficiais existentes.

| Cenário fictício | Desktop | Tablet | Celular |
|---|---|---|---|
| Aprovação pendente | [1366 px](os/os-pendente-1366.png) | [820 px](os/os-pendente-820.png) | [390 px](os/os-pendente-390.png) |
| Rascunho apto | [1366 px](os/os-rascunho-1366.png) | [820 px](os/os-rascunho-820.png) | [390 px](os/os-rascunho-390.png) |
| OS liberada | [1366 px](os/os-liberada-1366.png) | [820 px](os/os-liberada-820.png) | [390 px](os/os-liberada-390.png) |
| 21 itens | [1366 px](os/os-longa-1366.png) | [820 px](os/os-longa-820.png) | [390 px](os/os-longa-390.png) |

### Dados e acesso

- Antes do aceite, a folha usa os dados operacionais salvos na proposta acessível ou, na sua ausência, na solicitação autorizada. O primeiro aceite cria o rascunho. Na liberação, a tela passa a usar o planejamento preservado da revisão vigente, mesmo que exista outro rascunho.
- A empresa fornece logotipo, dados fiscais, endereço e contato. O cliente fornece nome, CPF ou CNPJ, endereço e contato. O solicitante repete o nome do cliente conforme o exemplo. A data de entrada usa a abertura do atendimento no fuso da empresa. A previsão de entrega vem da OS. A autorização usa o aceite aplicado ou a autorização da revisão liberada.
- A tabela identifica serviço, quantidade, classificação, instrumento, TAG, faixa, pontos e instruções conforme os dados disponíveis. Locais distintos são indicados por item. A folha omite preços e condições comerciais. A análise crítica é externa e as linhas de conclusão ficam em branco.
- A prévia exige acesso à origem em Solicitações ou Propostas comerciais e ao rascunho pela Policy de OS. A consulta de uma OS existente usa a mesma autorização da ficha. Na categoria Ordens de serviço, `work_orders.manage` permite completar o planejamento. **Gerar OS** exige `work_orders.release`, rascunho inicial apto e confirmação. Nenhuma permissão nova.
- **Gerar OS** usa a ação de liberação existente, com conferência da versão do planejamento, validações da autorização e geração do PDF após a transação. A operação volta à folha da OS. Revisões e eventuais novas tentativas de gerar o arquivo pendente permanecem em **Documentos**.

### Verificação local

Com PHP 8.5.1, MySQL de testes e Chrome, o teste da ficha verifica que a consulta antecipada preserva os contadores de OS e documentos, um rascunho incompleto fica bloqueado e uma edição concorrente impede a confirmação com dados antigos. Após a liberação, o teste verifica a gravação do arquivo com o renderizador de OS real. A proposta de origem usa PDF simulado. Os testes de acesso abrangem usuário comercial sem acesso a rascunhos de OS, planejador sem liberação, técnico com acesso à revisão liberada e outra empresa.

O navegador compara as posições da faixa, tabela e observações com a referência A4 e confere a paginação de 21 itens, a ampliação, o estado do botão, a abertura da confirmação e o fechamento com Escape. As capturas são de dados fictícios. A conferência visual da SEND continua pendente.

```sh
export PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
CASE_CAPTURE_DIR=docs/evidencias/DEV-ATD/os CASE_SCREENSHOTS=true \
  PROPOSAL_SHEET_SCREENSHOTS=true ORDER_SHEET_SCREENSHOTS=true \
  php -d memory_limit=768M vendor/bin/phpunit \
  tests/Feature/Proposals/CommercialIntegrationTest.php tests/Feature/WorkOrders/WorkOrderTest.php \
  tests/Feature/Filament/ShellAccessTest.php tests/Unit/{ServiceCaseEntryTest,PermissionGroupsTest}.php
```

Passaram 68 testes com 1.161 asserções. A segunda execução das duas folhas com o filtro `test_case_(order|proposal)_sheet` passou em 6 testes com 136 asserções, já incluídos no conjunto maior. Passaram também `composer validate`, `composer check-platform-reqs --lock`, `npm run build`, `vendor/bin/pint --test --dirty`, Pint dos componentes novos, `node --check tests/Browser/service-cases.cjs` e `git diff --check`.

## OS diretas na demonstração Atlas

22/12/2026 · RN-OS-002 e RN-OS-010. Na demonstração local `ui-preview-atlas` com prévia ativa e exigência de proposta aprovada, o recurso **Atendimentos** exclui as fichas vinculadas a uma OS de origem `direct`. O recorte abrange lista, pesquisa, filtros e abertura pelo endereço da ficha. Desativar a exigência de aprovação restaura a consulta. As demais empresas e o acesso autorizado ao histórico original de OS permanecem inalterados. Nenhuma mudança em permissões, dados, arquivos ou sequências.

Conferência local pela consulta do painel com o perfil de demonstração da Atlas. Das 30 fichas, saíram as 18 de OS direta, incluindo a 1012. Havia 16 liberadas e 14 com execuções. Permaneceram 12 fichas, sendo 6 de propostas diretas, 2 de propostas vindas de solicitações e 4 de solicitações sem proposta. Nenhuma OS direta na consulta final. O recurso deixou de localizar a ficha de ID 30. O teste de integração também verifica que o histórico permanece, que a busca respeita o recorte e que uma empresa fora da demonstração conserva as fichas.

Passaram 28 testes com 410 asserções em PHP 8.5.1 e MySQL, além do Pint dos arquivos PHP alterados e de `git diff --check`.

```sh
php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php \
  tests/Feature/Filament/ShellAccessTest.php tests/Unit/ServiceCaseEntryTest.php \
  --filter 'test_case_|ShellAccessTest|ServiceCaseEntryTest'
```

## Itens na lateral do atendimento

22/12/2026 · ATD-03, ATD-04, CA-ATD-17 e UX-16. **Atendimento** mantém os dados do cliente e do solicitante e os resumos autorizados. O bloco **Equipamentos e serviços** passou para **Itens** (`?aba=itens`), entre Atendimento e Proposta. A edição permanece no formulário existente. O perfil técnico continua sem preços. A mudança reutiliza a consulta de solicitações, propostas e ordens de serviço da ficha, sem novas permissões ou mudanças de banco.

| Área | Desktop | Tablet | Celular |
|---|---|---|---|
| Atendimento | [1366 px](itens/liberada-1366.png) | [820 px](itens/liberada-820.png) | [390 px](itens/liberada-390.png) |
| Itens | [1366 px](itens/itens-1366.png) | [820 px](itens/itens-820.png) | [390 px](itens/itens-390.png) |
| Menu | [Ficha](itens/liberada-1366.png) | [820 px](itens/menu-820.png) | [390 px](itens/menu-390.png) |

As capturas usam dados fictícios. A consulta local da Atlas confirmou **Itens** como segunda opção nos atendimentos 1005 e 1006. Os testes verificam a ordem na lateral, a separação dos blocos, as instruções, os valores em elaboração, o acesso sem preços e a confirmação de saída ao selecionar **Itens** com alterações pendentes.

```sh
export PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
CASE_SCREENSHOTS=true CASE_CAPTURE_DIR=docs/evidencias/DEV-ATD/itens \
  php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php \
  tests/Feature/Filament/ShellAccessTest.php tests/Unit/ServiceCaseEntryTest.php \
  --filter 'test_case_|ShellAccessTest|ServiceCaseEntryTest'
```

Passaram 28 testes com 490 asserções no PHP 8.5.1 com MySQL e Chrome local. Também passaram `npm run build`, `vendor/bin/pint --test --dirty`, Pint do componente de navegação, `node --check tests/Browser/service-cases.cjs` e `git diff --check`.

## Edição por bloco e por aba

**22/12/2026 · ATD-03/04, CA-ATD-03, UX-16, RN-PRO-005, RN-OS-006/007.** Esta etapa substitui o grupo **Ações** das capturas anteriores. A lateral serve para navegar. Cada bloco editável traz **Editar** junto ao título. A tela de edição preserva os campos, as validações e a confirmação de descarte. O foco vai à seção correspondente de solicitante, itens ou condições comerciais. Salvar e cancelar retornam à aba de origem. A edição de planejamento após a liberação mantém o painel lateral do bloco operacional.

| Dados fictícios em Chrome local | Computador | Tablet | Celular |
|---|---|---|---|
| Atendimento | [1366 px](edicao-contextual/liberada-1366.png) | [820 px](edicao-contextual/liberada-820.png) | [390 px](edicao-contextual/liberada-390.png) |
| Itens | [1366 px](edicao-contextual/itens-1366.png) | [820 px](edicao-contextual/itens-820.png) | [390 px](edicao-contextual/itens-390.png) |
| Formulário de itens | [1366 px](edicao-contextual/edicao-1366.png) | [820 px](edicao-contextual/edicao-820.png) | [390 px](edicao-contextual/edicao-390.png) |
| Proposta | [1366 px](edicao-contextual/proposta-1366.png) | [820 px](edicao-contextual/proposta-820.png) | [390 px](edicao-contextual/proposta-390.png) |
| OS em rascunho | [1366 px](edicao-contextual/os-rascunho-1366.png) | [820 px](edicao-contextual/os-rascunho-820.png) | [390 px](edicao-contextual/os-rascunho-390.png) |

As permissões e as validações permanecem no servidor. Em **Solicitações**, `customer_requests.manage` permite editar o rascunho. Após encaminhar, a preparação comercial dos itens usa `customer_requests.convert` com `proposals.manage` e mantém o solicitante bloqueado. Em **Propostas comerciais**, `proposals.manage` permite editar o rascunho ou preparar alterações para revisão preservando a proposta emitida. Em **Ordens de serviço**, `work_orders.manage` permite editar o rascunho inicial e `work_orders.revise` permite ajustar o planejamento nos estados autorizados. A [prévia](edicao-contextual/os-pendente-390.png) e a [OS liberada](edicao-contextual/os-liberada-390.png) permanecem em consulta. Sem permissões novas ou mudanças no banco.

```sh
export PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
CASE_CAPTURE_DIR=docs/evidencias/DEV-ATD/edicao-contextual CASE_SCREENSHOTS=true \
  PROPOSAL_SHEET_SCREENSHOTS=true ORDER_SHEET_SCREENSHOTS=true \
  php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php \
  tests/Feature/WorkOrders/WorkOrderTest.php tests/Feature/Filament/ShellAccessTest.php \
  tests/Feature/CustomerRequests/SaveAndGenerateProposalTest.php tests/Feature/CustomerRequests/CustomerRequestTest.php \
  tests/Unit/ServiceCaseEntryTest.php tests/Unit/PermissionGroupsTest.php
```

Passaram 97 testes com 1.716 asserções no PHP 8.5.1 com MySQL e Chrome local. A verificação incluiu os acessos permitidos e restritos, a exibição do contato e do local em elaboração, o retorno à aba Itens, a navegação por teclado e a confirmação única de descarte. Também passaram `npm run build`, `vendor/bin/pint --test --dirty`, Pint de `CaseNavigation` e `EditsServiceCase`, `node --check tests/Browser/service-cases.cjs` e `git diff --check`.

## Pedido e anexos na ficha

**22/12/2026 · ATD-03/04, CA-ATD-03, UX-16 e RN-POR-006.** A aba Atendimento abre os blocos disponíveis com recolhimento manual. A solicitação tem um bloco Anexos após Cliente e solicitante. O arquivo fica vinculado ao pedido. A ficha mostra a lista atualizada após o envio e mantém o histórico de anexação, encaminhamento e cancelamento. O menu de três pontos do pedido permite cancelar com justificativa.

| Cenário em Chrome com registros fictícios | Computador | Tablet | Celular |
|---|---|---|---|
| Pedido em rascunho com anexo | [1366 px](anexos/pedido-1366.png) | [820 px](anexos/pedido-820.png) | [390 px](anexos/pedido-390.png) |
| Painel de envio | [1366 px](anexos/anexar-1366.png) | [820 px](anexos/anexar-820.png) | [390 px](anexos/anexar-390.png) |
| Blocos abertos com OS liberada | [1366 px](anexos/liberada-1366.png) | [820 px](anexos/liberada-820.png) | [390 px](anexos/liberada-390.png) |

Em **Solicitações**, `customer_requests.view` controla a consulta e o download privado. `customer_requests.manage` permite anexar e encaminhar no rascunho e cancelar nos estados autorizados. **Preparar proposta** continua exigindo `customer_requests.convert` e `proposals.manage`. A versão da solicitação é atualizada na ficha após anexar e permanece separada da versão do atendimento. A implementação compartilha as ações com a consulta legada e preserva as regras de acesso e armazenamento.

Na Atlas local, a consulta do atendimento 1007 como proprietário retornou HTTP 200 com lista vazia, ações de rascunho e nenhuma seção recolhida. A aba Documentos mostrou a mensagem de lista vazia. As duas consultas estavam sem atalhos para o pedido. A página de criação manteve os dois blocos condicionados à escolha do cliente. A tela legada da solicitação 1 permaneceu acessível. A conferência local não alterou o pedido.

```sh
export PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
CASE_CAPTURE_DIR=docs/evidencias/DEV-ATD/anexos CASE_SCREENSHOTS=true \
  php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php \
  tests/Feature/WorkOrders/WorkOrderTest.php tests/Feature/Filament/ShellAccessTest.php \
  tests/Feature/CustomerRequests/SaveAndGenerateProposalTest.php tests/Feature/CustomerRequests/CustomerRequestTest.php \
  tests/Unit/ServiceCaseEntryTest.php tests/Unit/PermissionGroupsTest.php tests/Feature/Files/PrivateFilesTest.php
```

Passaram 105 testes com 1.819 asserções em PHP 8.5.1, MySQL e Chrome local. A suíte verificou envio válido e inválido, download privado, isolamento entre empresas, perfis restritos, versão desatualizada, encaminhamento, cancelamento com justificativa, histórico e abertura dos blocos. O navegador verificou o recolhimento por teclado e a abertura e dispensa dos três diálogos. Também passaram `npm run build`, `vendor/bin/pint --test --dirty`, Pint de `HandlesRequestActions`, `node --check tests/Browser/service-cases.cjs` e `git diff --check`.

## Tabela da aba Itens

Verificação local de 22/12/2026 para ATD-03, ATD-04, CA-ATD-03 e UX-16. Dados fictícios em banco de testes. O Atendimento salvo concentra a tabela na aba **Itens**. O painel usa os campos e as validações da origem. Os formulários de criação permanecem independentes.

| Largura | Solicitação | Alteração na linha | Painel do item | Proposta emitida |
|---|---|---|---|---|
| 1366 px | [Tabela](tabela-itens/itens-pedido-1366.png) | [Salvar](tabela-itens/itens-pedido-salvar-1366.png) | [Editar](tabela-itens/itens-pedido-editar-1366.png) | [Tabela](tabela-itens/itens-1366.png) |
| 820 px | [Tabela](tabela-itens/itens-pedido-820.png) | [Salvar](tabela-itens/itens-pedido-salvar-820.png) | [Editar](tabela-itens/itens-pedido-editar-820.png) | [Tabela](tabela-itens/itens-820.png) |
| 390 px | [Tabela](tabela-itens/itens-pedido-390.png) | [Salvar](tabela-itens/itens-pedido-salvar-390.png) | [Editar](tabela-itens/itens-pedido-editar-390.png) | [Tabela](tabela-itens/itens-390.png) |

Permissões reutilizadas em **Solicitações** (`customer_requests.view`, `customer_requests.manage`, `customer_requests.convert`), **Propostas comerciais** (`proposals.manage`) e **Ordens de serviço** (`work_orders.manage`). O servidor confere o registro vinculado, a etapa, a autorização e a versão. O perfil restrito à conversão mantém o ajuste comercial de serviço, modalidade e valor. Para o gestor da solicitação, consultar [Edição e revisões](#edição-e-revisões). A alteração de uma proposta emitida fica pendente de revisão. A tabela da OS não apresenta valores comerciais.

```sh
export PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
CASE_CAPTURE_DIR=docs/evidencias/DEV-ATD/tabela-itens CASE_ITEM_SCREENSHOTS=true \
  php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php \
  tests/Feature/WorkOrders/WorkOrderTest.php tests/Feature/Filament/ShellAccessTest.php \
  tests/Feature/CustomerRequests/SaveAndGenerateProposalTest.php tests/Feature/CustomerRequests/CustomerRequestTest.php \
  tests/Unit/ServiceCaseEntryTest.php tests/Unit/PermissionGroupsTest.php tests/Feature/Files/PrivateFilesTest.php \
  tests/Feature/CustomerRequests/PlannedModeTest.php tests/Feature/CustomerRequests/RequestEquipmentTest.php \
  tests/Feature/Filament/FeedbackTest.php
```

A regressão local passou com 155 testes e 2.133 asserções em PHP 8.5.1, MySQL e Chrome. O teste do navegador abre o resumo, verifica a linha única e o painel, edita o valor na tabela e no painel e confere os totais. A navegação com alterações pendentes verifica Escape, **Continuar editando** e descarte com carregamento lento. A interface mantém a quantidade original após o encaminhamento. O perfil de consulta não recebe controles de edição. A suíte inclui os fluxos de criação, encaminhamento, propostas, planejamento de OS e permissões.

Após ajustar a indicação de serviço ausente e a vírgula decimal e ampliar a cobertura de acesso, a verificação específica da aba usa o mesmo ambiente e o comando abaixo.

```sh
CASE_CAPTURE_DIR=docs/evidencias/DEV-ATD/tabela-itens CASE_ITEM_SCREENSHOTS=true \
  php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php \
  --filter 'test_case_(items_|sidebar_|shared_number)'
```

Passaram os 8 testes específicos com 358 asserções. Foram verificados o salvamento individual, a preservação das mudanças em outras linhas, o erro de quantidade, a concorrência e a recusa de gravação integral, troca de identificador e acesso de outra empresa. Também passaram Pint, `npm run build`, `node --check tests/Browser/service-cases.cjs` e `git diff --check`. A validação visual com a SEND continua pendente.

## Edição e revisões

**22/12/2026 · ATD-04, ATD-07, ATD-08, CA-ATD-07, RN-PRO-005–009 e RN-OS-010.** Validação local em PHP 8.5.1, MySQL e Chrome. A migração aditiva 000064 consta em `send_dev` e `send_test`. A consulta HTTP local à aba Itens do #1008 com o perfil proprietário retornou 200. A quantidade estava habilitada e o preço indicava **Defina o serviço**. A consulta não salvou alterações na ficha.

| Área de permissões | Escopo verificado |
|---|---|
| Solicitações | `customer_requests.view` e `customer_requests.manage` permitem ajustar dados e itens em **Aguardando proposta** na ficha sem proposta ou OS. O acesso apenas à conversão com `customer_requests.convert` e permissão comercial mantém o escopo de precificação. |
| Propostas comerciais | `proposals.manage` protege os valores e a edição comercial. A alteração de preço isolada preserva a OS. Alterar o escopo de uma OS já liberada exige novo aceite e aplicação do escopo. |
| Ordens de serviço | O acompanhamento interno respeita `work_orders.manage` no rascunho ou `work_orders.revise` na OS aberta ou em execução. Atribuir responsável exige também a autorização de atribuição, com `work_orders.manage` e `work_orders.assign`. O planejamento impresso exige revisão após a liberação. |

Nenhuma chave nova. Os testes verificam o cliente imutável, o equipamento de outro cliente, a atribuição de outra empresa, as permissões restritas, a reversão da alteração, o cancelamento da confirmação, a exclusão com uma confirmação e a preservação das revisões oficiais. O responsável e a data exclusivos da ficha são auditados separadamente.

A regressão local passou com 179 testes e 2.782 asserções. Após integrar as correções da solicitação à ação **Salvar e gerar proposta**, passaram 11 testes com 173 asserções, inclusive a reversão da gravação em caso de falha na conversão. Os conjuntos têm testes em comum.

```sh
export PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php \
  tests/Feature/WorkOrders/WorkOrderTest.php \
  tests/Feature/Filament/ShellAccessTest.php \
  tests/Feature/CustomerRequests/SaveAndGenerateProposalTest.php \
  tests/Feature/CustomerRequests/CustomerRequestTest.php \
  tests/Unit/{ServiceCaseEntryTest,PermissionGroupsTest}.php \
  tests/Feature/Files/PrivateFilesTest.php \
  tests/Feature/CustomerRequests/PlannedModeTest.php \
  tests/Feature/CustomerRequests/RequestEquipmentTest.php \
  tests/Feature/Filament/FeedbackTest.php \
  tests/Feature/Proposals/{ProposalDraftTest,ProposalIssuanceTest}.php
php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php tests/Feature/CustomerRequests/SaveAndGenerateProposalTest.php \
  --filter 'test_case_changes_|SaveAndGenerateProposalTest'
CASE_ITEM_SCREENSHOTS=true CASE_CAPTURE_DIR=docs/evidencias/DEV-ATD/edicao-revisoes \
  php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php --filter test_case_shared_number
```

O teste com o Chrome passou com 207 asserções. No painel lateral, **Continuar editando** preservou a quantidade após o [aviso sobre a proposta e a OS](edicao-revisoes/confirmar-escopo-1366.png). Na tabela, Escape preservou o preço digitado. As capturas mostram a confirmação de preço em [1366 px](edicao-revisoes/confirmar-preco-1366.png), [820 px](edicao-revisoes/confirmar-preco-820.png) e [390 px](edicao-revisoes/confirmar-preco-390.png). Passaram também Pint, `node --check tests/Browser/service-cases.cjs`, `npm run build` e `git diff --check`. A homologação com a SEND permanece pendente.

## Status global

> **Registro histórico.** A decisão de [status por etapa](#status-por-etapa) substituiu esse fluxo. A migração [000068](../../../database/migrations/2026_12_22_000068_use_document_status_for_service_cases.php) preserva os registros anteriores. As permissões globais citadas abaixo foram retiradas do catálogo ativo.

**22/12/2026 · ATD-06, RN-OS-010, RN-OS-011, RN-OS-013 e PV-02.** O atendimento nasce aberto. O encerramento manual, o cancelamento da ficha e o cancelamento da OS são transições distintas. Preservam os documentos, o histórico e a numeração. Sem reabertura automática.

Em **Equipe e permissões → Perfis**, **Atendimentos** reúne `service_cases.complete` e `service_cases.cancel`. **Ordens de serviço** inclui `work_orders.cancel`. Em **Solicitações**, a consulta com `customer_requests.view` permite cancelar a ficha antes da proposta. A partir do primeiro rascunho é exigida a permissão de cancelamento do atendimento. A movimentação de equipamentos continua dependendo de `asset_custody.record`. Os perfis personalizados não recebem concessões automáticas.

As migrations 000065 e 000066 foram aplicadas no MySQL local de desenvolvimento e de testes, preservando o campo existente `work_orders.cancelled_at`. A consulta de conferência em desenvolvimento encontrou uma solicitação cancelada com atendimento cancelado e uma OS concluída com atendimento aberto. A ficha #1008 respondeu HTTP 200 e apresentou **Cancelar atendimento** ao proprietário em **Atendimento**. Não houve cancelamento real para produzir evidências.

Os testes cobriram o cancelamento pelo usuário de consulta antes da proposta, o bloqueio desde o rascunho, a devolução parcial, o cancelamento da OS antes da última devolução, a consulta do planejamento liberado, a recusa de acesso entre empresas, o encerramento manual, a revisão pendente, o conflito de versão e os filtros. Os 8 testes com capturas passaram com 443 asserções em PHP 8.5.1, MySQL 8.4 e Chrome com dados fictícios. O navegador conferiu também Escape, navegação por teclado e ausência de alertas nativos.

| Largura | Lista | Cancelar atendimento | Cancelar OS | Concluir | Histórico de encerramento |
|---|---|---|---|---|---|
| 1366 px | [Lista](status-global/lista-1366.png) | [Confirmação](status-global/cancelar-atendimento-1366.png) | [Confirmação](status-global/os-cancelar-1366.png) | [Confirmação](status-global/concluir-1366.png) | [Ficha](status-global/concluido-1366.png) |
| 820 px | [Lista](status-global/lista-820.png) | [Confirmação](status-global/cancelar-atendimento-820.png) | [Confirmação](status-global/os-cancelar-820.png) | [Confirmação](status-global/concluir-820.png) | [Ficha](status-global/concluido-820.png) |
| 390 px | [Lista](status-global/lista-390.png) | [Confirmação](status-global/cancelar-atendimento-390.png) | [Confirmação](status-global/os-cancelar-390.png) | [Confirmação](status-global/concluir-390.png) | [Ficha](status-global/concluido-390.png) |

```sh
export PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
CASE_STATUS_SCREENSHOTS=true CASE_CAPTURE_DIR=docs/evidencias/DEV-ATD/status-global \
  php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php \
  --filter 'test_case_(lifecycle|attachments_obey|shared_number|manages_request)'
```

A rodada ampliada executou 277 testes e 4.142 asserções. Houve duas falhas. O teste da equipe ainda esperava oito categorias. Ele agora confere nove categorias e as três permissões novas. O teste do painel de envio da proposta excedeu o tempo de espera em uma interação no Chrome. Os dois testes passaram na reexecução com 67 asserções. O envio foi conferido novamente sem alterar seu fluxo, junto com as transições de atendimento e o catálogo de perfis. Essa última rodada passou com 8 testes e 275 asserções. Os conjuntos têm testes em comum. A rodada ampliada inteira não foi repetida.

```sh
php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php \
  tests/Feature/WorkOrders/WorkOrderTest.php \
  tests/Feature/Filament/ShellAccessTest.php \
  tests/Feature/CustomerRequests/SaveAndGenerateProposalTest.php \
  tests/Feature/CustomerRequests/CustomerRequestTest.php \
  tests/Unit/{ServiceCaseEntryTest,PermissionGroupsTest}.php \
  tests/Feature/Files/PrivateFilesTest.php \
  tests/Feature/CustomerRequests/PlannedModeTest.php \
  tests/Feature/CustomerRequests/RequestEquipmentTest.php \
  tests/Feature/Filament/FeedbackTest.php \
  tests/Feature/Proposals/{ProposalDraftTest,ProposalIssuanceTest}.php \
  tests/Feature/Custody/AssetCustodyTest.php \
  tests/Feature/Authorization/{OwnerAccessTest,TeamSettingsTest,RbacTest,ActingModeTest}.php \
  tests/Feature/Executions \
  tests/Feature/Proposals/ProposalSharingTest.php
php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Authorization/TeamSettingsTest.php tests/Feature/Proposals/ProposalSharingTest.php \
  --filter 'test_permission_categories_in_the_browser|test_browser_drawer_desktop_mobile_keyboard_and_slow_navigation'
php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php tests/Feature/Authorization/TeamSettingsTest.php tests/Feature/Proposals/ProposalSharingTest.php tests/Unit/PermissionGroupsTest.php \
  --filter 'test_case_lifecycle|test_role_creation_explains|test_browser_drawer_desktop_mobile_keyboard_and_slow_navigation|PermissionGroupsTest'
```

Passaram também `vendor/bin/phpunit tests/Unit/PermissionGroupsTest.php`, Pint, `node --check` nos dois roteiros modificados, `npm run build`, as verificações do Composer e `git diff --check`. A validação visual com a SEND continua pendente.

## Fluxo do atendimento

**22/12/2026 · Verificação local.** Em uma ficha salva, abrir **Fluxo** entre **Atendimento** e **Itens**. O resumo mostra a etapa atual. **Localizar etapa** leva o foco ao cartão. Os indicadores abrem as áreas correspondentes. O detalhamento das movimentações preserva os registros da solicitação e da OS. A pesquisa da fila de certificados usa o número da OS e respeita as etapas disponíveis ao perfil.

| Cenário fictício | Desktop | Tablet | Celular |
|---|---|---|---|
| Recusa da revisão 00 e revisão 01 aguardando aprovação | [1366 px](fluxo/fluxo-aprovacao-1366.png) | [820 px](fluxo/fluxo-aprovacao-820.png) | [390 px](fluxo/fluxo-aprovacao-390.png) |
| Dois equipamentos recebidos, um serviço executado e um documento pendente | [1366 px](fluxo/fluxo-execucao-1366.png) | [820 px](fluxo/fluxo-execucao-820.png) | [390 px](fluxo/fluxo-execucao-390.png) |

**Regras e acesso.** CA-ATD-02, 04, 05, 08, 12–14, 17 e 18, CA-05/06, RN-TEN-002/003, RN-PRO-005–009, RN-OS-010/011/013 e RN-EXE-005. A página reutiliza as Policies das áreas **Solicitações**, **Propostas comerciais**, **Ordens de serviço**, **Recebimento e execução** e **Certificados**. A ação de concluir exige `service_cases.complete` em **Atendimentos** e revalida as condições na transação de encerramento. Nenhuma permissão, coluna ou transição nova.

**Cobertura.** [Integração comercial](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) verifica o proprietário com acesso total e perfil restrito, técnico sem acesso comercial, isolamento entre empresas, OS direta, vencimento, recusa, revisões, execução parcial, campo sem movimentação, reentrada, devolução parcial, cancelamento e conclusão manual. [Certificados](../../../tests/Feature/Certificates/CertificateDraftTest.php) verifica a contagem da publicação vigente durante uma correção. [Navegador](../../../tests/Browser/service-cases.cjs) verifica etapa única, largura, posicionamento, foco por teclado e expansão das movimentações em HTML da aplicação com dados fictícios.

Reproduzir no ambiente de teste com PHP 8.5, MySQL 8.4 em `send_test`, Redis de teste e Chrome local, conforme a configuração de navegador deste roteiro.

```sh
npm run build
CASE_CAPTURE_DIR=docs/evidencias/DEV-ATD/fluxo CASE_FLOW_SCREENSHOTS=true \
php -d memory_limit=768M vendor/bin/phpunit --colors=never \
  tests/Feature/Proposals/CommercialIntegrationTest.php \
  tests/Feature/Certificates/CertificateDraftTest.php \
  tests/Unit/PermissionGroupsTest.php tests/Feature/Filament/FeedbackTest.php \
  --filter 'discard_confirmation_remains|PermissionGroups|test_case_|test_revising_a_published_certificate'
```

**Resultados locais.** PHP 8.5.1 do Herd, MySQL 8.4 e Chrome. Na rodada de 41 testes e 1.017 asserções, passaram 38 testes. O cenário de OS direta encontrou espera por trava no MySQL, o download do anexo retornou 409 e a navegação lenta falhou na verificação da largura inicial do campo. Na repetição passaram a OS direta e o teste adicional da edição local da proposta. Houve nova espera por trava no cenário de anexo e timeout do navegador. A execução final de `test_case_manages_request_attachments` e `discard_confirmation_remains` passou com 2 testes e 79 asserções. Os três casos passaram em repetições, sem alterar os limites da aplicação ou dos testes. A suíte completa do projeto não foi executada.

Passaram `php -v`, `php -m`, `composer validate`, `composer check-platform-reqs --lock`, `npm run build`, Pint nos arquivos PHP da entrega, `node --check tests/Browser/service-cases.cjs` e `git diff --check`. A homologação pela SEND permanece pendente.

A seleção `test_case_(flow|traceable_pair|lifecycle_requires_separate|direct_order_replay)` passou com 6 testes e 120 asserções. Após o ajuste das barras e da espera pelo carregamento visual, a repetição com `test_case_(flow_tracks|traceable_pair)` e capturas passou com 2 testes e 58 asserções nas três larguras.

## Custódia e certificados na ficha

**22/12/2026 · ATD-01, ATD-11, CA-ATD-05, CA-05/06, RN-EXE-005 e RN-CER-001/008–012.** Verificação local com dados fictícios, PHP 8.5.1 do Herd, MySQL 8.4 em `send_test` e Chrome. A homologação com a SEND continua pendente.

| Área | 1366 px | 820 px | 390 px |
|---|---|---|---|
| Recebimentos e devoluções | [Desktop](operacao/recebimento-1366.png) | [Tablet](operacao/recebimento-820.png) | [Celular](operacao/recebimento-390.png) |
| Certificados com classificação pendente | [Desktop](operacao/certificados-1366.png) | [Tablet](operacao/certificados-820.png) | [Celular](operacao/certificados-390.png) |
| Menu da ficha | [Lateral](operacao/recebimento-1366.png) | [Tablet](operacao/menu-820.png) | [Celular](operacao/menu-390.png) |

- [CaseCustody](../../../app/Livewire/ServiceCases/CaseCustody.php) usa a origem da ficha, a projeção de custódia e as ações existentes. A categoria **Recebimento e execução** mantém `asset_custody.record` e a autorização sobre a solicitação ou OS. O atalho da execução abre a ficha. A lista global e o formulário da solicitação antiga ficam reservados à navegação anterior.
- [CaseCertificates](../../../app/Livewire/ServiceCases/CaseCertificates.php) exige acesso à OS e aos certificados. A categoria **Certificados** mantém `certificates.draft`, `review`, `approve`, `publish`, `revise` e `cancel` sob o mesmo prefixo. A aprovação exige habilitação técnica vigente. O editor conserva a lateral e o retorno à aba de origem. O PDF vigente continua disponível durante uma correção. Nenhuma alteração de esquema ou concessão de acesso.
- [Integração comercial](../../../tests/Feature/Proposals/CommercialIntegrationTest.php), Custody, ShellAccessTest e PermissionGroupsTest totalizaram 78 testes. Passaram 77 na rodada conjunta. O MySQL detectou um deadlock na gravação da proposta direta em `test_case_direct_proposal_receipt_and_ui`. A repetição desse teste com `discard_confirmation_remains` passou com 2 testes e 17 asserções. A rodada ampliada inicial havia atingido o limite de memória da CLI. As rodadas seguintes usaram `php -d memory_limit=512M vendor/bin/phpunit` e discos de teste isolados por TEST_TOKEN.
- [CertificateDraftTest](../../../tests/Feature/Certificates/CertificateDraftTest.php) passou com 10 testes e 502 asserções no filtro `case_certificate|draft_queue|overview_groups|revising_a_published|cancelled_current|review_requires|return_and_reopen|disabled_signer`. Inclui rascunho, fila global, atuação sem autorização técnica, PDF vigente, cancelamento e isolamento entre empresas.
- [Chrome e Livewire](../../../tests/Browser/service-cases.cjs) com `CASE_OPERATIONS_SCREENSHOTS=1` e filtro `case_traceable_pair|case_custody_scopes` passaram com 2 testes e 92 asserções. Foram verificados o bloqueio da rota anterior, a origem fixa, o acesso por perfil, o menu, o teclado, Escape sem alteração, a preservação da observação e o descarte sem diálogo nativo. O Chrome instalado foi informado por `PUPPETEER_EXECUTABLE_PATH` e `PDF_CHROME_PATH` no processo de teste.
- Passaram `composer validate`, `composer check-platform-reqs --lock`, Pint nos arquivos PHP alterados, `npm run build`, `node --check tests/Browser/service-cases.cjs` e `git diff --check`. A suíte completa do projeto ficou fora desta verificação.

## Novo atendimento

**Atualização de 22/12/2026.** O [cadastro rápido de cliente e contato](../DEV-009/README.md#cliente-e-contato-em-painéis-separados) passou a usar dois painéis independentes. As capturas abaixo registram a versão anterior.

**22/12/2026 · ATD-02, CA-ATD-01–03, RN-CLI-001 e UX-16.** Na criação por solicitação, a escolha do cliente revela os dados vinculados e as informações do atendimento. O cadastro rápido mostra o telefone da pessoa no cartão e os telefones do cliente abaixo. **Salvar e ir para Itens** registra o rascunho e abre a aba vazia. A edição de pedidos existentes, a proposta direta e a criação fora da navegação centralizada mantêm seus fluxos.

| Etapa | Capturas com dados fictícios |
|---|---|
| Antes da seleção | [Desktop](novo-atendimento/inicio-1366.png) |
| Cadastro rápido | [Desktop](novo-atendimento/painel-1366.png) · [Celular](novo-atendimento/painel-390.png) |
| Após salvar e selecionar | [Desktop](novo-atendimento/atendimento-1366.png) · [Tablet](novo-atendimento/atendimento-820.png) · [Celular, cliente](novo-atendimento/atendimento-390.png) · [Celular, atendimento](novo-atendimento/dados-390.png) |

O acesso à abertura e à inclusão de itens usa `customer_requests.view` e `customer_requests.manage` em **Solicitações**. O cadastro rápido mantém `customers.manage` em **Cadastros**. A conversão continua exigindo `customer_requests.convert` em **Solicitações** e `proposals.manage` em **Propostas comerciais**. Nenhuma alteração de catálogo ou banco.

[CustomerRequestTest](../../../tests/Feature/CustomerRequests/CustomerRequestTest.php) cobre a ordem dos telefones, gravação independente, exigência do cliente, separação das observações, bloqueio das ações comerciais na criação, redirecionamento, recusa do encaminhamento vazio e inclusão do primeiro item. As capturas usam Chrome com Livewire e MySQL `send_test`, em transações de teste independentes para cada largura. Homologação pela SEND pendente.

Com PHP 8.5.1, o teste de edição de 50 itens atingiu o limite inicial de 128 MB. A execução com `php -d memory_limit=768M vendor/bin/phpunit` cobriu clientes, solicitações, cadastros rápidos, feedback, OS, autorização e categorias. Passaram 133 dos 134 testes na rodada conjunta. A simulação de seleção no navegador acionou a barra superior. Após direcioná-la ao formulário, os oito testes de `FeedbackTest` passaram, incluindo Escape e descarte com navegação lenta. Outra rodada com os dois testes de cadastro e abertura, entrada por perfil e integração comercial passou com 15 testes e 460 asserções. Os totais têm sobreposição.

Na verificação complementar em Chrome, abrir o painel pelo teclado, fechar sem mudanças, preservar os dados com Escape, descartar o cadastro e abrir novamente funcionaram em desktop e celular. O fluxo também verificou **Continuar editando**, a gravação com dois telefones distintos e a abertura da aba vazia com **Adicionar item**. O cancelamento da página intacta voltou sem diálogo. Pint nos arquivos PHP alterados, `composer validate`, `composer check-platform-reqs --lock`, `npm run build` e `git diff --check` passaram.

## Solicitante na abertura

**22/12/2026 · ATD-02, RN-CLI-001, CA-ATD-02/03.** Em **Novo atendimento** por solicitação, o solicitante é obrigatório. Com um único contato ativo, a seleção é automática, inclusive após o cadastro rápido. Com vários, a escolha é manual. Sem opções, o usuário autorizado pode cadastrar um contato na própria tela. O painel de cliente continua aceitando cadastro sem contato. As capturas da seção anterior antecedem a obrigatoriedade.

[CustomerRequestTest](../../../tests/Feature/CustomerRequests/CustomerRequestTest.php) verifica as três situações, cancelamento e confirmação da troca de cliente, cadastro rápido, recusa de contato inativo ou de outro cliente e persistência da escolha manual. A abertura valida o solicitante antes da numeração e mantém a verificação de vínculo na transação. Permanecem as permissões de **Solicitações** e **Cadastros** descritas acima. Sem migração ou alteração nos atendimentos existentes. A conferência visual fica com o responsável pelo produto.

A regressão local com PHP 8.5.1 e MySQL `send_test` passou com 52 testes e 895 asserções. A seleção incluiu solicitações, equipamentos, cadastros rápidos, propostas, entrada por perfil, atuação restrita e categorias de permissões. Pint e `git diff --check` passaram nos arquivos alterados.

## Data desejada na criação

**22/12/2026 · ATD-02.** O formulário **Novo atendimento** por solicitação omite **Data desejada pelo cliente**. Na edição, o campo continua disponível. A criação de solicitações pela navegação anterior mantém a data opcional. Sem alteração de permissões ou de banco.

Cinco testes de `CustomerRequestTest` passaram com 138 asserções em MySQL, incluindo a criação com data enviada fora do formulário e a regressão da solicitação anterior. Pint e a verificação de sintaxe do teste de navegador passaram. A conferência visual fica com o responsável pelo produto.

## Etapa no cabeçalho e primeiro item

**22/12/2026 · ATD-02/03/04, CA-ATD-02/03/12/17.** O título da ficha e das edições vinculadas usa a etapa do [Fluxo](../../../app/Services/ServiceCases/CaseFlow.php) autorizada para o perfil ativo. Na aba Fluxo, o título e o cartão usam o mesmo resultado. As demais abas dispensam a montagem do histórico. O estado global continua na linha de apoio da ficha.

Em **Itens**, o clique em **Adicionar item** preparava a linha e emitia o evento de abertura, mas a resposta parcial do Filament deixava de fora o painel lateral. O [editor de itens](../../../app/Filament/Support/EditableItems.php) agora atualiza tabela e painel juntos nas abas Itens e Proposta. Um teste de interação local com cliente fictício reproduziu a falha com a lista vazia. Após a correção, o clique abriu o painel, a descrição foi salva e a linha apareceu na tabela. Sem captura ou homologação visual.

O [teste de integração comercial](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) verifica o conteúdo recebido pelo painel, a gravação do primeiro item, o indicador em diferentes abas e na edição, a mudança de etapa na própria ficha, devolução pendente, cancelamento, conclusão e atuação restrita. Para consultar a etapa, permanecem a autorização da ficha e os acessos aos registros de origem. Para adicionar itens ao rascunho, continuam necessárias a consulta e a gestão de solicitações na categoria **Solicitações**. Sem novas permissões ou alteração de esquema.

PHP 8.5.1 e MySQL `send_test` · 84 testes e 1.929 asserções passaram em `CommercialIntegrationTest`, `CustomerRequestTest` e `PermissionGroupsTest`. Para os testes de PDF, a execução usou `PDF_CHROME_PATH` apontando para o Chrome local porque o executável padrão do Puppeteer estava ausente. `composer validate`, `composer check-platform-reqs --lock`, Pint nos arquivos PHP alterados, `npm run build` e `git diff --check` passaram.

## Painel de inclusão e edição de item

**22/12/2026 · ATD-04, CA-ATD-02/03/12.** Na aba **Itens** de uma solicitação, o seletor **Modalidade** identifica o padrão herdado, permite uma escolha individual e respeita a modalidade fixa do serviço. O item que acompanha o padrão continua com `planned_mode` nulo na solicitação. O painel mostra o local solicitado e os pontos de calibração diretamente. A faixa original continua restrita aos registros que já a possuíam.

O link **Cadastrar equipamento do cliente** fica abaixo do seletor para quem pode editar a solicitação e cadastrar equipamentos. A ação reutiliza as categorias **Solicitações** e **Cadastros**, incluindo `assets.manage`. O servidor valida o acesso à solicitação e o vínculo do cliente. Nenhuma mudança em permissões ou no banco.

A seleção local de PHPUnit passou com 82 testes e 976 asserções no PHP 8.5.1 e MySQL `send_test`. Incluiu solicitações, dados dos equipamentos, modalidades, conversão, cadastro rápido, itens da ficha e grupos de permissões. O [teste comercial](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) cobre a seleção do equipamento recém-cadastrado, a persistência das instruções e a troca entre escolha individual e padrão. O [teste de solicitação](../../../tests/Feature/CustomerRequests/CustomerRequestTest.php) cobre o perfil sem permissão para cadastrar equipamentos. Pint, build e `git diff --check` passaram. A conferência visual fica com o responsável pelo produto.

## Cadastro rápido de tipo de equipamento

**22/12/2026 · ATD-04, DEV-029A.2, CA-ATD-02/11/13.** Na aba **Itens** da solicitação editável, **Cadastrar tipo de equipamento** fica abaixo do seletor quando o item está sem equipamento identificado. O painel usa os campos de identificação do cadastro principal. **Salvar e selecionar** cria um tipo ativo com a primeira versão sem campos técnicos, atualiza as opções e aplica ao item as mesmas regras de uma seleção manual.

A autorização combina a edição da solicitação em **Solicitações** e **Gerenciar tipos de equipamento** (`asset_types.manage`) em **Cadastros**. O servidor confere a empresa, a solicitação e o cliente de origem na transação. A ação de destino valida a criação, versiona e audita o tipo. Sem nova permissão ou migração.

O [teste da solicitação](../../../tests/Feature/CustomerRequests/CustomerRequestTest.php) cobre nome obrigatório, nova versão, seleção e salvamento da linha correta, preservação das instruções, permissões insuficientes, divergência de cliente e acesso entre empresas. O [teste comercial](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) verifica proprietário, atuação restrita e ocultação do atalho com equipamento selecionado. A seleção local passou com 93 testes e 1.056 asserções no PHP 8.5.1 e MySQL `send_test`. Pint, build e `git diff --check` passaram. A conferência visual fica com o responsável pelo produto.

## Valores e observação do item

**22/12/2026 · ATD-04, CA-ATD-03/12.** No painel de inclusão e edição da solicitação na aba **Itens**, **Preço sugerido** e **Valor total** compartilham uma linha de duas colunas. **Observação** ocupa a largura inteira, começa com duas linhas de texto e cresce com a digitação. Permanecem as regras de acesso da solicitação e dos valores comerciais. Sem mudanças de permissões, cálculo ou banco.

A seleção de testes de `CommercialIntegrationTest` e `CustomerRequestTest` passou com 14 testes e 362 asserções em MySQL. Cobriu a estrutura dos campos, a gravação da observação, o recálculo do total e a restrição de preços. Pint, build e `git diff --check` passaram. A conferência visual fica com o responsável pelo produto.

## Barra de avanço do atendimento

**22/12/2026 · CA-ATD-02/03/08/09/11–14/17, RN-OS-002/013 e UX-16.** Verificação local em PHP 8.5.1 do Herd, MySQL 8.4 na base `send_test` e Chrome com dados fictícios. A [tabela de ações](../../produto/Catalogo_de_Status.md#barra-de-avanço-do-atendimento) registra o efeito de cada botão. Na aba Fluxo, o cartão da etapa usa a mesma ação da barra.

**Acessos preservados.** Encaminhamento e conversão usam Solicitações. Emissão, revisão e resposta usam Propostas comerciais. Liberação e encerramento da OS usam Ordens de serviço. Custódia e execução continuam em Recebimento e execução. A área de Certificados e a conclusão em Atendimentos conservam as permissões próprias. Sem alteração do catálogo, dos perfis ou do banco.

**Exercício no navegador.** O [roteiro em Chrome](../../../tests/Browser/service-cases.cjs) verifica teclado e edição pendente. No celular, mudar duas quantidades e salvar só a primeira mantém o bloqueio da ação. Após a segunda gravação, confirmar o encaminhamento altera a barra para **Aguardando proposta** sem sair de Itens. As capturas usam [1366 px](barra/itens-avanco-1366.png), [820 px](barra/itens-avanco-820.png) e [390 px](barra/itens-avanco-390.png). Ver também a [ficha após o encaminhamento](barra/encaminhado-390.png). A homologação pela SEND permanece pendente.

**Fluxo.** [Revisão em aprovação](barra/fluxo-aprovacao-1366.png) e [execução em andamento](barra/fluxo-execucao-390.png). O roteiro verifica a etapa atual única, o foco de **Localizar etapa**, a navegação pelo teclado e a largura da página. A seleção com capturas de Itens e Fluxo passou com 10 testes e 500 asserções. Após a correção do encaminhamento e a inicialização da paleta SEND no cenário de execução, a repetição em Chrome passou com 2 testes e 144 asserções.

**Regressão.** A rodada ampliada de 101 testes em `CommercialIntegrationTest`, `CustomerRequestTest`, `PermissionGroupsTest`, `ServiceCaseEntryTest` e `FeedbackTest` teve uma falha. Após encaminhar, a ação armazenada pelo Filament ainda consultava a instância anterior da solicitação. A autorização agora consulta a solicitação atual. A seleção posterior de 16 testes passou com 851 asserções, incluindo o cenário que falhou, a tela avulsa, o primeiro item, os perfis, a revisão exata, a OS e o encerramento. A rodada ampliada não foi repetida integralmente. Os grupos se sobrepõem.

**Ambiente.** As primeiras tentativas sem o executável do Chrome local e com concorrência no MySQL apresentaram falhas de PDF, captura e espera por trava. As repetições usaram o Chrome instalado e rodadas em série. Passaram `composer validate`, `composer check-platform-reqs --lock`, `vendor/bin/pint --test` nos sete arquivos PHP da mudança, `node --check tests/Browser/service-cases.cjs`, `npm run build` e `git diff --check`.

Para reproduzir as capturas com dados fictícios, usar um diretório próprio e preservar as evidências anteriores.

```sh
export PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
CASE_ADVANCE_SCREENSHOTS=1 CASE_FLOW_SCREENSHOTS=1 SEND_DARK_MODE=1 \
CASE_CAPTURE_DIR="$(mktemp -d)" php -d memory_limit=768M vendor/bin/phpunit \
  tests/Feature/Proposals/CommercialIntegrationTest.php \
  --filter 'case_advance_uses|case_flow_tracks_revisions|case_traceable_pair'
```

## Atalhos de cadastros relacionados

**22/12/2026 · ATD-04, DEV-029A.2, CA-ATD-02/11/13.** O campo **Tipo de equipamento** oferece **Cadastrar tipo de equipamento** no formulário básico, incluindo o painel aberto pela solicitação. A seleção retorna ao equipamento e, quando ele é salvo, ao item. O formulário mantém o texto, a TAG e os demais dados preenchidos. A edição continua exigindo confirmação para trocar o tipo de um equipamento.

| Formulário | Atalhos verificados no código |
|---|---|
| Equipamento | Cliente quando editável, tipo, instalação e setor da instalação selecionada |
| Instalação | Tipo de instalação |
| Serviço | Categoria e inclusão de outro tipo na seleção múltipla de equipamentos compatíveis |
| Solicitação | Cliente, solicitante, instalação, equipamento e tipo. Mantida a restrição de cadastro financeiro de serviço |
| Proposta e OS | Tipo quando o serviço aceita todos, equipamento e instalação. A proposta também oferece instalação e setor ao localizar um equipamento |
| Recebimento e execução | Tipo no painel de equipamento. Instalação na nova execução em campo |

O servidor revalida a origem, o cliente fixo e a permissão de destino. Na categoria **Cadastros** são reutilizadas `assets.manage`, `asset_types.manage`, `customers.manage`, `services.manage`, `location_catalog.manage` e `sectors.create`. Os perfis, a estrutura do banco e as regras de compatibilidade permanecem iguais. Vínculos de equipe, autorizações, documentos, registros operacionais e movimentações em lote ficam fora dos atalhos.

A verificação local usou PHP 8.5.1 e MySQL 8.4 na base de testes com dados fictícios. A seleção de 106 testes do PHPUnit cobriu equipamentos, catálogo, clientes, solicitações, propostas, OS, cadastros rápidos, execução, custódia, tipos e grupos de permissões. Passaram 105 na primeira execução ampla. O cenário de execução em campo recebeu a validação esperada de motivo porque a nova instalação diferia da planejada. O teste passou a conferir a recusa, a preservação das seleções e o salvamento com justificativa. A reexecução dos 11 cenários diretamente relacionados passou com 265 asserções, incluindo esse caso.

`vendor/bin/pint --test` nos 20 arquivos PHP desta alteração, `git diff --check` e `npm run build` passaram. A conferência visual e de teclado ficou com o solicitante.

## Local do serviço por item

**22/12/2026 · verificação local do Codex com dados fictícios.** RF-05/06, RN-PRO-002/005/009, RN-TEN-002/003, RN-INS-006, RN-MOV-006, RN-LOC-001, CT-LOC-01/02 e CT-LEG-01. A migração aditiva [000067](../../../database/migrations/2026_12_22_000067_add_requested_item_location.php) foi aplicada em `send_test` e `send_dev` com MySQL 8.4. A coluna de texto livre anterior permanece na solicitação para consulta. O sistema não tenta associar nomes antigos a unidades. O operador deve conferir o local ao continuar um pedido antigo.

No [teste do fluxo](../../../tests/Feature/Proposals/CommercialIntegrationTest.php), o mesmo manômetro foi associado a três itens. O primeiro acompanhou o Navio I escolhido depois da inclusão. O segundo manteve o Navio II e a observação “Convés”. Ao passar o terceiro para laboratório, a unidade externa saiu do planejamento. A proposta e a OS refletiram as três escolhas. O equipamento manteve a unidade original e zero movimentações. A revisão emitida continuou protegida após alteração cadastral. Os testes de solicitação cobrem cliente e empresa indevidos e a recusa pela FK composta.

**Acesso.** Foram reutilizadas as categorias Solicitações (`customer_requests.view`, `customer_requests.manage`, `customer_requests.convert`), Propostas comerciais (`proposals.manage`), Cadastros (`customers.manage` para criar instalação e `assets.manage` para movimentar o equipamento pela ação separada) e Ordens de serviço (permissões existentes de planejamento e liberação). O proprietário em acesso total pode criar instalações. Em atuação restrita, o perfil sem gestão de clientes pode selecionar uma unidade ao editar o pedido, sem o atalho de cadastro. Nenhuma chave ou atribuição foi adicionada.

**Verificações.** PHP 8.5.1 do Herd, extensões CLI, Composer e Chrome local. Foram executados `composer validate`, `composer check-platform-reqs --lock`, `npm run build`, `vendor/bin/pint --test --dirty` e `git diff --check`. O limite CLI inicial de 128 MiB foi insuficiente para o caso de 50 itens. As execuções seguintes usaram 768 MiB somente no comando de teste. Na seleção ampla, 240 de 242 testes passaram na mesma rodada. A verificação do logotipo e a geração do PDF com tempo excedido passaram na repetição isolada. A seleção final abaixo passou com **23 testes e 637 asserções**, incluindo o novo fluxo completo. Os totais se sobrepõem.

```sh
export PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
php -d memory_limit=768M vendor/bin/phpunit --colors=never tests/Feature/CustomerRequests tests/Feature/Proposals tests/Feature/WorkOrders tests/Unit/PermissionGroupsTest.php --filter 'location|test_case_proposal_sheet_shows_saved_terms|test_preview_issue_and_new_revision_preserve_exact|test_case_item_type_registration|test_case_items_accept_the_first|test_new_case_saves_the_header|test_case_request_item_mode|test_only_the_selected_approved_instructions|PermissionGroupsTest|test_case_items_draft_proposal|test_case_items_submitted|test_case_items_quick_changes|test_case_proposal_form_saves_before_preview'
```

**Navegador.** O teste combinado das três larguras excedeu o limite de tempo do processo. Cada largura passou separadamente com `CASE_ITEM_SCREENSHOTS=true`, `CASE_CAPTURE_WIDTH` igual à largura, `CASE_CAPTURE_DIR` temporário e `php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php --filter test_case_items_quick_changes_are_isolated_and_drawer_saves_and_discards`. O roteiro verifica herança, escolha manual, ocultação em laboratório, retorno ao padrão, Escape, continuação da edição e descarte em navegação lenta. As capturas mostram [desktop](local-do-servico/local-1366.png), [tablet](local-do-servico/local-820.png) e [celular](local-do-servico/local-390.png). A homologação da SEND segue pendente.

## Serviço no item

**23/12/2026 · RN-SRV-002/003.** O [cadastro rápido](../DEV-012/README.md#compatibilidade-do-serviço) da solicitação e da proposta respeita a seleção de equipamento da linha. Quando um rascunho anterior combina um serviço sem equipamento e um tipo ou equipamento individual, o painel da proposta identifica o conflito. O usuário pode corrigir uma linha por vez. A emissão valida todas as linhas.

**22/12/2026 · RF-04/05 e RN-SRV-001 a 006.** Em **Adicionar item** e **Editar item**, o painel **Cadastrar novo serviço** reutiliza o formulário do catálogo. A sugestão de compatibilidade vem do tipo ativo do equipamento ou do tipo indicado no item. O operador pode mudar a lista ou aceitar todos os tipos. O serviço e a categoria salvos permanecem no catálogo mesmo se a linha for descartada.

**Acesso.** A ação exige **Cadastros → Gerenciar o catálogo de serviços** (`services.manage`) e acesso à seleção de serviço na solicitação. O servidor verifica de novo a empresa, a situação do pedido e as permissões de origem e destino. A precificação de pedido encaminhado mantém o relato e a quantidade protegidos. Sem acesso comercial, os valores dos itens continuam ocultos. Nenhuma permissão ou tabela nova.

**Verificação local.** PHP 8.5.1 do Herd e MySQL de testes. O conjunto de solicitações, serviços, cadastros rápidos e categorias de permissões passou com 40 testes e 726 asserções. Cobertura de inclusão e edição, categoria, erro de preço e correção, seleção só na linha atual, desistência, acesso cruzado, pedido cancelado e autorização comercial.

```sh
php -d memory_limit=768M vendor/bin/phpunit --colors=never tests/Feature/CustomerRequests/CustomerRequestTest.php tests/Feature/Services tests/Feature/Filament/RegistrationActionsTest.php tests/Unit/PermissionGroupsTest.php
```

A verificação de acesso do proprietário, atuação restrita, painel do item, serviço na OS e descarte durante navegação lenta passou com 20 testes e 258 asserções. Também passaram `composer validate`, `composer check-platform-reqs --lock`, `npm run build`, `vendor/bin/pint --test --dirty` e `git diff --check`.

```sh
export PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
php -d memory_limit=768M vendor/bin/phpunit --colors=never tests/Feature/Proposals/CommercialIntegrationTest.php tests/Feature/WorkOrders/WorkOrderTest.php tests/Feature/Filament/FeedbackTest.php tests/Feature/Authorization/OwnerAccessTest.php tests/Feature/Authorization/ActingModeTest.php --filter 'test_case_item_type_registration|test_case_items_quick_changes|test_inline_service|test_discard_confirmation_remains_valid_during_slow_browser_navigation|OwnerAccessTest|ActingModeTest'
```

**Chrome com dados fictícios.** O teste `test_case_items_quick_changes_are_isolated_and_drawer_saves_and_discards` foi repetido com `CASE_ITEM_SCREENSHOTS=true`, diretório temporário em `CASE_CAPTURE_DIR` e uma largura por execução em `CASE_CAPTURE_WIDTH`. Passou em [1366 px](servico-no-item/servico-1366.png), [820 px](servico-no-item/servico-820.png) e [390 px](servico-no-item/servico-390.png). O teste abriu o painel de serviço, exibiu o atalho de categoria, manteve o nome ao voltar da confirmação com Escape e recuperou o serviço anterior ao descartar o cadastro. Homologação pela SEND pendente.

## Edição direta da solicitação

**22/12/2026 · DEV-ATD-02/03 · CA-ATD-03, RN-CLI-001 e UX-16.** Antes da proposta e da OS, **Cliente e solicitante** abre em edição no atendimento aberto para quem possui `customer_requests.view` e `customer_requests.manage` em **Solicitações**. A ação **Salvar** preserva a etapa. Encaminhamento, anexos e cancelamento continuam separados. A data desejada fica fora da consulta e da edição da ficha. As datas gravadas anteriormente são preservadas.

**Verificação local em PHP 8.5.1 e MySQL 8.4.** Seleção de `CommercialIntegrationTest` e `CustomerRequestTest` com 21 testes e 818 asserções aprovados. Cobertura de rascunho, pedido encaminhado, dados inválidos, injeção de data e itens, conflito de versão, troca de perfil, acesso de consulta e isolamento entre empresas. `PermissionGroupsTest` passou com 1 teste e 1 asserção. Pint nos cinco arquivos PHP alterados, verificação de sintaxe de `tests/Browser/service-cases.cjs` e build Vite aprovados. Sem migration ou nova permissão. A rodada de navegador foi interrompida a pedido do responsável antes da retirada da data. A versão final não tem homologação visual.

## Solicitante obrigatório na edição

**22/12/2026 · RN-CLI-001, CA-ATD-03.** Em **Rascunho** e **Aguardando proposta**, salvar os dados do Atendimento exige um solicitante ativo do cliente, inclusive em pedidos antigos sem contato. A seleção inválida mantém a edição e indica o campo. O cadastro rápido continua sujeito à autorização de Clientes. A edição reutiliza `customer_requests.view` e `customer_requests.manage` em **Solicitações**. Sem alteração de banco ou do catálogo de permissões.

PHP 8.5.1 e MySQL 8.4. A seleção de `CommercialIntegrationTest` e `CustomerRequestTest` passou com 24 testes e 907 asserções. Inclui campo vazio, contato inativo, vínculo com outro cliente, cadastro rápido, gravação sem transição, perfil restrito e isolamento entre empresas. `PermissionGroupsTest` passou com 1 teste e 1 asserção. Pint aprovado nos quatro arquivos PHP do ajuste. Sem verificação no navegador a pedido do responsável.

## Fluxo como primeira aba

**22/12/2026 · DEV-ATD-02.** A lateral começa por **Fluxo**, **Atendimento** e **Itens**. Abertura pela lista e aba inválida ou indisponível mostram Fluxo. Links para áreas autorizadas permanecem diretos. A primeira gravação do pedido continua levando a Itens e a edição da solicitação retorna a Atendimento. Sem mudança nas permissões, nas transições ou no banco.

PHP 8.5.1 e MySQL 8.4. Dos 19 testes selecionados em `CommercialIntegrationTest` e `CustomerRequestTest`, 18 passaram na primeira execução. A geração de PDF em `test_case_shared_number_and_independent_revisions` dependia do executável local. A repetição com `PDF_CHROME_PATH` configurado no processo passou com 200 asserções. Pint, `node --check tests/Browser/service-cases.cjs` e `git diff --check` aprovados. Roteiro de teclado atualizado, sem verificação visual nesta entrega.

## Status por etapa

**22/12/2026 · ATD-02, ATD-06, CA-ATD-03, RN-CLI-001, RN-OS-010/011/013 e UX-16.** Esta decisão substitui o encerramento global, a abertura automática em edição e os ajustes do pedido após encaminhamento descritos nas entregas anteriores. A lista e o cabeçalho priorizam OS, proposta e solicitação conforme as permissões. A fila **Aguardando proposta** reúne pedidos concluídos sem vínculo comercial e fica separada do filtro dos três status da solicitação.

Em **Atendimento**, a consulta mostra **Editar** para o rascunho autorizado. **Salvar** retorna à consulta. O modal **Ver dados do cliente** usa a autorização de Clientes em **Cadastros**. O teste confere telefone, e-mail, exclusão de contatos de outro cliente e atuação restrita. O botão **Encaminhar ao comercial** exige cliente e solicitante ativos e pelo menos um item salvo. A operação repete a validação sob bloqueio e conclui a solicitação. A primeira proposta mantém os itens, o conteúdo e a versão do pedido original. O teste verifica a recusa de uma segunda conversão, da edição, da precificação na origem e do cancelamento após a conclusão.

Em **Solicitações**, a consulta permite cancelar o rascunho na ficha com justificativa após devolver os equipamentos. A gestão autoriza editar e encaminhar. A conversão mantém a exigência de acesso comercial. **Ordens de serviço** conserva as permissões próprias de encerramento. Não foram criadas permissões. A categoria de encerramento global saiu de Perfis. As atribuições retiradas do catálogo permanecem no banco sem autorizar operações.

A [migração 000068](../../../database/migrations/2026_12_22_000068_use_document_status_for_service_cases.php) foi aplicada em send_test e send_dev no MySQL local. A comparação em send_dev antes e depois confirmou a preservação das referências e dos dados de encerramento das fichas e dos estados, versões e justificativas das solicitações. O teste de conciliação cobre o encaminhamento anterior e o vínculo posterior sem regravar a origem. Empresas sem conciliação mantêm o fluxo comercial anterior.

**Verificação local em PHP 8.5.1 e MySQL.** A execução de `CommercialIntegrationTest.php` passou com 66 testes e 1.836 asserções. A execução de `tests/Feature/Authorization`, `tests/Feature/CustomerRequests` e `tests/Unit/PermissionGroupsTest.php` com `--exclude-filter browser` passou com 121 testes e 1.433 asserções. Foram usados 512 MB como limite por processo após a primeira execução conjunta atingir o limite de 128 MB. Uma repetição de quatro cenários de integração com verificações adicionais de telefone, contato externo e inativação antes do envio passou com 75 asserções. O teste isolado de categorias também passou. A execução inicial ampla de autorização incluía testes de navegador e foi interrompida. Não houve homologação visual da ficha.

Passaram `composer validate`, `composer check-platform-reqs --lock`, `vendor/bin/pint --test` nos arquivos PHP da alteração, `npm run build`, `git diff --check` e `node --check` nos roteiros de Atendimento e Perfis. A geração de PDF de teste usou o renderizador local. A homologação com a SEND permanece pendente.

## Consulta do cliente no Atendimento

O painel abaixo registra a apresentação anterior. A [aba Cliente](#cadastro-do-cliente-na-ficha) passou a reunir consulta e edição em 23/12/2026.

**22/12/2026 · ATD-02, CA-ATD-03, RN-CLI-001 e UX-16.** A consulta na aba **Atendimento** reúne **Dados do cliente**, **Editar** e o menu de três pontos no cabeçalho de **Cliente e solicitante**. O menu mantém **Cancelar solicitação** para rascunhos permitidos. No celular, os botões têm ícones com nomes acessíveis.

O painel lateral do Filament exibe situação, identificação, telefones, e-mail, endereço principal e observações. Os blocos de pessoas de contato e unidades podem ser recolhidos. Os registros inativos são identificados. **Abrir cadastro** preserva a ficha ao abrir outra aba. Tanto o painel quanto o acesso ao cadastro reutilizam a autorização de consulta de Clientes, com `customers.manage` em **Cadastros** e verificação da empresa ativa. As permissões de **Solicitações** continuam controlando a edição e o cancelamento. Não houve mudança de permissões nem de banco neste ajuste.

O [roteiro de navegador](../../../tests/Browser/service-cases.cjs) rodou no Chrome local com dados fictícios no cenário `pedido` de [CommercialIntegrationTest](../../../tests/Feature/Proposals/CommercialIntegrationTest.php). Passou nas três larguras com 72 asserções do PHPUnit. O roteiro verifica alinhamento, links de telefone, e-mail e cadastro, rolagem até o final acima do rodapé, fechamento com Escape, anexos, confirmação de cancelamento, edição, gravação e descarte com navegação lenta.

| Tela | Atendimento | Dados cadastrais | Fim do painel |
|---|---|---|---|
| 1366 × 768 | [Ações](consulta-cliente/pedido-1366.png) | [Cliente](consulta-cliente/cliente-1366.png) | [Unidades](consulta-cliente/unidades-1366.png) |
| 820 × 1024 | [Ações](consulta-cliente/pedido-820.png) | [Cliente](consulta-cliente/cliente-820.png) | [Unidades](consulta-cliente/unidades-820.png) |
| 390 × 844 | [Ações](consulta-cliente/pedido-390.png) | [Cliente](consulta-cliente/cliente-390.png) | [Unidades](consulta-cliente/unidades-390.png) |

A seleção de testes de Atendimento em `CommercialIntegrationTest` e as suítes `CustomerRegistryTest` e `CustomerPhonesTest` passaram no MySQL local com 26 testes e 934 asserções. A cobertura inclui o perfil restrito, a separação entre clientes e empresas, a edição em rascunho e a proteção da solicitação concluída. Também passaram `vendor/bin/pint --test` nos dois arquivos PHP alterados, `node --check tests/Browser/service-cases.cjs`, `npm run build` e `git diff --check`. A homologação com a SEND permanece pendente.

## Atalhos na aba Fluxo

**22/12/2026 · DEV-ATD-02.** Retirados os links **Localizar etapa** e **Histórico** do conteúdo da aba **Fluxo**. A etapa atual continua destacada e o menu lateral mantém **Histórico**, com as mesmas permissões. As capturas anteriores registram o layout da época.

O roteiro de Chrome verificou a ausência dos dois links no conteúdo, o acesso lateral, a etapa atual e a navegação por teclado em 1366, 820 e 390 px. [Proposta em aprovação](atalhos-fluxo/fluxo-aprovacao-1366.png) · [OS em execução](atalhos-fluxo/fluxo-execucao-390.png). A seleção de fluxo, avanço e navegação de `CommercialIntegrationTest` passou com 6 testes e 392 asserções. Pint, verificação de sintaxe do roteiro e `git diff --check` passaram.

## Conclusão da solicitação e orientação da barra

**22/12/2026 · ATD-02, ATD-06 e DEV-ATD-02.** Na demonstração Atlas, a conferência no Firefox confirmou que **Solicitação concluída** aparece com a data do encaminhamento, antes de **Aguardando proposta**. A ação abre o formulário e o primeiro salvamento cria a proposta. A consulta preservou os dados da ficha.

O marco usa o evento existente e permanece após a elaboração. O perfil que só vê a solicitação tem um único cartão de conclusão. A barra orienta a ação autorizada e diferencia a abertura da prévia ou do formulário da confirmação efetiva. Um impedimento tem prioridade sobre a orientação. Reutilizadas as permissões das ações de Solicitações, Propostas, Ordens de serviço, Execução, Certificados e custódia, sem mudança de acesso ou de banco.

O [teste de integração](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) e o [roteiro de navegador](../../../tests/Browser/service-cases.cjs) cobrem a sequência dos cartões, o acesso por perfil, a origem direta, a ausência de criação ao navegar e a orientação da etapa. A seleção passou com 14 testes e 632 asserções em MySQL. Chrome com dados fictícios em 1366, 820 e 390 px. [Espera pela proposta](orientacao/fluxo-proposta-820.png) · [Celular](orientacao/fluxo-proposta-390.png) · [Aprovação](orientacao/fluxo-aprovacao-820.png) · [Execução](orientacao/fluxo-execucao-390.png). Passaram Pint nos arquivos PHP alterados, verificação de sintaxe do roteiro, build e `git diff --check`. Homologação com a SEND pendente.

## Iniciar proposta

**22/12/2026 · ATD-02, ATD-06, RN-PRO-001/003/005/007 e UX-16.** Esta mudança substitui a criação no primeiro salvamento do formulário. Em **Aguardando proposta**, a área **Proposta** exibe a folha em consulta mesmo com `subaba=informacoes`. A ficha mantém os dados e itens da solicitação em leitura. A custódia mantém suas ações independentes. **Iniciar proposta** cria a revisão 00 em rascunho, vincula a origem e abre o formulário. Sair sem salvar edições posteriores preserva o rascunho. Não há emissão, reserva de número comercial ou criação de OS nesse clique.

A [ação de conversão](../../../app/Actions/CustomerRequests/ConvertCustomerRequest.php) relê a ficha na empresa ativa, trava o registro e usa os dados da solicitação no servidor. Reutiliza consulta e conversão em **Solicitações** e elaboração em **Propostas comerciais**. Não foram criadas permissões. A edição antecipada pela antiga rota de conversão fica bloqueada nas fichas centralizadas. A proposta direta e as empresas sem ativação mantêm os fluxos anteriores.

A [migração 000069](../../../database/migrations/2026_12_22_000069_allow_pending_details_on_imported_proposal_items.php) foi aplicada em `send_test` e `send_dev` no MySQL local. O teste cobre a importação com valores e a descrição livre com serviço e preço pendentes, o bloqueio de prévia PDF e de emissão, a complementação no formulário, a origem preservada, a tentativa repetida e a recusa para perfil restrito ou outra empresa. A revisão pendente é exibida como **Vencida** após a data de validade no fuso da empresa, conservando o código gravado e bloqueando o aceite tardio.

**Verificação local.** Passaram 76 testes com 1.750 asserções na seleção de Atendimento, solicitações e propostas e a nova execução de 6 testes com 136 asserções após ampliar as verificações do vencimento e do bloqueio de PDF. O teste de concorrência das conversões no MySQL passou com 88 asserções. O [roteiro Chrome](../../../tests/Browser/service-cases.cjs) com as opções `CASE_START_SCREENSHOTS` e `PROPOSAL_SHEET_SCREENSHOTS` passou nos quatro testes selecionados com 122 asserções do PHPUnit. A navegação usou dados de demonstração, com verificações em 1366, 820 e 390 px. O teste do botão confere o destino da navegação e o registro criado. O teste do editor confere o carregamento, a correção de dados, a validação, a confirmação e o descarte. Os cenários usam pedidos diferentes.

| Largura | Folha antes do clique | Rascunho com item a completar |
|---|---|---|
| 1366 px | [Consulta](iniciar-proposta/iniciar-proposta-1366.png) | [Edição](iniciar-proposta/proposta-informacoes-1366.png) |
| 820 px | [Consulta](iniciar-proposta/iniciar-proposta-820.png) | [Edição](iniciar-proposta/proposta-informacoes-820.png) |
| 390 px | [Consulta](iniciar-proposta/iniciar-proposta-390.png) | [Edição](iniciar-proposta/proposta-informacoes-390.png) |

Após posicionar **Salvar rascunho** no fim do formulário para evitar sobreposição aos campos, o teste do editor passou novamente nas três larguras, com 55 asserções. Também passaram Pint nos arquivos PHP alterados, verificação de sintaxe do roteiro, build e `git diff --check`. Homologação com a SEND pendente.

## Documentos antes da criação

**22/12/2026 · DEV-ATD-02 · RN-PRO-001/005 e RN-OS-002/005/007.** Este ajuste substitui a visualização anterior das folhas antes da criação. As capturas anteriores registram o comportamento da época.

- **Proposta** orienta a encaminhar a solicitação enquanto ela está em rascunho. Depois do encaminhamento, informa quando o rascunho da proposta ficará disponível. O acesso direto às subabas também respeita essa condição. **Iniciar proposta** continua na barra e abre o formulário após criar o rascunho.
- **Ordem de serviço** informa que o registro do aceite cria o rascunho. A folha, os dados operacionais e o controle de ampliação aparecem a partir da criação. A liberação para execução continua separada do aceite.

A [ficha](../../../app/Filament/Resources/ServiceCaseResource/Pages/ViewServiceCase.php) monta as folhas apenas com revisões existentes. A [navegação](../../../app/Filament/Support/CaseNavigation.php) mantém as autorizações de consulta, conversão e acesso a rascunhos. Foram reutilizadas as regras de **Solicitações**, **Propostas comerciais**, **Ordens de serviço** e **Recebimento e execução**. Sem mudanças de permissões, banco ou numeração.

| Largura | Antes de iniciar a proposta | Antes do aceite |
|---|---|---|
| 1366 px | [Proposta](antes-da-criacao/iniciar-proposta-1366.png) | [OS](antes-da-criacao/os-pendente-1366.png) |
| 820 px | [Proposta](antes-da-criacao/iniciar-proposta-820.png) | [OS](antes-da-criacao/os-pendente-820.png) |
| 390 px | [Proposta](antes-da-criacao/iniciar-proposta-390.png) | [OS](antes-da-criacao/os-pendente-390.png) |

**Verificação local.** Dos 20 testes de integração selecionados no MySQL, 19 passaram na primeira execução e um encontrou uma view de Fluxo indisponível durante a edição. A nova execução incluiu esse cenário e os quatro cenários do [roteiro de navegador](../../../tests/Browser/service-cases.cjs). Após estabilizar o build e isolar os arquivos fictícios com `TEST_TOKEN=atdsheets`, passaram os 5 testes com 256 asserções. No Chrome, o roteiro verificou as mensagens, a ausência das folhas e do zoom antes da criação, o início da proposta, as folhas já criadas e a paginação da OS com 21 itens nas três larguras. Passaram também Pint nos arquivos PHP alterados, `node --check`, `npm run build` e `git diff --check`. Homologação com a SEND pendente.

## Textos do item da proposta

**22/12/2026 · RN-PRO-001/004/005 · CA-ATD-03/17/19.** Ao adicionar ou editar um item, **Instruções técnicas** e **Observações comerciais** aparecem mesmo vazias, uma abaixo da outra, na largura do formulário. Cada campo indica onde o texto aparecerá. Os dois seguem para o PDF do cliente e somente as instruções técnicas seguem para a OS. A edição continua protegida por `proposals.manage` em **Propostas comerciais**.

[Desktop · 1366 px](textos-do-item/proposta-observacoes-1366.png) · [Tablet · 820 px](textos-do-item/proposta-observacoes-820.png) · [Celular · 390 px](textos-do-item/proposta-observacoes-390.png)

**Verificação local.** PHP 8.5.1, MySQL 8.4 em `send_test` e dados fictícios. Passaram 21 testes selecionados de `ProposalDraftTest` e `CommercialIntegrationTest` (483 asserções), incluindo gravação, descarte, acesso restrito e separação entre instruções e observações. Com `PROPOSAL_SHEET_SCREENSHOTS=1`, o teste `test_case_proposal_form_completes_imported_items_before_emission` passou com 55 asserções. O [roteiro no Chrome](../../../tests/Browser/service-cases.cjs) conferiu a largura dos dois campos, a ordem de foco com Tab e a saída com alterações pendentes nas três telas. Passaram Pint, `node --check`, build do Vite e `git diff --check` nos arquivos da entrega. Homologação com a SEND pendente.

## Equipamentos no item da proposta

**22/12/2026 · RN-PRO-002 · CA-ATD-02/17.** O painel do item apresenta **Equipamentos** e, logo abaixo, o seletor correspondente à escolha do usuário. A tabela compacta mantém os campos anteriores. A permissão de edição continua sendo `proposals.manage` em **Propostas comerciais**.

| Escolha | Desktop | Tablet | Celular |
|---|---|---|---|
| Por tipo e quantidade | [1366 px](equipamentos-proposta/equipamentos-type-1366.png) | [820 px](equipamentos-proposta/equipamentos-type-820.png) | [390 px](equipamentos-proposta/equipamentos-type-390.png) |
| Selecionar equipamento | [1366 px](equipamentos-proposta/equipamentos-asset-1366.png) | [820 px](equipamentos-proposta/equipamentos-asset-820.png) | [390 px](equipamentos-proposta/equipamentos-asset-390.png) |

**Verificação local.** Passaram 9 testes selecionados de `CommercialIntegrationTest` e `ProposalDraftTest` com 231 asserções em PHP 8.5.1 e MySQL 8.4. O cenário `proposta-equipamentos` do [roteiro no Chrome](../../../tests/Browser/service-cases.cjs) verificou a posição dos dois seletores ao trocar a opção. Os testes também cobriram proposta direta, serviço sem equipamento, descarte da troca e restrições de acesso. Pint, verificação de sintaxe do JavaScript, build do Vite e `git diff --check` passaram. Homologação com a SEND pendente.

## Inclusão progressiva de itens

**23/12/2026 · DEV-ATD-03 · RF-04 e RF-05 · RN-SRV-002 e RN-PRO-003/005.** [Adicionar e editar](../../../app/Filament/Support/CaseItemFields.php) compartilham o painel da ficha de Atendimento. Na inclusão, o operador escolhe o equipamento antes do serviço. Ao editar, pode conferir os detalhes imediatamente. As capturas anteriores em que todos os campos apareciam ao adicionar continuam como registro da versão anterior.

A escolha por tipo e a seleção de um equipamento identificado filtram os serviços pela compatibilidade do catálogo ativo. Quando só há uma opção, a seleção automática usa o mesmo tratamento de preço e modalidade da seleção manual. A troca preserva o serviço compatível e o texto digitado. **Sem equipamento** permite selecionar um serviço que dispensa equipamento. Na solicitação, limpar essa seleção permite salvar só a descrição. A proposta mantém a exigência de completar os itens antes da emissão.

**Acesso.** Reutilizadas as permissões de consulta e gestão em **Solicitações**, elaboração em **Propostas comerciais** e manutenção de tipos, equipamentos e serviços em **Cadastros**. [ProposalRegistration](../../../app/Actions/Proposals/ProposalRegistration.php) permite cadastrar o equipamento antes do serviço na proposta vinculada ao atendimento, verificando o cliente salvo, a empresa e a autorização de edição ou revisão. A criação de equipamento continua exigindo permissão própria. Nenhuma alteração de catálogo de permissões ou de banco de dados.

| Largura | Abrir a inclusão | Descrição e serviço único | Editar item por tipo |
|---|---|---|---|
| 1366 px | [Início](inclusao-progressiva/inicial-1366.png) | [Sem equipamento](inclusao-progressiva/sem-equipamento-1366.png) | [Proposta](inclusao-progressiva/equipamentos-type-1366.png) |
| 820 px | [Início](inclusao-progressiva/inicial-820.png) | [Sem equipamento](inclusao-progressiva/sem-equipamento-820.png) | [Proposta](inclusao-progressiva/equipamentos-type-820.png) |
| 390 px | [Início](inclusao-progressiva/inicial-390.png) | [Sem equipamento](inclusao-progressiva/sem-equipamento-390.png) | [Proposta](inclusao-progressiva/equipamentos-type-390.png) |

**Verificação local.** PHP 8.5.1, MySQL de teste e Chrome com dados fictícios. Na seleção inicial de 59 testes, o cenário de abertura do atendimento ainda tentava definir a modalidade antes de escolher o equipamento. Atualizado para usar **Sem equipamento** com serviço de modalidade flexível, passou isoladamente e na seleção final de 18 testes com 548 asserções.

A execução final incluiu [integração comercial](../../../tests/Feature/Proposals/CommercialIntegrationTest.php), [cadastros e solicitações](../../../tests/Feature/CustomerRequests/CustomerRequestTest.php) e o [roteiro do Chrome](../../../tests/Browser/service-cases.cjs) com `CASE_ADD_SCREENSHOTS=1` e `PROPOSAL_SHEET_SCREENSHOTS=1`. Verificados inclusão, edição, serviços compatíveis, relato sem serviço, troca de preços, bloqueio de serviço incompatível, acesso restrito e isolamento entre clientes. O roteiro percorreu 1366, 820 e 390 px, inclusive a confirmação de descarte. Passaram Pint nos arquivos PHP alterados, `node --check`, `npm run build` e `git diff --check`. Homologação com a SEND pendente.

## Classificação prevista no item

**23/12/2026 · DEV-ATD-03 · RN-SRV-005/006 e RN-CER-006.** Em **Adicionar item** e **Editar item**, o [texto de consulta](../../../app/Filament/Support/RegistrationActions.php) acompanha o serviço escolhido ou cadastrado no painel. O catálogo ativo da empresa fornece o padrão. Na revisão comercial e no planejamento vinculado ao aceite, a indicação preserva a previsão original quando o serviço permanece o mesmo. O texto desaparece ao limpar o serviço. A confirmação efetiva continua na execução.

A consulta usa o acesso existente ao editor em **Solicitações** (`customer_requests.view` e `customer_requests.manage`), **Propostas comerciais** (`proposals.manage`) e **Ordens de serviço** (`work_orders.manage`). Sem nova permissão, alteração de esquema ou gravação pelo indicador.

**Verificação local.** PHP 8.5.1 e MySQL 8.4 de teste. Passaram 22 testes com 716 asserções na seleção de [integração comercial](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) e [solicitações](../../../tests/Feature/CustomerRequests/CustomerRequestTest.php). A cobertura inclui as quatro indicações, seleção automática, cadastro rápido, troca e limpeza do serviço, alteração posterior do catálogo e acesso restrito. O [roteiro em Chrome](../../../tests/Browser/service-cases.cjs) usou dados fictícios com `CASE_ADD_SCREENSHOTS=1` e `PROPOSAL_SHEET_SCREENSHOTS=1`. Passaram Pint, verificação do JavaScript e build. Homologação com a SEND pendente.

[Proposta em 1366 px](classificacao-prevista/equipamentos-type-1366.png) · [Solicitação em 820 px](classificacao-prevista/sem-equipamento-820.png) · [Proposta em 390 px](classificacao-prevista/equipamentos-type-390.png)

## Atalho para o item de origem

Em 23/12/2026, o painel de itens da proposta no Atendimento deixou de exibir **Consultar item da solicitação**. O formulário avulso mantém o atalho. A alteração em [ProposalResource](../../../app/Filament/Resources/ProposalResource.php) preserva a referência ao item original e as permissões existentes. Os três testes selecionados em [CommercialIntegrationTest](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) passaram com 84 asserções, incluindo a ausência do link no painel e a preservação do vínculo após salvar. Pint e `git diff --check` passaram.

## Cancelamento de solicitações e identificação dos documentos

**23/12/2026 · ATD-04, ATD-06, RF-04, RF-05, RF-06, RF-09 e RF-10.** Desenvolvimento local em PHP 8.5.1. As [migrations 000103 e 000104](../../engenharia/schema.md) foram aplicadas em `send_dev`, lote 55. A conferência encontrou uma chave `customer_requests.cancel`, nenhuma atribuição automática e quatro versões novas de manômetro. Não houve implantação nem cópia de registros para produção.

- **Perfis.** Em **Solicitações**, combinar **Consultar solicitações de clientes** e **Cancelar solicitações de clientes**. A [política](../../../app/Policies/CustomerRequestPolicy.php) verifica a autorização efetiva nos dois fluxos. A [ação](../../../app/Actions/CustomerRequests/ManageCustomerRequests.php) exige justificativa, versão atual e, em empresas com Atendimento, devolução dos equipamentos pendentes. A permissão da OS continua independente.
- **Proposta e OS.** A [proposta v4](../../../resources/views/pdf/proposal-v4.blade.php) separa a prévia em rascunho da folha emitida. O [renderizador](../../../app/Services/Documents/PdfRenderer.php) retira a marca de demonstração do cabeçalho e do rodapé da OS. O [teste da revisão](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) simula falha ao gerar o arquivo após a liberação e recupera o PDF da mesma OS.
- **Certificado.** O [modelo nativo v2](../../../resources/views/pdf/pressure-gauge-reference-v2.blade.php) aplica-se aos novos rascunhos de manômetro. Os documentos que já têm versão vinculada preservam seu modelo. Permanecem os avisos de rascunho e de ausência de validade técnica quando aplicáveis. A mudança não altera autorização técnica, aprovação, numeração, arquivos externos, PDFs publicados ou restrições de ambiente.
- **Validação de acesso.** Foram aprovados 69 testes, com 1.215 asserções, em `send_test`. A seleção incluiu `PermissionGroupsTest`, `RbacTest`, `TeamSettingsTest`, `CustomerRequestTest`, `AssetCustodyTest` e os casos de cancelamento, conclusão e anexos da ficha. O [teste no navegador](../../../tests/Browser/role-permissions.cjs) exercitou a busca e a seleção da permissão em 1440 e 390 px.
- **Validação de documentos.** A seleção final passou em 9 testes, com 620 asserções. Foram exercitados [folha, PDF e compartilhamento](../../../tests/Feature/Proposals/ProposalSheetTest.php), [emissão e revisão](../../../tests/Feature/Proposals/ProposalIssuanceTest.php), recuperação da OS, [modelos de manômetro, publicação, QR e portal](../../../tests/Feature/Certificates/CertificateDraftTest.php). A leitura com `pdftotext` incluiu proposta, OS e certificado publicado. A verificação foi dirigida aos fluxos alterados.
- **Validação estática.** `vendor/bin/pint --test` nos arquivos PHP da alteração, `node --check tests/Browser/role-permissions.cjs`, `npm run build` e `git diff --check` passaram. O aceite dos modelos e a liberação do ambiente oficial permanecem [pendentes](../../planejamento/pendencias.md#decisões-prioritárias).

## Impressão da OS e numeração centralizada

**23/12/2026 · RF-05, RF-06, RF-07 e RF-14.** Verificação local em PHP 8.5.1 e MySQL. Sem implantação em produção.

- **Impressão.** O [controle de acesso](../../../app/Http/Controllers/WorkOrderPrintController.php) reutiliza a consulta da ficha e da OS. A [via operacional](../../../resources/views/filament/service-cases/work-order-print.blade.php) compartilha a folha FM-COM-002 com a ficha. O [teste no Chrome](../../../tests/Browser/work-order-print.cjs) interceptou a chamada ao diálogo nativo e gerou a saída de impressão em duas páginas para 21 itens. Conferiu repetição do comando, paginação e ocultação dos controles. Não houve impressão física.
- **Execução.** O [teste de integração](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) simulou falha do PDF e conferiu consulta, autorização de execução e impressão por técnico, sem criação do arquivo privado. Cobriu também rascunho, revisão incorreta, cancelamento, perfil sem acesso à OS e outra empresa. A recuperação do PDF da mesma revisão continua disponível a quem pode gerá-lo.
- **Proposta.** A alteração de preço cabe ao comercial e requer nova revisão após a emissão. Foram exercitados ajuste manual, impacto de classificação, conservação da OS quando muda apenas o preço e [preservação dos bytes após alteração da marca](../../../tests/Feature/Proposals/ProposalIssuanceTest.php).
- **Numeração.** A [tela](../../../app/Filament/Pages/NumberingSettings.php) mostra a próxima referência do Atendimento sem consumir o contador. A [suíte específica](../../../tests/Feature/Numbering/DocumentNumberingTest.php) verificou empresa, período, prévias, bloqueio de ajustes independentes em proposta e OS, fluxos anteriores e alertas de séries sem vínculo.
- **Atlas em desenvolvimento.** A simulação `php artisan send:service-cases ui-preview-atlas 1000` sem `--apply` encontrou 31 grupos para 31 atendimentos e nenhuma exceção antes e depois da limpeza. O contador estava em 1013 e a referência 1014 estava livre. Foi removida exclusivamente a série fictícia de laudo `demo-laudo`, inativa, sem vínculo, contador ou número. Na época, o comando de demonstração `PrepareUiPreview.php` deixou de criá-la. O comando foi [removido posteriormente](../Operacao/README.md). A conferência manteve 27 números de proposta e OS e o mesmo manifesto de 37 arquivos.
- **Resultados.** `vendor/bin/phpunit tests/Feature/Numbering/DocumentNumberingTest.php` passou com 19 testes e 317 asserções. A seleção de OS e propostas passou com 11 testes e 464 asserções. Validação dirigida, sem execução integral da suíte.

## Modalidade de atendimento

27/12/2026 · ATD-02 · RN-LOC-001

Em **Novo atendimento** e na criação avulsa de solicitação, o [campo de modalidade](../../../app/Filament/Support/ItemModes.php) exibe **Externo** com “Nas instalações do cliente” e **Laboratório** com “Nas instalações permanentes”. Laboratório começa selecionado. Clicar na opção ativa limpa a escolha. Os seletores, filtros e resumos usam os nomes curtos. Os códigos gravados, as regras de modalidade exclusiva e os modelos de documentos foram preservados.

| Largura | Laboratório · tema claro | Externo · tema escuro |
| --- | --- | --- |
| 1366 px | [Desktop](modalidade-1366.png) | [Desktop](modalidade-1366-escuro.png) |
| 820 px | [Tablet](modalidade-820.png) | [Tablet](modalidade-820-escuro.png) |
| 390 px | [Celular](modalidade-390.png) | [Celular](modalidade-390-escuro.png) |

Verificação local no Chrome com dados fictícios nas três larguras. Seleção por clique, Enter e espaço, troca de foco por Tab, limpeza da escolha e ausência de rolagem horizontal. CustomerRequestTest verifica o padrão, a rejeição de `both` na abertura e a gravação de `field`. As permissões existentes de **Solicitações** continuam sendo `customer_requests.view` e `customer_requests.manage`. Sem alterações no banco e nas políticas de acesso.

Validação local conjunta da modalidade e da [lista de tipos de instalação](../Cadastros/localizacao.md#lista-de-tipos-de-instalação) com PHP 8.5.1 e MySQL de testes. Passaram 70 testes com 1.191 asserções na seleção de solicitações, modalidade, propostas, serviços, OS, permissões, descarte, CEP e clientes, incluindo duas verificações temporárias no Chrome. Uma verificação complementar temporária no WebKit passou com 21 asserções. Também passaram Pint nos arquivos PHP alterados, a verificação de sintaxe dos três testes de navegador, o build e a conferência de espaços nas alterações rastreadas. Homologação pela SEND pendente.
