# Busca e prevenção de duplicidade

**22/12/2026 · SEND · RF-04, RN-ATV-003 e RN-ATV-006.** Verificação local com dados fictícios. [Regras](../../produto/BRD_2.md) · [Integração dos formulários](../../engenharia/Cadastros_Rapidos_Filament.md#busca-e-verificação-de-duplicidade).

## O que foi conferido

| Caso | Resultado |
|---|---|
| Digitar “Inspecao teste” ao cadastrar um serviço no item | O aviso mostra “Inspeção de teste”, categoria, modalidade, compatibilidade e **Usar este serviço**. [Computador](duplicidade-1366.png) · [Celular](duplicidade-390.png) |
| Buscar “manomentro” ou inverter as palavras do nome | Os seletores encontram o tipo e o serviço. Um erro de digitação isolado pode gerar sugestão sem confirmação. |
| Selecionar cadastro existente | A seleção volta à linha de origem. No cadastro de categoria o serviço continua em edição. Não há novo registro ou gravação antecipada do pedido. |
| Salvar um nome equivalente | Exige confirmação. Mudar o nome limpa a confirmação anterior. O evento de criação guarda os IDs de referência. |
| Equipamento de mesmo tipo, fabricante e modelo | Sugestão sem exigir a confirmação. TAG “MAN-001” e “man001” ou série “02/34” e “0234” exigem confirmação no mesmo cliente. |
| Cadastro inativo, cliente diferente, empresa diferente, autorização ausente ou pedido cancelado | O atalho não permite selecionar registros indisponíveis. O aviso pode incluir registros inativos da própria empresa. |

**Permissões.** Mantidas as políticas de origem e de destino. A categoria **Cadastros** concentra `assets.manage`, `asset_types.manage` e `services.manage` para as operações protegidas. A busca respeita as opções permitidas no campo. Sem alteração de perfis ou de tabelas.

## Execução

PHP 8.5.1 do Herd, MySQL de testes e Chrome local. Conferidos `php -v`, `php -m`, `composer validate`, `composer check-platform-reqs --lock`, `npm run build`, `vendor/bin/pint --test --dirty` e `git diff --check`.

A rodada principal passou com **115 testes e 1.480 asserções**. A rodada de integração passou com **23 testes e 554 asserções** e incluiu navegação lenta, custódia, execução, proposta e OS.

```sh
export PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
php -d memory_limit=768M vendor/bin/phpunit --colors=never tests/Feature/Services tests/Feature/Assets tests/Feature/AssetTypes tests/Feature/CustomerRequests tests/Feature/Filament/RegistrationActionsTest.php tests/Unit/PermissionGroupsTest.php tests/Unit/CatalogSearchTest.php
php -d memory_limit=768M vendor/bin/phpunit --colors=never tests/Feature/WorkOrders/WorkOrderTest.php tests/Feature/Custody/AssetCustodyTest.php tests/Feature/Executions/ExecutionItemTest.php tests/Feature/Proposals/ProposalDraftTest.php tests/Feature/Filament/FeedbackTest.php tests/Feature/Proposals/CommercialIntegrationTest.php --filter 'test_case_item_type_registration|test_case_items_quick_changes|test_inline_|test_discard_confirmation_remains_valid_during_slow_browser_navigation|test_request_drawer|test_receipt_page|test_two_existing_assets|test_new_equipment|test_additional_equipment|ProposalDraftTest'
```

O teste `test_case_items_quick_changes_are_isolated_and_drawer_saves_and_discards` passou separadamente com `CASE_ITEM_SCREENSHOTS=true`, `CASE_CAPTURE_DIR` temporário e `CASE_CAPTURE_WIDTH` de 1366 e 390 px. Incluiu descarte pelo teclado, retorno à edição, seleção de serviço existente e verificação da linha.

**Limite da verificação.** Em uma execução local de `CatalogSearch::options` com 10.001 nomes fictícios já em memória, o nome equivalente na última posição foi classificado em primeiro em cerca de 26 ms. Essa medição exclui banco de dados, rede e renderização. A comparação de nomes percorre o catálogo autorizado. Avaliar os tempos e a relevância das sugestões com o volume e os nomes reais na homologação da SEND.
