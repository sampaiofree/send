# SEND | Preços por classificação do serviço

**PRD complementar · v1.0 · 23/12/2026**

**Situação** Implementado localmente. [Verificação e limites](../../evidencias/Precos-por-classificacao/README.md). Homologação com a SEND pendente.

**Áreas** Cadastros → Serviços e Comercial → Atendimentos

**Base** RF-04, RF-05, DEV-029A, DEV-ATD-03 e CA-ATD-19

[Índice](../../README.md) · [Módulos](../README.md) · [Atendimento centralizado](../atendimento/SEND-PRD-Atendimento-Centralizado-v1.0.md) · [Regras de negócio](../../produto/BRD_2.md) · [Decisões em aberto](#8-decisões-em-aberto)

## 1. Resultado esperado

O comercial deve conseguir cotar o mesmo serviço com preços diferentes conforme a classificação prevista, sem duplicar o cadastro. A equipe escolhe a classificação de cada item no rascunho, recebe a sugestão correspondente e pode negociar o valor. O cliente vê no documento qual classificação está contratando e quanto pagará por ela.

**Exemplo de referência.** A empresa cadastra uma única vez “Calibração de manômetro”, com unidade de cobrança por equipamento e classificação padrão **Não acreditado**. Os valores abaixo são fictícios.

| Classificação | Preço sugerido no cadastro | Comportamento na proposta |
|---|---:|---|
| Acreditado | R$ 250,00 | Ao escolher essa opção em uma linha sem negociação, o unitário passa a R$ 250,00. |
| Não acreditado | R$ 150,00 | Ao selecionar o serviço, o item começa com esta classificação e este valor. |
| Não aplicável | Sem preço | Quando cabível, o comercial informa o unitário manualmente. |

Na mesma proposta, duas calibrações acreditadas com desconto de R$ 20,00 na linha custam R$ 480,00. Uma calibração não acreditada custa R$ 150,00. **Total da proposta de R$ 630,00**, com duas linhas independentes e um único serviço no catálogo.

### Decisões já tomadas

- Usar um cadastro por serviço, com classificação padrão e preços sugeridos por classificação. Preservar a negociação manual.
- Permitir editar a classificação prevista por item durante o rascunho da proposta. A solicitação mantém a previsão em consulta.
- Exigir classificação ao salvar cada item incluído ou editado na proposta. A importação da solicitação pode trazer pendências. Enquanto houver uma linha sem classificação, bloquear a emissão mesmo com preço válido.
- Exigir nova revisão para qualquer mudança na proposta emitida, inclusive preço, logotipo ou apresentação visual. A mudança de classificação afeta o escopo da OS. A mudança isolada de preço afeta somente a proposta.
- Adotar a folha **FM-COM-001** de **Proposta → Visualizar** como layout único da pré-visualização e do PDF.
- Confirmar a classificação efetiva na execução e na aprovação técnica. A seleção comercial não concede autorização técnica.

O comercial é responsável pelo preço negociado (D1). Permanecem [em aberto](#8-decisões-em-aberto) os casos de laudo com **Não aplicável** e a validação da migração dos preços anteriores.

## 2. Ponto de partida e limites

Antes desta entrega, o catálogo guardava um preço único. A consulta comercial passou a usar `service_classification_prices`. O campo `services.suggested_price` conserva o valor anterior para conferência. A solicitação registra a referência e a negociação. A proposta preserva a classificação, o preço aplicado e sua origem por item.

Esta especificação substitui a orientação de leitura da classificação **somente no editor comercial do rascunho**. A consulta da solicitação e o plano derivado da proposta aceita mantêm os controles existentes.

**Fora do escopo** estão tabelas por cliente ou faixa de quantidade, reajustes em lote, novas regras de desconto, aprovação de margens, alteração de modelos de certificado, mudanças em numeração e criação de novos módulos. A adoção do layout oficial é uma entrega documental associada, com validação própria. Este PRD não autoriza apagar dados ou alterar documentos históricos.

## 3. Jornada e requisitos funcionais

### PRC-01 · Cadastro de serviço

1. No cadastro completo e no cadastro rápido autorizado, manter **Classificação padrão** e substituir o preço único pelo bloco **Preços sugeridos por classificação**. Selecionar uma unidade de cobrança comum aos valores. As opções são **Unidade (por equipamento)**, **Hora**, **Diária** e **Quilômetro (km)**. A unidade padrão aparece como **Unidade (por equipamento)** ou, com identificação opcional na execução, **Unidade (por serviço)**. As duas opções gravam `unidade`. Mudar a unidade mantém os preços informados.
2. Exibir campos monetários opcionais para **Acreditado**, **Não acreditado** e **Não aplicável**. Permitir cadastrar apenas as sugestões utilizadas. A ausência de preço não determina quais classificações o serviço pode oferecer.
3. **A confirmar** representa ausência de classificação. Não tem preço próprio. **Não aplicável** é uma decisão explícita para um serviço ao qual a distinção de acreditação não se aplica.
4. Aceitar reais com até duas casas decimais e valor não negativo. Campo vazio significa ausência de sugestão. Zero é um valor informado. Mostrar erros junto ao respectivo campo.
5. Mudar a classificação padrão só altera a seleção inicial em itens futuros. Cada preço continua vinculado à sua classificação. Alterar ou limpar uma sugestão preserva os itens salvos.
6. Na listagem de serviços, mostrar **Preço do padrão** com a classificação correspondente. Usar “—” quando não houver padrão ou preço correspondente. O detalhe permite consultar todos os preços.
7. Manter os controles de compatibilidade, duplicidade, modalidade e documentos esperados. O serviço pode ter preço mesmo quando dispensa documento.

### PRC-02 · Solicitação do cliente

- Continuar permitindo relato sem serviço, seleção automática do único serviço compatível e cadastro rápido autorizado. Sem serviço selecionado, não exibir previsão nem aplicar sugestão.
- Ao selecionar um serviço, registrar a classificação padrão de referência junto à sugestão do item, a partir do catálogo da empresa ativa. Quando faltar classificação, mostrar **A confirmar**. Não escolher a opção mais barata nem usar a sugestão de outra classificação.
- Mostrar a classificação em consulta. Somente o perfil comercial autorizado vê sugestão, valor negociado e totais da solicitação. O atendimento sem acesso comercial pode registrar o pedido normalmente.
- O valor negociado informado prevalece sobre a sugestão, inclusive se for zero. Se o serviço mudar, limpar a negociação da linha e buscar o padrão do novo serviço, conforme o comportamento atual. O descarte do painel restaura os dados anteriores.
- Encaminhar a solicitação continua permitido sem classificação definida. O comercial deve definir a classificação ao editar o item na proposta.

### PRC-03 · Início da proposta e inclusão de itens

A proposta direta e a proposta iniciada pela solicitação usam o mesmo editor. Na conversão, manter uma única criação de rascunho e preservar a solicitação original.

| Origem | Classificação inicial | Preço unitário inicial |
|---|---|---|
| Item novo com serviço | Padrão do serviço selecionado | Sugestão da classificação selecionada, se cadastrada |
| Solicitação com negociação | Previsão registrada no pedido | Valor negociado, marcado como manual |
| Solicitação sem negociação | Previsão registrada no pedido | Sugestão salva na linha. Se ausente, buscar o preço atual da mesma classificação |
| Relato sem serviço | A confirmar | Em branco, pendente de complementação |
| Nova revisão | Previsão da linha anterior | Copiar preço, quantidade, desconto e origem da linha anterior |

Manter o vínculo entre valor e classificação. Se a sugestão salva pertencia a outra classe, buscar apenas a sugestão da nova classe. Se a origem do valor for desconhecida, preservá-lo para conferência conforme D1. Uma mudança posterior no catálogo não deve alterar os dados já negociados.

### PRC-04 · Editor do item na proposta

Na ficha, usar o painel de inclusão e edição de **Equipamentos e serviços** para negociar preços. **Proposta → Informações** exibe os valores salvos com atalho para essa aba. Exibir **Classificação prevista** abaixo de **Serviço** quando o serviço estiver visível e selecionado. Ao mudar a forma de identificar o equipamento, aguardar a escolha do tipo ou equipamento antes de mostrar a classificação. Oferecer apenas **Acreditado**, **Não acreditado** e **Não aplicável**. Sem classificação herdada, exibir **Selecione a classificação** e exigir a escolha ao salvar. Ao selecionar a classificação, mostrar a sugestão correspondente junto ao **Preço unitário** editável.

Exemplo após uma negociação:

| Campo | Conteúdo |
|---|---|
| Serviço | Calibração de manômetro |
| Classificação prevista | Acreditado |
| Padrão do serviço | Não acreditado |
| Preço sugerido | R$ 250,00 por equipamento |
| Preço unitário | R$ 235,00 |
| Ação secundária | Usar preço sugerido |

Mostrar o padrão do serviço quando ele diferir da previsão. Oferecer **Usar preço sugerido** somente quando houver sugestão e a linha estiver em modo manual. Na aba Serviços do Atendimento, a tabela mostra os valores gravados. Alterar preço e quantidade somente em **Ações → Editar**.

| Ação | Resultado esperado |
|---|---|
| Selecionar ou substituir o serviço | Carregar o novo padrão e a sugestão correspondente. Desvincular valor e classificação do serviço anterior. |
| Trocar a classificação com preço automático | Atualizar apenas o unitário da linha pela sugestão correspondente. Na ausência dela, limpar o unitário automático e orientar o preenchimento manual. |
| Alterar o unitário manualmente | Preservar o valor e identificar a origem manual, mesmo que coincida com a sugestão. |
| Trocar a classificação com preço manual | Manter o valor visível até a decisão do comercial. Oferecer **Manter valor negociado** ou **Usar preço sugerido** conforme D1. |
| Alterar quantidade, desconto, descrição ou modalidade | Preservar classificação e unitário. Recalcular os totais quando necessário. |
| Salvar item sem classificação | Impedir a gravação, manter os dados preenchidos e apontar o campo obrigatório. Manter o painel do item aberto. |
| Reabrir, salvar outra linha ou alterar o cabeçalho | Manter as escolhas salvas. Não reaplicar preços ou padrões do catálogo. |
| Cancelar a edição | Restaurar a linha anterior, inclusive classificação, origem e valores. Preservar as demais linhas. |

**Ausência de sugestão.** Exibir “Sem preço sugerido para esta classificação. Informe o preço unitário.” O preenchimento manual continua disponível. Nunca converter ausência em R$ 0,00. Preservar a regra atual que permite importar itens incompletos e exige preço válido ao concluir a edição comercial normal. Um preço manual vindo da solicitação não dispensa a classificação ao editar a linha.

**Cálculo.** Usar o cálculo decimal existente. Por linha, multiplicar quantidade pelo unitário, arredondar o bruto para centavos e subtrair o desconto monetário da linha. Somar os totais das linhas. Preservar o desconto ao trocar de classificação e apontar o erro se ele superar o novo bruto. Nenhum total negativo ou parcial deve parecer definitivo.

**Interação.** Usar componentes nativos do Filament, suporte a teclado e celular e as proteções de alterações pendentes já existentes. Atualizar a prévia no painel e refletir os valores na tabela depois de salvar. A troca de classificação não salva, emite ou encaminha automaticamente. Usar **Salvar item** para gravar a linha. Quando a edição partir da proposta, oferecer também **Salvar e voltar à proposta**.

### PRC-05 · Validação e emissão

Validar no servidor em todos os caminhos de emissão, antes da reserva de número e da geração do PDF oficial. Verificar a revisão exata que o operador conferiu. Se houver mudança concorrente de preço ou classificação, exigir nova conferência.

| Impedimento | Mensagem sugerida |
|---|---|
| Classificação ausente | “Item 02 — Selecione a classificação prevista antes de emitir a proposta.” |
| Preço ausente | “Item 02 — Informe o preço unitário.” |
| Negociação pendente após troca | “Item 02 — Confirme o preço para a nova classificação.” |
| Desconto superior ao bruto | “Item 02 — O desconto supera o valor do item.” |

Identificar as linhas pendentes e levar o usuário ao item correspondente. Preservar os dados preenchidos. A consulta do rascunho em tela pode indicar pendências. Manter os bloqueios atuais de prévia em PDF para itens incompletos. Uma falha de validação mantém o rascunho sem gerar emissão, número ou compartilhamento.

### PRC-06 · Pré-visualização e documento do cliente

Usar a [folha oficial de referência](https://send.test/app/ui-preview-atlas/atendimentos/31?aba=proposta&subaba=visualizar) como layout único da proposta. A referência identifica a apresentação. Cada empresa fornece seus próprios dados e identidade visual.

- Compartilhar a estrutura documental da folha FM-COM-001 entre tela e PDF, com o mesmo conteúdo, ordem, valores, condições, paginação A4 e identificação da revisão.
- Mostrar a classificação acordada em **Tipo de serviço**, por item. Usar o unitário comercial da proposta e refletir o desconto no total da linha. O cliente não recebe a sugestão interna, a origem do preço ou os controles de edição.
- Validar as variantes comercial e técnico-comercial, inclusive responsabilidades e textos extensos. A emissão utiliza os dados da revisão, sem consultar preços atuais para compor o documento.
- Confirmar que o arquivo baixado e o compartilhado correspondem ao PDF emitido. O modelo `pdf.proposal-v7` compartilha a folha e a paginação com a pré-visualização.

### PRC-07 · Revisão, aceite e execução

| Mudança | Proposta | OS |
|---|---|---|
| Somente preço ou desconto após emissão | Nova revisão comercial e aceite próprio conforme o fluxo vigente | Preservar o planejamento operacional |
| Classificação após emissão, mesmo com preço igual | Nova revisão e novo aceite do escopo | Mostrar impacto, aplicar o aceite e liberar a revisão aplicável da mesma OS |
| Preço ou padrão no catálogo | Usar em novas seleções | Preservar o plano existente |

Em todas as empresas, o primeiro aceite válido cria uma única OS em **Aguardando abertura**. A OS recebe a classificação acordada por linha, sem preços. Uma revisão em preparação não altera o plano liberado. A execução registra sua classificação efetiva e mantém as verificações de autorização técnica, conferência e publicação. O certificado usa a classificação da execução. Uma divergência segue o fluxo aplicável e não reescreve a proposta.

## 4. Acesso, privacidade e auditoria

Reutilizar as permissões abaixo e aplicar as Policies no servidor. Não criar permissão nova para editar a classificação de um item comercial.

| Área em Perfis | Permissão existente | Alcance |
|---|---|---|
| Cadastros | `services.manage` | Configurar preços e padrão no catálogo. Cadastro rápido depende também do acesso ao formulário de origem. |
| Solicitações | `customer_requests.view`, `customer_requests.manage` | Consultar ou editar o pedido conforme a ação. Acesso isolado não libera preços comerciais. |
| Solicitações e Propostas comerciais | `customer_requests.convert`, `proposals.manage` e consulta ao pedido | Iniciar a proposta a partir da solicitação. A negociação no pedido exige edição autorizada e acesso comercial. |
| Propostas comerciais | `proposals.manage` | Editar classificação, unitário e desconto em rascunho e emitir conforme validações existentes. Registrar a decisão do cliente e compartilhar mantêm permissões próprias. |
| Ordens de serviço e execução | Permissões operacionais vigentes | Ler a previsão aplicável sem expor valores comerciais. |

- Restringir catálogo, sugestão, solicitações e revisões à empresa ativa. Conferir o cliente e o vínculo do item no servidor. Testar proprietário com acesso total e em atuação restrita.
- Não enviar preços a perfis sem acesso comercial pelo estado do Livewire, respostas, anexos ou histórico operacional. Gerenciar o catálogo não libera negociações de clientes.
- Registrar alterações de preço do catálogo e do item com autor, empresa, data, origem, classificação e valores antes/depois. Conservar a identificação da revisão e restringir os valores auditados aos perfis autorizados.

## 5. Dados e pontos de implementação

**Implementação local.** O cadastro permanece único. A tabela `service_classification_prices` guarda uma linha por empresa, serviço e classificação com preço informado. Usar chave única por essa combinação, FK composta para o serviço da empresa, enum validado e `DECIMAL(14,2)` não negativo. Ausência de linha representa ausência de preço. Independência das configurações documentais permite precificar serviços que dispensam documento.

| Registro | Dados que precisam sobreviver à gravação |
|---|---|
| Serviço | `default_classification` e sugestões por classificação |
| Item da solicitação | Classificação usada na cotação, `suggested_price` e `negotiated_price`, mantendo distinção entre zero e ausência |
| Item da proposta | `classification_hint`, sugestão de referência, origem automática ou manual, `unit_price`, quantidade, desconto e total |
| Revisão da proposta | Classificação e valores na comparação de versões, validação de concorrência, auditoria e cópia para nova revisão. Preservar a separação entre informações internas e conteúdo do cliente. |
| Item do plano da OS | `classification_hint` da linha aceita, sem valores comerciais |

A origem do preço precisa ser explícita. Comparar o unitário ao preço atual do catálogo não identifica uma negociação. A sugestão e seu vínculo com o serviço devem ser determinados no servidor, inclusive na edição pelo painel e na conversão. Consultar os preços em lote, sem uma consulta por item. Validar o conjunto de classificações permitido e rejeitar dados de outra empresa, item ou revisão.

**Transição de dados.** Copiar o preço único atual apenas para a classificação padrão definida. Sem padrão confiável, conservar o valor para conferência e listar o serviço como pendente de mapeamento. Não replicar um preço nas demais classes. Preservar valores existentes nas linhas e tratar origem desconhecida como manual. Executar a migração em ambiente de teste com simulação por empresa, contagem de pendências, reexecução idempotente e verificação antes de retirar a leitura antiga. Evitar duas fontes de preço ativas. Não exigir compatibilidade visual com PDFs de demonstração antigos.

### Referências no repositório

- [Cadastro](../../../app/Filament/Resources/ServiceResource.php) e [gravação de serviços](../../../app/Actions/Services/SaveService.php). O [serviço](../../../app/Models/Service.php) consulta a sugestão por classificação. O preço único anterior permanece como referência de migração.
- [Sugestão nos formulários](../../../app/Filament/Support/RegistrationActions.php), [pedido](../../../app/Actions/CustomerRequests/ManageCustomerRequests.php) e [conversão](../../../app/Actions/CustomerRequests/ConvertCustomerRequest.php). O [editor de preço](../../../app/Filament/Support/ProposalPricingFields.php) distingue valor automático, manual e escolha pendente após troca de classificação.
- [Editor](../../../app/Filament/Resources/ProposalResource.php), [resolução](../../../app/Actions/Proposals/ResolveProposalDraft.php), [gravação](../../../app/Actions/Proposals/SaveProposalDraft.php) e [alterações na ficha](../../../app/Actions/ServiceCases/EditCase.php). Esses caminhos preservam a escolha comercial.
- [Dados da revisão](../../../app/Models/ProposalRevision.php), [totais](../../../app/Services/Proposals/ProposalTotals.php), [emissão](../../../app/Actions/Proposals/IssueProposalRevision.php) e [snapshot](../../../app/Services/Proposals/ProposalSnapshot.php). A revisão verifica pendências de importação, localização e classificação. A emissão revalida o conteúdo e a versão do rascunho.
- [Folha na ficha](../../../resources/views/filament/service-cases/proposal-sheet.blade.php), [PDF atual](../../../resources/views/pdf/proposal-v7.blade.php), [comparação de impacto](../../../app/Services/ServiceCases/CaseImpact.php) e [plano aceito](../../../app/Services/WorkOrders/ProposalOperationalPlan.php).

## 6. Critérios de aceite

Usar empresas, usuários, clientes e serviços fictícios. Executar testes de integração com MySQL e verificar no navegador os dois caminhos de edição, nas larguras de 1366, 820 e 390 px.

| ID | Cenário | Resultado verificável |
|---|---|---|
| CA-PRC-01 | Cadastrar o serviço do exemplo e reabrir | Um único serviço, dois valores distintos e a terceira sugestão vazia. O cadastro rápido permite a mesma configuração a quem tem acesso. |
| CA-PRC-02 | Selecionar o serviço manualmente ou por compatibilidade única | A linha recebe **Não acreditado** e R$ 150,00. Trocar para **Acreditado** sugere R$ 250,00 apenas nessa linha. |
| CA-PRC-03 | Montar o exemplo da seção 1 | Duas linhas do mesmo serviço, subtotais líquidos de R$ 480,00 e R$ 150,00 e total de R$ 630,00 na ficha e no PDF. |
| CA-PRC-04 | Negociar R$ 140,00 na solicitação e iniciar a proposta | Preservar R$ 140,00 como manual e R$ 150,00 como sugestão de referência. A solicitação original permanece íntegra. |
| CA-PRC-05 | Mudar a classificação da linha negociada para **Acreditado** | Conforme D1, oferecer manter R$ 140,00 ou usar R$ 250,00. Cancelar restaura a condição inicial. Cada escolha permanece após salvar e reabrir. |
| CA-PRC-06 | Escolher classificação sem preço cadastrado | Nenhum reaproveitamento automático de outra classe. Informar valor manual permite prosseguir. R$ 0,00 explícito é distinto de vazio. |
| CA-PRC-07 | Editar item importado sem classificação e com preço válido | O painel e o servidor bloqueiam o salvamento da linha até escolher a classificação. É possível corrigir outra linha. A emissão pela barra, pela folha e pelo servidor continua bloqueada sem reservar número. |
| CA-PRC-08 | Salvar quantidade ou desconto e depois editar outra linha | Previsão e negociação permanecem. Desconto acima do bruto, valor negativo ou com três casas decimais gera erro localizado. |
| CA-PRC-09 | Alterar padrão e preço no catálogo e reabrir o rascunho | Valores e classificações já salvos permanecem. Uma inclusão nova usa o catálogo atualizado. |
| CA-PRC-10 | Substituir o serviço e descartar a edição | O novo serviço usa seu próprio padrão durante a edição. O descarte restaura o serviço, a previsão e o preço anteriores. |
| CA-PRC-11 | Revisar uma proposta emitida mudando somente preço | A revisão anterior permanece intacta e a OS não muda. |
| CA-PRC-12 | Revisar somente a classificação de uma linha aceita | O sistema aponta impacto comercial e operacional. A mesma OS aguarda aplicação do novo aceite e liberação do plano alterado. |
| CA-PRC-13 | Tentar consultar preços sem permissão, forjar o preço de referência ou enviar item de outra empresa | Nenhuma exposição de dados restritos nem gravação indevida. O servidor valida a origem, sem impedir negociação legítima. |
| CA-PRC-14 | Dois usuários editam a mesma revisão, um altera apenas a classificação | Salvar ou emitir com a versão anterior exige atualização. Nenhuma escolha é sobrescrita silenciosamente. |
| CA-PRC-15 | Conferir proposta curta e de várias páginas com desconto | A4, paginação, classificação por item e totais coincidem em **Visualizar**, PDF baixado e PDF compartilhado. Nenhuma sugestão interna aparece no documento. |
| CA-PRC-16 | Testar migração com serviço sem padrão e valor antigo igual a zero | Relatório identifica a pendência, preserva o zero e uma segunda execução não duplica preços. |
| CA-PRC-17 | Selecionar **Não aplicável** em serviço que exige certificado | Conforme D2, a emissão exige uma classificação compatível com o documento previsto. |
| CA-PRC-18 | Registrar a execução de um item cotado como acreditado | A previsão comercial não confirma a classificação técnica nem dispensa a autorização vigente para aprovar o certificado. |

A verificação local e os cenários de navegador estão registrados na [entrega de 23/12](../../evidencias/Precos-por-classificacao/README.md). A ficha e o PDF compartilham a [página da proposta](../../../resources/views/pdf/proposal-page-v7.blade.php) e a [paginação](../../../resources/js/proposal-pagination.js). A versão v7 exibe o nome informado em “Analisado criticamente por”, mostra a revisão comercial na faixa, preserva a identificação de rascunhos e só exibe a inscrição estadual da emitente se registrada. As versões v3 a v6 permanecem disponíveis para o histórico. O aceite da apresentação comercial é independente da autorização de emissão oficial.

## 7. Sequência de entrega proposta

1. **Catálogo e transição de dados.** Validar D2 e D3, preparar a migração, ajustar cadastro completo, cadastro rápido e leitura por empresa.
2. **Solicitação e proposta.** Respeitar a decisão comercial em D1, integrar as sugestões, permitir a edição por item, preservar negociações e revisões e bloquear emissão incompleta em todos os caminhos.
3. **Documento e aceite.** Unificar o layout da proposta, comparar tela e PDF, testar revisão comercial, aplicação na OS e independência da confirmação técnica.
4. **Verificação.** Executar os cenários acima, conferir as permissões, anexar evidências de testes e capturas e atualizar a documentação vigente. A homologação funcional permanece pendente.

## 8. Decisões em aberto

A implementação local segue D1 e D3 e admite D2 para serviços sem documento ou com laudo configurado para **Não aplicável**. Se o serviço exigir documento sem previsão explícita de laudo para essa classe, a emissão exige **Acreditado** ou **Não acreditado**. D2 e D3 aguardam validação do produto. D1 está resolvida desde 23/12/2026.

| ID | Questão para validação | Recomendação |
|---|---|---|
| D1 · Resolvida | Quem decide o valor ao trocar a classificação? | O comercial autorizado. Preservar o valor e pedir uma escolha na própria linha antes de aplicar ou salvar. Permitir manter, usar a nova sugestão disponível ou informar outro preço. Nunca substituir a negociação em silêncio. |
| D2 | Quando permitir **Não aplicável**? | Reservar a serviços cuja natureza dispense a classificação de acreditação. Bloquear o uso como alternativa a **A confirmar** para serviços que exigem certificado. Validar com a SEND os casos de laudo. |
| D3 | Como aproveitar um preço único sem classificação padrão confiável? | Deixar pendente de mapeamento. Conservar valores anteriores para consulta restrita, sem assumir que valem igualmente para as demais classes. |

**Regras relacionadas** · RN-SRV-001 a 006, RN-PRO-001 a 009, RN-CER-006, CA-ATD-19 e matriz de impacto do Atendimento. Ver [BRD](../../produto/BRD_2.md), [PRD do MVP](../../produto/PRD_1.md) e [arquitetura, seção 7.2](../../engenharia/Arquitetura_Laravel_MVP.md#72-permissões-de-novos-módulos-e-funcionalidades).
