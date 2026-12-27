# BRD — Regras de Negócio | Gestão de Serviços de Inspeção e Certificados

**Base v0.1 de 16/12/2026** · Revisão documental de 27/12/2026 · Proposta de regras do MVP com decisões incrementais aprovadas. Os pontos PV aguardam validação da SEND.

[Índice](../README.md) · [Pauta da SEND](../planejamento/perguntas.md) · [Módulos](../modulos/README.md) · [Implementação local](../planejamento/estado-atual.md) · [Pendências e decisões](../planejamento/pendencias.md)

[OS](#6-ordem-de-serviço-e-planejamento-rf-06-rf-08) · [Execução](#7-execução-dos-serviços-rf-07) · [Certificados](#9-certificados-laudos-e-modelos-rf-09-rf-10) · [Portal](#12-portal-do-cliente-rf-13) · [Decisões PV](#15-decisões-complementares-propostas-e-validações-pendentes) · [Testes](#16-cenários-mínimos-de-teste-e-rastreabilidade)

**Documento de origem:** [PRD_1.md](PRD_1.md), v0.1

**Cliente piloto:** SEND Metrologia e Engenharia

**Escopo:** MVP multiempresa em Laravel, com emissão de certificados, gestão comercial e operacional e portal do cliente.

## Regras de execução e documentação

**RN-EXE, RN-CER e RN-ACL-003 · 24/12/2026.** Em [Execução e Certificados e laudos no Atendimento](../modulos/atendimento/SEND-PRD-Atendimento-Execucao-Certificados-v1.0.md), D01–D06 distinguem responsável técnico e elaborador. Concluir não encaminha para conferência. Transferência não concede permissão de editar ou aprovar. Correções técnicas preservam a execução e exigem versão com justificativa.

**RN-NUM-003 a 005 e 007 · Acervo anterior.** A [virada](../modulos/certificados/SEND-PRD-Importacao-de-Certificados-v1.0.md#3-virada-da-numeração) separa a última reserva histórica da próxima emissão. A importação preserva a identificação original sem avançar o contador. Apenas outra revisão do mesmo certificado histórico do mesmo cliente reutiliza o número. A revisão vigente conserva a política de acesso do certificado.

**RN-CER-013 e RN-QR-001 a 006 · Acervo · 26/12/2026.** O painel de importação reserva uma URL por tentativa antes do anexo. O uso da imagem é opcional. A consulta só identifica a revisão após a gravação integral. Desistir encerra a reserva. A consulta distingue o acervo de emissões internas e preserva a identidade da revisão substituída. O SEND não modifica PDFs para inserir o QR. PV-05 e PV-06 seguem para homologação.

**Complemento de 24/12/2026 · RN-EXE, RN-DIV, RN-CER, RN-REV e RN-OS-013.** A responsabilidade ativa pertence ao item. Recolher exige assumir antes de editar. O adicional explícito exclusivamente comercial permite publicação, preservando o bloqueio do encerramento até a conciliação. Impedimentos técnicos e abrangentes continuam vigentes. [Decisões D01–D10](../modulos/operacao/SEND-PRD-Execucao-de-Servicos-v1.0.md).

## Serviços e equipamentos no atendimento · 24/12/2026

RF-05 a RF-07, RN-PRO-002, RN-OS-003/004, RN-EXE-002 a 005 e 011. A linha comercial pode ter de zero até a quantidade contratada de equipamentos distintos. Cada serviço consome sua própria quantidade. Um aparelho pode receber vários serviços e conta uma vez na custódia. A identificação compatível dentro do saldo dispensa revisão. [Decisões e critérios de aceite](../modulos/atendimento/SEND-PRD-Servicos-e-Equipamentos-v1.0.md)

## Atendimento centralizado · 22/12/2026

**Atendimento e PV-09.** Empresa nova recebe série contínua iniciada em 1, sem prefixo, sufixo ou ano. Ajustes exigem autorização e antecedem o primeiro uso. Empresas com histórico preservam a conciliação e os números existentes. As séries de certificados e laudos são independentes. Uma ficha com encerramento legado continua protegida contra edição.

Para empresas conciliadas, RN-NUM-001–008 e em especial RN-NUM-006 passam a distinguir a atribuição do número do pedido no primeiro salvamento da associação tipada da proposta na emissão e da OS na liberação. As revisões avançam de forma independente. Preservar identificadores históricos, inclusive divergentes, sem consumir outro contador em revisões. PV-09 continua aplicável ao formato e ao início da série.

RN-PRO-005–009, RN-OS-001–013 e RN-EXE-005 continuam em vigor. Alteração só de preço exige revisão comercial e preserva a OS. Alteração do escopo acordado requer aceite e aplicação antes da liberação. Responsável, datas e observação do laboratório impressos afetam a OS. O responsável interno e a previsão interna de entrega, registrados separadamente na ficha, dispensam revisão. A primeira mudança com impacto e a ampliação do impacto para a OS exigem confirmação ao salvar. Salvar uma edição não autoriza trabalho nem altera custódia. Na proposta direta, iniciar o recebimento explicitamente cria apenas a origem de custódia. Em todas as empresas o primeiro aceite válido coloca a OS em **Aguardando abertura**.

**Decisão de 22/12/2026 · ATD-06, RN-CLI-001, RN-OS-010, RN-OS-011 e RN-OS-013.** A ficha mostra o status do documento mais avançado que o perfil pode consultar. A OS tem prioridade sobre a proposta e a proposta sobre a solicitação. O Atendimento não tem status, cancelamento ou conclusão próprios. **Encaminhar ao comercial** exige cliente ativo, solicitante ativo desse cliente e pelo menos um item salvo. A confirmação conclui a solicitação e preserva seus dados, itens e anexos para consulta. Os ajustes seguintes são feitos na proposta. Somente a solicitação em rascunho admite edição ou cancelamento. A partir de 23/12, o cancelamento requer consulta e permissão específica. Na ficha, exige justificativa e ausência de devoluções pendentes. Cancelar a OS exige autorização e preserva o registro de devoluções.

[Especificação DEV-ATD](../modulos/atendimento/SEND-PRD-Atendimento-Centralizado-v1.0.md) · [Evidências e limites](../evidencias/DEV-ATD/README.md)

## 1. Finalidade e interpretação

Este documento traduz o PRD em regras verificáveis para implementação, modelagem e testes. Não substitui procedimentos técnicos, contratuais ou normativos do laboratório. Regras propostas que ainda exigem confirmação estão identificadas na seção 15. Os identificadores `RN-*` são estáveis e devem ser referenciados em tarefas, testes e decisões de arquitetura.

**Termos:** tenant = empresa prestadora que utiliza o SaaS; cliente = contratante dessa empresa; ativo = equipamento ou instrumento; item planejado = previsão de trabalho em uma revisão de OS; item de execução = ocorrência individual do trabalho real; documento = certificado ou laudo; revisão = versão identificável de um documento ou planejamento; pendência impeditiva = questão que precisa ser resolvida antes da publicação do documento afetado.

**Invariantes prioritárias:** não misturar empresas ou clientes; não confundir planejamento com execução; não ocultar divergências; não sobrescrever documentos publicados; não liberar documento sem aprovação aplicável; não presumir validade metrológica ou acreditação.

## 2. Multiempresa e acesso (RF-01, RF-15)

As regras [EQ-01 a EQ-07](../modulos/administracao/SEND-PRD-Equipe-e-Permissoes-v1.0.md) complementam RN-TEN-002/003/006/007 e RN-ACL-001/002. O vínculo de proprietário é único, permanente e independente dos papéis. O cadastro de empresa cria o vínculo do proprietário fora da administração SaaS, com e-mail novo e senha temporária de uso exclusivo no primeiro acesso. O convite inicial e a resolução auditada de pendências permanecem para o legado. Recuperação administrativa preserva a titularidade. Para funcionários novos, o cadastro direto exige gestão de usuários e atribuição de perfis. O primeiro login exige troca da senha temporária. Aplicam-se EQ-04 e EQ-06 e os critérios CA-15 e CA-16 de Equipe e permissões.

Somente o titular em acesso total gerencia os próprios papéis. Terceiros não podem alterar suas atribuições ou desativá-lo. Ao atuar por perfil, valem exclusivamente as permissões atuais do perfil escolhido e as restrições comuns de delegação. Perfil inválido bloqueia ações até nova escolha. Permanecem as exigências de habilitação, autoria, isolamento e integridade documental.

| ID | Regra de negócio |
|---|---|
| RN-TEN-001 | Cada tenant representa uma única empresa prestadora/emissora no MVP. CNPJs alternativos para faturamento serão tratados manualmente; não haverá módulo fiscal nem múltiplos emissores no mesmo tenant. |
| RN-TEN-002 | Todo dado operacional, arquivo, configuração, sequência e papel empresarial deve pertencer a um tenant. Uma empresa não pode consultar, alterar ou relacionar dados de outra. |
| RN-TEN-003 | O contexto da empresa ativa deve decorrer de vínculo autorizado do usuário, nunca apenas de um `tenant_id` informado pelo navegador. A restrição também vale para pesquisas, filas, exportações, cache e downloads. |
| RN-TEN-004 | Códigos e numerações empresariais podem coincidir entre tenants, respeitada a unicidade dentro do escopo de cada sequência ou cadastro. |
| RN-TEN-005 | Alterações de identidade da empresa, logotipo e informações de acreditação afetam documentos futuros, mas não modificam documentos ou revisões já emitidos. Exibir o rótulo e o valor da inscrição estadual da emitente somente quando houver registro nos dados do documento. |
| RN-TEN-006 | A administração global do SaaS gerencia tenants. Acesso excepcional a dados operacionais exige autorização explícita e registro de auditoria; não é uma permissão irrestrita por padrão. |
| RN-TEN-007 | Desativar um tenant ou vínculo de usuário impede novos acessos autenticados daquele contexto. Dados e documentos históricos não devem ser apagados por essa operação. A política de continuidade da validação pública em caso de desativação deverá ser definida antes da implantação. |
| RN-ACL-001 | Papéis e permissões são configuráveis por tenant. Usuários internos podem acumular funções, mas cada ação exige permissão específica. |
| RN-ACL-002 | Cada empresa escolhe [por perfil ou por serviço](../modulos/administracao/SEND-PRD-Equipe-e-Permissoes-v1.0.md#critério-de-aprovação-de-certificados-e-laudos). Toda aprovação exige vínculo ativo e `certificates.approve`. Por perfil, vale para qualquer serviço e classificação. Por serviço, inclusive para o titular, exigir também autorização técnica vigente para a combinação exata. Apenas o proprietário em acesso total pode mudar o critério. A troca é auditada e exige nova aprovação das revisões ainda sem publicação. |
| RN-ACL-003 | Permissões de elaborar, conferir, aprovar, publicar, revisar e cancelar documentos devem ser distinguíveis. Acúmulo de funções é permitido quando autorizado pelo procedimento da empresa; não presumir obrigatoriedade de dupla aprovação em todos os casos. |
| RN-ACL-004 | Usuário de portal acessa apenas seu próprio cliente dentro do tenant, inclusive quando possui o mesmo e-mail ou conta associada a outro contexto. Não pode acessar funções internas. |
| RN-ACL-005 | Cada contato pode ter uma identidade ativa no cliente. Uma conta admite vínculos independentes em clientes diferentes. Trocar o e-mail preserva escopo, concessões e bloqueios. Invalidar o login anterior neste cliente, convites e entregas anteriores. Exigir confirmação do novo endereço. A equipe pode bloquear explicitamente o contato mesmo antes da ativação. Preservar a conta global e a auditoria. |
| RN-ACL-006 | A autorização deve ser verificada no servidor em cada ação e download. Ocultar menus ou botões não é controle de acesso. |

**Cancelamento da solicitação · 23/12/2026.** A [política de solicitações](../../app/Policies/CustomerRequestPolicy.php) exige `customer_requests.view` e `customer_requests.cancel` nos dois fluxos. A [ação de cancelamento](../../app/Actions/CustomerRequests/ManageCustomerRequests.php) exige rascunho, versão atual e justificativa. A ficha centralizada deve admitir mudanças e estar sem proposta, OS ou devoluções pendentes. Editar e encaminhar o rascunho requerem gestão. Iniciar uma proposta a partir da solicitação exige consulta, `customer_requests.convert` e `proposals.manage`. O [cancelamento de OS](../../app/Policies/WorkOrderPolicy.php) exige `work_orders.cancel` e acesso à OS em **Aguardando abertura**, liberada ou em execução.

### 2.1 Matriz inicial de responsabilidades

A matriz exemplifica responsabilidades. Empresas novas começam sem perfis. A importação dos modelos Atendimento, Comercial e Laboratório é opcional. O proprietário começa em acesso total, sem papel obrigatório. Permissões efetivas e autorização técnica prevalecem.

| Ação | Perfil sugerido |
|---|---|
| Gerenciar tenants | Superadministrador SaaS |
| Configurar empresa, usuários e papéis | Proprietário em acesso total ou gestor com delegação suficiente |
| Configurar modelos habilitados e sequências | Proprietário em acesso total ou usuário com as permissões correspondentes |
| Clientes, propostas e registro de autorização comercial | Comercial |
| Liberar/revisar OS, distribuir trabalho e conciliar divergências | Comercial/coordenador, conforme permissão |
| Registrar atendimento, ativos, resultados e anexos | Técnico |
| Conferir resultados e devolver documentos | Conferente |
| Aprovar documento | Signatário autorizado |
| Publicar, substituir ou cancelar documento | Usuário com permissão específica e aprovações aplicáveis |
| Consultar e baixar documentos próprios publicados | Cliente |

## 3. Clientes, unidades e equipamentos (RF-02, RF-03)

**Movimentação de equipamentos · ATV-04 · 27/12/2026.** Aplicam-se RN-EXE-005, RN-MOV-006 e CA-05. Na [consulta de custódia](../ux/Mapa_Telas_Navegacao_MVP.md#movimentação-de-equipamentos), uma entrada continua em aberto até o registro da devolução, inclusive após cancelamento, publicação ou liberação para entrega. Contar um equipamento por indicador, mesmo com diversos serviços. Uma reentrada reinicia o tempo de permanência. A consulta preserva a localização permanente e as autorizações de cada operação.

**Retenção de clientes · CLI-04 · 27/12/2026.** Para a [consulta de relacionamento](../ux/Mapa_Telas_Navegacao_MVP.md#retenção-de-clientes), contar cada cadastro da empresa uma vez por indicador, incluindo inativos. A equipe pode identificar um cliente recorrente em atendimento que já tenha sido atendido. Só as faixas de tempo sem serviço são mutuamente exclusivas.

| Indicador | Critério da consulta |
|---|---|
| Aguardando proposta | Pelo menos uma solicitação encaminhada ao comercial e ainda sem proposta vinculada. |
| Em atendimento | Ao menos uma OS de proposta desde o aceite ou OS direta legada liberada, ainda sem conclusão ou cancelamento. |
| Atendidos | Ao menos um item de execução em **Executado** com data de realização. |
| Nunca contrataram | Nenhuma contratação registrada pela OS de proposta ou pela liberação de OS direta legada. Cancelar depois do aceite preserva a contratação no histórico. |
| Tempo desde o último serviço | Usar a maior data de realização dos itens executados. Subtrair 6, 12 e 24 meses da data local da empresa, ajustando ao último dia quando necessário. Incluir 6 meses na primeira faixa, 12 e 24 na segunda e somente datas anteriores ao corte de 24 meses na terceira. |

O acervo importado guarda a data de emissão e não comprova a data de realização nem o aceite. Clientes sem execução datada ficam fora das faixas. A leitura independe dos prazos por equipamento e serviço de RF-12.

| ID | Regra de negócio |
|---|---|
| RN-CLI-001 | Clientes podem ser pessoas físicas ou jurídicas. Cada cliente pertence a um tenant; contatos, solicitantes e instalações pertencem ao mesmo cliente. |
| RN-CLI-002 | Um cliente pode ter diversas unidades, instalações ou embarcações. A unidade não cria um cliente independente. |
| RN-CLI-003 | Desativar cliente ou unidade impede novos usos operacionais incompatíveis com a desativação, sem eliminar histórico, documentos ou vínculos anteriores. |
| RN-CLI-004 | Informações cadastrais atualizadas podem preencher novos documentos; dados históricos já formalizados devem ser preservados em snapshots. |
| RN-ATV-001 | O cadastro de ativos representa a base permanente de equipamentos dos clientes. Todo ativo pertence a um cliente e tenant, possui tipo, código interno automático e situação operacional. A unidade é opcional, mas, se indicada, deve pertencer ao mesmo cliente. |
| RN-ATV-002 | TAG, número de série, fabricante, modelo, localização, observações e especificações técnicas são opcionais no cadastro geral. Na solicitação, selecionar um tipo ou equipamento exibe Fabricante, Modelo e todos os campos técnicos da versão do item. O preenchimento de todos eles é opcional. No Atendimento, o cadastro inicial apresenta a identificação e permite informar especificações em seção própria conforme o tipo. Em Cadastros e no Atendimento, uma única edição autorizada salva identificação e especificações opcionais pela versão vinculada. O cliente é fixo. Pelo Atendimento, o tipo também é fixo. A execução e os certificados preservam o atalho de complementação técnica. Os campos técnicos aplicáveis devem ser completados e validados na conferência e aprovação, conforme o procedimento/modelo. |
| RN-ATV-003 | O código interno identifica o ativo de forma inequívoca dentro do tenant; TAG e número de série não são chaves únicas globais. O sistema deve permitir equipamentos sem TAG ou série. Registrar a TAG no equipamento. Nos itens da solicitação, consultá-la somente com o equipamento selecionado, sem digitação própria ou cópia automática para as instruções da proposta. |
| RN-ATV-004 | Tipos de ativos e campos técnicos podem ser configurados por tenant. Campos comuns permanecem relacionais; especificações são armazenadas em JSON com chave estável e versão exata do schema, validando tipo, formato, limites e opções de valores preenchidos. A faixa numérica aceita dois valores decimais com a mesma unidade opcional. Se informada, exige os dois valores dentro dos limites configurados e início menor ou igual ao fim. O atributo obrigatório aplica-se à conferência e aprovação quando pertinente; a ausência de valores é admitida no cadastro básico e na complementação técnica. |
| RN-ATV-005 | Alterar definições de campos não pode reinterpretar silenciosamente valores históricos. Campos descontinuados devem permanecer legíveis nos registros antigos. |
| RN-ATV-006 | Usuário autorizado pode cadastrar ou selecionar um ativo diretamente durante o recebimento físico ou a execução em campo, mesmo que não esteja previsto em proposta ou OS. Deve registrar a identificação disponível e verificar possíveis duplicidades. A ausência de TAG, série ou especificações não impede esse cadastro. O técnico autorizado pode complementar as especificações do cadastro durante a execução. |
| RN-ATV-007 | Alterar dados ou localização de ativo não altera retrospectivamente os dados do atendimento e dos certificados formalizados. Ativos com histórico não são excluídos fisicamente pelo fluxo normal. |
| RN-ATV-008 | Cadastrar equipamento em atendimento salvo e autorizado. Gravar o ativo do cliente e sua identificação na ficha na mesma transação, com autoria e data. O vínculo permanece ao descartar o item ou cancelar o atendimento. Em ficha aberta, permitir remoção explícita com confirmação, autoria, data e histórico dos vínculos. Preservar o equipamento e permitir nova inclusão. Retirar os vínculos de serviços somente de rascunhos editáveis, mantendo quantidades, instruções e preços. Bloquear se houver custódia anterior na ficha, indicação aprovada, vínculo com OS, execução ou certificado associado. A identificação é independente de serviço, recebimento e execução. Permitir reutilização em outras fichas. A única exceção é o cadastro opcional no acervo de certificados já emitidos, inclusive no vínculo posterior (AC18). Preservar os equipamentos anteriores sem exigir vínculo retroativo. |

**Prevenção de duplicidade · RN-ATV-003, RN-ATV-006 e RF-04.** Dentro da empresa, pedir confirmação ao criar ou renomear um tipo de equipamento, serviço ou categoria com nome equivalente ao de outro registro, inclusive inativo. Para equipamentos, pedir confirmação por TAG ou número de série coincidente no mesmo cliente, desconsiderando espaços e pontuação. Dados semelhantes de nome, tipo, fabricante ou modelo podem sugerir registros sem exigir confirmação. Registrar na auditoria a decisão de salvar uma provável duplicidade. Registros inativos podem aparecer no aviso, sem reativação ou seleção pelo atalho.

## 4. Catálogo de serviços (RF-04)

| ID | Regra de negócio |
|---|---|
| RN-SRV-001 | Cada tenant pode manter categorias e serviços próprios, com código, nome, descrição, situação, preços sugeridos por classificação e locais de execução admitidos. |
| RN-SRV-002 | Um serviço pode ser compatível com vários tipos de ativo, e um tipo de ativo pode receber vários serviços. Incompatibilidades devem ser sinalizadas e tratadas antes da liberação técnica aplicável, sem ocultar fatos já ocorridos. |
| RN-SRV-003 | O serviço pode ser cadastrado e solicitado sem equipamento. **Todos os tipos** aceita tipos atuais e futuros. **Tipos específicos** exige pelo menos um tipo compatível. Filtrar apenas quando houver tipo ou equipamento informado. A identificação na execução é uma exigência independente, ativada por padrão. Também é obrigatória na execução realizada quando houver tipo, equipamento ou vínculo no plano. O serviço também define documento, aprovação e modelo documental padrão. Para a SEND, a configuração inicial será de emissão de certificado ao final de cada serviço aplicável. |
| RN-SRV-004 | A sugestão vale apenas para a classificação escolhida. Ausência e zero são distintos. Preservar o preço negociado, a sugestão de referência, a origem, a quantidade, os descontos e as condições. Alterações do catálogo preservam as linhas já salvas. |
| RN-SRV-005 | A classificação acreditado/não acreditado do catálogo é uma indicação inicial. A classificação efetiva deve ser confirmada para cada execução, com base na autorização e escopo aplicáveis; não pode ser inferida unicamente pelo nome do serviço. |
| RN-SRV-006 | Serviços inativos não devem ser oferecidos para novos planejamentos. Registros antigos permanecem consultáveis e não perdem sua descrição ou classificação histórica. |

## 5. Propostas comerciais e técnicas (RF-05)

**RN-SRV-004/005 e RN-PRO-003/005.** O [PRD de preços por classificação](../modulos/comercial/SEND-PRD-Precos-por-Classificacao-v1.0.md) exige classificação ao salvar um item novo ou editado no rascunho. Em Serviços do Atendimento, a edição ocorre pelo painel lateral. Permite importar pendências da solicitação e corrigi-las por linha. Para emitir, cada item deve ter classificação definida, compatível com a exigência de certificado, e unitário válido. Ao trocar a classe com negociação, confirmar o preço. Após emissão, alterar a classificação requer revisão comercial e avaliação do impacto na OS.

**Aplicação local de D1 a D3 em 23/12/2026.** O comercial decide os ajustes de negociação (D1). D2 e D3 permanecem sujeitos à [validação do produto](../modulos/comercial/SEND-PRD-Precos-por-Classificacao-v1.0.md#8-decisões-em-aberto).

| Decisão | Comportamento observado | Referência |
|---|---|---|
| D1 · Preço negociado | Ao trocar a classificação na proposta, confirmar a manutenção do valor negociado, escolher a sugestão da nova classe quando houver ou informar outro valor. Uma escolha pendente bloqueia a gravação. O sistema conserva a referência e a origem da escolha. | [Validação do rascunho](../../app/Actions/Proposals/ResolveProposalDraft.php) |
| D2 · Não aplicável | Para emitir, admitir essa classe quando o serviço dispensa documento ou tem padrão explícito de laudo nessa classe. Nos demais serviços que exigem documento, escolher **Acreditado** ou **Não acreditado**. **A confirmar** representa ausência de classificação. | [Conferência da proposta](../../app/Models/ProposalRevision.php) |
| D3 · Preço anterior | A migração associa o preço anterior somente à classe padrão reconhecida do serviço, inclusive quando o preço é zero. Sem padrão reconhecido, preserva o preço para conferência. | [Migração de preços](../../database/migrations/2026_12_23_000100_create_service_classification_prices.php) |

Na [solicitação](../../app/Actions/CustomerRequests/ManageCustomerRequests.php), a troca de serviço consulta o padrão da nova seleção. Manter o serviço preserva a classificação e a sugestão gravadas. A [conversão](../../app/Models/CustomerRequestItem.php) preserva o valor negociado ou a sugestão registrada para o mesmo serviço. Na ausência de ambos, a busca no catálogo depende da classe registrada. Uma mudança apenas de classificação na proposta aceita pode afetar o planejamento mesmo sem mudar o preço. Conferir [impacto por revisão](../../app/Services/ServiceCases/CaseImpact.php) e [integração comercial](../../tests/Feature/Proposals/CommercialIntegrationTest.php).

**Atendimento centralizado · RN-PRO-001, RN-PRO-003 e RN-PRO-005.** Depois do encaminhamento, a consulta da ficha não cria nem altera a proposta. O comando **Iniciar proposta** cria a revisão 00 como rascunho e libera o formulário comercial. A importação pode criar linhas incompletas por serviço ausente ou incompatível, modalidade indefinida ou preço ausente. Na ficha, validar o bloco alterado e exigir os dados obrigatórios do item em edição. Preservar as pendências de outras linhas importadas. A consulta da folha é possível no rascunho. Itens incompletos ou sem classificação definida impedem a prévia em PDF e a emissão. A criação do rascunho preserva a solicitação. Na emissão, a proposta recebe o registro tipado da referência já atribuída ao atendimento.

**Comportamento verificado em DEV-029A.** O registro de atendimento sem acesso comercial não expõe preços. Na ficha centralizada, o comercial ajusta o serviço e o valor na proposta. Nas empresas ainda sem conciliação, a precificação do pedido encaminhado mantém o controle de versão. A conversão usa o valor negociado quando informado, depois a sugestão do item ou do catálogo quando aplicável. Um pedido já convertido conserva o vínculo. Ver [conversão](../../app/Actions/CustomerRequests/ConvertCustomerRequest.php) e [testes de concorrência](../../tests/Feature/CustomerRequests/RequestConversionConcurrencyTest.php).

| ID | Regra de negócio |
|---|---|
| RN-PRO-001 | A proposta pertence a um cliente e tenant. Criação direta, conversão de solicitação, edição e nova revisão compartilham as mesmas regras do formulário comercial. Na ficha centralizada, cada aba edita sua parte do mesmo rascunho, sem alterar a solicitação concluída. O servidor determina a apresentação comercial ou técnico-comercial de acordo com RN-PRO-004 e ignora qualquer modelo enviado pelo usuário. |
| RN-PRO-002 | A proposta pode orçar quantidades por serviço ou tipo de ativo, sem identificar antecipadamente todos os equipamentos. Quando um ativo é selecionado, deve pertencer ao cliente. |
| RN-PRO-003 | Itens comerciais exigem descrição, quantidade positiva, preço unitário não negativo e condições aplicáveis. O total é calculado pelo sistema com valores decimais monetários; descontos não podem gerar total negativo. |
| RN-PRO-004 | Prazo, pagamento, validade, escopo, instruções técnicas e demais condições estão disponíveis nas duas apresentações. Exigir validade vigente, condições técnicas e condições gerais ao gerar a proposta. O rascunho inicial copia os dois textos da empresa. Mudanças nos padrões afetam automaticamente só as novas propostas. No rascunho, **Restaurar padrão** substitui o conteúdo do campo escolhido pelo texto atual da empresa após confirmação. Cada revisão parte dos textos da anterior. As responsabilidades da empresa e do cliente são opcionais e independentes. Sem texto útil, o PDF traz “Proposta comercial” e omite a seção. Com uma ou ambas preenchidas, traz “Proposta técnico-comercial” e identifica apenas as partes preenchidas. Espaços, tabulações e quebras de linha isolados não contam. Preservar as quebras internas. Limpar o último texto restaura o título comercial. |
| RN-PRO-005 | Somente revisões em rascunho são editáveis. Preservar dados, valores e PDF da proposta emitida. Qualquer alteração do documento, inclusive de preço, logotipo ou apresentação visual, exige nova revisão. Preencher uma vaga de serviço com equipamento compatível é um vínculo operacional. Permitir esse vínculo antes do recebimento em proposta vigente aguardando aprovação, sem nova revisão ou alteração do documento. |
| RN-PRO-006 | A aprovação comercial é registrada manualmente, com revisão aprovada, responsável pelo registro, data, forma de autorização e evidência/referência aplicável. O portal não aprova propostas no MVP. |
| RN-PRO-007 | Uma proposta recusada, vencida ou ainda não aprovada não pode ser usada como origem de liberação de OS baseada em aprovação comercial. Uma aprovação registrada dentro da validade não é invalidada retroativamente pelo simples decurso do prazo. |
| RN-PRO-008 | Se condições comerciais aprovadas mudarem, a nova revisão deve possuir seu próprio registro de aceite quando necessário. A aprovação anterior não é transferida automaticamente. |
| RN-PRO-009 | A OS originada da proposta deve identificar precisamente a revisão aprovada que lhe deu origem. A alteração posterior da proposta não reescreve a OS nem os registros de execução. |
| RN-PRO-010 | A negociação inicial termina com aprovação ou cancelamento. Antes do primeiro aceite, quem gerencia propostas pode encerrar a negociação de forma definitiva, com justificativa, autoria e instante. Preservar as revisões, decisões, PDFs e custódia. Revogar links, cancelar envios pendentes e impedir edição, novas revisões, emissão, envio, decisão e geração de OS. Permitir consulta e devolução conforme autorização. |

**Observações · 27/12/2026 · RN-PRO-001/005 e RN-ACL-001.** As observações do cabeçalho da solicitação são internas. A conversão preserva o texto na origem e inicia a observação da proposta em branco. A equipe com acesso à solicitação pode consultar a nota interna durante a edição comercial. Somente a observação própria da proposta pode ocupar o bloco Observações da prévia e do PDF. Tratar cópias idênticas em rascunhos anteriores como internas. Preservar textos comerciais distintos e revisões já emitidas. A observação de cada item da solicitação continua a compor as instruções técnicas para o cliente.

**Identificação na proposta · 23/12/2026 · RN-PRO-001/005.** “Analisado criticamente por” é um texto livre opcional. A proposta começa com o nome de quem a iniciou. O comercial pode substituí-lo ou apagá-lo. Reabrir, emitir ou enviar preserva o valor salvo. A emissão registra esse texto na revisão. A identificação não representa aprovação, não exige evidência e não altera a autoria das ações nem a OS.

**Decisão aprovada em 19/12/2026 — RF-05, RN-PRO-001/004/005/009 e RN-OS-006/007.** O cálculo automático substitui a escolha manual dos dois modelos. Divergência entre o tipo salvo e os textos de um rascunho anterior, inclusive cópia de revisão emitida, exige conferência e gravação antes da prévia ou emissão. Preservar os textos até a decisão do comercial e manter os documentos emitidos intactos.

A OS exibe em leitura somente as responsabilidades impressas na proposta aprovada e aplicada à revisão consultada. Um texto oculto no PDF comercial antigo continua privado. Alteração ou retirada das responsabilidades muda o planejamento e segue o fluxo de aplicação e liberação da mesma OS. Até a liberação vale a revisão anterior. Preço isolado não gera revisão operacional.

**Localização por item — decisão de 22/12/2026 (RN-PRO-002/005/009, RN-INS-006, RN-MOV-001–008 e RN-LOC-001).** Esta decisão substitui a prioridade do cadastro do equipamento aprovada em 19/12. Na solicitação e na proposta, todo item em campo usa a instalação escolhida no item, depois a unidade geral e, na ausência de ambas, fica a definir. Uma escolha explícita permanece mesmo se coincidir com a unidade geral. Limpar a escolha restaura a herança. As opções pertencem ao cliente e à empresa do atendimento. Em laboratório ou com modalidade indefinida, ocultar o seletor e descartar o vínculo externo do item. Na OS, laboratório corresponde ao laboratório próprio.

Escolher a unidade do serviço preserva o cadastro do equipamento e seu histórico de movimentações. Alterar a localização permanente exige ação e autorização próprias. Sala, convés e outras instruções podem constar na observação do item. A conversão leva a unidade em campo estruturado e preserva o antigo texto livre na solicitação de origem. Rascunhos com localização derivada do cadastro exigem conferência e gravação antes da prévia ou emissão. O aceite considera a localização da revisão emitida. Alterar apenas a unidade acordada pode exigir revisão do planejamento da mesma OS. Preservar a interpretação dos documentos anteriores e o registro do local efetivo na execução.

### 5.1 Estados da revisão de proposta

| Origem | Destino | Condição |
|---|---|---|
| Rascunho | Aguardando aprovação | Emissão autorizada e dados validados. O envio é uma operação separada. |
| Aguardando aprovação | Aprovada | Aceite registrado, revisão identificada e válida |
| Aguardando aprovação | Recusada | Recusa registrada |
| Aguardando aprovação | Vencida | Situação de exibição calculada no fuso da empresa após o último dia de validade, preservando o estado gravado. |
| Revisão formalizada | Nova revisão em rascunho | Alteração justificada, preservando a anterior |

**Situação da proposta · 27/12/2026.** A recusa ou o vencimento permite iniciar outra revisão em **Rascunho** no mesmo atendimento. A nova revisão segue o fluxo de emissão e decisão desde o início. O resumo comercial prioriza o novo rascunho. **Cancelada** prevalece sobre as revisões e está disponível a partir de Rascunho, Aguardando aprovação, Recusada ou Vencida somente se nenhuma revisão foi aprovada. Manter RN-PRO-008/009 para revisões posteriores ao aceite, com [análise futura](../planejamento/pendencias.md#decisões-prioritárias).

O [registro de resposta](../../app/Actions/Proposals/RecordProposalDecision.php) opera sobre a revisão vigente emitida. No atendimento, confirmar a alteração comercial com motivo cria o novo rascunho na mesma transação. Antes da primeira OS, o rascunho ou a pendência comercial legada bloqueia o envio e o aceite da revisão anterior e a geração da OS, inclusive em formulários já abertos (RN-PRO-005/006, RN-COM-01 e RN-OS-002). A emitida ainda pode receber recusa enquanto aguarda decisão. Para gerar a OS, emitir a nova revisão e registrar o aceite dela. Quando já existe OS, preparar uma revisão da proposta preserva o aceite e o planejamento liberado. O aceite exige que a data da resposta e a data de registro estejam dentro da validade. Um aceite válido permanece histórico após o vencimento. Exceções para aceite tardio ou resposta registrada posteriormente aguardam PV-10.

## 6. Ordem de serviço e planejamento (RF-06, RF-08)

| ID | Regra de negócio |
|---|---|
| RN-OS-001 | Uma OS possui identidade e número permanentes dentro do tenant. O planejamento é versionado em revisões vinculadas a essa identidade. |
| RN-OS-002 | Em todas as empresas, o primeiro aceite válido da proposta gera uma única OS em **Aguardando abertura** para a revisão aceita. Não permitir criação direta, vínculo manual ou dispensa por configuração ou perfil. Respeitar vínculos anteriores válidos e preservar OS, históricos e devoluções. Rascunhos antigos sem aceite não podem ser liberados. A liberação manual atribui o número da OS. |
| RN-OS-003 | Uma OS pertence a um cliente e pode conter vários serviços, quantidades, ativos, locais e responsáveis. Os vínculos de ativos e unidades devem corresponder ao cliente. |
| RN-OS-004 | Itens planejados podem indicar ativos específicos ou quantidades genéricas por serviço/tipo de ativo. Identificação individual completa não é obrigatória no planejamento. |
| RN-OS-005 | A liberação inicial exige a etapa de planejamento, dados mínimos de cliente, responsável, escopo, itens e autorização aplicável. A primeira revisão liberada é preservada. A geração ou impressão do PDF não condiciona a execução autorizada. |
| RN-OS-006 | Alterações de planejamento após a liberação exigem nova revisão aprovada por usuário autorizado, com motivo, autor, data, diferenças e referências de autorização quando aplicáveis. O número da OS permanece o mesmo. |
| RN-OS-007 | Uma revisão ainda em elaboração não substitui a última revisão liberada. A execução deve identificar qual revisão estava sendo utilizada como referência. |
| RN-OS-008 | Revisar a OS não modifica fatos, medições, datas ou vínculos históricos de execuções anteriores. A nova revisão pode reconciliar o planejamento com os fatos sem apagar a divergência original. |
| RN-OS-009 | Uma OS pode conter várias visitas/execuções, inclusive em dias e locais diferentes, tanto em campo quanto em laboratório. |
| RN-OS-010 | Nenhuma revisão liberada ou OS com histórico pode ser apagada pelo fluxo comum. Cancelar exige permissão, motivo e auditoria, sem apagar execuções ou cancelar certificados publicados automaticamente. |
| RN-OS-011 | OS concluída ou cancelada não admite novas execuções no fluxo normal. Caso seja necessário retomar um atendimento concluído, aplicar procedimento autorizado e auditado de reabertura ou novo atendimento, a validar com a SEND. |

**Abertura pelo laboratório · RN-OS-002 e RN-OS-005 · 23/12/2026.** Consultar a OS ou movimentar equipamentos não altera a fila. Quem confirma **Abrir OS** com `work_orders.manage` assume a coordenação inicial. Registrar a data e a autoria uma única vez, sem numerar ou autorizar a execução. Não retornar à fila. A atribuição existente continua sujeita às permissões próprias. O fluxo de transferência fica fora desta entrega.

**Coordenador da OS · RN-OS-005/006 e RN-ACL-001/002 · 24/12/2026.** Podem coordenar a OS o proprietário ativo e as pessoas com vínculo e conta ativos que tenham **Preparar ordens de serviço** (`work_orders.manage`) em pelo menos um perfil ativo da empresa. Para indicar outra pessoa, quem edita precisa também de **Definir responsáveis pela OS e pela execução** (`work_orders.assign`). Na atuação restrita do proprietário valem as permissões do perfil selecionado para a ação.

Revalidar a indicação ao salvar e ao liberar a OS ou uma revisão. Se a pessoa perder a habilitação, exigir um coordenador elegível antes de liberar. Preservar a autoria da abertura e os documentos já liberados. O responsável interno do Atendimento e o responsável por cada execução seguem critérios próprios.

Um novo aceite antes da abertura atualiza o plano da mesma OS. Durante o planejamento, preservar dados internos e sinalizar conflitos para aplicação explícita. Após a liberação, mudanças operacionais exigem nova revisão antes de valer para execução. Mudanças exclusivas de preço preservam o plano. Manter todas as revisões, os PDFs emitidos, os aceites e as referências das execuções para comparação.

### 6.1 Dimensões independentes de andamento

| Dimensão | Estados iniciais propostos | Regra de cálculo/alteração |
|---|---|---|
| Operacional | Aguardando abertura, em planejamento, liberada, em execução, concluída, cancelada | A revisão liberada permite iniciar o trabalho. O encerramento exige confirmação autorizada. |
| Comercial | Regular, com divergências pendentes, conciliada | Derivada das divergências de escopo comercial e respectivas resoluções; não substitui status operacional. |
| Técnica | Pendente, em análise, parcialmente aprovada, aprovada, não aplicável | Derivada dos itens/documentos sujeitos a controle técnico. Pendências impedem somente liberações afetadas. |
| Documental | Pendente, parcialmente publicada, completa, não aplicável | Derivada dos documentos exigidos e publicados em revisão vigente; indicar separadamente cancelamentos e revisões em andamento. |

**RN-OS-012.** A OS pode permanecer em execução com certificados publicados. O status comercial, técnico e documental não deve ser representado por um único campo de status operacional.

**RN-OS-013.** A conclusão da OS exige que os itens previstos tenham destinação final (executados, substituídos, dispensados ou não realizados com justificativa e tratamento), que divergências necessárias ao encerramento estejam resolvidas e que documentos obrigatórios tenham sido publicados ou recebam disposição final formalmente autorizada. Não exigir recebimento/devolução para trabalho exclusivamente em campo. Apresentar os impedimentos existentes. Quando houver equipamentos sob custódia, registrar a devolução de cada um antes do encerramento. Cancelar a OS preserva a possibilidade de devolver equipamentos pendentes.

## 7. Execução dos serviços (RF-07)

| ID | Regra de negócio |
|---|---|
| RN-EXE-001 | Cada execução representa atendimento real vinculado a uma OS e possui local, modalidade (campo/laboratório), técnico responsável, datas e itens realizados ou registrados como não realizados. |
| RN-EXE-002 | Um item de execução referencia um serviço, um ativo individual quando exigido e, quando identificável, o item planejado de origem. Deve ser possível registrar vários ativos contra uma única previsão de quantidade. |
| RN-EXE-003 | O técnico pode iniciar e registrar a execução real mesmo quando as quantidades, ativos ou serviços diferirem do planejamento. O registro não é autorização automática para executar atividade fora de escopo, competência ou segurança. |
| RN-EXE-004 | Adições, substituições, omissões e serviços diferentes devem registrar motivo, data, autor e vínculos de origem quando conhecidos. O sistema deve abrir/sinalizar divergência correspondente. |
| RN-EXE-005 | Cada equipamento admite uma única modalidade planejada por atendimento. Impedir novas entradas para equipamentos com modalidade Externo e novos vínculos externos enquanto houver custódia aberta. Preservar movimentos anteriores e devoluções pendentes. Em laboratório, registrar recebimento, conferência da identificação/integridade e devolução/liberação quando aplicáveis, por ativo ou grupo rastreável. Antes do aceite, registrar cada ativo entregue na solicitação salva, inclusive após a conversão. Em proposta direta, iniciar explicitamente uma solicitação vinculada. Cancelamento, recusa e vencimento mantêm o histórico e a devolução disponível. A OS aceita reúne os eventos sem duplicá-los. Impedir nova entrada até a devolução, mesmo em outro atendimento. Custódia independe do escopo comercial e não autoriza execução. Permitir selecionar ou cadastrar o equipamento no recebimento. |
| RN-EXE-006 | Dados técnicos, observações, fotos e planilhas externas podem ser anexados à execução. O técnico autorizado pode complementar especificações permanentes dos equipamentos durante a execução. Resultados metrológicos pertencem à ocorrência de execução, com histórico técnico preservado. Os cálculos continuam externos; o sistema não valida matematicamente resultados no MVP. |
| RN-EXE-007 | Datas reais da execução devem ser distintas das datas de registro. Permitir lançamento posterior ao atendimento, preservando autor e horário do registro, sem simular que foi registrado em tempo real. |
| RN-EXE-008 | Registrar autorização em campo quando aplicável, com responsável, data, forma, alcance e evidência/referência. Uma autorização obtida posteriormente não pode ser retrodatada nem apresentada como prévia. |
| RN-EXE-009 | Um registro técnico já utilizado em documento aprovado/publicado não pode ser sobrescrito silenciosamente. Correções exigem trilha auditável e avaliação de impacto nos documentos associados; se afetarem documento publicado, seguir o fluxo de revisão. |
| RN-EXE-010 | A aprovação técnica é individualizada por item/documento, de acordo com o procedimento. Concluir uma visita ou a OS não implica que todos os resultados foram aprovados. |
| RN-EXE-011 | Repetir ou refazer serviço deve preservar as ocorrências anteriores. O técnico não pode substituir resultados antigos para simular que somente a última ocorrência aconteceu. |

### 7.1 Estados operacionais dos itens

| Origem | Destino | Condição |
|---|---|---|
| Pendente | Em execução | Início real do trabalho |
| Pendente | Não realizado | Motivo registrado, por exemplo ativo não localizado |
| Em execução | Executado | Registro de conclusão e informações técnicas aplicáveis |
| Em execução | Não realizado/interrompido | Motivo e trabalho parcial, se houver, preservados |

A conferência e a aprovação são controles independentes do estado de execução. Uma falha em conferência devolve os dados para correção ou nova execução, sem apagar a ocorrência original. A transição de rascunho documental não altera o estado operacional por si só.

## 8. Divergências e conciliação (RF-08)

| ID | Regra de negócio |
|---|---|
| RN-DIV-001 | Comparar itens executados/identificados com o planejamento liberado, considerando serviços, tipos, ativos específicos e quantidades acumuladas nas visitas. Não classificar um ativo individual como adicional apenas porque a proposta era genérica. |
| RN-DIV-002 | Sinalizar inclusão além do previsto, substituição de ativo específico, serviço diferente, redução, ausência e não execução. Quantidade inferior durante atendimento ainda aberto é pendência de execução, não necessariamente divergência final. |
| RN-DIV-003 | Quando não for possível determinar automaticamente a correspondência, permitir vinculação/conciliação manual por usuário autorizado, preservando origem, decisão e justificativa. |
| RN-DIV-004 | Divergência deve conter tipo, referência ao planejamento e à execução quando disponíveis, motivo, data, responsável e resolução. O mesmo fato não deve gerar alertas duplicados a cada reprocessamento. |
| RN-DIV-005 | Divergência não bloqueia o registro da execução ou a elaboração do certificado em rascunho. Quando houver obrigação de autorização prévia, o sistema deve sinalizá-la; isso não dispensa a responsabilidade de cumprir o procedimento. |
| RN-DIV-006 | Divergências podem ser comerciais, técnicas ou ambas. Devem ser avaliadas quanto ao impacto e à necessidade de autorização, revisão de OS, ajuste comercial ou outra resolução. |
| RN-DIV-007 | Uma pendência impeditiva deve ser vinculada aos itens/documentos afetados ou à OS inteira, quando realmente abrangente. Não bloquear documentos independentes por mera existência de outra divergência. |
| RN-DIV-008 | A classificação como não impeditiva ou a resolução de uma pendência exige responsável com autorização, justificativa e evidências aplicáveis; o técnico não pode simplesmente desmarcar uma restrição sem permissão. |
| RN-DIV-009 | A conciliação pode aceitar a diferença sem revisão de OS quando o procedimento permitir, revisar a OS ou determinar outra disposição formal (inclusive não publicar o documento afetado). Deve preservar a revisão original e o registro do ocorrido. |
| RN-DIV-010 | Uma divergência resolvida permanece no histórico. Nova informação relevante pode exigir reavaliação, sem apagar a decisão anterior. |

### 8.1 Exemplo de conciliação

OS revisão 00 prevê ativos A e B. Na visita, A é atendido, B não é localizado, C substitui B e D é adicional. O sistema permite registrar todos os fatos e sinaliza as diferenças. Se A não possuir pendência impeditiva, seu certificado pode ser publicado. C e D seguem as autorizações aplicáveis; o comercial/coordenador pode conciliar as diferenças em revisão 01. A revisão 00 continua intacta, e a execução não é reescrita.

### 8.2 Estados da divergência

`Pendente → Em análise → Resolvida`. A resolução deve indicar a disposição adotada e registrar o responsável. Reabertura é possível com motivo auditado; o histórico permanece. O marcador de impedimento é independente desse status e depende de avaliação autorizada.

## 9. Certificados, laudos e modelos (RF-09, RF-10)

| ID | Regra de negócio |
|---|---|
| RN-CER-001 | Um documento pertence a um tenant e cliente e está vinculado à execução que o originou. Quando se tratar de calibração individual, deve identificar inequivocamente o ativo atendido. Serviços sem ativo continuam possíveis conforme o catálogo. |
| RN-CER-002 | Os modelos nativos iniciais são manômetro acreditado e manômetro não acreditado, em Blade, com dados técnicos inseridos manualmente. Não haverá editor visual nem motor de cálculos no MVP. |
| RN-CER-003 | Demais tipos de documentos podem ser importados em PDF, com metadados, classificação, identificação, vínculo operacional e controle de aprovação equivalentes aos documentos nativos. |
| RN-CER-004 | O modelo nativo deve preencher dados cadastrais automaticamente, permitindo completar dados específicos da execução: procedimento, condições ambientais, medições/resultados, padrões de referência, rastreabilidade e observações. Campos obrigatórios variam conforme modelo aprovado. |
| RN-CER-005 | Padrões utilizados serão informados manualmente de modo estruturado. Identificação, certificado de referência, validade quando aplicável e demais dados exigidos pelo modelo devem integrar o snapshot. Não haverá cadastro central, nem validação automática de validade dos padrões. |
| RN-CER-006 | A classificação efetiva acreditado/não acreditado é confirmada na execução e na aprovação. O modelo e identificação documental devem corresponder a essa classificação. Não utilizar marca ou declaração de acreditação sem validação aplicável. |
| RN-CER-007 | O documento em rascunho pode ser preparado mesmo com divergências pendentes; deve informar claramente que não foi publicado. Rascunhos não aparecem no portal nem são apresentados publicamente como documentos válidos. |
| RN-CER-008 | Na conferência e aprovação, verificar a completude das informações técnicas aplicáveis, inclusive as especificações necessárias à revisão do documento. Antes de publicar, verificar campos obrigatórios, correspondência entre cliente/ativo/serviço e documento, aprovação técnica aplicável, autorização do aprovador e inexistência de pendências impeditivas. Nos PDFs importados, o responsável deve conferir o conteúdo do arquivo e sua correspondência com os metadados registrados. |
| RN-CER-009 | A aprovação deve se vincular ao conteúdo e revisão exatos, com identidade do aprovador e data/hora. Qualquer alteração material no conteúdo aprovado antes da publicação exige nova aprovação. |
| RN-CER-010 | A publicação deve preservar a revisão, os dados da emissão, identificação/versão do modelo, PDF final, hash SHA-256, autorizações e datas. A disponibilização somente ocorre após o arquivo final ser persistido e validado pelo fluxo aplicável. |
| RN-CER-011 | Publicação individual é permitida independentemente do encerramento da OS. Pendência em outro item não bloqueia o documento apto, salvo impacto comum formalmente identificado. |
| RN-CER-012 | O documento emitido não deve ser regenerado dinamicamente a partir do cadastro atual. O PDF preservado da revisão é a fonte do download. |
| RN-CER-013 | Para PDFs importados, preservar a integridade de assinaturas existentes. Inserção de QR no conteúdo deve ocorrer antes da assinatura final, conforme fluxo aprovado pelo laboratório. Arquivo já assinado não será modificado automaticamente. A resolução desse caso é pendência de implantação. |
| RN-CER-014 | Modelos técnicos possuem versão identificável. Alterações de layout ou campos obrigatórios afetam novas emissões, não documentos já publicados. |
| RN-CER-015 | A emissão repetida ou revisão de um documento deve ser distinguida de um novo serviço. O número original permanece nas revisões; um novo atendimento não deve substituir automaticamente o certificado anterior. |

### 9.1 Estados da revisão documental

| Origem | Destino | Condição |
|---|---|---|
| Rascunho | Aguardando aprovação | Dados mínimos preenchidos; encaminhamento à conferência/aprovação |
| Aguardando aprovação | Devolvido | Conferente/aprovador registra correções necessárias |
| Devolvido | Rascunho | Responsável inicia correções |
| Aguardando aprovação | Aprovado (aguardando publicação) | Aprovação registrada para conteúdo exato e permissões verificadas |
| Aprovado | Rascunho | Alteração material anterior à publicação invalida a aprovação registrada para aquela versão |
| Aprovado | Publicado | PDF final, QR, hash e demais requisitos verificados; pendências impeditivas resolvidas |
| Publicado | Substituído | Nova revisão do mesmo documento publicada |
| Publicado | Cancelado | Cancelamento autorizado, motivado e auditado |

**RN-CER-016.** A etapa de conferência deve ser registrada quando exigida, mas não precisa criar mais um status geral. Se o procedimento admitir publicação imediata após aprovação, ambas as ações podem ocorrer na mesma operação lógica, sem perder seus registros distintos.

## 10. Revisões, QR Code e validação pública (RF-11)

| ID | Regra de negócio |
|---|---|
| RN-REV-001 | Revisões publicadas são imutáveis quanto a conteúdo e PDF; apenas eventos de situação (substituição/cancelamento) são acrescidos ao histórico. |
| RN-REV-002 | Para corrigir documento publicado, criar nova revisão do mesmo número com motivo, autoria e processo completo de aprovação. A revisão antiga continua vigente até a publicação da nova, salvo cancelamento independente devidamente justificado. |
| RN-REV-003 | Publicar uma nova revisão deve atualizar de forma consistente a situação da anterior. Não pode haver duas revisões vigentes publicadas para o mesmo documento. |
| RN-REV-004 | Cancelar uma revisão exige permissão, justificativa e registro de data/hora. O PDF, hash e evidências permanecem preservados; o QR Code passa a indicar a situação correta. Cancelamento não reativa automaticamente revisão anterior. |
| RN-REV-005 | Não excluir nem reutilizar identificadores públicos ou números de documentos publicados/substituídos/cancelados. |
| RN-QR-001 | Cada revisão publicada possui token público opaco, não sequencial e único globalmente. O QR Code aponta para URL estável da revisão exata, não para um arquivo privado nem para a revisão mais recente de modo indiscriminado. |
| RN-QR-002 | A página pública apresenta existência e situação registradas da revisão (vigente, substituída ou cancelada), com metadados mínimos autorizados. Token desconhecido não deve expor dados internos. |
| RN-QR-003 | O PDF integral nunca será disponibilizado pela rota pública no MVP. Dados do cliente, ativos, condições e resultados confidenciais não devem ser expostos sem política aprovada. |
| RN-QR-004 | A autenticidade registrada e a data de próxima calibração/inspeção são conceitos distintos. Decurso de prazo não torna o certificado falso ou cancelado. |
| RN-QR-005 | O hash identifica os bytes do PDF oficial armazenado. QR Code, hash e consulta pública não comprovam por si sós que uma cópia em papel ou arquivo apresentado por terceiros não foi adulterado, nem substituem assinatura digital. |
| RN-QR-006 | Uma revisão não publicada não deve aparecer como autêntica/vigente na consulta pública, mesmo que o token tenha sido reservado para gerar o PDF antes da publicação. |

## 11. Próximas intervenções (RF-12)

| ID | Regra de negócio |
|---|---|
| RN-VEN-001 | Registrar data real do serviço, emissão do documento e próxima intervenção como informações distintas. A próxima intervenção pode estar ausente quando não definida. |
| RN-VEN-002 | O prazo pertence à relação ativo + serviço, não somente ao ativo. Uma inspeção interna e uma externa podem ter datas independentes. |
| RN-VEN-003 | Registrar a origem do prazo (cliente, procedimento aplicável ou definição técnica documentada), periodicidade quando informada e observações. Não presumir que todo ativo vence em 12 meses. |
| RN-VEN-004 | O serviço pode ter período e origem padrão. Ao registrar a execução, preservar esses valores. Ao marcar o serviço como realizado em equipamento identificado, sugerir a data com base na realização efetiva. Permitir ajuste manual, com justificativa para divergência. Com documento obrigatório, confirmar na publicação. Sem documento, confirmar o prazo na conclusão pelo técnico autorizado. |
| RN-VEN-005 | Preservar o prazo de cada execução/documento no histórico. Uma revisão que altera a data não apaga a data originalmente registrada. |
| RN-VEN-006 | Para consulta de prazo atual, considerar a ocorrência concluída e tecnicamente apta mais recente por ativo + serviço, ordenada pela data real da intervenção, não pelo momento do upload. Uma revisão do mesmo serviço não conta como nova intervenção. Em caso de empate ou ambiguidade, exigir resolução explícita. |
| RN-VEN-007 | Documento cancelado ou ocorrência invalidada não deve ser apresentado como evidência vigente de uma nova calibração; não reativar automaticamente prazo antigo como se fosse confirmado. Exibir prazo sem confirmação quando não houver referência atual confiável. |
| RN-VEN-008 | Classificar o prazo com base na data de referência da empresa: anterior à data atual = vencido; igual = vence hoje; posterior = a vencer; ausente = não definido. Filtros de prazo são previstos; indicadores visuais avançados, notificações e campanhas ficam para fase 2. |

**Acervo · 26/12/2026 · RN-VEN-001 a 008, RN-QR-004 e RN-POR-005.** Registrar a data opcional da próxima calibração preserva o que consta na revisão importada. O upload não comprova nova intervenção nem altera a referência operacional por equipamento e serviço. A data não interfere na autenticidade e fica fora da projeção pública e dos campos do portal.

**Decisão de 23/12/2026 · RN-VEN-001 a RN-VEN-008.** A periodicidade é opcional em dias, meses ou anos, com origem no cliente, no procedimento aplicável ou em definição técnica documentada. Para meses e anos, se o dia não existir no mês de destino, usar o último dia. Assim, um serviço de 31/08/2026 com período de seis meses sugere 28/02/2027. Sem padrão, o técnico pode informar o prazo ou deixá-lo em branco.

A conclusão corresponde ao item **Executado** com data de execução. A visita e o encerramento da OS são independentes. A confirmação sem documento pertence ao vínculo que salvou a versão técnica vigente. Ela não concede autorização para aprovar documentos. Alterar ou retirar uma data já registrada preserva a versão anterior e exige o motivo da nova versão. Não aplicar alterações do cadastro a execuções já registradas. No portal, preservar a exigência de histórico documental publicado.

## 12. Portal do cliente (RF-13)

**Acervo · RN-CLI-002/003, RN-INS-005/007 e RN-POR-001/007.** A unidade é opcional e identifica o certificado do cliente sem alterar a localização do equipamento ou o escopo de consulta. O contato cadastrado na importação entra na seleção com escopo restrito. A concessão individual e os pedidos de envio dependem do sucesso da importação. A ativação por convite da entrega inicial revalida a autoridade do emissor.

| ID | Regra de negócio |
|---|---|
| RN-POR-001 | Exigir prestadora habilitada, cliente, conta, contato e vínculo ativos no contexto selecionado. O escopo inicial é restrito às concessões pessoais. Acesso total explícito inclui os certificados disponíveis anteriores e futuros. |
| RN-POR-002 | Somente certificados vigentes publicados, com PDF final íntegro e disponibilidade explícita. Retenção bloqueia todos os contatos. A política acompanha o certificado lógico em revisões. |
| RN-POR-003 | Pesquisar por número, TAG ou série. Filtrar por emissão, serviço e OS. Contadores, seleção e resultados respeitam a mesma autorização. |
| RN-POR-004 | O PDF da revisão vigente pode ser baixado individualmente ou em lote ZIP. O lote deve verificar autorização e situação de cada arquivo, tanto na preparação quanto na entrega, sem incluir documentos de outro cliente. |
| RN-POR-005 | O portal não expõe histórico, revisões substituídas ou canceladas, equipamentos, prazos, intervenções ou laudos. Preservar o acervo interno e a consulta pública mínima. |
| RN-POR-006 | Rascunhos, planilhas de cálculo, anexos de evidências, divergências comerciais, dados internos e documentos ainda não publicados não são disponibilizados ao cliente. |
| RN-POR-007 | Entrada em Meus certificados, com Minha conta, recuperação de senha, seleção de cliente e saída. Publicar ou liberar não envia e-mail por si só. Por solicitação explícita, o e-mail convida ou avisa conforme a ativação. WhatsApp pode avisar o contato autorizado antes da ativação, com consentimento confirmado pela equipe. O acesso ao documento continua condicionado à autenticação e às permissões. |

## 13. Numeração documental (RF-14)

**Escopo de RN-NUM-001 a RN-NUM-006.** Na empresa ativada, o [registro do atendimento](../../app/Services/ServiceCases/CaseRegistry.php) reserva a referência no primeiro salvamento válido. A coincidência intencional do número apresentado no atendimento, na proposta emitida e na OS liberada representa o mesmo pedido. A unicidade vale no escopo de cada registro tipado. Certificados e laudos conservam séries próprias. O fluxo anterior mantém a configuração por tipo e série até a conciliação.

| ID | Regra de negócio |
|---|---|
| RN-NUM-001 | Cada tenant configura sequências próprias por tipo e série de documento, inclusive séries distintas para certificados acreditados e não acreditados quando necessário. |
| RN-NUM-002 | Permitir prefixo, contador inicial, formatação, ano e reinício anual opcional. A configuração não altera números já atribuídos. |
| RN-NUM-003 | A atribuição formal de número deve ser atômica e protegida por restrição de unicidade no banco. Duas emissões simultâneas não podem receber a mesma identificação dentro do escopo da sequência. |
| RN-NUM-004 | Revisões mantêm o número principal e recebem número de revisão próprio. Não reutilizar números atribuídos a documentos cancelados ou abandonados, inclusive se houver falha posterior na publicação. Não prometer sequência sem lacunas. |
| RN-NUM-005 | A configuração inicial deve respeitar a numeração em uso pela SEND. Importações devem permitir registrar a identificação externa existente com controle de duplicidade, sem renumerar um documento já emitido. |
| RN-NUM-006 | Proposta e OS devem receber identificação ao serem formalizadas/liberadas; certificado precisa de número e token antes da geração do PDF final com QR. A reserva pode ocorrer antes da publicação sem tornar o documento publicamente vigente. Momento exato de reserva a validar com a empresa. |
| RN-NUM-007 | Mudanças de sequência, série ou contador exigem permissão, auditoria e verificação de conflitos. Reinício anual somente quando a identificação e seu escopo permitem distinguir períodos sem ambiguidade. |
| RN-NUM-008 | Reclassificação que implique mudar de série após publicação não pode alterar silenciosamente o número original. Deve seguir decisão formal de revisão ou cancelamento e emissão substituta vinculada, conforme procedimento a validar. |

## 14. Auditoria, integridade e operação (RF-15, RF-16)

| ID | Regra de negócio |
|---|---|
| RN-AUD-001 | Registrar tenant, usuário, ação, entidade, data/hora e alterações relevantes em operações críticas: acesso excepcional, mudanças de permissão, autorizações, liberação/revisão de OS, conciliações, aprovações, publicações, cancelamentos e mudanças de sequência. |
| RN-AUD-002 | A trilha de auditoria não pode ser editada ou excluída por usuários operacionais. Acesso ao histórico exige permissão; senhas, tokens secretos e conteúdo desnecessariamente sensível não devem integrar os logs. |
| RN-AUD-003 | Registros formalizados devem preservar as referências ou snapshots necessários para demonstrar o contexto histórico. Exclusão lógica ou desativação de cadastros não pode eliminar documentos associados. |
| RN-AUD-004 | Arquivos internos e PDFs ficam em armazenamento privado, com acesso autorizado, validação de tipo/tamanho e tratamento seguro de uploads. Arquivo enviado não pode ser executado pelo sistema como código ou macro. |
| RN-AUD-005 | Operações de aprovação/publicação, mudança de revisão vigente e atribuição de números devem ter mecanismos contra duplicidade, falhas parciais e reenvio acidental. Falha de geração ou gravação do arquivo não pode produzir status publicado sem PDF final. |
| RN-AUD-006 | A implantação exige backup, teste de restauração, HTTPS e controle de acesso; restauração deve preservar relações entre registros, revisões, tokens públicos e arquivos. |
| RN-AUD-007 | A interface será web responsiva; não haverá sincronização offline. Em caso de ausência de internet, o técnico usa planilhas/procedimentos externos e lança os registros posteriormente, distinguindo data real e data de lançamento. |
| RN-AUD-008 | Testes de isolamento devem verificar acesso direto a IDs, endpoints, arquivos, ZIPs, ações em lote e jobs. A validação pública de certificados restringe-se aos metadados autorizados. A exceção para compartilhar o PDF de proposta segue RN-COM-01. |

### DEV-INT-01 · Integrações manuais por empresa (20/12/2026)

Aplicam-se RN-TEN-002/003/006/007, RN-ACL-001/004/006, RN-AUD-001/002 e RN-INT-01 a 07 do PRD de integrações v1.0.

- Conta, vínculo e empresa devem estar ativos e ter autorização empresarial de gestão. O operador confirma cada teste. A cada teste SMTP, o operador informa um único e-mail válido. O endereço vale apenas para essa tentativa e fica fora da configuração e da auditoria. O webhook recebe apenas a amostra fictícia definida no servidor.
- Cada mudança efetiva invalida a verificação do canal, inclusive alterações de remetente, segredo e habilitação. Mudar a conexão SMTP exige nova senha. Desativar preserva o cadastro. Uma tentativa com falha retira a verificação anterior. Recusas de acesso, duplicidade e limite preservam o resultado.
- O servidor aceita no máximo três tentativas em 60 segundos por empresa e canal, uma por vez. Alterações concorrentes impedem o aproveitamento de resultados antigos. O acesso à auditoria continua exigindo `audit.view`. Nenhuma transição comercial, operacional ou documental aciona os canais automaticamente.

### DEV-INT-02 · Compartilhamento manual de propostas

| Regra | Aplicação |
|---|---|
| RN-COM-01 | Só copiar ou confirmar um envio cria acesso ao PDF oficial íntegro da revisão vigente que aguarda decisão. Antes da primeira OS, revalidar a ausência de nova revisão em rascunho ou de pendência comercial legada na cópia, confirmação e entrega pela fila. O link deixa de funcionar na virada do dia após a validade no fuso da empresa, na emissão de revisão posterior ou na revogação. O rascunho seguinte e a decisão preservam a consulta dentro do prazo. A revogação atinge todos os destinatários e cancela pendências. RN-QR-003 permanece integralmente aplicável aos certificados. |
| RN-COM-02 | Exigir consulta comercial e `proposals.share` para compartilhar. Exigir consulta e `proposals.delivery_history` para histórico. Reenvio exige ambas. `company.manage` controla a personalização, desligada por padrão. `message_templates.manage` controla o modelo de cada evento. Propostas e avisos do portal têm textos próprios, cada um compartilhado entre e-mail e WhatsApp. O assunto é exclusivo do e-mail. |
| RN-COM-03 | Uma confirmação gera um lote idempotente com entregas privadas por canal e destino. CC só com um principal. Revalidar no processamento e conservar o texto confirmado. Falha ou incerteza não autoriza repetição. Somente a equipe confirma novo envio individual. |

A consulta por link não concede autorização comercial ou técnica, nem acesso ao portal. Aplicam-se RN-PRO-005/006, RN-TEN-003 e RN-AUD-008.

## 15. Decisões complementares propostas e validações pendentes

As regras abaixo não ampliam o escopo aprovado; detalham comportamentos ainda não deliberados. Devem ser ratificadas antes de implementação definitiva ou uso oficial, conforme o caso.

| ID | Tema | Proposta deste BRD / confirmação necessária |
|---|---|---|
| PV-01 | Autorização em campo | SEND define quais mudanças exigem autorização prévia, quem pode concedê-la, evidências aceitas e quais pendências bloqueiam a publicação. Não confundir flexibilidade de registro com dispensa de autorização. |
| PV-02 | Encerramento e retomada de OS | Validar os critérios da RN-OS-013 e se a retomada de OS encerrada ocorrerá por reabertura auditada ou nova OS. |
| PV-03 | Aprovação técnica | Critério configurável e acúmulo de funções aprovados no produto. Validar com o laboratório os perfis efetivos, competência, segregação aplicável e evidências de assinatura. Registrar também como conciliar a RN-ACL-002 com a [exigência de autorização técnica vigente](../planejamento/pendencias.md#decisões-prioritárias) antes da emissão oficial. |
| PV-04 | Modelos nativos | Os modelos de referência foram disponibilizados no Google Drive da SEND, inclusive nas planilhas de calibração com diferentes versões de certificados. Utilizá-los como base de implementação dos modelos nativos acreditado e não acreditado. Permanecem pendentes exclusivamente as validações e homologações de layouts, campos obrigatórios, textos, unidades, arredondamento de apresentação e marcas de acreditação para uso oficial. |
| PV-05 | PDF externo e QR | Definir tratamento de documentos já assinados, importações históricas e documentos que chegam sem QR. Não modificar assinatura existente; nenhum procedimento de reemissão é presumido. |
| PV-06 | Dados públicos | Aprovar lista mínima de metadados da página pública e tratamento de tenant desativado. Até validação, não expor cliente/TAG ou resultados sensíveis por padrão. |
| PV-07 | Histórico no portal | Fora deste MVP. Qualquer ampliação futura exige nova decisão. |
| PV-08 | Prazos | Validar como indicar prazo atual quando nova ocorrência não define prazo, certificado é cancelado ou coexistem registros ambíguos. Proposta: não presumir prazo vigente; sinalizar ausência/pendência. |
| PV-09 | Numeração | Confirmar séries atuais, contadores iniciais, reinício anual, momento de reserva e reclassificação entre acreditado/não acreditado. |
| PV-10 | Propostas | Confirmar política de aprovação tardia, emissão de mais de uma OS contra uma proposta e controle de saldo contratado quando aplicável. Não automatizar consumo comercial complexo sem definição. |
| PV-11 | Retenção e migração | Definir volume, formato e tratamento de certificados históricos, além da política de retenção documental e acesso. Migração em massa não está presumida no MVP. |
| PV-12 | Validação e operação | Responsável técnico da SEND valida o sistema e os procedimentos aplicáveis antes de uso oficial. Acordar também identidade, domínio e direitos de comercialização do SaaS. |

## 16. Cenários mínimos de teste e rastreabilidade

Os testes abaixo complementam os critérios de aceite CA-01 a CA-13 do PRD. Devem ser automatizados no Laravel quando possível; a validação de conteúdo e procedimentos técnicos exige homologação humana.

| ID | Cenário | Resultado esperado | Referência |
|---|---|---|---|
| CT-01 | Usuário de tenant A tenta acessar OS, ativo, PDF ou exportação do tenant B por ID direto. | Acesso negado; nenhum dado de B é retornado. | CA-01; RN-TEN-002/003; RN-AUD-008 |
| CT-02 | Cliente A tenta baixar documento de cliente B, inclusive em ZIP misto. | Nenhum PDF de B é incluído ou entregue. | CA-02/09; RN-POR-001/004 |
| CT-03 | Comercial cria proposta para 20 manômetros sem TAG e sem cadastro individual. | Proposta válida com quantidade genérica; identificação fica para o recebimento ou a execução. | CA-03; RN-PRO-002 |
| CT-04 | Proprietário e operador tentam criar uma OS direta ou vincular um rascunho, inclusive em empresa com a antiga opção desativada. | Operações bloqueadas. Somente o primeiro aceite válido coloca a OS na fila de abertura. A liberação exige conferência e permissão próprias. | CA-03, RN-OS-002 |
| CT-05 | Proposta formalizada sofre alteração de preço após envio. | Nova revisão; preço/PDF originais e aceite anterior preservados. | RN-PRO-005/008 |
| CT-06 | OS prevê 20 ativos genéricos e técnico identifica os primeiros cinco na visita. | Não há cinco adicionais indevidos nem falta final prematura; saldo permanece em andamento. | RN-DIV-001/002 |
| CT-07 | OS prevê A e B; técnico registra A, B ausente, C substituto, D adicional. | Execução salva, divergências rastreadas, OS original intacta. | CA-04; RN-EXE-003/004 |
| CT-08 | Técnico inicia visita em campo sem recebimento. Laboratório recebe entregas parciais na solicitação antes do aceite. | Campo sem exigência física. Zero OS e reservas de OS antes do aceite em qualquer empresa. O primeiro aceite mantém entradas e devoluções na mesma trilha. A devolução de cada ativo pendente é necessária para concluir a OS. | CA-05; RN-EXE-005; RN-OS-002 |
| CT-09 | Técnico registra atendimento de ontem após voltar a ter internet. | Data real e data do registro ficam distintas e auditáveis. | RN-EXE-007 |
| CT-10 | Responsável concilia divergências mediante revisão 01. | Revisão 00 e execução original preservadas; referência da revisão liberada consistente. | CA-04; RN-OS-006/008; RN-DIV-009 |
| CT-11 | Documento A está apto; documento B tem divergência impeditiva. | A pode ser publicado; B não pode; OS permanece em andamento. | CA-06; RN-DIV-007; RN-CER-011 |
| CT-12 | Aprovar nas duas modalidades, retirar permissão e trocar o critério antes de publicar. | Exigir permissão em ambas e autorização adicional apenas por serviço. Bloquear publicação se o aprovador perder acesso ou o critério mudar. | RN-ACL-002, RN-CER-008/009 |
| CT-13 | Documento aprovado sofre alteração material antes de publicar. | Aprovação deixa de valer para o conteúdo alterado; nova aprovação exigida. | RN-CER-009 |
| CT-14 | Gerar manômetro acreditado e não acreditado com dados manuais; importar outro PDF. | Modelos/classificações correspondentes; todos seguem fluxo de aprovação. | CA-07; RN-CER-002/003/006 |
| CT-15 | Geração ou gravação do PDF falha. | Documento não aparece como publicado; tentativa recuperável sem duplicidade. | RN-CER-010; RN-AUD-005 |
| CT-16 | Editar dados de ativo, cliente ou logotipo após publicação. | PDF, hash e snapshot anterior continuam idênticos. | CA-10; RN-TEN-005; RN-CER-012 |
| CT-17 | Criar revisão 01 enquanto revisão 00 está publicada. | Revisão 00 continua vigente até publicação de 01; após publicação, 00 fica substituída. | CA-08/10; RN-REV-002/003 |
| CT-18 | Cancelar certificado ou consultar QR antigo. | Página mostra situação correta; PDF preservado e sem download público. | CA-08; RN-REV-004; RN-QR-002/003 |
| CT-19 | Consultar token reservado de rascunho. | Não apresenta certificado vigente/autêntico. | RN-QR-006 |
| CT-20 | Ativo tem calibração vencida e inspeção ainda dentro do prazo. | Prazos separados; certificado antigo continua autêntico se não substituído/cancelado. | CA-11; RN-VEN-002; RN-QR-004 |
| CT-21 | Upload tardio de certificado mais antigo, seguido de revisão do último documento. | Não substitui indevidamente o prazo da intervenção mais recente; revisão não conta como novo serviço. | RN-VEN-005/006 |
| CT-22 | Emissões concorrentes da mesma série; depois cancelamento e nova emissão. | Números distintos, número cancelado não reutilizado. | CA-12; RN-NUM-003/004 |
| CT-23 | Gerar ZIP de documentos vigentes; um deles é cancelado antes da entrega. | Revalidar situação e autorização; não entregar arquivo cancelado como vigente. | RN-POR-004; RN-AUD-005 |
| CT-24 | Desativar usuário após aprovação de certificado. | Acesso futuro bloqueado; histórico da aprovação permanece. | RN-ACL-005; RN-AUD-003 |
| CT-25 | Tentar concluir OS com item sem destinação final ou pendência obrigatória. | Encerramento negado com motivo explícito; nenhum registro é apagado. | RN-OS-013 |
| CT-26 | Cadastrar equipamento sem especificações; complementar parcialmente os campos e editar identificação após versões novas do tipo; posteriormente conferir/aprovar documento com campo técnico aplicável ausente. | Cadastro e complementação válidos com valores informados verificados, versão e dados registrados preservados; completude exigida na conferência/aprovação. | CA-13; RN-ATV-002/004/005/006; RN-CER-008 |

## 17. Limites de implementação e revisão

Permanecem fora do MVP: motor metrológico, gestão central de padrões, modelos nativos adicionais, editor visual, dashboard avançado de vencimentos, notificações, múltiplas contas por cliente, controle por unidade, offline, assinaturas SaaS, gestão fiscal e etiquetas automatizadas.

O [modelo de dados](../engenharia/Modelagem_Banco_Dados_MVP.md) e a [arquitetura](../engenharia/Arquitetura_Laravel_MVP.md) acompanham este BRD. O [quadro de decisões](../planejamento/pendencias.md) relaciona PV-01 a PV-12 ao comportamento local e indica quais decisões permanecem abertas.

Este BRD v0.1 consolida decisões do PRD e da conversa de levantamento. Os estados, limites de aprovação, detalhes de encerramento e políticas conservadoras explicitadas na seção 15 são propostas de refinamento, não confirmação de procedimento oficial da SEND.

**Registro histórico da homologação DEV-011 (17/12/2026).** Para o fluxo vigente, prevalecem RN-OS-002 e RN-EXE-005, com custódia na solicitação antes do aceite e continuidade na OS. Na etapa original, foram aprovados os esclarecimentos de RN-ATV-001/002/004/006, RN-OS-002, RN-EXE-005/006 e RN-CER-008 sobre base permanente, cadastro básico, complementação técnica, recebimento independente de proposta e vínculo à OS em **Aguardando abertura**. As exigências técnicas e autorizações das etapas futuras permanecem sujeitas aos procedimentos aplicáveis e aos PV correspondentes.


## Instalações e locais de atendimento · revisão aprovada em 26/12/2026

A decisão de simplificação substitui o catálogo previsto em 19/12. [Evidências da revisão](../evidencias/Cadastros/localizacao.md).

| ID | Regra |
|---|---|
| RN-INS-001 | Instalações pertencem a um único cliente e tenant. |
| RN-INS-002 | Um cliente pode manter diversas instalações do mesmo tipo. |
| RN-INS-003 | Tipo de instalação é texto livre obrigatório com sugestões comuns e nomes já usados na mesma empresa. |
| RN-INS-004 | Informar nome e tipo, com endereço opcional. Embarcação mantém a classificação interna. Preservar campos legados ao editar. |
| RN-INS-005 | O usuário autorizado pode desativar e reativar a instalação. Uma instalação inativa não admite novas associações. |
| RN-INS-006 | Vínculos existentes continuam válidos e operacionais após a inativação, sem desativação em cascata. Edições não relacionadas permanecem permitidas. |
| RN-INS-007 | A instalação permanece subordinada ao cliente. |
| RN-INS-008 | O endereço principal é administrado no cliente. Endereço da instalação é opcional e o endereço principal pode ser utilizado como referência sem duplicação. |
| RN-SET-001–009 | Regras do catálogo encerradas. No equipamento, unidade ou instalação e complemento da localização são opcionais e independentes. O complemento aceita setor, ambiente ou posição em texto livre, pesquisável. Manter o conteúdo anterior. |
| RN-MOV-001 | Mudança efetiva da instalação ou do complemento permanente gera histórico com origem, destino, data e autor. |
| RN-MOV-002 | Motivo é opcional. |
| RN-MOV-003 | Movimentação individual e em massa são permitidas. |
| RN-MOV-004 | Movimentação restrita ao mesmo cliente e tenant. |
| RN-MOV-005 | Documentos e atendimentos formalizados preservam os snapshots originais. |
| RN-MOV-006 | Custódia laboratorial e local efetivo do atendimento são independentes da localização permanente. |
| RN-MOV-007 | Histórico operacional íntegro, consultável, sem edição ou exclusão pelo fluxo normal. |
| RN-MOV-008 | Edição sem alteração efetiva de localização não gera nova movimentação. |
| RN-LOC-001 | A OS distingue laboratório próprio, instalação do cliente e outro local. O item pode herdar o local padrão ou sobrescrevê-lo explicitamente, preservando a modalidade admitida pelo serviço. |
| RN-LOC-002 | Local efetivo diferente do planejado exige justificativa e divergência vinculada ao item. Permitir registro e elaboração de rascunho. Publicação do documento afetado fica sujeita à avaliação autorizada; revisão da OS é decisão da conciliação. Local planejado ausente admite complementação sem divergência exclusiva por esse motivo. PV-01 permanece pendente. |
| RN-LOC-003 | Capturar localização permanente na execução e copiar para o certificado. Correções no rascunho exigem justificativa, autorização, auditoria e novo hash. |
| RN-LOC-004 | Modelo aplicável apresenta endereço do cliente, Navio para embarcação ou Unidade para demais instalações, complemento da localização (setor e detalhe combinados nos registros antigos), e ----- para ausência. Dados ausentes permanecem nulos nos snapshots. Preservar arquivos e modelos anteriores. |

**Portal.** A [decisão de 24/12/2026](../modulos/portal/SEND-PRD-Portal-do-Cliente-Multiusuario-v1.0.md) atualiza RN-ACL-005 e RN-POR-001 a 007.

### Critérios de aceite adicionais

| ID | Cenário esperado |
|---|---|
| CT-INS-01–03 | Embarcação sem endereço, tipo personalizado isolado e inativação com histórico preservado. |
| CT-SET-01–03 | Salvar complemento com ou sem unidade, pesquisar por texto e conservar setor e detalhe antigos juntos sem duplicação. |
| CT-MOV-01–04 | Transferência entre instalações com histórico, cliente distinto recusado, movimentação em massa individualizada e custódia preservando a localização permanente. |
| CT-LOC-01–02 | Locais distintos por item, laboratório próprio sobrescrevendo a instalação padrão; diferenças justificadas e conciliáveis. |
| CT-CER-01–04 | Rótulo Navio, ausência com traços, transferência após emissão sem alteração e transferência entre execução e emissão preservando a localização histórica. |
| CT-SEC-01 | Sugestões isoladas por empresa e unidade restrita ao cliente autorizado. |
| CT-LEG-01 | Registros anteriores permanecem utilizáveis. |
| CT-POR-01 | Portal existente mantém acesso e isolamento. |
