# SEND · Atendimento centralizado

**Configuração inicial · 26/12/2026.** Para empresas novas, [verificar os requisitos](../../operacao/primeiro-deploy.md#3-cadastro-da-empresa-e-primeiro-acesso) antes de abrir a solicitação ou a proposta direta. Revalidar ao salvar, antes de reservar a referência. Se uma pendência reaparecer, preservar fichas existentes, conversões, custódia e repetições válidas. Manter as empresas anteriores no fluxo já configurado. A confirmação explícita da série exige `numbering.manage`. Aplicam-se RN-NUM-001 a 008, RN-PRO-004/005 e RN-OS-002.

**Operação empresarial · 24/12/2026.** Provisionar a série contínua desde 1 na empresa nova. Permitir alteração com `numbering.manage` antes do primeiro uso. A empresa anterior sem configuração mantém a navegação anterior até a conciliação. Incluir OS diretas legadas conforme a permissão.

**D01–D10 · 24/12/2026.** [Execução e Certificados e laudos no Atendimento](SEND-PRD-Atendimento-Execucao-Certificados-v1.0.md) define as duas etapas independentes e a edição contextual do cadastro técnico. A aba Certificados passa a se chamar **Certificados e laudos**. A rota de retorno mantém `aba=certificados`.

**PRD funcional e técnico · v1.0 · 21/12/2026**  
**Destino** Equipe de desenvolvimento / Codex · **Entrega** DEV-ATD · **Situação** Conceito e organização visual aprovados. Empresas novas começam com Atendimentos ativo. A navegação anterior permanece nas empresas ainda sem conciliação. Homologação da SEND e ativação do piloto pendentes.

> Em empresas com a navegação centralizada ativa, o Atendimento é o ambiente de gerenciamento das informações comerciais e operacionais de um pedido. A proposta comercial e a ordem de serviço são documentos gerados a partir dessas informações, compartilham o mesmo número de atendimento e preservam o histórico das respectivas emissões e revisões.

[Índice](../../README.md) · [Módulos](../README.md) · [O que funciona por empresa](../../planejamento/estado-atual.md#o-que-muda-conforme-a-empresa) · [Pendências](../../planejamento/pendencias.md#decisões-prioritárias) · [Evidências](../../evidencias/DEV-ATD/README.md)

## 1. Escopo e situação em 23/12/2026

Os requisitos, cenários CA-ATD e critérios de conclusão deste PRD permanecem como referência, inclusive quando falta validação. As etapas DEV-ATD-00 a 05 têm evidências de implementação local. Para identificar o que ainda depende de aceite, consultar o [planejamento](../../planejamento/Planejamento_Desenvolvimento_MVP.md) e o [roteiro de homologação](#9-homologação-funcional).

| Etapa | Comportamento verificado no código | Ponto de atenção |
|---|---|---|
| 00 e 01 | A [conciliação](../../../app/Actions/ServiceCases/TransitionCases.php) usa vínculos explícitos. O [registro](../../../app/Services/ServiceCases/CaseRegistry.php) preserva a identificação legada ou atribui o número de atendimento. | Nas novas empresas, a série contínua começa em 1 e pode ser ajustada antes do primeiro uso. Nas anteriores, conferir reservas e colisões em PV-09. |
| 02 e 03 | A [fila](../../../app/Filament/Resources/ServiceCaseResource.php) e o [fluxo](../../../app/Services/ServiceCases/CaseFlow.php) respeitam o acesso por documento. A ficha abre em Fluxo. O status vem do documento visível, sem status global novo. | O encaminhamento encerra a edição da solicitação. O comercial completa o rascunho da proposta. A ação sugerida pela barra depende da etapa e do perfil. |
| 04 | A [revisão da proposta](../../../app/Models/ProposalRevision.php) exige itens completos e classificação compatível para emitir. A [OS](../../../app/Actions/WorkOrders/GenerateOrderPdf.php) tem arquivo próprio para liberações com Atendimento habilitado. | O PDF da OS é gerado após a liberação. Falha nessa geração deixa o arquivo pendente. A consulta, a impressão da via operacional e a execução autorizada permanecem disponíveis. O modelo da OS ainda requer homologação. |
| 05 | A ficha concentra a custódia, dá acesso à execução e aos certificados. [As permissões](../../../app/Services/ServiceCases/CaseAccess.php) determinam os documentos disponíveis. | A central global de certificados permanece. A consulta global de equipamentos sob custódia ainda requer decisão. |

**O que muda.** Uma entrada no menu, uma lista, uma ficha por pedido e um número principal. A equipe edita o pedido no Atendimento. A partir dele, consulta documentos, prepara revisões, registra respostas do cliente, libera a OS e acompanha o trabalho. O usuário deixa de converter e reconciliar cadastros em telas diferentes.

**O que permanece.** As regras de aprovação, liberação, custódia, execução, controle de acesso, certificação, auditoria e compartilhamento continuam em vigor. Manter as entidades de proposta e OS e seus históricos. Os formulários existentes podem virar componentes da ficha. Remover um item da navegação não autoriza excluir tabelas, ações ou registros.

**Limites.** Não reconstruir o sistema, alterar os cálculos, trocar a stack, publicar em produção, fazer push, criar permissões amplas, redesenhar certificados ou implantar outro processo de aprovação. O recibo continua opcional. Não criar um fluxo obrigatório para emitir recibos, etiquetas ou novos documentos.

### 1.1 Decisões e critérios de projeto

| Natureza | Definição |
|---|---|
| Aprovado | Atendimento permanente, numeração compartilhada, áreas conforme acesso, seis blocos, edição central, documentos históricos preservados e alerta de impacto por documento. |
| Regra já existente | Em todas as empresas, o primeiro aceite válido cria a OS em **Aguardando abertura**. A liberação operacional é uma ação posterior. |
| Critérios implementados localmente | Atribuir o número no primeiro salvamento válido, preservar identificadores históricos e apresentar mudanças pendentes mesmo quando ainda não houver autorização para preparar a revisão da OS. |
| Implementação local | A entidade [ServiceCase](../../../app/Models/ServiceCase.php) reúne os vínculos de origem. O contador do atendimento é independente das séries de certificado e laudo. |

A unidade de trabalho é **um pedido**. Um cliente pode ter vários atendimentos simultâneos. O cadastro mestre de cliente, os ativos e o catálogo de serviços continuam independentes. Alterações de cadastro não reescrevem atendimentos anteriores.

### 1.2 Como conciliar com a documentação anterior

| Referência atual | Ajuste específico |
|---|---|
| `AGENTS.md`, mapa de telas e UX 2.1/2.2 | A ficha dedicada substitui os três destinos de navegação e de edição. Preservar campos, acessos, fluxos rápidos e exibição progressiva. Esta entrega inclui mudanças de backend. |
| DEV-029A · Solicitação | A entrada da demanda passa a abrir o atendimento. A solicitação original convertida ou vinculada mantém sua proteção histórica. |
| RF-05/06, DEV-029 a DEV-031 | Incorporar os formulários e ações comerciais e operacionais. Preservar as validações e a separação entre decisão comercial e liberação. |
| RN-NUM-001 a 008 | Alterar a origem do número de proposta e OS no novo fluxo. O número nasce no atendimento. Os vínculos documentais são formalizados na emissão e na liberação, respectivamente. Certificados e laudos seguem suas séries próprias. |
| RN-PRO-005 a 009, RN-OS-001 a 013, RN-EXE-005 | Preservar revisões, autorizações, execução referenciada, custódia e encerramento com suas condições. |
| DEV-INT-02 | Mover o acesso a envio, link e histórico para a proposta em Documentos. Preservar revisão exata, destinatários, validade, revogação e envio manual. |

Registrar essas substituições nos documentos do projeto durante a implementação. Em conflito adicional, descrever a regra afetada e o impacto. Não presumir aprovação de exceções às regras técnicas ou de qualidade.

## 2. Experiência esperada

A criação operacional de equipamento exige a ficha salva e já registra o vínculo, sem iniciar custódia ou execução. A aba Equipamentos permite editar o cadastro permanente e remover o equipamento da ficha quando não houver impedimentos. Preservar as movimentações e registrar a remoção no histórico. Ver [Serviços e equipamentos](SEND-PRD-Servicos-e-Equipamentos-v1.0.md#2-decisões-aprovadas) e RN-ATV-008.

### ATD-01 · Lista de atendimentos

Substituir **Solicitações**, **Propostas** e **Ordens de serviço** por **Atendimentos**. Tornar a entrada acessível ao comercial e ao operacional conforme suas atribuições. Concentrar as movimentações físicas na ficha. Preservar os acessos especializados de execução e a central global de certificados. A navegação de volta deve recuperar o atendimento, a aba e os filtros de origem.

- A lista é a tela inicial. Botão **Novo atendimento** para quem pode iniciar um pedido. Um atendimento aparece uma vez, mesmo com vários equipamentos ou revisões.
- Mostrar número, cliente, quantidade de equipamentos identificados ou quantidade solicitada claramente rotulada, situação, pendência principal, responsável e última atualização. Ação principal **Abrir**. Sem preços na lista geral.
- Em **Etapa**, usar o mesmo texto e a mesma cor da ficha para o documento mais avançado que o perfil pode ver. Manter o número separado. Em **Pendência**, distinguir as esperas com relógio e as tarefas com prancheta e texto em âmbar. Indicar a quantidade de filtros somente quando houver filtros ativos.
- Buscar por número do atendimento, número histórico de proposta ou OS, cliente, TAG e série do equipamento conforme acesso. Aceitar filtros combináveis por período, responsável, situação comercial, situação operacional e pendências permitidas.
- Conservar consultas de trabalho como **Aguardando proposta**, **Aguardando aprovação**, **A liberar**, **Em execução** e **Com revisão pendente**. O laboratório chega diretamente ao trabalho autorizado. Não revelar a existência de propostas restritas por contagens ou filtros.
- Paginar no servidor, evitar duplicidade nas junções e preservar busca, filtros, ordenação e página ao retornar do detalhe. Mapear atalhos antigos, ações do painel e favoritos para o contexto correspondente.

### ATD-02 · Abertura e edição da ficha

1. Na abertura por solicitação, **Novo atendimento** mostra o seletor de cliente e o atalho autorizado para cadastro rápido. Selecionar ou cadastrar o cliente revela **Solicitante** e **Unidade ou instalação** em **Dados do cliente**. O segundo bloco, **Informações do atendimento**, mostra **Modalidade de atendimento** e observações internas do atendimento do pedido. Escolher **Externo** para as instalações do cliente ou **Laboratório** para as instalações permanentes. Laboratório vem selecionado e é possível limpar a escolha. A modalidade exclusiva do serviço continua prevalecendo sobre a escolha geral. Para abrir o atendimento, exigir um solicitante ativo do cliente. Selecionar automaticamente o único contato ativo. Com vários, pedir a escolha. O painel **Cadastrar novo cliente** registra somente o cliente e seus próprios dados. Para incluir o solicitante, usar **Cadastrar novo contato** abaixo do seletor. Ao salvar a pessoa, selecioná-la no atendimento. Ao confirmar a troca de cliente, aplicar a regra ao novo cadastro (RN-CLI-001).
2. Permitir texto livre, itens, anexos privados e cadastro rápido de equipamento conforme a etapa. Preservar os mínimos de salvamento atuais. Uma cotação por tipo ou quantidade não exige TAG, preço, identificação física ou aprovação antecipada.
3. **Salvar e ir para Equipamentos e serviços** cria um único atendimento numerado com a solicitação em rascunho e abre a aba **Equipamentos e serviços** da ficha. A lista começa vazia. Usar **Adicionar serviço** para registrar o pedido por texto ou serviço. **Encaminhar ao comercial** exige cliente ativo, solicitante ativo desse cliente e pelo menos um item salvo. A confirmação conclui a solicitação e preserva seus dados, itens e anexos para consulta. Os ajustes seguintes são feitos na proposta. Manter a preparação da proposta na ficha conforme a etapa e as permissões.
4. **Atendimento → Resumo** abre em consulta. O cabeçalho identifica número e cliente. A barra reúne a etapa e a próxima ação autorizada, sem repetir o selo nessa página. **Informações do atendimento** mostra solicitante, local e modalidade disponíveis, data e autor da abertura. O menu de três pontos mantém o cancelamento autorizado. **Editar** abre um painel à direita para ajustar solicitante, unidade ou instalação e modalidade. No rascunho da solicitação, o bloco **Observações internas do atendimento** tem atalho próprio mesmo sem texto. Ele abre o mesmo painel com foco nas observações. Depois do encaminhamento, as observações registradas ficam em consulta. Com proposta, o painel preserva a confirmação de revisão quando aplicável. No cartão **Serviços**, **Editar serviços** leva à lista, onde **Ações → Editar** abre o item. O atalho indica **Gerenciar serviços** quando a lista editável está vazia e **Ver serviços** quando há apenas consulta. O cliente é fixo. Exigir solicitante ativo ao salvar, inclusive em pedidos antigos sem contato (RN-CLI-001). **Salvar** retorna à consulta na mesma aba. **Cancelar**, fechar e Escape respeitam a confirmação de descarte quando há alterações pendentes. Os demais blocos seguem as permissões do respectivo documento.
5. Preservar a proposta direta e as OS diretas anteriores. Criar ou recuperar a identidade do atendimento sem obrigar o preenchimento artificial de uma solicitação. Toda nova OS exige aprovação comercial.

### ATD-03 · Referência de tela aprovada

**Atendimento → Cliente** exige acesso ao atendimento e a permissão `customers.manage` em **Cadastros**. A seção **Dados cadastrais** reúne identificação, situação, telefones, e-mail, endereço principal e observações. As tabelas de contatos e unidades adicionais mostram a contagem no título e um registro por linha. Destacar o solicitante e o local da ficha. No celular, empilhar os campos de cada linha.

**Ver** abre um modal de consulta do registro, com os canais de contato e demais dados preenchidos. **Adicionar** e **Editar** usam os formulários de Clientes em painéis laterais. Ao salvar, atualizar os dados na mesma aba. A alteração vale para o cadastro compartilhado. Preservar o cliente, o solicitante e o local selecionados no pedido e os documentos já emitidos.

**Cabeçalho da ficha · 23/12/2026.** Fora do **Resumo**, mostrar ao lado do número um único selo do documento mais avançado que o perfil pode consultar. Usar texto e cor do status, como **Proposta em rascunho** em âmbar. Permitir a quebra do selo para a linha seguinte em telas estreitas. Abaixo, identificar o **Cliente** pelo nome. Em **Proposta → Informações**, iniciar o formulário por **Dados da proposta**. Reservar solicitante, local e modalidade para **Atendimento**, acessível pela lateral. Em **Atendimento → Resumo**, mostrar **Aberto em** com data e hora da empresa e **Aberto por** com o responsável pela abertura.

**Ajuste visual de 22/12/2026.** Na consulta, a lateral do Filament substitui o menu da empresa por **Voltar aos atendimentos**, a identificação do atendimento e as áreas autorizadas. A área atual fica destacada. Nos editores de solicitação, proposta e OS vinculados, manter a navegação lateral e as ações de salvar e cancelar no formulário. A lista recupera o menu da empresa, a pesquisa, os filtros, a ordenação e a página de origem.

**Proposta na lateral · 23/12/2026.** Antes da criação, mostrar **Proposta ainda não criada** e indicar o próximo passo, inclusive em links diretos para as páginas internas. Durante **Aguardando proposta**, manter a solicitação e os itens em consulta nas respectivas abas. **Iniciar proposta** cria e vincula o rascunho na mesma transação e abre **Proposta → Informações** na ficha. Com proposta, o menu lateral apresenta **Informações** para quem pode editar e **Visualizar** para quem pode consultar. Após a emissão, incluir **Enviar ao cliente** para quem pode compartilhar ou consultar envios e **Resposta do cliente** para quem pode consultar a proposta. A página de informações mantém a identificação do cliente no cabeçalho e exibe até três linhas em **Serviços da proposta**. O rodapé totaliza todos os itens e suas quantidades. Mostrar subtotal e desconto somente quando houver desconto. **Editar serviços** abre a lista completa. Para ajustar solicitante, local ou modalidade, abrir **Atendimento → Resumo** e usar **Editar** em **Informações do atendimento**. Nesse percurso, salvar retorna à proposta. Abre por padrão no rascunho e na preparação de uma revisão. Os itens importados podem ter serviço, modalidade, equipamento ou preço a completar. Permitir a correção por linha e preservar as demais pendências importadas ao salvar outro bloco. Bloquear a prévia em PDF e a emissão enquanto houver pendências. A emissão exige uma ação própria. As alterações em propostas emitidas seguem a confirmação de impacto e preservam o original.

**Informações da proposta · 27/12/2026 · RN-PRO-001/003/004/005.** Reunir data da proposta, validade e responsável pela análise em **Dados da proposta**, com prazo e pagamento logo abaixo. Preservar o atalho para esses campos. A barra inferior do rascunho reúne **Salvar rascunho**, **Conferir proposta** e atalhos para pendências nos campos e itens. Conferir abre **Visualizar**, onde a emissão exige ação e confirmação próprias. Separar os cartões recolhíveis de condições técnicas, gerais, responsabilidades, condições comerciais adicionais e observações. Em adicionais, reunir ordem de compra, transporte/frete, instruções de faturamento e outras condições comerciais. Os campos opcionais indicam preenchimento. Textos obrigatórios sem conteúdo começam abertos. Distinguir o texto igual ao padrão atual do personalizado. Manter o cálculo da validade na folha a partir das datas salvas.

**Modalidade · 27/12/2026 · RN-PRO-005, RN-OS-005 e RN-EXE-005.** Na ficha, na orientação de recebimento e na execução, identificar a modalidade externa como **Externo**. A modalidade **Laboratório** conserva o nome. Usar os mesmos rótulos na prévia, na proposta emitida e no PDF de novas liberações da OS. Preservar o local previsto, a modalidade registrada, a escolha por item e as regras de custódia.

**Observações · 27/12/2026 · RN-PRO-001/005, CA-ATD-03/17.** Em **Proposta → Informações**, mostrar **Observações internas do atendimento** para consulta, se preenchidas e autorizadas, junto a **Observações da proposta**. Indicar que só o segundo texto aparece no PDF. A conversão deixa o segundo campo vazio. Uma cópia idêntica da nota interna em rascunho antigo também fica fora da folha. Para os itens da solicitação, informar que a observação da linha pode ser vista pelo cliente nas instruções técnicas.

**Condições e validade · 23/12/2026 · RN-PRO-004 e RN-PRO-005.** Na proposta direta e na iniciada por solicitação, copiar os textos de **Configurações → Padrões da proposta** para os dois cartões de texto de **Proposta → Informações**. Usar os mesmos rótulos da folha, **Condições técnicas para realização dos serviços** e **Condições gerais**. Editar ou limpar um texto afeta apenas a proposta. Preservar as condições comerciais independentes e o uso das condições técnicas no planejamento da OS. Em cada campo, oferecer apenas **Restaurar padrão** e pedir confirmação antes de substituir todo o conteúdo daquele campo. O atalho para a página de configuração abre em nova aba para quem pode configurar a empresa. Exigir os dois textos e **Válida até** para gerar a proposta. Permitir salvar e visualizar o rascunho incompleto e indicar as pendências em Informações antes da emissão.

**Visualizar** abre por padrão após a emissão e para consulta sem edição. Exibe os dados salvos na folha FM-COM-001, centralizada e ajustada à largura disponível. O submenu permanece na lateral durante a navegação entre as duas páginas. Na faixa da proposta, **Rev.** mostra a revisão comercial da folha em consulta, com pelo menos dois dígitos, sem repetição junto ao título. **Folha** indica o número da página e o total após a paginação. Ao abrir a visualização com alterações, oferecer **Salvar e visualizar**, **Descartar alterações** e **Continuar editando**. Manter a edição em caso de falha. Com rascunho apto, **Gerar proposta** leva à folha **Visualizar**. Na folha, solicita confirmação e usa a emissão atual. A [folha compartilhada da proposta](../../../resources/views/pdf/proposal-page-v7.blade.php) na versão v8 apresenta o nome salvo em **Analisado criticamente por**, identifica rascunhos e só inclui a inscrição estadual quando preenchida. Na prévia e no PDF, preencher com linhas vazias apenas o espaço que sobra depois de acomodar os itens, o total e os demais blocos. Reduzir os espaços reservados antes de passar para outra folha. Preservar textos, valores e espaço para a assinatura. As versões v3 a v7 permanecem disponíveis para o histórico. Preservar arquivos e revisões anteriores (RN-PRO-001/003/004/005). Ver [campos e evidências](../../evidencias/DEV-ATD/README.md#folha-da-proposta-no-atendimento).

**Ordem de serviço na lateral · 23/12/2026.** Com a OS criada, manter cabeçalho, cliente, barra de avanço e menu da ficha nas duas páginas da área. Na fila de abertura, mostrar **Visualizar** em consulta. **Abrir OS** exige confirmação e leva a **Informações**. Durante o planejamento, abrir **Informações** quando faltar coordenador, escopo, itens ou conciliação comercial no rascunho. Abrir **Visualizar** quando o rascunho estiver pronto ou a OS já tiver sido liberada, concluída ou cancelada. A navegação explícita prevalece sobre a página padrão.

**Informações** reúne **Planejamento operacional**, **Equipamentos e serviços** e **Observações**. Mostrar o local previsto por item no resumo de até três linhas e na lista completa acessível por **Ver itens**. Não oferecer edição geral de modalidade, local ou unidade na OS. Manter os padrões herdados e as escolhas individuais ao salvar. O local planejado de cada serviço é independente do cadastro permanente do equipamento e do local efetivo da execução (RN-LOC-001/002). Consultar o solicitante em **Atendimento → Resumo**. Na OS de proposta, omitir também o escopo e as responsabilidades das partes. Salvar o planejamento preserva o contato, o escopo e as responsabilidades da revisão aceita e aplicada. Preservar o escopo das OS diretas legadas. Rascunho sem aceite não pode ser liberado. Editar apenas o rascunho inicial conforme a permissão. Salvar ou cancelar retorna à folha. Ao sair com mudanças, manter uma única confirmação de descarte. Após a liberação, consultar o plano vigente e usar **Revisar planejamento** para mudanças autorizadas. Manter o acompanhamento interno separado dos dados impressos.

**Visualizar.** Apresentar a folha FM-COM-002, rev. 07, sem valores comerciais. **Análise crítica por** vem da revisão aprovada da proposta aplicada ao planejamento. Na liberação, registrar o nome na revisão da OS para a consulta, a impressão e o PDF. Manter em branco quando não houver nome registrado na revisão liberada. Antes da criação, mostrar **Ordem de serviço ainda não criada** e explicar o papel do aceite. Exibir a folha a partir do primeiro aceite válido. Consultar a aba não inicia o planejamento, reserva numeração ou autoriza o serviço. Quando a equipe confirmar **Abrir OS** e o plano estiver apto, **Liberar OS** leva à folha e, nela, abre a confirmação atual de liberação para execução. Após liberar, consultar a revisão vigente na folha e manter as demais revisões em Documentos (RN-OS-002/005/007). Ver [navegação e evidências](../../evidencias/DEV-ATD/README.md#ordem-de-serviço-na-ficha).

Manter o cabeçalho persistente no desktop e o número visível na ficha no celular. Em telas estreitas, abrir a lateral pelo botão de menu. Os avisos aparecem no início do conteúdo. Manter os blocos recolhíveis e as operações específicas de cada área junto aos dados correspondentes.

| Região | Conteúdo do exemplo 14757 |
|---|---|
| Navegação | SEND › Atendimentos › #14757 |
| Cabeçalho | Atendimento #14757 com o selo **OS liberada** e o cliente na linha seguinte. A barra indica **Aguardando execução**. |
| Edição na consulta | **Editar** no cabeçalho de cada bloco autorizado ou junto às ações da folha |
| Áreas na lateral | **Fluxo** · Atendimento · Cliente · Equipamentos e serviços (Serviços e Equipamentos) · Proposta · Ordem de serviço · Execução · Certificados · Documentos · Histórico |
| Corpo inicial | Etapa atual, indicadores e marcos do fluxo conforme o perfil. |
| Ações em edição | Cancelar · Salvar alterações |

O exemplo descreve a simulação aprovada. Os estados exibidos em produção são calculados pelos registros reais. Não usar nomes, contatos ou identificadores fiscais reais em testes, sementes ou capturas de homologação.

**Ações contextuais.** Na ficha e na edição da solicitação vinculada, omitir **Data desejada pelo cliente** e preservar o valor já registrado. Exibir a justificativa de cancelamento quando informada. A barra oferece **Encaminhar ao comercial** no rascunho e **Iniciar proposta** na solicitação encaminhada conforme permissão. Oferecer **Cancelar solicitação** no menu de contexto apenas em rascunho, com confirmação e justificativa obrigatória. A área **Proposta** substitui o atalho **Ver proposta**. Os documentos emitidos continuam acessíveis em **Documentos**. A área **Ordem de serviço** substitui o atalho **Ver OS**. A consulta de visitas e pendências continua acessível em **Execução**. Ao visualizar um documento, indicar de forma explícita a revisão e o estado. Na edição, evitar emitir ou liberar com dados locais ainda não salvos.

| Aba | Responsabilidade |
|---|---|
| Fluxo | Mostrar a etapa atual em destaque, consultar marcos e pendências e abrir as áreas autorizadas. O acesso a Histórico fica no menu lateral. |
| Atendimento | Editar a solicitação em rascunho. Com proposta, editar solicitante, unidade ou instalação e modalidade padrão do rascunho comercial. A edição das condições comerciais abre a Proposta. |
| Cliente | Consultar e editar o cadastro vinculado, inclusive contatos e instalações, com a permissão de cadastro. |
| Equipamentos e serviços → Serviços | Consultar e editar serviços, quantidades, modalidade, instruções e valores conforme permissão. Consultar ou vincular equipamentos diretamente na linha do serviço. |
| Proposta | Orientar até a criação. A partir do rascunho, mostrar a folha com os dados salvos. Permitir editar o rascunho, preparar alterações para revisão ou gerar a proposta conforme o estado e a permissão. |
| Ordem de serviço | Orientar até a criação. Depois, mostrar a fila de abertura, o planejamento ou a versão liberada conforme acesso. Oferecer edição do planejamento no rascunho inicial e liberação com confirmação. Preservar a folha liberada. |
| Equipamentos e serviços → Equipamentos | Listar e identificar equipamentos, consultar e vincular serviços por ativo, registrar movimentações físicas e acessar os recibos de entrega. |
| Execução | Mostrar somente plano liberado como referência para trabalhar. Exibir itens, responsáveis, visitas, pendências e acesso às telas técnicas e certificados autorizados, com retorno ao mesmo contexto. |
| Certificados | Listar serviços executados com obrigação documental ou documento existente na OS visível. Iniciar o rascunho elegível ou abrir o documento na etapa autorizada. Manter acesso ao PDF vigente durante uma revisão. |
| Documentos | Agrupar proposta, OS e demais documentos existentes por tipo e revisão. Consultar, comparar, emitir, compartilhar, registrar decisão ou liberar, segundo estado e permissão. A edição volta ao bloco correspondente de Atendimento. |
| Histórico | Linha do tempo com evento, autor, data local, revisão, justificativa e referência aplicável. Filtrar detalhes de acordo com cada permissão. |

#### Fluxo do atendimento

Na aba **Fluxo**, apresentar primeiro a etapa atual e a ação principal. Abaixo, exibir **Progresso do atendimento** e **Pendências** quando houver informações disponíveis para o perfil. Cada atalho abre a área correspondente. O resumo mostra até três etapas consecutivas, sempre incluindo a atual. Se houver mais etapas, **Ver todas as etapas** mostra a sequência completa permitida e **Recolher etapas** volta ao resumo. Expandir e recolher afetam apenas a apresentação.

Após o primeiro salvamento, a barra sob o resumo da ficha mostra a etapa atual de **Fluxo** e uma ação principal conforme o perfil ativo. Uma orientação breve contextualiza a etapa e explica o efeito do botão autorizado. Em **Fluxo**, o próprio cartão da etapa reúne essas informações. Nas páginas de edição vinculadas, a etapa continua junto ao título e as ações do formulário permanecem locais.

Abrir uma área ou uma confirmação preserva os dados. O clique em **Iniciar proposta** cria a revisão 00 com os dados disponíveis, preservando a solicitação concluída. Emissão, resposta, liberação e conclusão da OS permanecem operações distintas. O perfil sem autorização vê apenas a etapa permitida. Uma ação impedida exibe a orientação junto ao botão. Ver [ações da barra](../../produto/Catalogo_de_Status.md#barra-de-avanço-do-atendimento).

**Fluxo** abre por padrão ao selecionar uma ficha na lista. Uma aba ausente, inválida ou indisponível também leva a **Fluxo**. Links para abas autorizadas e retornos de edição mantêm o destino escolhido. No primeiro salvamento aparece **Atendimento iniciado**. O encaminhamento gera o marco **Solicitação concluída**. Para quem acompanha o comercial, **Aguardando proposta** é a etapa atual até o clique em **Iniciar proposta** criar o primeiro rascunho. A entrada direta autorizada conserva a origem real. As setas orientam a leitura e os cartões futuros representam possibilidades, sem liberar operações.

- Registrar visualmente cada emissão e a decisão da revisão correspondente. Recusa e vencimento permitem avaliar nova proposta. Uma revisão em preparação pode coexistir com a versão emitida que aguarda decisão. Quando já existe OS visível, acompanhar a etapa operacional e indicar as revisões pendentes em paralelo.
- Separar geração, liberação e execução da OS. Usar o plano liberado e o progresso reconhecido para as quantidades. Identificar o saldo com destinação própria, inclusive dispensa. Uma OS cancelada permite registrar as devoluções pendentes.
- Exibir o recebimento quando houver planejamento em laboratório ou movimentação física autorizada. Contar ativos distintos e consultar o último evento de cada um para as devoluções. Um novo recebimento do mesmo equipamento reabre a pendência.
- Acompanhar os documentos exigidos pelos serviços executados conforme acesso. Uma revisão em preparação preserva a publicação vigente. O encerramento da OS depende das verificações próprias.

[Critérios dos indicadores](../../produto/Catalogo_de_Status.md#etapa-atual-e-indicadores-do-fluxo) · [Verificação local](../../evidencias/DEV-ATD/README.md#fluxo-do-atendimento)

### ATD-04 · Dados do atendimento, equipamentos e serviços

Preservar a exibição progressiva de **Novo atendimento**. Abrir **Documentos** com **Anexos da solicitação** sempre que a solicitação vinculada estiver acessível. Mostrar os arquivos privados do pedido com download autorizado ou indicar que a lista está vazia. No rascunho editável, **Anexar arquivo** abre o painel lateral. Atualizar a ficha após anexar, encaminhar ou cancelar. Remover os atalhos para a consulta antiga em Atendimento e Documentos, preservando a página dos fluxos legados.

**Fluxo** continua como entrada da ficha. **Atendimento** abre **Resumo** (`?aba=atendimento`) e revela a segunda opção **Cliente** (`?aba=cliente`) conforme permissão. O resumo mostra a tabela completa de **Serviços** na ordem salva. Cada linha permite consultar os detalhes, a modalidade, a quantidade e os vínculos disponíveis. O rodapé soma as quantidades. Valores por linha e totais financeiros seguem o acesso comercial. Inclusão, edição, exclusão, alteração de vínculos e reordenação ficam na aba **Serviços**, acessível pelo atalho do cartão. Com a proposta, apresenta situação, validade e total. Durante revisões, separa o valor em elaboração do último aceite. Com a OS, apresenta responsável, entrega prevista, execução, certificados publicados e equipamentos a devolver, conforme a etapa e o acesso. Observações internas do atendimento aparecem quando preenchidas.

Os blocos abaixo se distribuem entre Resumo (1), Equipamentos e serviços (2), Proposta (3, 5 e 6) e Ordem de serviço (4). A OS concentra **Acompanhamento interno** e **Revisar planejamento**.

**Edição por aba · 23/12/2026.** Em **Proposta → Informações**, mostrar os dados do atendimento, os equipamentos, os serviços e os totais em formato de consulta. **Editar** abre o formulário correspondente com a opção de salvar e voltar à proposta. Antes da saída com dados pendentes, permitir salvar e continuar, descartar ou continuar editando. Em caso de erro, manter os valores. Ao voltar, exibir os dados salvos e os totais atualizados. O acesso direto à aba de equipamentos mantém a gravação individual.

Entre o encaminhamento e o início da proposta, a solicitação concluída fica em consulta. Após iniciar a proposta, os três editores alteram o mesmo rascunho comercial. Para propostas já emitidas, a confirmação do impacto comercial com justificativa cria a revisão em rascunho na mesma gravação. Preservar o planejamento autorizado no bloco operacional.

| Bloco | Campos e comportamento |
|---|---|
| 1. Dados do atendimento | Abertura, situação, solicitante, local, modalidade e observações internas do atendimento. Consultar o cadastro na aba **Cliente**. Preservar o cliente do pedido após a criação. A abertura de um cadastro mestre usa a permissão própria. |
| 2. Equipamentos e serviços | A aba **Equipamentos e serviços** abre diretamente na tabela. Na solicitação, **Adicionar serviço** e **Editar** mostram a modalidade herdada ou manual, os atalhos autorizados **Cadastrar equipamento do cliente**, **Cadastrar tipo de equipamento** e **Cadastrar novo serviço** abaixo dos respectivos seletores e os pontos de calibração sem cartão recolhível. Em campo, **Local solicitado para o serviço** permite escolher ou cadastrar uma unidade do cliente. Sem escolha individual, o item acompanha a unidade da ficha ou fica a definir. A troca para laboratório ou modalidade indefinida limpa a escolha. A regra se aplica a equipamentos identificados e preserva a localização permanente. O próprio cadastro de equipamento permite criar o tipo e retorná-lo selecionado, preservando os dados do painel. Em proposta e OS, serviços com lista restrita de tipos mantêm apenas as opções compatíveis. Uma linha por item reúne identificação, equipamento, tipo e serviço em um resumo de leitura, usando a descrição do pedido quando faltar o serviço. A ação **Ver detalhes** abre um modal de consulta com identificação, serviço, modalidade, local previsto e instruções registradas. A OS oferece a mesma ação no resumo de Informações, com os dados da revisão exibida. **Ações → Editar** abre o painel lateral com os campos aplicáveis, incluindo modalidade, classificação e instruções. Na proposta da ficha, posicionar **Equipamento** imediatamente antes de **Tipo de equipamento** ou **Equipamento do cliente**, conforme a escolha. Exibir **Instruções técnicas** e **Observações comerciais** sem cartão recolhível, um campo por linha na largura do painel. Valores e totais apenas para autorizados. |
| 3. Condições comerciais | Valores, descontos, total calculado no servidor, validade, pagamento, frete, prazo, observações comerciais e responsabilidades das partes. Reaproveitar seleção automática do modelo comercial ou técnico-comercial. |
| 4. Informações operacionais | Responsável, planejamento, local, previsão e notas internas. Distinguir **Instruções impressas na proposta e na OS** de **Observação interna do laboratório**. Indicar onde cada campo aparece. |
| 5. Análise crítica | Exibir o nome salvo em **Proposta → Informações → Dados da proposta** ou “Não informado”. O campo **Analisado criticamente por** recebe o nome de quem iniciou a proposta e aceita texto livre, inclusive em branco. É uma identificação no documento, sem procedimento de aprovação. |
| 6. Aprovação do cliente | Indicar número, revisão, situação e evidência autorizada. Registrar resposta sobre a versão emitida exata. Exibir o valor aprovado somente para quem pode consultá-lo, separado do valor em elaboração. |

**Inclusão progressiva · 26/12/2026.** Na solicitação e na proposta, abrir o painel em **Serviço** com todo o catálogo ativo. **Equipamento (opcional)** inicia em **Identificar depois**. **Por tipo** e **Equipamento do cliente** mostram seus seletores. Filtrar somente com o tipo ou ativo preenchido. Preservar a seleção compatível. Se o filtro resultar em um único serviço, selecioná-lo na ausência de escolha válida e mostrar o aviso em âmbar. Voltar a **Identificar depois** retira o filtro e mantém o serviço. Preservar a confirmação antes de substituir dados do equipamento.

A solicitação aceita apenas o relato, inclusive quando não há serviço compatível. **Identificar depois** e **Por tipo** não pedem TAG. Ao selecionar **Equipamento do cliente**, consultar a TAG no próprio seletor. A edição da TAG pertence ao cadastro do equipamento. Preservar a identificação histórica gravada na solicitação e nos documentos. As novas propostas não recebem a antiga TAG manual do item nas instruções. O serviço específico com identificação obrigatória e tipo único sugere esse tipo. Um pedido importado incompleto requer complementação comercial antes da emissão. Manter o cadastro de equipamentos acessível no Atendimento.

**Classificação prevista · 23/12/2026.** A solicitação apresenta a previsão em consulta. O comercial deve definir a classificação ao salvar cada item novo ou editado no rascunho da proposta. Itens importados podem ser completados individualmente. Cabe ao comercial decidir se o preço negociado será mantido, substituído pela sugestão disponível ou informado manualmente. **A confirmar** bloqueia a emissão. Uma revisão só de preço preserva o plano. Alterar a classificação afeta também a OS após novo aceite. O plano vinculado conserva a previsão aceita. A classificação efetiva pertence à execução e continua sujeita às exigências de aprovação técnica (RN-SRV-005 e RN-CER-006). Ver [D1 a D3 e CA-PRC](../comercial/SEND-PRD-Precos-por-Classificacao-v1.0.md).

**Ações por linha · 24/12/2026.** Em Serviços, usar **Ações** para editar, gerir equipamentos ou excluir o item conforme as permissões. Quantidade, preço e total são de leitura na tabela. O painel **Ações → Editar** concentra a edição do serviço e mantém os valores digitados em caso de falha. Em Equipamentos, o mesmo menu concentra o vínculo de serviço, o recebimento, a consulta de especificações e as movimentações autorizadas. [Mapa de telas](../../ux/Mapa_Telas_Navegacao_MVP.md#itens-e-planejamento)

**Gravação por item · 24/12/2026.** Quantidade e valor negociado ou unitário podem ser ajustados no painel conforme a etapa, o equipamento e a permissão. Na solicitação em rascunho, permitir incluir, alterar e retirar itens a quem possui `customer_requests.view` e `customer_requests.manage`. Exigir ao menos um item para encaminhar e quantidade 1 por equipamento identificado. Habilitar o valor negociado após selecionar o serviço e verificar `proposals.manage`. Salvar preserva a etapa e registra as mudanças. O cliente, a propriedade dos equipamentos, o número e os vínculos de origem permanecem protegidos. Em caso de cliente incorreto, usar o cancelamento permitido e abrir outro atendimento. **Salvar item** grava somente o item aberto e atualiza a tabela e os totais. A ação **Salvar e voltar à proposta** também retorna à proposta de origem. Preservar os demais itens, inclusive importações ainda incompletas. Adicionar pelo painel e excluir com confirmação quando disponíveis. Após emissão, manter as alterações comerciais em elaboração até a formalização da revisão. Conservar o fluxo de criação e os formulários das empresas fora do Atendimento centralizado.

**Comportamento visual.** Mostrar dados e erros existentes na retomada. Não impor um assistente sequencial. Recolher blocos preserva valores e validações. Ao falhar, abrir o bloco, manter os dados e focar o primeiro erro. Em telas estreitas, limitar a rolagem horizontal à tabela e manter as ações da linha visíveis. Não esconder ações essenciais nem exigir rolagem horizontal da página.

Usar os componentes e a paleta do SEND. Na edição, uma única proteção contra saída com alterações, incluindo troca de aba, links, troca de empresa e retorno à lista. **Continuar editando** e Escape preservam os dados. Indicar processamento e bloquear clique duplo. Um aviso de revisão pendente permanece visível após recarregar a ficha.

## 3. Identidade e numeração compartilhada

### ATD-05 · Um número por pedido

| Evento | Resultado esperado para um pedido novo |
|---|---|
| Abrir formulário, abandonar antes de salvar ou falhar na validação inicial | Nenhum atendimento gravado e nenhum número definitivo atribuído. |
| Primeiro salvamento válido | Atendimento nº 14757, sem criar OS ou presumir proposta emitida. |
| Emitir proposta inicial | Proposta nº 14757 · revisão 00. |
| Registrar o primeiro aceite válido | Uma OS em **Aguardando abertura** vinculada ao atendimento e à revisão aprovada. |
| Confirmar **Abrir OS** | **Em planejamento**, com data e autoria permanentes e coordenação inicial de quem abriu. Consultar a ficha não altera o status. |
| Liberar a OS inicial | Ordem de serviço nº 14757 · revisão 00. |
| Revisar apenas o preço | Proposta nº 14757 · revisão 01 após emissão. OS nº 14757 · revisão 00. |
| Revisar depois o escopo e concluir os controles aplicáveis | Proposta nº 14757 · revisão 02. OS nº 14757 · revisão 01 após liberação. |

Os números de revisão avançam independentemente. Distinguir **revisão do documento** de **revisão do formulário**. Nos arquivos da SEND, `FM-COM-001` e `FM-COM-002` identificam modelos distintos. Na proposta, a faixa **FM-COM-001 | Rev. 00 | Folha 1/1** exemplifica a primeira revisão comercial em uma única página. O código do formulário aguarda confirmação do cliente. A identificação da OS permanece independente.

- Usar uma sequência de atendimento por empresa, respeitando seu formato e período configurados. Unicidade pelo número visível normalizado dentro da empresa. Reinício anual somente se o resultado continuar inequívoco. O número permanece no mesmo pedido ao virar o ano.
- Usar transação, trava do contador, restrição única e chave de idempotência. Não calcular por `MAX+1`. Prévia, reenvio, nova revisão, repetição de clique ou falha de PDF não consomem outro número de atendimento. Um número já confirmado permanece reservado ao pedido, inclusive se houver recusa ou cancelamento.
- O número de atendimento não é uma reserva antecipada de OS. Preservar identidade e tipo documental próprios. Na emissão da proposta e na liberação da OS, associar o número herdado sem incrementar outro contador. Não compartilhar a mesma linha tipada de `document_numbers` entre tipos incompatíveis.
- Verificar colisões também contra números de propostas e OS legados antes da ativação. Não fixar 14757 ou 14758 como início da sequência. Definir o ponto de partida em homologação com base na série real e nas reservas existentes. Certificados, laudos e identificadores de equipamentos permanecem independentes.

## 4. Edição, divergências e revisões

### ATD-06 · Referências que a tela deve distinguir

| Referência | Uso |
|---|---|
| Atendimento salvo | Conteúdo atual em elaboração. Alimenta prévias e comparações, respeitando o acesso. |
| Última proposta emitida | Referência para saber se o conteúdo comercial mudou. Manter o PDF original, inclusive quando vencida ou recusada. |
| Proposta aprovada e aplicada | Acordo que efetivamente sustenta a OS. Pode ser anterior à última proposta emitida. |
| Última OS liberada | Referência operacional para a execução. Uma nova revisão em preparo não altera o trabalho autorizado. |
| Fatos registrados | Entradas físicas, medições, execução, locais efetivos, entregas e documentos publicados conservam seus próprios registros. |

O Atendimento pode ter simultaneamente uma proposta aguardando resposta, uma OS em execução e certificados já publicados. Exibir um resumo no cabeçalho e estados independentes nas áreas autorizadas. A ficha mostra o status do documento mais avançado que o perfil pode consultar. A OS tem prioridade sobre a proposta e a proposta sobre a solicitação. O Atendimento não tem status, cancelamento ou conclusão próprios.

#### Status por etapa · 22/12/2026

| Etapa | Regra |
|---|---|
| Solicitação em rascunho | Exigir consulta e permissão específica de cancelamento. Permitir cancelamento justificado na ficha aberta para alterações, sem proposta ou OS e após devolver todos os equipamentos recebidos. A solicitação cancelada fica em consulta. |
| Encaminhamento | **Encaminhar ao comercial** exige cliente ativo, solicitante ativo desse cliente e pelo menos um item salvo. A confirmação conclui a solicitação e preserva seus dados, itens e anexos para consulta. Os ajustes seguintes são feitos na proposta. |
| Proposta | **Aguardando proposta** identifica a fila de solicitações concluídas sem proposta. **Iniciar proposta** cria o rascunho, vincula a origem uma única vez e preserva a versão da solicitação. |
| OS | Conclusão e cancelamento seguem as regras da própria OS. Cancelar exige permissão e justificativa. Preservar devoluções, documentos, revisões e histórico. A retomada continua em PV-02. |

O filtro **Atendimentos cancelados** e o cartão correspondente na [Visão geral](../../ux/Mapa_Telas_Navegacao_MVP.md#filas-da-visão-geral) contam cada ficha uma vez. Considerar o cancelamento da OS, da proposta sem OS ou da solicitação sem proposta nem OS, sempre com acesso ao documento cancelado. A lista também filtra cada documento e a fila comercial separadamente. Projetar os códigos anteriores de encaminhamento e vínculo como **Concluída** na ficha. Preservar encerramentos anteriores em consulta, sem alterar os registros. A proposta direta e a OS direta legada mantêm a origem real.

### ATD-07 · Regra de comparação

1. Ao salvar, validar permissões e versão do registro no servidor. Gravar apenas os campos permitidos. Comparar o conteúdo comercial resultante com a última emissão e o conteúdo operacional com a última liberação. Sem documento de referência, indicar preparação inicial ou rascunho existente, nunca “desatualizado”.
2. Comparar valores semânticos. Normalizar decimais, datas, espaços e opcionais conforme o domínio. Usar identidade estável por linha, incluindo itens semelhantes e linhas sem ativo. Identificar inclusões, exclusões e substituições. Não comparar PDFs, timestamps, IDs gerados novamente ou a posição visual de linhas sem significado para o documento.
3. Considerar apenas campos que alteram o conteúdo de cada documento ou o planejamento autorizado. Comparar dados congelados com a mesma regra de interpretação, inclusive em versões antigas. Alterações externas em cadastros não atualizam silenciosamente o pedido.
4. Calcular separadamente **conteúdo alterado**, **rascunho preparado**, **aguardando aceite**, **aceite pendente de aplicação** e **aguardando liberação**. Uma proposta nova já emitida pode coincidir com a ficha e continuar sem autorização. O mesmo vale para a OS preparada e ainda não liberada.
5. Recalcular ao abrir, salvar, emitir, decidir, aplicar, liberar, abandonar rascunho e reverter campos. Revalidar antes de qualquer ação crítica. Um indicador salvo em tela ou em cache jamais constitui autorização.

### Matriz de impacto

Considerar documentos já emitidos e OS liberada. Aplicar as linhas em conjunto quando uma edição modificar vários campos.

| Mudança | Proposta | OS | Comportamento |
|---|---|---|---|
| Preço, desconto, pagamento, validade ou texto exclusivamente comercial | Revisar | Preservar | A aprovação original continua restrita ao conteúdo original. Não criar nova revisão operacional por preço isolado. |
| Alteração visual da proposta emitida, inclusive logotipo ou diagramação | Revisar | Preservar se não houver alteração de escopo | Emitir nova revisão para aplicar a nova apresentação. Preservar o arquivo anterior. |
| Serviço, quantidade, inclusão ou retirada de item, classificação ou modalidade acordada | Revisar | Impactada | Exibir os dois impactos. Exigir novo aceite do escopo antes da aplicação à OS. |
| TAG, identificação ou faixa impressa em ambos | Revisar | Impactada | Comparar o que foi documentado. Identificar fisicamente um ativo de uma cotação genérica não muda automaticamente o acordo. |
| Instrução técnica compartilhada, responsabilidade impressa ou local acordado alterado | Revisar | Impactada | Conferir o escopo aceito e aplicar a revisão autorizada. |
| Responsável, previsões ou observação impressos na OS liberada | Preservar | Revisar | Exigir a autorização operacional aplicável. Prazo contratual é avaliado separadamente. |
| Responsável interno e previsão interna de entrega da ficha | Preservar | Preservar | Salvar em **Acompanhamento interno**. Registrar no histórico sem alterar a execução ou o planejamento impresso. |
| Anotação administrativa, anexo interno ou mudança de filtro sem reflexo documental | Preservar | Preservar | Registrar o evento pertinente, sem revisão artificial. |
| Recebimento, devolução, medição, resultado ou local efetivo divergente | Preservar | Preservar | Registrar o fato no fluxo próprio. Caso o plano precise ser corrigido, iniciar a revisão correspondente de forma explícita. |
| Retorno aos valores de referência antes da emissão | Recalcular | Recalcular | Retirar avisos sem diferença real. Preservar rascunhos existentes e indicar se precisam ser reconciliados ou descartados. |

Para valores que aparecem nos dois documentos com significados distintos, decidir pelo efeito efetivo. Por exemplo, “10 dias úteis” é um compromisso comercial e “01/01/2027” é uma previsão de operação. Alterar uma data não substitui a outra sem conferência.

### ATD-08 · Aviso persistente e comparação

Antes de gravar a primeira diferença em relação à proposta emitida ou ao planejamento liberado, mostrar os valores alterados e os documentos afetados. Pedir uma confirmação ao salvar. **Continuar editando** e Escape preservam a digitação. A confirmação vale apenas para os valores conferidos, a versão da ficha e as revisões de referência. Usar uma única confirmação para exclusão e impacto documental.

**Alterações comerciais · 27/12/2026.** Na primeira diferença em relação à proposta emitida, pedir o **Motivo da revisão** na própria confirmação. **Salvar e criar revisão** ou **Excluir e criar revisão** grava a alteração e cria o rascunho na mesma operação. Sem mudança efetiva, manter a emissão atual. Sem motivo, ao cancelar ou em caso de conflito, preservar a versão anterior. Alterações seguintes atualizam o mesmo rascunho. O PDF emitido e o histórico da decisão permanecem íntegros.

Antes da primeira OS, mostrar **Proposta em rascunho** e **Gerar proposta**. Impedir envio, cópia de link, entrega pendente e aceite da emitida anterior. A nova emissão é explícita. Para pendências antigas já salvas sem rascunho, priorizar **Preparar revisão da proposta** com justificativa e manter esses bloqueios enquanto houver pendência. Preservar o acesso de consulta aos links já distribuídos conforme RF-COM-06.

Exibir **Ver alterações** recolhido para os perfis autorizados. Em **Visualizar**, mostrar a comparação junto à identificação da proposta. O aviso **A proposta precisa de revisão** só aparece se falta incorporar a mudança. O planejamento operacional continua com preparação explícita. Preservar avisos de impacto na OS quando ainda houver ação operacional pendente. Uma OS liberada continua em operação.

> **A mudança afeta a proposta e a OS**  
> O serviço foi alterado. A OS rev. 00 continua sendo a referência do escopo já liberado. O novo serviço aguarda aprovação do cliente.  
> **Ver alterações** · **Preparar revisão da proposta**

Em **Ver alterações**, agrupar por documento e item. Apresentar campo, valor de referência, valor salvo e ação necessária. Distinguir uma linha incluída de uma excluída. Mostrar o número da revisão comparada. Para o laboratório, omitir por completo dados financeiros e alterações exclusivamente comerciais.

| Ação | Efeito |
|---|---|
| Salvar e criar revisão | Exige motivo e incorpora a alteração ao novo rascunho comercial. A emissão e o envio continuam separados. |
| Preparar revisão | Solicita a justificativa aplicável e reutiliza ou cria o rascunho elegível. Se já existe outro rascunho, mostrar diferenças e permitir retomar ou reconciliar. Nunca descartar trabalho automaticamente. |
| Preparar revisões | Quando a mudança exige aceite, iniciar pela proposta e sinalizar a OS pendente. Preparar somente o que estiver permitido naquele momento. Explicitar o que ficou pendente e por quê. |
| Emitir proposta | Formaliza a revisão conferida com PDF privado e dados congelados. A nova versão aguarda resposta própria. Mantém as anteriores consultáveis. |
| Enviar ao cliente | Abre a revisão emitida para conferência. Somente a confirmação explícita registra o lote. A resposta independe de envio pelo sistema. |
| Registrar resposta do cliente | Confere revisão elegível, prazo, conteúdo, responsável, data e evidência. Recusa ou vencimento não autorizam novo serviço. |
| Aplicar aceite | Reutiliza a mesma OS. Compara o novo plano com o anteriormente aceito e prepara ou reaproveita a revisão operacional conforme as permissões e conflitos existentes. |
| Liberar OS ou revisão | Confere o plano, a autorização, a versão e os impedimentos atuais. A nova referência operacional entra em vigor somente após sucesso. |

**Retomada e cancelamento · 27/12/2026 · RN-PRO-010.** Uma nova revisão usa o mesmo número de atendimento. Sua criação muda o resumo comercial para **Rascunho** e a emissão volta a **Aguardando aprovação**. A equipe pode cancelar a proposta até o primeiro aceite com justificativa obrigatória. A decisão afeta toda a negociação e é definitiva. Preservar a resposta da revisão recusada e os arquivos anteriores. Mostrar autoria, data, hora e justificativa em **Proposta → Visualizar**. O cancelamento retira as tarefas comerciais da fila, mantém a ficha para consulta e permite concluir devoluções. O atendimento continua sem estado próprio de encerramento.

**Envio na ficha · 23/12/2026 · [DEV-INT-02](../integracoes/DEV-INT-02-envio-de-propostas.md).** A barra de avanço sugere **Enviar ao cliente** para o perfil autorizado enquanto a revisão válida aguarda aprovação. Com o primeiro lote registrado para a revisão, priorizar **Registrar resposta** para quem pode registrar decisões. Copiar o link não cria lote. A ficha mantém o PDF emitido, o envio manual e o histórico por destinatário, com aviso quando houver alterações em elaboração. Selecionar E-mail e WhatsApp de forma independente e conferir os destinos antes do envio. Mostrar o histórico por lote com filtros sob demanda. O reenvio individual exige nova conferência e as duas permissões de compartilhamento e consulta do histórico.

**Resposta do cliente na ficha · 23/12/2026 · RN-PRO-005 a 009, CA-ATD-11 e 12.** **Registrar resposta** abre **Proposta → Resposta do cliente**. Usar **Proposta emitida** nas duas páginas, pois o registro da resposta independe de envio pelo sistema. Exibir número, revisão, data, validade, valor e PDF original da revisão emitida vigente. Destacar a decisão e o botão correspondente somente após a escolha. A consulta segue a política da proposta. O registro exige `proposals.record_decision`, com nova verificação no servidor. Exigir decisão, nome de quem respondeu, data e hora, meio e pelo menos uma referência ou comprovante privado. Observações são opcionais. Uma proposta vencida admite somente recusa. Antes da primeira OS, ao criar uma revisão, mostrar **Proposta em rascunho** e permitir apenas recusa na emitida anterior ainda pendente. Identificar as duas revisões no aviso e exigir emissão e aceite da nova para gerar a OS. Revalidar ao salvar mesmo se o formulário foi aberto antes da revisão.

**OS em revisão · 27/12/2026 · RN-OS-007.** Com uma revisão já liberada, mostrar também o número e o selo **Rascunho** do novo plano para quem tem acesso. Manter a situação operacional, a folha vigente e a execução autorizada enquanto a equipe prepara as alterações.

Depois de salvar, exibir a decisão em consulta, com responsável, dados da resposta e comprovante disponível. Permitir abrir a OS autorizada após o aceite. Na recusa, oferecer a preparação de nova revisão com justificativa ou o acesso ao rascunho existente para o perfil que pode revisar. A ficha não envia a proposta nem registra resposta ao abrir a página.

**Proteção contra versão incorreta.** Se a ficha mudar depois de preparar uma revisão, identificar o rascunho divergente. Exigir conferência e atualização explícita antes de emitir ou liberar. Mostrar os dados exatos da revisão emitida à qual se refere a resposta. Antes da primeira OS, verificar novamente a ausência de outro rascunho ao registrar o aceite. Se a OS já existe, manter as regras de aceite posterior. Jamais estender um aceite aos dados novos do rascunho.

### ATD-09 · Casos operacionais

- **Primeiro aceite.** Criar uma única OS em **Aguardando abertura** em qualquer empresa. Preservar a custódia e as evidências anteriores. Até a confirmação de **Abrir OS**, atualizar o plano pelos novos aceites sem iniciar a preparação pelo laboratório. Depois da abertura, preservar ajustes manuais e exigir conciliação em caso de conflito.
- **Aceite posterior sem mudança de planejamento.** Vincular o aceite conforme a lógica existente. Manter a revisão operacional aplicável, sem duplicar OS.
- **Escopo diferente.** Se o aceite ainda não ocorreu, o item adicional não pode aparecer como executável. Após aceite, aproveitar as regras de preparação automática já autorizadas. Sem permissão ou com rascunho conflitante, indicar **Aplicação pendente** para o responsável. Não sobrescrever o rascunho.
- **Trabalho em curso.** Uma atividade já registrada conserva a referência da revisão usada. Aplicar as travas atuais diante de divergências reais. Não bloquear o restante da OS apenas porque existe uma edição comercial em elaboração.
- **Concluídos, cancelados e recusados.** Respeitar as restrições atuais. Uma edição não reabre OS encerrada, não reativa versão cancelada e não impede devolver ativo sob custódia. Preservar a decisão de reabertura pendente no PV-02.

## 5. Documentos, recebimento e execução

### ATD-10 · Documentos

Agrupar em **Em preparação**, **Emitidos ou liberados** e **Histórico de revisões**. Em cada registro exibir tipo, número, revisão, data, estado e ações permitidas. Identificar o que foi aprovado e o que está em uso na execução. Uma revisão aceita historicamente conserva essa informação mesmo quando outra está em negociação.

- **Solicitação.** Em **Documentos → Consultar solicitação**, quem pode consultar o pedido vê os dados registrados, itens, instruções e anexos da solicitação vinculada. A consulta permanece disponível após a conversão. Os valores comerciais continuam restritos. O editor de itens da proposta não altera essa consulta.
- **Proposta.** Manter a prévia identificada, a emissão manual, o PDF original, modelos, hash, validade, registros de resposta e envios. Os dados impressos pertencem à revisão. Um link anterior nunca passa a exibir uma revisão diferente. Preparar rascunho não revoga por si só o link válido.
- **OS.** Mostrar o planejamento congelado, autorizações, condições técnicas aplicadas, instrumentos, local, responsáveis e instruções, sem preços. Se já existir arquivo oficial, consultar os bytes originais. Se a versão encontrada registrar somente o planejamento congelado, implementar a saída privada de OS para novas liberações a partir da revisão exata e de modelo versionado. Não apresentar uma impressão reconstruída como original histórico. Identificar registros antigos sem arquivo como **Consulta da revisão**.
- **Imprimir OS.** O comando imprime a folha da ficha com a revisão liberada vigente, identificada como via operacional. Conferir empresa, acesso à ficha e à OS e vigência da revisão no servidor. Bloquear rascunhos, OS canceladas e revisões substituídas. Abrir o diálogo nativo após a paginação A4. O download da cópia preservada em Documentos continua independente.
- **Arquivos e falhas.** Reusar o armazenamento privado e controles de integridade. Se a geração do arquivo falhar, indicar o estado real, conservar a última versão válida e permitir recuperação idempotente a partir da mesma entrada congelada. Não emitir outro número, repetir aceite, reenviar mensagem ou substituir arquivo íntegro. A disponibilidade do arquivo e a autorização operacional devem ser distinguíveis.
- **Modelos.** Os exemplos FM-COM-001 e FM-COM-002 orientam conteúdo e identificação. A reprodução gráfica integral dos formulários, assinaturas e marcas de acreditação depende da homologação documental. Não fixar dados da SEND, acreditações ou prazos para todas as empresas.
- **Outros documentos.** Expor comprovantes, certificados e laudos já disponíveis por vínculo e permissão. Manter os fluxos especializados e as identidades próprias. Não criar acesso público à OS nem ampliar o acesso público a certificados.

### ATD-11 · Custódia e execução

**Navegação atualizada em 24/12/2026.** Com a ficha ativa, receber, conferir, liberar e devolver exclusivamente em **Equipamentos**. A origem vem do atendimento autorizado. A OS e a execução apontam para a mesma área. A lista independente de recebimentos permanece disponível apenas no fluxo anterior. O indicador de documentação em **Fluxo** leva a **Certificados** na própria ficha. A central global de certificados mantém pesquisa, filas e histórico de vários atendimentos.

Antes da aprovação, registrar o recebimento por ativo na solicitação salva ou pela origem de recebimento já permitida para proposta direta. Depois, consultar os mesmos eventos pela OS e pelo atendimento. Não duplicar eventos, arquivos ou itens com a troca de etapa. A colocação de um número compartilhado não libera movimentações.

**Lista de equipamentos · ATD-11.** Exibir uma linha por ativo identificado no atendimento, vinculado a um ou mais itens vigentes ou com movimentação física, inclusive após devolução. Exibir a **Modalidade** dos serviços do equipamento conforme [§ 4.3](SEND-PRD-Servicos-e-Equipamentos-v1.0.md#43-modalidade-do-equipamento). Antes da primeira entrada, mostrar **Não recebido**, exceto em **Externo**, que apresenta **Não se aplica**, recibo **—** e nenhuma ação de recebimento. Ao selecionar serviço externo, ocultar **Registrar recebimento agora**. **Receber** mantém fixo o ativo da linha. Acima da lista, **Adicionar equipamento** identifica um equipamento por vez. No [painel único de inclusão](SEND-PRD-Servicos-e-Equipamentos-v1.0.md#44-vínculo-antes-do-recebimento), serviços e recebimento são opcionais e independentes. Exibir os serviços compatíveis com saldo antes da entrada, inclusive enquanto a proposta emitida aguarda aprovação. Preencher uma vaga preserva o documento emitido. O operador confirma a entrada física ativando **Registrar recebimento agora** antes de salvar. Vínculos e identificação isolados não geram movimentações, pendências de devolução ou entradas para recibo. O trabalho em campo continua dispensando recebimento físico.

**Coluna Recibo · ATD-11.** A consulta segue a autorização dos recibos da ficha. Para cada equipamento, indicar se a última entrada física desse atendimento consta em recibo com PDF e emissão confirmada. Antes da primeira entrada, mostrar um traço. A reserva de uma seleção ou a falha na geração mantém **Não emitido**. Conferência, liberação para devolução, devolução e passagem para a OS preservam o indicador. Um novo recebimento inicia outra entrada, sem herdar o recibo anterior. A emissão continua opcional.

**Recibos de entrega · ATD-11.** Em **Equipamentos e serviços → Equipamentos → Recibos de entrega**, consultar, visualizar e baixar o PDF privado. A emissão opcional pré-seleciona todos os eventos de entrada disponíveis daquele atendimento, em todas as páginas. A equipe pode pesquisar e desmarcar antes de confirmar. Entradas de outros atendimentos e vínculos em outro recibo são recusados. O PDF usa número do atendimento e data/hora da geração, com o total e a identificação dos equipamentos. A data individual fica no histórico. A via permanece disponível depois da devolução. A emissão reutiliza **Recebimento e execução** ([`asset_custody.record`](../../../app/Enums/PermissionKey.php)) e a consulta segue a visibilidade da custódia. Aplicam-se RN-EXE-005 e CA-ATD-05, 12, 13, 15 e 17.

Uma linha com quantidade dois pode representar dois instrumentos físicos. Cada entrada, devolução, execução e certificado deve preservar a identidade individual aplicável. Para trabalho em campo, respeitar a dispensa de recebimento físico. A troca de local planejado não movimenta o cadastro do equipamento.

Na aba Execução, preservar a autorização do técnico, as divergências, a destinação de cada item, o encerramento e a certificação individual. Uma pendência em um instrumento não impede automaticamente todo o atendimento.

## 6. Permissões, privacidade e histórico

A visibilidade da ficha decorre das ações e dos registros que o usuário já pode acessar. Um operador autorizado apenas para execução precisa encontrar sua OS sem receber acesso à negociação. Não exigir acesso comercial para abrir a área operacional. Não conceder acesso à ficha inteira pela simples presença de uma permissão.

| Responsabilidade | Verificações a reaproveitar |
|---|---|
| Consultar e registrar pedidos | `customer_requests.view`, `customer_requests.manage`, políticas do registro e etapa |
| Cancelar solicitação em rascunho | `customer_requests.view` e `customer_requests.cancel` na categoria **Solicitações**, respeitando as condições da ficha e a justificativa obrigatória |
| Elaborar e emitir proposta | `customer_requests.convert` quando aplicável, `proposals.manage` e políticas de preço e emissão |
| Registrar decisão, enviar e consultar envios | `proposals.record_decision`, `proposals.share`, `proposals.delivery_history`, cada qual em sua ação |
| Selecionar coordenador da OS | Proprietário ou membro com `work_orders.manage`, com acesso ativo na empresa. Indicar outro coordenador exige também `work_orders.assign` de quem edita. Preservar os critérios próprios de **Acompanhamento interno**. |
| Planejar, atribuir, liberar, revisar, reconciliar e concluir OS | `work_orders.manage`, `work_orders.assign`, `work_orders.release`, `work_orders.revise`, `work_orders.reconcile`, `work_orders.close` |
| Custódia, execução e certificação | `asset_custody.record`, `executions.record`, ações `certificates.*` e critério de aprovação da empresa (RN-ACL-002) |

A tabela identifica pontos de verificação. Conferir as Policies, Gates, permissões complementares e regras efetivas da versão local. Preservar perfis personalizados, concessões e revogações existentes. Atualizar os rótulos de tela sem invalidar as chaves gravadas.

- Projetar no servidor só o conteúdo permitido. Sem acesso comercial, omitir preços sugeridos ou negociados, descontos, totais, diferenças financeiras, PDFs, históricos de envio e links comerciais, inclusive em HTML, estado Livewire, respostas de rede, busca e mensagens de erro.
- Uma edição operacional parcial preserva valores a que o usuário não tem acesso. Rejeitar campos forjados. Revalidar permissão em cada ação e download, inclusive após revogação durante uma sessão.
- Resolver empresa pelo contexto autenticado. Validar cliente, pedido, equipamento, documento, revisão e arquivo no servidor. Manter isolamento nas consultas, índices, relacionamentos, filas, armazenamento, cache e portal.
- Registrar autor, data, origem, ação, versão de referência e motivo quando aplicável. Usar projeção restrita no histórico comercial. Auditoria geral sem tokens, credenciais ou conteúdo financeiro indevido.

## 7. Estratégia de implementação em Laravel e Filament

### 7.1 Identidade e fonte dos dados

Análise de referência em [sampaiofree/send · 276db8f](https://github.com/sampaiofree/send/tree/276db8fc552f195843ef698326355d0af7e6946b). Essa referência registra a situação anterior à DEV-ATD. A seção 1 identifica os componentes da versão local de 23/12. As garantias funcionais e de integridade são critérios de aceite.

**Identidade.** `ServiceCase` reúne empresa, cliente, número, responsável, origem, versão de edição e referências aos registros existentes. Manter uma identidade por pedido e uma associação inequívoca para cada solicitação, proposta e OS do fluxo novo. Uma proposta direta ou OS legada pode existir sem uma solicitação de origem. Não introduzir vínculos obrigatórios artificiais.

**Dados de trabalho.** Editar a solicitação somente em rascunho. Após o encaminhamento, manter a solicitação concluída como registro de origem. Reutilizar os rascunhos válidos das áreas comercial e operacional. Quando a edição do atendimento ainda não puder constituir revisão documental, persistir os dados pendentes de forma estruturada e versionada, com referência à base e identidade estável de item. A edição deve sobreviver ao fechamento da tela. Definir explicitamente o dono de cada campo em cada fase.

| Informação | Fonte para edição ou consulta |
|---|---|
| Dados compartilhados do pedido | Uma única representação de trabalho por campo. Os formulários leem e gravam pelo mesmo serviço de aplicação. |
| Valores comerciais | Área comercial autorizada. O planejamento operacional recebe apenas os dados técnicos pertinentes. |
| Condições propostas e planejamento autorizado | Revisões comerciais emitidas, aceite aplicado e revisões operacionais liberadas. Permanecem independentes das alterações em elaboração. |
| Ativos, custódia, execução e certificação | Entidades de domínio existentes, consultadas pelo vínculo. Não duplicar fatos dentro da ficha. |

Evitar três cópias editáveis concorrentes e sincronização bidirecional por eventos de tela. Ao transformar dados de trabalho em rascunho formal, registrar a versão de origem. Uma alteração posterior exige reconferência. Uma etapa encerrada não pode ser reaberta removendo o bloqueio do modelo.

### 7.2 Pontos de integração verificados

| Componente existente | Diretriz |
|---|---|
| `CustomerRequest`, `ManageCustomerRequests` e `ConvertCustomerRequest` | Preservar o bloqueio de registros convertidos, vinculados e cancelados. Reutilizar registro de demanda, itens, preço autorizado e conversão sem criar uma segunda proposta. |
| `CustomerRequestResource`, `ProposalResource` e `WorkOrderResource` | Extrair campos e ações reutilizáveis para a ficha. Manter rotas de compatibilidade autorizadas. Remover a edição paralela após a transição. |
| `DocumentNumberAllocator`, `DocumentType` e `DocumentNumber` | Adaptar a alocação tipada e a configuração da empresa. Preservar a unicidade por tipo e as restrições de chaves estrangeiras. Revisar também todas as rotas alternativas de emissão. |
| `SaveProposalDraft`, `CreateProposalRevision`, `IssueProposalRevision` e `ProposalSnapshot` | Manter regras de cálculo, validação, prévia, conteúdo congelado, PDF e integridade. |
| `RecordProposalDecision` e `CreateWorkOrderFromProposal` | Manter a primeira criação idempotente e o tratamento dos aceites seguintes na mesma OS. |
| `ProposalOperationalPlan`, `ApplyCommercialAcceptance` e `CommercialReleaseGuard` | Reaproveitar os critérios de equivalência de plano, os controles de aplicação e de liberação. O comparador visual não substitui essas verificações. |
| `ManageWorkOrderRevisions`, `ReleaseWorkOrder` e `ReleaseWorkOrderRevision` | Manter referências, justificativa, conteúdo conferido, snapshot, histórico e autorizações. |
| `ShareProposal`, `SendProposal` e controle de arquivos privados | Preservar políticas, integridade do arquivo, validade e vínculo com a revisão correta. |

**Numeração implementada.** O [alocador](../../../app/Services/Numbering/DocumentNumberAllocator.php) mantém `DocumentType` separado para proposta e OS. Para um atendimento novo, `document_numbers` recebe registros tipados com origem `inherited` e a referência ao atendimento na emissão da proposta e na liberação da OS. O número visível é compartilhado e as revisões são independentes. Permanecem as verificações de tipo, vínculo e unicidade. [Esquema](../../engenharia/schema.md)

### 7.3 Concorrência e execução segura

- Escrever regras críticas nas Actions e serviços do domínio. Componentes Filament e Livewire coordenam a interação. Usar carregamento por aba e consultas paginadas sem N+1.
- Usar versão esperada do atendimento e das revisões envolvidas. Em conflito, preservar a edição local, exibir o que mudou e solicitar reconferência. Nunca permitir que o último salvamento apague silenciosamente o anterior.
- Garantir transações curtas, ordem consistente de travas e idempotência de criação, emissão, aceite, aplicação e liberação. Fazer o processamento pesado fora das travas e confirmar versão e autoridade no momento da gravação final. Disparar jobs após commit.
- Garantir unicidade de vínculos por empresa e registro de origem, FKs compostas por empresa e cliente quando aplicável, índices de consulta e trilha de auditoria. Não confiar em número digitado como chave de autorização.

## 8. Migração e compatibilidade

A migração é aditiva e reexecutável. Usar primeiro uma cópia autorizada ou dados fictícios representativos. Produzir relatório de simulação, sem alterar a base real. Registrar contagens por empresa, colisões, vínculos incompletos e exceções.

| Situação encontrada | Tratamento |
|---|---|
| Solicitação sem conversão | Criar a identidade do atendimento sem gerar proposta, OS ou resposta do cliente. |
| Solicitação convertida, proposta e OS relacionadas | Agrupar pelos vínculos atuais. Conservar identificadores, datas, responsáveis e todos os registros descendentes. |
| Proposta direta ou OS direta legada | Vincular a atendimento próprio ou ao encadeamento comprovado. Não fabricar aceite nem solicitação retroativa. |
| Números antigos iguais e sem conflito | Reaproveitar a referência compatível quando o vínculo já estiver comprovado. |
| Números antigos diferentes | Manter os dois números originais como referências pesquisáveis. Atribuir identidade de atendimento inequívoca. Revisões dos documentos antigos conservam seus números históricos. |
| Rascunhos sem número e reservas pendentes | Preservar o conteúdo e reconciliar a reserva pelo vínculo real antes da ativação. Não consumir um segundo número em repetição. |
| Colisão, vínculo cruzado ou ambíguo | Isolar a exceção, manter o acesso legado autorizado e apresentar para conferência. Não unir por coincidência de número, data, cliente ou TAG. |

**Sequência de transição**

1. Mapear os vínculos e as referências externas, incluindo notificações, filtros, favoritos e URLs de documentos. Registrar totais e integridade dos arquivos antes da mudança.
2. Adicionar a estrutura em separado e executar a associação em lotes idempotentes. Conferir proposta direta com recebimento, OS legada vinculada, registros cancelados e itens parcialmente executados.
3. Validar integridade e equivalência de acesso. Ativar a nova navegação em homologação após comprovar a cobertura dos caminhos anteriores. Manter rotas privadas de compatibilidade com o mesmo controle de acesso.
4. Para reversão, desativar a nova entrada e manter os dados adicionados. Se o caminho legado puder sobrescrever dados novos ou gerar números incompatíveis, deixá-lo em consulta para os registros afetados e corrigir o problema antes de reabrir a escrita. Não desfazer emissões ou apagar eventos.

**Critério de corte.** Nenhuma associação indevida, nenhum arquivo histórico alterado, nenhum documento órfão, nenhuma perda de autorização ou de acesso legítimo e nenhuma duplicação de pedido. Conflitos que afetem uma empresa impedem a ativação daquela empresa até a conciliação.

## 9. Homologação funcional

Usar dados fictícios em pelo menos duas empresas. Os exemplos abaixo reproduzem padrões dos pares documentais recebidos, sem depender de dados reais.

- **14757 · Ensaio RBLE.** Uma válvula, preço inicial de R$ 120,00, instrução específica ao laboratório. Cenário principal da tela aprovada.
- **14756 · Calibração RBC.** Um manômetro identificado. Verificar planejamento, serviço, classificação, informações impressas e ausência de valores na OS.
- **14744 · Rastreável.** Dois paquímetros em uma linha comercial a R$ 60,00 cada. Verificar total de R$ 120,00 e a individualização dos dois ativos no recebimento e na execução.

### Roteiro prioritário para o responsável pelo produto

| Passo | Ação | Resultado observável |
|---|---|---|
| 1 | Abrir o atendimento 14757 com proposta aprovada e OS liberada na revisão 00 | Uma ficha com as cinco áreas originais, Equipamentos e serviços, Proposta e Ordem de serviço conforme acesso, com um único número. Consultar ambos os documentos. |
| 2 | Alterar o preço de R$ 120,00 para R$ 150,00 e salvar | Somente a proposta exige revisão. O aceite anterior continua em R$ 120,00. A OS rev. 00 permanece liberada. |
| 3 | Preparar, emitir e registrar o aceite da proposta rev. 01 | A proposta rev. 01 passa a valer por R$ 150,00. Continua existindo uma OS, ainda na revisão 00. |
| 4 | Acrescentar uma manutenção como item separado e salvar | A comparação mostra impacto nos dois documentos. O novo serviço não pode ser executado. A manutenção não herda automaticamente a acreditação do ensaio. |
| 5 | Emitir a proposta rev. 02 e registrar o aceite | O sistema mantém a mesma OS e prepara ou sinaliza a aplicação necessária. A OS liberada ainda é a 00. |
| 6 | Conferir e liberar a revisão operacional 01 | A execução passa a usar a OS rev. 01. Os registros anteriores continuam vinculados à OS rev. 00. |
| 7 | Consultar Documentos e Histórico com perfil comercial e depois com perfil de laboratório | O comercial autorizado vê a cadeia completa. O laboratório consulta o plano permitido sem documentos, preços ou detalhes financeiros restritos. |

### Critérios adicionais de aceite e regressão

| ID | Verificação | Resultado exigido |
|---|---|---|
| CA-ATD-01 | Duas criações simultâneas e repetição da mesma requisição | Pedidos distintos têm números distintos. Repetição retorna o mesmo atendimento. |
| CA-ATD-02 | Pedido somente em texto, cotação por tipo, cadastro rápido e proposta direta | Caminhos válidos continuam possíveis sem etapas artificiais. |
| CA-ATD-03 | Salvar, reabrir, recolher e corrigir erro dentro de bloco fechado | Valores mantidos, erro visível e uma única confirmação ao sair com edição pendente. |
| CA-ATD-04 | Tentar abrir OS sem aceite ou vincular rascunho manualmente em empresas diferentes | Ambas as operações são bloqueadas em todas as empresas. Preservar o histórico anterior. |
| CA-ATD-05 | Receber dois ativos antes do aceite e devolver um após recusa | Custódia individual, sem duplicação ou retenção indevida. Nenhuma execução autorizada pelo recebimento. |
| CA-ATD-06 | Alterar somente nota interna impressa na OS, depois somente texto administrativo sem reflexo | Primeiro caso afeta apenas a OS. Segundo não exige revisão. |
| CA-ATD-07 | Alterar e reverter antes de emitir, com e sem rascunho prévio | Aviso corresponde à diferença real. Rascunho alheio preservado. |
| CA-ATD-08 | Confirmar mudança de preço após emissão e tentar enviar ou aprovar a anterior | Antes da primeira OS, a confirmação com motivo cria um único rascunho e bloqueia envio e aceite anteriores. Depois da primeira OS, preservar a operação autorizada e as regras de aceite posterior. |
| CA-ATD-09 | Repetir aceite, receber novo aceite com conflito e tentar liberar plano sem autorização | Uma OS por proposta. Conflito visível e liberação indevida bloqueada. |
| CA-ATD-10 | Modificar cadastro mestre, consultar PDF anterior e abrir link já enviado | Arquivo original íntegro. A regra de elegibilidade do link continua válida. Nenhum envio automático. |
| CA-ATD-11 | Editar o mesmo atendimento em duas sessões e revogar permissão durante a edição | Sem perda silenciosa de dados. Ação sem permissão recusada no servidor. |
| CA-ATD-12 | Consultar pelo perfil de laboratório em HTML, Livewire, filtros, histórico, links e downloads | Sem exposição de valores, proposta ou conteúdo comercial restrito. |
| CA-ATD-13 | Trocar IDs de empresa, cliente, equipamento, revisão e arquivo | Operação negada sem vazamento de dados, inclusive por rotas antigas. |
| CA-ATD-14 | Alterar o plano com serviços em curso e certificado publicado | Preservar execução e certificado anteriores. A alteração não publica, invalida ou cancela certificados. |
| CA-ATD-15 | Simular erro de geração de PDF e repetir a operação | Mesmo número e conteúdo autorizado, sem duplicidade e sem arquivo corrompido disponível. |
| CA-ATD-16 | Repetir migração, conferir números distintos, colisões, reservas e virada de ano | Mesmos vínculos, sem renumeração histórica ou reutilização. |
| CA-ATD-17 | Navegar por celular, tablet, desktop e teclado | Cabeçalho utilizável, abas acessíveis, tabela adaptada, foco e mensagens preservados. |
| CA-ATD-18 | Testar busca, paginação, filtros e retorno de telas técnicas | Um resultado por pedido, contexto recuperado e consultas sem crescimento por linha. |
| CA-ATD-19 | Ensaio RBLE, calibração RBC e rastreável | Cada item conserva classificação, modelo aplicável, local e observações. OS sem preços. |
| CA-ATD-20 | Alterar escopo de uma proposta ainda sem emissão ou de OS só em rascunho | Reaproveitar o rascunho cabível sem criar revisão fictícia ou alerta de documento emitido. |

## 10. Plano incremental e critérios de aceite

As etapas representam entregas verificáveis. Manter uma única experiência para o usuário final. Não disponibilizar duas superfícies concorrentes de edição durante a transição.

| Etapa | Entrega | Evidência para concluir |
|---|---|---|
| DEV-ATD-00 | Inventário do estado local, regras substituídas, rotas, perfis, formulários, arquivos, numeração, dados legados e testes de referência | Mapa de impacto, diferenças em relação a este PRD, simulação do vínculo e estratégia de retorno. Sem alteração de dados reais. |
| DEV-ATD-01 | Identidade, vínculos, configuração e número compartilhado com compatibilidade histórica | Testes MySQL de unicidade, concorrência, repetição, mudança de período e migração. |
| DEV-ATD-02 | Lista e ficha com navegação lateral e folhas de proposta e OS, consulta por perfil e acesso a revisões históricas | Comparativo de cobertura, autorização e navegação em homologação. |
| DEV-ATD-03 | Edição progressiva, tabela de itens, integração com rascunhos e comparação por documento | Casos de preço, serviço, nota interna, reversão e edição concorrente. |
| DEV-ATD-04 | Emissão, aceite, incorporação à OS, liberação, arquivos, links e histórico | Roteiro prioritário completo e comparação de conteúdo por revisão. |
| DEV-ATD-05 | Custódia, execução, certificados, atalhos, rotas antigas e transição do menu | Testes de compatibilidade, privacidade e regressão. Conferência visual final. |

### Definição de concluído

- Executar em ambiente isolado a suíte MySQL pertinente e a regressão do projeto, Laravel Pint e build do frontend. Respeitar o ambiente, os scripts e as versões locais prescritos. Não usar `migrate:fresh`, `db:wipe` ou base real para testes.
- Registrar em `docs/evidencias/DEV-ATD/` as etapas, migrations, impacto, inventário, testes, resultados reais, falhas conhecidas e capturas com dados fictícios. Incluir telas em 1366 × 768, 390 × 844 e uma largura de tablet, além dos comparativos antes e depois das revisões.
- Conferir as permissões do laboratório nas respostas de rede e o acesso do comercial aos documentos. Validar a integridade histórica por contagens, relações e hashes onde disponíveis.
- Atualizar `PRD_1.md`, `BRD_2.md`, `Modelagem_Banco_Dados_MVP.md`, `Arquitetura_Laravel_MVP.md`, `Mapa_Telas_Navegacao_MVP.md` e `Planejamento_Desenvolvimento_MVP.md`. Reconciliar a orientação de navegação no `AGENTS.md` mantendo as demais salvaguardas.
- Informar o que foi executado, o que ficou pendente, como reproduzir o teste prioritário e quais decisões ainda dependem da SEND. A entrega para homologação não equivale a autorização de implantação.

## 11. Referências de produto

- Aprovação do conceito de Atendimento, das cinco abas e dos seis blocos, seguida da aprovação da refatoração incremental em 21/12/2026. A seção 2 descreve a tela e os estados necessários sem depender do protótipo.
- Pares de proposta e OS enviados pela SEND em 21/12/2026, referências JUNTU 14757, TECNOCRYO 14756 e CPL 14744. Os três pares têm numeração comum. A condição geral de revisão por necessidade de manutenção fundamenta o teste de mudança de escopo.
- Diretrizes de UX 2.1 e 2.2, edição em tabela, envio manual de propostas DEV-INT-02 e requisitos do repositório indicados nas seções 1 e 7.
