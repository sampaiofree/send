# Modalidade por equipamento no atendimento

27/12/2026 · RN-EXE-005 e CA-05 · [Especificação § 4.3](../../../modulos/atendimento/SEND-PRD-Servicos-e-Equipamentos-v1.0.md#43-modalidade-do-equipamento)

Em **Equipamentos e serviços → Equipamentos**, o equipamento CAMPO-01 tem dois serviços externos. A tabela mostra **Não se aplica**, sem ação de recebimento ou pendência de recibo. LAB-02 e LIVRE-03 permitem entrada física. O primeiro tem serviço de laboratório e o segundo ainda não tem serviço.

[Desktop · 1366 px](modalidade-1366.png) · [Tablet · 820 px](modalidade-820.png) · [Celular · 390 px](modalidade-390.png)

## Verificação local

PHP 8.5.1, MySQL 8.4 em `send_test`, dados fictícios. As execuções abaixo têm testes em comum.

- Regressão de solicitações, propostas, OS, execução, custódia e permissões com PHPUnit. Passaram 33 testes com 995 asserções.
- Verificação complementar de modalidade, fluxo e catálogo. Passaram 10 testes com 377 asserções. Abrange a alteração do padrão herdado, conflitos entre serviços, recebimento indevido, custódia em aberto, registros legados e devoluções. O catálogo bloqueia mudanças que criariam conflitos em solicitações abertas.
- Chrome e Livewire com `CASE_EQUIPMENT_MODE_SCREENSHOTS=1` e `CASE_ADD_EQUIPMENT_SCREENSHOTS=1` em [CommercialIntegrationTest](../../../../tests/Feature/Proposals/CommercialIntegrationTest.php). Passaram 2 testes com 118 asserções. O [roteiro de navegador](../../../../tests/Browser/service-cases.cjs) confere a tabela, o menu sem **Receber** para CAMPO-01 e a interação por teclado com o painel de inclusão nas três larguras. O Livewire verifica a visibilidade de **Registrar recebimento agora** conforme a seleção.
- Passaram as verificações de plataforma do Composer, Pint nos arquivos PHP da entrega, `node --check tests/Browser/service-cases.cjs`, `npm run build -- --no-emptyOutDir` e `git diff --check` no escopo.

## Acesso e dados

As ações preservam as permissões existentes em **Solicitações** (`customer_requests.manage`), **Propostas comerciais** (`proposals.manage`), **Ordens de serviço** (`work_orders.manage`, `work_orders.revise` e `work_orders.release`), **Recebimento e execução** (`asset_custody.record` e `executions.record`) e **Cadastros** (`services.manage`). A modalidade é calculada a partir dos vínculos. Não houve migração, alteração de perfis ou regravação de documentos.

A homologação pela SEND permanece pendente. Ver [roteiro](../../../planejamento/homologacao.md#serviços-e-equipamentos).
