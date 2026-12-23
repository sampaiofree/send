# SEND | Proprietário, perfis e modo de atuação

**PRD complementar • Equipe e permissões • v1.0 • 21/12/2026**
**Destino** Codex · **Área** CFG-04 e administração SaaS · **Base** DEV-004, DEV-006 e DEV-040

**Revisão de 23/12/2026.** O [catálogo](../../../app/Enums/PermissionKey.php) tem 38 permissões vigentes em [oito categorias](../../../app/Filament/Support/PermissionGroups.php). A lista de cada gestor depende do que ele pode delegar. As chaves `service_cases.complete` e `service_cases.cancel` são históricas e ficam fora do catálogo ativo. [Evidências da equipe](../../evidencias/Equipe-e-perfis/README.md) · [Decisões de acesso](../../planejamento/pendencias.md#decisões-prioritárias)

## Atualização de 22/12/2026 · Permissões por etapa

Em **Perfis**, as permissões globais de encerramento foram retiradas. As atribuições anteriores permanecem registradas sem conceder ações. Em **Solicitações**, selecionar **Consultar solicitações de clientes** e **Cancelar solicitações de clientes** (`customer_requests.cancel`) para permitir o cancelamento justificado de rascunhos. A nova permissão não é atribuída automaticamente aos perfis. Na ficha, é preciso também devolver os equipamentos pendentes e ainda não ter proposta ou OS. Gerenciar permite editar e encaminhar. **Iniciar proposta** exige consultar e converter em **Solicitações** e elaborar em **Propostas comerciais**. A edição comercial fica disponível após a criação do rascunho conforme o perfil. Em **Cadastros**, gerenciar clientes (`customers.manage`) permite consultar os dados do cliente no painel lateral da ficha e abrir o cadastro em outra aba. **Ordens de serviço** mantém o cancelamento da OS. O proprietário em atuação segue o perfil selecionado. [Regras por etapa](../../SEND-PRD-Atendimento-Centralizado-v1.0.md#atd-06--referências-que-a-tela-deve-distinguir)

**Prazos por serviço · 23/12/2026.** Em **Cadastros**, `services.manage` permite configurar o prazo no catálogo. Em **Recebimento e execução**, `executions.record` permite ajustar a próxima intervenção nas execuções autorizadas. Para serviços sem documento, a conclusão do item pelo técnico autorizado confirma o prazo informado. A confirmação de certificados e laudos permanece vinculada à publicação. A implementação reaproveita as permissões existentes e preserva as atribuições dos perfis.

## 1. Resultado esperado

O Super Admin cadastra a empresa e convida seu único proprietário. Quem aceita o convite inicia a operação, configura os perfis e cadastra a equipe. O proprietário pode delegar a gestão de usuários. Mesmo se excluir todos os perfis, continua capaz de administrar a empresa.

No topo do painel, o proprietário pode trocar **Acesso total** por qualquer perfil ativo da empresa e trabalhar com as permissões desse perfil. As operações têm efeito real e ficam registradas em seu nome. A opção **Voltar ao acesso total** permanece disponível.

> **Diretriz para o Codex** — Faça a menor alteração compatível com essas regras. Preserve o RBAC atual, os múltiplos papéis por usuário e as validações de negócio. “Perfil” designa o papel já existente em `roles`. Não crie outra estrutura de permissões.

### Exemplo de homologação

Bruno cria o perfil **Administrativo** e permite gerenciar usuários, sem conceder gestão de propostas. Seleciona esse perfil no topo. Consegue realizar uma ação autorizada sobre um funcionário elegível. Ao tentar acessar uma proposta por endereço direto, recebe a mesma negativa aplicada a um funcionário com esse perfil. Retorna ao acesso total e modifica o perfil. A alteração feita no funcionário permanece gravada. Nenhuma troca de modo modificou os papéis de Bruno.

## 2. Regras aprovadas

| Regra | Comportamento obrigatório |
|---|---|
| EQ-01 · Propriedade | Uma empresa iniciada possui um único proprietário. A condição pertence ao vínculo do usuário com aquela empresa. A mesma conta pode ser funcionária em outra empresa. |
| EQ-02 · Administração | Em acesso total, o proprietário possui todas as permissões empresariais do catálogo vigente, inclusive as adicionadas futuramente. Sua autoridade independe de atribuição de papel. |
| EQ-03 · Perfis | Cada empresa define o significado de Administrativo, Diretor ou qualquer outro nome. Nenhum nome, inclusive “Proprietário”, concede autoridade especial. |
| EQ-04 · Usuários | Manter a união das permissões dos papéis ativos atribuídos a cada funcionário. Preservar as regras de delegação e a vedação à alteração dos próprios privilégios. |
| EQ-05 · Atuação | O proprietário pode atuar como um perfil por vez. Nesse modo recebe exclusivamente as permissões do perfil selecionado e conserva os controles para trocar de modo e retornar. |
| EQ-06 · Limites | Acesso total vale dentro da empresa ativa. Continuam valendo vínculo e conta ativos, isolamento, regras documentais, autorizações operacionais e técnicas, restrições de autoria e auditoria. |
| EQ-07 · Permanência | Não implementar transferência, coproprietários, renúncia ou promoção de funcionário a proprietário por meio de papéis. Proteger a titularidade também nas ações de servidor. |

### Quem pode fazer o quê

| Ação | Proprietário em acesso total | Proprietário atuando por perfil | Funcionário |
|---|---|---|---|
| Gerenciar equipe e perfis | Sim | Conforme o perfil e as restrições comuns | Conforme as permissões efetivas |
| Alterar papéis do próprio vínculo | Sim | Não | Não |
| Editar um papel que utiliza | Sim | Não, inclusive o perfil em uso | Não |
| Alterar ou remover o proprietário | Não | Não | Não |
| Usar o seletor de atuação | Sim | Sim | Não |
| Aprovar certificado | Exige habilitação e demais requisitos | Exige permissão, habilitação e demais requisitos | Exige permissão, habilitação e demais requisitos |

“Alterar o proprietário” significa modificar a titularidade. O proprietário pode editar seus dados permitidos e gerenciar os próprios papéis em acesso total. O Super Admin continua no painel SaaS, sem acesso operacional automático.

## 3. Entrada do proprietário

### 3.1 Empresa nova

1. No painel SaaS, reutilizar o cadastro de empresa e a ação de convite inicial. Exibir **Convidar proprietário**. Enquanto o aceite não ocorrer, indicar **Aguardando aceite** quando houver convite válido.
2. Reaproveitar o propósito `provision`, a confirmação do operador, o envio, a verificação de identidade, a validade atual de 30 minutos, o uso único e a revogação. Não criar outra autenticação.
3. No aceite, bloquear a empresa e o convite na ordem atual. Revalidar elegibilidade, ausência de proprietário e condições do primeiro acesso. Criar o vínculo do destinatário, registrar a titularidade, provisionar os três perfis e concluir o aceite com auditoria na mesma transação. Falha em qualquer etapa desfaz o conjunto.
4. Abrir o painel em **Acesso total** no primeiro acesso. Não atribuir um papel obrigatório ao proprietário. A partir daí, o proprietário ou um usuário com permissão pode cadastrar os demais funcionários pelos recursos da equipe.

Um novo envio, aceite repetido ou disputa entre dois aceites nunca cria um segundo proprietário. Manter o fluxo de convite inicial para empresas ainda sem vínculos, inclusive as cadastradas antes da implantação.

### 3.2 Empresas existentes

Executar uma identificação retrospectiva idempotente, com prévia dos resultados e registro por empresa. Preservar papéis, permissões, vínculos, usuários, documentos e históricos. A nova titularidade é a única concessão adicional desta etapa.

| Situação encontrada | Tratamento |
|---|---|
| Já existe proprietário | Ignorar. Nunca substituir. |
| Há um único aceite inicial inequívoco e elegível | Usar o vínculo registrado em `administrator_invites.claimed_membership_id` para o mesmo `tenant_id`, com `purpose = provision`, `claimed_at` preenchido e sem revogação. |
| Empresa ainda sem vínculos e sem aceite | Seguir o fluxo normal de convite inicial. |
| Há vínculos, mas falta aceite inicial válido, há ambiguidade, inconsistência ou destinatário inativo | Manter os acessos existentes. Exibir **Proprietário pendente** no painel SaaS. Aguardar definição pelo Super Admin. |

Confirmar que o vínculo pertence à empresa, está ativo e pertence a uma conta interna habilitada, fora da administração da plataforma. Não usar o cargo, o e-mail isolado, o primeiro usuário cadastrado ou convites de recuperação como indícios suficientes. A suspensão da empresa permanece válida.

**Resolução de pendência.** Disponibilizar **Definir proprietário** somente ao Super Admin para uma empresa legada sem titular e com pendência. Selecionar um vínculo interno ativo daquela empresa, identificar o destinatário, exigir justificativa e confirmação conforme o padrão do painel. Revalidar sob bloqueio, registrar o operador e encerrar a pendência. Se faltar candidato elegível, manter a pendência. Impedir nova definição inclusive por requisição direta.

### 3.3 Recuperação administrativa

Preservar a distinção entre `provision` e `recovery`. Recuperar o acesso do titular existente mantém a mesma propriedade e dispensa papel obrigatório. Uma recuperação administrativa por outro usuário, quando permitida pelo fluxo atual, continua sendo acesso delegado, sem titularidade, seletor ou poderes exclusivos do proprietário. Preservar as validações de recuperação e a auditoria. Não usar esse fluxo para substituir o dono, alterar perfis personalizados ou recriar os perfis iniciais excluídos.

## 4. Equipe e perfis

### 4.1 Três perfis de partida

Somente empresas novas recebem os três modelos no primeiro provisionamento. Todos podem ser renomeados, modificados, desativados ou excluídos. Empresas existentes mantêm inclusive os antigos papéis padrão, com seus nomes e atribuições. Não consolidar nem apagar papéis na migração.

**Perfis iniciais implementados.** O [TenantRoleSeeder](../../../database/seeders/TenantRoleSeeder.php) usa a composição abaixo no provisionamento. O proprietário pode editar os perfis. O cadastro não atribui esses perfis automaticamente a todos os usuários e não redefine perfis já personalizados.

| Perfil | Permissões iniciais |
|---|---|
| Administrativo | `company.manage`, `users.manage`, `roles.manage`, `roles.assign`, `audit.view`. |
| Comercial | `customer_requests.view`, `customer_requests.convert`, `customers.manage`, `proposals.manage`, `proposals.share`, `proposals.delivery_history`, `proposals.record_decision`, `work_orders.manage`, `work_orders.release`, `work_orders.reconcile`. |
| Técnico | `assets.manage`, `executions.record`, `asset_custody.record`, `certificates.draft`. |

Comercial e Técnico preservam os conjuntos encontrados no projeto. Administrativo começa com gestão interna. Por exemplo, para atribuir Comercial, um gestor precisa poder delegar todas as permissões desse perfil. O proprietário pode fazer a atribuição em acesso total ou ajustar o perfil do gestor. Não conceder aprovação técnica por padrão.

### 4.2 Edição, atribuição e exclusão

- Em **Equipe e permissões**, identificar o titular com o selo **Proprietário**, separado da lista de papéis. Uma conta com todas as permissões delegáveis continua sendo funcionária.
- Em acesso total, permitir ao titular criar, editar, desativar, excluir, atribuir e revogar papéis, inclusive no próprio vínculo. Remover o último papel do dono não altera sua titularidade.
- Preservar as proteções dos usuários comuns. Validar as permissões atuais e pretendidas de cada papel. Ninguém pode conceder poderes que não possui. Proteger o vínculo do dono contra desativação, remoção e alteração de papéis por terceiros.
- Reutilizar a edição de papéis existente. Para excluir, mostrar nome e quantidade de usuários afetados. Avisar se houver usuários que ficarão sem perfil ativo. Exigir confirmação e, na mesma transação, remover somente as atribuições e associações de permissões daquele papel, excluir o papel e registrar o impacto. Preservar as contas, outros papéis e o histórico.
- Para funcionários autorizados, aplicar à exclusão as restrições de edição. Se houver atribuições, exigir também autorização para revogá-las. Se o papel estiver atribuído ao proprietário, somente ele poderá excluí-lo em acesso total. Revalidar o impacto ao confirmar. Cancelar não altera dados.

**Exemplo de confirmação** — “Excluir o perfil Comercial? 4 usuários perderão esse perfil. 1 ficará sem perfil ativo. As contas e o histórico serão mantidos.” Usar os totais reais e ajustar singular e plural.

## 5. Seletor fixo e operações reais

### 5.1 Interface

Manter um único seletor no topo de todas as telas internas, inclusive no celular. Renderizar somente para o proprietário da empresa ativa. Não exibir no portal, no painel SaaS ou para funcionários.

| Estado | Conteúdo do topo | Comportamento |
|---|---|---|
| Entrada normal | **Acesso total ▾** | Listar Acesso total e os perfis ativos da empresa, inclusive os que o proprietário não possui. |
| Perfil escolhido | **Atuando como Técnico ▾** · **Voltar ao acesso total** | Aviso persistente em âmbar, com texto acessível. Informar que as ações são reais. Permitir troca direta para outro perfil. |
| Perfil válido sem módulos acessíveis | **Atuando como [perfil]** · **Voltar ao acesso total** | Exibir uma tela neutra, sem indicadores ou dados restritos. |
| Perfil indisponível | **Este perfil não está mais disponível.** · **Voltar ao acesso total** | Bloquear operações de negócio até uma escolha válida. Nunca elevar silenciosamente uma ação em andamento. |

Usar o componente de confirmação de alterações pendentes do projeto antes de trocar de modo. Se cancelar, manter modo e formulário. Ao confirmar, reconstruir menus, dados, botões e abas. Permanecer na página se continuar autorizada. Caso contrário, abrir a primeira página permitida ou a tela neutra. Não depender do acesso a Configurações para sair do modo restrito.

### 5.2 Efeito da seleção

1. Validar no servidor o vínculo do titular e o perfil ativo da empresa. Guardar apenas a seleção por sessão, usuário e empresa. Usar o identificador do papel, nunca o nome. Não aceitar permissões vindas do navegador.
2. Aplicar o mesmo conjunto de permissões às páginas, dados exibidos, buscas, contadores, ações Livewire, URLs diretas, downloads e exportações. Uma permissão retirada deve deixar de valer na próxima verificação. Trocar o modo não grava nada em `tenant_user_role`.
3. Registrar cada ação em nome do proprietário real. Ele pode salvar, editar, emitir ou enviar quando o perfil e o fluxo de negócio permitirem. Não assumir a identidade, carteira, assinatura ou habilitação de outro profissional.
4. Preservar a seleção ao navegar e recarregar. A seleção vale para as abas da mesma sessão e empresa. Se outra aba trocar de modo, bloquear o envio de um formulário antigo sob privilégios diferentes e solicitar atualização da tela. Não repetir a ação automaticamente. Encerrar a seleção no logout. Não transportar o modo entre empresas.
5. Se o perfil for renomeado, refletir o novo nome. Se for excluído ou desativado, aplicar o estado indisponível. Uma tentativa inválida de seleção não altera o modo vigente. Se o usuário, vínculo ou empresa perder acesso, aplicar o bloqueio normal, inclusive no seletor.

**Limite de escopo.** Reproduzir as restrições já implementadas para o perfil. Se um módulo não possui permissão independente para preços, este PRD não cria uma nova regra de ocultação. Validar a equivalência com um funcionário de mesmo perfil e condições operacionais comparáveis.

## 6. Orientação técnica para reduzir a refatoração

Referência consultada no workspace em 21/12/2026, com HEAD local `39914c9`. Conferir a revisão de destino e preservar alterações em andamento. Seguir o `AGENTS.md` do repositório, os documentos oficiais e os padrões existentes de Laravel, Filament e Livewire. Aplicam-se RN-TEN-002/003/006/007, RN-ACL-001 a 006, ADR-02 e UX-16.

| Ponto existente | Ajuste localizado |
|---|---|
| `Tenant`, `TenantMembership` e migração | Sugestão de menor impacto — referência anulável `tenants.owner_membership_id`, com FK composta `(id, owner_membership_id) → tenant_user(tenant_id, id)` e exclusão restrita. O vínculo já possui índice único compatível. Permitir nulo para provisionamento e pendência. Impedir troca após definição e escrita por formulários genéricos. |
| `ListTenants`, `IssueAdministratorInvite`, `ClaimAdministratorInvite` | Adaptar rótulos, aceite e pendência. A associação pelo nome “Administrador da empresa” pertencia ao fluxo anterior. O [aceite inicial](../../../app/Actions/Platform/ClaimAdministratorInvite.php) vincula a titularidade e inicializa os três perfis. A recuperação preserva a titularidade. Preservar eventos históricos e a compatibilidade com convites válidos em aberto. |
| `TenantRoleSeeder`, `PermissionKey` | Aplicar os três modelos apenas na inicialização nova. Verificar se rotinas de demonstração e testes dependem dos sete modelos antigos. Manter dados específicos de teste fora do provisionamento real. |
| `PermissionResolver`, `TenantContext` | Concentrar o cálculo de permissões no resolvedor atual. Preservar `activeMembership`, a união de papéis dos funcionários e `canDelegate`. Invalidar projeções temporárias ao trocar de modo. Evitar consultas por linha. |
| `RolePolicy`, `SaveRole`, `ManageRoleAssignment`, `ManageEmployeeAccess`, `TeamSettings` | Harmonizar as verificações da página e do servidor. A exceção para atuar sobre os próprios papéis exige titularidade e modo total. Proteger o titular mesmo sem papel. Reutilizar `AuthorizationTransaction` para mutações de acesso. |
| `AppPanelProvider` e componentes compartilhados | Inserir o seletor no topo do painel empresarial. Reutilizar o alerta de descarte e os componentes nativos. Evitar mudanças em cada recurso. |
| `ActivityRecorder` | Preservar o ator real. Registrar origem da definição do titular, aceite, resolução manual, mudanças de modo e exclusões. Acrescentar modo e ID do perfil aos eventos de negócio já auditados durante atuação, preservando a identificação histórica após exclusão. Não gravar tokens nem senhas. |

### 6.1 Ordem de resolução

| Condição verificada no servidor | Resultado |
|---|---|
| Sem contexto empresarial autorizado ou conta, vínculo ou empresa inativos | Negar acesso. |
| Funcionário comum | Usar as permissões efetivas atuais dos papéis ativos. |
| Proprietário em acesso total | Usar o catálogo de permissões empresariais reconhecidas. |
| Proprietário atuando por perfil válido | Usar somente as chaves reconhecidas do perfil escolhido. |
| Seleção anterior tornou-se inválida | Negar ações de negócio e disponibilizar o retorno seguro para o titular ativo. |

Depois do cálculo, manter Gates, Policies e validações das Actions. Não usar `Gate::before` com aprovação irrestrita. Não conceder autohabilitação técnica ou dispensar a validação do conteúdo aprovado.

**Cuidado com consultas de autorização fora da tela.** Distinguir as permissões do ator em uma requisição das verificações de outro vínculo em `allowsMembership` e `hasCurrentGrant`. O aceite de um convite verifica a capacidade vigente do emissor, inclusive se ele for um proprietário sem papéis. Não aplicar a sessão do destinatário ao emissor. Para ações assíncronas iniciadas em modo restrito, manter os limites da autorização original e as revalidações existentes. Não elevar o alcance da operação por ausência de sessão no processamento.

### 6.2 Convites internos e entrega de e-mail

A versão inicial restringia convites internos à demonstração. Hoje, [ManageEmployeeAccess](../../../app/Actions/Authorization/ManageEmployeeAccess.php) exige empresa ativa e permite o convite em demonstração autorizada ou com [entrega configurada](../../../app/Services/Platform/AdministratorInvitationDelivery.php). A emissão exige `users.manage`. Na demonstração, o operador recebe o link. Fora dela, o serviço tenta enviar o convite ao destinatário. Uma falha revoga o convite ainda não aceito e registra o evento.

Antes do piloto, validar entrega, aceite, revogação, expiração e reenvio em caixa controlada. O convite do proprietário usa o fluxo administrativo da plataforma. O [convite para o portal do cliente](../../../app/Actions/Portal/ManageCustomerPortal.php) é separado e a entrega externa continua pendente.

## 7. Critérios de aceite

| ID | Cenário | Evidência esperada |
|---|---|---|
| CA-01 | Criar empresa e aceitar o convite inicial | Um proprietário ativo sem papel obrigatório, acesso total e exatamente três perfis editáveis. |
| CA-02 | Disputar dois aceites, repetir convite ou tentar usar vínculo de outra empresa | Apenas um titular. Rejeições sem gravação parcial. A FK composta rejeita referência cruzada no MySQL. |
| CA-03 | Migrar empresa com aceite inicial válido e convite de recuperação posterior | O destinatário inicial ativo torna-se titular. Papéis e atribuições permanecem idênticos. Segunda execução não altera resultados. |
| CA-04 | Migrar dados ausentes, ambíguos ou inativos | Sem promoção automática. Super Admin resolve uma única vez, com registro de autoria e motivo. |
| CA-05 | Renomear ou excluir Administrativo e depois recuperar acesso | Não há dependência de nome, restauração dos modelos excluídos ou transferência da propriedade. |
| CA-06 | Titular atribui e revoga os próprios papéis, edita um papel que possui e exclui todos os perfis | Acesso total permanece, com possibilidade de recriar perfis. Histórico preservado. |
| CA-07 | Usuário com dois papéis perde um por exclusão confirmada | Mantém a conta e as permissões do outro papel. Cancelar a exclusão preserva tudo. |
| CA-08 | Funcionário com todas as permissões tenta usar o seletor ou desativar o dono. Gestor limitado tenta delegar permissão ausente | Servidor recusa inclusive chamadas diretas. Nenhuma alteração indevida. |
| CA-09 | Proprietário escolhe Técnico sem ter esse papel atribuído | Mesmos recursos permitidos ao técnico equivalente. Operação permitida salva de verdade, com ator e modo corretos. Ação proibida falha inclusive por URL e Livewire. |
| CA-10 | Perfil sem módulos, alterado, inativado ou excluído em outra sessão | Atualização segura, sem dados indevidos ou ampliação automática. Retorno ao acesso total funciona. |
| CA-11 | Trocar de modo com dados pendentes e usar outra aba, outra empresa ou nova sessão | Um único aviso de descarte. Cancelar preserva os dados. Nenhum envio antigo é processado com autoridade maior. |
| CA-12 | Tentar aprovar sem autorização técnica vigente ou conceder autorização a si próprio | Negativa em ambos os modos. As demais regras de certificação continuam em vigor. |
| CA-13 | Titular sem papéis convida funcionário e delegado repete a operação | Emissão e aceite respeitam a capacidade do emissor. Quem não tem permissão não convida. Informar o ambiente validado. |
| CA-14 | Conferir no computador, celular e teclado | Seletor acessível, aviso persistente, retorno visível e navegação coerente. Nenhum seletor no portal ou painel SaaS. |

## 8. Entrega ao Codex

Implementar na ordem abaixo para permitir revisão por etapa. Cada etapa deve incluir os testes correspondentes.

1. **Titularidade e convites** — migração aditiva, aceite inicial, identificação das empresas antigas, pendências e recuperação.
2. **Equipe e permissões** — resolução de acesso total, três modelos para novas empresas, gestão dos próprios papéis, proteção do titular e exclusão auditada.
3. **Modo de atuação** — seleção, autorização efetiva, interface, auditoria e regressão dos fluxos existentes.

Entregar a prévia da migração com totais de empresas elegíveis, pendentes, já definidas e ainda sem vínculos. Testar em base controlada antes de aplicar aos dados reais. Não apagar titularidades em reversão automática. Documentar a recuperação da versão anterior e o tratamento de titulares sem papel, que perderiam acesso se apenas o código antigo fosse restaurado.

Executar os testes relevantes em MySQL, a suíte de regressão disponível, Laravel Pint e o build do frontend. Atualizar as seções diretamente afetadas da documentação e apresentar evidências por critério. Indicar explicitamente o que não foi executado.

**Fora do escopo** — transferência de propriedade, múltiplos donos, perfil único obrigatório, permissões individuais adicionais, visualização combinada de perfis, sessão como outro usuário, novo pacote de RBAC, reformulação dos módulos de negócio ou alteração das regras técnicas e documentais.
