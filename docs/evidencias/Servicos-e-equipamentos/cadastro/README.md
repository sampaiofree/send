# Cadastro de equipamento pelo atendimento

26/12/2026 · Validação local com dados fictícios · PHP 8.5.1 do Herd e MySQL 8.4 na base send_test.

## Comportamento

A [RN-ATV-008](../../../produto/BRD_2.md#3-clientes-unidades-e-equipamentos-rf-02-rf-03) restringe o cadastro operacional a uma ficha salva. A lista geral e o detalhe do cliente permitem consultar e editar. A rota avulsa foi retirada. Em empresas ainda sem ficha centralizada, os documentos antigos permitem selecionar equipamentos existentes. Não foi criado atendimento retroativo.

A ação **Cadastrar e adicionar ao atendimento** confirma a criação e identifica o equipamento no mesmo atendimento. O cliente fica fixo. Antes de confirmar, o operador pode descartar o cadastro. Depois da confirmação, descartar a edição do item mantém o equipamento na ficha. Os vínculos de serviço, a entrada física e a execução dependem das suas próprias ações.

A exceção é o [acervo, AC18](../../../modulos/certificados/SEND-PRD-Importacao-de-Certificados-v1.0.md). O equipamento continua opcional, com **Salvar e selecionar** na importação ou no vínculo posterior. O acervo não cria atendimento.

## Verificação

- A permissão `assets.manage` permanece em **Cadastros**. A criação requer também autorização da etapa ou de importação do acervo. Nenhum perfil recebeu permissão nova.
- [AssetTest](../../../../tests/Feature/Assets/AssetTest.php) cobre URL antiga, rejeição sem origem, cadastro com cliente fixo, preservação após descarte, dados técnicos opcionais, duplicidade e edição. Uma falha durante a identificação reverte ativo, contador e auditoria.
- [Cadastro rápido](../../../../tests/Feature/Filament/RegistrationActionsTest.php) cobre o bloqueio em formulário genérico. [Importação](../../../../tests/Feature/Certificates/ArchiveImportDrawerTest.php) verifica PDF, QR, data e equipamento selecionado. [Permissões do acervo](../../../../tests/Feature/Certificates/ImportExistingCertificateTest.php) cobrem a separação entre clientes e a ausência de atendimento artificial.
- [Navegação do cliente](../../../../tests/Feature/Customers/CustomerNavigationTest.php) verifica acesso, retirada da permissão e ausência do atalho. O [teste de navegador](../../../../tests/Browser/service-cases.cjs) abre **Apenas adicionar**, confere o botão e o aviso, usa Escape, continua a edição com o valor preservado e descarta o cadastro.
- Capturas da ficha em [1366 px](cadastro-equipamento-1366.png), [820 px](cadastro-equipamento-820.png) e [390 px](cadastro-equipamento-390.png). A execução usou Chrome local e `CASE_IDENTIFY_SCREENSHOTS=1` no cenário `test_identification_lists_only_case_assets_without_receipt_or_automatic_link`.

## Resultados locais

Em rodadas direcionadas de `php -d memory_limit=768M vendor/bin/phpunit`, 97 testes distintos passaram após repetição dos casos afetados por bloqueios do MySQL. A contagem exclui repetições e não corresponde à suíte completa.

| Cobertura | Testes distintos |
|---|---:|
| AssetTest, incluindo proprietário, perfil restrito, isolamento, reversão, cancelamento e reutilização | 18 |
| AssetCustodyTest e CustodyReceiptTest | 11 |
| CustomerNavigationTest, RegistrationActionsTest e PermissionGroupsTest | 13 |
| RequestEquipmentTest, SaveAndGenerateProposalTest e cenários de CustomerRequestTest | 21 |
| Cenários de CommercialIntegrationTest, ProposalDraftTest e WorkOrderTest | 8 |
| ExecutionBoardTest e inclusão em campo de ExecutionItemTest | 6 |
| ArchiveImportDrawerTest, ImportExistingCertificateTest e dois cenários de CertificateDraftTest | 20 |

Duas rodadas encontraram deadlock na preparação de dados em `asset_types` e `service_cases`. A repetição do grupo com acervo passou com 57 testes e 788 asserções. A execução final de `vendor/bin/phpunit tests/Feature/Assets/AssetTest.php` passou com 18 testes e 267 asserções. A verificação no Chrome integrou uma rodada de quatro cenários do atendimento com 207 asserções. As capturas registram o painel no momento da verificação, antes da alteração paralela nas instalações. A cobertura de cadastro e localização no Livewire foi repetida após essa alteração.

Também passaram `composer validate`, `composer check-platform-reqs --lock`, `vendor/bin/pint --test` nos arquivos envolvidos, `node --check` nos dois roteiros de navegador e `npm run build` com saída temporária.

A [homologação com a SEND](../../../planejamento/homologacao.md#serviços-e-equipamentos) permanece pendente.

## Cadastro em Equipamentos do serviço · 27/12/2026

Na solicitação com vagas disponíveis, **Cadastrar novo equipamento** fica abaixo da busca. O formulário usa o cliente e o serviço da linha salva e sugere o tipo compatível. A permissão **Gerenciar equipamentos** (`assets.manage`, em **Cadastros**) continua combinada com a autorização da etapa.

O roteiro `itens-vincular` de `tests/Browser/service-cases.cjs` abriu o painel pelo teclado, acionou o cadastro e voltou com Escape. No celular, também manteve a seleção ao continuar editando e confirmou o vínculo. Capturas do Chrome com atendimento fictício na base local `send_test` em [1366 px](painel-itens-vincular-1366.png), [820 px](painel-itens-vincular-820.png) e [390 px](painel-itens-vincular-390.png).

O cenário `test_service_link_drawer_registers_equipment_without_receipt` de `CommercialIntegrationTest` confirmou que um editor sem autorização de recebimento pode cadastrar com `assets.manage`. O equipamento aparece no atendimento e a seleção anterior é preservada. O serviço só ganha os vínculos após a confirmação, sem gerar eventos de custódia. O perfil sem `assets.manage` conserva a busca e não vê o atalho.

Passaram 10 cenários distintos de integração em rodadas locais, incluindo o cadastro opcional no acervo, a solicitação, a proposta, a OS, a execução e o recebimento. Houve conflitos de bloqueio na preparação de permissões em execuções simultâneas. O cenário com Chrome passou com 70 asserções. A última repetição, com o novo teste e os outros quatro cenários afetados, passou com 5 testes e 172 asserções. Também passaram `PermissionGroupsTest`, `vendor/bin/pint --test`, `php -l`, `node --check tests/Browser/service-cases.cjs` e `npm run build` com saída temporária.

## Fabricante e modelo · 27/12/2026

Em **Cadastrar equipamento** no Atendimento, **Fabricante e modelo** é uma seção opcional independente, logo após **Identificação**. Abre ao clicar no título e mantém os dois campos no cadastro do equipamento. A edição e a importação de certificados mantêm a organização anterior. Sem mudança de permissões ou de banco.

O roteiro `itens-vincular` do Chrome verificou a hierarquia das seções e a abertura dos dois campos em [1366 px](fabricante-modelo-1366.png), [820 px](fabricante-modelo-820.png) e [390 px](fabricante-modelo-390.png). Em `CommercialIntegrationTest`, os três cenários de identificação, sugestões técnicas e cadastro pelo serviço passaram com 138 asserções na base local `send_test`, incluindo a persistência de fabricante e modelo. PHP lint, Pint e a verificação de sintaxe do roteiro também passaram.
