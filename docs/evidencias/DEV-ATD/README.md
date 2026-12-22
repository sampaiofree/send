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

**22/12/2026 · Rótulos na criação da solicitação.** O [teste de navegador](../../../tests/Browser/discard-changes.cjs) conferiu em 1440 e 390 px os rótulos “Laboratório (dentro da SEND)” e “Campo (fora da SEND)”, os valores originais `laboratory` e `field` e os rótulos curtos na edição. Passaram 31 testes com 81 asserções, incluindo `PlannedModeTest`, o fluxo de criação e conversão e o descarte com navegação lenta.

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

Verificação local de 22/12/2026 · ATD-03, CA-ATD-17 e RN-PRO-001/003/004/005. A área **Proposta** abre **Informações** durante a preparação e **Visualizar** após a emissão ou em acesso de consulta. O código FM-COM-001 e a revisão 07 identificam o formulário de referência. O selo acima da folha indica o estado da proposta. O PDF oficial e os arquivos já emitidos continuam no fluxo original.

| Cenário fictício | Desktop | Tablet | Celular |
|---|---|---|---|
| Informações | [1366 px](abas-proposta/proposta-informacoes-1366.png) | [820 px](abas-proposta/proposta-informacoes-820.png) | [390 px](abas-proposta/proposta-informacoes-390.png) |
| Equipamentos e serviços | [1366 px](abas-proposta/proposta-itens-1366.png) | [820 px](abas-proposta/proposta-itens-820.png) | [390 px](abas-proposta/proposta-itens-390.png) |
| Painel de edição | [1366 px](abas-proposta/proposta-editar-1366.png) | [820 px](abas-proposta/proposta-editar-820.png) | [390 px](abas-proposta/proposta-editar-390.png) |
| Dados pendentes | [1366 px](abas-proposta/confirmacao-1366.png) | [820 px](abas-proposta/confirmacao-820.png) | [390 px](abas-proposta/confirmacao-390.png) |
| Visualizar | [1366 px](abas-proposta/proposta-1366.png) | [820 px](abas-proposta/proposta-820.png) | [390 px](abas-proposta/proposta-390.png) |
| Treze itens | [1366 px](abas-proposta/proposta-longa-1366.png) | [820 px](abas-proposta/proposta-longa-820.png) | [390 px](abas-proposta/proposta-longa-390.png) |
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

**Acesso e ação.** Em Solicitações, a consulta exige `customer_requests.view`. A preparação usa `customer_requests.convert` com permissão para criar proposta e a edição do pedido usa `customer_requests.manage`. Em Propostas comerciais, `proposals.manage` ou `proposals.record_decision` permitem a consulta conforme a Policy. Apenas a gestão permite emitir pelo Gate `issue`. Nenhuma permissão nova. Antes do rascunho, **Gerar proposta** conduz a **Informações** quando a conversão é permitida. A conversão acontece ao salvar o rascunho. Em rascunho apto, a confirmação usa a mesma ação de emissão. Uma revisão emitida permanece preservada.

**Equipamentos e serviços.** A tabela compacta e o painel lateral são compartilhados entre **Itens** e **Proposta → Informações**. Na proposta, a quantidade, o valor unitário e o desconto integram o estado do formulário. **Aplicar** fecha o painel e atualiza os totais. **Salvar rascunho**, **Salvar alterações** e **Salvar e visualizar** mantêm o fluxo de gravação e revisão. Em **Itens**, **Salvar item** persiste a linha individualmente. As permissões e os vínculos com a solicitação permanecem os mesmos.

No Chrome, duas unidades a R$ 15,50 deram R$ 31,00. Ao aplicar um desconto de R$ 1,00 no painel da proposta, a linha e o resumo financeiro passaram a mostrar R$ 30,00. O teste de integração também conferiu que a quantidade, o desconto, a exclusão e o prazo de pagamento só chegam ao rascunho após salvar o formulário. A regressão do atendimento passou com 15 testes e 543 asserções. Nas duas abas, o teste de navegador verificou que a coluna Ações permanece dentro da tela e tem fundo opaco em 390, 820 e 1366 px.

**Largura das abas.** A barra acompanha as bordas da ficha em **Informações** e **Visualizar**. Apenas a folha é centralizada e limitada a 62 rem. Na medição local do Chrome, a barra ocupou 1616 px nas duas abas em uma tela de 1920 px e 1062 px em uma tela de 1366 px. Antes do ajuste, a barra de **Visualizar** ficava com 992 px nas duas telas. A verificação de 320 a 1920 px cobriu dez larguras sem rolagem horizontal da página ou da barra. O teste de navegador compara as bordas das abas com as da ficha.

**Verificação das abas.** No Chrome local, a troca para **Visualizar** sem mudanças foi direta. Com alterações, Escape e **Continuar editando** preservaram os campos. A tentativa de salvar sem serviço manteve o formulário e exibiu a validação. O descarte levou à folha sem segundo aviso. Foram conferidos a geometria A4, o ajuste à largura sem **Ampliar**, a paginação e os textos extensos. A ampliação da OS foi verificada separadamente. As capturas usam dados fictícios. A ação de emissão na ficha usa um renderizador simulado no teste.

**Integração.** A preparação, a edição do rascunho e a alteração após emissão reutilizam o formulário e a tabela comercial. O teste de **Salvar e visualizar** verifica o destino, a conversão somente na primeira gravação válida e a manutenção da revisão emitida após a confirmação de impacto. O perfil com permissão apenas de decisão vê a folha mesmo se pedir a aba de edição pela URL. O botão de emissão fica oculto. Na rodada de 62 testes de integração comercial e feedback, um teste ainda esperava a folha como primeira aba durante a revisão. Após atualizar a expectativa, a reexecução dos 10 cenários de ficha, proposta e OS passou com 399 asserções.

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

## Tabela da aba Itens

Verificação local de 22/12/2026 para ATD-03, ATD-04, CA-ATD-03 e UX-16. Dados fictícios em banco de testes. O Atendimento salvo concentra a tabela na aba **Itens**. O painel usa os campos e as validações da origem. Os formulários de criação permanecem independentes.

| Largura | Solicitação | Alteração na linha | Painel do item | Proposta emitida |
|---|---|---|---|---|
| 1366 px | [Tabela](tabela-itens/itens-pedido-1366.png) | [Salvar](tabela-itens/itens-pedido-salvar-1366.png) | [Editar](tabela-itens/itens-pedido-editar-1366.png) | [Tabela](tabela-itens/itens-1366.png) |
| 820 px | [Tabela](tabela-itens/itens-pedido-820.png) | [Salvar](tabela-itens/itens-pedido-salvar-820.png) | [Editar](tabela-itens/itens-pedido-editar-820.png) | [Tabela](tabela-itens/itens-820.png) |
| 390 px | [Tabela](tabela-itens/itens-pedido-390.png) | [Salvar](tabela-itens/itens-pedido-salvar-390.png) | [Editar](tabela-itens/itens-pedido-editar-390.png) | [Tabela](tabela-itens/itens-390.png) |

Permissões reutilizadas em **Solicitações** (`customer_requests.view`, `customer_requests.manage`, `customer_requests.convert`), **Propostas comerciais** (`proposals.manage`) e **Ordens de serviço** (`work_orders.manage`). O servidor confere o registro vinculado, a etapa, a autorização e a versão. O perfil restrito à conversão mantém o ajuste comercial de serviço, modalidade e valor. Para o gestor da solicitação, consultar [Edição e revisões](#edição-e-revisões). A alteração de uma proposta emitida fica pendente de revisão. A tabela da OS não apresenta valores comerciais.

```sh
export PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
CASE_CAPTURE_DIR=docs/evidencias/DEV-ATD/tabela-itens CASE_ITEM_SCREENSHOTS=true \
  php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php \
  tests/Feature/WorkOrders/WorkOrderTest.php tests/Feature/Filament/ShellAccessTest.php \
  tests/Feature/CustomerRequests/SaveAndGenerateProposalTest.php tests/Feature/CustomerRequests/CustomerRequestTest.php \
  tests/Unit/ServiceCaseEntryTest.php tests/Unit/PermissionGroupsTest.php tests/Feature/Files/PrivateFilesTest.php \
  tests/Feature/CustomerRequests/PlannedModeTest.php tests/Feature/CustomerRequests/RequestEquipmentTest.php \
  tests/Feature/Filament/FeedbackTest.php
```

A regressão local passou com 155 testes e 2.133 asserções em PHP 8.5.1, MySQL e Chrome. O teste do navegador abre o resumo, verifica a linha única e o painel, edita o valor na tabela e no painel e confere os totais. A navegação com alterações pendentes verifica Escape, **Continuar editando** e descarte com carregamento lento. A interface mantém a quantidade original após o encaminhamento. O perfil de consulta não recebe controles de edição. A suíte inclui os fluxos de criação, encaminhamento, propostas, planejamento de OS e permissões.

Após ajustar a indicação de serviço ausente e a vírgula decimal e ampliar a cobertura de acesso, a verificação específica da aba usa o mesmo ambiente e o comando abaixo.

```sh
CASE_CAPTURE_DIR=docs/evidencias/DEV-ATD/tabela-itens CASE_ITEM_SCREENSHOTS=true \
  php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php \
  --filter 'test_case_(items_|sidebar_|shared_number)'
```

Passaram os 8 testes específicos com 358 asserções. Foram verificados o salvamento individual, a preservação das mudanças em outras linhas, o erro de quantidade, a concorrência e a recusa de gravação integral, troca de identificador e acesso de outra empresa. Também passaram Pint, `npm run build`, `node --check tests/Browser/service-cases.cjs` e `git diff --check`. A validação visual com a SEND continua pendente.

## Edição e revisões

**22/12/2026 · ATD-04, ATD-07, ATD-08, CA-ATD-07, RN-PRO-005–009 e RN-OS-010.** Validação local em PHP 8.5.1, MySQL e Chrome. A migração aditiva 000064 consta em `send_dev` e `send_test`. A consulta HTTP local à aba Itens do #1008 com o perfil proprietário retornou 200. A quantidade estava habilitada e o preço indicava **Defina o serviço**. A consulta não salvou alterações na ficha.

| Área de permissões | Escopo verificado |
|---|---|
| Solicitações | `customer_requests.view` e `customer_requests.manage` permitem ajustar dados e itens em **Aguardando proposta** na ficha sem proposta ou OS. O acesso apenas à conversão com `customer_requests.convert` e permissão comercial mantém o escopo de precificação. |
| Propostas comerciais | `proposals.manage` protege os valores e a edição comercial. A alteração de preço isolada preserva a OS. Alterar o escopo de uma OS já liberada exige novo aceite e aplicação do escopo. |
| Ordens de serviço | O acompanhamento interno respeita `work_orders.manage` no rascunho ou `work_orders.revise` na OS aberta ou em execução. Atribuir responsável exige também a autorização de atribuição, com `work_orders.manage` e `work_orders.assign`. O planejamento impresso exige revisão após a liberação. |

Nenhuma chave nova. Os testes verificam o cliente imutável, o equipamento de outro cliente, a atribuição de outra empresa, as permissões restritas, a reversão da alteração, o cancelamento da confirmação, a exclusão com uma confirmação e a preservação das revisões oficiais. O responsável e a data exclusivos da ficha são auditados separadamente.

A regressão local passou com 179 testes e 2.782 asserções. Após integrar as correções da solicitação à ação **Salvar e gerar proposta**, passaram 11 testes com 173 asserções, inclusive a reversão da gravação em caso de falha na conversão. Os conjuntos têm testes em comum.

```sh
export PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php \
  tests/Feature/WorkOrders/WorkOrderTest.php \
  tests/Feature/Filament/ShellAccessTest.php \
  tests/Feature/CustomerRequests/SaveAndGenerateProposalTest.php \
  tests/Feature/CustomerRequests/CustomerRequestTest.php \
  tests/Unit/{ServiceCaseEntryTest,PermissionGroupsTest}.php \
  tests/Feature/Files/PrivateFilesTest.php \
  tests/Feature/CustomerRequests/PlannedModeTest.php \
  tests/Feature/CustomerRequests/RequestEquipmentTest.php \
  tests/Feature/Filament/FeedbackTest.php \
  tests/Feature/Proposals/{ProposalDraftTest,ProposalIssuanceTest}.php
php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php tests/Feature/CustomerRequests/SaveAndGenerateProposalTest.php \
  --filter 'test_case_changes_|SaveAndGenerateProposalTest'
CASE_ITEM_SCREENSHOTS=true CASE_CAPTURE_DIR=docs/evidencias/DEV-ATD/edicao-revisoes \
  php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php --filter test_case_shared_number
```

O teste com o Chrome passou com 207 asserções. No painel lateral, **Continuar editando** preservou a quantidade após o [aviso sobre a proposta e a OS](edicao-revisoes/confirmar-escopo-1366.png). Na tabela, Escape preservou o preço digitado. As capturas mostram a confirmação de preço em [1366 px](edicao-revisoes/confirmar-preco-1366.png), [820 px](edicao-revisoes/confirmar-preco-820.png) e [390 px](edicao-revisoes/confirmar-preco-390.png). Passaram também Pint, `node --check tests/Browser/service-cases.cjs`, `npm run build` e `git diff --check`. A homologação com a SEND permanece pendente.

## Status global

**22/12/2026 · ATD-06, RN-OS-010, RN-OS-011, RN-OS-013 e PV-02.** O atendimento nasce aberto. O encerramento manual, o cancelamento da ficha e o cancelamento da OS são transições distintas. Preservam os documentos, o histórico e a numeração. Sem reabertura automática.

Em **Equipe e permissões → Perfis**, **Atendimentos** reúne `service_cases.complete` e `service_cases.cancel`. **Ordens de serviço** inclui `work_orders.cancel`. Em **Solicitações**, a consulta com `customer_requests.view` permite cancelar a ficha antes da proposta. A partir do primeiro rascunho é exigida a permissão de cancelamento do atendimento. A movimentação de equipamentos continua dependendo de `asset_custody.record`. Os perfis personalizados não recebem concessões automáticas.

As migrations 000065 e 000066 foram aplicadas no MySQL local de desenvolvimento e de testes, preservando o campo existente `work_orders.cancelled_at`. A consulta de conferência em desenvolvimento encontrou uma solicitação cancelada com atendimento cancelado e uma OS concluída com atendimento aberto. A ficha #1008 respondeu HTTP 200 e apresentou **Cancelar atendimento** ao proprietário em **Atendimento**. Não houve cancelamento real para produzir evidências.

Os testes cobriram o cancelamento pelo usuário de consulta antes da proposta, o bloqueio desde o rascunho, a devolução parcial, o cancelamento da OS antes da última devolução, a consulta do planejamento liberado, a recusa de acesso entre empresas, o encerramento manual, a revisão pendente, o conflito de versão e os filtros. Os 8 testes com capturas passaram com 443 asserções em PHP 8.5.1, MySQL 8.4 e Chrome com dados fictícios. O navegador conferiu também Escape, navegação por teclado e ausência de alertas nativos.

| Largura | Lista | Cancelar atendimento | Cancelar OS | Concluir | Histórico de encerramento |
|---|---|---|---|---|---|
| 1366 px | [Lista](status-global/lista-1366.png) | [Confirmação](status-global/cancelar-atendimento-1366.png) | [Confirmação](status-global/os-cancelar-1366.png) | [Confirmação](status-global/concluir-1366.png) | [Ficha](status-global/concluido-1366.png) |
| 820 px | [Lista](status-global/lista-820.png) | [Confirmação](status-global/cancelar-atendimento-820.png) | [Confirmação](status-global/os-cancelar-820.png) | [Confirmação](status-global/concluir-820.png) | [Ficha](status-global/concluido-820.png) |
| 390 px | [Lista](status-global/lista-390.png) | [Confirmação](status-global/cancelar-atendimento-390.png) | [Confirmação](status-global/os-cancelar-390.png) | [Confirmação](status-global/concluir-390.png) | [Ficha](status-global/concluido-390.png) |

```sh
export PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
CASE_STATUS_SCREENSHOTS=true CASE_CAPTURE_DIR=docs/evidencias/DEV-ATD/status-global \
  php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php \
  --filter 'test_case_(lifecycle|attachments_obey|shared_number|manages_request)'
```

A rodada ampliada executou 277 testes e 4.142 asserções. Houve duas falhas. O teste da equipe ainda esperava oito categorias. Ele agora confere nove categorias e as três permissões novas. O teste do painel de envio da proposta excedeu o tempo de espera em uma interação no Chrome. Os dois testes passaram na reexecução com 67 asserções. O envio foi conferido novamente sem alterar seu fluxo, junto com as transições de atendimento e o catálogo de perfis. Essa última rodada passou com 8 testes e 275 asserções. Os conjuntos têm testes em comum. A rodada ampliada inteira não foi repetida.

```sh
php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php \
  tests/Feature/WorkOrders/WorkOrderTest.php \
  tests/Feature/Filament/ShellAccessTest.php \
  tests/Feature/CustomerRequests/SaveAndGenerateProposalTest.php \
  tests/Feature/CustomerRequests/CustomerRequestTest.php \
  tests/Unit/{ServiceCaseEntryTest,PermissionGroupsTest}.php \
  tests/Feature/Files/PrivateFilesTest.php \
  tests/Feature/CustomerRequests/PlannedModeTest.php \
  tests/Feature/CustomerRequests/RequestEquipmentTest.php \
  tests/Feature/Filament/FeedbackTest.php \
  tests/Feature/Proposals/{ProposalDraftTest,ProposalIssuanceTest}.php \
  tests/Feature/Custody/AssetCustodyTest.php \
  tests/Feature/Authorization/{OwnerAccessTest,TeamSettingsTest,RbacTest,ActingModeTest}.php \
  tests/Feature/Executions \
  tests/Feature/Proposals/ProposalSharingTest.php
php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Authorization/TeamSettingsTest.php tests/Feature/Proposals/ProposalSharingTest.php \
  --filter 'test_permission_categories_in_the_browser|test_browser_drawer_desktop_mobile_keyboard_and_slow_navigation'
php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php tests/Feature/Authorization/TeamSettingsTest.php tests/Feature/Proposals/ProposalSharingTest.php tests/Unit/PermissionGroupsTest.php \
  --filter 'test_case_lifecycle|test_role_creation_explains|test_browser_drawer_desktop_mobile_keyboard_and_slow_navigation|PermissionGroupsTest'
```

Passaram também `vendor/bin/phpunit tests/Unit/PermissionGroupsTest.php`, Pint, `node --check` nos dois roteiros modificados, `npm run build`, as verificações do Composer e `git diff --check`. A validação visual com a SEND continua pendente.

## Fluxo do atendimento

**22/12/2026 · Verificação local.** Em uma ficha salva, abrir **Fluxo** entre **Atendimento** e **Itens**. O resumo mostra a etapa atual. **Localizar etapa** leva o foco ao cartão. Os indicadores abrem as áreas correspondentes. O detalhamento das movimentações preserva os registros da solicitação e da OS. A pesquisa da fila de certificados usa o número da OS e respeita as etapas disponíveis ao perfil.

| Cenário fictício | Desktop | Tablet | Celular |
|---|---|---|---|
| Recusa da revisão 00 e revisão 01 aguardando aprovação | [1366 px](fluxo/fluxo-aprovacao-1366.png) | [820 px](fluxo/fluxo-aprovacao-820.png) | [390 px](fluxo/fluxo-aprovacao-390.png) |
| Dois equipamentos recebidos, um serviço executado e um documento pendente | [1366 px](fluxo/fluxo-execucao-1366.png) | [820 px](fluxo/fluxo-execucao-820.png) | [390 px](fluxo/fluxo-execucao-390.png) |

**Regras e acesso.** CA-ATD-02, 04, 05, 08, 12–14, 17 e 18, CA-05/06, RN-TEN-002/003, RN-PRO-005–009, RN-OS-010/011/013 e RN-EXE-005. A página reutiliza as Policies das áreas **Solicitações**, **Propostas comerciais**, **Ordens de serviço**, **Recebimento e execução** e **Certificados**. A ação de concluir exige `service_cases.complete` em **Atendimentos** e revalida as condições na transação de encerramento. Nenhuma permissão, coluna ou transição nova.

**Cobertura.** [Integração comercial](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) verifica o proprietário com acesso total e perfil restrito, técnico sem acesso comercial, isolamento entre empresas, OS direta, vencimento, recusa, revisões, execução parcial, campo sem movimentação, reentrada, devolução parcial, cancelamento e conclusão manual. [Certificados](../../../tests/Feature/Certificates/CertificateDraftTest.php) verifica a contagem da publicação vigente durante uma correção. [Navegador](../../../tests/Browser/service-cases.cjs) verifica etapa única, largura, posicionamento, foco por teclado e expansão das movimentações em HTML da aplicação com dados fictícios.

Reproduzir no ambiente de teste com PHP 8.5, MySQL 8.4 em `send_test`, Redis de teste e Chrome local, conforme a configuração de navegador deste roteiro.

```sh
npm run build
CASE_CAPTURE_DIR=docs/evidencias/DEV-ATD/fluxo CASE_FLOW_SCREENSHOTS=true \
php -d memory_limit=768M vendor/bin/phpunit --colors=never \
  tests/Feature/Proposals/CommercialIntegrationTest.php \
  tests/Feature/Certificates/CertificateDraftTest.php \
  tests/Unit/PermissionGroupsTest.php tests/Feature/Filament/FeedbackTest.php \
  --filter 'discard_confirmation_remains|PermissionGroups|test_case_|test_revising_a_published_certificate'
```

**Resultados locais.** PHP 8.5.1 do Herd, MySQL 8.4 e Chrome. Na rodada de 41 testes e 1.017 asserções, passaram 38 testes. O cenário de OS direta encontrou espera por trava no MySQL, o download do anexo retornou 409 e a navegação lenta falhou na verificação da largura inicial do campo. Na repetição passaram a OS direta e o teste adicional da edição local da proposta. Houve nova espera por trava no cenário de anexo e timeout do navegador. A execução final de `test_case_manages_request_attachments` e `discard_confirmation_remains` passou com 2 testes e 79 asserções. Os três casos passaram em repetições, sem alterar os limites da aplicação ou dos testes. A suíte completa do projeto não foi executada.

Passaram `php -v`, `php -m`, `composer validate`, `composer check-platform-reqs --lock`, `npm run build`, Pint nos arquivos PHP da entrega, `node --check tests/Browser/service-cases.cjs` e `git diff --check`. A homologação pela SEND permanece pendente.

A seleção `test_case_(flow|traceable_pair|lifecycle_requires_separate|direct_order_replay)` passou com 6 testes e 120 asserções. Após o ajuste das barras e da espera pelo carregamento visual, a repetição com `test_case_(flow_tracks|traceable_pair)` e capturas passou com 2 testes e 58 asserções nas três larguras.

## Custódia e certificados na ficha

**22/12/2026 · ATD-01, ATD-11, CA-ATD-05, CA-05/06, RN-EXE-005 e RN-CER-001/008–012.** Verificação local com dados fictícios, PHP 8.5.1 do Herd, MySQL 8.4 em `send_test` e Chrome. A homologação com a SEND continua pendente.

| Área | 1366 px | 820 px | 390 px |
|---|---|---|---|
| Recebimentos e devoluções | [Desktop](operacao/recebimento-1366.png) | [Tablet](operacao/recebimento-820.png) | [Celular](operacao/recebimento-390.png) |
| Certificados com classificação pendente | [Desktop](operacao/certificados-1366.png) | [Tablet](operacao/certificados-820.png) | [Celular](operacao/certificados-390.png) |
| Menu da ficha | [Lateral](operacao/recebimento-1366.png) | [Tablet](operacao/menu-820.png) | [Celular](operacao/menu-390.png) |

- [CaseCustody](../../../app/Livewire/ServiceCases/CaseCustody.php) usa a origem da ficha, a projeção de custódia e as ações existentes. A categoria **Recebimento e execução** mantém `asset_custody.record` e a autorização sobre a solicitação ou OS. O atalho da execução abre a ficha. A lista global e o formulário da solicitação antiga ficam reservados à navegação anterior.
- [CaseCertificates](../../../app/Livewire/ServiceCases/CaseCertificates.php) exige acesso à OS e aos certificados. A categoria **Certificados** mantém `certificates.draft`, `review`, `approve`, `publish`, `revise` e `cancel` sob o mesmo prefixo. A aprovação exige habilitação técnica vigente. O editor conserva a lateral e o retorno à aba de origem. O PDF vigente continua disponível durante uma correção. Nenhuma alteração de esquema ou concessão de acesso.
- [Integração comercial](../../../tests/Feature/Proposals/CommercialIntegrationTest.php), Custody, ShellAccessTest e PermissionGroupsTest totalizaram 78 testes. Passaram 77 na rodada conjunta. O MySQL detectou um deadlock na gravação da proposta direta em `test_case_direct_proposal_receipt_and_ui`. A repetição desse teste com `discard_confirmation_remains` passou com 2 testes e 17 asserções. A rodada ampliada inicial havia atingido o limite de memória da CLI. As rodadas seguintes usaram `php -d memory_limit=512M vendor/bin/phpunit` e discos de teste isolados por TEST_TOKEN.
- [CertificateDraftTest](../../../tests/Feature/Certificates/CertificateDraftTest.php) passou com 10 testes e 502 asserções no filtro `case_certificate|draft_queue|overview_groups|revising_a_published|cancelled_current|review_requires|return_and_reopen|disabled_signer`. Inclui rascunho, fila global, atuação sem autorização técnica, PDF vigente, cancelamento e isolamento entre empresas.
- [Chrome e Livewire](../../../tests/Browser/service-cases.cjs) com `CASE_OPERATIONS_SCREENSHOTS=1` e filtro `case_traceable_pair|case_custody_scopes` passaram com 2 testes e 92 asserções. Foram verificados o bloqueio da rota anterior, a origem fixa, o acesso por perfil, o menu, o teclado, Escape sem alteração, a preservação da observação e o descarte sem diálogo nativo. O Chrome instalado foi informado por `PUPPETEER_EXECUTABLE_PATH` e `PDF_CHROME_PATH` no processo de teste.
- Passaram `composer validate`, `composer check-platform-reqs --lock`, Pint nos arquivos PHP alterados, `npm run build`, `node --check tests/Browser/service-cases.cjs` e `git diff --check`. A suíte completa do projeto ficou fora desta verificação.

## Novo atendimento

**Atualização de 22/12/2026.** O [cadastro rápido de cliente e contato](../DEV-009/README.md#cliente-e-contato-em-painéis-separados) passou a usar dois painéis independentes. As capturas abaixo registram a versão anterior.

**22/12/2026 · ATD-02, CA-ATD-01–03, RN-CLI-001 e UX-16.** Na criação por solicitação, a escolha do cliente revela os dados vinculados e as informações do atendimento. O cadastro rápido mostra o telefone da pessoa no cartão e os telefones do cliente abaixo. **Salvar e ir para Itens** registra o rascunho e abre a aba vazia. A edição de pedidos existentes, a proposta direta e a criação fora da navegação centralizada mantêm seus fluxos.

| Etapa | Capturas com dados fictícios |
|---|---|
| Antes da seleção | [Desktop](novo-atendimento/inicio-1366.png) |
| Cadastro rápido | [Desktop](novo-atendimento/painel-1366.png) · [Celular](novo-atendimento/painel-390.png) |
| Após salvar e selecionar | [Desktop](novo-atendimento/atendimento-1366.png) · [Tablet](novo-atendimento/atendimento-820.png) · [Celular, cliente](novo-atendimento/atendimento-390.png) · [Celular, atendimento](novo-atendimento/dados-390.png) |

O acesso à abertura e à inclusão de itens usa `customer_requests.view` e `customer_requests.manage` em **Solicitações**. O cadastro rápido mantém `customers.manage` em **Cadastros**. A conversão continua exigindo `customer_requests.convert` em **Solicitações** e `proposals.manage` em **Propostas comerciais**. Nenhuma alteração de catálogo ou banco.

[CustomerRequestTest](../../../tests/Feature/CustomerRequests/CustomerRequestTest.php) cobre a ordem dos telefones, gravação independente, exigência do cliente, separação das observações, bloqueio das ações comerciais na criação, redirecionamento, recusa do encaminhamento vazio e inclusão do primeiro item. As capturas usam Chrome com Livewire e MySQL `send_test`, em transações de teste independentes para cada largura. Homologação pela SEND pendente.

Com PHP 8.5.1, o teste de edição de 50 itens atingiu o limite inicial de 128 MB. A execução com `php -d memory_limit=768M vendor/bin/phpunit` cobriu clientes, solicitações, cadastros rápidos, feedback, OS, autorização e categorias. Passaram 133 dos 134 testes na rodada conjunta. A simulação de seleção no navegador acionou a barra superior. Após direcioná-la ao formulário, os oito testes de `FeedbackTest` passaram, incluindo Escape e descarte com navegação lenta. Outra rodada com os dois testes de cadastro e abertura, entrada por perfil e integração comercial passou com 15 testes e 460 asserções. Os totais têm sobreposição.

Na verificação complementar em Chrome, abrir o painel pelo teclado, fechar sem mudanças, preservar os dados com Escape, descartar o cadastro e abrir novamente funcionaram em desktop e celular. O fluxo também verificou **Continuar editando**, a gravação com dois telefones distintos e a abertura da aba vazia com **Adicionar item**. O cancelamento da página intacta voltou sem diálogo. Pint nos arquivos PHP alterados, `composer validate`, `composer check-platform-reqs --lock`, `npm run build` e `git diff --check` passaram.

## Solicitante na abertura

**22/12/2026 · ATD-02, RN-CLI-001, CA-ATD-02/03.** Em **Novo atendimento** por solicitação, o solicitante é obrigatório. Com um único contato ativo, a seleção é automática, inclusive após o cadastro rápido. Com vários, a escolha é manual. Sem opções, o usuário autorizado pode cadastrar um contato na própria tela. O painel de cliente continua aceitando cadastro sem contato. As capturas da seção anterior antecedem a obrigatoriedade.

[CustomerRequestTest](../../../tests/Feature/CustomerRequests/CustomerRequestTest.php) verifica as três situações, cancelamento e confirmação da troca de cliente, cadastro rápido, recusa de contato inativo ou de outro cliente e persistência da escolha manual. A abertura valida o solicitante antes da numeração e mantém a verificação de vínculo na transação. Permanecem as permissões de **Solicitações** e **Cadastros** descritas acima. Sem migração ou alteração nos atendimentos existentes. A conferência visual fica com o responsável pelo produto.

A regressão local com PHP 8.5.1 e MySQL `send_test` passou com 52 testes e 895 asserções. A seleção incluiu solicitações, equipamentos, cadastros rápidos, propostas, entrada por perfil, atuação restrita e categorias de permissões. Pint e `git diff --check` passaram nos arquivos alterados.

## Data desejada na criação

**22/12/2026 · ATD-02.** O formulário **Novo atendimento** por solicitação omite **Data desejada pelo cliente**. Na edição, o campo continua disponível. A criação de solicitações pela navegação anterior mantém a data opcional. Sem alteração de permissões ou de banco.

Cinco testes de `CustomerRequestTest` passaram com 138 asserções em MySQL, incluindo a criação com data enviada fora do formulário e a regressão da solicitação anterior. Pint e a verificação de sintaxe do teste de navegador passaram. A conferência visual fica com o responsável pelo produto.
