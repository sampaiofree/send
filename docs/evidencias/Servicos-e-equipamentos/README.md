# Serviços e equipamentos no atendimento

[Modalidade por equipamento · 27/12/2026](modalidade-equipamentos/README.md)

[Serviços no resumo · 27/12/2026](resumo/README.md)

[Ordem dos serviços · 27/12/2026](ordem/README.md)

24/12/2026 · ambiente local · PHP 8.5.1 Herd e MySQL 8.4 em send_test. [PRD e critérios](../../modulos/atendimento/SEND-PRD-Servicos-e-Equipamentos-v1.0.md)

## Regras e acesso

- RN-PRO-002 e RN-OS-003/004. Uma linha representa a quantidade comercial. A ficha mantém os vínculos em separado. A relação de origem passa da solicitação à proposta e da revisão aceita à OS.
- RN-EXE-002 a 005 e 011. Receber, vincular e executar são operações distintas. Em campo a identificação dispensa a entrada física. O laboratório consulta as ocorrências por equipamento e por serviço.
- A ficha reutiliza as políticas de atualização de Solicitações (customer_requests.manage), Propostas comerciais (proposals.manage) e Ordens de serviço (work_orders.manage). Recebimento e execução usa asset_custody.record ou executions.record no contexto autorizado. O cadastro rápido requer assets.manage em Cadastros.

## Evidências locais

- AC01, AC03, AC04 e AC08. [Integração comercial](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) cobre tipo aberto, dez equipamentos, doze execuções, duas linhas, total de R$ 1.700,00, histórico de custódia, vínculos parciais e preservação dos snapshots. O cenário de dez equipamentos usa PDF fictício.
- AC09–AC11. [Execução](../../../tests/Feature/Executions/ExecutionItemTest.php) cobre repetição, substituição e cobertura. [Concorrência](../../../tests/Feature/WorkOrders/WorkOrderConcurrencyTest.php) usa duas conexões MySQL e uma vaga. Uma inclusão foi aceita e uma recusada.
- AC12–AC13. Referência de código das folhas em ed2bfbd. Proposta v8, página v7 e OS v3 mantêm seus modelos. A comparação de telas usa dados fictícios. A homologação de impressos reais e documentos históricos com a SEND segue pendente.

## Adicionar equipamento

27/12/2026 · ATD-11, RN-ATV-008, RN-EXE-005, AC03 a AC06 e CA-ATD-12/17. Na ficha, o botão **Adicionar equipamento** abre um painel para um equipamento por vez. Ele substitui os dois botões de inclusão das capturas anteriores. O cadastro rápido confirmado já identifica o ativo no atendimento. Selecionar um equipamento existente só tem efeito ao salvar.

É possível adicionar com ou sem serviço e com ou sem entrada física. **Registrar recebimento agora** começa desligado. **Salvar e adicionar outro** mantém o painel aberto, limpa a seleção e os dados da entrega e renova a chave da operação. **Ações → Receber** fixa o ativo da linha. A seleção em lote permanece nas telas legadas fora da ficha.

O acesso à inclusão e ao vínculo isolado depende da etapa e das políticas do atendimento, da solicitação, da proposta ou da OS. A entrada física usa `asset_custody.record` em **Recebimento e execução**. O cadastro rápido exige `assets.manage` em **Cadastros**. Na proposta em aberto, quem pode receber pela solicitação também pode [vincular sem entrada](vinculo-sem-entrada/README.md). Desligar a entrada preserva a seleção compatível. O comercial pode vincular na proposta vigente enquanto aguarda aprovação. Sem novas permissões ou alterações de banco.

O [roteiro do Chrome](../../../tests/Browser/service-cases.cjs) conferiu a lista, a abertura por teclado, a busca por TAG, a seleção de serviço, os campos de entrega e o descarte nas três larguras. No celular, também salvou e conferiu o reinício do painel sem um segundo aviso ao fechar. Dados fictícios na base local de testes.

| Cenário | Desktop | Tablet | Celular |
| --- | --- | --- | --- |
| Lista com uma ação de inclusão | [1366 px](adicionar/equipamentos-1366.png) | [820 px](adicionar/equipamentos-820.png) | [390 px](adicionar/equipamentos-390.png) |
| Equipamento selecionado | [1366 px](adicionar/adicionar-1366.png) | [820 px](adicionar/adicionar-820.png) | [390 px](adicionar/adicionar-390.png) |
| Serviço e recebimento | [1366 px](adicionar/entrada-1366.png) | [820 px](adicionar/entrada-820.png) | [390 px](adicionar/entrada-390.png) |
| Receber pela linha | [1366 px](adicionar/receber-servico-1366.png) | [820 px](adicionar/receber-servico-820.png) | [390 px](adicionar/receber-servico-390.png) |

Em PHP 8.5.1 e MySQL 8.4, 11 cenários distintos passaram em execuções direcionadas de [integração comercial](../../../tests/Feature/Proposals/CommercialIntegrationTest.php), [custódia](../../../tests/Feature/Custody/AssetCustodyTest.php) e [cadastro](../../../tests/Feature/Assets/AssetTest.php). A rodada com Chrome passou em 3 testes com 194 asserções. A verificação final de perfis, reinício e telas legadas passou em 5 testes com 199 asserções. Pint, sintaxe do roteiro de navegador, verificação de diff e build passaram. Homologação com a SEND pendente.

## Totais dos serviços

27/12/2026 · RN-PRO-002, CA-ATD-12 e CA-ATD-17. O rodapé acompanha as linhas salvas em **Equipamentos e serviços → Serviços**. A solicitação usa o preço negociado ou sugerido. Um preço pendente deixa o valor como **A definir**. O total da proposta distingue a revisão em elaboração da versão emitida.

O resumo reutiliza as permissões da tabela. Na solicitação, estimar valores exige acesso à solicitação e autorização para criar propostas (`proposals.manage`). Na proposta, vale a autorização de consulta (`proposals.manage` ou `proposals.record_decision`). Na OS sem proposta visível e na consulta sem acesso comercial, aparece somente a quantidade. Nenhuma alteração de permissões ou documentos.

Capturas locais com dados fictícios no Chrome. O [teste de navegador](../../../tests/Browser/service-cases.cjs) verifica o valor, a quantidade, a presença de desconto e a largura da faixa fora da rolagem horizontal.

| Cenário | Desktop | Tablet | Celular |
| --- | --- | --- | --- |
| 10 calibrações e 2 manutenções em 10 equipamentos, 12 serviços por R$ 1.700,00 | [1366 px](totais/itens-servicos-1366.png) | [820 px](totais/itens-servicos-820.png) | [390 px](totais/itens-servicos-390.png) · [Escuro](totais/escuro-390.png) |
| 20 serviços a R$ 140,00, subtotal de R$ 2.800,00, desconto de R$ 100,00 e total de R$ 2.700,00 | [1366 px](totais/totais-desconto-1366.png) | [820 px](totais/totais-desconto-820.png) | [390 px](totais/totais-desconto-390.png) · [Escuro](totais/desconto-escuro-390.png) |

Na [integração comercial](../../../tests/Feature/Proposals/CommercialIntegrationTest.php), os dez cenários selecionados passaram em execuções locais com PHP 8.5.1 e MySQL, incluindo a repetição dos casos afetados por concorrência na preparação dos dados. Cobertura de edição, descarte, exclusão, preço sugerido, preço pendente, desconto, revisão, emissão, OS e perfil restrito. Pint, verificação de sintaxe do roteiro de navegador e build concluídos. Homologação com a SEND pendente.

## Serviços no recebimento

27/12/2026 · RN-SRV-002, RN-EXE-005, AC03 a AC06, CA-ATD-12 e CA-ATD-17. **Registrar recebimento** exibe um seletor de serviços por equipamento com opções compatíveis e saldo. **Serviço para [TAG] (opcional)** aceita várias linhas, sem pré-seleção. O código identifica o ativo sem TAG. Em lote, remover um equipamento descarta suas escolhas e preserva as demais.

Reutiliza a autorização de recebimento da origem e `asset_custody.record` em **Recebimento e execução**. O acesso restrito à proposta preserva a consulta operacional por número, serviço e saldo. Os dados comerciais seguem protegidos. Sem novas permissões, mudanças de esquema ou de emissão de recibos.

O [roteiro de navegador](../../../tests/Browser/service-cases.cjs) abre **Ações → Receber** pelo teclado, confere as opções disponíveis, pesquisa e seleciona a calibração. Capturas do Chrome com dados fictícios.

| Painel | Desktop | Tablet | Celular |
| --- | --- | --- | --- |
| Receber um equipamento | [1366 px](recebimento/receber-servico-1366.png) | [820 px](recebimento/receber-servico-820.png) | [390 px](recebimento/receber-servico-390.png) |
| Escolher o serviço | [1366 px](recebimento/opcoes-servico-1366.png) | [820 px](recebimento/opcoes-servico-820.png) | [390 px](recebimento/opcoes-servico-390.png) |

Em PHP 8.5.1 e MySQL local, passaram 16 testes com 399 asserções de [custódia](../../../tests/Feature/Custody/AssetCustodyTest.php) e [integração comercial](../../../tests/Feature/Proposals/CommercialIntegrationTest.php). Os cenários cobrem vínculo múltiplo, saldo compartilhado, troca de equipamentos, linha incompatível ou de outro documento, recebimento sem vínculo e perfil restrito. Pint e verificação de sintaxe do roteiro passaram. Homologação com a SEND pendente.

## Identificação e recebimento

**27/12/2026 · ATD-11, CA-ATD-05/12/17 e RN-EXE-005.** Na [lista de equipamentos](../../../app/Livewire/ServiceCases/CaseCustody.php), cada opção autorizada tem um botão com explicação. **Adicionar e receber** registra a entrada física ao concluir o painel. **Apenas adicionar** identifica o ativo sem movimentação. O contador expande os serviços vinculados. As ações de cada equipamento permanecem no menu da linha.

A lista preserva a [coluna Recibo](#recibo-por-equipamento) para perfis autorizados. A situação do equipamento e a emissão de recibo são informações independentes. A data da última movimentação permanece oculta por padrão. Quando o usuário a exibe no computador, a hora aparece abaixo da data. **Registrado por** e **Pessoa de contato** seguem disponíveis no seletor conforme acesso.

| Tela com dados fictícios | Desktop | Tablet | Celular |
|---|---|---|---|
| Situação e recibo | [1366 px](inclusao/equipamentos-1366.png) | [820 px](inclusao/equipamentos-820.png) | [390 px](inclusao/equipamentos-390.png) |
| Lista vazia | [1366 px](inclusao/itens-vazio-1366.png) | [820 px](inclusao/itens-vazio-820.png) | [390 px](inclusao/itens-vazio-390.png) |

O [teste de integração](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) e a [verificação no Chrome](../../../tests/Browser/service-cases.cjs) cobrem perfis, pesquisa, filtro, botões diretos, teclado, expansão dos serviços e seleção da data sem perder o recibo. Usar `CASE_CUSTODY_SCREENSHOTS=1`, `CASE_IDENTIFY_SCREENSHOTS=1` e `CASE_OPERATIONS_SCREENSHOTS=1` com `CASE_CAPTURE_DIR` temporário nos cenários `case_equipment_combines`, `identification_lists_only` e `case_traceable_pair_preserves`. Mesmas permissões de edição e custódia da ficha, incluindo `asset_custody.record` em **Recebimento e execução**. Homologação com a SEND pendente.

**Resultado local.** A seleção de integração comercial passou com 8 testes e 425 asserções. A repetição dos cenários de equipamentos e de edição do tipo no [tema escuro](inclusao/escuro-390.png) passou com 2 testes e 103 asserções. O build, o Pint, a verificação de sintaxe do script e o controle de espaços do Git passaram.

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
- A [integração comercial](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) cobre a retirada de vínculos do rascunho, a identificação sem recebimento, o uso da linha da OS depois do aceite e a consulta de equipamentos em serviços completos. **Vincular serviço** aparece para ativos com opção compatível e saldo. O serviço externo admite vínculo sem entrada e impede novo recebimento.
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

## Recibo por equipamento

27/12/2026 · ATD-11, RN-EXE-005. O atendimento mostra o recibo da última entrada física de cada equipamento. A emissão é opcional. A coluna fica disponível para quem tem acesso à consulta de recibos pela política `viewCustodyReceipts`. A emissão continua exigindo `asset_custody.record` em **Recebimento e execução**. Sem novas permissões ou alterações de banco.

A consulta em `CaseEquipment` usa o histórico da ficha e considera a emissão concluída quando há arquivo e data de emissão. O teste de integração conferiu a emissão parcial, a passagem para a OS, a conferência, a devolução, a reentrada sem herdar a emissão anterior e a restrição para o perfil comercial. `CustodyReceiptTest` verificou a falha na geração do PDF e a emissão após nova tentativa. A data da movimentação fica oculta por padrão na tabela e permanece no histórico.

O roteiro `equipamentos` do Chrome verificou os estados na lista e a abertura de **Receber** pelo teclado com dados fictícios. Capturas em [1366 px](recibo-1366.png), [820 px](recibo-820.png) e [390 px](recibo-390.png).

No MySQL 8.4 de testes, três cenários de `CommercialIntegrationTest` passaram com 180 asserções. A rodada com `CustodyReceiptTest`, `AssetCustodyTest` e `PermissionGroupsTest` passou com 12 testes e 183 asserções. A homologação com a SEND permanece pendente.

## Modalidade por serviço

27/12/2026 · RN-PRO-002, RN-LOC-001. A lista de serviços do atendimento usa a modalidade planejada do item, com as mesmas regras do detalhe. A coluna apresenta **Externo**, **Laboratório** ou **A definir**. O local externo da OS aparece em linha própria. No celular a modalidade fica abaixo do nome, antes do contador de equipamentos. As permissões da ficha e o acesso comercial aos valores permanecem iguais.

O Chrome local exibiu a solicitação e a ficha com OS em planejamento usando dados fictícios. Na ficha com OS, os dois itens externos têm locais diferentes e o terceiro é de laboratório. Capturas em [1366 px](modalidade-1366.png), [820 px](modalidade-820.png) e [390 px](modalidade-390.png). O roteiro também abriu o detalhe do item pelo teclado. A homologação com a SEND permanece pendente.

A primeira execução apontou uma expectativa antiga sobre a visibilidade de **Pontos de calibração**. O teste agora confere que os detalhes aparecem ao escolher o tipo de equipamento, conforme a regra de `CaseItemFields`. A rodada final de `CommercialIntegrationTest` passou com 6 testes e 407 asserções na base local `send_test`, cobrindo modalidade exclusiva, padrão herdado, escolha individual, modalidade indefinida e visibilidade após liberação da OS. Também passaram Pint, `node --check`, `git diff --check` e o build do Vite.
