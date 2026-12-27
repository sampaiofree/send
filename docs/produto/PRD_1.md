# PRD — Gestão de Serviços de Inspeção e Certificados

**Operação empresarial · 24/12/2026.** RF-05 a RF-11 e RF-13 usam a empresa ativa e as permissões efetivas em qualquer ambiente. O primeiro cadastro inclui Atendimentos com série contínua a partir de 1. Convites da equipe e do portal, recuperação do portal e avisos por e-mail usam o SMTP verificado da empresa.

**Base v0.1 de 16/12/2026** · Revisão documental de 27/12/2026 · Escopo acordado com o desenvolvedor e critérios de aceite. Uso oficial sujeito à validação da SEND e do responsável técnico.

[Índice](../README.md) · [Pauta da SEND](../planejamento/perguntas.md) · [Módulos](../modulos/README.md) · [Implementação local](../planejamento/estado-atual.md) · [Pendências e decisões](../planejamento/pendencias.md)

[Requisitos](#4-requisitos-funcionais-mvp) · [Fluxos](#5-fluxos-principais) · [Critérios de aceite](#8-critérios-de-aceite-essenciais) · [Fora do escopo](#9-fora-do-escopo-inicial)

**Produto:** aplicação web multiempresa para gestão comercial, execução de serviços de metrologia e inspeção, emissão e disponibilização de certificados.

**Cliente piloto:** SEND Metrologia e Engenharia. **Referência funcional:** Metroex (não se trata de reprodução integral).

**RF-02 e RF-13 · 26/12/2026.** Em Clientes → Contatos, corrigir o e-mail conserva as permissões do contato. A equipe pode bloquear o acesso ou enviar o link do portal por e-mail, WhatsApp ou ambos, independentemente de um certificado. A ativação continua por convite individual no e-mail.

## Execução, elaboração e acervo

**RF-09, RF-12 e RF-13 · 26/12/2026.** Na importação, registrar a próxima calibração indicada em cada revisão e escolher unidade, equipamento e contatos do cliente. Oferecer o cadastro de cada um no painel. Incluir o novo contato na seleção para aquele certificado. Permitir avisos por e-mail, WhatsApp ou ambos. Usar os contatos selecionados uma única vez. Com consentimento confirmado, o aviso de disponibilidade por WhatsApp pode preceder a ativação do portal. Permitir mais de um telefone por pessoa. Não agendar lembretes. Ver [prazo, equipamento e avisos](../evidencias/Importacao-de-certificados/prazo-envio/README.md).

**RF-06 a RF-12 · 24/12/2026.** [Execução e Certificados e laudos no Atendimento](../modulos/atendimento/SEND-PRD-Atendimento-Execucao-Certificados-v1.0.md) separa as etapas para todos os perfis. A elaboração exige conclusão individual e ação explícita. A central continua disponível.

**RF-09 · Acervo anterior.** O [registro individual de certificados já emitidos](../modulos/certificados/SEND-PRD-Importacao-de-Certificados-v1.0.md) guarda o PDF original e sua revisão, com equipamento opcional. Aceitar índices e objetos comprimidos quando o leitor conseguir verificar o documento sem alterar o arquivo oficial. Antes do anexo, a equipe pode copiar o link ou baixar a imagem de verificação. A URL identifica a revisão após o registro e o QR continua disponível no detalhe (RF-11, CA-08). A importação durante uma execução atual continua sujeita ao fluxo técnico.

**Complemento de 24/12/2026.** [Execução de serviços](../modulos/operacao/SEND-PRD-Execucao-de-Servicos-v1.0.md) detalha a tabela com uma linha por serviço, o vínculo do equipamento, a atribuição na confirmação do início, a fila, a repetição e a conclusão técnica. A submissão para conferência fica no editor de documentos.

## Serviços e equipamentos no atendimento · 24/12/2026

RF-05 a RF-07, RN-PRO-002, RN-OS-003/004, RN-EXE-002 a 005 e 011. A linha comercial pode ter de zero até a quantidade contratada de equipamentos distintos. Cada serviço consome sua própria quantidade. Um aparelho pode receber vários serviços e conta uma vez na custódia. A identificação compatível dentro do saldo dispensa revisão. [Decisões e critérios de aceite](../modulos/atendimento/SEND-PRD-Servicos-e-Equipamentos-v1.0.md)

## Atendimento centralizado · 22/12/2026

**Como ler esta revisão.** Os requisitos e critérios de aceite continuam sendo referências para o piloto. Os [fluxos locais](../planejamento/estado-atual.md) seguem a autorização da empresa e do perfil. A operação oficial depende das [validações da SEND](../planejamento/pendencias.md).

RF-05, RF-06, RF-07, RF-14 e RF-16 passam a compartilhar uma ficha por pedido. Após a ativação por empresa, o primeiro salvamento válido atribui o número do atendimento. O pedido em texto e a proposta direta preservam caminhos próprios. Toda nova OS depende do aceite da proposta. Na fila **Aguardando proposta**, a ficha permanece em consulta até que **Iniciar proposta** crie o rascunho a partir da solicitação concluída e abra a edição. Uma alteração em elaboração pode coexistir com um aceite vigente, um plano liberado e certificados publicados. A decisão comercial continua restrita à revisão emitida. O laboratório trabalha com a revisão operacional liberada. Aplicam-se CA-ATD-01 a 20 e as validações de piloto já previstas.

**Edição comercial · RF-05 e RF-16 · 23/12/2026.** Na ficha, o rascunho é único. Manter as observações internas na solicitação e oferecer um campo separado para o texto que o cliente verá na proposta. Editar solicitante, unidade e modalidade padrão em **Atendimento**, os itens e valores em **Equipamentos e serviços** e os dados próprios do documento em **Proposta**. Em **Dados da proposta**, **Analisado criticamente por** sugere o nome de quem iniciou a proposta. Permitir editar ou limpar o texto e reproduzir o valor salvo na visualização e no PDF. A proposta exibe os dois primeiros blocos para conferência e oferece edição com retorno à mesma ficha. Ver [mapa de telas](../ux/Mapa_Telas_Navegacao_MVP.md#proposta-e-ordem-de-serviço).

**Via operacional · RF-06 e RF-07.** O técnico autorizado consulta a OS liberada, pode imprimi-la pela ficha e pode executar o serviço mesmo com o PDF pendente. A impressão da folha não modifica o documento original nem substitui a liberação.

A ficha mostra o status do documento mais avançado que o perfil pode consultar. A OS tem prioridade sobre a proposta e a proposta sobre a solicitação. O Atendimento não tem status, cancelamento ou conclusão próprios. **Encaminhar ao comercial** exige cliente ativo, solicitante ativo desse cliente e pelo menos um item salvo. A confirmação conclui a solicitação e preserva seus dados, itens e anexos para consulta. Os ajustes seguintes são feitos na proposta. Cancelar a solicitação requer rascunho, acesso de consulta, permissão própria e justificativa. Na ficha, é necessário devolver os equipamentos pendentes antes do cancelamento. [Catálogo de status](Catalogo_de_Status.md)

Em empresas com Atendimento ativo, **Equipamentos e serviços → Equipamentos** é a única entrada para movimentações físicas (CA-05 e CA-ATD-05). A lista inclui os ativos identificados ou vinculados e mostra a modalidade herdada dos serviços neste atendimento. Para equipamentos externos sem entrada, exibir **Não se aplica** e omitir **Receber**. Somente entradas físicas podem compor recibos. A equipe vincula equipamentos pela linha do serviço ou escolhe um serviço na linha do equipamento. Em **Adicionar equipamento**, permitir escolher serviços com ou sem entrada física, inclusive em proposta vigente aguardando aprovação. A inclusão sem recebimento atende também ao trabalho em campo. **Certificados** reúne a situação e as ações por execução da OS, inclusive quando ainda falta elaborar o documento. O acesso à central de várias OS continua disponível. A publicação permanece individual (CA-06).

A aba **Fluxo** permite acompanhar etapas, revisões, execução, equipamentos, certificados e pendências de um atendimento. A etapa atual deriva dos registros visíveis. Ver [indicadores do fluxo](Catalogo_de_Status.md#etapa-atual-e-indicadores-do-fluxo).

[Especificação DEV-ATD](../modulos/atendimento/SEND-PRD-Atendimento-Centralizado-v1.0.md) · [Evidências e limites](../evidencias/DEV-ATD/README.md)

## 1. Problema e objetivo

Centralizar o fluxo de clientes, equipamentos, propostas, ordens de serviço, execução e documentação técnica, hoje apoiado em planilhas e arquivos. O sistema deve acomodar a realidade de campo: equipamentos e quantidades podem divergir do planejamento, sem obrigar o técnico a refazer a OS para registrar o ocorrido.

A prioridade do MVP é emitir, aprovar, localizar e disponibilizar certificados com segurança, mantendo cálculos metrológicos nas planilhas externas existentes. O produto deve nascer com isolamento multiempresa para comercialização futura.

**Resultados esperados:** reduzir digitação repetida; preservar rastreabilidade das alterações; permitir entrega parcial de certificados; facilitar acesso dos clientes aos documentos; registrar prazos de próximas intervenções para futuras ações de renovação.

## 2. Princípios e limites

- Planejamento comercial, OS, execução real e documento emitido são registros distintos.
- O registro da realidade de campo não deve ser bloqueado por divergências de planejamento; registrar não equivale a autorizar a execução de serviço fora do escopo.
- Aprovações e pendências técnicas aplicáveis devem ser resolvidas antes da publicação do documento afetado, sem bloquear documentos independentes já aptos.
- Documentos publicados são imutáveis; alterações geram revisões rastreáveis.
- Isolamento por empresa e cliente desde a primeira versão.
- O sistema não calcula resultados metrológicos nem certifica automaticamente conformidade normativa no MVP.

## 3. Usuários e acesso

O [PRD de equipe e permissões](../modulos/administracao/SEND-PRD-Equipe-e-Permissoes-v1.0.md) distingue titularidade, perfil e autorização técnica. O cadastro SaaS cria a empresa e um único proprietário com senha temporária. A empresa pode criar perfis próprios ou importar os modelos editáveis Atendimento, Comercial e Laboratório. Antes de iniciar atendimentos, as novas empresas concluem a [configuração inicial](../operacao/primeiro-deploy.md#3-cadastro-da-empresa-e-primeiro-acesso). O primeiro acesso dispensa e-mail e exige senha pessoal. Em **Equipe e permissões**, o gestor cadastra funcionários com nome, e-mail novo e perfil inicial. O acesso por senha temporária também dispensa convite e SMTP. Contas existentes preservam suas credenciais. Os demais exemplos abaixo descrevem responsabilidades que a empresa pode distribuir. Empresas existentes conservam seus papéis.

| Participante ou função | Responsabilidade |
|---|---|
| Superadministrador SaaS | Administrar empresas e configurações da plataforma; acesso a dados operacionais apenas quando expressamente autorizado e auditado |
| Proprietário | Acesso total ao catálogo da empresa, mesmo sem papéis. Pode atuar com apenas um perfil ativo e retornar ao acesso total |
| Administrativo | Configurações, usuários, perfis e auditoria conforme delegação |
| Comercial | Clientes, propostas e abertura/conciliação comercial de OS |
| Coordenador operacional | Planejamento, acompanhamento e distribuição de serviços |
| Técnico | Registro de execução, equipamentos, anexos e dados técnicos |
| Conferente | Conferência de registros e resultados |
| Signatário autorizado | Aprovação técnica e emissão/publicação conforme autorização |
| Cliente | Consulta e download dos próprios documentos publicados |

RBAC por tenant, papéis configuráveis e acumuláveis. A empresa define em **Autorizações técnicas** se a permissão **Aprovar certificados** abrange todos os serviços e classificações ou exige também autorização por serviço e classificação. Somente o proprietário em acesso total altera esse critério. O portal admite vários contatos com autorizações independentes por cliente. Sem gestão de acesso por unidade no MVP.

## 4. Requisitos funcionais (MVP)

| ID | Módulo | Requisitos |
|---|---|---|
| RF-01 | Multiempresa | Banco compartilhado, isolamento por `tenant_id`, cadastro administrativo de empresas, razão social, CNPJ, inscrição estadual e site opcionais, endereço, logotipo, contatos, informações de acreditação, responsáveis técnicos, configurações e sequências próprias. Um cadastro de empresa emissora por tenant; outros CNPJs de faturamento tratados manualmente. |
| RF-02 | Clientes | Cadastro de clientes PF/PJ, contatos, solicitantes, endereços e unidades/instalações (inclusive embarcações). Consulta e histórico. Em [Retenção de clientes](../ux/Mapa_Telas_Navegacao_MVP.md#retenção-de-clientes), identificar clientes sem serviço há pelo menos seis meses, comparar faixas exclusivas e consultar a lista correspondente para planejar o próximo contato. |
| RF-03 | Equipamentos e instrumentos | Base permanente de equipamentos dos clientes (`assets`), com cliente, tipo, identificador interno automático, TAG, série, fabricante, modelo, unidade/local, situação e observações. No Atendimento, o cadastro admite especificações opcionais conforme o tipo. Uma faixa numérica reúne início e fim sob um único nome e uma unidade opcional. A edição reúne identificação e especificações opcionais. A remoção explícita de um equipamento do atendimento preserva o cadastro do cliente e o histórico segundo RN-ATV-008. Schemas configuráveis e versionados por tenant; valores preenchidos validados em JSON (`specifications`). Exigir as informações técnicas aplicáveis na conferência e aprovação. Criar equipamento em atendimento salvo, inclusive no recebimento ou na execução em campo, e vinculá-lo à ficha na mesma operação. Manter o cadastro opcional do acervo como exceção (AC18). A lista geral e a ficha do cliente permitem consultar e editar os equipamentos existentes. Em [Movimentação](../ux/Mapa_Telas_Navegacao_MVP.md#movimentação-de-equipamentos), consultar quais equipamentos permanecem na empresa, a quem pertencem, há quanto tempo entraram e em que etapa estão. Consultar entradas e saídas do dia e a lista de cada indicador. |
| RF-04 | Serviços | Categorias, código, nome, descrição, preços sugeridos por classificação, local de execução, tipos de ativos compatíveis, exigência de ativo/documento/aprovação e modelo documental. Cadastrar sem ativo prévio. Oferecer Todos os tipos ou Tipos específicos (um ou mais), independentemente da exigência de identificação na execução (RN-SRV-003). Permitir serviços sem ativo ou documento, embora a SEND emita certificado como padrão. Classificação efetiva acreditada/não acreditada confirmada na execução, não inferida automaticamente do catálogo. |
| RF-05 | Propostas | Rascunho único com itens, quantidades, preços negociados, descontos, escopo, instruções técnicas, prazos, condições, validade e revisão. Copiar as condições técnicas e gerais da empresa ao iniciar a proposta, com edição individual e opção de restaurar o padrão atual após confirmação. Gerenciar os dois padrões em página própria de Configurações. Exigir os dois textos e a validade na emissão. Sem responsabilidades, o PDF se intitula “Proposta comercial”. Com responsabilidades da empresa, do cliente ou de ambos, o PDF se intitula “Proposta técnico-comercial” e mostra as partes preenchidas. A equipe autorizada consulta na OS as responsabilidades aceitas e aplicadas à revisão exibida. Permitir orçar equipamentos sem TAG/série ou cadastro individual. Em campo, usar a unidade escolhida para o item ou herdar a unidade geral. Se ambas faltarem, deixar a definir. A regra também vale para equipamentos identificados. A escolha do local do serviço preserva o cadastro do equipamento. Em laboratório, planejar o laboratório próprio. Permitir movimentação permanente e autorizada pelo formulário. Aprovação registrada manualmente com evidências quando aplicáveis. |
| RF-06 | Ordens de serviço | Em todas as empresas, o primeiro aceite válido gera uma OS em **Aguardando abertura** ou aproveita um vínculo legado válido. Bloquear criação direta e vínculo manual. **Abrir OS** inicia o planejamento e atribui a coordenação a quem confirmou. Para coordenar, exigir vínculo ativo do proprietário ou permissão de preparar OS na empresa, conforme RN-OS-005. Exigir liberação operacional separada. Manter número permanente e revisões do planejamento. Vários itens por OS; previsão de entrega, local, responsável, cliente, condições e referências comerciais. |
| RF-07 | Execução | Uma OS pode possuir várias execuções/visitas e itens efetivamente realizados. Antes do aceite, vincular a custódia à solicitação salva e aos equipamentos entregues. Após o aceite, continuar pela OS sem duplicar entradas ou anexos. Permitir vários serviços da mesma modalidade por equipamento no atendimento. Bloquear o recebimento de equipamentos externos e novos vínculos externos durante a custódia. Preservar devoluções anteriores e pendentes. Permitir selecionar/cadastrar equipamento durante recebimento ou execução e complementar especificações durante a execução por técnico autorizado. Registrar técnico, datas, ativos identificados, serviços, resultados metrológicos da execução, fotos, planilhas externas e observações. Permitir inclusão, substituição, omissão e mudança de serviço com justificativa. |
| RF-08 | Divergências | Comparar planejado e executado, sinalizar diferenças por item e quantidade, registrar motivo, autorização/evidência, responsável e resolução. Revisar a OS quando necessário, preservando versões anteriores e sem alterar os fatos registrados na execução. |
| RF-09 | Documentos técnicos | Geração nativa de dois modelos Blade para manômetros: acreditado e não acreditado. Reutilizar dados da empresa, cliente, ativo, OS e execução; preencher manualmente resultados, padrões utilizados, rastreabilidade, procedimento, condições ambientais e observações. Importação de PDF para demais certificados/laudos. Modelos controlados e versionados, sem editor visual. |
| RF-10 | Aprovação e publicação | Rascunho, envio à conferência/aprovação, devolução, aprovação autorizada e publicação. Exigir a completude das informações técnicas aplicáveis na conferência e aprovação. Liberar por item/documento, independentemente da conclusão integral da OS, após resolução das pendências impeditivas que lhe dizem respeito. Preservar PDF, dados da emissão, versão do modelo, aprovador e datas. |
| RF-11 | Revisões e autenticidade | Número permanente, revisão independente e identificador público não sequencial por revisão. QR Code, hash SHA-256 do PDF final, status publicado/substituído/cancelado e motivo de revisão ou cancelamento. Página pública sem download de PDF, com somente metadados autorizados, sem expor resultados confidenciais. |
| RF-12 | Próximas intervenções | Configurar periodicidade opcional no serviço. Sugerir a data por equipamento a partir da realização, permitir ajuste manual e manter o histórico. Confirmar na publicação do certificado ou laudo exigido ou na conclusão autorizada do serviço sem documento. |
| RF-13 | Portal do cliente | Contas individuais por contato, escopo restrito ou total, liberação independente da publicação, convites e avisos opcionais, recuperação de senha, busca e filtros, PDF vigente e ZIP privado. [PRD multiusuário](../modulos/portal/SEND-PRD-Portal-do-Cliente-Multiusuario-v1.0.md) |
| RF-14 | Numeração | Configurar prefixo, sequência inicial, formatação, ano e reinício anual opcional. Com Atendimento ativo, numerar no primeiro salvamento válido. Proposta e OS recebem a mesma referência em registros próprios na emissão e na liberação. Preservar números anteriores e as séries independentes de certificados e laudos. Sem ativação, manter sequências por empresa, tipo e série documental. Não reutilizar números cancelados; revisões preservam número original. Emissão concorrente sem duplicidades. |
| RF-15 | Auditoria | Registrar ações críticas, autoria, data/hora, alterações, aprovações, revisões, cancelamentos e conciliações. Proteger o histórico contra alterações e exclusões indevidas. |
| RF-16 | Interface | Web responsiva para computador, tablet e celular; sem funcionamento offline. Interface operacional simplificada para técnicos. Painel inicial básico, sem análises avançadas. |

### DEV-INT-01 · Integrações por empresa (20/12/2026)

O administrador com `company.manage` pode cadastrar e testar uma conta SMTP e um webhook externo do Chait em **Configurações → Comunicações → Integrações**. As empresas podem operar com zero, um ou dois canais. Habilitar permite o teste manual. O administrador informa um único e-mail a cada teste SMTP. O aceite indica que o servidor aceitou a mensagem para esse endereço. A captura no Chait confirma o recebimento da amostra fictícia em modo Teste. A amostra e o envio de propostas usam os mesmos campos. O SEND fornece telefone, nome, mensagem pronta e um identificador para detectar repetições. Links e valores, quando presentes, fazem parte do texto. O teste não comprova a entrega ao destinatário. O compartilhamento manual de propostas segue a DEV-INT-02. Ver [roteiro de homologação](../evidencias/DEV-INT-01/README.md).

### RF-05 · Retomar ou encerrar a negociação

Na ficha, a confirmação de uma alteração da proposta emitida exige motivo e cria a nova revisão em **Rascunho**. As edições seguintes usam esse mesmo rascunho. Antes da primeira OS, priorizar **Gerar proposta** e bloquear o envio da versão anterior. Antes da primeira OS, permitir consultar e registrar a recusa da revisão emitida anterior. Somente o aceite da nova revisão após sua emissão pode gerar a OS. O rascunho de uma proposta ou de uma OS preserva o trabalho já autorizado pela versão liberada. [RN-PRO-006 e RN-OS-002](BRD_2.md)

A recusa ou o vencimento permite preparar outra revisão no mesmo atendimento. O resumo passa a mostrar **Rascunho** assim que a nova versão é criada. A emissão inicia nova espera pela decisão. A negociação inicial termina com a aprovação ou com o cancelamento definitivo e justificado da proposta. Até o primeiro aceite, a equipe autorizada pode cancelar inclusive um rascunho ou uma proposta sem resposta. Preservar o histórico e permitir as devoluções pendentes. [RN-PRO-010](BRD_2.md#51-estados-da-revisão-de-proposta)

### DEV-INT-02 · Compartilhar proposta emitida

Na revisão emitida da proposta, a equipe autorizada pode copiar um link ou confirmar o envio por e-mail, WhatsApp ou ambos. Na ficha centralizada, **Proposta → Enviar ao cliente** reúne a revisão emitida, a conferência por destinatário e o histórico autorizado. A barra de avanço oferece o envio após a emissão. A resposta do cliente pode ser registrada mesmo quando a proposta foi entregue por outro meio. Na navegação anterior, a entrada é **Comercial → Propostas → Detalhes**. O cliente consulta o PDF original da revisão vigente sem login. Em **Configurações → Comunicações**, a empresa acompanha a fila de envios, mantém um modelo por evento para os dois canais e pode liberar a edição pontual. Reenvios são individuais e exigem nova confirmação. A abertura do PDF é independente da decisão comercial, que continua manual. Emissão, recebimento, aceite, OS e publicação de certificado não enviam mensagens. Permanecem fora do escopo os avisos automáticos e o acesso público ao PDF de certificados.

Ver [RF-COM-01 a 09 e critérios de aceite](../modulos/integracoes/DEV-INT-02-envio-de-propostas.md) e [homologação local](../evidencias/DEV-INT-02/README.md).

## 5. Fluxos principais

### 5.1 Comercial e operacional

**Busca e prevenção de duplicidade.** Os seletores de equipamentos, tipos, serviços e categorias ajudam a localizar registros mesmo com pequenas variações de escrita. No cadastro principal ou rápido, avisar sobre semelhantes e pedir confirmação para coincidências prováveis. No cadastro rápido, permitir usar a opção existente sem criar outro registro.

**Preços por classificação · RF-04 e RF-05.** Um serviço pode ter uma classificação padrão e até três sugestões independentes de preço. Na solicitação, selecionar o serviço registra a classificação inicial e a referência correspondente. O comercial deve definir a classificação ao salvar um item novo ou editado na proposta. Itens importados ainda sem classificação podem ser corrigidos um a um e impedem a emissão. Zero informado e preço ausente têm significados diferentes. A proposta usa a mesma folha de **Visualizar** para emitir. O plano aceito preserva a previsão sem exibir os preços. A execução confirma a classificação efetiva. O comercial decide o valor da negociação. A alteração de uma proposta emitida, inclusive visual, requer nova revisão. Laudos e dados anteriores aguardam validação em [D2 e D3](../modulos/comercial/SEND-PRD-Precos-por-Classificacao-v1.0.md#8-decisões-em-aberto).

**Solicitações.** O atendimento pode registrar uma necessidade em texto livre, sem escolher serviço ou consultar valores. Quem pode alterar o serviço e gerenciar o catálogo pode cadastrá-lo diretamente na linha em edição. No rascunho, negociar o valor de um serviço selecionado requer também autorização para elaborar propostas.

| Etapa | Atendimento centralizado | Empresa ainda sem conciliação |
|---|---|---|
| Antes do encaminhamento | Quem gerencia solicitações pode corrigir o pedido e os itens, preservando o cliente e a propriedade dos equipamentos. | O pedido também admite edição enquanto estiver em rascunho. |
| Após o encaminhamento | A solicitação fica **Concluída** e seus dados ficam disponíveis para consulta, inclusive para quem gerencia solicitações. **Iniciar proposta** cria o rascunho comercial. Os ajustes passam para a proposta. | O pedido fica **Aguardando proposta**. A precificação autorizada preserva o relato e a identificação originais. |
| Conversão | Exige consulta e conversão da solicitação e permissão para elaborar a proposta. O rascunho pode receber itens incompletos para complementação. | A ação de salvar e gerar proposta exige autorização de conversão e criação, além da autorização aplicável à gravação. |

Ver [DEV-029A](../planejamento/Planejamento_Desenvolvimento_MVP.md), [cenários de atendimento](../../tests/Feature/CustomerRequests) e [integração comercial](../../tests/Feature/Proposals/CommercialIntegrationTest.php).

```text
Cliente → Solicitação (opcional, com recebimento se houver entrega antecipada)
        → Proposta → Primeiro aceite válido → OS aguardando abertura
        → Abrir OS → Em planejamento → Liberar OS
        → OS liberada (revisão inicial) → Execução real (uma ou mais visitas)
        → Registro e conciliação de divergências, quando houver
        → Conferência / aprovação técnica por documento
        → Publicação → Portal do cliente
```

Sem entrega antecipada, a proposta pode ser criada diretamente. Se a entrega ocorrer antes do primeiro aceite de uma proposta direta, iniciar o recebimento cria um vínculo de custódia com a proposta existente. Esse vínculo preserva a origem direta. A movimentação física mantém a referência já atribuída, não define o escopo e permanece consultável, mesmo sem aceite. A execução continua sujeita à autorização aplicável. O técnico pode complementar especificações do cadastro permanente durante o atendimento; os resultados metrológicos são mantidos na ocorrência de execução. A conciliação e a elaboração dos documentos podem avançar em paralelo. A publicação de um documento depende apenas das aprovações e pendências impeditivas aplicáveis a ele.

**Cenário de campo:** OS prevê dois manômetros A e B. No local, A é atendido, B não é localizado, C o substitui e D é adicionado. O técnico registra os fatos, justificativas e autorizações aplicáveis. O sistema sinaliza as diferenças. O responsável concilia e revisa a mesma OS, preservando a versão original. A e os demais itens aptos podem ter certificados liberados separadamente.

### 5.2 Certificados

```text
Dados da execução → Rascunho (nativo ou PDF importado)
 → Conferência → Aprovação autorizada → Publicação da revisão
 → Validação pública / download autenticado
```

Em caso de correção, criar nova revisão; a versão anterior continua acessível ao histórico autorizado, identificada como substituída, após a publicação da nova. Cancelamento deve ser justificado. Não alterar PDFs já assinados. O procedimento previsto exige o QR Code antes da assinatura final. Na [importação local](../../app/Actions/Certificates/ImportCertificatePdf.php), a equipe confere a identidade e o QR preparados previamente. Documentos assinados ou incompatíveis dependem de tratamento homologado. A sequência de aprovação, assinatura e publicação aguarda PV-03 a PV-05.

### 5.3 Estados independentes

A ficha apresenta os estados por documento, a tarefa atual e os indicadores de execução. O [catálogo de status](Catalogo_de_Status.md) detalha os códigos e rótulos locais.

- A emissão da proposta inicia a espera pela decisão do cliente. Compartilhar a proposta é uma ação separada.
- A OS mantém seu andamento operacional enquanto a equipe acompanha divergências, execução, documentação e custódia.
- A visita e cada item executado têm estados próprios. A conferência e a aprovação técnica pertencem ao fluxo documental.
- Em revisão de certificado, a publicação anterior permanece vigente até substituição ou cancelamento.

Os critérios de encerramento e retomada da OS aguardam validação em PV-02. As transições previstas permanecem no [BRD](BRD_2.md).

## 6. Requisitos técnicos e não funcionais

| Área | Diretriz |
|---|---|
| Arquitetura | Monólito modular em PHP/Laravel, MySQL compartilhado, Filament no painel, portal web responsivo. Sem microserviços. |
| Dados | Entidades operacionais vinculadas ao tenant; chaves, relacionamentos e restrições de unicidade coerentes com o isolamento. Validar pertencimento de IDs relacionados ao mesmo tenant e cliente quando aplicável. |
| Acesso | Autorização no servidor para consultas, mutações, downloads e ações administrativas. Isolamento também em jobs, cache, storage e exportações. |
| Arquivos | Armazenamento privado, autorização no download, controle de tipo/tamanho e tratamento seguro de uploads; ZIP somente com arquivos autorizados. |
| Integridade | Emissão e numeração transacionais; snapshot dos dados e do modelo usado na emissão; PDF final persistido, não regenerado a partir de dados mutáveis. |
| Validação pública | URL estável com token não sequencial por revisão, limitação de exposição e de abuso; autenticidade documental separada da data de próxima calibração. QR Code e hash não substituem assinatura digital. |
| Operação | Backups, restauração testada, logs, monitoramento de erros e HTTPS antes da entrada em produção. |
| Qualidade | Testes automatizados de isolamento multiempresa/cliente, permissões, versionamento, concorrência de numeração, publicação, divergências, downloads e vencimentos. |

A [arquitetura](../engenharia/Arquitetura_Laravel_MVP.md) registra a stack selecionada. O sistema usa RBAC próprio com Gates e Policies e auditoria em `activity_logs`. A sugestão inicial de pacotes Spatie para essas funções ficou superada pelo desenho adotado.

## 7. Mapa funcional de dados (conceitual)

```text
Tenant → usuários / permissões / configurações / sequências
       → clientes → contatos / unidades → ativos → tipo / especificações
       → catálogo de serviços ↔ tipos de ativos
       → atendimento (quando ativado) → solicitação opcional / proposta / OS
       → propostas → revisões / itens
       → OS → revisões / itens planejados
            → execuções → itens executados → divergências / registros técnicos
                         → documentos → revisões / PDFs / aprovações
                         → próxima intervenção (ativo + serviço)
       → auditoria
```

Os registros de padrões usados no certificado serão preenchidos manualmente e preservados de modo estruturado, sem cadastro central de padrões. Vencimentos não pertencem exclusivamente ao ativo: diferentes serviços no mesmo ativo podem possuir datas diferentes. Consultar o [modelo lógico](../engenharia/Modelagem_Banco_Dados_MVP.md) e o [inventário físico](../engenharia/schema.md).

## 8. Critérios de aceite essenciais

Os cenários abaixo são complementados por [CA-ATD-01 a 20](../modulos/atendimento/SEND-PRD-Atendimento-Centralizado-v1.0.md#9-homologação-funcional) e pelos critérios de [preços por classificação](../modulos/comercial/SEND-PRD-Precos-por-Classificacao-v1.0.md). A aprovação formal de cada fluxo depende das evidências de homologação.

| ID | Cenário verificável |
|---|---|
| CA-01 | Duas empresas podem ter o mesmo número de OS sem compartilhar dados; usuários de uma não acessam registros, PDFs ou exportações da outra. |
| CA-02 | Um cliente autenticado não consulta documentos de outro cliente, inclusive tentando acessar IDs ou URLs diretamente. |
| CA-03 | O comercial pode propor serviços sem identificar todos os ativos. Em qualquer empresa, o primeiro aceite válido gera uma única OS em **Aguardando abertura**, com abertura e liberação manuais separadas. |
| CA-04 | Técnico registra equipamento adicional, substituição ou item ausente sem sobrescrever planejamento; divergência e revisão ficam auditáveis. |
| CA-05 | Impedir recebimento de equipamento externo e mistura de modalidades para o mesmo equipamento no atendimento. Permitir recebimento antes de definir a modalidade. No laboratório, receber e devolver por equipamento na solicitação antes do aceite, sem OS. Após o aceite, continuar pela mesma OS, inclusive para devolver instrumentos fora do escopo. |
| CA-06 | Um certificado apto é publicado enquanto outros itens da OS permanecem pendentes; documento com pendência impeditiva não é publicado. |
| CA-07 | Manômetro gera certificado pelos dois modelos nativos com dados técnicos manuais; demais modelos podem ser importados e publicados após aprovação. |
| CA-08 | QR Code identifica a revisão correta; a página pública informa situação sem permitir download do PDF. Revisões substituídas/canceladas são sinalizadas. |
| CA-09 | Cliente baixa um PDF ou ZIP com documentos autorizados; rascunhos e anexos técnicos internos não aparecem no portal. |
| CA-10 | Alterar cadastro do ativo não modifica PDF nem snapshot de certificado publicado; correção documental exige revisão. |
| CA-11 | Um ativo mantém datas distintas para diferentes serviços, inclusive datas não definidas; autenticidade não muda apenas porque a próxima intervenção passou. |
| CA-12 | Emissões simultâneas não geram números duplicados na mesma sequência; número cancelado não é reaproveitado. |
| CA-13 | No Atendimento, o equipamento pode ser cadastrado com especificações parciais, completas ou vazias. O pedido pode usar os valores como sugestões sem alterar o equipamento. Usuário autorizado complementa os campos na versão associada; valores informados são validados, e a completude técnica aplicável é exigida na conferência e aprovação. |

## 9. Fora do escopo inicial

Cálculos metrológicos no Laravel; automação de macros/planilhas; cadastro, histórico e controle de padrões de referência; modelos nativos além dos dois manômetros; editor visual de documentos; dashboard avançado de vencimentos; avisos automáticos e propostas de renovação; permissões por unidade; aprovações de propostas no portal; acompanhamento de execução no portal; WhatsApp automático; offline/PWA com sincronização; aplicativo nativo; faturamento e emissão fiscal; assinaturas SaaS, cobrança, cadastro autônomo de tenants e domínios personalizados. A impressão automática de etiquetas fica fora até decisão específica. A [prova individual](../modulos/certificados/etiqueta-de-calibracao.md) já está disponível após a publicação.

## 10. Indicadores de sucesso (sem metas numéricas aprovadas)

- Tempo entre execução e disponibilização de certificado.
- Proporção de certificados elegíveis publicados e acessíveis no portal.
- Redução de retrabalho comercial provocado por diferenças de campo.
- Cobertura de registros de próxima intervenção quando aplicáveis.
- Incidentes de acesso indevido entre empresas ou clientes (objetivo: zero).

## 11. Riscos, hipóteses e validações pendentes

| Tema | Tratamento |
|---|---|
| Escopo grande para MVP | Congelar novas funcionalidades; utilizar PDF importado para ampliar cobertura sem implementar todos os modelos. |
| Acreditação e integridade técnica | Responsável técnico deve validar modelos, escopo acreditado, procedimentos de autorização, dados obrigatórios, critérios de aprovação/publicação e validação do sistema antes de uso oficial. |
| PDF e assinatura | Validar o fluxo de QR Code para arquivos importados, em especial documentos já assinados, sem modificar conteúdo assinado. |
| Dados manuais | Conferência técnica permanece indispensável; não há verificação automática de cálculos ou validade dos padrões no MVP. |
| Campo sem internet | Técnicos mantêm planilhas externas e registram dados posteriormente. |
| Credenciais compartilhadas | Usar uma conta por pessoa e revisar o alcance do acesso total antes da confirmação. |
| Dados públicos | Validar com a SEND quais metadados podem ser exibidos, especialmente identificação do ativo e informações do cliente. |
| Numeração e modelos | Confirmar formatos reais, séries, escopo de acreditação e homologar os modelos nativos com a SEND. Os modelos de referência já estão no Google Drive da SEND, inclusive nas planilhas de calibração. |
| Migração histórica | Estratégia e volume de importação de clientes, ativos e certificados antigos ainda não definidos; não presumir migração em massa como requisito contratado. |
| Identidade do produto | Nome comercial, domínio, propriedade intelectual, licenciamento e operação SaaS ainda não definidos. |

## 12. Referências internas consultadas

Documentos disponibilizados pela SEND na pasta do Google Drive informada no projeto: `PL-COM-002 Rev04 - Solicitação do Cliente.xlsx`; `FM-COM-003 Rev03 Ordem de Serviço - Esfigmomanômetro.xlsx`; `FM-COM-004 Rev00 Proposta Técnica.docx`; `SME 4890 - 15000 psi - ROV-ESM-MAN-052-21.pdf`; `Apresentação SEND-Portfólio de Serviços 2026.pdf`; `PL-LAB-018_CADASTRO_E_CONTROLE_DE_PADROES (Reparado).xlsx`; `PLANILHA_CALIBRACAO_MANOMETRO_17025.xlsm`; inventário das planilhas e organograma. Esta versão consolida as decisões da conversa; não representa auditoria integral das fórmulas, macros ou procedimentos da empresa.

## 13. Situação do produto

A especificação original evoluiu com o [BRD](BRD_2.md), as entregas de [equipe e permissões](../modulos/administracao/SEND-PRD-Equipe-e-Permissoes-v1.0.md), [integrações](../modulos/integracoes/DEV-INT-01-integracoes.md) e [envio de propostas](../modulos/integracoes/DEV-INT-02-envio-de-propostas.md). A cobertura de RF-01 a RF-16 está no [quadro de implementação](../planejamento/estado-atual.md).

**Ajuste de homologação DEV-011 (17/12/2026):** os esclarecimentos de RF-03, RF-06, RF-07, CA-05 e CA-13 relativos à identificação, complementação técnica e custódia estão aprovados. A implantação das etapas operacionais e da conferência/aprovação segue o planejamento correspondente.


## Localização de equipamentos · decisão de 26/12/2026

RF-02 e RF-03 permitem cadastrar uma instalação na ficha do cliente ou no fluxo autorizado de equipamento. O tipo é livre com sugestões da empresa, o nome é obrigatório e o endereço é opcional. A instalação e o complemento textual são opcionais no equipamento. A pesquisa inclui o complemento e as movimentações individuais e em massa mantêm histórico. RF-06/07 distinguem localização permanente, local planejado e local efetivo. RF-09 conserva a leitura das versões documentais. A personalização dos certificados será analisada separadamente. Ver RN-INS, RN-MOV e RN-LOC do BRD.

Os modelos de referência estão disponibilizados no Google Drive da SEND, inclusive nas planilhas de calibração com diversas versões dos certificados. A implementação local dos dois modelos de manômetro está registrada na [DEV-032](../evidencias/DEV-032/README.md). PV-04/G04 tratam exclusivamente das validações e homologações necessárias ao uso oficial, com desenvolvimento permitido.
