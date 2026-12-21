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
