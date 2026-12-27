# Atendimento · Tabela de execução

**24/12/2026 · Verificação local com dados fictícios.** [PRD de execução, seção 4.1 e AC01–AC09](../../modulos/operacao/SEND-PRD-Execucao-de-Servicos-v1.0.md#41-tabela-de-serviços) · [Fluxo de certificados](../../modulos/atendimento/SEND-PRD-Atendimento-Execucao-Certificados-v1.0.md).

## Cenário observado

Uma linha comercial com três calibrações de pressão aparece em três linhas operacionais. João iniciou o serviço do M01. O M02 já tem vínculo e pode ser iniciado. A terceira vaga permite vincular um ativo ou selecionar o equipamento durante o início. M03 foi identificado no atendimento e continua disponível em Equipamentos. A identificação por si só não cria uma quarta linha.

| Operação | Desktop | Tablet | Celular |
|---|---|---|---|
| Tabela | [1366](execucao-tabela-1366.png) | [820](execucao-tabela-820.png) | [390](execucao-tabela-390.png) |
| Vincular equipamento | [1366](vinculo-1366.png) | [820](vinculo-820.png) | [390](vinculo-390.png) |
| Iniciar com equipamento | [1366](inicio-vinculado-1366.png) | [820](inicio-vinculado-820.png) | [390](inicio-vinculado-390.png) |
| Selecionar no início | [1366](inicio-sem-vinculo-1366.png) | [820](inicio-sem-vinculo-820.png) | [390](inicio-sem-vinculo-390.png) |
| Ficha técnica | [1366](execucao-ficha-1366.png) | [820](execucao-ficha-820.png) | [390](execucao-ficha-390.png) |

## Implementação e verificação

- [ExecutionBoard](../../../app/Filament/Support/ExecutionBoard.php) calcula os saldos da revisão liberada. A paginação expande apenas as unidades da página. As ocorrências ficam ligadas à origem e os saldos fracionários preservam as casas decimais.
- [LinkExecutionAsset](../../../app/Actions/Executions/LinkExecutionAsset.php) verifica a OS e a revisão em transação. Usa a autorização de registro de execução e as validações de cliente, tipo e capacidade de `ItemEquipment`. O início continua em `RecordExecutionItem`. Reutiliza `executions.record` na categoria **Recebimento e execução**. A gestão de ativos mantém suas permissões próprias. Não há novas permissões, migrações ou alterações no fluxo de emissão.
- [Testes da tabela](../../../tests/Feature/Executions/ExecutionBoardTest.php) exercitam paginação de grandes quantidades, busca, responsáveis, saldo fracionário, repetição, cancelamento, destinação, adicional e isolamento de dados.
- [Integração](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) com o [Chrome](../../../tests/Browser/service-cases.cjs) usa HTML do Laravel em teste, requisições Livewire e os recursos locais compilados. Confere a estrutura da tabela, abertura pelo teclado, fechamento com Escape, filtros, ausência de diálogo nativo e largura do conteúdo.
- Para reproduzir, usar o ambiente MySQL de testes do projeto e o Chrome configurado. Após `npm run build`, executar `CASE_EXECUTION_SCREENSHOTS=1 CASE_CAPTURE_DIR=/private/tmp/send-execucao-tabela vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php --filter test_execution_service_drawer_and_queue`.

## Resultados locais

- PHP 8.5.1. `composer validate`, `composer check-platform-reqs --lock`, Pint nos arquivos PHP da entrega, `node --check tests/Browser/service-cases.cjs`, `npm run build` e `git diff --check` concluídos com sucesso.
- `vendor/bin/phpunit tests/Feature/Executions` executou 45 testes. Seis encontraram bloqueios concorrentes na base compartilhada `send_test` (1205 e 1213). A rodada seguinte incluiu os seis, o novo teste de acesso ao vínculo e os demais testes da tabela. Os 10 passaram com 138 asserções.
- `test_execution_service_drawer_and_queue` e `test_case_traceable_pair_preserves_individual_custody_and_execution` passaram com 145 asserções. A integração confirmou a atribuição independente a dois técnicos e o filtro pessoal. No Chrome, **Continuar editando** preservou a justificativa após Escape. **Descartar** fechou o painel sem outro aviso e manteve as duas linhas pendentes.

## Limites

A validação local não substitui a homologação da SEND com técnicos simultâneos e lotes reais. As capturas foram geradas com um perfil técnico restrito. A emissão e a assinatura oficiais seguem as pendências do projeto.
