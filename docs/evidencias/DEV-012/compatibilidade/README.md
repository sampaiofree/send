# Serviço e equipamento no Atendimento e no catálogo

Verificação local de 26/12/2026 · RF-04, RN-SRV-003, RN-EXE-002, AC01 e AC02 de Serviços e equipamentos.

## Comportamento

| Situação | Resultado |
|---|---|
| Primeiro serviço, sem tipos cadastrados | **Todos os tipos** inclui tipos atuais e futuros. O cadastro também permite criar o primeiro tipo. |
| Compatibilidade restrita | **Tipos específicos** exige um ou mais tipos da empresa. É possível cadastrar e selecionar um tipo sem sair do painel. |
| Solicitação ou proposta sem tipo ou ativo | O serviço vem primeiro. **Identificar depois** mantém o catálogo ativo completo, inclusive serviços específicos. A solicitação aceita apenas o relato. |
| Tipo ou equipamento informado | Filtrar por compatibilidade. Preservar a escolha válida. Se o filtro encontrar apenas uma opção, sugerir o serviço com aviso. |
| Serviço com um tipo específico | Sugerir o tipo apenas se a identificação for obrigatória na execução. |
| Execução | **Exigir identificação do equipamento na execução** vem ativado. Desativar permite executar sem ativo se o plano não tiver tipo, equipamento ou vínculo. O modelo nativo ainda exige identificação e um único tipo. |

A edição mantém o código automático fora do painel e mostra a descrição comercial. A compatibilidade e a exigência de identificação usam os dois campos já existentes. Não há migração. Os preços, permissões e documentos históricos permanecem independentes da escolha de compatibilidade.

## Telas no Chrome

| Fluxo | Evidência local |
|---|---|
| Inclusão no catálogo | [Todos os tipos e cadastro rápido no celular](atalho-390.png) · [Tipos específicos no desktop](selecionado-1440.png) |
| Edição do serviço | [Desktop](editar-1440.png) · [Celular](editar-390.png) |
| Adicionar serviço no Atendimento | [Desktop](inicial-1366.png) · [Celular](inicial-390.png) |
| Escolha sem equipamento | [Catálogo no celular](servicos-390.png) · [Item no tablet](identificar-depois-820.png) |

Os cenários usam empresas, clientes e serviços fictícios. O [teste do catálogo](../../../../tests/Browser/service-type.cjs) verifica criação e edição em 1440 e 390 px, navegação por teclado e descarte com preservação do serviço. O [teste do Atendimento](../../../../tests/Browser/service-cases.cjs) verifica a etapa `itens-inclusao` em 1366, 820 e 390 px, alternando o modo de identificação e selecionando um serviço sem informar o equipamento.

## Permissões

O serviço exige `services.manage`. A criação de tipos exige `asset_types.manage`. O atalho também respeita a autorização sobre o registro de origem. Solicitação, proposta, planejamento, recebimento e execução mantêm as respectivas permissões de consulta e operação. Nenhuma categoria de permissões mudou.

## Verificações automatizadas

Foram verificados 209 casos distintos em rodadas de PHPUnit com PHP 8.5.1 e MySQL 8.4 em `send_test`. Todos passaram ao menos uma vez. Os grupos abaixo se sobrepõem. A homologação com a SEND continua pendente.

| Rodada | Resultado |
|---|---|
| Catálogo, configuração da empresa, solicitações, cadastro rápido, permissões, execução e certificados | 156 casos. Foram atualizadas duas expectativas que descartavam um serviço ainda compatível. Ambas passaram nas rodadas seguintes. |
| Chrome, solicitação e proposta com cadastro rápido | 12 testes e 326 verificações passaram. |
| Configuração inicial, catálogo, permissões, solicitação e recebimento | 75 testes e 1.262 verificações passaram. |
| Integração comercial, planejamento, execução, recebimento e laudo sem ativo | A primeira seleção de 29 casos teve uma falha de leitura do PDF de teste. A leitura passou nas duas repetições. Na seleção ampliada de 40, os 29 passaram e dois casos adicionais encontraram bloqueio mútuo do MySQL na preparação dos dados. Ambos passaram ao repetir separadamente. |

Execução com `php -d memory_limit=768M vendor/bin/phpunit`. O limite inicial de 128 MB foi insuficiente ao renderizar 50 itens no teste de solicitação. Para reproduzir as capturas, definir `SEND_SERVICE_SCREENSHOTS` e `CASE_CAPTURE_DIR` com a pasta de saída e `CASE_ADD_SCREENSHOTS=1`. Executar `ServiceTypeBrowserTest` e o cenário `test_case_item_without_equipment_keeps_the_active_catalog_and_accepts_a_report` de `CommercialIntegrationTest` com Chrome instalado.

Também passaram `composer validate`, `composer check-platform-reqs --lock`, `vendor/bin/pint --test` nos arquivos PHP selecionados, `node --check` nos dois roteiros de navegador, `npm run build` e `git diff --check`.
