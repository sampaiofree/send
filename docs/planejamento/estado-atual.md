# O que está implementado no SEND

[Índice](../README.md) · [Pendências para análise](pendencias.md) · [Planejamento e DoD](Planejamento_Desenvolvimento_MVP.md) · [Evidências](../evidencias/README.md)

**Revisão de 23/12/2026.** Leitura da árvore de trabalho local, incluindo alterações ainda sem commit sobre `131f2f8`. O quadro descreve o comportamento identificável no código. Os resultados de execução estão datados nos relatórios de cada entrega. Esta revisão foi exclusivamente documental.

[Resumo das decisões](pendencias.md#decisões-prioritárias) · [Cobertura de RF-01 a RF-16](#cobertura-por-requisito) · [Fluxo do atendimento](#atendimento-centralizado--22122026) · [Operação e homologação](#operação-e-homologação)

## O que muda conforme a empresa

| Condição | Comportamento observado |
|---|---|
| Sem formato de Atendimento na empresa | Continuam os destinos anteriores. Para criar uma proposta por esse caminho, a [gravação](../../app/Actions/Proposals/SaveProposalDraft.php) exige uma solicitação de origem. A criação direta de OS depende da política comercial. |
| Empresa conciliada e navegação ativa | A lista **Atendimentos** reúne solicitações, propostas e OS visíveis ao perfil. **Novo atendimento** abre uma solicitação para quem pode criá-la. Na falta dessa permissão, quem pode criar proposta começa por ela. [Entrada](../../app/Filament/Resources/ServiceCaseResource/Pages/ListServiceCases.php) · [Acesso](../../app/Services/ServiceCases/CaseAccess.php) |
| Empresa conciliada e menu centralizado desativado | `ServiceCase::enabled()` continua verdadeiro. Ocultar o menu por `SERVICE_CASE_NAVIGATION` preserva a identidade, os vínculos e a numeração centralizada. [Condições](../../app/Models/ServiceCase.php) · [Configuração](../../config/ui.php) |
| Piloto fora da demonstração | A [conciliação](../../app/Actions/ServiceCases/TransitionCases.php) e os fluxos protegidos por ambiente ainda exigem preparação. A simples ativação do menu não habilita a operação oficial. |

**Local** indica funcionalidade encontrada no projeto. **Demonstração** sinaliza restrições de ambiente ou de empresa no fluxo. As duas classificações são independentes do aceite da SEND. As novas propostas, OS e versões nativas de manômetro saem sem a marca de demonstração. Permanecem a indicação de rascunho nas prévias aplicáveis e o aviso de ausência de validade técnica nos certificados. [Mudanças e verificação local](../evidencias/DEV-ATD/README.md#cancelamento-de-solicitações-e-identificação-dos-documentos)

## Cobertura por requisito

| Requisito e entregas | Situação observada | Como conferir |
|---|---|---|
| RF-01 · DEV-001–007, 040 e equipe | **Local.** Empresas e vínculos isolados, painel SaaS, convite do proprietário, resolução de legado, atuação por perfil, papéis cumulativos, autorização técnica, configurações e logotipo privado. | [Equipe e perfis](../evidencias/Equipe-e-perfis/README.md) · [Autorização](../../tests/Feature/Authorization) |
| RF-02 · DEV-009, 046–047 | **Local.** Clientes, contatos, endereços, instalações, embarcações e catálogo de setores. O [cadastro rápido](../evidencias/DEV-009/README.md#cliente-e-contato-em-painéis-separados) separa o cliente e seus telefones da pessoa cadastrada em **Solicitante**. Convites de portal têm restrição própria. | [Clientes](../evidencias/DEV-009/README.md) · [Instalações](../evidencias/DEV-046-050/README.md) |
| RF-03 · DEV-010–011, 047–050 | **Local.** Tipos versionados, cadastro básico, complementação técnica, histórico de movimentos, localização e cópias documentais. | [Equipamentos](../evidencias/DEV-011-Ajustes/README.md) · [Localização](../../tests/Feature/Assets) |
| RF-04 · DEV-012 | **Local.** Serviços, categorias, [preços por classificação](../evidencias/Precos-por-classificacao/README.md), prevenção de duplicidade, compatibilidade e padrões de documentação. | [Catálogo](../evidencias/DEV-012/README.md) |
| RF-05 · DEV-029A, 029A.1, 029A.2, 029–031 | **Demonstração.** Na ficha, solicitação opcional, anexos, instruções, campos por tipo, preços por acesso e conversão. Proposta direta ou originada do pedido, rascunho com complementação de itens importados, emissão em FM-COM-001 Rev. 07, revisão, decisão manual e histórico. | [Solicitações](../../tests/Feature/CustomerRequests) · [Propostas](../../tests/Feature/Proposals) |
| RF-05 · DEV-INT-01/02 | **Local, com envio comercial restrito.** Configuração de SMTP e Chait, testes de canal, modelos, prévia, link revogável, confirmação por destinatário, fila e histórico. Entrega externa ainda precisa de prova. | [Integrações](../evidencias/DEV-INT-01/README.md) · [Compartilhamento](../evidencias/DEV-INT-02/README.md) |
| RF-06 · DEV-014–015, 027, 031, 049 | **Demonstração.** Criação direta condicionada à política comercial, rascunho no primeiro aceite, liberação, PDF privado, revisão, cancelamento com motivo, responsáveis, visitas e locais. | [Política comercial](../../app/Services/WorkOrders/CommercialPolicy.php) · [Integração](../../tests/Feature/Proposals/CommercialIntegrationTest.php) |
| RF-07 · DEV-015–017, 049–050 | **Demonstração.** Custódia por equipamento na solicitação salva, continuidade na OS, devolução, execução por item, anexos e registros técnicos. | [Custódia](../evidencias/Recebimento-na-solicitacao/README.md) · [Execução](../../tests/Feature/Executions) |
| RF-08 · DEV-025–028 | **Demonstração.** Comparativo, divergências, conciliação, evidências, revisões do planejamento, bloqueios por item e encerramento. | [Conciliação](../evidencias/DEV-026/README.md) · [Encerramento](../evidencias/DEV-028/README.md) |
| RF-09 · DEV-008, 019, 032–033, 050 | **Demonstração.** Dois modelos nativos para manômetro, acreditado e não acreditado. PDF externo com identidade e QR preparados previamente. O original incompatível permanece pendente. | [Modelos](../evidencias/DEV-032/README.md) · [PDF externo](../evidencias/DEV-033/README.md) |
| RF-10 · DEV-020–021, 024, 028 | **Demonstração.** Conferência, devolução, aprovação com habilitação, revalidação do conteúdo e publicação individual em fila. | [Publicação](../../app/Actions/Certificates/PublishCertificateRevision.php) · [Testes](../../tests/Feature/Certificates) |
| RF-11 · DEV-022, 034–035 | **Demonstração.** QR por revisão, consulta pública mínima, substituição, cancelamento e preservação do histórico. | [Verificação](../../app/Services/Certificates/PublicCertificateVerification.php) · [Cancelamento](../evidencias/DEV-035/README.md) |
| RF-12 · DEV-018, 038 | **Local.** Periodicidade opcional do serviço, sugestão pela data real, edição justificada, histórico e filtros por equipamento e serviço. Sem documento, o prazo é confirmado na execução. Com documento, a publicação confirma o prazo. | [Intervenções](../../app/Services/Interventions) · [Evidências](../evidencias/DEV-018/README.md#periodicidade-do-serviço-e-confirmação-na-execução) · [Filtros](../evidencias/DEV-038/README.md) |
| RF-13 · DEV-023, 036–037 | **Demonstração.** Convite por link, login, seleção de cliente, equipamentos, histórico, arquivos vigentes, ZIP privado e troca de senha autenticada. | [Portal](../evidencias/DEV-036/README.md) · [Lotes](../evidencias/DEV-037/README.md) |
| RF-14 · DEV-013, DEV-ATD-01 | **Local.** Séries, contadores, bloqueio transacional, separação por classificação e ajustes com motivo. Em empresas conciliadas, proposta e OS herdam a referência do atendimento em registros distintos. | [Numeração](../../app/Services/Numbering) · [Testes](../../tests/Feature/Numbering) |
| RF-15 · DEV-004, 007, 039–041 | **Local.** Eventos administrativos e operacionais, consulta autorizada e autoria real durante atuação por perfil. | [Auditoria](../../app/Services/Audit/ActivityRecorder.php) · [Regressão](../evidencias/DEV-041/README.md) |
| RF-16 · DEV-005, 024, 039, 039.1, 040 e UX | **Local.** Painéis responsivos com [temas claro, escuro e do sistema](../evidencias/Temas/README.md), visão geral por perfil, formulários sob demanda, descarte protegido e exibição progressiva. Itens editáveis na solicitação, proposta e planejamento da OS. A revisão visual por perfil usou dados fictícios. | [Mapa](../ux/Mapa_Telas_Navegacao_MVP.md) · [Padrões e evidências](../ux/README.md) |

## Pontos em que o produto evoluiu

- **Perfis.** A titularidade pertence ao vínculo e independe do nome de qualquer perfil. O primeiro aceite do convite de proprietário cria Administrativo, Comercial e Técnico. As empresas existentes conservam os perfis anteriores. O seletor do titular não altera as atribuições. O painel apresenta somente as permissões delegáveis, agrupadas em até oito categorias do [catálogo de 38 permissões](../../app/Filament/Support/PermissionGroups.php), com contadores, seleção em grupo e confirmação de impacto na exclusão. [Regras de equipe](../modulos/administracao/SEND-PRD-Equipe-e-Permissoes-v1.0.md)
- **Acesso comercial.** Consultar a solicitação não concede acesso aos valores. A negociação no rascunho depende do acesso comercial e das ações permitidas. Depois do encaminhamento na ficha, a solicitação fica em consulta e o comercial ajusta a proposta. A criação a partir da solicitação exige também permissão de conversão. [Política](../../app/Policies/CustomerRequestPolicy.php) · [Conversão](../../app/Actions/CustomerRequests/ConvertCustomerRequest.php)
- **Proposta e OS.** Novas propostas usam [um modelo de saída](../../app/Services/Proposals/ProposalSnapshot.php). As revisões antigas conservam os arquivos originais. O primeiro aceite válido cria a OS em rascunho quando necessário. A custódia pode preceder o aceite. A liberação e o registro da execução são decisões distintas. [Proposta única](../modulos/comercial/SEND-proposta-unica.txt) · [Recebimento](../modulos/operacao/SEND-recebimento-na-solicitacao.txt)
- **Documentos e filas.** O portal prepara o ZIP sob demanda e o agendador prevê a expiração dos lotes. Os jobs existentes tratam publicação, entrega de propostas e PDF de demonstração. Os nomes de jobs do desenho inicial estão no [histórico](../historico/arquitetura.md).
- **Fila de trabalho.** A central da OS reúne visitas e comparação. A consulta do QR usa `/certificate-verification/{token}`. O link da proposta usa `/p/{token}` e tem outra finalidade. [Rotas](../../routes/web.php)

## Atendimento centralizado · 22/12/2026

[Especificação DEV-ATD](../SEND-PRD-Atendimento-Centralizado-v1.0.md) · [Evidências e limites](../evidencias/DEV-ATD/README.md)

**Numeração.** No primeiro salvamento válido de um novo pedido, o [registro de Atendimento](../../app/Services/ServiceCases/CaseRegistry.php) atribui o número. O [alocador](../../app/Services/Numbering/DocumentNumberAllocator.php) usa esse número em dois momentos distintos, na emissão da proposta e na liberação da OS. As revisões avançam separadamente e os documentos antigos preservam sua identificação. As séries de certificados e laudos continuam independentes. A [tela de numeração](../../app/Filament/Pages/NumberingSettings.php) exibe uma única prévia de Atendimento para proposta e OS nas empresas conciliadas, sem reservar número.

A ficha e os editores vinculados substituem o menu geral pelas áreas autorizadas do atendimento. O retorno recupera a lista com o estado anterior. O ajuste reutiliza as permissões e as rotas atuais, sem migração. [Verificação local e capturas](../evidencias/DEV-ATD/README.md#menu-lateral-do-atendimento)

Na demonstração local da Atlas com exigência de aprovação, **Atendimentos** exclui as OS diretas da consulta do painel. A conferência local passou de 30 para 12 fichas, preservando os registros e a numeração. [Verificação](../evidencias/DEV-ATD/README.md#os-diretas-na-demonstração-atlas)

### Abertura, perfis e etapas

[**Fluxo** abre primeiro](../evidencias/DEV-ATD/README.md#fluxo-como-primeira-aba) ao selecionar uma ficha na lista, seguido de **Atendimento** e **Itens**. A ficha apresenta marcos conectados, etapa atual, indicadores, custódia, documentação e pendências por acesso. A etapa atual permanece destacada e [Histórico fica no menu lateral](../evidencias/DEV-ATD/README.md#atalhos-na-aba-fluxo). Usa as permissões e os registros existentes. [Cenários e capturas locais](../evidencias/DEV-ATD/README.md#fluxo-do-atendimento)

A ficha mostra o status do documento mais avançado que o perfil pode consultar. A OS tem prioridade sobre a proposta e a proposta sobre a solicitação. O Atendimento não tem status, cancelamento ou conclusão próprios. [Status por etapa](../evidencias/DEV-ATD/README.md#status-por-etapa)

A [barra de avanço](../produto/Catalogo_de_Status.md#barra-de-avanço-do-atendimento) mostra a etapa e a ação autorizada em cada aba. Em **Fluxo** a ação aparece no cartão atual. A [orientação da barra](../evidencias/DEV-ATD/README.md#conclusão-da-solicitação-e-orientação-da-barra) explica o botão disponível. O fluxo distingue a conclusão da solicitação da espera pela proposta. Os editores dedicados mantêm a etapa junto ao título. [Verificação local](../evidencias/DEV-ATD/README.md#barra-de-avanço-do-atendimento) Em **Itens**, **Adicionar item** atualiza também o painel lateral, inclusive na primeira inclusão após abrir o atendimento. [Verificação funcional](../evidencias/DEV-ATD/README.md#etapa-no-cabeçalho-e-primeiro-item)

**Atendimento** reúne os anexos privados da solicitação e permite cancelar o rascunho no bloco do cliente. O encaminhamento ao comercial fica na barra. Os blocos autorizados começam abertos e podem ser recolhidos. Na abertura por solicitação, a seleção do cliente revela os campos de **Dados do cliente** e **Informações do atendimento**. A aba **Atendimento** abre em consulta. **Dados do cliente**, **Editar** e o menu de opções ficam lado a lado no cabeçalho de **Cliente e solicitante**, conforme as permissões. No celular, as ações usam ícones com nomes acessíveis. Quem pode consultar o cadastro do cliente pode abrir o painel lateral **Dados do cliente** para ver identificação, situação, telefones, e-mail, endereço principal, observações, pessoas de contato e unidades ou instalações. **Abrir cadastro** abre o cliente em outra aba. No rascunho, **Editar** abre os campos de **Cliente e solicitante** na própria ficha para quem gerencia solicitações. O [solicitante ativo do cliente](../evidencias/DEV-ATD/README.md#solicitante-obrigatório-na-edição) é obrigatório também na edição. A data desejada fica oculta e valores existentes são preservados. O [solicitante obrigatório](../evidencias/DEV-ATD/README.md#solicitante-na-abertura) é selecionado automaticamente quando há só um contato ativo. [Salvar e ir para Itens](../evidencias/DEV-ATD/README.md#novo-atendimento) abre a ficha com o pedido em rascunho e a lista de itens vazia. [Verificação local](../evidencias/DEV-ATD/README.md#pedido-e-anexos-na-ficha)

**Encaminhar ao comercial** exige cliente ativo, solicitante ativo desse cliente e pelo menos um item salvo. A confirmação conclui a solicitação e preserva seus dados, itens e anexos para consulta. Os ajustes seguintes são feitos na proposta. As alterações documentais exigem confirmação antes da primeira gravação e quando passam a afetar a OS. Acompanhamento interno e planejamento impresso são independentes. [Edição e revisões](../evidencias/DEV-ATD/README.md#edição-e-revisões)

**Cancelamento.** Nos dois fluxos, a [política da solicitação](../../app/Policies/CustomerRequestPolicy.php) exige `customer_requests.view` e `customer_requests.cancel` para cancelar o rascunho com justificativa. Na ficha, é preciso que alterações sejam permitidas e que não haja proposta, OS ou devoluções pendentes. A [política da OS](../../app/Policies/WorkOrderPolicy.php) exige `work_orders.cancel` e acesso à OS em estado elegível. O [cancelamento da OS](../../app/Actions/WorkOrders/CancelWorkOrder.php) registra a autoria e o motivo. As devoluções e o histórico continuam disponíveis.

### Cadastro e itens

**Cadastros.** A [busca e prevenção de duplicidade](../evidencias/Cadastros/README.md) abrange equipamentos do cliente, tipos, serviços e categorias. Os painéis rápidos permitem aproveitar registros ativos. Coincidências prováveis exigem confirmação auditada.

**Cadastrar equipamento** permite criar e selecionar o tipo sem perder os dados do painel. A revisão também cobriu os vínculos de cliente, instalação, tipo de instalação, setor, categoria e tipos compatíveis nos [formulários relacionados](../evidencias/DEV-ATD/README.md#atalhos-de-cadastros-relacionados).

Na aba **Itens**, o cadastro rápido de tipo de equipamento cria e seleciona um tipo ativo no catálogo da empresa para quem pode editar a solicitação e gerenciar tipos. [Verificação de acesso e seleção](../evidencias/DEV-ATD/README.md#cadastro-rápido-de-tipo-de-equipamento)

Em **Itens**, quem pode escolher o serviço e gerenciar o catálogo pode [cadastrar e selecionar um serviço](../evidencias/DEV-ATD/README.md#serviço-no-item) sem sair da solicitação. O painel sugere o tipo de equipamento e permite ajustar a compatibilidade antes de salvar.

**Itens** fica logo abaixo de **Atendimento** na lateral e reúne os equipamentos e serviços. Os dados do cliente e do solicitante continuam em **Atendimento**. A consulta respeita as permissões já existentes. [Verificação local](../evidencias/DEV-ATD/README.md#itens-na-lateral-do-atendimento)

**Itens** abre a tabela da ficha com uma linha por equipamento e serviço. Quantidade e valor admitem edição direta quando permitida. O painel lateral reúne os demais campos. Na proposta, a [seleção de equipamentos](../evidencias/DEV-ATD/README.md#equipamentos-no-item-da-proposta) aparece antes do campo de tipo ou de equipamento do cliente. [Instruções técnicas e Observações comerciais](../evidencias/DEV-ATD/README.md#textos-do-item-da-proposta) ficam sempre visíveis, cada uma na largura do painel. Salvar uma linha preserva as mudanças pendentes nas outras. [Tabela e painel lateral](../evidencias/DEV-ATD/README.md#tabela-da-aba-itens)

A edição de itens usa linhas compactas e painel lateral. Na solicitação e na proposta da ficha, a [inclusão progressiva](../evidencias/DEV-ATD/README.md#inclusão-progressiva-de-itens) começa pelo equipamento e seleciona o único serviço compatível. **Sem equipamento** abre o relato e as opções sem exigência de ativo. Na solicitação, [preço sugerido e total](../evidencias/DEV-ATD/README.md#valores-e-observação-do-item) ficam lado a lado e a observação ocupa a largura do painel. Na ficha, o seletor mostra a modalidade herdada. No pedido, o painel traz o link de cadastro abaixo do equipamento e os pontos de calibração. O [local do serviço](../evidencias/DEV-ATD/README.md#local-do-serviço-por-item) aparece em campo e acompanha a unidade do atendimento, salvo escolha explícita. A migração 000067 registra a escolha por item. A escolha permanece separada do cadastro do equipamento, inclusive na proposta e na OS. [Verificação do painel](../evidencias/DEV-ATD/README.md#painel-de-inclusão-e-edição-de-item) Na criação da solicitação, a lista de modalidades indica se o serviço ocorre dentro ou fora da SEND. A modalidade padrão é herdada pelos itens flexíveis, respeitando exceções manuais e as restrições do catálogo. A migração aditiva 000063 guarda o padrão e as escolhas individuais sem alterar emissões anteriores. Os testes locais de modalidade constam no [relatório DEV-ATD](../evidencias/DEV-ATD/README.md). A homologação com usuários permanece aberta. O [painel da proposta](../evidencias/DEV-ATD/README.md#atalho-para-o-item-de-origem) preserva o vínculo com a solicitação sem exibir o link para a tela avulsa.

### Proposta, OS e execução

**Editar** permanece nos blocos comerciais e operacionais autorizados, em Itens e nas folhas editáveis de Proposta e Ordem de serviço. Salvar ou cancelar a edição retorna à aba de origem. A ficha mostra o solicitante e o local em elaboração sem alterar a revisão emitida. [Evidências de edição](../evidencias/DEV-ATD/README.md#edição-por-bloco-e-por-aba)

**Proposta → Informações** e **Itens** compartilham o card e o painel de **Equipamentos e serviços**. Na proposta, **Aplicar** atualiza os totais e a gravação ocorre com o formulário. Em **Itens**, a gravação continua por linha. **Visualizar** mantém o título e as abas alinhados à ficha e mostra a folha salva, com **Gerar proposta**. As [prévias de proposta e OS](../evidencias/DEV-ATD/README.md#largura-das-prévias) ocupam a largura útil da ficha e mantêm a proporção A4 ao redimensionar a janela. Antes da criação, as abas **Proposta** e **Ordem de serviço** mostram uma [orientação breve](../evidencias/DEV-ATD/README.md#documentos-antes-da-criação). Os dados da solicitação seguem disponíveis em **Atendimento** e **Itens**. [**Iniciar proposta**](../evidencias/DEV-ATD/README.md#iniciar-proposta) cria o rascunho antes da edição e preserva a solicitação concluída. Os itens importados com pendências exigem complementação antes da emissão. A migração 000069 permite importar os itens incompletos para o rascunho. [Campos, testes e capturas](../evidencias/DEV-ATD/README.md#folha-da-proposta-no-atendimento)

**Ordem de serviço** fica abaixo de **Proposta** para os perfis autorizados. Antes do aceite, explica quando a OS será criada. A partir do rascunho, mostra a folha, permite confirmar a liberação inicial quando apta e identifica a revisão vigente. A folha da ficha e o PDF privado são representações distintas. A [geração do PDF](../../app/Actions/WorkOrders/GenerateOrderPdf.php) ocorre após a confirmação da transação. Uma falha deixa o PDF pendente e a OS liberada. O técnico autorizado pode consultar e executar o plano mesmo assim. **Imprimir OS** abre a [via operacional](../../app/Http/Controllers/WorkOrderPrintController.php) da revisão liberada vigente, com impressão pelo navegador e sem gerar, substituir ou baixar o PDF privado. [Campos e verificação local](../evidencias/DEV-ATD/README.md#folha-da-ordem-de-serviço-no-atendimento)

**Recebimentos e devoluções** concentra as movimentações na ficha nas empresas ativadas. **Certificados** mostra os serviços da OS, permite iniciar ou continuar o trabalho autorizado e mantém o acesso ao PDF vigente durante uma revisão. A central global de certificados permanece disponível. [Verificação local](../evidencias/DEV-ATD/README.md#custódia-e-certificados-na-ficha)

## Preços por classificação · 23/12/2026

O catálogo admite uma sugestão por classificação no mesmo serviço. A solicitação registra o padrão e preserva a negociação. Na proposta, o comercial pode trocar a classificação de cada linha e decidir se mantém o valor manual. **A confirmar** bloqueia a emissão antes de reservar número. As novas propostas usam a folha FM-COM-001 Rev. 07 na ficha e no PDF. O aceite de uma mudança de classificação afeta a OS. Alterar apenas o valor mantém o plano operacional. Qualquer alteração da proposta emitida, inclusive visual, requer nova revisão comercial.

[PRD](../modulos/comercial/SEND-PRD-Precos-por-Classificacao-v1.0.md) · [Verificações locais](../evidencias/Precos-por-classificacao/README.md) · [Homologação pendente](pendencias.md#preços-por-classificação-do-serviço--23122026)

A classificação prevista é de consulta na solicitação e no plano aceito da OS. A proposta permite edição no rascunho. A equipe confirma a acreditação por serviço executado.

## Revisão visual por perfil · 23/12/2026

A [revisão visual](../evidencias/UX-por-perfil/README.md) ajustou a indicação de etapa, pendências e ações, a orientação para incluir itens, a leitura do plano liberado, as abas do certificado no celular e a identificação de documentos no portal. Foram preservados os comandos, as permissões e as transições existentes. As simulações usam dados fictícios. A avaliação com pessoas da SEND continua pendente.

O [catálogo de status](../produto/Catalogo_de_Status.md) reúne os códigos, rótulos e significados da solicitação, da proposta, da OS, das revisões da OS e dos certificados.

## Operação e homologação

| Etapa | Último estado demonstrável no repositório |
|---|---|
| DEV-041 | [Regressão local e matriz de cenários](../evidencias/DEV-041/README.md). |
| DEV-042 | [Medições, backup e restauração locais](../evidencias/DEV-042/README.md). A cópia histórica é anterior às últimas migrations. |
| DEV-043 | [Roteiro preparado](../evidencias/DEV-043/README.md). Falta consolidar a decisão do responsável técnico e dos usuários-chave. |
| DEV-044–045 | Preparação produtiva, implantação piloto e verificação pós-release sem comprovação de conclusão. |

## Verificação local

Há 81 arquivos de migration até `2026_12_23_000106`. Consulte o [inventário do esquema](../engenharia/schema.md) para distinguir a estrutura prevista da efetivamente aplicada em cada base. O [agendador](../../routes/console.php) prevê `portal:expire-downloads` a cada dez minutos. O [comando de recuperação de envios](../../app/Console/Commands/RecoverProposalDeliveries.php) é separado.

Para conferir a regressão, use o banco isolado `send_test`, PHP 8.5, o build local e o Chrome indicado por `PDF_CHROME_PATH` e `PUPPETEER_EXECUTABLE_PATH`. A execução com Redis dedicado usa `PDF_TEST_REDIS=true` e `PDF_TEST_REDIS_PORT=6380`. O processo de testes de PDF pode exigir memória acima do limite padrão.

```sh
php artisan route:list
php artisan migrate:status
php artisan schedule:list
php -d memory_limit=768M vendor/bin/phpunit
```

**Regressão de 21/12/2026.** Na execução integral, 400 testes e 6.460 asserções, houve duas falhas no navegador durante a navegação lenta, em `FeedbackTest` e `ProposalSharingTest`. A repetição filtrada incluiu também `IntegrationSettingsTest` e passou com 3 testes e 59 asserções. A suíte completa não foi repetida nessa ocasião.

**Evidências de 23/12/2026.** Confira [impressão e numeração](../evidencias/DEV-ATD/README.md#impressão-da-os-e-numeração-centralizada). Há recortes distintos para [cadastros](../evidencias/Cadastros/README.md), [experiência por perfil](../evidencias/UX-por-perfil/README.md), [preços e proposta](../evidencias/Precos-por-classificacao/README.md) e [permissões e documentos](../evidencias/DEV-ATD/README.md#cancelamento-de-solicitações-e-identificação-dos-documentos). As execuções se sobrepõem e incluem repetições. Não há uma nova regressão integral atestada por esta revisão.

A configuração de produção, o envio externo e o aceite da SEND não foram verificados nessa revisão.
