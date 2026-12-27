# Pendências para análise com a SEND

[Índice](../README.md) · [Estado por requisito](estado-atual.md) · [Planejamento](Planejamento_Desenvolvimento_MVP.md) · [BRD, seção 15](../produto/BRD_2.md)

**Revisão de 27/12/2026.** Comece pelas [sete perguntas para a SEND](perguntas.md). Esta lista separa lacunas do produto, verificações no ambiente de destino e decisões de negócio. O [roteiro por área](homologacao.md) concentra os cenários de aceite. O [estado atual](estado-atual.md) registra as funcionalidades entregues.

[Desenvolvimento](#1-lacunas-de-implementação) · [Preparação do piloto](#2-implementado-localmente-com-validação-ou-entrega-externa-pendente) · [Decisões de negócio](#3-decisões-de-negócio-que-podem-gerar-desenvolvimento) · [Limites do MVP](#4-evoluções-condicionais-e-limites-do-mvp) · [Roteiro de homologação](homologacao.md)

## Decisões prioritárias

| Quem deve avaliar | Decisão e efeito prático | Como conferir antes do aceite |
|---|---|---|
| Responsável técnico e produto · RN-ACL-002 e PV-03 | **Aprovação por perfil ou autorização por serviço?** O [BRD](../produto/BRD_2.md#2-multiempresa-e-acesso-rf-01-rf-15) e o [código](../../app/Services/Authorization/TechnicalAuthorizationResolver.php) admitem os dois critérios. O [AGENTS.md](../../AGENTS.md#regras-inegociáveis) exige autorização técnica vigente além do papel. | Confirmar se o modo por perfil pode valer na operação oficial ou se toda aprovação deve exigir autorização vigente por serviço e classificação. Manter a conferência do conteúdo exato nos dois casos. Registrar a decisão antes de alinhar regras ou código. |
| Comercial e operação · RF-05 | **Revisões após o aceite · 27/12/2026.** O novo rascunho preserva a revisão aceita, o vínculo da OS e o trabalho liberado (RN-PRO-008/009). Avaliar separadamente o impacto de um novo aceite nas etapas posteriores. O cancelamento comercial fica indisponível após qualquer aceite. | Confirmar [quando exigir novo aceite](perguntas.md#1-quando-é-obrigatório-concluir-a-revisão-da-proposta) e o impacto em cada etapa da OS, preservando o plano liberado. |
| Responsável técnico e direção | **O que autoriza a primeira emissão oficial?** A retirada da marca visual não homologa os modelos nem autoriza uso em produção. Definir documentos, escopos técnicos, assinaturas e critérios de liberação. | Registrar os aceites G02 a G07 aplicáveis, validar os arquivos, o QR, o portal e o procedimento de exceção para PDF assinado. [Planejamento](Planejamento_Desenvolvimento_MVP.md#6-gates-de-decisão-e-riscos) |
| Laboratório e atendimento | **Quais serviços exigem documento e qual é o protocolo de entrada?** | Confirmar [documentos, prazos, identificação e recibos](perguntas.md#laboratório-e-atendimento) com exemplos da SEND. |

## 1. Lacunas de implementação

| Frente | O que existe | Próximo passo sugerido |
|---|---|---|
| Certificado oficial · RF-09 e RF-10 | A [folha de manômetro v4](../../resources/views/pdf/pressure-gauge-reference-v4.blade.php) mantém **SEM VALIDADE TÉCNICA** mesmo na versão com identificação. A [etiqueta](../modulos/certificados/etiqueta-de-calibracao.md) é uma prova separada. | Obter o selo, aprovar modelos e escopos e, após autorização, implementar a versão oficial. Preservar o aviso nas prévias e os PDFs anteriores. |
| Anexos · RF-07, RF-09 e RF-15 | Há [armazenamento privado](../../app/Services/Files/PrivateFiles.php) e validações de formato e integridade. A verificação antimalware da [arquitetura, seção 13](../engenharia/Arquitetura_Laravel_MVP.md) segue sem motor operacional identificado. | Avaliar o [briefing de segurança dos anexos · D1 a D14](briefing-antimalware.md). A escolha do serviço, a quarentena e o tratamento de falhas permanecem em aberto. Validar antes de liberar anexos reais. |
| Recuperação de senha interna · RF-01 | Há senha temporária com [reemissão administrativa](../evidencias/Equipe-e-perfis/README.md#cadastro-direto-de-funcionários) e [troca autenticada](../../app/Filament/Pages/AccountProfile.php). A recuperação por link encontrada nas [rotas](../../routes/web.php) atende ao portal. | Confirmar o público interno e implementar o autoatendimento para quem esqueceu a senha, com expiração e uso único. |

### Ajuste de apresentação

O plano liberado mostra a quantidade como **20 ×**. O seletor **Item previsto na OS** e o aviso de encerramento ainda podem exibir **20.000** para vinte unidades. Os dois textos vêm do servidor, em [ServiceExecutionItemPage](../../app/Filament/Resources/WorkOrderResource/Pages/ServiceExecutionItemPage.php) e [WorkOrderClosureReadiness](../../app/Services/WorkOrders/WorkOrderClosureReadiness.php). Tratar a formatação em tarefa separada, preservando as quantidades fracionárias e os valores armazenados.

### Verificação técnica antes de decidir sobre desenvolvimento

| Frente | O que existe | Próximo passo sugerido |
|---|---|---|
| Recuperação de artefatos · RF-09 a RF-11 | O desenho de [arquitetura inicial](../historico/arquitetura.md) prevê reconciliação de artefatos. Não foi localizado o job dedicado `ReconcileDocumentArtifacts`. O [comando de recuperação](../../app/Console/Commands/RecoverProposalDeliveries.php) cuida dos envios de propostas. | Verificar a cobertura dos mecanismos existentes para falhas entre armazenamento e banco. Decidir se é necessário um processo adicional antes do piloto. |

## 2. Implementado localmente, com validação ou entrega externa pendente

A operação já está disponível às empresas ativas conforme permissões, configuração e regras do fluxo. O [primeiro deploy](../operacao/primeiro-deploy.md) ainda exige validação em uma instalação acessível. Os canais do portal e da equipe usam o SMTP verificado da empresa.

| Marco | O que falta comprovar | Evidência disponível |
|---|---|---|
| Retenção de clientes · RF-02 | Homologar com a SEND os critérios de contratação e atendimento, os cortes de 6, 12 e 24 meses e a utilidade das listas para recompra. Conferir clientes que só têm certificados importados, sem data de execução no sistema. | [Painel e testes locais](../evidencias/Cadastros/retencao/README.md) |
| Movimentação de equipamentos · RF-03 e RF-07 | Conferir com o laboratório as contagens de equipamentos presentes, entregues e aguardados, inclusive após reentrada, cancelamento ou publicação parcial. Validar os perfis e o tempo de consulta com o volume do piloto. | [Cenários locais e demonstração](../evidencias/DEV-011/movimentacao/README.md) |
| Primeiro acesso · RF-01 e RF-16 | Seguir o [plano da primeira empresa](../operacao/primeiro-deploy.md). Conferir o checklist no piloto, o agendador, o bucket real se a empresa usar R2 e o primeiro número livre com a empresa. Homologar as permissões iniciais e avaliar a vinculação de contas já existentes, hoje recusadas no cadastro direto. | O [cadastro direto](../evidencias/Primeiro-acesso/README.md) cria o titular com senha temporária. A [configuração inicial](../evidencias/Configuracao-inicial/README.md) oferece modelos opcionais. |
| Validação externa · RF-05 a RF-11 e RF-13 | Validar domínios HTTPS, filas, portal e canais em instalação acessível. | Operação disponível por permissão, sem chave de homologação. |
| E-mails do portal e equipe | Homologar com destinatários autorizados a abertura do link completo nos aplicativos de e-mail, a correção dos dados na mesma página, o convite após correção de e-mail, o link de login pelo Chait, falha parcial, reenvio e recuperação. Homologar o [cadastro de unidade e contato](../evidencias/Importacao-de-certificados/cadastros/README.md) e a ativação por convite inicial do importador com destinatários de teste autorizados. | SMTP verificado por empresa e [orientações de ativação](../evidencias/Portal-multiusuario/ativacao.md). |
| Equipe · RF-01 | Homologar cadastro sem SMTP, entrega direta e reemissão da senha temporária. Conferir pendências de titularidade com `php artisan send:identify-owners`, resolver casos de legado, verificar a entrega externa de convites administrativos legados e de [funcionários](../../app/Actions/Authorization/ManageEmployeeAccess.php) e alinhar a versão dos workers com a aplicação web. | [Equipe e perfis](../evidencias/Equipe-e-perfis/README.md) |
| Modelos e aprovação técnica · PV-03/04 | Receber do cliente o selo oficial e confirmar as condições de uso. O responsável técnico valida a [folha v4](../evidencias/DEV-032/layout-v4.md) nos dois modelos de manômetro, acreditado e não acreditado, campos, textos, unidades, arredondamentos, marcas e escopo dos aprovadores. | [Modelos](../evidencias/DEV-032/README.md) · [Autorização técnica](../../app/Services/Authorization/TechnicalAuthorizationResolver.php) |
| E-mails institucionais · RF-05 e RF-13 | Conferir em caixas controladas a exibição da marca, do rodapé e dos botões no Gmail, Outlook e celular, inclusive com imagens bloqueadas. Validar o recebimento do teste pelo próprio operador. | [Evidências locais](../evidencias/DEV-INT-02/README.md#e-mails-institucionais) |
| Integrações · DEV-INT-01/02 | Validar com a SEND a seleção simultânea dos canais, a leitura do histórico por lote e a distinção entre emissão, envio e resposta no celular. Conferir a seção **Fila de envios** com o processador dedicado da fila `communications` e cache compartilhado no ambiente de homologação. Separar o teste da conexão SMTP com destinatário informado do envio de amostra de um modelo ao próprio operador. Capturar a amostra de quatro campos no Chait e conferir o fluxo sem filtro por evento. Validar acesso ao PDF por HTTPS e dois PDFs distintos para o mesmo telefone (CA-COM-23). O Chait exige domínio autorizado e configuração ativa e verificada pela empresa. | [Canais](../evidencias/DEV-INT-01/README.md) · [Envio](../evidencias/DEV-INT-02/README.md) · [Restrições](../../app/Services/Proposals/ProposalChannels.php) |
| Arquivos privados · DEV-007/044 | Se adotado, [validar R2](../operacao/cloudflare-r2.md#homologação) em homologação com credenciais restritas e buckets privados distintos. Conferir primeiro upload, acesso negado entre empresas, arquivos anteriores, fila, falhas, expiração de ZIPs e restauração. | [Testes locais com transporte simulado](../evidencias/Operacao/r2.md) |
| Continuidade · DEV-042 | Repetir medições, backup e restauração de banco e arquivos privados com o esquema atual no ambiente definido para o piloto. A prova local cobria 70 tabelas. Ela antecede o [esquema de Atendimento e preços](../engenharia/schema.md). Medir também a conciliação em volume realista, pois a ação reúne os vínculos em uma transação por empresa. | [Ensaio local](../evidencias/DEV-042/README.md) |
| Aceite · DEV-043 | Executar o roteiro com usuários-chave e responsável técnico, registrar desvios, retestes e decisão formal da SEND. | [Roteiro de homologação](../evidencias/DEV-043/README.md) |
| Preparação · DEV-044 | Confirmar domínio, licença, dados iniciais, contadores, PHP 8.5 em CLI, FPM e workers, extensões, Chrome, armazenamento, filas, agendador, TLS, logs e recuperação no destino. Executar o teste de PDF em cada serviço e registrar a conferência dos modelos e da fila no servidor. | [Guia do gerador de PDFs](../operacao/deploy-pdf.md) · [Arquitetura](../engenharia/Arquitetura_Laravel_MVP.md) |
| Piloto · DEV-045 | Registrar backup anterior à implantação, versão implantada, testes essenciais de acesso e emissão, monitoramento e procedimento de reversão. Não há registro de conclusão desta etapa. | [Critérios de entrega](Planejamento_Desenvolvimento_MVP.md) |

As verificações de interface, cadastro e operação estão organizadas no [roteiro de homologação](homologacao.md). Para o acervo, conferir também o [leitor de PDFs, os originais e as entregas](homologacao.md#acervo-e-portal).

## 3. Decisões de negócio que podem gerar desenvolvimento

**Localização e certificados.** A simplificação do cadastro foi aprovada. O [fluxo de unidades e complementos](../evidencias/Cadastros/localizacao.md) aguarda homologação. Analisar em separado a edição livre dos campos de certificado e a independência em relação aos cadastros. Os modelos vigentes mantêm as regras de emissão atuais.

Conferir a redação integral dos pontos PV no [BRD](../produto/BRD_2.md). Registrar ali a decisão, a data e quem aprovou, depois atualizar o planejamento e os testes afetados.

| Ponto | Decisão para a SEND |
|---|---|
| PV-01 e PV-02 · Operação | Quais mudanças em campo exigem autorização prévia e quais evidências bastam? Para retomar uma OS encerrada, abrir outra ou permitir reabertura auditada? O encerramento existe. A reabertura de uma divergência é uma operação distinta. |
| PV-03 e PV-04 · Emissão | O produto aprovou a escolha do critério e o acúmulo de funções. A regra geral de autorização ainda precisa do alinhamento indicado acima. Homologar a matriz de pessoas e permissões do laboratório, os procedimentos aplicáveis e as evidências de assinatura. Ao homologar os modelos, definir se usarão o [rodapé padrão ou os dados de acreditação preservados em Empresa](../modulos/administracao/campos-ocultos-da-empresa.md). Não presumir assinatura digital formal a partir da aprovação registrada no sistema. |
| PV-05 · PDF externo | Definir como tratar PDFs já assinados ou sem QR no fluxo da execução. O [acervo anterior](../modulos/certificados/SEND-PRD-Importacao-de-Certificados-v1.0.md) tem fluxo próprio. A [importação](../../app/Actions/Certificates/ImportCertificatePdf.php) preserva o original e encaminha casos incompatíveis para tratamento. O [editor por serviço](../evidencias/Atendimento-documentos/editor-por-servico.md) impede a prévia do rascunho quando o original diverge dos dados salvos. A conferência de identidade e QR é manual. Falta um procedimento homologado para as exceções. |
| PV-06 e PV-07 · Consulta e portal | Ratificar a exposição pública mínima, a resposta para empresa desativada e eventual escopo futuro do histórico. O MVP exclui histórico e download de versões anteriores. |
| PV-08 e PV-09 · Prazos e números | Validar tratamento de prazo ausente, cancelamento e ambiguidades. Confirmar séries de certificados e laudos, valores iniciais, reinício anual, reserva e reclassificação. A numeração de Atendimento de uma empresa nova já começa em 1 por padrão. |
| PV-10 · Propostas | O [aceite](../../app/Actions/Proposals/RecordProposalDecision.php) bloqueia aprovação tardia e coloca a OS em **Aguardando abertura** no primeiro aceite válido ou preserva o vínculo anterior. Avaliar eventuais exceções de validade e controle de saldo. Qualquer proposta de múltiplas OS exigiria rever a RN-OS-002. |
| PV-11 e PV-12 · Operação oficial | Definir retenção, migração do acervo e eventual importação em massa, identidade, domínio, direitos de comercialização, responsáveis e aceite formal do piloto. |

**Recibos de entrega.** Homologar o [indicador por equipamento](../evidencias/Servicos-e-equipamentos/README.md#recibo-por-equipamento) com emissão parcial e reentrada. Definir com a SEND o procedimento de correção de uma via já emitida. A primeira versão conserva o arquivo, a seleção e o histórico de custódia. [Registro local](../evidencias/DEV-ATD/recibos-de-entrega.md)

**[Etiqueta de calibração](../modulos/certificados/etiqueta-de-calibracao.md).** A prova usa 55 × 30 mm. Manter o número do instrumento em branco até confirmação com o cliente. Validar impressora, mídia, contraste e leitura na superfície do instrumento, casos sem prazo e com ocorrências concorrentes, arte de acreditação e endereço HTTPS público antes do uso oficial. A empresa define os perfis de impressão.

### Periodicidade do serviço · implementada

**Decisão de 23/12/2026 · RF-12 e RN-VEN-001 a RN-VEN-008.** A configuração opcional é copiada ao registrar a execução. O técnico pode ajustar a data sugerida. Serviços sem documento confirmam o prazo na conclusão do item. Nos demais, a confirmação depende da publicação do certificado ou laudo. [Fluxo e testes](../evidencias/DEV-018/README.md#periodicidade-do-serviço-e-confirmação-na-execução). Permanecem em PV-08 os casos de empate, ausência de data e cancelamento.

### Preços por classificação do serviço · 23/12/2026

Conferir com o comercial a classificação obrigatória na edição de um item importado sem padrão, inclusive ao ajustar apenas a quantidade ou o preço. O comercial decide o preço negociado (D1). Homologar com a SEND as [decisões D2 e D3](../modulos/comercial/SEND-PRD-Precos-por-Classificacao-v1.0.md#8-decisões-em-aberto) implementadas localmente. Conferir os serviços de laudo que admitem **Não aplicável** e o mapeamento dos preços anteriores. A [evidência de migração](../evidencias/Precos-por-classificacao/README.md) registrou 28 valores anteriores em seis empresas de desenvolvimento, 19 mapeados e nove pendentes. Confirmar o saldo por empresa antes de agir. Essa contagem não é um levantamento do ambiente do piloto. Em **Serviços**, filtrar por **Preço anterior pendente de classificação** e conferir o valor antes de vinculá-lo a uma classe. Validar com o comercial a identificação da revisão da proposta na faixa FM-COM-001.

## 4. Evoluções condicionais e limites do MVP

- Homologar com a SEND os [tempos de espera do Resumo da operação](../evidencias/DEV-039.1/resumo/README.md#tempos-de-espera) por perfil, os [totais centralizados no desktop](../evidencias/DEV-039.1/resumo/README.md#totais-centralizados) e o [modo demonstração](../evidencias/DEV-039.1/resumo/README.md#modo-demonstração) em acesso total. O filtro de período ficou para outra etapa. O redesenho das pendências prioritárias na Visão geral aguarda definição.
- Avaliar em etapa futura o escopo de Atendimentos, Certificados e Histórico no detalhe do cliente e dos atalhos por função previstos no [mapa de telas](../ux/Mapa_Telas_Navegacao_MVP.md).
- Confirmar se a SEND precisa de laudos que reúnam vários equipamentos no mesmo documento. O [modelo atual](../engenharia/Modelagem_Banco_Dados_MVP.md) relaciona o certificado a uma ocorrência individual.
- Definir se o acesso a preços precisa de uma permissão financeira independente para todos os módulos. Hoje a precificação na solicitação acompanha o acesso comercial para criar propostas.
- A autenticação multifator para administradores e signatários é uma recomendação da arquitetura. A política ainda precisa de aprovação.
- O ZIP do portal é preparado sob demanda. A expiração é agendada. A mudança da geração para fila depende de necessidade demonstrada pelas medições.
- A [seção 9 do PRD](../produto/PRD_1.md) exclui do escopo inicial o motor de cálculos metrológicos, gestão de padrões, outros modelos nativos, editor de documentos, alertas e painel avançado de vencimentos, aceite de proposta no portal, WhatsApp automático, aplicativo offline, faturamento e cobrança SaaS, entre outros. A importação em massa de históricos depende de decisão específica.

## Decisões já aplicadas

**27/12/2026 · ATD-08.** O comercial confirma o impacto e informa a justificativa na mesma ação que cria o rascunho. Para pendências gravadas antes da mudança, a equipe ainda precisa informar o motivo ao preparar a revisão. [Conferir o fluxo](../evidencias/DEV-ATD/README.md#revisão-na-confirmação).

**Cadastros.** Os três catálogos passaram de Configurações para Cadastros. As rotas anteriores e as permissões continuam válidas. [Ordem e acesso por perfil](../evidencias/Cadastros/menu-lateral.md)

**Perfis e destinatários manuais.** Preservar a descrição anterior do perfil sem exibi-la no editor. Em propostas, mostrar a escolha entre destinatário principal e cópia apenas quando ambas as opções estiverem disponíveis. [Critérios e campos mantidos](../evidencias/UX-campos/README.md)

**Cancelamento e modelos.** Cancelar uma solicitação exige a permissão específica em **Solicitações**, além da consulta. Não houve concessão automática aos perfis. Os novos modelos comerciais e de manômetro deixaram de exibir a marca de demonstração. A identificação de rascunhos e os avisos de validade técnica permanecem. [Evidências e limites](../evidencias/DEV-ATD/README.md#cancelamento-de-solicitações-e-identificação-dos-documentos)

**OS, negociação e numeração · 23/12/2026.** A liberação autoriza a execução mesmo se o PDF falhar. A folha da revisão vigente pode ser impressa diretamente. O comercial responde pelas negociações e toda alteração de conteúdo ou apresentação de uma proposta emitida exige nova revisão. A tela de numeração das empresas conciliadas mostra a prévia do Atendimento em lugar de prévias independentes de proposta e OS. [Verificação local](../evidencias/DEV-ATD/README.md#impressão-da-os-e-numeração-centralizada)

A [abertura da OS](../evidencias/DEV-031/abertura-os.md) e a [elaboração após a conclusão técnica](../evidencias/Atendimento-documentos/README.md) já têm implementação local. Os cenários para aceite pela SEND estão no [roteiro de homologação](homologacao.md).
