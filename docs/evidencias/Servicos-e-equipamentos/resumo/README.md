# Serviços no resumo do atendimento

27/12/2026 · Validação local com PHP 8.5.1 Herd, MySQL 8.4 em `send_test` e Chrome. [Critérios do módulo](../../../modulos/atendimento/SEND-PRD-Servicos-e-Equipamentos-v1.0.md#41-cadastro-orientado-pelo-serviço) · CA-ATD-03 e RN-PRO-002.

Em **Atendimento → Resumo**, o cartão **Serviços** reutiliza a [tabela da ficha](../../../../resources/views/filament/service-cases/items-table.blade.php). Mostra todas as linhas na ordem salva, com modalidade, quantidade, contadores de vínculos e **Ver detalhes**. O rodapé exibe a soma das quantidades e o total financeiro autorizado. No celular, a tabela tem rolagem horizontal e o rodapé permanece visível.

[Computador · 1366 px](servicos-1366.png) · [Tablet · 820 px](servicos-820.png) · [Celular · 390 px](servicos-390.png)

## Acesso

A consulta segue as políticas do atendimento e do documento que fornece as linhas. **Solicitações** controla leitura e edição do pedido. **Propostas comerciais** controla o acesso aos valores. A consulta exclusiva de **Ordens de serviço** omite preços. A mudança preserva as permissões existentes e dispensa migração.

Os contadores no resumo são informativos. As ações de vincular equipamentos e serviços ficam ocultas também no Filament. O cabeçalho leva à aba **Serviços** com o rótulo **Editar serviços**, **Gerenciar serviços** para uma lista editável vazia ou **Ver serviços** para consulta.

## Validação

O [teste de navegador](../../../../tests/Browser/service-cases.cjs) usa `CASE_SUMMARY_SERVICES_SCREENSHOTS=1` com o filtro `test_case_service_order_survives` nos [testes de integração](../../../../tests/Feature/Proposals/CommercialIntegrationTest.php). As capturas usam um atendimento fictício com três linhas reordenadas, um equipamento vinculado e total estimado de R$ 33,00. O teste confere a ordem, o atalho, a ausência de ações de alteração, a abertura dos detalhes pelo teclado, o fechamento por Escape e a volta do foco à linha.

Os 13 cenários selecionados passaram entre as execuções do PHPUnit. Um deles precisou ser repetido após bloqueio temporário na carga de permissões do banco de testes. A última execução reuniu quatro cenários, com 323 asserções, incluindo a navegação por teclado e o acesso aos valores pela rolagem horizontal em 390 px. Também passaram o Pint dos arquivos PHP alterados, a verificação de sintaxe do roteiro de navegador e o build do Vite.

A [homologação com a SEND](../../../planejamento/homologacao.md#serviços-e-equipamentos) permanece pendente. O Chrome simulou as três larguras em computador.
