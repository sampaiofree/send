# Ordem dos serviços no atendimento

27/12/2026 · Validação local com dados fictícios em MySQL 8.4 (`send_test`), PHP 8.5.1 e Chrome. [Critérios do módulo](../../../modulos/atendimento/SEND-PRD-Servicos-e-Equipamentos-v1.0.md#41-cadastro-orientado-pelo-serviço)

Em **Equipamentos e serviços → Serviços**, o ícone à esquerda do número permite arrastar uma linha. **Ações** oferece as direções disponíveis. Com menos de dois serviços, na consulta de uma proposta emitida e na OS, a tabela omite os controles. Cada movimento confirmado atualiza a numeração e grava um evento no histórico.

| Largura | Tabela | Menu da primeira linha |
|---|---|---|
| 1366 px | [Serviços](ordem-1366.png) | [Mover para baixo](mover-1366.png) |
| 820 px | [Serviços](ordem-820.png) | [Mover para baixo](mover-820.png) |
| 390 px | [Serviços](ordem-390.png) | [Mover para baixo](mover-390.png) |

## Acesso e validação

- A solicitação em rascunho usa **Solicitações** (`customer_requests.manage`). A proposta em rascunho usa **Propostas comerciais** (`proposals.manage`). Ambas exigem acesso à ficha aberta e a política de edição do documento. Nenhuma nova permissão.
- [Testes de integração](../../../../tests/Feature/Proposals/CommercialIntegrationTest.php) com filtro `test_case_service_order` cobrem arranjo da lista, inclusão posterior, conversão, snapshot da emissão, aceite, planejamento da OS e cópia para revisão. Conferem preços, total e vínculos, além de rejeitar versão obsoleta, posição inválida, item de outro pedido, usuário de outra empresa, perfil de consulta e tentativa com edição aberta.
- [Teste no Chrome](../../../../tests/Browser/service-cases.cjs) com `CASE_REORDER_SCREENSHOTS=1` verifica tabela e menu em três larguras. Em 1366 px, move pelo teclado, arrasta a primeira linha para a última posição e move pelo menu, conferindo a sequência e a numeração a cada operação.

Na execução isolada com `CASE_CAPTURE_WIDTH=390`, o clique em **Mover para baixo** trocou os dois primeiros serviços e manteve o terceiro no lugar. O Chrome simulou a largura de celular em computador.

O PHPUnit concluiu 39 testes com 1.087 asserções entre integração comercial, conversão, rascunhos, auditoria e permissões. As execuções no Chrome foram adicionais. Passaram também `vendor/bin/pint --test` nos arquivos PHP da alteração, `node --check tests/Browser/service-cases.cjs` e `npm run build -- --no-emptyOutDir`.

A [migração](../../../../database/migrations/2026_12_27_000002_add_case_item_sort_order.php) foi aplicada nas bases locais de desenvolvimento e teste. A emissão simulada verifica o conteúdo do snapshot com renderizador de PDF substituído no teste. A homologação com a SEND segue no [roteiro do piloto](../../../planejamento/homologacao.md#serviços-e-equipamentos).
