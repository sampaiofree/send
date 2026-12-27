# Serviços e equipamentos no atendimento

24/12/2026 · ambiente local · PHP 8.5.1 Herd e MySQL 8.4 em send_test. [PRD e critérios](../../modulos/atendimento/SEND-PRD-Servicos-e-Equipamentos-v1.0.md)

## Regras e acesso

- RN-PRO-002 e RN-OS-003/004. Uma linha representa a quantidade comercial. A ficha mantém os vínculos em separado. A relação de origem passa da solicitação à proposta e da revisão aceita à OS.
- RN-EXE-002 a 005 e 011. Receber, vincular e executar são operações distintas. Em campo a identificação dispensa a entrada física. O laboratório consulta as ocorrências por equipamento e por serviço.
- A ficha reutiliza as políticas de atualização de Solicitações (customer_requests.manage), Propostas comerciais (proposals.manage) e Ordens de serviço (work_orders.manage). Recebimento e execução usa asset_custody.record ou executions.record no contexto autorizado. O cadastro rápido requer assets.manage em Cadastros.

## Evidências locais

- AC01, AC03, AC04 e AC08. [Integração comercial](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) cobre tipo aberto, dez equipamentos, doze execuções, duas linhas, total de R$ 1.700,00, histórico de custódia, vínculos parciais e preservação dos snapshots. O cenário de dez equipamentos usa PDF fictício.
- AC09–AC11. [Execução](../../../tests/Feature/Executions/ExecutionItemTest.php) cobre repetição, substituição e cobertura. [Concorrência](../../../tests/Feature/WorkOrders/WorkOrderConcurrencyTest.php) usa duas conexões MySQL e uma vaga. Uma inclusão foi aceita e uma recusada.
- AC12–AC13. Referência de código das folhas em ed2bfbd. Proposta v8, página v7 e OS v3 mantêm seus modelos. A comparação de telas usa dados fictícios. A homologação de impressos reais e documentos históricos com a SEND segue pendente.

## Título do cartão de serviços

O [título compartilhado](../../../app/Filament/Support/CaseItemsSection.php) é **Serviços** na tabela e nos cartões do resumo, da proposta e da OS. O menu mantém **Equipamentos e serviços**. Em 24/12/2026, passaram 5 testes de integração com 487 asserções, incluindo a conferência no Chrome a 1366 px do título da tabela e do menu. Pint, `node --check` e `git diff --check` passaram.

## Vínculos nas duas listas

24/12/2026 · RF-05 a RF-07, RN-EXE-005, ATD-11, AC03, AC06, AC08 e AC10. A ficha abre **Serviços** por padrão e mantém **Equipamentos** na mesma área. O endereço antigo de Vínculos abre a lista de serviços. As duas direções usam os mesmos registros e as mesmas validações de cliente, empresa, compatibilidade e saldo.

| Tarefa | Desktop | Celular |
|---|---|---|
| Consultar o saldo por serviço | [Serviços](vinculos-nas-listas/itens-vincular-1366.png) | [Serviços](vinculos-nas-listas/itens-vincular-390.png) |
| Selecionar ou retirar equipamentos | [Painel](vinculos-nas-listas/painel-itens-vincular-1366.png) | [Painel](vinculos-nas-listas/painel-itens-vincular-390.png) |
| Escolher se houve entrega física | [Opções](vinculos-nas-listas/opcoes-1366.png) | [Opções](vinculos-nas-listas/opcoes-390.png) |
| Identificar sem receber | [Painel](vinculos-nas-listas/apenas-adicionar-1366.png) | [Painel](vinculos-nas-listas/apenas-adicionar-390.png) |
| Consultar os serviços de cada equipamento | [Equipamentos](vinculos-nas-listas/itens-parcial-1366.png) | [Equipamentos](vinculos-nas-listas/itens-parcial-390.png) |
| Escolher um serviço com saldo | [Painel](vinculos-nas-listas/vincular-servico-1366.png) | [Painel](vinculos-nas-listas/vincular-servico-390.png) |

No tablet, conferir [Serviços](vinculos-nas-listas/itens-vincular-820.png) e [Equipamentos](vinculos-nas-listas/itens-parcial-820.png).

- O [teste no Chrome](../../../tests/Browser/service-cases.cjs) usa `CASE_IDENTIFY_SCREENSHOTS=1` e `CASE_EQUIPMENT_SCREENSHOTS=1` com o cenário `identification_lists_only`. Em 390 px, salva um vínculo a partir de cada lista e confere a atualização dos contadores. As duas verificações partem do mesmo estado inicial em transações de teste. O cenário também testa Escape e a preservação da seleção em **Continuar editando**.
- A [integração comercial](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) cobre a retirada de vínculos do rascunho, a identificação sem recebimento, o uso da linha da OS depois do aceite e a consulta de equipamentos em serviços completos. **Vincular serviço** aparece para ativos com opção compatível e saldo. O recebimento continua opcional em campo.
- A edição reutiliza as permissões de **Solicitações**, **Propostas comerciais** e **Ordens de serviço**, conforme a etapa. **Recebimento e execução** mantém `asset_custody.record` para a entrada física e `executions.record` para a execução autorizada. A identificação isolada continua disponível conforme a política de edição ou operação. A identificação não concede acesso aos recibos. Não houve alteração no catálogo de permissões ou nas tabelas.

**Resultados locais.** Passaram 32 testes de integração e custódia com 891 asserções em PHP 8.5.1 e MySQL 8.4, incluindo a navegação no Chrome em 1366, 820 e 390 px. A execução conjunta encontrou uma referência a `CertificatesAssign` durante uma alteração paralela no catálogo de Certificados. A repetição isolada de `vendor/bin/phpunit tests/Unit/PermissionGroupsTest.php` com o catálogo atualizado passou com uma asserção. A entrega de vínculos não alterou esse catálogo. Passaram também Composer, Pint nos PHP da entrega, `node --check tests/Browser/service-cases.cjs`, `npm run build` e `git diff --check`. A homologação com a SEND está pendente.

As seções seguintes preservam as verificações das versões anteriores.

## Lista unificada de equipamentos

24/12/2026 · ATD-11, RN-EXE-005 e CA-ATD-05. Na ficha, **Equipamentos e serviços → Equipamentos** exibe uma linha por ativo, inclusive só identificado, vinculado a vários serviços, recebido sem serviço ou devolvido. A lista considera os vínculos ativos da etapa vigente. A identificação atual vem do cadastro. As movimentações e os PDFs mantêm os dados históricos. A aba **Recibos de entrega** continua disponível para consulta conforme a autorização da ficha.

| Cenário | Desktop | Tablet | Celular |
|---|---|---|---|
| Um recebido e dois sem entrada | [1366 px](equipamentos-1366.png) | [820 px](equipamentos-820.png) | [390 px](equipamentos-390.png) |
| Receber com o equipamento selecionado | [1366 px](receber-1366.png) | [820 px](receber-820.png) | [390 px](receber-390.png) |

O [teste de integração](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) verifica o filtro **Não recebido**, pesquisa por TAG, pré-seleção pelo botão da linha, continuidade após o aceite, reentrada e separação por atendimento. A lista com 50 equipamentos e 70 vínculos preserva 50 linhas. Apenas entradas físicas ficam disponíveis para emissão. A permissão existente `asset_custody.record` pertence a **Recebimento e execução**. O perfil de consulta da OS sem essa permissão não recebe nem devolve. O operador de recebimento autorizado na solicitação acessa os equipamentos vinculados sem os preços da proposta.

O [teste de navegador](../../../tests/Browser/service-cases.cjs) usa `CASE_CUSTODY_SCREENSHOTS=1` no cenário `case_equipment_combines`, com fixtures em MySQL. Verifica o menu, as abas, o teclado, a seleção ao abrir o painel e o fechamento sem alterações. Os cenários de movimentações e recibos usam `CASE_OPERATIONS_SCREENSHOTS=1` e `CASE_RECEIPT_SCREENSHOTS=1`. Usar `CASE_CAPTURE_DIR` para separar as novas capturas das anteriores.

**Verificação local da lista unificada.** O Chrome passou nos cenários da lista, painel, operações e recibos em 1366, 820 e 390 px. A execução conjunta com o navegador atingiu o limite de 128 MB do PHP depois de 19 testes. A rodada de regressão sem capturas, com Blade recompilado em diretório temporário e `php -d memory_limit=512M vendor/bin/phpunit`, passou com 25 testes e 591 asserções. Abrangeu a seleção de integração comercial, a pasta `tests/Feature/Custody` e `PermissionGroupsTest`. Composer, Pint nos PHP alterados, `node --check tests/Browser/service-cases.cjs`, `npm run build` e `git diff --check` passaram. A homologação com a SEND continua pendente.

## Navegação em Equipamentos e serviços

A bateria final de integração passou com 5 testes e 303 asserções em MySQL. O Chrome verificou os submenus laterais, a alternância por teclado e o painel de devolução com preservação e descarte de alterações em 1366, 820 e 390 px. Pint e build passaram.

A lateral usa os mesmos submenus de Proposta e Ordem de serviço. **Serviços** abre por padrão. [Menu no celular](menu-itens-390.png). O contador navega para **Vínculos** com o documento e a linha salvos. No celular o contador fica junto ao nome do serviço. A central abre por equipamento, ou por serviço quando há uma linha selecionada. **Equipamentos** segue as permissões de custódia da ficha. A URL anterior continua válida. A área **Execução** oferece um atalho para a central.

| Tela | Desktop | Celular |
|---|---|---|
| Serviços | [1366 px](itens-servicos-1366.png) | [390 px](itens-servicos-390.png) |
| Vínculos por equipamento | [1366 px](itens-vinculos-1366.png) | [390 px](itens-vinculos-390.png) |
| Vínculos por serviço | [1366 px](por-servico-1366.png) | [390 px](por-servico-390.png) |
| Recebimentos e devoluções (versão anterior) | [1366 px](recebimento-1366.png) | [390 px](recebimento-390.png) |

## Conferência documental local

O cenário de 50 calibrações e 20 manutenções usa Chrome com larguras de 1366, 820 e 390 px. O teste compara texto e geometria de linhas, cabeçalhos, rodapés e imagens antes e depois dos vínculos na mesma versão do código. A referência anterior à implementação é o código em ed2bfbd. Não houve captura visual prévia com os mesmos dados. O teste também gera ambos os PDFs com PdfRenderer e verifica com pdftotext a presença de manutenção, a ausência das TAGs de teste e a ausência de R$ na OS.

| Folha | Antes de vincular | Depois de vincular | Várias páginas |
|---|---|---|---|
| Proposta desktop | [Antes](proposta-vinculos-antes-1366.png) | [Depois](proposta-vinculos-depois-1366.png) | [Longa](proposta-longa-1366.png) |
| Proposta celular | [Antes](proposta-vinculos-antes-390.png) | [Depois](proposta-vinculos-depois-390.png) | [Longa](proposta-longa-390.png) |
| OS desktop | [Antes](os-vinculos-antes-1366.png) | [Depois](os-vinculos-depois-1366.png) | [Longa](os-longa-1366.png) |
| OS celular | [Antes](os-vinculos-antes-390.png) | [Depois](os-vinculos-depois-390.png) | [Longa](os-longa-390.png) |

O teste de inclusão no Chrome passou nas três larguras, com 46 verificações. Veja o início da inclusão em [desktop](inicial-1366.png) e [celular](inicial-390.png) e o serviço sem equipamento em [desktop](sem-equipamento-1366.png) e [celular](sem-equipamento-390.png).

## Identificação independente em Vínculos

Em **Por equipamento**, o atendimento reúne os equipamentos adicionados, recebidos ou vinculados. O contador expande os respectivos serviços sob demanda. **Por serviço** mantém todas as linhas do escopo selecionado, inclusive as sem equipamento e com saldo aberto. A tela não inclui automaticamente o patrimônio do cliente.

- Lista vazia com a ação **Adicionar equipamento** em [desktop](itens-vazio-1366.png) e [celular](itens-vazio-390.png).
- Dois equipamentos, um vínculo e duas vagas livres em [desktop](itens-parcial-1366.png) e [celular](itens-parcial-390.png).

O teste de identificação verifica a seleção de dois ativos, o registro único ao repetir a inclusão, o vínculo posterior sem recebimento e as negativas para outro cliente, outra empresa e perfil de consulta. A seleção utiliza a autorização da etapa e o cadastro rápido exige a permissão de cadastro de equipamentos. Nenhuma permissão adicional foi criada.

Na verificação da identificação independente, passaram os cenários de identificação, conversão, vínculos parciais e dez equipamentos com doze serviços. O Chrome cobriu 1366, 820 e 390 px com lista vazia e parcial. O teste do perfil restrito do proprietário passou na primeira bateria, mas a repetição final ficou bloqueada por deadlocks durante a preparação dos dados em send_test. O teste separado de restrição por perfil de consulta e empresa passou. A migration 000005_create_service_case_assets foi aplicada em send_dev e send_test.
