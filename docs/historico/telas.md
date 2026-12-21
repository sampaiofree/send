# Registros de evolução das telas

> Registro das etapas anteriores. As datas, resultados e limites referem-se à época de cada entrega. Consulte o [estado atual](../planejamento/estado-atual.md) antes de planejar trabalho.

### Registro incremental DEV-009 — CLI-01/02/03

Menu Clientes no painel empresarial. CLI-01 ocupa a área de trabalho com tabela, filtros, busca, ordenação e paginação; clique no registro abre o detalhe. CLI-03 usa página dedicada para identificação, endereço principal e adição expansível de contatos/localizações. CLI-02 apresenta dados, situação, endereço principal e abas **Contatos** e **Unidades e instalações**, com tabelas e painéis laterais para adição/edição. Ações de ativar/desativar agrupadas em menu contextual com confirmação. Em celular, as descrições de linha mostram e-mail, telefone, tipo e endereço quando as colunas correspondentes estão ocultas. As demais abas previstas no mapa serão disponibilizadas apenas em suas tarefas autorizadas.

### Registro incremental DEV-011 — ATV-01/02/03

Menu Equipamentos e Instrumentos, com identificação interna visível, pesquisa por nome, código, TAG e série, filtros por cliente, tipo, localização e situação, ordenação e paginação. Em celular, os dados de identificação e relacionamento aparecem na descrição da linha junto à situação e às ações contextuais. Cadastro e edição em página dedicada reutilizável, com campos técnicos declarativos da versão associada, cliente preselecionado quando a entrada parte da aba Equipamentos e instrumentos de CLI-02, e alerta de coincidências com links para os equipamentos encontrados. O detalhe apresenta os dados comuns, a localização e as especificações da versão registrada. As ações de situação usam modais centrais com consequências explícitas. A entrada em um novo schema após mudança concorrente requer confirmação e preserva valores de campos cuja definição permanece idêntica. Ver [evidências DEV-011](../evidencias/DEV-011/README.md).

### Ajuste de homologação DEV-011

Cadastros agrupa Clientes e Equipamentos e Instrumentos. O cadastro inicial e a edição básica de equipamentos são independentes da seção Especificações técnicas do detalhe, com edição própria e proteção do schema associado. Comercial e Operacional serão exibidos conforme os módulos previstos na seção 3.1 forem efetivamente implementados. Ver [relatório e evidências dos ajustes](../evidencias/DEV-011-Ajustes/README.md).

### DEV-014 — Operacional → Ordens de serviço

O grupo Operacional aparece antes de Cadastros para o usuário autorizado. As rotas abaixo são relativas a `/app/{tenant:slug}`.

| Tela | Uso na homologação |
|---|---|
| OS-01 · `/work-orders` | Listagem paginada, pesquisa por número, cliente ou pedido, filtros por situação, cliente, responsável e previsão de entrega, opção Minhas OS. |
| OS-03 · `/work-orders/create` | Nova OS direta em página dedicada apenas quando a empresa permitir. Ao selecionar o cliente, o formulário sugere a primeira opção disponível de responsável, contato solicitante e endereço ou instalação. Os campos permanecem editáveis. Cliente e justificativa são necessários para salvar o primeiro rascunho. |
| OS-03 · `/work-orders/{record}/edit` | Editar rascunho, adicionar e remover itens. O cliente fica fixo após a criação. Serviços filtram tipos e equipamentos compatíveis. Cada item admite seu próprio local e modalidade. |
| Conferência · `/work-orders/{record}` | Revisar dados salvos e pendências. Liberar OS abre confirmação com nome do autorizador, meio, data e hora locais e referência fictícia. Após a confirmação, a página mostra a revisão 00 em consulta. |

Na criação da OS, **Cadastrar novo cliente** abre apenas a identificação básica. A seleção segue as mesmas regras de preenchimento automático da busca. Depois de salvar o primeiro rascunho, o cliente permanece fixo. Com um cliente ativo selecionado, **Cadastrar novo contato** e **Cadastrar unidade ou instalação** vinculam os dados diretamente ao cadastro desse cliente. Uma instalação criada em **Local previsto para este item** é selecionada apenas naquele item.

Em cada item, **Cadastrar novo serviço** usa o formulário do catálogo e cria um serviço ativo, com as mesmas regras de compatibilidade, modalidade, preço e documentação. Categorias e tipos de equipamento continuam em Configurações. Os atalhos exigem a permissão do cadastro de origem. **Salvar e selecionar** grava o cadastro permanentemente, mesmo se o usuário descartar a OS. Cancelar um painel alterado pede confirmação e mantém os demais dados da OS. Edição e inativação continuam nos módulos de origem.

Após escolher o serviço, a seção Itens e serviços apresenta **Por quantidade** como opção inicial para serviços que exigem equipamento. O usuário informa tipo e quantidade sem precisar identificar cada unidade. Em **Selecionar equipamentos**, a busca aceita código, nome, TAG ou série. A lista inclui apenas ativos compatíveis do cliente da OS. A seleção múltipla gera um item por equipamento ao salvar. Serviços que dispensam equipamentos preservam a opção **Sem equipamento**.

Em **Selecionar equipamentos**, quem pode cadastrar ativos encontra **Cadastrar novo equipamento**. O painel lateral reaproveita o cadastro básico, fixa o cliente da OS e sugere o tipo já indicado ou o único compatível. **Salvar e selecionar** grava o equipamento no cadastro permanente e o adiciona à seleção atual. O vínculo com a OS só é gravado ao salvar o rascunho. O recebimento físico continua independente.

A gravação do rascunho mantém a OS sem número e sem autorização de execução. A consulta da revisão 00 limita-se ao planejamento e à autorização registrada. A central operacional OS-02 permanece fora da DEV-014. Ver [evidências](../evidencias/DEV-014/README.md).


### DEV-015 — Central da OS e visitas técnicas

Após a liberação, a consulta apresenta Resumo, Planejamento e Execuções. Histórico aparece para quem possui `audit.view`. O resumo mostra o andamento operacional, os totais de execuções por situação e as quantidades planejadas por serviço e unidade. O planejamento utiliza o snapshot liberado. A lista de execuções mostra modalidade, local, técnico, início, término e situação, com paginação e acesso ao atendimento correspondente.

A nomenclatura **Registrar execução** foi aprovada para ambos os atendimentos, em campo e em laboratório. Registrar execução abre EXE-01 em página dedicada, com cliente e revisão de referência, modalidade, responsável, instalação do cliente ou local efetivo informado, horários reais opcionais e observações. Um atendimento iniciado ou concluído coloca a OS em execução. Execuções abertas admitem início e execuções em andamento admitem conclusão, por ações com confirmação e validação de horário. O usuário pode lançar atendimentos passados, preservando o horário e autor do registro. O filtro Minhas OS considera a responsabilidade pela OS ou por uma das execuções.

A permissão `executions.record` permite consultar OS liberadas da empresa ativa e registrar execuções próprias. Atribuir outro responsável exige também `work_orders.assign`. O fluxo fica disponível nas demonstrações autorizadas. A tela aplica a confirmação compartilhada de descarte de alterações. Os itens reais e registros técnicos são disponibilizados na DEV-016 e a custódia na DEV-017. O registro separado de atendimento desta etapa foi posteriormente retirado da interface pela homologação da DEV-016. Ver [evidências](../evidencias/DEV-015/README.md).


### DEV-016 — Execução individual por equipamento e serviço

A aba Execuções da central da OS abre os itens planejados, com identificação quando disponível, quantidade, situação e ação Registrar execução. Equipamentos já atendidos permitem abrir a ocorrência registrada diretamente. O técnico identifica os ativos de previsões genéricas e registra equipamentos ou serviços adicionais pela ação contextual. A lista das ocorrências mostra dados reais, técnico, modalidade, data e diferenças pendentes de avaliação. Modalidade, local e responsável são apresentados diretamente nos serviços registrados.

EXE-02 abre em página dedicada com serviço, equipamento, situação, datas reais, classificação e registro técnico manual. A opção Cadastrar novo equipamento reaproveita o painel lateral do cadastro básico, fixando o cliente da OS. As especificações permanentes têm edição própria autorizada. Fotos, planilhas e PDFs são anexados por ação contextual, com download privado. Cada alteração do registro técnico cria versão auditada quando o conteúdo muda. Repetir um serviço cria nova ocorrência. A divergência exige motivo e permanece sujeita à autorização aplicável.

A interface usa **Registrar execução** para o trabalho individual, inclusive serviços de laboratório ou sem equipamento. Na homologação, foi aprovada a retirada da ação separada de registro de atendimento. A execução individual contém modalidade, local, técnico e datas reais. A estrutura de contexto é preenchida automaticamente em cada registro, sem seleção de visita. Ver [evidências](../evidencias/DEV-016/README.md).

### DEV-017 — Recebimento de equipamentos

No grupo Operacional, REC-01 lista a última situação de custódia de cada combinação de atendimento e equipamento. A pesquisa e os filtros permitem localizar cliente, solicitação, OS, equipamento e situação. O atalho Recebimento da OS abre a mesma lista filtrada. Registrar recebimento abre um painel lateral para selecionar solicitação ou OS e um ou mais equipamentos do cliente. No detalhe da solicitação salva, o painel fixa a origem. A seção de recebimento mostra o histórico individual e o atalho Consultar e devolver. O cadastro básico rápido permite adicionar equipamento ainda desconhecido. Data real, contato, observações de integridade e evidência privada ficam no evento. A confirmação de descarte protege o preenchimento pendente.

As ações contextuais apresentam conferência, liberação para devolução, devolução e histórico conforme a situação e as permissões. A execução individual de laboratório apresenta a situação de custódia e o atalho para REC-01. A permissão de registro é `asset_custody.record`. A custódia é opcional em campo. Ver [evidências](../evidencias/DEV-017/README.md).

### DEV-018 — Próxima intervenção por equipamento e serviço

EXE-02 apresenta Próxima intervenção para o serviço executado com equipamento identificado. Os campos incluem data prevista opcional, origem, periodicidade opcional e observações ou justificativa. A alteração de uma definição já registrada utiliza o mesmo controle de versões do registro técnico, com motivo obrigatório. A seção de versões exibe o histórico das definições e das datas de referência.

No detalhe do equipamento, a seção Próximas intervenções apresenta uma linha por serviço, com última ocorrência por data real, próxima intervenção em destaque, situação relativa à data civil da empresa e ação Histórico. O filtro de prazo atua nos serviços do equipamento. O painel lateral Histórico apresenta as ocorrências do serviço selecionado, com data, condição, origem, periodicidade, observações e atalho autorizado para a execução. No celular, cada linha se adapta em um bloco com os mesmos dados essenciais. A indicação de confirmação técnica pendente aparece uma vez na seção. A ausência de data e as ocorrências ambíguas recebem indicação própria. A origem confirmada será integrada ao fluxo documental e de aprovação. Ver [evidências](../evidencias/DEV-018/README.md) e [ajuste visual](../evidencias/DEV-018-Ajustes/README.md).

### DEV-019 — Certificado de manômetro não acreditado

CER-01 apresenta os rascunhos na navegação Operacional > Certificados, com busca por cliente, equipamento e OS. Elaborar certificado abre a seleção breve de uma execução realizada com equipamento identificado, classificação não acreditada e modelo nativo definido no serviço. O atalho da execução individual abre a elaboração contextual ou o rascunho existente. O serviço de demonstração pode configurar o modelo nativo não acreditado no catálogo.

CER-02 abre a revisão 00 em página dedicada, com identificação da OS, cliente, equipamento, serviço e data real. O editor mantém abas Procedimento, Padrões e rastreabilidade, Resultados de calibração e Observações e datas. As linhas de resultados e padrões são manuais e os dados já registrados na execução e previsão de intervenção são aproveitados ao criar o rascunho. O botão Salvar rascunho grava o conteúdo versionado; Prévia PDF abre a versão salva em rota autenticada, identificada como rascunho de demonstração sem validade técnica. A conferência, assinatura, numeração final e publicação pertencem às próximas etapas. Ver [evidências](../evidencias/DEV-019/README.md).

### DEV-020 — Conferência e aprovação

CER-01 apresenta as situações Rascunho, Para conferir, Para aprovar, Devolvido e Aprovado, com filtro de situação. Para conferir e Para aprovar são projeções do estado aguardando aprovação conforme o evento de conferência.

No editor, Enviar para conferência salva o conteúdo, verifica as pendências e registra o PDF candidato. A página mostra as ações disponíveis de acordo com a situação e as permissões efetivas. A conferência e a aprovação consultam o PDF candidato persistido e os dados em leitura. Devolver exige uma descrição das correções necessárias. A reabertura após aprovação pede motivo e registra a invalidação. Histórico abre painel lateral com eventos, autoria, data, motivo, autorização técnica e arquivos candidatos. O rascunho pode atualizar as especificações permanentes vinculadas quando complementadas no equipamento. Ao aprovar, a interface apresenta o responsável pela conferência e aprovação. Ver [evidências](../evidencias/DEV-020/README.md).

### DEV-021 — Geração e publicação segura

CER-01 acrescenta a situação Publicado e apresenta a numeração atribuída ao certificado. CER-03 permite Publicar certificado após aprovação do candidato numerado. A confirmação nativa explica a publicação de demonstração; durante o processamento, a página atualiza o estado da solicitação. Falha apresenta a mensagem e permite tentar novamente. O certificado publicado permanece em leitura, com data de publicação, integridade registrada, Visualizar PDF, Baixar PDF e histórico. A próxima intervenção do equipamento passa a apresentar a confirmação proveniente do certificado vigente publicado. A página pública de consulta pelo QR pertence à DEV-022. Ver [evidências](../evidencias/DEV-021/README.md).

### DEV-022 — Verificação de certificado

PUB-01 abre a URL do QR sem login. A página responsiva apresenta o resultado do registro, situação vigente, número, revisão, emissor e data de emissão do snapshot. A mensagem de demonstração sem validade técnica permanece visível. A resposta para token desconhecido, reservado ou indisponível informa que não foi localizada uma revisão publicada; limite excedido informa aguardar nova consulta. O prazo e os dados privados permanecem no acesso autorizado. Não há link para PDF na página pública. Ver [evidências](../evidencias/DEV-022/README.md).

**Ajuste aprovado para DEV-033:** a modalidade PDF externo disponibilizará a ação Baixar QR Code (PNG) da revisão preparada, antes de importar o PDF final para conferência e aprovação. A inserção externa deve respeitar o procedimento de assinatura homologado.

### DEV-023 — Conta e portal inicial

CLI-02 apresenta a seção Acesso ao portal com situação, nome e e-mail do usuário vinculado, ou o convite pendente. Gerar convite abre painel lateral com nome e e-mail; após gerar, o link é apresentado uma vez para compartilhamento manual com o destinatário. O operador pode cancelar o convite pendente ou desativar o acesso em confirmação central. Um novo convite permite reativar ou substituir a conta vinculada, mantendo o histórico.

POR-01 abre `/portal/{tenant}/login`; `/portal/{tenant}/activate` recebe convite de uso único para definição/confirmação de senha. POR-02/03 na DEV-023 utilizam a página `/portal/{tenant}` com lista responsiva dos certificados publicados vigentes, número, revisão, equipamento, serviço, emissão e Baixar PDF. Quando a identidade possui mais de um vínculo no tenant, Selecionar cliente exige uma escolha explícita; Trocar cliente permite voltar à seleção. A ação Sair encerra o guard do portal. A página vazia informa que os certificados serão disponibilizados após publicação. O funcionário e o cliente têm autenticações e escopos próprios. Ver [evidências](../evidencias/DEV-023/README.md).

### DEV-024 — Jornada integrada e revisão de UX

Na central da OS, cada execução registrada apresenta o número ou atalho do certificado associado e sua situação, quando o perfil possui autorização documental. A ação genérica Registrar execução permanece nas demais abas; na aba Execuções, usar o item planejado ou Adicionar equipamento ou serviço. No planejamento, os itens de laboratório exibem a modalidade; o endereço/instalação do cliente permanece no cabeçalho e o local efetivo na execução. Itens de campo apresentam o local planejado quando definido. O fluxo integrado demonstra recebimento, OS direta, execução, certificado, publicação, portal e devolução. Ver [evidências](../evidencias/DEV-024/README.md).

### DEV-028 — Encerramento da OS

Na central da OS liberada, a aba Encerramento apresenta a situação geral e os impedimentos, seguida por Destinação dos itens planejados e Documentos obrigatórios. Cada saldo mostra quantidade prevista, executada, destinada e em aberto. O usuário autorizado pode registrar uma dispensa, não realização ou substituição conciliada em painel lateral, com dados da autorização efetivamente obtida. Documentos mostram publicação, impedimento, pendência ou destinação formal. A ação Reverter exige justificativa. Concluir OS fica disponível ao responsável com permissão quando todos os controles estão atendidos; a confirmação central exige o motivo da conclusão. A OS concluída exibe data, responsável e justificativa em leitura. Ver [evidências](../evidencias/DEV-028/README.md).


### Evolução de instalações e setores (19/12/2026)

- Configurações → Instalações e setores: listagem de tipos com gestão contextual dos setores, quantidade de instalações vinculadas e ações de ativação/inativação e edição em painel lateral.
- CLI-02: instalações permanecem no cliente; tipo, nome, código externo e campos opcionais, inclusive dados de embarcação. Endereço principal permanece no cadastro do cliente.
- ATV-01/02: filtro de instalação e setor, seleção opcional dependente do cliente/instalação, cadastro rápido autorizado, histórico de movimentação no detalhe, ação em massa com seleção de equipamentos do mesmo cliente.
- OS e EXE-02: local padrão, herança ou substituição explícita no item, local efetivo e justificativa de divergências. Manter os fluxos de revisão e conciliação.
- CER-02: mostrar localização congelada da execução; ação de correção justificada no rascunho. Prévia de demonstração v3/v4 com Navio/Unidade, endereço e localização da instalação. Modelos reais serão desenvolvidos com as referências disponibilizadas no Google Drive da SEND e homologados antes do uso oficial.

### DEV-029A — Solicitação do Cliente

Em Comercial → Solicitações, a lista abre em Todas e indica quantas estão pendentes e em rascunho. A busca por cliente e os filtros de situação, cliente, responsável e período ajudam a localizar o atendimento. A página Nova solicitação mostra atendente e data automáticos, cliente, contato, unidade, prazo, observações e itens. Quando o serviço for desconhecido, basta descrever o pedido e indicar a quantidade. A seleção de equipamento ou tipo funciona mesmo sem serviço. Os demais detalhes ficam recolhidos até o usuário precisar deles.

Após salvar, o detalhe reúne itens, anexos e histórico. No rascunho, editar, anexar arquivos individualmente ou confirmar o encaminhamento ao comercial. O menu de contexto permite cancelar com justificativa enquanto a solicitação estiver em rascunho ou aguardando proposta. Gerar proposta abre PRO-02 com os dados recebidos e acesso à origem em nova aba. Só a gravação bem-sucedida da proposta encerra a conversão. Consultar os [cenários de homologação](../evidencias/DEV-029A/README.md).

### DEV-029A.1 — Instruções técnicas por item

Em PRO-02, **Instruções técnicas** e **Observações comerciais** informam onde cada texto será publicado. Ambos aparecem no PDF do cliente. A OS recebe as instruções e mantém um espaço independente para a observação operacional. O detalhe da OS e o comparativo entre revisões identificam o novo campo.

Em **Registrar execução**, a seção **Instruções técnicas** aparece antes do formulário quando o item previsto contém orientações. Trocar o item atualiza o texto. Selecionar serviço adicional sem vínculo remove a seção. Execuções registradas preservam a referência original. Ver [telas em desktop e celular](../evidencias/DEV-029A.1/README.md).

### DEV-029A.2 — Campos do equipamento na solicitação

Em CFG-01, **Campos técnicos** permite selecionar Fabricante e Modelo e definir **Exibir na solicitação** por campo. A prévia indica **Na solicitação** ao lado de cada dado habilitado. O controle de obrigatoriedade na conferência e aprovação funciona separadamente.

Em **Comercial → Solicitações**, cada item mostra **Dados do equipamento** apenas quando há campos configurados. O equipamento cadastrado identifica seu tipo e fornece sugestões. O atendente pode corrigi-las ou apagá-las só para esse pedido. A troca de seleção pede confirmação quando há informações a perder. O serviço pode continuar a identificar.

Em **Instruções do serviço**, registrar a faixa pedida junto aos pontos de calibração ou às observações. Rascunhos antigos com faixa preenchida conservam o campo original. Em PRO-02, **Consultar item da solicitação** abre diretamente a linha de origem para usuários autorizados. Ver [roteiro e capturas](../evidencias/DEV-029A.2/README.md).

### DEV-029 — Propostas comerciais e técnico-comerciais

PRO-01 disponibiliza a lista de propostas no grupo Comercial, com cliente, modelo, validade, valor e situação Rascunho. PRO-02 usa página dedicada para seleção de cliente, modelo, itens, resumo financeiro e escopo/condições. Quantidade genérica, equipamento identificado e serviço sem equipamento seguem a compatibilidade do catálogo; os preços sugeridos podem ser negociados. Desconto por item é expresso em reais e os totais são atualizados à medida que os campos são preenchidos. Responsabilidades aparecem no modelo técnico-comercial e condições adicionais são expansíveis. PRO-03 consulta os dados salvos e permite editar rascunho. PDF, formalização e decisões serão disponibilizados nas próximas etapas. Ver [evidências](../evidencias/DEV-029/README.md).

### PRO-02 e PRO-03 — localização do equipamento na proposta

Em campo, ao selecionar um equipamento, conferir unidade, setor e local exato em leitura. Se faltar unidade, a tela mostra **Localização não cadastrada** e mantém o detalhe disponível. **Cadastrar localização** ou **Editar localização do equipamento** abre o painel lateral para quem pode editar o cadastro. Salvar atualiza todas as linhas em campo do mesmo equipamento, inclusive quando a proposta ainda não foi salva. Descartar a proposta mantém a movimentação. Registrar orientações temporárias em **Instruções técnicas**.

Nos demais itens em campo, **Local de execução do serviço** é opcional. Sem escolha, o campo indica a unidade geral. Em laboratório, a localização do item fica oculta. A consulta indica os itens divergentes que precisam de conferência. Editar e salvar o rascunho para atualizar a prévia e habilitar a emissão.

### DEV-030 — PDFs e histórico de propostas

PRO-01 exibe número comercial, revisão em consulta, modelo, data, validade, valor e situação. PRO-03 permite Prévia PDF no rascunho e **Emitir proposta** por confirmação central. A revisão emitida apresenta Aguardando aprovação, Visualizar PDF, Baixar PDF e Nova revisão quando aplicável. A criação da revisão exige motivo e abre o editor de rascunho. O histórico permite consultar cada revisão e baixar seu PDF original, indicando a revisão corrente, anterior e em elaboração, com valor, autoria, data e motivo. O modelo comercial apresenta itens, escopo e condições; o técnico-comercial também apresenta as responsabilidades aplicáveis. Ver [evidências](../evidencias/DEV-030/README.md).


### DEV-INT-02 · Compartilhamento no detalhe da proposta

Em PRO-03, abrir **Enviar ao cliente** para visualizar o PDF, copiar o link, escolher canais e destinos e conferir o texto por pessoa. O menu do link oferece revogação. Após decisão, a revogação permanece no detalhe. Abaixo do documento, **Histórico de envios** agrupa os resultados por lote, com filtros, detalhe protegido e reenvio individual. A rota HTTPS `/p/{token}` exibe somente o PDF compartilhado.

Em Configurações, **Empresa → Comunicação** controla a edição por envio. **Modelos de mensagens** permite editar por canal e restaurar o padrão mediante confirmação. **Integrações** distingue a amostra de teste da referência comercial do Chait.

### DEV-031 — Aceite da proposta e vínculo com a OS

Na proposta direta, Iniciar solicitação de recebimento cria o vínculo com o mesmo cliente. Uma solicitação já existente pode ser consultada. Vincular OS em rascunho só aparece quando a empresa permite criação direta. **Registrar resposta do cliente** abre um painel lateral para informar o aceite ou a recusa, quem respondeu, a data e a hora da resposta, o meio e a referência ou o comprovante. O histórico apresenta a situação, data, responsável, evidência e revisão comercial aprovada; o vínculo permite abrir a OS conforme autorização. A OS exibe o vínculo comercial e a situação do planejamento, com ação Aplicar planejamento comercial quando necessária. A liberação usa a confirmação operacional existente. Configurações → Empresa contém a opção **Exigir proposta aprovada para criar uma OS**. A solicitação do cliente é opcional no rascunho operacional. Ver [evidências](../evidencias/DEV-031/README.md).

### Proposta única e responsabilidades na OS — decisão de 19/12/2026

Esta decisão atualiza PRO-02 e mantém o histórico das entregas DEV-029 a DEV-031. PRO-01 preserva o filtro e a identificação do modelo. PRO-02 mostra o título do PDF em leitura no cabeçalho de Responsabilidades das partes. A seção opcional inicia recolhida se vazia e abre com conteúdo, erro ou divergência de rascunho anterior. Recolher preserva os textos. O aviso orienta o comercial a excluir preços e condições comerciais desses campos. Condições adicionais inicia recolhida.

PRO-03 orienta a conferir e salvar rascunhos divergentes antes de disponibilizar Prévia PDF e Emitir proposta. Na OS, o resumo, o planejamento e o detalhe de cada revisão mostram as partes com conteúdo acordado, em leitura. Comparar revisões identifica mudanças por parte. Uma OS direta ou sem responsabilidades não exibe a seção.

### DEV-032 — Modelos nativos acreditado e não acreditado

O catálogo permite escolher separadamente o modelo de certificado para cada classificação. CER-01 identifica a classificação de cada documento. CER-02 seleciona automaticamente o modelo aplicável à execução realizada, mantém as abas existentes de edição, integra os campos manuais da referência SEND e permite prévia privada. A conferência e a aprovação seguem o fluxo já existente, com autorização técnica correspondente à classificação.

### DEV-033 — Importação de PDF externo

CER-01/02 também permitem elaborar a partir da execução cujo serviço espera PDF externo. A ação Preparar identificação reserva número e QR da revisão; Baixar QR Code entrega o PNG privado para inclusão no documento externo. Importar PDF abre painel lateral para anexação e confirmação da identidade. O detalhe apresenta o original preservado e a pendência de tratamento, quando aplicável. A conferência do PDF exato, aprovação e publicação seguem o fluxo documental; arquivos assinados incompatíveis aguardam tratamento homologado.

### DEV-034 — Revisão e histórico de certificados

CER-02/03 disponibilizam Nova revisão mediante permissão e justificativa, com detalhe da revisão e lista de versões. A revisão publicada continua indicada como Vigente durante a elaboração. Cada revisão pode ser consultada pelo caminho `/certificates/:id/revisions/:rev/edit` e tem PDF histórico autorizado. A consulta principal `/certificates/:id` abre a revisão mais recente. PUB-01 informa a situação substituída após a publicação da sucessora, preservando o QR anterior.

### DEV-035 — Cancelamento documental

CER-03 oferece Cancelar revisão somente no documento publicado vigente e para permissão específica, com motivo e confirmação central em cor de ação destrutiva. O detalhe permanece consultável com histórico, motivo e PDF preservado. PUB-01 informa Cancelado na consulta daquele QR; a revisão deixa a lista de documentos vigentes no portal.

DEV-036/037: POR-03/05/06 dispõem de abas vigentes/histórico, detalhes, filtros e prazos por serviço. A seleção do ZIP é por página atual, com contador, preparação e entrega autenticada temporária. Histórico não habilita download. A falha orienta nova seleção.

DEV-038/039: ATV-01 e POR-05 filtram os prazos atuais por serviço, situação e intervalo antes de paginar. APP-01 mostra as filas operacionais autorizadas com atalhos filtrados; AUD-01 apresenta eventos do tenant, filtros e detalhe somente leitura.
