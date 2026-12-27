# Mapa de telas e navegação — Gestão de Serviços de Inspeção e Certificados

**Base v0.3 de 17/12/2026** · Revisão documental de 24/12/2026 · Mapa das superfícies implementadas e critérios de experiência. As evidências são locais.

[Índice](../README.md) · [Módulos](../modulos/README.md) · [Implementação local](../planejamento/estado-atual.md) · [Pendências e decisões](../planejamento/pendencias.md)

[Atendimento centralizado](#atendimento-centralizado) · [Menus](#3-superfícies-e-menus) · [Rotas](#4-inventário-de-telas-internas) · [Cadastros](#6-clientes-e-equipamentos) · [Configurações](#11-configurações-e-administração) · [Critérios de aceite](#12-critérios-de-aceite-de-ux-e-segurança)

## Execução e documentos no Atendimento

**D01–D10 · 24/12/2026.** [Execução e Certificados e laudos no Atendimento](../modulos/atendimento/SEND-PRD-Atendimento-Execucao-Certificados-v1.0.md) mantém a ficha técnica em Execução e o editor em Certificados e laudos. O menu conta as ocorrências a elaborar. Documentos e a central continuam entradas independentes. Especificações técnicas volta à tela de origem. A fila distingue a devolução à equipe da correção solicitada pelo conferente.

**CER-01 · 27/12/2026.** Abrir o documento pelo número. Abaixo dele ficam a OS ou a identificação do acervo, a revisão e a data de execução, emissão do acervo ou publicação, conforme a lista. A situação agrupa estado, disponibilidade no portal quando aplicável e classificação. Quando o espaço diminui, exibir o equipamento junto ao cliente. No celular, empilhar as informações e manter a seleção e o menu de ações na linha.

**CER-01 · [Etiqueta de calibração](../modulos/certificados/etiqueta-de-calibracao.md).** Em Todos os certificados e Certificados publicados, **Ações → Imprimir etiqueta** abre a prévia em `/certificates/{record}/label/{revision}` com os IDs internos do documento e da revisão vigente. Usar **Baixar PDF da etiqueta** para gerar a prova individual. O retorno mantém lista, filtros, pesquisa e página. A visibilidade exige consulta ao certificado interno e `certificates.print_label` na categoria Certificados.

**CER-01 · Filtros e acessos.** Em Todos os certificados, Situação reúne o estado da revisão e a disponibilidade da publicação vigente no portal. Em Filtros, escolha Cliente por nome, Origem, Situação e, se necessário, publicações vigentes do SEND nos últimos 30 dias. Aplique os filtros antes de selecionar os certificados de um único cliente para adicionar ou remover acessos.

**CER-01 · Enviar para o cliente.** Em Certificados → Todos os certificados → Ações → Enviar para o cliente, escolha E-mail (padrão), WhatsApp via Chait ou ambos. Selecione os destinatários de cada canal e confirme os números. Sem telefone elegível, o formulário explica os requisitos e oferece o cadastro do cliente a quem tem acesso.

**CER-01 · Acervo importado.** Em Certificados, **Importar certificado existente** abre o painel lateral com prévia local, identificação, cliente, próxima calibração opcional e equipamento com atalho **Cadastrar novo equipamento**. Após escolher o cliente, selecionar uma **Unidade ou instalação** ativa ou usar **Cadastrar unidade ou instalação**. O campo é opcional. Em **Contatos autorizados**, **Cadastrar contato** pede nome, e-mail e WhatsApp opcional. **Salvar e selecionar** acrescenta a pessoa aos contatos já escolhidos. Mostrar quem aguarda ativação e renovar a confirmação quando os destinatários mudarem. E-mail e WhatsApp começam desligados. Exibir destinos automáticos, primeiro telefone marcado e escolha de números adicionais quando houver. Explicar quem ficará sem aviso. O WhatsApp aceita consentimento externo confirmado. Informar o limite de 10 MB e a preservação do original. Aceitar PDFs com índice comprimido no mesmo campo. Diferenciar leitor indisponível de PDF inválido e preservar o QR. Antes do PDF, **Baixar QR Code** e **Copiar link** usam a reserva do painel. O filtro Origem separa o acervo. **Ver acervo** identifica a unidade e lista revisões, próxima calibração informada, autoria, PDFs e o PNG de cada revisão que tem link. **Vincular equipamento** complementa o vínculo. [Comportamento das revisões](../modulos/certificados/SEND-PRD-Importacao-de-Certificados-v1.0.md#4-revisões-sem-duplicidade).

**Execução de serviços · 24/12/2026.** Atendimento → Execução → Tabela de serviços → Iniciar serviço → Ficha individual. Exibir serviço, equipamento, status, responsável e ação por linha. Oferecer vínculo independente ou seleção no início. A ação global abre a lista. Preservar pesquisa, situação, responsável e página no retorno. Equipamentos sem serviço permanecem em Equipamentos. No celular, empilhar as células da linha. [Telas e roteiro](../evidencias/Execucao-tabela/README.md).

## Orientação por perfil · 23/12/2026

Em **Visão geral**, as pendências prioritárias indicam a fila de destino. Na ficha, **Fluxo** diferencia a etapa atual das anteriores e futuras. **Entender o fluxo** abre a explicação. A sequência apresentada depende das áreas que o perfil pode consultar.

Em **Equipamentos e serviços → Adicionar serviço**, escolha o serviço ou registre um relato na solicitação. Use **Salvar item** para gravar a linha e **Ações → Vincular equipamentos** para preencher as vagas contratadas.

Em **Execução**, o plano liberado separa quantidade e instruções de cada serviço. No celular, o certificado apresenta as abas em duas colunas. Equipe indica a rolagem lateral da tabela. Na [Auditoria](../evidencias/Auditoria/README.md), os dados de cada evento ficam empilhados no celular. O portal identifica serviço, emissão e equipamento nos cartões de certificados. Consulte as [capturas por perfil](../evidencias/UX-por-perfil/README.md).

## Atendimento centralizado

### Lista e acesso à ficha

Em **Comercial → Atendimentos**, pesquisar por número, cliente, TAG ou série. A lista prioriza a atualização mais recente. Mostra número, cliente, quantidade solicitada, etapa, pendência, responsável e atualização. No celular, parte do resumo acompanha o nome do cliente.

Os filtros de abertura e responsável aparecem na lista. Os demais dependem do [acesso aos documentos](../../app/Services/ServiceCases/CaseAccess.php).

| Acesso | Filtros disponíveis |
|---|---|
| Solicitação | Rascunho, Concluída e Cancelada. Os estados anteriores Aguardando proposta, Vinculada e Convertida contam como Concluída na ficha. |
| Solicitação e proposta | **Fila de solicitações** com Pendentes e Aguardando proposta. Essa última opção aponta a tarefa do comercial depois da conclusão da solicitação. |
| Proposta | Situação comercial da proposta. |
| OS | Situação operacional. A opção **A liberar** requer acesso aos rascunhos. Para quem não tem esse acesso, a OS aparece a partir da revisão liberada. |
| Conciliação de OS | **Divergências pendentes**. |
| Comercial ou planejamento | **Com revisão pendente**, segundo o documento autorizado. |

A [lista de Atendimentos](../../app/Filament/Resources/ServiceCaseResource.php) da prévia Atlas omite OS diretas legadas. O filtro vale apenas para a tabela. Ao abrir um certificado da fila, a ficha vinculada continua acessível conforme as permissões de consulta da OS e do atendimento. Não generalizar o filtro para outras empresas.

### Consulta, edição e avanço

Nas demais áreas da ficha, fora de **Resumo**, o [cabeçalho](../../resources/views/filament/service-cases/heading.blade.php) agrupa o número e um selo com o documento e seu status. O selo pode descer uma linha no celular. O nome do cliente vem abaixo, com o rótulo **Cliente**. Em **Proposta → Informações**, o primeiro cartão é **Dados da proposta**. **Aberto em** e **Aberto por** ficam em **Atendimento → Resumo**.

A ficha mostra o status do documento mais avançado que o perfil pode consultar. A OS tem prioridade sobre a proposta e a proposta sobre a solicitação. O Atendimento não tem status, cancelamento ou conclusão próprios. A [barra de avanço](../produto/Catalogo_de_Status.md#barra-de-avanço-do-atendimento) fica entre os dados gerais e o conteúdo da ficha. Exibe um indicador colorido, a etapa e uma ação principal quando autorizada. Abaixo do título, uma orientação explica a ação disponível ou informa o impedimento. No celular, o botão ocupa uma linha própria. Em **Fluxo**, a ação fica no cartão atual. Os editores dedicados conservam o indicador junto ao título. Por exemplo, **Atendimento #14757** pode indicar **Solicitação em rascunho**. Registros encerrados ficam disponíveis para consulta.

Ao abrir a ficha, **Voltar aos atendimentos** recupera a lista com pesquisa, filtros, ordenação e página. A lateral passa a mostrar **Atendimento #número** e as áreas autorizadas na ordem Fluxo, Atendimento (Resumo e Cliente), Equipamentos e serviços (submenus laterais Serviços e Equipamentos), Proposta, Ordem de serviço (Informações e Visualizar), Execução, Certificados, Documentos e Histórico. As ações ficam no conteúdo da aba. A ficha concentra as ações da solicitação sem atalhos para a consulta anterior.

**Fluxo** continua como entrada da ficha. **Atendimento** abre **Resumo** (`?aba=atendimento`) e revela a segunda opção **Cliente** (`?aba=cliente`) conforme permissão. O resumo mostra quantidades e um atalho para os itens. Distingue equipamentos identificados, contados uma vez por ativo, das quantidades por tipo. Com a proposta, apresenta situação, validade e total. Durante revisões, separa o valor em elaboração do último aceite. Com a OS, apresenta responsável, entrega prevista, execução, certificados publicados e equipamentos a devolver, conforme a etapa e o acesso. Observações gerais aparecem quando preenchidas.

**Atendimento → Cliente** exige acesso ao atendimento e a permissão `customers.manage` em **Cadastros**. A seção **Dados cadastrais** reúne identificação, situação, telefones, e-mail, endereço principal e observações. As tabelas de contatos e unidades adicionais mostram a contagem no título e um registro por linha. Destacar o solicitante e o local da ficha. No celular, empilhar os campos de cada linha.

**Ver** abre um modal de consulta do registro, com os canais de contato e demais dados preenchidos. **Adicionar** e **Editar** usam os formulários de Clientes em painéis laterais. Ao salvar, atualizar os dados na mesma aba. A alteração vale para o cadastro compartilhado. Preservar o cliente, o solicitante e o local selecionados no pedido e os documentos já emitidos.

Em **Novo atendimento** por solicitação, **Dados do cliente** começa com o seletor de cliente e o cadastro rápido autorizado. Selecionar um cliente revela solicitante e unidade ou instalação no mesmo bloco e abre **Informações do atendimento** com **Modalidade de atendimento** e observações gerais. Os botões **Externo** (Nas instalações do cliente) e **Laboratório** (Nas instalações permanentes) mostram o local do serviço. Laboratório começa selecionado. Um novo clique na opção ativa limpa a escolha. **Salvar e ir para Equipamentos e serviços** grava o rascunho, atribui o número e abre a aba **Equipamentos e serviços** vazia, com **Adicionar serviço**. O encaminhamento ao comercial exige um item salvo (ATD-02, CA-ATD-02/03).

**Solicitante** é obrigatório na abertura por solicitação. Com um único contato ativo, o campo já vem preenchido. Com vários, o campo mostra **Selecione o solicitante**. Sem contatos ativos, mostra **Nenhum contato ativo** e oferece **Cadastrar novo contato** a quem tem permissão. Confirmar a troca de cliente limpa a unidade e recalcula a seleção. Cancelar a troca mantém o solicitante atual.

**Atendimento → Resumo** abre em consulta. O cabeçalho identifica número e cliente. A barra reúne a etapa e a próxima ação autorizada, sem repetir o selo nessa página. **Informações do atendimento** mostra solicitante, local e modalidade disponíveis, data e autor da abertura. O menu de três pontos mantém o cancelamento autorizado. **Editar** abre um painel à direita para ajustar solicitante, unidade ou instalação e modalidade. No rascunho da solicitação, o bloco **Observações gerais** tem atalho próprio mesmo sem texto. Ele abre o mesmo painel com foco nas observações. Depois do encaminhamento, as observações registradas ficam em consulta. Com proposta, o painel preserva a confirmação de revisão quando aplicável. No cartão **Serviços**, **Editar serviços** leva à lista, onde **Ações → Editar** abre o item. O atalho indica **Gerenciar serviços** quando a lista editável está vazia e **Ver serviços** quando há apenas consulta. O cliente permanece fixo. **Solicitante** é obrigatório. Se faltar um contato ativo do cliente, orientar a seleção ou o cadastro autorizado junto ao campo e manter os demais dados preenchidos. Unidade ou instalação, modalidade padrão e observações continuam editáveis. Na solicitação, **Salvar** mantém a etapa. **Cancelar**, fechar e Escape confirmam o descarte se houver alterações. Omitir **Data desejada pelo cliente** também na consulta. Preservar valores anteriores. Ao navegar com mudanças pendentes, confirmar o descarte (CA-ATD-03, UX-16).

**Permissão de cancelamento (ATD-06).** Em **Equipe e permissões → Perfis → Solicitações**, selecionar **Consultar solicitações de clientes** e **Cancelar solicitações de clientes**. A [política](../../app/Policies/CustomerRequestPolicy.php) exige ambas para o rascunho nos dois fluxos. Na ficha, a ação requer acesso à ficha, alterações permitidas e ausência de proposta ou OS. O cancelamento da OS usa [permissão própria](../../app/Policies/WorkOrderPolicy.php) (`work_orders.cancel`) para OS em **Aguardando abertura**, liberada ou em execução.

O motivo do cancelamento aparece quando informado. **Encaminhar ao comercial** e **Iniciar proposta** aparecem na barra conforme a etapa. **Cancelar solicitação** fica no menu de três pontos do rascunho e exige justificativa. O botão fica desabilitado durante pendências de devolução. A aba **Ordem de serviço** tem seu próprio menu **Cancelar OS**, com permissão e justificativa independentes. A aba **Equipamentos** continua disponível para devolver os equipamentos. A conclusão da OS aparece automaticamente na ficha. Em **Documentos**, o bloco **Anexos da solicitação** lista os arquivos privados da solicitação autorizada e permite baixar pelo nome do arquivo. Em rascunho editável, **Anexar arquivo** abre um painel lateral para JPEG, PNG ou PDF de até 10 MB.

### Fluxo, recebimentos e certificados

**Fluxo** (`?aba=fluxo`) é a primeira aba. Abre ao selecionar uma ficha na lista ou quando a aba solicitada é inválida ou indisponível. Mostra a etapa atual e os indicadores disponíveis. Depois do encaminhamento, o comercial vê **Solicitação concluída** antes de **Aguardando proposta**. Links autorizados continuam abrindo diretamente a aba indicada. Em telas largas, seguir as setas em linhas alternadas de três cartões. No celular, ler de cima para baixo. O ícone, o título e a marcação da etapa atual complementam as cores. Quando há mais de dez marcos anteriores, o primeiro cartão permite expandir os mais antigos. Os blocos de equipamentos, documentos e pendências oferecem atalhos conforme o perfil. A consulta detalhada fica em **Histórico** no menu lateral.

**Equipamentos e serviços → Equipamentos** (`?aba=itens&subaba=recebimento`, também acessível pelo endereço anterior `?aba=recebimento`) lista uma vez cada equipamento identificado, vinculado ou recebido no atendimento. Pesquisa por código, nome, TAG e série e filtro por situação incluem **Não recebido**. Essa situação aparece até a primeira entrada física, sem data de movimentação. **Ações → Receber** abre o painel com o equipamento selecionado. **Adicionar equipamento** oferece **Adicionar e receber** para uma entrega física e **Apenas adicionar** para identificação, conforme o perfil. Ambas permitem seleção e cadastro rápido. O recebimento mantém o vínculo opcional com serviços. Na proposta direta sem solicitação, **Iniciar recebimento** continua necessário antes da primeira entrada. Depois de uma entrada, a situação reflete a última movimentação. No menu da linha, usar **Conferir condição**, **Liberar para devolução**, **Registrar devolução** ou **Histórico**, conforme a situação e a permissão.

A lista **Equipamentos** abre por padrão. **Recibos de entrega** (`custodia=recibos`) lista a data de emissão, o total e as ações **Visualizar PDF** e **Baixar PDF**. **Emitir recibo** (`custodia=emitir`) abre a seleção paginada com todas as entradas disponíveis marcadas. Buscar ou paginar mantém a seleção. Se o PDF falhar, a lista exibe **Tentar novamente** para os mesmos itens.

**Certificados e laudos** (`?aba=certificados`) fica entre Execução e Documentos quando a OS e os certificados estão acessíveis. Buscar equipamento ou serviço, consultar impedimentos, escolher **Elaborar** ou abrir o documento. As ações técnicas usam a página do certificado com retorno à aba de origem. A central global permanece em Operações.

**CER-01 → editor.** Na ficha, **Continuar edição** abre o formulário de quem elabora e **Visualizar certificado** abre os dados para consulta. O atalho **Visualizar** abre a folha HTML do rascunho nativo. Para arquivos importados ou já gerados, o atalho do PDF abre a revisão indicada dentro do editor. Ao escolher um serviço pela ficha ou pela central, a lateral passa a mostrar as [seções do documento selecionado](../modulos/atendimento/SEND-PRD-Atendimento-Execucao-Certificados-v1.0.md#editor-por-serviço--cer-01-e-cer-02). O atalho de retorno à ficha depende de acesso à OS e ao Atendimento. O botão no formulário retorna à fila ou lista de origem com a pesquisa, os filtros e a página. Sem ficha acessível, manter o editor independente. [Verificação local](../evidencias/Atendimento-documentos/editor-por-servico.md).

### Itens e planejamento

**Equipamentos e serviços** (`?aba=itens`) abre a tabela compacta **Serviços**. O mesmo título identifica o cartão no resumo do atendimento, na proposta e na OS. **Ver detalhes** abre um modal de leitura por item com identificação, quantidade, classificação, modalidade, local previsto, instruções e observações registradas. A ação aparece na tabela e no resumo da OS. Ao fechar, retomar o foco no botão da linha. A tabela mostra a quantidade e, para quem tem acesso comercial, o valor unitário ou negociado e o total. Para alterar esses dados, usar **Ações → Editar**. O painel lateral reúne os campos e a prévia do total. A linha exibe os dados salvos até concluir **Salvar item**. **Excluir** fica separado no fim do menu e exige confirmação. Ações e campos respeitam a etapa e as permissões. As ações ficam fixas à direita em telas estreitas.

**Encaminhar ao comercial** exige cliente ativo, solicitante ativo desse cliente e pelo menos um item salvo. A confirmação conclui a solicitação e preserva seus dados, itens e anexos para consulta. Os ajustes seguintes são feitos na proposta. Para negociar o preço, primeiro defina o serviço em **Ações → Editar**. O equipamento identificado tem quantidade fixa em 1.

Em **Ordem de serviço → Informações**, **Acompanhamento interno** abre o painel do responsável e da previsão de entrega da equipe. Para a OS liberada, **Revisar planejamento** indica quais campos são impressos. Ao salvar a primeira alteração documental ou ampliar o impacto para a OS, um modal mostra o que mudou e permite confirmar ou continuar editando. A exclusão incorpora o aviso ao mesmo modal. Na ficha, **Ver alterações** permite conferir a pendência antes de preparar a revisão.

Os editores vinculados de solicitante, condições comerciais e planejamento mantêm a tabela na aba **Equipamentos e serviços**. Links antigos de edição com `?aba=itens` levam à aba da ficha. O ajuste de planejamento da OS liberada usa o painel lateral da aba **Ordem de serviço**.

### Proposta e ordem de serviço

No menu lateral da ficha, **Proposta** reúne até quatro páginas. **Informações** (`?aba=proposta&subaba=informacoes`) reúne os dados para preparar o documento. **Visualizar** (`?aba=proposta&subaba=visualizar`) mostra a folha salva. Após a emissão, **Enviar ao cliente** (`?aba=proposta&subaba=enviar`) aparece para quem pode compartilhar ou consultar envios. **Resposta do cliente** (`?aba=proposta&subaba=resposta`) mostra a revisão emitida vigente e sua decisão. Manter o submenu aberto enquanto a área estiver ativa, indicar a página atual e omitir a edição quando o perfil só puder consultar. No celular, usar a mesma navegação no menu recolhível. Antes da criação, mostrar somente a entrada principal.

**Enviar ao cliente** abre uma página com **Proposta emitida**, **Enviar ao cliente** e **Histórico de envios**, conforme as permissões. A revisão emitida mantém o PDF original, o valor e a validade. Cada canal selecionado revela seus destinatários e, quando permitido, a mensagem editável. **Conferir envio** mostra a prévia por destino em uma confirmação com opção de voltar e editar. O histórico mostra situação, responsável, data, canal e destino, com detalhes e reenvio individual. A emissão e a cópia do link preservam o registro manual da resposta, mesmo sem envio pelo sistema.

Nos [destinos manuais](../modulos/integracoes/DEV-INT-02-envio-de-propostas.md#rf-com-03--escolher-destinatários), mostrar **Tipo** apenas para escolher entre **Para** e **Cópia visível** em um novo e-mail. WhatsApp e reenvios individuais usam **Para**. A confirmação do destino continua obrigatória.

**Registrar resposta** abre a página da ficha com os cartões **Proposta enviada** e **Resposta do cliente**. O primeiro identifica a revisão e abre o PDF original em outra aba ou para download. Indicar se há alterações em elaboração. O segundo permite selecionar **Aprovada** ou **Recusada**, identificar quem respondeu, quando, por qual meio e informar referência ou anexar comprovante. Em caso de vencimento, disponibilizar apenas **Recusada**. **Cancelar** volta a Visualizar com proteção de alterações pendentes.

Após o registro, mostrar a resposta em consulta com acesso autorizado ao comprovante e à OS ou à preparação de revisão. O perfil comercial sem permissão de registro pode consultar. Preservar a navegação anterior para empresas sem a ficha centralizada.

| Bloco | Onde editar |
|---|---|
| Dados do atendimento | **Atendimento → Resumo**. O cliente permanece vinculado à ficha. Ajustar solicitante, unidade ou instalação e modalidade padrão. |
| Serviços | **Serviços**. Exibir até três itens com quantidade e total na proposta. Se houver mais, mostrar a quantidade e o acesso à lista completa. |
| Dados da proposta | **Informações**. Data e nome de quem fez a análise crítica. |
| Condições comerciais | **Informações**. Prazo de entrega, condições de pagamento e validade. O atalho em Atendimento abre este bloco. |

Identificar o cliente no cabeçalho da ficha. Após os campos essenciais, mostrar o resumo de **Serviços** e logo abaixo o **Resumo financeiro** com subtotal, descontos e valor total de todos os itens.

A faixa de pendências do rascunho acompanha as datas, prazo, pagamento, condições técnicas e gerais. As datas consideram o dia na empresa. Cada pendência leva ao campo ou à área responsável. A faixa também sinaliza itens que exigem revisão. Sem pendências, indicar **Proposta pronta para conferência**. A emissão efetiva continua exigindo a confirmação em **Visualizar** e todas as validações do servidor.

Abaixo dos totais, oferecer cinco cartões recolhíveis. Abrir as condições técnicas e gerais que estiverem vazias e destacar **Preenchimento obrigatório**. Nos textos preenchidos, comparar o conteúdo com o padrão atual da empresa e indicar **Padrão da empresa** ou **Personalizado**. Manter **Responsabilidades das partes**, **Condições comerciais adicionais** e **Observações** recolhidos, com indicador **Opcional** ou **Preenchido**. Mostrar o conteúdo quando houver erro de validação. Os adicionais reúnem **Ordem de compra do cliente**, **Transporte/frete**, **Instruções de faturamento** e **Outras condições comerciais**.

**Outras condições comerciais** é opcional. A dica explica que o cliente verá as condições negociadas, como descontos condicionais e cobranças extras.

**Instruções de faturamento** é opcional. O ícone de informação orienta sobre a emissão da nota fiscal e os dados da empresa responsável pelo faturamento. A dica avisa que o cliente verá o texto preenchido na proposta. A prévia e o PDF exibem esse conteúdo logo abaixo do pagamento e da validade.

Prazo de entrega, pagamento e validade continuam obrigatórios para gerar a proposta. Sem validade, permitir salvar e visualizar o rascunho. Desabilitar a emissão e indicar onde preencher a data. As observações ficam em bloco próprio após as condições comerciais.

Exibir **Condições técnicas para realização dos serviços** e **Condições gerais** com os mesmos títulos da visualização. Os dois textos vêm da empresa na criação e podem ser personalizados por proposta. Exigir ambos para emitir. A equipe pode salvar e visualizar o rascunho com os textos em branco.

Para recuperar o modelo, usar **Restaurar padrão** no cartão correspondente. Confirmar **Substituir texto** troca o conteúdo daquele campo pelo padrão atual da empresa. Cancelar preserva a edição. O usuário salva o rascunho para gravar a mudança. Sem modelo, manter o texto e orientar o preenchimento manual. Para quem tem `company.manage`, o atalho **Padrões da proposta** em cada cartão de texto abre a página específica em nova aba.

Para ajustar solicitante, local ou modalidade, abrir **Atendimento → Resumo** e usar **Editar** em **Informações do atendimento**. A proposta não repete essas informações nem o atalho de edição. Para itens, usar **Editar** no resumo de **Serviços**. Se houver alterações, oferecer **Salvar e continuar**, **Descartar alterações** ou **Continuar editando**. Escape mantém os valores. Nos dois percursos, **Salvar e voltar à proposta** retorna a **Informações** com dados e totais atualizados. Em **Resumo**, **Visualizar** abre a prévia da proposta.

Ao acessar **Equipamentos e serviços** pela proposta, usar **Ações → Editar**. No painel lateral, **Salvar item** permite continuar na tabela e **Salvar e voltar à proposta** retorna às informações comerciais. Se a validação falhar, manter o painel aberto e os valores digitados, destacar o campo e apresentar o primeiro erro em uma única notificação flutuante persistente. Fechar a notificação ao salvar com sucesso ou encerrar a edição. Em telas amplas, manter **Cancelar** à esquerda e agrupar as ações de salvar à direita. Em telas estreitas, posicionar **Cancelar** e **Salvar item** lado a lado e destacar **Salvar e voltar à proposta** em uma linha inteira abaixo.

Antes da criação, **Proposta** mostra apenas a barra da etapa e uma orientação sobre o encaminhamento ou o início da proposta, inclusive nos links diretos para **Informações** e **Visualizar**. **Iniciar proposta** cria o rascunho com os dados disponíveis e abre **Proposta → Informações**. Ela abre durante a preparação e a revisão. **Visualizar** (`subaba=visualizar`) abre após a emissão e em modo de consulta. As duas páginas usam a largura disponível da ficha. A prévia ocupa toda a largura útil da ficha, com escala proporcional à folha A4 e sem limite fixo em telas grandes. Com edição pendente, a troca para a folha exige salvar ou descartar. **Continuar editando** e Escape mantêm o formulário. **Gerar proposta** segue as etapas de preparação e emissão conforme a situação do atendimento e as permissões. A consulta das revisões preservadas continua em **Documentos**.

Em **Proposta → Informações → Dados da proposta**, o campo **Analisado criticamente por** começa com o nome de quem iniciou a proposta. Permite digitar outro nome ou apagar o conteúdo. **Visualizar** e o PDF usam o texto salvo. O bloco **Análise crítica** da ficha mostra o nome ou “Não informado”.

A [folha comercial](../../app/Filament/Support/CaseProposalSheet.php) e o [PDF v8](../../resources/views/pdf/proposal-v8.blade.php) compartilham a apresentação [FM-COM-001](../../resources/views/pdf/proposal-page-v7.blade.php). A faixa **FM-COM-001** mostra a revisão comercial da proposta, começando em **Rev. 00**, sem duplicar o número junto ao título. A prévia e o PDF medem as linhas de itens, as condições e a autorização antes de completar a tabela com linhas em branco. Se necessário, reduzem os espaços reservados sem diminuir a fonte. Os itens reais podem ultrapassar doze linhas quando couberem na folha. O indicador **Folha** informa a página atual e o total de páginas, inclusive quando um texto longo ocupa folhas adicionais. Sem mudanças comerciais pendentes, a consulta dessa versão emitida usa os dados preservados na revisão. O [cenário de conferência](../../tests/Feature/Proposals/ProposalSheetTest.php) compara a folha, o PDF e o compartilhamento após alterar o cadastro do cliente e o preço sugerido. A prévia de rascunho permanece identificada. A versão emitida sai sem marca de demonstração.

**Imprimir OS.** Em **Atendimentos → Ordem de serviço**, o botão ao lado de **Ampliar** abre a folha operacional em nova aba e aciona a impressão nativa após a paginação. A página oferece nova tentativa se o diálogo for fechado. A via identifica revisão e estado, omite preços e controles do painel e permanece disponível com PDF pendente. Exigir acesso de consulta à ficha e à OS, revisão liberada vigente e OS não cancelada. O download do arquivo preservado continua em **Documentos**.

Em **Ordem de serviço** (`?aba=os`), antes da criação, manter a barra da etapa e explicar que o registro do aceite cria a OS em **Aguardando abertura**. A folha A4 e seus controles aparecem a partir desse momento. A prévia usa a mesma largura da proposta. **Ampliar** permite examinar detalhes da OS e **Ajustar à largura** restaura a escala proporcional à área disponível. A consulta mantém a OS na fila. **Abrir OS** confirma a coordenação e abre **Informações** para editar o planejamento. A lista permite filtrar **Aguardando abertura** e **Em planejamento** separadamente. Com o rascunho apto, **Liberar OS** na barra abre a folha e nela solicita confirmação. A ficha mantém a versão liberada como referência mesmo durante a preparação de uma revisão posterior. O submenu acompanha a seleção da ficha.

| Destino na área Ordem de serviço | Comportamento |
| --- | --- |
| Informações (`subaba=informacoes`) | Abre por padrão no rascunho com pendência. Exibe os campos de planejamento para quem pode editar e a consulta para os demais. **Ver itens** leva a Equipamentos e serviços. Salvar rascunho e Cancelar retornam a Visualizar. |
| Visualizar (`subaba=visualizar`) | Abre por padrão com plano apto, liberado, concluído ou cancelado. A confirmação de liberação inicial só ocorre nesta página. |
| Links anteriores | Com ficha visível e centralização ativa, a consulta genérica abre Visualizar, e o editor autorizado abre Informações. Preservar o destino de `aba=itens`. **Execução → Visitas e pendências** abre as operações da OS liberada com retorno à ficha. |

Em **Informações**, o planejamento não repete o solicitante de **Atendimento → Resumo**. A OS vinculada à proposta também omite o escopo e as responsabilidades das partes, inclusive na consulta. A OS direta antiga preserva seu escopo e o histórico. Sem aceite, a liberação inicial fica bloqueada. Em **Visualizar**, a análise crítica identifica quem analisou a revisão aprovada aplicada à OS. A folha liberada conserva o nome registrado na liberação.

O [local previsto por item](../evidencias/DEV-ATD/README.md#local-previsto-por-item-na-os) aparece no cartão **Serviços**, tanto no resumo da OS como na lista completa da ficha com OS. Exibir **Laboratório** ou **Externo** com a unidade escolhida no item ou herdada. Para serviço em campo sem unidade, indicar **Externo · Local a definir**. Omitir os controles gerais de modalidade e local em **Informações**. Manter os controles de revisão ao alterar um item após a emissão da proposta.

[Capturas e verificações da OS](../evidencias/DEV-ATD/README.md#planejamento-e-análise-crítica-da-os)

Os editores de solicitação, proposta e OS que pertencem à ficha usam a mesma lateral com a aba de origem em destaque. Salvar e Cancelar permanecem nos editores dedicados. O menu recolhível do Filament atende ao celular e ao tablet. Preservar UX-16 ao mudar de área ou voltar à lista e manter o menu da empresa fora desse contexto.

### Abertura e inclusão de itens

Na lista, **Novo atendimento** abre o pedido para quem pode cadastrar solicitações. Se a pessoa puder criar propostas e não puder cadastrar solicitações, o mesmo botão abre o formulário comercial. Sem nenhuma dessas permissões, o botão fica oculto. O atalho separado **Proposta direta** foi removido. Não oferecer criação direta da OS, vínculo manual ou a seção **Política comercial** em **Configurações → Empresa**.

Na aba **Itens**, o painel da solicitação, da proposta e da OS mostra um cadeado no campo **Modalidade** quando o catálogo restringe a execução. A mensagem informa se o serviço é exclusivo de laboratório ou de campo. Quando o serviço admite ambos, o seletor permite usar o padrão ou escolher a modalidade do item.

Fora da ficha de Atendimento, em **Itens solicitados**, o primeiro bloco reúne cliente e modalidade. A criação da solicitação usa os mesmos botões de **Novo atendimento**. A edição mantém o seletor **Modalidade padrão**. Cada linha mostra o equipamento ou relato, serviço, modalidade e origem da escolha. Quantidade e valor negociado continuam acessíveis na linha quando permitido. **Editar** abre o painel lateral com a identificação, dados técnicos e instruções. A consulta preserva os dados informados. O tipo original permanece protegido na precificação. Nos formulários de solicitação, proposta e planejamento da OS, o menu **Ações** reúne **Editar** e **Excluir** quando as duas opções estão disponíveis. A exclusão pede confirmação e só é gravada ao salvar o formulário. Quando só couber editar, manter o botão **Editar** direto.

Em **Equipamentos**, o contador de cada ativo expande os serviços associados. **Ações → Vincular serviço** abre um painel com as opções compatíveis e o saldo. O perfil que pode apenas editar o pedido ou a proposta acessa a identificação sem receber acesso às movimentações ou aos recibos.

Em **Serviços**, a coluna **Equipamentos** mostra o total vinculado sobre a quantidade contratada. Na tabela editável, o contador indica o progresso. No menu **Ações**, escolher **Vincular equipamentos**, **Gerenciar vínculos** ou **Ver equipamentos**, conforme o saldo e o acesso. Fora da edição, o acesso disponível permanece junto ao contador. Os textos de ajuda explicam o contador e diferenciam a identificação e o recebimento físico. A URL anterior com `subaba=vinculos` abre a lista de serviços.

Em **Equipamentos do serviço**, **Cadastrar novo equipamento** aparece abaixo da busca quando há saldo e autorização. Ao confirmar o cadastro, o painel volta com o novo equipamento selecionado junto aos anteriores. **Salvar vínculos** associa a seleção ao serviço. O recebimento físico continua separado.

Na ficha, **Adicionar serviço** abre o painel da solicitação ou da proposta. Exibir a TAG no seletor de equipamento do cliente quando cadastrada. O item não tem campo de TAG próprio. Exibir primeiro o serviço. **Identificar depois** mantém o catálogo ativo completo. **Por tipo** ou **Equipamento do cliente** filtra depois de informar o tipo ou o equipamento. Sugerir o único tipo específico apenas se a identificação na execução for obrigatória. A quantidade comercial determina o limite de equipamentos por linha. Em **Equipamentos**, os vínculos são opcionais. A aba **Execução** mantém o registro técnico e a identificação em campo. [Critérios AC01 a AC13](../modulos/atendimento/SEND-PRD-Servicos-e-Equipamentos-v1.0.md#9-critérios-de-aceite)

Abaixo de **Serviço**, consultar **Classificação prevista** na solicitação e no plano da OS. No rascunho comercial, o campo é obrigatório ao salvar o item. Herdar o padrão do serviço quando disponível e permitir **Acreditado**, **Não acreditado** ou **Não aplicável**. O painel indica a sugestão da classe e se o unitário é manual ou automático. Ao mudar de classe com preço manual, escolher **Manter valor negociado**, **Usar preço sugerido** quando disponível ou informar um valor novo. **Salvar item** grava na ficha. A confirmação técnica continua em **Execução → Situação do serviço → Acreditação do serviço**. Se faltar a classificação, manter o painel aberto com aviso e preservar os valores digitados. Resolver todas as pendências antes de emitir. O cliente recebe a classificação e o valor contratado. A sugestão e a origem do valor ficam internas. [Critérios de preços por classificação](../modulos/comercial/SEND-PRD-Precos-por-Classificacao-v1.0.md) · [Evidência local](../evidencias/Precos-por-classificacao/README.md)

### Cadastros rápidos e localização

Na aba **Equipamentos e serviços** do atendimento aberto por solicitação, **Adicionar serviço** e **Editar** exibem **Cadastrar equipamento do cliente** abaixo de **Equipamento do cliente** para quem tem permissão. **Cadastrar e adicionar ao atendimento** cria o equipamento para o cliente da ficha e o identifica no atendimento. Descartar o item preserva essa identificação. **Pontos de calibração** aparece com os detalhes do item. Na solicitação e na proposta, **Local solicitado para o serviço** aparece apenas em **Externo**. A primeira opção mostra a unidade com **(padrão)** ou **A definir** e restaura a herança. Selecionar uma unidade específica mostra **Definido neste item.** O atalho **Cadastrar unidade ou instalação** exige permissão de cadastro. Trocar para laboratório ou modalidade indefinida descarta o local externo do item. A localização permanente do equipamento é independente. A faixa original aparece apenas para itens antigos que já a possuíam. Para quem tem acesso comercial, **Preço sugerido** e **Valor total** aparecem lado a lado. **Observação** ocupa toda a largura na linha seguinte, com duas linhas de texto iniciais e expansão automática.

Abaixo de **Serviço**, quem pode alterar a seleção e gerenciar o catálogo vê **Cadastrar novo serviço**. O painel permite cadastrar a categoria e sugere o tipo ativo do equipamento ou o tipo indicado no item. Sem essa informação, sugerir **Todos os tipos**. Para um tipo informado, é possível incluir outros tipos ou escolher **Todos os tipos**, mantendo a compatibilidade com o item de origem. **Salvar e selecionar** devolve o serviço à linha atual. Ao descartar o cadastro, a seleção anterior permanece. Ao descartar o item depois de cadastrar o serviço, ele continua disponível no catálogo da empresa.

Quando o item ainda não tem um equipamento identificado, **Cadastrar tipo de equipamento** aparece abaixo de **Tipo de equipamento** para quem pode editar a solicitação e gerenciar tipos. O painel pede nome e descrição opcional. **Salvar e selecionar** cria um tipo ativo no catálogo da empresa e o seleciona no item. A troca mantém a confirmação existente quando há dados de equipamento a substituir. O tipo permanece disponível mesmo ao descartar o item. A configuração dos campos técnicos continua em **Tipos de Equipamentos e Instrumentos**.

O formulário **Cadastrar equipamento** também oferece **Cadastrar tipo de equipamento**. O novo tipo fica selecionado e os dados já digitados são mantidos. O cliente é o da origem autorizada. Quem tem acesso pode cadastrar uma instalação para esse cliente.

O catálogo de serviços permite incluir categoria e acrescentar tipos à seleção de compatibilidade específica. Nos formulários que começam pelo serviço, o atalho para criar tipo aparece apenas em serviços que aceitam todos os tipos. Na proposta da ficha, o tipo pode ser criado antes de escolher o serviço. A instalação pode ser cadastrada no item da proposta em campo e na nova execução em campo. Todos os atalhos exigem as permissões da origem e do cadastro.

A proposta no Atendimento e o planejamento da OS seguem o mesmo padrão de edição. A OS não exibe preços. Serviços de modalidade única prevalecem. Os demais acompanham o padrão até o operador definir uma exceção. Nos painéis da ficha, selecionar **Laboratório (padrão)** ou **Externo (padrão)** desfaz a exceção. Sem padrão cadastrado, o seletor mostra **A definir**. Nos formulários avulsos, a opção continua sendo **Usar padrão**. A modalidade registrada em itens antigos é preservada. Alterações nos rascunhos não reescrevem documentos emitidos.

### Retorno à ficha e navegação anterior

Para a empresa ativada, Comercial → Atendimentos substitui as listas de Solicitações, Propostas e Ordens de serviço. A lista `/app/{tenant}/atendimentos` conduz a `/{record}` com o parâmetro `aba`. Atendimento reúne cliente e solicitante, equipamentos e serviços, condições comerciais, informações operacionais, análise crítica e aprovação do cliente conforme etapa e acesso. Equipamentos, Execução, Certificados, Documentos e Histórico respeitam os mesmos vínculos. A ficha não exibe preços ao laboratório.

Com a ficha ativa e o vínculo autorizado, as listas anteriores redirecionam para a fila unificada. Os favoritos de registros seguem os destinos abaixo.

| Entrada anterior | Destino na ficha |
| --- | --- |
| Consulta de rascunho ou edição de solicitação | **Atendimento → Resumo**. O atalho de itens leva a **Equipamentos e serviços**. |
| Consulta de solicitação concluída, vinculada ou cancelada | **Documentos → Consultar solicitação** (`aba=documentos&subaba=solicitacao`). A consulta mostra o pedido de origem e seus anexos, inclusive depois da conversão. |
| Rascunho da proposta | **Proposta → Visualizar**. **Documentos → Em preparação** oferece a prévia PDF quando disponível. O editor geral abre **Proposta → Informações**. O atalho de solicitante e local continua no formulário específico. |
| Consulta de revisão emitida | Página da revisão selecionada, com menu do atendimento e retorno a **Documentos**. O link continua apontando para a revisão solicitada. |
| OS e execução | Consulta e planejamento usam a ficha. Em **Execuções**, os links de resumo e planejamento voltam à ficha. A página de execução preserva as contagens, quantidades por serviço, comparativo, revisões, encerramento e histórico autorizado. |

Sem a navegação centralizada, as empresas mantêm as páginas anteriores. A validação de UX-16 continua obrigatória.

[Especificação DEV-ATD](../modulos/atendimento/SEND-PRD-Atendimento-Centralizado-v1.0.md) · [Evidências e limites](../evidencias/DEV-ATD/README.md)

## 1. Objetivo e referências

Esta revisão conferiu a navegação nas [definições do painel empresarial](../../app/Providers/Filament/AppPanelProvider.php), nos Resources do Filament e nas [rotas web](../../routes/web.php). A presença de uma rota não dispensa as regras de perfil, empresa, cliente e ambiente. As capturas registram as verificações da data de cada entrega. Os wireframes e os critérios de aceite continuam como referência de produto.

A unidade de navegação é a tarefa do usuário, não a tabela. Prioridade: localizar, elaborar, aprovar, publicar e entregar certificados, mantendo a flexibilidade em campo. Interface em português; código em inglês. Aplicação responsiva, sem offline. Sem módulo de padrões, motor de cálculos, dashboard avançado de vencimentos ou editor de modelos.

## 2. Sistema visual e shell

- Proposta visual: corporativa, discreta, superfícies claras, azul petróleo como primária (`#203B56`), texto `#172B3A`, fundo `#F5F7FA`, bordas `#DDE4EC`; cores semânticas reservadas aos estados. Tokens são propostas, não identidade oficial da SEND. Verificar contraste WCAG AA nos componentes e estados reais dos temas claro e escuro.
- Tipografia Inter Variable local, distribuída pelo próprio Filament 5; corpo 14–16 px, títulos 22–26 px, hierarquia consistente. Espaçamento em múltiplos de 4/8 px. Ícones acompanhados de texto quando a ação não for evidente. Sem gradientes e efeitos gratuitos.
- Desktop: sidebar recolhível (aprox. 240 px), topo com empresa/contexto ativo e perfil, breadcrumb nas páginas internas, conteúdo fluido. Troca de tenant somente se houver vínculo autorizado. Em celular, menu em drawer, cabeçalho compacto, formulários de coluna única e ações acessíveis.
- Páginas de lista: título, descrição opcional curta, ação primária no topo, busca, filtros, tabela e paginação. Formulário nunca aberto por padrão ao lado da tabela. Em listagens grandes, detalhes adicionais ficam na página do registro.
- Formulários curtos: painel lateral (largura de referência 480–640 px no desktop; tela cheia no celular). Formulários extensos, documentos, edição de linhas e fluxos técnicos: página dedicada. Evitar modais encadeados. Fechar ou salvar formulário retorna à lista com busca/filtros preservados.
- Campos com rótulos persistentes, indicação de obrigatoriedade, erro junto ao campo e resumo ao enviar quando útil. Marcar alterações não salvas; confirmar saída quando necessário; preservar entradas após erro. Não depender apenas de placeholder. Ordem de tabulação natural, foco visível, fechamento por teclado e devolução de foco ao acionador. Alvos de toque confortáveis (referência 44 px).
- Status com texto e cor: neutro para rascunho/não definido, azul para em andamento, âmbar para atenção/pendência, verde para aprovado/publicado, vermelho para cancelado/erro/impedimento. A cor não substitui o rótulo. Autenticidade e próxima intervenção são estados diferentes.
- Desempenho: paginação no servidor (25 linhas como default proposto), busca com debounce, consultas indexadas e eager loading; carregar abas pesadas sob demanda; não consultar contadores não necessários. Medir N+1 e latência. Loading local em filtros, botão em execução, skeleton na primeira carga de tabela e barra de navegação quando pertinente. Para operação longa como PDF/ZIP, exibir estado de preparação, sucesso/falha e possibilidade de tentar novamente; não inventar percentual. Evitar overlay global para cada clique; não usar loader para disfarçar lentidão. Proteger ações contra clique duplicado também no servidor. Meta preliminar a medir em ambiente representativo: feedback imediato e p95 de navegação de listas até 2 s, sem contar rede/geração longa; não é SLA contratado.
- Estados obrigatórios em cada tela: carregando, vazio inicial, nenhum resultado filtrado, erro recuperável, acesso negado, sucesso e validação de formulário. Vazio inicial orienta próximo passo permitido; nenhum resultado oferece limpar filtros. Erros não revelam IDs privados, SQL ou existência de registros de outro tenant.

### 2.1 Padrão implementado na DEV-005

- Painel Filament empresarial `app`, servido em `/app/{tenant:slug}`. A entrada do sistema encaminha ao painel, com login nativo, seletor de empresas exclusivamente autorizadas e menu de usuário. O painel administrativo global usa `/admin` e tem autenticação própria.
- A cor primária provisória é `#203B56` (azul escuro), com escala 50–950 registrada no provider oficial do painel, cinzas Slate, superfícies `#F5F7FA` e brancas, e Inter Variable local. O tema Vite utiliza a folha oficial do Filament, com ajustes localizados de densidade e espaçamento. Avatares de iniciais são gerados localmente, sem serviço externo.
- **Tema (RF-16, UX-16).** Nos painéis empresarial e administrativo, abrir o avatar no canto superior direito. O sol seleciona o tema claro, a lua seleciona o escuro e o monitor acompanha o sistema. Sem escolha salva, o tema inicial é claro. O Filament guarda a opção no navegador, compartilhada entre contas e painéis da mesma origem. O modo escuro usa superfícies Slate e tons claros de azul para realçar ações e foco. As folhas de proposta e OS conservam fundo branco. [Verificação local](../evidencias/Temas/README.md)
- Sidebar de 240 px, recolhível no desktop e drawer em celular. Na barra superior do painel empresarial, exibir apenas a logomarca da empresa ativa como identificação, com o nome da empresa no texto alternativo. Preservar a proporção e a nitidez em telas de alta densidade mantendo a caixa de até 112 × 44 px. Sem imagem disponível, mostrar SEND e o nome fantasia ou a razão social. A marca leva à página inicial em ambos os casos. No seletor lateral, manter a miniatura ou as iniciais junto ao nome. O seletor mantém o nome fantasia ou, na ausência dele, a razão social em uma linha. Quando o texto ultrapassa o espaço entre a imagem e a seta, mostrar reticências e preservar o texto integral para tecnologias assistivas. O seletor nativo lista apenas empresas autorizadas e mantém as iniciais das demais até a troca. Em telas menores, a identificação do usuário fica no menu de conta. Breadcrumbs nativos em páginas internas no desktop, título e navegação compacta no celular. O menu é reconstruído por contexto, com acesso ao backend protegido pelo middleware persistente do Livewire e Gates.
- Páginas usam título de aproximadamente 24 px, subtítulo de 14 px, ação primária à direita no desktop e abaixo do título no celular; tabelas nativas usam busca com debounce de 400 ms, filtros, paginação limitada a 10/25/50 e colunas responsivas. A amostra usa 10 linhas para homologação visual; 25 por página continua como referência para listas de negócio. O formulário curto abre lateralmente com largura de aproximadamente 576 px e ocupa a tela em celular. Formulários complexos usam página dedicada, seções, colunas responsivas e confirmação de descarte em modal do Filament. Modais de remoção exigem confirmação.
- Status sempre exibem rótulo e badge de cor. Validar carregamento inicial, skeleton nativo durante busca, ausência de dados/resultados, erro, nova tentativa, sucesso e validação. Os componentes nativos mantêm rótulos, foco visível, diálogo/modal e navegação por teclado. Os pontos de toque das ações de linha em celular têm alvo de 44 px. A validação visual foi realizada em viewport desktop e celular emulado, sem overflow horizontal no celular; uma auditoria de acessibilidade completa fica para os fluxos reais.
- Validar notificações, permissões, confirmações e descarte nas telas da operação em computador e celular.

As capturas reais de homologação estão em [Evidências DEV-005](../evidencias/DEV-005/README.md). O padrão visual foi homologado para o MVP em 17/12/2026.

### 2.2 Padrões obrigatórios de UX aprovados para todos os módulos

- A listagem é o estado padrão das telas de gerenciamento. Nunca manter formulários de cadastro ou edição permanentemente abertos junto à listagem.
- Cadastros e edições simples são apresentados em painéis laterais, acionados explicitamente.
- Formulários complexos utilizam páginas dedicadas.
- Modais centrais são reservados para confirmações e interações breves.
- Salvar um registro deve preservar os filtros e pesquisas da listagem. Fechar o painel lateral após a conclusão bem-sucedida.
- Confirmar o descarte de alterações não salvas dentro da interface, conforme [o padrão de feedback](#padronização-global-de-alertas-e-feedback-visual).
- Concentrar ações secundárias e destrutivas em menus de contexto, com confirmação de ações destrutivas. Quando operações da mesma linha estiverem distribuídas pela tabela, reuni-las em um botão **Ações**. Manter visíveis os indicadores e a consulta de detalhes. Evitar criar um menu para uma única ação direta.
- Não transformar cada tabela em item de navegação.
- Endereços, unidades e instalações permanecem no contexto do cadastro do cliente.
- Garantir feedback visual perceptível durante carregamentos e operações.

## 3. Superfícies e menus

### 3.1 Painel empresarial — `/app/{tenant}`

```text
Visão geral
Comercial
  Atendimentos
Operações
  Certificados
Cadastros
  Clientes
  Equipamentos
  Tipos de equipamentos
  Catálogo de serviços
Configurações
  Empresa
  Padrões da proposta
  Comunicações
  Numeração de documentos
  Equipe e permissões
  Auditoria
Minha conta / Sair
```

A lateral da [ficha](../../app/Filament/Support/CaseNavigation.php) substitui temporariamente o menu da empresa. Exibir apenas os destinos autorizados e omitir grupos vazios. **Equipamentos** e **Tipos de equipamentos** incluem instrumentos. As categorias ficam dentro de **Catálogo de serviços**.

| Condição | Navegação observada |
|---|---|
| Empresa sem configuração de Atendimento | Listas de Solicitações e Propostas em Comercial, Ordens de serviço e Recebimentos em Operações, conforme permissões. |
| Empresa ativada e navegação centralizada ligada | Atendimentos reúne as três listas. A custódia passa para a ficha. A central de Certificados permanece em Operações para quem possui acesso. |

Nas novas empresas, **Comercial → Atendimentos** aparece desde o primeiro acesso autorizado. Em **Configurações → Numeração de documentos**, Editar abre um painel lateral até o primeiro uso da série. A prévia não consome número.

### 3.2 Administração SaaS — `/admin`

O painel SaaS tem login em `/admin/login` e lista em `/admin/empresas`. Em **Nova empresa**, o painel lateral reúne cadastro e proprietário. Após salvar, a listagem exibe **Primeiro acesso pendente**. Uma janela mostra o endereço de login, e-mail e senha temporária com ação de copiar. Ao fechar, a senha desaparece. Em **Ações → Gerar nova senha temporária**, confirmar a substituição enquanto o primeiro acesso estiver pendente. Ao entrar em `/app/login`, o usuário define e confirma sua senha pessoal antes de acessar a empresa. O Super Admin mantém convites de empresas legadas, resolução de titularidade e recuperação administrativa. A recuperação preserva a titularidade.

Com o R2 selecionado, a descrição da empresa em ADM-01 mostra o nome previsto do bucket para criação manual. Esse texto só aparece no painel administrativo. O nome é calculado pelo servidor. A existência do bucket e o acesso precisam ser conferidos na [preparação da empresa](../planejamento/primeiro-deploy.md#cloudflare-r2).

### 3.3 Portal — `/portal/{tenant}`

O [menu do portal](../../resources/views/portal/layout.blade.php) reúne Meus certificados, Minha conta, seleção de cliente quando aplicável e Sair. Em Clientes → Contatos, **Enviar acesso ao portal** permite escolher e-mail, WhatsApp ou ambos. O primeiro convite é por e-mail. O WhatsApp leva ao login. Corrigir o e-mail preserva as autorizações e permite reenviar. **Bloquear acesso** exige confirmação e está disponível mesmo sem conta ativada. Na publicação, a disponibilidade começa marcada e o envio desmarcado. A lista interna permite gerir acessos, reter, liberar ou enviar posteriormente e adicionar ou remover contatos em lote.

### 3.4 Validação — `/certificate-verification/{token}`

Tela pública independente, sem navegação administrativa, sem PDF público, sem pesquisa por número sequencial. Token corresponde à revisão exata.

## 4. Inventário de telas internas

Rotas relativas a `/app/{tenant}`, exceto caminhos iniciados por `/app/` ou `/admin/`. O tenant é resolvido pelo slug. A notação `:id` representa o registro autorizado. Para ativação por convite, as rotas são `/administrator-access` e `/employee/{tenant}/activate`.

| ID | Tela ou rota | Objetivo | Requisito |
|---|---|---|---|
| AUT-01 | `/app/login` e `/app` | Autenticação e seleção da empresa autorizada | RF-01 |
| ADM-01 | `/admin/empresas` | Empresas, proprietário, senha temporária, status, convites legados, Proprietário pendente, Definir proprietário, recuperação e histórico | RF-01 |
| APP-01 | `/` | Visão geral com filas de trabalho por perfil | RF-16 |
| CLI-01 | `/customers` | Listar clientes, buscar e abrir cadastro | RF-02 |
| CLI-02 | `/customers/:id` | Dados, contatos, endereços, equipamentos, histórico e acesso ao portal | RF-02,13 |
| CLI-03 | Painel na lista e na ficha. Links diretos em `/customers/create` e `/customers/:id/edit` | Formulário sob demanda com endereço principal integrado | RF-02 |
| ATV-01 | `/assets` | Listar equipamentos e consultar prazos por serviço | RF-03,12 |
| ATV-02 | `/assets/:id` | Dados técnicos, serviços e certificados, histórico | RF-03,12 |
| ATV-03 | `/assets/:id/edit` e `/assets/:id/specifications` | Identificação básica, com ação de edição técnica independente conforme versão do tipo; cadastro reutilizável no recebimento e na execução | RF-03 |
| CFG-01 | `/settings/asset-types` | Tipos e campos técnicos versionados; prévia do formulário | RF-03 |
| CFG-02 | `/settings/services` e `/settings/services/categories` | Serviços, categorias e compatibilidade | RF-04 |
| DEV-ATD | `/atendimentos` e `/atendimentos/:id` | Lista e ficha. `aba` seleciona a área autorizada. `subaba` alterna entre Informações e Visualizar na proposta. | RF-05–11,16 |
| DEV-029A | `/customer-requests`, `/customer-requests/create`, `/customer-requests/:id` e `/customer-requests/:id/edit` | Atendimento, preços para o comercial, custódia e conversão única | RF-05–07 |
| PRO-01 | `/proposals` | Buscar, filtrar e acompanhar propostas | RF-05 |
| PRO-02 | `/proposals/create`, `/proposals/:id/edit` e `/proposals/:id/atendimento` | Criação, revisão em rascunho e editor comercial vinculado à ficha após emissão | RF-05 |
| PRO-03 | `/proposals/:id` | Visualizar, PDF, histórico, aprovação e conversão em OS | RF-05,06 |
| OS-01 | `/work-orders` | Listar e filtrar ordens de serviço | RF-06 |
| OS-02 | `/work-orders/:id` | Central operacional da OS: planejamento, execução, divergências, certificados, histórico | RF-06–11 |
| OS-03 | `/work-orders/:id/edit` e `/work-orders/:id/revisoes/:revision` | Planejamento e comparação de revisões | RF-06,08 |
| REC-01 | `/atendimentos/:id?aba=recebimento` ou `/equipment-receipts` antes da transição | Custódia na solicitação salva e continuidade na OS | RF-06,07 |
| EXE-01 | `/work-orders/:id` | Visitas e execuções na central da OS | RF-07 |
| EXE-02 | `/work-orders/:id/itens-execucao/{item?}` | Registro do equipamento, serviço, anexos e divergências | RF-07 |
| DIV-01 | `/work-orders/:id?tab=comparison` · Comparativo | Conciliar diferença, evidência, impacto e resolução | RF-08 |
| CER-01 | `/certificates`, `/certificates/queue`, `/certificates/unpublished` e `/certificates/published` | Filas e consulta | RF-09–12 |
| CER-02 | `/certificates/:id/revisions/:rev/edit` | Elaborar certificado nativo ou importar PDF | RF-09 |
| CER-03 | `/certificates/:id` | Revisão, prévia, aprovação, publicação e histórico | RF-10,11 |
| CFG-03 | `/settings/company` | Identidade, logotipo, contato e endereço | RF-01 |
| Padrões da proposta | `/settings/proposal-defaults` | Condições técnicas e gerais para novas propostas | RF-01, RF-05 |
| DEV-INT-02 | `/settings/message-templates` | Comunicações · Modelos de mensagens e prévia fictícia | RF-COM-04/05 |
| DEV-INT-01 | `/settings/integrations` | Comunicações · Integrações, testes manuais e fila de envios | RF-INT-01 a 06 |
| CFG-04 | `/settings/users` | Equipe e permissões, selo Proprietário, perfis, atribuições, convites e autorizações técnicas | RF-01,15 |
| CFG-05 | `/settings/numbering` | Prévia do Atendimento ou sequências por documento, com separação opcional de certificados por acreditação | RF-14 |
| AUD-01 | `/settings/audit` | Consulta restrita à trilha de eventos | RF-15 |
| ACC-01 | `/app/profile` | Perfil e senha da conta interna | RF-15 |

Com a ficha ativa, as listas de solicitações, propostas e OS [redirecionam para Atendimentos](../../app/Filament/Support/AuthorizedListRecords.php). A pesquisa e os filtros compatíveis de fila, situação e divergências acompanham esse redirecionamento. A lista autônoma de [Recebimentos](../../app/Filament/Resources/AssetCustodyEventResource.php) deixa de estar disponível.

Não é necessário que cada ID corresponda a um Filament Resource: abas, páginas customizadas e ações contextuais são preferíveis quando reduzem navegação. Não duplicar telas para cada papel; usar mesma superfície com consultas e ações autorizadas.

## 5. Visão geral e prioridades por perfil

**Configuração inicial · APP-01.** Em empresas novas, mostrar [cinco etapas](../planejamento/primeiro-deploy.md#3-cadastro-da-empresa-e-primeiro-acesso) com progresso e links autorizados. Exibir apenas as etapas acessíveis, orientar sobre dependências de outro perfil e recolher a seção quando pronta. Na lista de Atendimentos, oferecer o caminho para resolver pendências. Desabilitar **Novo atendimento** até a liberação. Acesso direto autorizado retorna à Visão geral. Se a configuração mudar durante a edição, preservar os dados e oferecer abertura da Visão geral em outra aba.

Em Configurações, os avisos de Empresa e Numeração em vermelho indicam impedimentos. O âmbar de numeração sinaliza séries documentais pendentes. Perfis e padrões opcionais usam azul. Oferecer **Importar modelo** em Numeração e na aba Perfis, com confirmação das consequências e preservação de configurações existentes.

A [Visão geral](../../app/Filament/Pages/Overview.php) exibe filas conforme o acesso efetivo do usuário e do modo de atuação. Manter os indicadores restritos aos registros autorizados. Quem pode criar solicitações encontra **Nova solicitação** no topo. Na lista de Atendimentos, a ação de abertura é **Novo atendimento**. Os [cartões e filtros](#filas-da-visão-geral) têm destinos próprios.

**Referência de projeto.** A tabela abaixo preserva as prioridades desejadas por função. Os nomes orientam o desenho de perfis e atalhos futuros. Não representam perfis obrigatórios nem uma garantia de que cada atalho já existe. A meta visual continua sendo poucos indicadores acionáveis, sem gráficos avançados ou previsão de receita, com orientação no estado vazio.

| Perfil | Atalho principal | Informação de apoio |
|---|---|---|
| Comercial | Nova proposta / clientes | Propostas aguardando retorno e divergências comerciais |
| Coordenador | Ordens de serviço | Andamento, itens pendentes e documentos |
| Técnico | Minhas OS | Visitas e itens a registrar; sem valores comerciais não autorizados |
| Conferente | Certificados para conferir | Pendências, devolvidos e evidências |
| Signatário | Certificados para aprovar | Conteúdo exato e pendências impeditivas |
| Administrador | Visão geral | Configurações e pendências de gestão |

Papéis acumuláveis; não presumir autorização técnica pelo nome do perfil. Contadores não podem revelar registros sem permissão. A lista filtrada é a fonte para entender a contagem.

## 6. Clientes e equipamentos

**Cadastros semelhantes.** Nos formulários principais e rápidos de equipamento, tipo, serviço e categoria, exibir até cinco resultados junto aos dados de identificação. Indicar situação e informações que ajudem a distinguir os registros. Coincidências prováveis exigem marcar **Conferi os registros e quero salvar mesmo assim**. Semelhanças menores permitem continuar. No painel rápido, **Usar este serviço**, **Usar este tipo**, **Usar este equipamento** ou **Usar esta categoria** retorna a seleção ao campo que abriu o painel e preserva o restante do formulário. Inativos aparecem apenas para conferência. No cadastro rápido, a reutilização exige registro ativo e compatível. O [aviso de coincidência](../../app/Filament/Support/CatalogFields.php) acompanha os campos de identificação. A [busca no catálogo](../../app/Services/Catalog/CatalogSearch.php) tolera variações de acento e ordem das palavras. [Exemplos em computador e celular](../evidencias/Cadastros/README.md).

### CLI-01 / CLI-02 / CLI-03

**Identificação e contato.** Em Clientes e nos atalhos, pontuar o CPF ou CNPJ conforme o tipo de pessoa, inclusive ao abrir um registro salvo. Manter o documento opcional, com entrada numérica para novos documentos e preservação dos CNPJs alfanuméricos já cadastrados. Formatar cada telefone brasileiro conforme o DDD e a quantidade de dígitos. Respeitar o país de cada número e o país de cada endereço para o CEP. Exibir problemas de formato, inclusive de e-mail, no campo correspondente. [Verificação local](../evidencias/Cadastros/edicao-cliente.md).

Ao salvar, remover automaticamente os espaços iniciais do nome completo, razão social, nome fantasia e nomes de contatos, unidades e responsáveis no local. Preservar os espaços internos e as observações. A regra também vale nos cadastros rápidos e nos dados da empresa em Configurações e na administração da plataforma. Se outro campo impedir o salvamento, manter o texto digitado.

Lista: busca por nome/razão social, documento e contato autorizado; filtros situação, tipo PF/PJ; colunas nome, CPF/CNPJ conforme permissão, contato, cidade, situação; ação “Novo cliente”. Ações de linha: abrir, editar, desativar se permitido. Não apagar históricos.

Ao criar um cliente, reunir identificação PF/PJ, documento, contato, endereço principal e observações. Contatos adicionais e outros endereços/unidades/embarcações entram em seções expansíveis acionadas por “Adicionar contato” e “Adicionar unidade ou instalação”. No cadastro do cliente e no cadastro rápido, clicar em **Tipo de instalação** ou na seta à direita abre as sugestões. Digitar filtra a lista e permite informar um tipo novo. O endereço opcional permanece visível. Um endereço principal, quando informado, deve manter vínculo estável com a localização correspondente; validação transacional, sem duplicar endereço entre tabelas indiscriminadamente. A modelagem permanece a mesma, mas a apresentação é unificada. Campos obrigatórios conforme BRD/modelagem, não obrigar TAG/série de ativos no cadastro de cliente.

No painel **Cadastrar novo cliente** de solicitações, propostas e OS, preencher os dados do cliente e usar **Adicionar telefone** para os números gerais. **Salvar e selecionar** retorna ao formulário com o cliente escolhido. Para incluir uma pessoa e seus telefones, usar **Cadastrar novo contato** em **Solicitante**. O cadastro completo em **Clientes** mantém a seção **Pessoas de contato** (RF-02, RN-CLI-001).

O formulário de unidade ou instalação exige o nome e o tipo. É possível escolher uma sugestão ou digitar um novo tipo. **Endereço da instalação (opcional)** fica sempre aberto, inclusive antes de preencher o tipo e o nome. O código interno é gerado separadamente. O mesmo formulário atende aos atalhos de Solicitações, Propostas e OS. **Salvar e selecionar** mantém a instalação no cadastro do cliente mesmo que o usuário descarte o formulário de origem (RN-CLI-001–004, RN-INS-001–008, UX-02).

O [detalhe do cliente](../../app/Filament/Resources/CustomerResource.php) reúne dados cadastrais, endereço principal e, para quem tem acesso, **Acesso ao portal**. Contatos, instalações e equipamentos são relações do cadastro. A seção de equipamentos e a lista geral oferecem consulta e edição. A criação fica no atendimento salvo e no acervo. Em Contatos, o menu da pessoa permite enviar ou revogar o convite e revogar o acesso. A entrega automática ao destinatário está [pendente](../planejamento/pendencias.md).

**CLI-02 · DEV-009A.** O [menu do cliente](../modulos/cadastros/menu-do-cliente.md) ocupa a lateral durante a consulta e a edição. **Editar cadastro** abre o [painel lateral direito](../evidencias/Cadastros/painel-cliente.md) da listagem sobre a seção atual. O painel mostra contatos e unidades em duas colunas, empilhadas no celular. Cada lista tem abaixo um botão com ícone e texto que abre sua gestão em outra aba. Dados cadastrais inclui o endereço principal. Contatos e Unidades e instalações ficam dentro da ficha. Equipamentos e instrumentos exige também `assets.manage`. Acesso ao portal inclui um atalho para Contatos, onde ficam os convites e as revogações. Voltar aos clientes e o link Clientes recuperam a lista filtrada. Editar cadastro preserva a seção de origem ao salvar ou cancelar. No celular, abrir o menu recolhível. [Verificação local](../evidencias/DEV-009A/README.md).

**Referência funcional preservada.** As abas consolidadas de propostas, OS e certificados no detalhe do cliente, o histórico sob demanda e a ação **Nova proposta** com o cliente pré-selecionado fazem parte do desenho inicial. Esses acessos não foram identificados no cadastro atual. Ao evoluir o portal, orientar a ativação segura da conta única e nunca exibir senhas existentes ou compartilhar credenciais.

### ATV-01 / ATV-02 / ATV-03

**Novo equipamento.** Em **Atendimento → Equipamentos e serviços → Equipamentos**, buscar primeiro os existentes. Em **Apenas adicionar** ou **Adicionar e receber**, permitir cadastrar um novo com o cliente fixo. O botão **Cadastrar e adicionar ao atendimento** informa o vínculo imediato. O painel de importação de certificados mantém **Salvar e selecionar**. Não há página de criação avulsa.

Lista: busca TAG, série, identificador interno, nome, instalação e complemento da localização. Filtros de cliente, tipo, localização, situação e prazo por serviço. Mostrar cliente, identificação, tipo, local, situação. Se filtro por prazo, apresentar serviço e próxima intervenção correspondentes; sem único vencimento genérico quando houver vários. Detalhe: cadastro e especificações, intervenções por serviço, certificados e histórico. Exibir ausência de prazo como “Não definido”.

Cadastro inicial e edição básica: cliente, tipo, identificação interna, TAG, série, demais dados comuns, unidade do cliente e complemento da localização opcionais, além de observações. A seção própria Especificações técnicas no detalhe abre inicialmente recolhida e possui ação de edição para usuário autorizado. Renderiza os campos tipados da versão vinculada ao equipamento; valida apenas valores informados, com indicação das informações aplicáveis à futura conferência/aprovação. Permitir cadastrar/selecionar diretamente no recebimento ou na execução em campo pelo mesmo fluxo básico, com cliente autorizado preselecionado. Alertar possíveis coincidências por TAG/série/identificação no cliente, respeitando casos de identificadores ausentes. Configuração de tipos em CFG-01 não altera registros históricos.

### Catálogos em Cadastros

- **CFG-01 · Tipos de equipamentos.** Código, situação, campos ordenados, tipo, unidade, obrigatoriedade na conferência e aprovação e prévia. Ao alterar o esquema, conservar as versões dos registros e dos documentos emitidos.
- **CFG-02 · Catálogo de serviços.** Lista com pesquisa, filtros e ação contextual para categorias em `/settings/services/categories`. O código automático permanece em coluna opcional. O painel lateral reúne descrição comercial visível, preços, unidade de cobrança, modalidade, compatibilidade (**Todos os tipos** ou **Tipos específicos**), exigência independente de identificação na execução, documento e aprovação, classificação padrão e documento esperado por classe. O atalho **Cadastrar tipo de equipamento** aparece em **Todos os tipos** e **Tipos específicos** para quem pode gerenciar tipos. Selecionar o novo tipo restringe a compatibilidade aos tipos escolhidos. **Todos os tipos** dispensa cadastro prévio. Ações contextuais de ativação e desativação exigem confirmação. Certificado importado continua sendo a referência inicial de documento esperado. O uso oficial dos modelos nativos depende de homologação.

## 7. Propostas e ordens de serviço

As listas autônomas descritas nesta seção pertencem à navegação anterior. Para a empresa com Atendimento centralizado, consultar [a ficha e seus editores](#proposta-e-ordem-de-serviço). O componente [EditableItems](../../app/Filament/Support/EditableItems.php) já faz parte das [solicitações](../../app/Filament/Resources/CustomerRequestResource.php), das [propostas](../../app/Filament/Resources/ProposalResource.php) e do [planejamento da OS](../../app/Filament/Resources/WorkOrderResource.php). O relatório UX 2.3 registra a primeira entrega em Solicitações.

### PRO-01 a PRO-03

Lista: número, cliente, data, valor (se autorizado), validade, revisão vigente, status, filtros e ação Nova proposta. O editor único reúne Dados da proposta, Itens e serviços, Resumo financeiro, Escopo e condições, Responsabilidades das partes, Condições comerciais e Observações. A apresentação do PDF é automática. Permitir item genérico (serviço + tipo + quantidade) sem cadastrar cada ativo. Validar decimais no servidor; preço sugerido não sobrescreve negociação. Ações salvar rascunho, prévia, gerar PDF, registrar envio/decisão de cliente. Não exigir aprovação pelo portal nem envio automático.

No formulário avulso, depois de escolher o serviço, o usuário indica em **Equipamentos** como vai identificar o item. **Por tipo e quantidade** exibe **Tipo de equipamento** logo abaixo. **Selecionar equipamento** exibe **Equipamento do cliente** no mesmo lugar. Quando o serviço admite execução sem ativo, **Identificar depois** dispensa os dois seletores.

No formulário de cada item, mostrar **Instruções técnicas** e **Observações comerciais** diretamente, mesmo vazias. Cada campo ocupa uma linha inteira. As orientações explicam que ambos os textos aparecem no PDF do cliente e apenas as instruções técnicas seguem para a OS.

Detalhe da proposta com revisão, PDF, compartilhamento, histórico, aceite ou recusa manual com evidência ou referência. O primeiro aceite válido gera a OS em **Aguardando abertura**, preservando vínculos legados.

### OS-01 / OS-03

No planejamento da OS, o ícone **(?)** de **Pedido do cliente** orienta a informar o número da ordem de compra emitida pelo cliente. O de **Referência da solicitação** indica como identificar o pedido original por protocolo, chamado ou assunto do e-mail. Ambos os campos são opcionais.

No planejamento e nas revisões, **Coordenador da OS** oferece o proprietário e os membros ativos habilitados para preparar OS. Sem permissão para atribuir a outra pessoa, o planejador pode manter o coordenador atual habilitado ou assumir a coordenação. O filtro de consulta da lista e o campo **Responsável interno** da ficha preservam a consulta aos membros ativos da empresa.

Na lista da OS, consultar número, cliente, pedido, local previsto, coordenador, entrega e situação. Os filtros incluem cliente, coordenador, período de entrega, situação, ordens ativas, **Minhas OS** e divergências pendentes quando autorizado. A exibição de um total de certificados publicados sobre previstos com denominador confiável permanece como critério de projeto. O primeiro aceite válido gera a OS em todas as empresas. Editor: cliente, contatos/local, modalidade planejada, responsáveis, prazos, itens específicos ou genéricos, autorização. Abrir, salvar o planejamento e liberar são ações distintas. Revisão exige motivo; rascunho de revisão não substitui a vigente.

### OS-02 — central de trabalho

Na [central da OS](../../resources/views/filament/work-orders/view.blade.php), as abas principais são **Resumo**, **Planejamento** e **Execuções**. **Mais opções** dá acesso a **Comparativo**, **Revisões**, **Encerramento** e, para quem pode auditar, **Histórico**. As divergências ficam no comparativo. Os certificados ficam junto às execuções e também podem ser consultados na ficha e na central global, conforme o acesso.

**Wireframe de referência.** O desenho inicial abaixo preserva a distribuição proposta para os indicadores e as tarefas.

```text
Ordens de serviço / OS 14710
OS 14710 · Revisão vigente 01              [Registrar execução]
Cliente / responsável / local / previsão
Operacional: Em execução | Comercial: 1 divergência | Técnica: Parcial
Previstos 3 | Executados 2 | Documentos publicados 1/2 elegíveis*
[Resumo] [Planejamento] [Execuções] [Divergências] [Certificados] [Histórico]
---------------------------------------------------------------
Conteúdo da aba selecionada (paginação e ações contextuais)
```

* Exemplo fictício; distinguir denominador planejado, executado, documento exigido e elegível; se indefinido, exibir quantidade sem percentual. Não misturar serviços sem documento com certificados pendentes. Estados dimensionais não substituem status de cada item.

- Resumo: dados principais, próximas ações, contagem e pendências com link para a aba correspondente.
- Planejamento: revisão vigente, itens e quantidades, origem proposta, autorização. A DEV-027 permite criar revisão justificada em painel lateral, continuar a edição em página dedicada e conferir diferenças antes da liberação. O rascunho é identificado na central enquanto a anterior segue vigente.
- **Equipamentos e serviços → Equipamentos** abre REC-01 no atendimento vinculado à OS.
- Execuções: itens de serviço por equipamento com modalidade de campo/laboratório, data real, técnico, local e situação. A ação Registrar execução abre o registro individual e o resumo acumulado facilita a comparação.
- Comparativo (DEV-025): previsão, identificação, quantidade executada correspondente, saldo aberto e divergências lado a lado com motivo, data, responsável e link para a execução. A DEV-026 permite Avaliar divergência e consultar seu Histórico por painel lateral. Impacto, necessidade de novo aceite comercial, necessidade de revisão da OS e alcance do impedimento são avaliados independentemente. Exibe a última decisão e a condição de publicação.
- Certificados: documentos por ocorrência, status, classificação, aprovação/pendência e publicação individual; atalhos para CER-02/CER-03. Um documento apto não aguarda toda a OS.
- Revisões: lista de versões, estados, responsáveis, datas, motivo, diferenças, divergências vinculadas e autorizações. Ações Visualizar e Comparar; versões fechadas em somente leitura. Em rascunho, ações Continuar revisão, Comparar revisões, Liberar revisão e Abandonar revisão conforme as permissões. Comparativo permite iniciar a revisão a partir de diferença encaminhada ou associá-la ao rascunho.
- Histórico: eventos auditáveis pertinentes conforme permissão.

Encerrar OS apenas conforme RN-OS-013 e regras aplicáveis; mostrar pendências concretas e distinguir ações que podem ser resolvidas. Cancelamento motivado sem apagar execuções ou invalidar certificados automaticamente. Retomada depende PV-02.

## 8. Execução em campo e conciliação

REC-01 lista a situação física por equipamento e atendimento. Antes do aceite, registrar a entrega na solicitação salva e permitir devolução sem OS. Permitir pesquisar/selecionar ou cadastrar o equipamento com dados básicos e registrar a identificação e integridade recebidas. O aceite associa a OS ao histórico original, sem liberar a execução. Em atendimento em campo, recebimento físico é opcional.

EXE-01: página otimizada para celular. Cabeçalho OS/cliente, modalidade, local, data real, técnico, referência à revisão liberada. Em campo não mostrar recebimento/devolução obrigatório; laboratório exibe controle físico quando aplicável. Lista de itens planejados e efetivamente registrados, com estado explícito e ação “Registrar item”. Ações: identificar ativo para item genérico, registrar serviço previsto, adicionar item, substituir equipamento, registrar não localizado/não executado. Cada alteração grava origem quando conhecida, motivo e evidências aplicáveis. Identificação de equipamento para previsão genérica não é automaticamente divergência; não classificar saldo parcial como redução definitiva antes do fechamento.

EXE-02: ativo/serviço, datas reais, modalidade, classificação efetiva, status, observações, registros técnicos, resultados metrológicos da execução e anexos (planilha externa/fotos). O técnico autorizado pode complementar as especificações permanentes do próprio equipamento durante o atendimento, preservando os dados formalizados. Se informação obrigatória ainda faltar, salvar rascunho quando permitido e identificar pendências. Registrar autorização com data verdadeira, forma, responsável e alcance. Não bloquear registro de fatos por falta de autorização; execução física permanece sujeita às normas e procedimentos. Interface diferencia “Registro salvo” de “Serviço autorizado”. Ações de refazer/corrigir preservam história. Botão Elaborar certificado somente para item/documento elegível ao rascunho; não exigir OS conciliada para começar. PDF importado segue mesma aprovação.

**Periodicidade e próxima intervenção · 23/12/2026.** Em **Cadastros → Catálogo de serviços**, ativar **Possui periodicidade** para informar período, unidade e origem do prazo. A seção também existe no cadastro rápido. Vale para serviços com ou sem documento. Deixar a opção desligada mantém a previsão manual disponível.

Em **Registrar execução**, identificar o equipamento, selecionar **Executado** e informar a data de execução. A seção **Próxima intervenção** mostra a sugestão calculada. Alterações manuais são preservadas, com justificativa se a data divergir. **Limpar prazo** retira a previsão. Em versões anteriores, o motivo da alteração consta no histórico. No equipamento, o prazo pode aparecer como **Confirmado na execução** ou **Confirmado pelo documento publicado**.

DIV-01: lista por tipo, itens afetados, impacto comercial/técnico, estado, motivo, responsável. Detalhe apresenta lado a lado planejamento e fato real, evidência e eventos. Decisões permitidas: vincular correspondência, solicitar autorização, resolver com justificativa/evidência, encaminhar revisão de OS, marcar impedimento conforme competência. Não oferecer botão genérico para ignorar pendência. Exibir se bloqueia determinado documento ou toda OS por impacto formal. Reprocessar não cria duplicatas. Validação PV-01 define quais atos exigem prévia autorização e quem pode resolver.

```mermaid
flowchart TD
 A[OS liberada] --> B[Registrar execução]
 B --> C[Registrar item real]
 C --> D{Há divergência?}
 D -->|Sim| E[Registrar motivo e evidência]
 D -->|Não| F[Elaborar certificado]
 E --> F
 E --> G[Conciliar e revisar OS se necessário]
 F --> H[Conferência e aprovação]
 H --> I{Documento apto?}
 G --> I
 I -->|Sim| J[Publicar individualmente]
 I -->|Não| K[Mostrar pendências aplicáveis]
 K --> H
```

O ramo de conciliação só condiciona publicação se aplicável ao documento; a representação não exige concluir todos os ramos da OS para publicar.

## 9. Certificados — principal módulo

CER-01: fila única com filtros/atalhos Rascunhos, Para conferir, Para aprovar, Devolvidos, Aprovados/Preparando publicação (estado de processamento quando aplicável, não novo enum sem decisão), Publicados, Histórico. Busca número, TAG, série, cliente, OS; filtros classificação, modelo, situação, período e próxima intervenção. Colunas número (ou rascunho sem número definitivo), cliente, equipamento, classificação, revisão, situação e data. Filtros e ações de acordo com permissões; não incluir rascunhos no portal. Nova emissão inicia com seleção de item real de execução autorizado, ou parte do próprio item; não criar documento órfão.

CER-02: editor dedicado, dividido em seções acessíveis por navegação interna, sem modais gigantes. Cabeçalho com OS/item, cliente, modelo, revisão e situação; ação Salvar rascunho. Seções:
1. Identificação: cliente/ativo/OS/datas e classificação efetiva, dados reaproveitados como snapshot do rascunho; alterações controladas, sem atualizar documento publicado.
2. Procedimento e condições ambientais: campos do modelo aprovado.
3. Padrões e rastreabilidade: linhas manuais estruturadas, sem cadastro central nem checagem automática de validade.
4. Resultados: tabela de entradas manuais conforme modelo, teclado acessível, unidades explícitas e formato local; validar formato e obrigatoriedade, não recalcular metrologia. Preservar precisão conforme modelo homologado; não presumir arredondamento.
5. Observações e próxima intervenção: data opcional, fonte/periodicidade quando aplicáveis, sem sugerir 12 meses por padrão.
6. **Visualizar** apresenta a [prévia HTML do rascunho nativo](../evidencias/Atendimento-documentos/previa-html/README.md) na revisão salva, com classificação, aviso de rascunho e lista de pendências. A folha A4 tem a escala da proposta e os controles de ampliação da OS. **Enviar para conferência** gera o PDF candidato. O espaço do selo permanece livre até a homologação.

Modo importação: metadados, classificação, arquivo PDF, estado de assinatura e QR conforme procedimento homologado; mesmos controles de revisão e publicação. PDF externo já assinado não pode ser alterado automaticamente. Quando fluxo não homologado, registrar impedimento explícito; não simular QR válido.

CER-03: visão do certificado/revisão com prévia HTML do rascunho nativo ou PDF preservado, metadados, responsável e pendências. Ações distintas conforme autorização e situação: conferir, devolver com motivo, aprovar conteúdo exato, publicar, criar revisão, cancelar. Se conferência não for separada conforme procedimento, respeitar configuração e autorização; não impor dupla aprovação universal. Emissão/publicação assíncrona: estado visível, atualizar sem refresh total quando viável, mensagem de falha sem marcar como publicado. PDF final e hash preservados; mudança material exige nova aprovação. Publicação de nova revisão substitui anterior apenas após sucesso. Cancelamento não reativa automaticamente versão anterior. Em revisão publicada, botões de edição ausentes; nova revisão abre rascunho distinto. Histórico informa número, revisão, data, situação, justificativa e responsável; acesso restrito conforme policy. Conferir RN-CER/RN-REV/RN-QR.

## 10. Portal e validação pública

| ID | Rota relativa a `/portal/{tenant}` | Tela / função |
|---|---|---|
| POR-01 | `/login`, `/activate`, `/forgot-password` e `/reset-password` | Login, ativação e recuperação |
| POR-02 | `/`, `/select-customer` e `/switch-customer` | Entrada e seleção de cliente autorizado |
| POR-03 | `/certificates`, `/certificates/:id/download`, `/downloads` e `/downloads/:identifier` | Busca, filtros, seleção e download individual/ZIP |
| POR-04 | `/certificates/:id` | Visualização autenticada do PDF vigente |
| POR-05/06 | Fora do MVP | Equipamentos e intervenções sem rotas externas |

| POR-07 | `/account` e `/account/password` | Conta e troca autenticada da senha |
| PUB-01 | `/certificate-verification/{token}` (rota pública) | Consulta da situação da revisão exata |

**POR-01 · Ativação por convite.** O portal e a equipe compartilham a [tela de ativação](../../resources/views/portal/activation.blade.php). Sem o link completo, inclusive após recarregar a página, o aviso orienta a abrir o e-mail mais recente ou pedir outro convite. Com o link completo, o formulário indica o primeiro campo a corrigir. Após uma recusa do servidor, mantém o e-mail e limpa as senhas. A pessoa pode tentar novamente na mesma página enquanto o convite e a sessão forem válidos. Quem já ativou o acesso pode ir direto ao login correspondente.

**POR-03 e POR-04 · [Meus certificados](../evidencias/Portal-multiusuario/lista/README.md).** A consulta indica o cliente selecionado e o total autorizado após os filtros. A tabela mostra número, revisão, OS quando disponível, equipamento, TAG e série, serviço e emissão. No celular os mesmos dados aparecem em cartões. Buscar por número, equipamento, TAG, série ou OS. Em Filtros, informar serviço, OS ou período de emissão. A data final pode coincidir com a inicial. Erros aparecem junto aos campos. A troca de página mantém a consulta.

O número e **Visualizar** abrem o PDF privado em nova aba. **Baixar PDF** salva o arquivo. A seleção individual ou da página atual exibe a quantidade e **Baixar selecionados**. Cada ZIP aceita até 15 certificados e 20 MiB. A seleção não acumula páginas.



PUB-01: título “Verificação de certificado”, identidade emissora e metadados autorizados, número e revisão quando permitidos, situação (vigente/substituído/cancelado), data de emissão e próxima intervenção apenas se aprovada para divulgação. Token reservado/rascunho ou desconhecido: não confirmar autenticidade nem revelar dados privados. Não exibir resultados técnicos, cliente, TAG ou outros dados sensíveis por padrão (PV-06). Sem link de download; orientar acesso ao portal. A consulta confirma registro da revisão, não integridade de qualquer cópia em papel. QR e hash não equivalem a assinatura digital. URL estável, rate limit, projeção mínima; não indexar dados sensíveis. Tenant desativado segue política a homologar.

## 11. Configurações e administração

- **CFG-03 · Empresa.** Mostrar identidade, logotipo e contatos. Manter **Endereço** sempre aberto, sem botão para recolher, mesmo com todos os campos vazios. O preenchimento continua opcional. Manter ocultas as seções **Configurações documentais** e **Acreditação e responsabilidade técnica**. Preservar os [valores cadastrados](../modulos/administracao/campos-ocultos-da-empresa.md) ao salvar. Manter uma empresa por contexto e deixar a gestão de CNPJ faturador adicional fora do fluxo atual. Em **Identidade e contato**, posicionar **Inscrição Estadual** ao lado de **CNPJ**, logo abaixo em telas estreitas. O campo é opcional e pode ficar vazio, sem opção de isenção. **Site da empresa** é opcional e fica ao lado do fuso horário. Aceitar endereços HTTP e HTTPS e completar com HTTPS quando o protocolo for omitido. Antes dos campos, mostrar a imagem inteira em uma área de 180 × 100 px. Sem imagem, oferecer **Adicionar logotipo**. Com imagem, oferecer **Alterar logotipo** e **Baixar logotipo**. Se a prévia falhar, indicar o problema e permitir a substituição. O painel lateral exibe a prévia de PNG ou JPEG de até 2 MB. **Salvar logotipo** atualiza a identificação sem gravar nem descartar os outros campos. Documentos emitidos preservam a imagem original (RN-TEN-005).

**Consulta de CEP · Clientes, unidades e Empresa.** No endereço principal, em cada instalação e em CFG-03, buscar automaticamente ao digitar ou colar oito dígitos, com ou sem hífen, quando o país estiver vazio ou for Brasil. Abrir o formulário ou carregar um registro não inicia a consulta. Mostrar o andamento junto ao CEP. Sugerir Brasil, UF, cidade, bairro e logradouro quando disponíveis. Manter número e complemento manuais. A sugestão fica editável até salvar. Conservar a opção de deixar a instalação sem endereço (RN-INS-008).

Ao trocar o CEP, substituir apenas sugestões anteriores ainda intactas e preencher campos vazios. Preservar os valores já cadastrados e as edições manuais. Se a UF ou a cidade informada divergir, mostrar a localidade encontrada para conferência e manter o endereço. Descartar respostas atrasadas. Orientar o preenchimento manual quando faltarem dados, o CEP não existir ou o serviço estiver indisponível. Manter as validações normais e o descarte de alterações. [Testes de CEP](../evidencias/Cadastros/cep.md).

**Endereço da empresa · CFG-03.** Exibir País e CEP, Estado e Cidade, Logradouro e Número, Bairro e Complemento. Um endereço novo começa com Brasil. País, Estado e Cidade permitem busca. Para Brasil ou país em branco, mostrar nome e sigla das 27 UFs. Liberar Cidade após selecionar a UF e listar apenas seus municípios. Trocar a UF limpa a cidade. Aceitar busca sem acentos. Para outro país, liberar Estado e Cidade como texto e exibir Código postal. Ao alternar entre o formato brasileiro e o estrangeiro, limpar estado e cidade. Preservar valores legados ao editar outros campos, mesmo quando não houver correspondência no [catálogo local](../evidencias/Empresa/README.md#catálogo-de-estados-e-municípios).

**Máscaras na tela Empresa · CFG-03.** A [identificação e o endereço](../evidencias/Empresa/README.md#máscaras-e-validação-da-empresa) aceitam digitação e colagem. Manter os campos opcionais e mostrar erros junto ao campo, preservando o conteúdo para correção. Abrir a página com valores já formatados não deve acionar o aviso de alterações pendentes.

| Campo | Comportamento |
|---|---|
| CNPJ | Aplicar pontos, barra e hífen, converter letras para maiúsculas e validar os dois dígitos verificadores. Aceitar letras e números nas 12 primeiras posições. |
| Inscrição Estadual | Usar a sigla ou o nome do estado para ajustar a pontuação e conferir o tamanho, inclusive nos formatos alternativos e no cadastro rural paulista com P. Sem UF reconhecida, preservar a pontuação informada e não impor uma máscara estadual. |
| Telefone | Com DDD, distinguir fixo e celular. Aceitar colagem com +55. |
| CEP | Usar oito algarismos e hífen após o quinto. Preservar zeros à esquerda. |
| País | Aplicar as máscaras brasileiras de telefone e CEP quando o país estiver vazio ou for Brasil. Para outro país, permitir telefone internacional e código postal local. |
| E-mail e site | Verificar o formato e o domínio. O site aceita HTTP ou HTTPS, sem credenciais. Completar com HTTPS se vier sem protocolo. |
- **Padrões da proposta.** Página própria após **Empresa** para quem possui `company.manage`. Editar apenas os dois textos opcionais, até 10.000 caracteres por campo. **Salvar padrões** preserva o rodapé e as propostas existentes. **Cancelar** volta à Visão geral com confirmação se houver alterações.
- **CFG-04 · Equipe e permissões.** Ver [perfis e atuação](#cfg-04-e-atuação-por-perfil). Em **Autorizações técnicas**, o titular em acesso total seleciona o critério e confirma o impacto. Por perfil, mostrar a orientação e o atalho autorizado **Gerenciar perfis**. Por serviço, mostrar a lista e a ação **Conceder autorização**.
- **CFG-05 · Numeração de documentos.** A [tela](../../resources/views/filament/numbering/overview.blade.php) mostra Atendimentos, Certificados e Laudos em empresas conciliadas. Nas demais empresas, mantém os [quatro tipos configurados](../../app/Services/Numbering/NumberingDefaults.php). Os botões **Editar** ficam na mesma coluna à direita. Em telas estreitas, a prévia fica abaixo do título e da ação. O painel **Editar** configura formato, dígitos, sufixo e contador inicial. Em Certificados, **Separar a numeração por acreditação** permite dois formatos. Para uma sequência ativa já salva, o menu ao lado de Editar permite ajustar o contador com motivo e confirmação. As chaves internas e as reservas ficam fora da interface. A tela não oferece criação ou troca livre de sequências.
- **AUD-01 · Auditoria.** Cada evento conhecido exibe um título e uma frase sobre o que ocorreu. A busca aceita título, explicação, categoria, responsável, tipo de registro, identificador com `#` e código original. Os filtros de período, evento, responsável e registro respeitam a empresa ativa. **Detalhes** abre um painel de consulta com origem, data e hora locais, responsável, registro e, quando disponíveis, resultado e alterações. **Informações técnicas** fica recolhida e exibe apenas os códigos e o identificador do evento. Acesso por `audit.view`.
- **ADM-01 · Administração SaaS.** Gestão de empresas em contexto separado. Não conceder acesso a dados operacionais pelo simples vínculo com a plataforma.

**Preços anteriores.** No [catálogo](../../app/Filament/Resources/ServiceResource.php), filtrar **Preço anterior pendente de classificação** e conferir o valor anterior no painel. Preencher a sugestão na classificação correspondente. O seletor obrigatório **Unidade de cobrança** oferece **Unidade (por equipamento)** como padrão, **Hora**, **Diária** e **Quilômetro (km)**. A escolha vale para todos os preços do serviço e também aparece no cadastro rápido. Campo em branco significa ausência de sugestão.

**Leitura da prévia de numeração.** Em empresas com Atendimento ativado, a proposta herda a referência na emissão e a OS na liberação, em registros próprios. A prévia de Atendimento mostra o próximo número do período, sem reservá-lo. A [alocação por herança](../../app/Services/Numbering/DocumentNumberAllocator.php) dispensa edição e ajuste individuais de proposta e OS. Certificados e laudos mantêm séries próprias.

**Avisos de Configurações.** Para quem tem `company.manage`, o grupo recolhido exibe somente o aviso de maior prioridade. Ao abrir o grupo, os avisos passam para os itens correspondentes. O foco do teclado ou o ponteiro mostra uma dica. A página de destino repete a orientação em texto. Os avisos não bloqueiam a operação e desaparecem quando resolvidos. [Capturas e testes](../evidencias/Avisos-configuracoes/README.md)

- **Informação azul.** Em Padrões da proposta, nenhum dos dois textos opcionais foi preenchido. Salvar ao menos um texto remove a dica. Os requisitos de emissão da proposta permanecem os mesmos.
- **Atenção em âmbar.** Em Comunicações, não há canal habilitado ou há canal habilitado que precisa de teste. Se um canal já passou no teste, o outro pode ficar ausente ou desativado.
- **Falha em vermelho.** O último teste de um canal habilitado falhou. Este aviso tem prioridade sobre um teste pendente e sobre a dica da proposta.

**Comunicações** aparece uma vez após **Padrões da proposta**. Abre a primeira aba autorizada e mantém os links diretos das duas abas. **Integrações** exige `company.manage` e **Modelos de mensagens** exige `message_templates.manage`. Sem as duas permissões o item fica oculto.

Em **Modelos de mensagens**, o operador edita **Envio de proposta** ou **Certificado disponível no portal** em painel lateral com prévia fictícia e restauração pelo menu de contexto. Os dois canais compartilham a mensagem de cada evento. Somente o e-mail usa o assunto. **Edição antes do envio** exige `company.manage`. Quem só tem essa permissão encontra a preferência na aba **Integrações**. A alteração exige confirmação e preserva os modelos.

Em **Integrações**, a seção **Fila de envios** mostra a atividade recente do processador e as contagens da empresa. Pendências ou processamentos sem atualização há mais de dois minutos recebem um alerta. Duas linhas no computador e cartões no celular mostram remetente ou presença do webhook, situação e último teste no fuso da empresa. O formulário lateral aceita configuração completa, inclusive desativada. A senha e a URL gravadas nunca são exibidas. Ao editar o SMTP, o selo **Senha cadastrada** ao lado do campo vazio indica que há uma senha salva e legível. O selo desaparece ao digitar uma substituta e volta ao limpar o campo. Na edição, deixar a credencial em branco preserva o valor se a conexão não mudar. O descarte considera também a digitação isolada da credencial. A desativação e cada teste exigem confirmação. No SMTP, **Testar** e **Testar novamente** abrem um modal com **E-mail do destinatário** vazio e obrigatório. **Enviar e-mail de teste** confirma o envio para o endereço informado. Na falha, **Ver orientação** mostra a correção recomendada. **Ver exemplo de teste** mostra uma amostra fictícia copiável com os quatro campos usados também nas propostas e orienta o mapeamento de um fluxo sem condição no Chait.

## 12. Critérios de aceite de UX e segurança

| ID | Cenário verificável |
|---|---|
| UX-01 | Listagem abre sem formulário de cadastro; criar/editar sob demanda preserva filtros ao voltar. |
| UX-02 | Criar cliente com endereço principal sem acessar cadastro de unidades; adicionar outra instalação no mesmo contexto. |
| UX-03 | Criar proposta para 20 instrumentos genéricos sem cadastrar 20 ativos. |
| UX-04 | O primeiro aceite válido coloca a OS em **Aguardando abertura**. Ocultar os antigos atalhos de criação e vínculo. A liberação exige confirmação. |
| UX-05 | Em celular, registrar equipamento adicional e não localizado em campo sem recebimento obrigatório ou nova OS. |
| UX-06 | Revisão de OS não altera fatos registrados; diferença e motivo permanecem visíveis. |
| UX-07 | Documento apto pode publicar com outra pendência independente; bloqueio aplicável explica o motivo. |
| UX-08 | Editor nativo reaproveita dados e permite inserir resultados/padrões manuais; não faz cálculo metrológico. |
| UX-09 | Importação de PDF assinado não o modifica automaticamente; fluxo pendente não simula publicação. |
| UX-10 | Revisão publicada abre somente leitura; revisão nova ainda não publicada não muda status vigente anterior. |
| UX-11 | Falha/latência em PDF ou ZIP mostra feedback, não duplica ação nem informa sucesso falso. |
| UX-12 | Portal limita consulta, PDF e ZIP à revisão vigente disponível e autorizada no contexto escolhido. |
| UX-13 | QR de revisão substituída/cancelada informa situação correta; consulta pública não fornece PDF. |
| UX-14 | Vencimento por serviço não é confundido com autenticidade; data ausente não vira vencida. |
| UX-15 | Perfis sem permissão não veem ações nem conseguem executá-las via URL/requisição direta, inclusive cruzando tenants/clientes. |
| UX-16 | Estados de loading, vazio, erro, sucesso, foco/teclado e responsividade verificados em fluxos principais. |
| UX-17 | Testar listas com volume representativo, medir consultas/latência e remover N+1 antes de mascarar com loader. |

## 13. Decisões propostas e limitações

A revisão de 23/12 distingue funcionalidades observadas de propostas de interface. As capturas da [revisão por perfil](../evidencias/UX-por-perfil/README.md) e as [evidências do Atendimento](../evidencias/DEV-ATD/README.md) correspondem aos cenários e às datas indicados em cada relatório.

- **Decisões de interface em aberto.** Conferir a necessidade das abas comerciais e documentais no detalhe do cliente e os atalhos por função da seção 5. Esses itens não foram considerados homologados.
- **Comercial.** Confirmar com a SEND [D2 e D3](../modulos/comercial/SEND-PRD-Precos-por-Classificacao-v1.0.md#8-decisões-em-aberto), incluindo o tratamento de preços anteriores. A [revisão de rótulos](SEND-revisao-de-rotulos.md) continua como fonte de sugestões por tela.

- Paleta, sidebar, agrupamento de abas, 25 linhas e meta de latência permanecem conforme homologações aplicáveis. Os grupos e destinos de navegação da seção 3.1 foram aprovados no ajuste da DEV-011. Endereços integrados seguem a arquitetura existente; não remover `customer_locations` da modelagem.
- Os wireframes de módulos continuam sendo propostas conceituais. A DEV-005 entregou o shell e uma demonstração visual isolada. Validar fluxos de negócio com comercial, técnico e signatário nas etapas respectivas e preservar o padrão visual homologado.
- Pendências PV-01 a PV-12 do BRD continuam válidas, principalmente autorização em campo, encerramento de OS, modelos de manômetro, aprovação/assinatura, QR em PDF importado, metadados públicos e download histórico. Laudo multiativo permanece questão de modelagem a validar. Não ampliar escopo para resolver hipótese sem aprovação.
- A organização visual exige testes de performance, acessibilidade e segurança nos fluxos reais. A demonstração não homologa módulos de negócio.

## 14. Regras transversais e navegação atual

O [histórico de telas](../historico/telas.md) preserva os roteiros por entrega. Consulte os [padrões de interface](README.md) e a [situação das funcionalidades](../planejamento/estado-atual.md).

### Padronização global de alertas e feedback visual

Aplicável aos painéis SaaS e empresarial, incluindo CFG-01 e os módulos operacionais subsequentes (UX-11, UX-15 e UX-16). A identidade visual da SEND permanece na paleta nativa do Filament.

| Estado | Cor | Duração |
|---|---|---|
| Sucesso | Verde | 4 segundos |
| Erro | Vermelho | Persistente até fechar |
| Aviso | Amarelo/âmbar | Persistente quando exigir atenção |
| Informação | Azul | 4 segundos |

As notificações usam ícones semânticos, títulos objetivos, mensagens curtas e botão de fechar acessível por teclado. Alinhamento superior direito no desktop, largura disponível no celular. Pausa nativa de duração durante foco ou interação.

Confirmações usam modais centrais, título específico e consequências explícitas, com Cancelar neutro e confirmação na cor primária para ações não destrutivas ou vermelho para ações destrutivas/revogação. O processamento nativo impede acionamento repetido enquanto a solicitação estiver em curso. Erros de validação aparecem junto aos campos e preservam a edição; erros recuperáveis mantêm o formulário aberto. Credenciais e tokens preservam as regras de segurança de autenticação.

Erros de transporte e respostas inesperadas recebem feedback persistente no próprio painel, inclusive quando a conexão impede outra solicitação. Detalhes técnicos permanecem no servidor. Cada operação emite somente o feedback correspondente. Em caso de sessão expirada, manter o aviso no painel e orientar a recuperação.

#### Saída de formulários e diálogos do navegador (RF-16, RN-AUD-007, UX-16)

Em todos os módulos, inclusive os futuros, são proibidos `alert()`, `confirm()`, `prompt()` e `wire:confirm`, inclusive quando gerados por bibliotecas. Para confirmar uma ação, usar `requiresConfirmation()` ou modal do Filament. Se a ação exigir dados, usar campos validados no próprio formulário.

| Ação | Comportamento esperado |
|---|---|
| Cancelar ou navegar sem alterações, inclusive após salvar | Seguir diretamente para o destino. |
| Cancelar, usar o menu, seguir um link na mesma aba, trocar de empresa ou sair da conta com alterações pendentes | Abrir uma única confirmação **Descartar alterações?** no sistema. |
| **Continuar editando** ou Escape | Manter a página, os valores e os erros. Devolver o foco ao acionador. |
| **Descartar e sair** | Retomar a ação original uma vez, sem salvar e sem exibir outro aviso. |
| Abrir outra aba ou baixar um arquivo sem sair da página | Manter a edição sem pedir descarte. |

A única exceção é o aviso de `beforeunload` controlado pelo navegador quando o usuário fecha ou recarrega a aba ou usa os controles de navegação do próprio navegador com alterações pendentes. O botão **Cancelar** do sistema não se enquadra nessa exceção, mesmo quando usa o histórico para voltar.

Nas páginas dedicadas, o componente `filament.components.discard-changes` usa o estado salvo pelo Filament. Páginas personalizadas com `HasUnsavedDataChangesAlert` devem chamar `rememberData()` após preencher o formulário e após gravar com sucesso. Uma falha de validação mantém a proteção ativa. Testar o fluxo em **Dados da empresa** e no cadastro de cliente com dados fictícios, no desktop e no celular. Verificar Tab, Enter, Escape e ausência de diálogos do navegador em toda ação interna.

O hook compartilhado `filament.components.unsaved-changes-setup` evita duplicar a proteção de saída do Filament nas páginas que possuem o modal de descarte. A confirmação permanece válida durante a navegação, inclusive se a saída demorar. Se o usuário voltar a interagir com a página ou restaurá-la pelo histórico, a proteção volta a funcionar. O teste de navegador deve incluir uma saída deliberadamente atrasada após a confirmação.

A página de homologação **Estados da interface** (`/app/{tenant}/preview/estados`) apresenta os quatro estados de notificação, confirmações normal e destrutiva, validação de campos, recuperação e estados vazios. Verificar responsividade, foco, Tab, Enter, Escape e confirmação sem duplicação.

### Filas da Visão geral

Em APP-01, cada cartão abre a fila correspondente ao total. O menu lateral dá acesso aos módulos autorizados, sem repetir esses links em uma seção de atalhos. As linhas abaixo do total são links diretos para os respectivos filtros. A Visão geral mostra apenas os segmentos autorizados para o usuário na empresa selecionada. Com acesso a todas as filas, os cinco cartões ficam na mesma linha a partir de 1280 px. Em telas menores, há duas colunas a partir de 640 px e uma abaixo dessa largura.

- **Solicitações** reúne rascunhos e, para quem pode consultar propostas em empresas ativadas, a fila **Aguardando proposta**. Com o Atendimento centralizado, o cartão direciona à lista de Atendimentos filtrada. Sem acesso comercial nessa empresa, o destino é o filtro de rascunhos. Antes da ativação, a aba **Pendentes** da lista anterior reúne os dois segmentos.
- **Propostas** considera a última revisão. **Em elaboração** abre os rascunhos para o perfil de gestão. **Aguardando aceite** inclui propostas vigentes na data local da empresa e exige permissão de decisão. Com ambas as permissões, o total abre a lista combinada. Com uma só, o total abre o segmento permitido.
- **Ordens de serviço** conta uma vez cada OS **Liberada** ou **Em execução**. A linha **Com divergências pendentes** identifica, dentro desse total, as OS com pelo menos uma divergência em aberto. A linha exige permissão de conciliação e aplica os dois filtros na listagem. RN-OS-013 e RN-DIV-003.
- **Certificados não publicados** abre `/certificates/unpublished`. A lista reúne **Não iniciados**, **Em elaboração**, **Devolvidos para correção**, **Para conferir**, **Para aprovar** e **Para publicar**. Cada linha do cartão filtra uma situação. O segmento de aprovação respeita a permissão e o critério da empresa. Por serviço, filtra também por autorização vigente para serviço e classificação. O envio retira o item da elaboração. Quem também confere passa a vê-lo em **Para conferir**.
- **Certificados publicados** abre `/certificates/published` com as revisões publicadas vigentes de qualquer data. A linha **Nos últimos 30 dias** filtra esse total. Ao abrir uma linha, a página mostra a revisão publicada, inclusive quando uma sucessora está em elaboração. O cancelamento e a substituição retiram a revisão anterior da lista e preservam o histórico (RN-REV-001 a 004).

Em CER-01, o submenu **Certificados** reúne **Todos os certificados** (`/certificates`) e **A elaborar**. Esta segunda opção abre `/certificates/queue` para o elaborador. A pesquisa aceita cliente, OS, equipamento, TAG, série e serviço. Cada execução realizada com obrigação documental e sem destinação final ativa ocupa no máximo uma linha. Os devolvidos aparecem primeiro, destacados em vermelho. **Iniciar correções** mostra o motivo completo e exige confirmação. A reabertura move a linha para **Em elaboração**. O envio para conferência retira a linha da fila. **Elaborar** inicia um documento da execução selecionada e **Continuar** abre seu rascunho. Um impedimento fica visível na linha não iniciada e desabilita a criação. **Todos os certificados** retorna à consulta geral e ao histórico.

### CFG-04 e atuação por perfil

O formulário de perfil mostra nome, situação e permissões. Omitir a descrição livre do perfil e preservar os valores anteriores. A busca por descrição consulta os textos explicativos das permissões. [Decisões da revisão de campos](../evidencias/UX-campos/README.md)

As abas **Usuários**, **Perfis**, **Autorizações técnicas** e **Convites** aparecem conforme as permissões. O painel abre a primeira aba disponível. A gestão de usuários ou a atribuição de perfis dá acesso a **Usuários**. A aba **Convites** exige gestão de usuários.

Com gestão de usuários e atribuição de perfis, **Novo usuário** abre um painel lateral com Nome, E-mail e Perfil inicial pesquisável. **Gerar acesso** fecha o painel e preserva a pesquisa. Uma janela mostra endereço de login, e-mail e senha por uma única vez, com **Copiar senha**, **Copiar dados de acesso** e **Concluir**. A lista distingue **Primeiro acesso pendente**, **Senha temporária expirada**, **Ativo** e **Inativo**. Até a troca, **Gerar nova senha temporária** no menu da linha confirma a substituição.

Ao criar ou editar um perfil, o painel lateral agrupa as permissões delegáveis em até oito [categorias expansíveis](../../app/Filament/Support/PermissionGroups.php). O [catálogo](../../app/Enums/PermissionKey.php) contém 40 permissões ativas em 24/12/2026, incluindo importação do acervo e transferência da elaboração em **Certificados**. A [tela](../../app/Filament/Pages/TeamSettings.php) limita as opções às permissões efetivas de quem edita. Grupos sem opções são omitidos. **Cancelar OS** integra **Ordens de serviço**. As antigas chaves `service_cases.complete` e `service_cases.cancel` foram retiradas. A ficha utiliza as permissões dos documentos.

Dentro de cada categoria, **Selecionar todas** marca as permissões disponíveis e **Desmarcar todas** retira essas marcações. Durante a busca por categoria, nome ou descrição, **Selecionar visíveis** e **Desmarcar visíveis** afetam somente os resultados da categoria aberta. Permissões ocultas pela busca e as demais categorias mantêm suas seleções. Os contadores por categoria e o total incluem as permissões marcadas fora da busca. Na aba **Perfis**, o menu da linha permite excluir um perfil. Marcar um ou mais perfis habilita **Excluir selecionados**. Só é possível marcar perfis que o usuário pode excluir. Antes de confirmar, o modal mostra os nomes, o total de usuários afetados sem duplicação e quantos ficarão sem perfil ativo. Cancelar preserva os perfis e a seleção. Convites internos usam o SMTP verificado da empresa. ACC-01 usa `/app/profile` e POR-07 exige autenticação atual para mudar a senha.

No topo do painel empresarial, o proprietário escolhe Acesso total ou um perfil ativo. Um aviso persistente identifica operações reais e oferece Voltar ao acesso total. Alterações pendentes exigem uma confirmação de descarte. A navegação conserva a página autorizada ou volta à visão geral. Portal, painel SaaS e funcionários não exibem o seletor.
