# Atendimento centralizado · DEV-ATD

[PRD aprovado](../../SEND-PRD-Atendimento-Centralizado-v1.0.md) · base 276db8f, 21/12/2026. O inventário encontrou a reorganização local da documentação e alterações em Perfis, mantidas separadas.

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

## Folha da proposta no atendimento

Verificação local de 22/12/2026 · ATD-03, CA-ATD-17 e RN-PRO-001/003/004/005. A área **Proposta** abre a folha diretamente. O código FM-COM-001 e a revisão 07 identificam o formulário de referência. O selo acima da folha indica o estado da proposta. O PDF oficial e os arquivos já emitidos continuam no fluxo original.

| Cenário fictício | Desktop | Tablet | Celular |
|---|---|---|---|
| Rascunho | [1366 px](proposta/proposta-1366.png) | [820 px](proposta/proposta-820.png) | [390 px](proposta/proposta-390.png) |
| Treze itens | [1366 px](proposta/proposta-longa-1366.png) | [820 px](proposta/proposta-longa-820.png) | [390 px](proposta/proposta-longa-390.png) |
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

**Acesso e ação.** Em Solicitações, a consulta exige `customer_requests.view`. A preparação usa `customer_requests.convert` com permissão para criar proposta e a edição do pedido usa `customer_requests.manage`. Em Propostas comerciais, `proposals.manage` ou `proposals.record_decision` permitem a consulta conforme a Policy. Apenas a gestão permite emitir pelo Gate `issue`. Nenhuma permissão nova. Antes do rascunho, **Gerar proposta** encaminha à edição do pedido ou à conversão permitida. Em rascunho apto, a confirmação usa a mesma ação de emissão. Uma revisão emitida permanece preservada.

**Verificação.** No Chrome local, foram conferidos a posição da faixa, da tabela e do total em relação à referência A4, o ajuste à largura, a ampliação, a continuação de itens e a preservação de descrições e cláusulas extensas. A regressão com capturas passou em 33 testes com 502 asserções. Incluiu navegação por teclado, saída do editor com alterações, consulta restrita e geração com o renderizador simulado no teste da ação da ficha.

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
