# Pendências para análise com a SEND

[Índice](../README.md) · [Estado por requisito](estado-atual.md) · [Planejamento](Planejamento_Desenvolvimento_MVP.md) · [BRD, seção 15](../produto/BRD_2.md)

**Revisão documental de 23/12/2026.** As prioridades abaixo são uma sugestão para a reunião com a SEND. Cada linha distingue o comportamento encontrado, a decisão a tomar e a forma de verificá-la. As validações PV-01 a PV-12 continuam abertas conforme o BRD. Não houve acesso a produção.

**Decisões aplicadas em desenvolvimento.** Cancelar uma solicitação exige a permissão específica em **Solicitações**, além da consulta. Não houve concessão automática aos perfis. Os novos modelos comerciais e de manômetro deixaram de exibir a marca de demonstração. A identificação de rascunhos e os avisos de validade técnica permanecem. [Evidências e limites](../evidencias/DEV-ATD/README.md#cancelamento-de-solicitações-e-identificação-dos-documentos)

**OS, negociação e numeração · 23/12/2026.** A liberação autoriza a execução mesmo se o PDF falhar. A folha da revisão vigente pode ser impressa diretamente. O comercial responde pelas negociações e toda alteração de conteúdo ou apresentação de uma proposta emitida exige nova revisão. A tela de numeração das empresas conciliadas mostra a prévia do Atendimento em lugar de prévias independentes de proposta e OS. [Verificação local](../evidencias/DEV-ATD/README.md#impressão-da-os-e-numeração-centralizada)

**Propostas · 23/12/2026.** A empresa pode definir os textos de condições técnicas e gerais em **Configurações → Padrões da proposta**. Na homologação, conferir a redação usada pela SEND e a paginação com os textos reais. A equipe pode deixar os padrões em branco. A emissão exige condições técnicas, condições gerais e validade vigente.

**Coordenação da OS · 24/12/2026.** Na homologação da SEND, conferir os perfis de quem prepara e de quem pode atribuir a outra pessoa. A [regra implementada](../evidencias/DEV-014/coordenador.md) preserva as permissões já concedidas e os documentos liberados.

**Aceite obrigatório · RN-OS-002 · 23/12/2026.** A regra foi decidida para todas as empresas. Na homologação, conferir a passagem da custódia à OS, as filas **Aguardando abertura** e **Em planejamento**, a abertura com o perfil do laboratório, a liberação manual e a devolução de equipamentos em rascunhos antigos sem aceite. Ver [verificação local](../evidencias/DEV-031/aceite-obrigatorio.md).

**OS na ficha · 23/12/2026.** Homologar com a SEND o [submenu de Ordem de serviço](../evidencias/DEV-ATD/README.md#ordem-de-serviço-na-ficha) com quem planeja, libera e executa. Conferir a identificação de pendências, a leitura do plano aprovado, o retorno à folha e a revisão posterior. Validar o [planejamento simplificado e a análise crítica](../evidencias/DEV-ATD/README.md#planejamento-e-análise-crítica-da-os) com o nome da proposta aplicada na folha, na impressão e no PDF v3. Conferir o [local por item](../evidencias/DEV-ATD/README.md#local-previsto-por-item-na-os) em uma mesma OS com laboratório e mais de uma unidade de campo. Conferir **Ver detalhes** na lista e no resumo da OS, incluindo a leitura de instruções e o retorno ao item em telas estreitas. [Evidências](../evidencias/DEV-ATD/README.md#detalhes-do-item) A validação local não homologa o modelo impresso.

**Ficha do atendimento · 23/12/2026.** Conferir [Atendimento → Resumo e Cliente](../evidencias/DEV-ATD/README.md#resumo-do-atendimento) com atendimento, comercial e laboratório da SEND. Verificar se as pessoas localizam a próxima ação, a edição do pedido, os anexos em Documentos e o planejamento na OS. Incluir uma revisão com total diferente do valor aceito.

**Envio na ficha · 23/12/2026.** Conferir com a SEND [a página e a barra de avanço](../evidencias/DEV-ATD/README.md#envio-da-proposta-na-ficha) com os perfis de envio e histórico. Validar o recebimento externo em ambiente controlado conforme DEV-INT-02 e CA-COM-23. A fila simulada comprova o registro interno.

**Resposta do cliente · 23/12/2026.** Na homologação com a SEND, conferir o registro pela [ficha](../evidencias/DEV-ATD/README.md#resposta-do-cliente-na-ficha) com os perfis de consulta e decisão. Incluir uma revisão emitida com outro rascunho e conferir o documento, o valor e a referência da resposta.

## Decisões prioritárias

| Quem deve avaliar | Decisão e efeito prático | Como conferir antes do aceite |
|---|---|---|
| Responsável técnico e direção | **O que autoriza a primeira emissão oficial?** A aplicação restringe fluxos à demonstração. A retirada da marca visual não homologa os modelos nem autoriza uso em produção. Definir empresas, documentos, escopos técnicos e critérios de liberação. | Registrar os aceites G02 a G07 aplicáveis, validar os arquivos, o QR, o portal e o procedimento de exceção para PDF assinado. [Planejamento](Planejamento_Desenvolvimento_MVP.md#6-gates-de-decisão-e-riscos) |

[Implementação pendente](#1-lacunas-de-implementação) · [Homologação e implantação](#2-implementado-localmente-com-validação-ou-entrega-externa-pendente) · [Decisões PV](#3-decisões-de-negócio-que-podem-gerar-desenvolvimento) · [Limites do MVP](#4-evoluções-condicionais-e-limites-do-mvp) · [Roteiro da ficha](#atendimento-centralizado--22122026)

### Periodicidade do serviço · implementada

**Decisão de 23/12/2026 · RF-12 e RN-VEN-001 a RN-VEN-008.** A configuração opcional é copiada ao registrar a execução. O técnico pode ajustar a data sugerida. Serviços sem documento confirmam o prazo na conclusão do item. Nos demais, a confirmação depende da publicação do certificado ou laudo. [Fluxo e testes](../evidencias/DEV-018/README.md#periodicidade-do-serviço-e-confirmação-na-execução). Permanecem para validação em PV-08 os casos de empate, ausência de data e cancelamento.

## 1. Lacunas de implementação

| Frente | O que existe | Próximo passo sugerido |
|---|---|---|
| Uso fora da demonstração · RF-05 a RF-11 e RF-13 | Há restrições de ambiente e de empresa na [ativação de Atendimentos](../../app/Actions/ServiceCases/TransitionCases.php), em [Solicitações](../../app/Policies/CustomerRequestPolicy.php), [Propostas e link externo](../../app/Services/Proposals/SharedProposalPdf.php), [OS](../../app/Policies/WorkOrderPolicy.php), [certificados](../../app/Services/Certificates/PressureGaugeTemplate.php), [consulta do QR](../../app/Services/Certificates/PublicCertificateVerification.php) e [portal](../../app/Services/Portal/PortalAccess.php). Os fluxos dependem de ambiente local ou de teste e, conforme o caso, da configuração de prévia e do prefixo `ui-preview-`. | Definir quais empresas podem operar no piloto. Implementar e testar a autorização fora da demonstração, mantendo o isolamento, os perfis e a homologação visual restrita. Mudar só a configuração de prévia não resolve. |
| Emissão oficial · RF-05, RF-06, RF-09 e RF-10 | A [folha da proposta](../../resources/views/pdf/proposal-page-v7.blade.php), o [cabeçalho da OS](../../app/Services/Documents/PdfRenderer.php) e o novo [modelo de manômetro](../../resources/views/pdf/pressure-gauge-reference-v3.blade.php) dispensam a marca de demonstração. O certificado mantém o aviso de ausência de validade técnica. | Homologar modelos e escopos, validar a separação dos dados por ambiente e implementar a saída oficial versionada após autorização. Preservar documentos anteriores e identificar as prévias. |
| Anexos · RF-07, RF-09 e RF-15 | Há [armazenamento privado](../../app/Services/Files/PrivateFiles.php) e validações de formato e integridade. A verificação antimalware da [arquitetura, seção 13](../engenharia/Arquitetura_Laravel_MVP.md) segue sem motor operacional identificado. | Definir o serviço, o tratamento de arquivos suspeitos e a conduta quando a verificação falhar. Validar antes de liberar anexos reais. |
| Recuperação de senha · RF-01 e RF-13 | [Conta interna](../../app/Filament/Pages/AccountProfile.php) e [portal](../../app/Http/Controllers/PortalPasswordController.php) permitem troca autenticada. Existe recuperação administrativa por convite. Não foi localizada rota de autoatendimento para quem esqueceu a senha. | Confirmar os públicos e implementar solicitação, entrega e redefinição por link temporário, com testes de expiração e uso único. |
| Convite do cliente · RF-13 | [Gestão do portal](../../app/Actions/Portal/ManageCustomerPortal.php) gera o link local. O [envio aos administradores](../../app/Services/Platform/AdministratorInvitationDelivery.php) é outro fluxo. | Definir o canal e concluir a entrega ao cliente, com tratamento de falha, reenvio e revogação. |
| Recuperação de artefatos · RF-09 a RF-11 | O desenho de [arquitetura inicial](../historico/arquitetura.md) prevê reconciliação de artefatos. Não foi localizado o job dedicado `ReconcileDocumentArtifacts`. O [comando de recuperação](../../app/Console/Commands/RecoverProposalDeliveries.php) cuida dos envios de propostas. | Verificar a cobertura dos mecanismos existentes para falhas entre armazenamento e banco. Decidir se é necessário um processo adicional antes do piloto. |

## 2. Implementado localmente, com validação ou entrega externa pendente

| Marco | O que falta comprovar | Evidência disponível |
|---|---|---|
| Temas · RF-16 e UX-16 | Homologar com a SEND a legibilidade em modo escuro nos fluxos reais, inclusive formulários, alertas e navegação por teclado. | [Verificação local](../evidencias/Temas/README.md) |
| Equipe · RF-01 | Conferir pendências de titularidade com `php artisan send:identify-owners`, resolver casos de legado, verificar a entrega externa de convites do proprietário e de [funcionários](../../app/Actions/Authorization/ManageEmployeeAccess.php) e alinhar a versão dos workers com a aplicação web. | [Equipe e perfis](../evidencias/Equipe-e-perfis/README.md) |
| Modelos e aprovação técnica · PV-03/04 | Responsável técnico valida os dois modelos de manômetro, acreditado e não acreditado, campos, textos, unidades, arredondamentos, marcas e escopo dos aprovadores. | [Modelos](../evidencias/DEV-032/README.md) · [Autorização técnica](../../app/Services/Authorization/TechnicalAuthorizationResolver.php) |
| Integrações · DEV-INT-01/02 | Conferir o indicador de **Comunicações** com o processador dedicado da fila `communications` e cache compartilhado no ambiente de homologação. Validar o teste SMTP em caixa controlada informada no modal, distinta da conta do operador. Capturar a amostra de quatro campos no Chait e conferir o fluxo sem filtro por evento. Validar acesso ao PDF por HTTPS e dois PDFs distintos para o mesmo telefone (CA-COM-23). O envio comercial pelo Chait vem desabilitado por padrão em `CHAIT_COMMERCIAL_ENABLED`. | [Canais](../evidencias/DEV-INT-01/README.md) · [Envio](../evidencias/DEV-INT-02/README.md) · [Restrições](../../app/Services/Proposals/ProposalChannels.php) |
| Continuidade · DEV-042 | Repetir medições, backup e restauração de banco e arquivos privados com o esquema atual no ambiente definido para o piloto. A prova local cobria 70 tabelas. Ela antecede o [esquema de Atendimento e preços](../engenharia/schema.md). Medir também a conciliação em volume realista, pois a ação reúne os vínculos em uma transação por empresa. | [Ensaio local](../evidencias/DEV-042/README.md) |
| Aceite · DEV-043 | Executar o roteiro com usuários-chave e responsável técnico, registrar desvios, retestes e decisão formal da SEND. | [Roteiro de homologação](../evidencias/DEV-043/README.md) |
| Preparação · DEV-044 | Confirmar domínio, licença, dados iniciais, contadores, PHP 8.5 em CLI, FPM e workers, extensões, Chrome, armazenamento, filas, agendador, TLS, logs e recuperação no destino. | [Arquitetura](../engenharia/Arquitetura_Laravel_MVP.md) |
| Piloto · DEV-045 | Registrar backup anterior à implantação, versão implantada, testes essenciais de acesso e emissão, monitoramento e procedimento de reversão. Não há registro de conclusão desta etapa. | [Critérios de entrega](Planejamento_Desenvolvimento_MVP.md) |

## 3. Decisões de negócio que podem gerar desenvolvimento

Conferir a redação integral dos pontos PV no [BRD](../produto/BRD_2.md). Registrar ali a decisão, a data e quem aprovou, depois atualizar o planejamento e os testes afetados.

| Ponto | Decisão para a SEND |
|---|---|
| PV-01 e PV-02 · Operação | Quais mudanças em campo exigem autorização prévia e quais evidências bastam? Para retomar uma OS encerrada, abrir outra ou permitir reabertura auditada? O encerramento existe. A reabertura de uma divergência é uma operação distinta. |
| PV-03 e PV-04 · Emissão | Quais competências, separações de função e evidências de assinatura são exigidas? Homologar os modelos acima. Não presumir assinatura digital formal a partir da aprovação registrada no sistema. |
| PV-05 · PDF externo | Definir como tratar PDFs já assinados, históricos ou sem QR. A [importação](../../app/Actions/Certificates/ImportCertificatePdf.php) preserva o original e encaminha casos incompatíveis para tratamento. A conferência de identidade e QR é manual. Falta um procedimento homologado para as exceções. |
| PV-06 e PV-07 · Consulta e portal | Ratificar a exposição pública mínima, a resposta para empresa desativada e se o portal poderá baixar revisões substituídas ou canceladas. Hoje o download é restrito ao vigente. |
| PV-08 e PV-09 · Prazos e números | Validar tratamento de prazo ausente, cancelamento e ambiguidades. Confirmar séries, valores iniciais, reinício anual, reserva e reclassificação antes da emissão oficial. |
| PV-10 · Propostas | O [aceite](../../app/Actions/Proposals/RecordProposalDecision.php) bloqueia aprovação tardia e coloca a OS em **Aguardando abertura** no primeiro aceite válido ou preserva o vínculo anterior. Decidir se haverá exceções, múltiplas OS e controle de saldo contratado. |
| PV-11 e PV-12 · Operação oficial | Definir retenção e importação histórica, identidade, domínio, direitos de comercialização, responsáveis e aceite formal do piloto. |

## 4. Evoluções condicionais e limites do MVP

- A [UX 2.3](../evidencias/UX-2.3/README.md) começou em Solicitações. O [componente de itens](../../app/Filament/Support/EditableItems.php) também aparece em Propostas e OS. Conferir no Herd o painel de itens da solicitação, da proposta no Atendimento e do planejamento da OS, incluindo a troca de modalidade padrão, as exceções e o cancelamento no celular. A homologação pela SEND permanece pendente. A [revisão de rótulos](../ux/SEND-revisao-de-rotulos.md) reúne sugestões que exigem conferência por tela.
- Confirmar o escopo das abas comerciais e documentais no detalhe do cliente e dos atalhos por função previstos no [mapa de telas](../ux/Mapa_Telas_Navegacao_MVP.md).
- Confirmar se a SEND precisa de laudos que reúnam vários equipamentos no mesmo documento. O [modelo atual](../engenharia/Modelagem_Banco_Dados_MVP.md) relaciona o certificado a uma ocorrência individual.
- Definir se o acesso a preços precisa de uma permissão financeira independente para todos os módulos. Hoje a precificação na solicitação acompanha o acesso comercial para criar propostas.
- A autenticação multifator para administradores e signatários é uma recomendação da arquitetura. A política ainda precisa de aprovação.
- O ZIP do portal é preparado sob demanda. A expiração é agendada. A mudança da geração para fila depende de necessidade demonstrada pelas medições.
- A [seção 9 do PRD](../produto/PRD_1.md) exclui do escopo inicial o motor de cálculos metrológicos, gestão de padrões, outros modelos nativos, editor de documentos, alertas e painel avançado de vencimentos, múltiplos usuários por cliente, aceite de proposta no portal, WhatsApp automático, aplicativo offline, faturamento e cobrança SaaS, entre outros. A importação em massa de históricos depende de decisão específica.

## Preços por classificação do serviço · 23/12/2026

Conferir com o comercial a classificação obrigatória na edição de um item importado sem padrão, inclusive ao ajustar apenas a quantidade ou o preço. O comercial decide o preço negociado (D1). Homologar com a SEND as [decisões D2 e D3](../modulos/comercial/SEND-PRD-Precos-por-Classificacao-v1.0.md#8-decisões-em-aberto) implementadas localmente. Conferir os serviços de laudo que admitem **Não aplicável** e o mapeamento dos preços anteriores. A [evidência de migração](../evidencias/Precos-por-classificacao/README.md) registrou 28 valores anteriores em seis empresas de desenvolvimento, 19 mapeados e nove pendentes. Confirmar o saldo por empresa antes de agir. Essa contagem não é um levantamento do ambiente do piloto. Em **Serviços**, filtrar por **Preço anterior pendente de classificação** e conferir o valor antes de vinculá-lo a uma classe. Validar com o comercial a identificação da revisão da proposta na faixa FM-COM-001.

## Revisão visual por perfil · 23/12/2026

Com a SEND, [validar os três percursos](../evidencias/UX-por-perfil/README.md) sem explicar os passos antes do teste. Conferir se cada pessoa identifica a etapa, o próximo responsável e quando a edição fica gravada.

O plano liberado mostra a quantidade como **20 ×**. O seletor **Item previsto na OS** e o aviso de encerramento ainda podem exibir **20.000** para vinte unidades. Os dois textos vêm do servidor, em [ServiceExecutionItemPage](../../app/Filament/Resources/WorkOrderResource/Pages/ServiceExecutionItemPage.php) e [WorkOrderClosureReadiness](../../app/Services/WorkOrders/WorkOrderClosureReadiness.php). Tratar a formatação em tarefa separada, preservando as quantidades fracionárias e os valores armazenados.

## Atendimento centralizado · 22/12/2026

[Especificação DEV-ATD](../SEND-PRD-Atendimento-Centralizado-v1.0.md) · [Evidências e limites](../evidencias/DEV-ATD/README.md)

### Preparação e navegação

Conferir PV-09 com a SEND antes de definir a série e o primeiro número. Simular a associação em cópia autorizada com os números reais, revisar colisões e reservas, conferir os bytes e hashes dos arquivos anteriores e validar os perfis e atalhos antes do corte. Homologar o modelo de OS, a navegação por dispositivo e o roteiro 14757. A identificação editável da proposta se restringe ao documento comercial. O campo da OS segue sem alteração. A ativação em produção permanece pendente.

Na homologação com a SEND, conferir favoritos reais de solicitação, proposta e OS, o pedido de origem após conversão e o acesso às revisões pelos perfis de atendimento, comercial e laboratório. As telas anteriores permanecem necessárias para empresas sem transição. [Destinos verificados localmente](../evidencias/DEV-ATD/README.md#destinos-das-telas-anteriores)

Na demonstração local da Atlas, os atendimentos 1005 e 1006 foram usados para conferir proposta e OS. Revalidar os exemplos antes de reproduzir o roteiro. A lista filtra as OS diretas legadas nessa demonstração sem alterar seus dados.

Validar com a SEND o menu lateral da ficha e dos editores vinculados em desktop, tablet e celular. Conferir a localização das ações por perfil, a volta à lista filtrada e o descarte de alterações. A verificação local com dados fictícios está nas [evidências](../evidencias/DEV-ATD/README.md#menu-lateral-do-atendimento).

Conferir com a SEND a [abertura em Fluxo](../evidencias/DEV-ATD/README.md#fluxo-como-primeira-aba), as [mensagens antes da criação da proposta e da OS](../evidencias/DEV-ATD/README.md#documentos-antes-da-criação), a [criação do rascunho no clique em Iniciar proposta](../evidencias/DEV-ATD/README.md#iniciar-proposta) e a complementação de itens sem serviço ou preço, o [acesso ao Histórico pela lateral](../evidencias/DEV-ATD/README.md#atalhos-na-aba-fluxo) e a navegação entre **Atendimento** e **Equipamentos e serviços**, inclusive a leitura das instruções e dos valores permitidos no celular. [Capturas locais](../evidencias/DEV-ATD/README.md#itens-na-lateral-do-atendimento)

Homologar com a SEND a barra de avanço em telas estreitas, a orientação dos bloqueios e a conferência de proposta e OS antes da confirmação. Validar com a SEND a leitura das setas e dos indicadores de **Fluxo**, especialmente em atendimentos mistos, lotes sem identificação, revisões simultâneas e devoluções parciais. [Evidências locais](../evidencias/DEV-ATD/README.md#fluxo-do-atendimento)

Homologar a leitura do status por etapa, os três estados da solicitação e o bloqueio após encaminhamento. A retomada de uma OS encerrada permanece em PV-02. [Status por etapa](../evidencias/DEV-ATD/README.md#status-por-etapa)

### Entrada e cadastros

Validar com a SEND os [dois blocos da criação e a abertura da aba Equipamentos e serviços](../evidencias/DEV-ATD/README.md#novo-atendimento) e o [cadastro separado de cliente e contato](../evidencias/DEV-009/README.md#cliente-e-contato-em-painéis-separados). Conferir a [seleção do solicitante](../evidencias/DEV-ATD/README.md#solicitante-na-abertura) com um ou mais contatos ativos e o cadastro de uma pessoa quando não há opções. Conferir também a disposição dos blocos abertos, o painel de anexos e o acesso ao cancelamento pelo menu de três pontos. [Capturas locais](../evidencias/DEV-ATD/README.md#pedido-e-anexos-na-ficha)

Validar com a SEND a distinção entre [editar o cadastro de um contato em Cliente](../evidencias/DEV-ATD/README.md#cadastro-do-cliente-na-ficha) e escolher outro solicitante em **Atendimento → Resumo**, a [edição do rascunho](../evidencias/DEV-ATD/README.md#status-por-etapa), o preenchimento do [solicitante em pedidos antigos](../evidencias/DEV-ATD/README.md#solicitante-obrigatório-na-edição), a distinção entre salvar e encaminhar, a posição de **Editar** nos demais blocos e nas folhas, o foco no formulário e o retorno à aba de origem. [Capturas de edição](../evidencias/DEV-ATD/README.md#edição-por-bloco-e-por-aba)

Conferir com a SEND os [avisos de duplicidade](../evidencias/Cadastros/README.md) com exemplos do catálogo real, especialmente serviços de escopos distintos e equipamentos do mesmo modelo. Medir a resposta com o volume representativo da empresa.

Conferir com a SEND os [atalhos de cadastro](../evidencias/DEV-ATD/README.md#atalhos-de-cadastros-relacionados) em computador e celular, incluindo o retorno de tipo para equipamento e de equipamento para item, o foco e o descarte apenas do painel atual.

Validar com a SEND o [cadastro de serviço no item](../evidencias/DEV-ATD/README.md#serviço-no-item), as três opções de compatibilidade, a sugestão por tipo ou sem equipamento e a indicação de que o serviço salvo permanece no catálogo ao descartar o item.

### Itens e documentos

Conferir com a SEND a [inclusão progressiva](../evidencias/DEV-ATD/README.md#inclusão-progressiva-de-itens), especialmente a seleção automática, a [classificação prevista](../evidencias/DEV-ATD/README.md#classificação-prevista-no-item), a troca de equipamento e o relato sem serviço.

Homologar com a SEND o [local do serviço por item](../evidencias/DEV-ATD/README.md#local-do-serviço-por-item) em um atendimento com duas embarcações e um item em laboratório. Conferir a troca de unidade geral, o retorno ao padrão e a preservação do cadastro do equipamento.

Validar com a SEND a leitura do resumo em uma linha, a modalidade herdada, os links de cadastro de equipamento e de tipo e os campos de instruções no painel de item, além da rolagem horizontal da tabela no celular. [Tabela e painel lateral](../evidencias/DEV-ATD/README.md#tabela-da-aba-itens)

Homologar com a SEND a [edição comercial por aba](../evidencias/DEV-ATD/README.md#edição-comercial-por-aba). Conferir o [submenu de Proposta](../evidencias/DEV-ATD/README.md#submenu-e-formulário-da-proposta), os cinco cartões, os atalhos das pendências, a proteção de alterações pendentes, a correção de itens importados e o retorno à proposta com dados e totais atualizados no computador e no celular.

Validar com a SEND o texto das confirmações por documento e a distinção entre acompanhamento interno e planejamento impresso. Definir em etapa posterior eventuais bloqueios adicionais por situação. [Edição e revisões](../evidencias/DEV-ATD/README.md#edição-e-revisões)

Confirmar com o cliente o código de formulário **FM-COM-001**. Conferir com a SEND a [folha da proposta](../evidencias/DEV-ATD/README.md#folha-da-proposta-no-atendimento) em diferentes larguras, inclusive com logotipo, textos longos e campos sem cadastro. Conferir a inscrição estadual preenchida e em branco na proposta, na OS e no certificado nativo. Avaliar a leitura das [duas prévias em largura total](../evidencias/DEV-ATD/README.md#largura-das-prévias) em monitor amplo e o retorno de **Ampliar** para **Ajustar à largura** na OS. Comparar a folha da ficha com o [PDF v8](../../resources/views/pdf/proposal-v8.blade.php) e a cópia compartilhada em propostas de uma ou várias páginas. As versões históricas devem manter seu arquivo original.

Homologar com a SEND a [folha da OS](../evidencias/DEV-ATD/README.md#folha-da-ordem-de-serviço-no-atendimento), inclusive a data de entrada baseada na abertura do atendimento, os campos mantidos em branco, o aviso de aceite pendente e a confirmação de liberação. A homologação da apresentação do PDF oficial permanece separada.

Validar com a SEND a localização das ações por equipamento, as devoluções parciais e o retorno da página do certificado à ficha. A consulta global de equipamentos que estão na empresa fica para definição posterior. [Verificação local](../evidencias/DEV-ATD/README.md#custódia-e-certificados-na-ficha)
