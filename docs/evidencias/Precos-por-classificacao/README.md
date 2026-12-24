# Preços por classificação do serviço

**23/12/2026 · Desenvolvimento local** · [Requisitos e critérios de aceite](../../modulos/comercial/SEND-PRD-Precos-por-Classificacao-v1.0.md) · [Migrações](../../engenharia/schema.md)

## Classificação obrigatória no item da proposta

**23/12/2026 · CA-PRC-07.** O [campo da proposta](../../../app/Filament/Support/ProposalPricingFields.php) aceita **Acreditado**, **Não acreditado** e **Não aplicável**. A escolha vem do serviço quando disponível. O [servidor](../../../app/Actions/Proposals/ResolveProposalDraft.php) exige uma classificação ao salvar uma linha nova ou alterada, mesmo com preço manual. Itens importados da solicitação podem aguardar correção individual. A emissão depende de todas as linhas. A permissão continua sendo `proposals.manage` em **Propostas comerciais**.

O [cenário no Chrome](../../../tests/Browser/service-cases.cjs) confirmou que o seletor começa vazio quando não há padrão, exibe a mensagem junto ao campo e a notificação de erro ao tentar salvar e oferece apenas três opções após a escolha. Capturas com dados fictícios em [1366 px](itens-classificacao-1366.png), [820 px](itens-classificacao-820.png) e [390 px](itens-classificacao-390.png).

A execução isolada em PHP 8.5.1 e MySQL 8.4 passou com 50 testes e 891 asserções. A rodada incluiu os cenários de classificação, edição individual, cancelamento, preços e emissão de [CommercialIntegrationTest](../../../tests/Feature/Proposals/CommercialIntegrationTest.php), além de ProposalDraftTest, SaveAndGenerateProposalTest e ServiceCatalogTest. A rodada simultânea anterior teve conflitos de bloqueio em `send_test`. O cenário de classificação pendente com `CASE_PRICING_SCREENSHOTS=1` passou nas três larguras. Pint, sintaxe JavaScript e `git diff --check` passaram nos arquivos alterados.

## Unidade de cobrança

**23/12/2026 · RF-04 e RN-SRV-004.** Os cadastros completo e rápido usam o [mesmo seletor](../../../app/Filament/Resources/ServiceResource.php) com as opções de [ServiceBillingUnit](../../../app/Enums/ServiceBillingUnit.php). A unidade padrão aparece como **Unidade (por equipamento)** ou, na compatibilidade **Não se aplica**, **Unidade (por serviço)**. As duas opções gravam `unidade`. A consulta local encontrou 28 serviços com `unidade` e 6 com `hora`. Nenhum dado precisou de conversão. A permissão continua sendo `services.manage` em Cadastros.

O PHPUnit local passou com 17 testes e 324 asserções. A rodada reuniu [ServiceCatalogTest](../../../tests/Feature/Services/ServiceCatalogTest.php), os cenários de cadastro rápido e restrição de preços em [CustomerRequestTest](../../../tests/Feature/CustomerRequests/CustomerRequestTest.php) e o cálculo por quantidade em [ProposalDraftTest](../../../tests/Feature/Proposals/ProposalDraftTest.php). Verificamos as quatro opções, a ajuda do campo, a persistência, a manutenção do preço e a rejeição de valor vazio ou fora da lista. Pint e `git diff --check` passaram nos arquivos da entrega.

## Resultado funcional

Um serviço pode ter preços independentes para Acreditado, Não acreditado e Não aplicável. A solicitação registra a previsão original. No rascunho, cada item pode adotar uma classificação diferente. Uma negociação continua visível até o comercial escolher manter o valor, aceitar a sugestão disponível ou informar outro preço. A condição **A confirmar** impede a emissão antes da reserva de número.

O exemplo de CA-PRC-03 usa duas linhas do mesmo serviço. Duas unidades de R$ 250,00 com R$ 20,00 de desconto somam R$ 480,00. A outra linha de R$ 150,00 leva a proposta a R$ 630,00. O cliente recebe a classificação e o preço contratado. A sugestão e a origem do preço permanecem internas.

O catálogo usa `services.manage` em Cadastros. A solicitação mantém as permissões de consulta, edição e conversão. O acesso comercial para negociar e editar usa `proposals.manage` em Propostas comerciais. As permissões de compartilhamento, decisão, OS e aprovação técnica continuam independentes. Nenhuma chave ou categoria nova.

## Transição local

A simulação do catálogo encontrou 28 valores anteriores em seis empresas. As migrações 000100 a 000102 foram aplicadas no lote local 54. A conferência encontrou 19 preços mapeados à classificação padrão e nove serviços com preço anterior pendente. O filtro **Preço anterior pendente de classificação** permite localizar esses registros. A ausência de classificação histórica em solicitações permanece explícita. A origem desconhecida de um unitário anterior é tratada como manual.

## Verificação

| Critérios | Evidência automatizada |
|---|---|
| CA-PRC-01, 02, 06, 13 e 16 | [Catálogo e migração](../../../tests/Feature/Services/ServiceCatalogTest.php) e [solicitação, cadastro rápido e autorização](../../../tests/Feature/CustomerRequests/CustomerRequestTest.php) |
| CA-PRC-03 a 14 e 17 | [Cenários comerciais](../../../tests/Feature/Proposals/CommercialIntegrationTest.php), [validação de rascunho](../../../tests/Feature/Proposals/ProposalDraftTest.php) e [emissão](../../../tests/Feature/Proposals/ProposalIssuanceTest.php) |
| CA-PRC-15 | [Folha FM-COM-001 Rev. 07](../../../tests/Feature/Proposals/ProposalSheetTest.php) com uma e várias páginas. Compara a folha, o PDF armazenado, o download e o compartilhamento. |
| CA-PRC-18 | [Independência da classificação e autorização técnica](../../../tests/Feature/Certificates/CertificateDraftTest.php) |

### Conferência visual

Em cada percurso, o [teste no navegador](../../../tests/Browser/service-cases.cjs) abriu o painel, trocou de Não acreditado para Acreditado, conferiu a manutenção de R$ 140,00 e selecionou **Usar preço sugerido**. O valor mudou para R$ 250,00 com origem automática. As capturas registram o momento da escolha, com dados fictícios.

| Percurso | Computador | Tablet | Celular |
|---|---|---|---|
| Itens → Salvar item | [1366 px](itens-precos-1366.png) | [820 px](itens-precos-820.png) | [390 px](itens-precos-390.png) |
| Proposta → Informações → Aplicar | [1366 px](proposta-precos-1366.png) | [820 px](proposta-precos-820.png) | [390 px](proposta-precos-390.png) |

### Execução local

PHP 8.5.1 e MySQL 8.4 na base de testes isolada `send_test`. O navegador usou Chrome e Puppeteer. A execução de 253 testes abrangeu Propostas, Serviços, OS, Custódia, Feedback e Solicitações. Passaram 251 na primeira execução ampla. As duas falhas envolveram o momento da consulta da OS e a identificação de modalidade e local junto à TAG no PDF. A verificação de localização da OS passou a ocorrer depois do aceite e a folha compartilhada passou a agrupar esses dados. Os dois casos passaram na reexecução. A rodada final direcionada passou com 22 testes e 495 asserções, incluindo a revisão de classificação, a aprovação técnica, a localização, o compartilhamento e a conversão pelo formulário. A suíte completa de 253 testes não foi repetida após os ajustes.

O comando `CASE_PRICING_SCREENSHOTS=1 vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php --filter 'test_pricing_drawer|test_pricing_classification_alone'` passou com dois testes e 62 asserções. Para guardar novas capturas fora do repositório, definir `CASE_CAPTURE_DIR`. O build de produção dos arquivos estáticos, o Pint nos arquivos PHP da entrega, a verificação de sintaxe JavaScript e `git diff --check` passaram.

### Limites

A homologação comercial pela SEND permanece pendente. Conferir o enquadramento de serviços de laudo, a negociação em troca de classificação e o mapeamento individual dos preços anteriores. O ambiente de desenvolvimento não representa uma validação de produção.
