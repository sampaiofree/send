# SEND | Portal do Cliente Multiusuário

[Módulos](../README.md) · [Estado atual](../../planejamento/estado-atual.md) · [Evidências locais](../../evidencias/Portal-multiusuario/README.md) · [Pendências](../../planejamento/pendencias.md)

**PRD funcional e técnico · v1.0 · 24/12/2026**  
**Entrega** — Portal multiusuário implementado com [SMTP verificado por empresa](../../../app/Services/Integrations/TenantMailer.php). A entrega em caixas controladas e o aceite da SEND continuam pendentes.

**Referência** — [sampaiofree/send · main · ed2bfbd](https://github.com/sampaiofree/send/tree/ed2bfbdc2b493e59a7e2086c922f76835e073495)  
**Áreas afetadas** — Clientes e contatos, publicação, entrega de certificados e portal externo

> Uma empresa cliente pode ter vários usuários. Cada um visualiza somente os certificados liberados para seu acesso. A equipe da prestadora pode publicar um certificado, decidir quando disponibilizá-lo e escolher se deseja avisar alguém por e-mail.

## 1. Entrega e limites do MVP

Implementar no SEND existente. Conferir a revisão local antes de editar, inclusive mudanças simultâneas do PRD de execução de serviços. Seguir `AGENTS.md`, o índice em `docs/README.md`, as especificações vigentes e os padrões de interface do projeto. Preservar o trabalho em andamento. Integrar com a ação real de publicação, independentemente de a nova ficha de execução já estar pronta.

| Decisão aprovada | Comportamento |
|---|---|
| Múltiplos usuários | Aproveitar contatos existentes. Cada pessoa acessa com identidade própria. Uma conta pode ter vínculos independentes com diferentes clientes. |
| Permissão por contato | **Somente certificados autorizados** por padrão ou **Todos os certificados da empresa**. O contato principal não ganha acesso total automaticamente. |
| Seleção por certificado | Sugerir o contato do atendimento na primeira publicação. Permitir remover, acrescentar contatos e ajustar acessos posteriormente, inclusive em lote. |
| Publicação independente | **Disponibilizar no portal** inicialmente marcado. **Enviar notificação por e-mail** inicialmente desmarcado. O certificado pode ficar publicado e retido. |
| Entrega opcional | Enviar no momento da publicação somente quando solicitado ou posteriormente por **Enviar para o cliente**. Sem e-mail automático por simples publicação ou liberação. |
| Primeiro acesso | Convite individual para ativar o acesso e definir a senha. Quem já tem vínculo ativo recebe apenas o aviso com link do portal. |
| Portal enxuto | Login, ativação, recuperação de senha, Meus certificados, pesquisa, filtros, visualização, PDF, ZIP e Minha conta. |

**Fica para depois.** Administração de outros usuários pelo próprio cliente, perfis avançados, departamentos, hierarquias, permissões por unidade ou embarcação, cadastro ou painel de equipamentos, intervenções, controle de vencimentos, lembretes e automações avançadas. Não criar telas, tabelas de departamentos ou dependências para esses temas. Não alterar a emissão técnica, selos, modelos de certificado, preços, cobrança, propostas ou PDFs da OS.

**Compatibilidade com as regras anteriores.** Esta decisão substitui o limite de uma conta ativa da RN-ACL-005 e restringe a visibilidade ampla prevista na RN-POR-001. Atualizar RN-POR-002/003/005/007 e o mapa de telas para refletir o recorte do MVP. Preservar isolamento, autorização de arquivos, integridade das revisões, consulta pública mínima por QR e auditoria. A disponibilidade do portal é adicional às regras técnicas de publicação. O PRD de execução de serviços continua regendo a execução e a aprovação.

## 2. Regra central de acesso

A publicação oficial, a disponibilidade no portal, a autorização pessoal e o envio de e-mail são decisões independentes. **A retenção prevalece sobre acesso total e individual.** A ausência de e-mail nunca restringe um vínculo ativo que já esteja autorizado.

Um documento só pode aparecer ou ser entregue se **todas** as condições abaixo forem verdadeiras na operação atual.

1. O portal está habilitado para a prestadora. Prestadora, empresa cliente, conta, contato vinculado e vínculo autenticado estão ativos e pertencem ao contexto correto.
2. O certificado pertence àquela prestadora e àquele cliente. A revisão solicitada é a publicada vigente, com PDF final íntegro e disponível.
3. O certificado está explicitamente disponível no portal.
4. O vínculo possui acesso total naquele cliente ou existe uma autorização individual vigente para o certificado e o contato vinculado.

Qualquer condição ausente impede o acesso. Um usuário com vários clientes sempre opera em um único contexto selecionado e validado. O endereço de e-mail identifica o destinatário do convite. A autorização é vinculada a identificadores internos estáveis, sem depender de comparação textual do e-mail.

### 2.1 Exemplo para homologação

A empresa Mar Azul possui três contatos com acesso ativo. Ana e Bruno têm acesso restrito. Carla tem acesso total. Há quatro certificados publicados.

| Certificado | Portal | Autorização individual | Ana | Bruno | Carla |
|---|---|---|---|---|---|
| C-101 | Disponível | Ana | Sim | Não | Sim |
| C-102 | Disponível | Bruno | Não | Sim | Sim |
| C-103 | Disponível | Ana e Bruno | Sim | Sim | Sim |
| C-104 | Retido | Ana | Não | Não | Não |

Ao liberar C-104 sem marcar o envio, Ana e Carla passam a enxergá-lo e ninguém recebe e-mail. Retirar Ana de C-101 mantém o acesso de Carla. Retornar C-103 à condição de retido interrompe o acesso futuro de todos. Arquivos que o cliente já baixou permanecem fora do controle do portal.

### 2.2 Escopo das permissões

- **Restrito** dá acesso somente aos certificados explicitamente autorizados. Sem autorizações, mostrar “Nenhum certificado disponível para você no momento”.
- **Total** inclui certificados anteriores e futuros disponíveis da empresa cliente, mesmo que o contato não seja selecionado na publicação. Não confere administração de pessoas, acesso interno ou recebimento automático de avisos.
- Marcar alguém como contato principal não muda permissões. Mudar de restrito para total exige confirmação visível do alcance. Voltar a restrito preserva somente autorizações individuais válidas e previamente registradas. Mostrar o impacto antes de confirmar.
- Não oferecer exclusão pontual de quem tem acesso total. Exibir **Acesso total pelo cadastro** e orientar o operador a alterar o escopo do contato se necessário. Para reter de todos, usar a disponibilidade do certificado.

## 3. Cadastro do cliente e acesso dos contatos

Usar **Clientes → Contatos** e a área de acesso ao portal já existente. Expor nome, cargo, e-mail, escopo e situação. Manter cadastro sem acesso possível, inclusive para contatos sem e-mail. Não transformar a base inteira de contatos em contas.

| Situação exibida | Comportamento |
|---|---|
| Sem acesso | O contato existe. Pode receber autorizações preparadas sem conta ativa. Oferecer **Enviar acesso ao portal** se elegível. |
| Convite pendente | Aguardar ativação. Permitir reenviar ou revogar o convite individualmente. |
| Convite expirado | Permitir emitir outro convite mediante ação explícita. Preservar as autorizações preparadas. |
| Ativo | Exibir escopo e permitir alteração, envio do link de login e **Bloquear acesso** àquele cliente. |
| Bloqueado | Impedir login nesse contexto e envios. Exigir reativação explícita como restrito pela equipe autorizada, com revisão das permissões. |

**Enviar acesso ao portal** em Clientes → Contatos independe de certificado. O e-mail convida a pessoa a ativar o acesso ou, se já houver vínculo ativo, leva ao login. O WhatsApp envia o endereço de entrada pelo Chait com consentimento confirmado para o telefone cadastrado. Pode ser escolhido sozinho ou junto com o e-mail. Antes da ativação, orientar a pessoa a usar o convite recebido por e-mail. Nunca enviar senha ou token pelo WhatsApp. Mostrar o resultado de cada canal e preservar as permissões.

### 3.1 Identidade e ciclo de vida

1. Reutilizar o contato no cliente. Ao solicitar o primeiro envio, preparar o vínculo e gerar o convite automaticamente. O contato também pode ser convidado pela equipe interna independentemente de um certificado. Criar a conta nova na ativação válida. Se já existir identidade compatível, exigir autenticação e vincular sem sobrescrever a senha.
2. Verificar e-mail válido e normalizado. Se faltar, mostrar **Completar e-mail** a quem tiver permissão. Não impedir emissão por contato incompleto. Não enviar para endereço livre digitado fora do cadastro.
3. Impedir que dois contatos da mesma empresa compartilhem o mesmo login para obter escopos distintos. Em caso de e-mail duplicado, indicar o conflito e solicitar correção antes da ativação ou da concessão. Não mesclar permissões automaticamente. Para pessoas com acessos distintos, usar e-mails individuais.
4. **Decisão de 26/12/2026.** Corrigir o e-mail mantém escopo, concessões e eventuais bloqueios do contato. Encerrar somente o vínculo do endereço anterior neste cliente e invalidar os convites e pedidos de envio anteriores. Preservar a conta global e os outros clientes. Permitir reenviar imediatamente para o novo e-mail individual. O destinatário precisa aceitar o convite antes de consultar os documentos. A edição não dispara mensagens.
5. A equipe pode selecionar **Bloquear acesso** mesmo antes da ativação. Bloquear ou inativar um contato invalida imediatamente o vínculo naquele cliente, convites pendentes, sessões selecionadas, envios pendentes e lotes correspondentes. Preservar auditoria e os demais vínculos. Não excluir a conta global. Ao reativar, não restaurar silenciosamente acesso total ou concessões antigas.
6. A equipe interna usa as permissões atuais para essas operações. O usuário externo só mantém a própria conta. A futura gestão de usuários pelo cliente fica pendente.

## 4. Publicação, retenção e permissões

### 4.1 Bloco “Acesso no portal do cliente”

Na ação de publicação, antes da confirmação, apresentar os seguintes controles compactos, reaproveitando o modal ou painel lateral vigente.

| Controle | Valor inicial e interação |
|---|---|
| **Disponibilizar certificado no portal do cliente** | Marcado na primeira publicação. Desmarcar mantém o PDF oficial retido e desmarca e desabilita o envio. |
| **Contatos autorizados** | Seleção múltipla de contatos elegíveis do cliente, com nome, e-mail, cargo e situação. Permitir pesquisar e remover. Mostrar contatos com acesso total à parte, sem sugerir que podem ser excluídos nesse documento. |
| **Cadastrar contato** | Abrir cadastro rápido quando autorizado. Ao salvar, retornar ao mesmo formulário com a seleção preservada. |
| **Enviar notificação por e-mail** | Desmarcado a cada abertura. Ao marcar, revelar **Destinatários do e-mail**, inicialmente com os contatos restritos selecionados e o contato do atendimento se elegível e autorizado. Permitir retirar destinatários e adicionar pessoas com acesso total. |
| **Resumo da confirmação** | Exibir se o certificado ficará disponível ou retido, quem terá acesso e quantos convites ou avisos serão enviados. Usar **Publicar certificado** como ação final. |

- Na primeira publicação, recuperar o contato da solicitação associada ao atendimento por `customer_contact_id`. Preselecionar apenas se o vínculo com o cliente e os dados forem válidos. Se tiver acesso total, identificá-lo como tal. Permitir desmarcar o envio ao contato. Não substituir automaticamente por contato principal na ausência de solicitante.
- Se o contato estiver inativo, revogado, duplicado, sem e-mail ou não pertencer ao cliente, não conceder acesso por aproximação. Mostrar aviso sem expor dados de outro cliente. Se ninguém puder acessar, permitir publicar sem e-mail, informando que a entrega ficará pendente de acesso.
- Permitir salvar a lista de autorizados enquanto o certificado estiver retido. Mesmo contas com acesso total continuam bloqueadas até a liberação. Se o operador marcar envio, exigir ao menos um destinatário válido e autorizado. Selecionar destinatários não concede permissões adicionais.
- Antes da publicação, apresentar os nomes e e-mails selecionados para conferência, pois o solicitante pode pertencer a outro departamento. Preservar as escolhas do operador durante a edição. Ações de criar contato, voltar ao modal ou atualizar dados não devem remarcar alguém removido.
- Somente aplicar a disponibilidade e as concessões da nova publicação após persistir e validar o PDF final. Em publicação assíncrona, armazenar a intenção, a revisão de destino e os destinatários na solicitação correspondente. Falhas de publicação não concedem acesso nem enviam mensagens.

### 4.2 Ações após publicação

Na primeira importação do acervo, selecionar os contatos uma vez e ativar os canais desejados. **Cadastrar contato** permite incluir e selecionar uma pessoa com escopo restrito. A unidade identifica o documento e não muda a autorização. O WhatsApp utiliza o primeiro telefone válido de cada contato e permite incluir outros números da mesma pessoa. Os avisos usam **Certificado disponível no portal** em Configurações → Comunicações. O corpo comum admite `{nome}`, `{empresa}` e uma ocorrência obrigatória de `{link_portal}`. Somente o e-mail usa o assunto. Congelar a versão solicitada e revalidar os acessos antes do envio. O convite de ativação continua separado e exclusivo do e-mail.

| Ação | Resultado esperado |
|---|---|
| **Gerenciar acessos** | Consultar acesso efetivo, adicionar ou revogar autorizações individuais. Aplicar imediatamente. Sem novo PDF, revisão ou mensagem automática. |
| **Disponibilizar no portal** | Liberar para os contatos atualmente elegíveis. Não disparar e-mail por padrão. |
| **Reter no portal** | Confirmar o efeito sobre todos, preservar a lista de autorizações e interromper futuras consultas e downloads. Não cancelar a publicação. |
| **Enviar para o cliente** | Escolher e-mail, WhatsApp via Chait ou ambos e confirmar destinatários autorizados por canal. Convites iniciais seguem por e-mail. WhatsApp exige contato autorizado, telefone válido e confirmação do consentimento, inclusive quando obtido fora do SEND. Enviar apenas aviso com link para login, sem PDF ou token. Revalidar acesso, telefone e integração antes do envio. Quando retido, explicar que é necessário liberá-lo primeiro. |
| **Visualizar / Baixar PDF** | Manter o acesso interno segundo as permissões atuais, independente da retenção no portal. |

Na listagem interna, manter o estado técnico e indicar separadamente **Disponível no portal** ou **Retido**. Permitir conferir os últimos envios por destinatário e repetir somente falhas quando solicitado. Uma falha de envio não transforma o certificado em retido.

**Acesso em lote.** O filtro Cliente permite pesquisar pelo nome e restringir a seleção. A coluna Situação mostra também a disponibilidade no portal. Na lista de certificados do mesmo cliente, permitir selecionar vários e **Adicionar acesso** ou **Remover acesso** de contatos restritos. Exibir quantidade e resumo antes de confirmar. Preservar os outros acessos, o estado de retenção e o PDF de cada registro. Bloquear mistura de clientes, revalidar a seleção e informar o resultado. Não disparar e-mails ou alterar o escopo global de um contato nessa operação.

### 4.3 Revisões e cancelamentos

Vincular a disponibilidade e as concessões ao certificado lógico. Ao publicar uma revisão, herdar as escolhas atuais, inclusive retenção e revogações. Não reaplicar os padrões de primeira publicação nem reenviar mensagens automaticamente. Permitir alteração explícita na nova publicação. Se o acesso mudar enquanto o PDF é preparado, preservar a decisão mais recente e impedir restauração de acesso removido.

A revisão vigente anterior continua acessível de acordo com sua política até a substituição bem-sucedida. Após a troca, somente a vigente pode ser consultada ou baixada pelo portal. Inutilizar links de download e lotes antigos. Cancelar a publicação remove o acesso ao documento e não reativa a revisão anterior. Preservar internamente PDF, número, QR, assinaturas e histórico. A validação pública por QR mantém seu comportamento mínimo, sem divulgar PDF, contatos ou permissões.

## 5. Convites, avisos e recuperação de senha

### 5.1 O que acontece ao confirmar um envio

O aviso pelo WhatsApp pode anteceder a ativação da conta. A equipe confirma o consentimento para os números selecionados. Registrar a confirmação por entrega na auditoria, sem incluir o número. O aviso usa o endereço de login e não cria conta ou convite nem concede acesso ao PDF. Permanecem os bloqueios explícitos do contato, da conta e da disponibilidade do certificado. Vínculos históricos de outros endereços não impedem o aviso. A tabela abaixo descreve o envio por e-mail.

| Situação do destinatário | Resultado |
|---|---|
| Primeiro acesso sem conta | Um e-mail individual com nome da prestadora, identificação da empresa cliente, e-mail de login e botão **Ativar meu acesso**. A pessoa define a senha na ativação. |
| Identidade existente sem vínculo com esse cliente | Convite para confirmar o vínculo após autenticação com a conta existente. Não conceder acesso por mera coincidência de e-mail. |
| Convite pendente ou expirado | Ao pedir novo envio, renovar o convite somente desse contato. Invalidar o anterior em operação controlada. Não duplicar conta, mensagem ou autorização pelo mesmo pedido. |
| Vínculo ativo | Aviso individual de que o certificado está disponível, com botão **Acessar portal**. Exigir login quando necessário e validar o documento após autenticar. |
| E-mail corrigido | Descartar entregas da versão anterior. Um novo pedido usa o cadastro atual e convida o contato sem exigir nova seleção de certificados. |
| Contato bloqueado, inativo ou sem autorização | Não enviar. Explicar ao operador a correção necessária, sem reativação automática. |

**Sem solicitação de envio**, salvar apenas as permissões. Se o contato não possui vínculo ativo, mostrar **Acesso ainda não ativado** e oferecer envio posterior. Não gerar e-mail de convite silencioso. Quando ativar, a pessoa verá os certificados para os quais ainda estiver autorizada.

Usar um único e-mail de ativação no primeiro envio, sem senha temporária, PDF anexo ou link público de download. Não expor outros destinatários. Usar URLs HTTPS construídas a partir da configuração confiável do aplicativo no ambiente publicado.

### 5.2 Ativação e recuperação

- Reaproveitar o convite do portal com token aleatório, uso único e expiração atual de 30 minutos. Guardar somente o resumo do token no registro de convite. Verificar prestadora, cliente, contato, e-mail, titular, escopo válido e situação no aceite. Revogar e reenviar individualmente. Dois convites de pessoas diferentes não interferem entre si.
- Na ativação de identidade nova, solicitar senha e confirmação. Após concluir, encaminhar ao login. Para identidade existente, respeitar a autenticação e os bloqueios da conta. Nunca criar vínculo administrativo interno a partir de um convite de portal.
- Incluir **Esqueci minha senha** no login. Reutilizar o mecanismo de recuperação compatível com a identidade do projeto. Separar recuperação de senha de ativação de vínculo. Responder da mesma forma a e-mail conhecido ou desconhecido, aplicar limites de tentativas e usar link temporário de uso único. Trocar senha não ativa acesso revogado. Invalidar sessões anteriores conforme o mecanismo vigente.
- Troca de senha autenticada continua em **Minha conta**. Explicar ao usuário quando a mesma conta for usada em mais de um cliente. Não armazenar senha, token em claro, URL completa de ativação ou conteúdo do PDF em logs.

### 5.3 Entrega confiável

Registrar a intenção de envio e processar após a confirmação da publicação ou da ação manual. Validar novamente a autorização, identidade, revisão vigente, disponibilidade e e-mail antes de enviar. Suprimir envio desatualizado se o certificado foi retido, substituído ou cancelado ou se a pessoa perdeu acesso. Não retomar o aviso automaticamente ao liberar de novo.

Usar chave de idempotência por empresa, operação, revisão, contato e canal. Na importação inicial pelo WhatsApp, distinguir também o telefone. Duplo clique e repetição do mesmo trabalho da fila não criam novas mensagens. Um reenvio deliberado é uma nova operação. Tratar falhas por destinatário e registrar situação, horário, solicitante e motivo resumido. Distinguir mensagem aceita pelo serviço de e-mail de leitura confirmada. Não desfazer a publicação se o e-mail falhar.

## 6. Experiência do cliente

A entrada autenticada abre **Meus certificados**. Manter **Minha conta**, **Sair** e a escolha de empresa quando houver mais de um vínculo válido. Não misturar documentos de clientes diferentes na mesma listagem.

- Tabela no computador e apresentação compacta no celular. Mostrar número e revisão vigente, emissão, serviço, equipamento, TAG ou série quando existentes e acesso ao PDF. Não criar navegação para ficha de equipamento.
- Pesquisa por número, TAG e série. Filtros simples por período de emissão, serviço e OS quando houver dados. Paginar e calcular totais sobre o conjunto autorizado. Filtrar também sugestões, campos de seleção e contadores.
- **Visualizar** abre o PDF oficial em visualizador autenticado, com alternativa para baixar em dispositivos incompatíveis. **Baixar PDF** entrega os bytes preservados da revisão vigente. Não reconstruir a partir do cadastro atual.
- **Baixar selecionados** gera ZIP com os certificados visíveis escolhidos. Preservar os limites atuais de 15 documentos e 20 MiB. Exibir os limites antes da operação. Se qualquer item perder elegibilidade, negar o lote inteiro e orientar nova seleção.
- Desativar no portal do MVP as rotas de equipamentos, a visão de histórico, os vínculos com intervenções, os indicadores de vencimento e o acesso direto a revisões substituídas ou canceladas. Remover as consultas correspondentes das telas. Preservar internamente os registros e as funcionalidades para trabalho futuro.
- Exibir somente documentos do tipo certificado, nativos ou importados. Não disponibilizar laudos, rascunhos, anexos internos, resultados provisórios, preços, proposta, OS completa ou dados de outros contatos. Manter as informações técnicas impressas no próprio PDF oficial sem alterar seu conteúdo.

## 7. Orientação técnica para implementação

### 7.1 Pontos confirmados na base de referência

| Área | Situação e mudança esperada |
|---|---|
| Banco de dados | A migração `2026_12_17_000030_create_customer_portal_access.php` contém `portal_one_active_uq` sobre `active_customer_id`. Criar nova migração que remova apenas a exclusividade por cliente, preservando `portal_customer_user_uq`, FKs compostas, índices necessários e histórico. |
| Convites | `ManageCustomerPortal::issue` bloqueia outro acesso ativo e revoga convites do cliente inteiro. `ClaimCustomerPortalInvite::execute` também impede um segundo vínculo. Corrigir emissão, aceite, renovação, revogação e validações de interface em conjunto. |
| Cadastro | Reutilizar `CustomerContact`, `ContactsRelationManager` e a área de portal do cliente. Obter o contato inicial de `CustomerRequest::contact`. Distinguir `is_primary` da permissão total. |
| Publicação | Integrar `EditCertificateDraft` e demais entradas com `PublishCertificateRevision::request/process` e `PublishCertificate`. Aplicar opções ao êxito da revisão correta. Evitar segundo fluxo de publicação. |
| Sessão | `PortalAccess::links` e `revalidate` já verificam a seleção da conta e o contexto. Incluir contato, escopo e versão atuais. Preservar `access_version`, a seleção de cliente e os controles de autenticação. |
| Documentos | `PortalCertificates::documented` hoje limita principalmente por prestadora e cliente, admite histórico e alimenta detalhes. Centralizar a consulta de certificados efetivamente permitidos e vigentes antes de filtrar, paginar ou buscar por ID. |
| Arquivos | Reutilizar `PortalCertificates::file/download` e `PortalDownloadBatches`. Verificar cada item na preparação e na entrega. Impedir que o identificador de arquivo, manifesto antigo ou URL interna contorne a autorização. |
| Escopo da interface | Revisar `routes/web.php`, `PortalCertificateController`, `PortalAssetController`, `PortalInterventions` e `resources/views/portal`. Ocultar a navegação fora do MVP e impedir consultas diretas equivalentes pelo servidor. |
| Senha e envio | `PortalPasswordController::update` trata troca autenticada. Completar recuperação pública no contexto do portal. Reaproveitar filas e infraestrutura de e-mail sem reaproveitar links públicos de proposta. |

### 7.2 Modelo de dados e segurança

A estrutura física seguirá as convenções do repositório. Garantir estas relações sem duplicar fontes de autorização.

| Registro | Invariante |
|---|---|
| Contato e vínculo | Escopo restrito ou total mantido no contexto do contato do cliente. Vínculo ativo associa uma conta a esse contato e cliente. Uma identidade não acumula permissões de contatos duplicados. Preservar vínculos e contas globais existentes. |
| Convite | Associado à prestadora, cliente, contato, e-mail validado e destinatário quando existente. No máximo um convite vigente por destinatário e contexto. |
| Disponibilidade | Estado explícito por certificado lógico, autor e data. Primeira publicação recebe o padrão da interface. Ausência inesperada de política depois da migração resulta em bloqueio. |
| Autorização individual | Relação única vigente entre certificado e contato do mesmo cliente e prestadora. Pode preceder a ativação. Revogação registra autoria e data. Não gravar listas de e-mails como permissão. |
| Envios e auditoria | Registrar alterações de escopo, concessão, revogação, retenção, liberação, convites, ativações, envios e downloads. Preservar rastreabilidade das operações em lote e minimizar dados pessoais nos registros. |

**Permissões internas adotadas para o MVP.** Reutilizar `customers.manage` para contas, contatos e concessão de acesso total. Reutilizar `certificates.publish`, com acesso ao documento, para disponibilidade, seleção individual, gestão em lote e envio daquele certificado. Com `certificates.import_existing`, o convite restrito da entrega inicial do acervo pode ser aceito pela origem comprovada da entrega, enquanto o emissor estiver autorizado e o contato tiver acesso vigente à revisão. Essa permissão isolada não habilita cadastro ou reenvio. Permitir ao publicador solicitar o convite restrito de um contato já cadastrado durante o envio, validando o contexto no servidor. Essa ação não concede edição de conta, acesso total ou reativação de revogado. Um contato com escopo total ainda não ativado exige confirmação de quem pode gerir clientes antes do convite amplo. Atualizar descrições dos perfis quando houver mudança de alcance. Nenhuma dessas permissões é concedida ao portal.

**Proteção transversal.** Usar Actions e Policies para as gravações e uma consulta de autorização compartilhada nas leituras. Nunca confiar em IDs enviados pelo navegador. Validar relações no contexto autenticado, inclusive em chamadas Livewire, serviços de arquivo e filas. Acesso cruzado ou documento indisponível deve produzir resposta genérica sem revelar sua existência. Revalidar alterações em sessões abertas e impedir acesso por cache compartilhado. Servir PDFs e ZIPs privadamente, com cabeçalhos adequados para conteúdo sensível.

**Concorrência.** Usar transações curtas, índices e bloqueios nas ações de convite, aceite, retirada de acesso e publicação. Rejeitar edição com versão obsoleta quando houver risco de reverter uma decisão mais recente. Verificar as permissões em cada requisição e antes de entregar o arquivo. Manter o isolamento de arquivos e limpar o contexto dos trabalhos em fila.

### 7.3 Transição dos registros antigos

**Escolha operacional conservadora.** Manter a visibilidade dos certificados vigentes já disponíveis para a conta antiga de cada cliente, sem atribuir acesso irrestrito a documentos futuros por suposição.

1. Levantar vínculos ativos e inativos, contas sem contato inequívoco, e-mails repetidos, convites pendentes e certificados vigentes antes da mudança. Não presumir que a conta antiga seja o contato principal.
2. Para correspondência inequívoca no mesmo cliente, associar o vínculo antigo ao contato em modo restrito e criar concessões individuais apenas para os certificados vigentes já acessíveis na transição. O escopo total exige decisão explícita da equipe interna. Não ativar contas ou endereços novos.
3. Quando faltar contato ou houver conflito de identidade, não vincular por aproximação. Emitir relatório privado para correção interna antes de habilitar o novo fluxo para a empresa afetada. Preservar o vínculo anterior e seus dados sem expor documentos a terceiros. Invalidar convites legados sem destinatário inequívoco e permitir reemissão individual.
4. Inicializar a disponibilidade dos certificados vigentes já expostos pelo portal anterior. Não liberar documentos sem publicação válida ou retidos por regra existente. Reprocessamento não recria concessões removidas, não altera decisões novas e não envia mensagens.
5. Testar a migração em cópia isolada com dados sintéticos. Conferir contagens e visibilidade antes e depois. Não apagar vínculos extras para restaurar a restrição antiga. Documentar a reversão compatível com múltiplos usuários.

**E-mails institucionais · 27/12/2026.** O convite, a recuperação de senha, o aviso de acesso e o aviso de certificado usam a identificação atual da empresa, com logotipo incorporado quando disponível e alternativa em texto simples. Cada botão usa a mesma URL HTTPS do fluxo original. O aviso de certificado encaminha ao portal autenticado. A [prévia e a amostra](../integracoes/DEV-INT-02-envio-de-propostas.md#rf-com-05--configurações--comunicações--modelos-de-mensagens) do modelo de certificado usam dados fictícios e não concedem acesso.

**Ambiente.** O portal atende empresas ativas com conciliação resolvida. Validar o contato e cliente autorizados a cada operação. Os convites, recuperações e avisos usam o SMTP verificado da empresa. Links apontam para a origem HTTPS configurada.


## 8. Critérios de aceite

Usar pelo menos duas prestadoras, dois clientes da mesma prestadora, um usuário com mais de um vínculo e os três contatos da seção 2.1. Validar pela interface e diretamente nos endpoints autorizados de teste. Conferir estado persistido, auditoria e mensagens capturadas.

### 8.1 Contas e convites

| ID | Cenário | Resultado esperado |
|---|---|---|
| AC01 | Emitir dois convites independentes e aceitar em ordem inversa | Os dois contatos ficam ativos no mesmo cliente, com logins e escopos próprios. |
| AC02 | Reenviar um convite e tentar usar o anterior | Token anterior recusado. Convite da outra pessoa continua válido. |
| AC03 | Aceitar convite simultaneamente em duas abas, reutilizar ou tentar após expiração | Um único aceite válido e um único vínculo. Convite expirado ou revogado não ativa acesso. |
| AC04 | Convidar identidade já ativa em outro cliente | Exigir autenticação, manter senha e preservar a seleção de contexto. Nenhum certificado cruza clientes. |
| AC05 | Contato sem e-mail, endereço duplicado ou convite para contato inativo | Indicar correção necessária. Sem envio errado, união de permissões ou bloqueio da publicação sem envio. |
| AC06 | Alterar e-mail de contato ativo, tentar usar a sessão anterior e reenviar | A sessão anterior perde esse cliente. Escopo e concessões continuam válidos após novo aceite. O cadastro permanece disponível para envio. |
| AC07 | Revogar vínculo com sessão aberta e tentar reconectar por recuperação de senha | Vínculo permanece revogado e os demais contextos válidos não são revogados por essa operação. |
| AC08 | Recuperar senha de conta existente e consultar endereço desconhecido | Respostas externas equivalentes. Token temporário de uso único. Nenhuma senha enviada. |

### 8.2 Publicação e comunicação

| ID | Cenário | Resultado esperado |
|---|---|---|
| AC09 | Abrir a primeira publicação com contato do atendimento válido | Contato sugerido, disponibilização marcada, envio desmarcado. Remover a sugestão permanece possível. |
| AC10 | Desmarcar o envio, autorizar um contato novo e publicar | Nenhum e-mail. Autorização preparada e indicação de ativação pendente. Usuários ativos autorizados já consultam o PDF. |
| AC11 | Publicar com envio a um contato novo e a um ativo | Primeiro recebe um convite. Segundo recebe um aviso. Mensagens individuais após confirmação do PDF. |
| AC12 | Desmarcar a disponibilidade após marcar envio e manipular o pedido de envio | Interface limpa o envio. Servidor impede combinação indevida. Publicação retida invisível inclusive ao acesso total. |
| AC13 | Liberar documento retido e depois enviar manualmente para apenas um contato | Liberação silenciosa, uma mensagem por destinatário escolhido e nenhuma alteração nas demais permissões. |
| AC14 | Publicar sem contatos selecionados | Sem autorização restrita implícita. Usuários totais veem somente se disponível. Sem e-mail indevido. |
| AC15 | Simular falha na publicação e nova tentativa | Sem entrega ou acesso prematuro. Após sucesso, apenas uma aplicação da intenção válida. |
| AC16 | Simular duplo clique, repetição do trabalho em fila e falha de um de três destinatários | Sem duplicidade. Falha individual recuperável, sem desfazer publicação ou reenviar aos demais. |
| AC17 | Revogar acesso ou reter o certificado antes do processamento do aviso | Entrega obsoleta suprimida, com registro do motivo. |
| AC18 | Publicar revisão nova com retenção prévia ou concessão retirada enquanto a fila processa | Retenção e revogação preservadas. Nenhum aviso sem nova solicitação. PDF antigo inacessível após a substituição. |

### 8.3 Isolamento e regressão

| ID | Cenário | Resultado esperado |
|---|---|---|
| AC19 | Reproduzir C-101 a C-104 da seção 2.1 | Ana vê dois, Bruno vê dois e Carla vê três. Busca, contadores, detalhe, PDF e ZIP concordam com a matriz. |
| AC20 | Promover um contato a total e voltar a restrito | Total cobre anteriores e futuros disponíveis. Ao restringir, restam somente concessões pessoais válidas. |
| AC21 | Trocar parâmetros de prestadora, cliente, contato, revisão ou arquivo | Nenhuma informação ou PDF de contexto não autorizado é entregue, mesmo entre usuários do mesmo cliente. |
| AC22 | Abrir URL de equipamento, solicitar histórico, consultar PDF cancelado ou substituído | Nenhum conteúdo fora do MVP acessível. Preservar consulta mínima legítima do QR sem PDF. |
| AC23 | Criar ZIP com item indevido ou retirar acesso após preparação | Rejeitar lote inteiro. Negar entrega do ZIP antigo, inclusive a outro usuário do mesmo cliente. |
| AC24 | Gerenciar permissões em lote, incluindo documento retido, e tentar misturar clientes | Alterar apenas contatos escolhidos. Preservar retenção, PDF e demais permissões. Recusar mistura de clientes. |
| AC25 | Testar perfil sem gestão de clientes e perfil sem publicação | Publicador não eleva acesso nem reativa revogado. Gestor de conta sem permissão documental não publica ou envia o documento. |
| AC26 | Migrar conta única anterior e repetir a migração depois de uma revogação | Preservar acessos vigentes legítimos, sem concessão futura automática ou restauração de revogação. Nenhuma mensagem disparada. |
| AC27 | Filtrar, visualizar, baixar e trocar cliente pelo celular e computador | Fluxo funcional nas duas telas, sem menu de equipamentos, painel de vencimentos ou vazamento entre contextos. |
| AC28 | Comparar publicação, QR, PDF e aprovação técnica antes e depois de gerenciar acesso | Mesmo conteúdo, número, hash e histórico técnico. Ações de entrega auditadas separadamente. |

## 9. Ordem de implementação e entrega ao responsável

| Etapa | Implementar | Verificar |
|---|---|---|
| 1 | Modelo de vínculo, permissões, disponibilidade, migração e consulta centralizada de autorização | AC19–AC26 antes de permitir múltiplos acessos ao mesmo cliente |
| 2 | Contatos, convites, ativação, login e recuperação | AC01–AC08 |
| 3 | Integração à publicação, retenção, acesso em lote, avisos e reenvio | AC09–AC18, AC24–AC25 |
| 4 | Portal simplificado, PDF, ZIP, testes integrados e documentação | AC01–AC28 |

Não habilitar o segundo acesso enquanto as rotas de leitura ainda aceitarem apenas o filtro por empresa cliente. Entregar o MVP sem depender das funcionalidades futuras listadas na seção 1.

**Testes.** Usar MySQL de testes isolado. Não recriar, limpar ou popular o banco de desenvolvimento ou produção. Testar concorrência com conexões independentes, filas com repetição, e-mail simulado e permissões por contexto. Rodar as suítes relevantes do projeto, o teste de grupos de permissões se houver alteração no catálogo, `vendor/bin/pint --test` e o build do front-end. Informar resultados reais e pendências separadamente.

**Evidências.** Entregar resumo das alterações e migrações, decisões operacionais, perfis internos afetados, telas em computador e celular, resultado da matriz de acesso, e-mails de teste sem tokens utilizáveis e procedimento de reversão. Atualizar documentação funcional, técnica e de homologação do repositório. Não declarar liberação em produção nem homologação do cliente com base apenas nos testes.

**Referências de segurança para a implementação.** [OWASP Authorization Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html) e [OWASP Forgot Password Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Forgot_Password_Cheat_Sheet.html).
