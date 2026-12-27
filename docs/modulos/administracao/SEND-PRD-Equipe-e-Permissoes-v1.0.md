# SEND | Proprietário, perfis e modo de atuação

**Operação empresarial · 24/12/2026.** A permissão `templates.manage` de Configurações da empresa foi aposentada com os geradores de exemplo. Preservar atribuições históricas. Convites de funcionários exigem `users.manage` e SMTP verificado da própria empresa. A criação do proprietário permanece independente de e-mail.

[Módulos](../README.md) · [Estado atual](../../planejamento/estado-atual.md) · [Evidências locais](../../evidencias/Equipe-e-perfis/README.md) · [Pendências](../../planejamento/pendencias.md)

**PRD complementar • Equipe e permissões • v1.0 • 21/12/2026**
**Destino** Codex · **Área** CFG-04 e administração SaaS · **Base** DEV-004, DEV-006 e DEV-040

**Primeiro acesso · 24/12/2026.** [Cadastro pelo Super Admin](../../operacao/primeiro-deploy.md) · [Verificações locais](../../evidencias/Primeiro-acesso/README.md).

**Revisão de 27/12/2026.** O [catálogo](../../../app/Enums/PermissionKey.php) tem 40 permissões vigentes em [oito categorias](../../../app/Filament/Support/PermissionGroups.php). A lista de cada gestor depende do que ele pode delegar. As chaves `service_cases.complete`, `service_cases.cancel`, `templates.manage`, `location_catalog.manage` e `sectors.create` são históricas e ficam fora do catálogo ativo. [Evidências da equipe](../../evidencias/Equipe-e-perfis/README.md) · [Decisões de acesso](../../planejamento/pendencias.md#decisões-prioritárias)

Em **Cadastros**, **Consultar movimentação de equipamentos** (`assets.view_movement`) exige **Gerenciar equipamentos** (`assets.manage`). Permite consultar as etapas por equipamento. O acesso à ficha, aos documentos e ao registro de custódia depende das permissões de origem. O titular em acesso total pode demonstrar o painel. Perfis existentes mantêm as atribuições anteriores. [Verificação](../../evidencias/DEV-011/movimentacao/README.md)

## Critério de aprovação de certificados e laudos

Decisões de 26/12/2026. Aplicam-se RN-ACL-001/002/003/006 e RN-CER-008/009. A empresa escolhe o critério em **Equipe e permissões → Autorizações técnicas**. A escolha vale para o fluxo de emissão e revisão de certificados e laudos individuais.

| Critério | Quem pode aprovar a versão conferida | O que aparece na aba |
|---|---|---|
| Por perfil de acesso | Quem possui **Aprovar certificados** em perfil ativo ou é proprietário em acesso total. Abrange todos os serviços e ambas as classificações. | Orientação e atalho **Gerenciar perfis** para quem pode administrá-los. |
| Por serviço | Além da permissão, cada pessoa, inclusive o proprietário, precisa de autorização vigente para o serviço e a classificação da revisão. | Lista de autorizações, concessão em painel lateral e revogação. |

- **D01–D06.** Novas empresas começam por perfil. Empresas existentes continuam por serviço até a escolha do proprietário. A SEND escolheu por perfil. A aba exige `technical_authorizations.manage` em **Administração e equipe**.
- **D07–D10.** O critério muda a descrição e o alcance de `certificates.approve` em **Certificados**. A troca é exclusiva do proprietário em acesso total. Quem atua sob um perfil usa apenas as permissões desse perfil. O modal informa quantas pessoas têm a permissão e quantas revisões exigirão nova aprovação. Se o impacto mudar, confirmar de novo.
- **D11–D13.** As autorizações anteriores ficam preservadas e voltam a ser consideradas por serviço conforme vigência e revogação. Um mesmo profissional pode elaborar, conferir, aprovar e publicar o próprio documento se reunir os requisitos de cada etapa. Nenhuma delas é automática.
- **D14–D16.** A troca registra auditoria e devolve as versões aprovadas ainda sem publicação a **Para aprovar**, preservando a conferência, o PDF candidato e o histórico. Solicitações de publicação anteriores não podem concluir. A publicação revalida a permissão do aprovador e o critério da aprovação. Nada muda nos documentos publicados.

[Verificação local](../../evidencias/Equipe-e-perfis/criterio-aprovacao.md)

## Certificados · 27/12/2026

[Imprimir etiquetas de calibração](../certificados/etiqueta-de-calibracao.md) (`certificates.print_label`) permite gerar a prova para uma revisão publicada elegível. O titular define quais perfis recebem a permissão.

Na importação inicial, o operador pode transcrever a próxima calibração e solicitar avisos por e-mail e WhatsApp. Pedir novo envio exige `certificates.publish` em **Certificados**. O atalho de equipamento requer `assets.manage` em **Cadastros**. Em **Configurações da empresa**, `message_templates.manage` permite editar ou restaurar os modelos comuns aos dois canais para propostas e avisos do portal. Nenhuma atribuição nova.

Na categoria **Certificados**, [Importar certificados já emitidos](../certificados/SEND-PRD-Importacao-de-Certificados-v1.0.md) (`certificates.import_existing`) permite reservar a URL, baixar o QR antes do anexo, cadastrar originais e definir a entrega inicial. Após a importação, a autorização para consultar o certificado permite baixar o QR da revisão em **Ver acervo**. [Transferir elaboração de certificados e laudos](../atendimento/SEND-PRD-Atendimento-Execucao-Certificados-v1.0.md#matriz-de-acesso) (`certificates.assign`) permite redistribuir rascunhos. A edição e a aprovação continuam sujeitas às suas próprias autorizações.

## Atualização de 22/12/2026 · Permissões por etapa

Em **Perfis**, as permissões globais de encerramento foram retiradas. As atribuições anteriores permanecem registradas sem conceder ações. Em **Solicitações**, selecionar **Consultar solicitações de clientes** e **Cancelar solicitações de clientes** (`customer_requests.cancel`) para permitir o cancelamento justificado de rascunhos. A nova permissão não é atribuída automaticamente aos perfis. Na ficha, é preciso também devolver os equipamentos pendentes e ainda não ter proposta ou OS. Gerenciar permite editar e encaminhar. **Iniciar proposta** exige consultar e converter em **Solicitações** e elaborar em **Propostas comerciais**. A edição comercial fica disponível após a criação do rascunho conforme o perfil. Em **Cadastros**, gerenciar clientes (`customers.manage`) permite consultar os dados do cliente no painel lateral da ficha e abrir o cadastro em outra aba. **Ordens de serviço** mantém o cancelamento da OS. O proprietário em atuação segue o perfil selecionado. [Regras por etapa](../atendimento/SEND-PRD-Atendimento-Centralizado-v1.0.md#atd-06--referências-que-a-tela-deve-distinguir)

**Prazos por serviço · 23/12/2026.** Em **Cadastros**, `services.manage` permite configurar o prazo no catálogo. Em **Recebimento e execução**, `executions.record` permite ajustar a próxima intervenção nas execuções autorizadas. Para serviços sem documento, a conclusão do item pelo técnico autorizado confirma o prazo informado. A confirmação de certificados e laudos permanece vinculada à publicação. A implementação reaproveita as permissões existentes e preserva as atribuições dos perfis.

## 1. Resultado esperado

O Super Admin cadastra a empresa e seu único proprietário. O titular recebe a senha temporária diretamente, escolhe uma senha pessoal, configura os perfis e cadastra a equipe. O proprietário pode delegar a gestão de usuários. Mesmo se excluir todos os perfis, continua capaz de administrar a empresa.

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

1. Em **Empresas → Nova empresa**, informar nome e e-mail do proprietário. Exigir e-mail inédito. Preservar as credenciais e os vínculos de contas anteriores.
2. Na mesma transação, criar empresa, identidade e vínculo ativos, titularidade, catálogo de permissões e auditoria. Falha desfaz o conjunto. Dispensar convite e confirmação por e-mail. O operador SaaS permanece fora da equipe.
3. Exibir uma única vez a senha temporária válida por 24 horas. A entrega é direta. A reemissão só vale antes da conclusão e invalida a anterior. Suspender a empresa invalida o primeiro acesso pendente.
4. Ao entrar, definir uma senha pessoal diferente e confirmá-la em até 10 minutos. A autenticação concede **Acesso total** ao proprietário sem atribuição de papel. Registrar a conclusão sem incluir segredos.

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

### Cadastro direto de funcionários · 26/12/2026

Em **Usuários → Novo usuário**, informar nome, e-mail inédito e um perfil inicial. **Gerar acesso** cria a conta, o vínculo da empresa e a atribuição na mesma transação. O cadastro dispensa SMTP, convite e confirmação do e-mail. Revogar os convites pendentes daquele endereço na empresa. Manter a possibilidade de atribuir outros perfis e observar o critério de aprovação da empresa.

- Criar e reemitir exige `users.manage` e `roles.assign` em **Administração e equipe**. Exibir apenas perfis ativos e delegáveis da empresa. Revalidar no servidor, inclusive em atuação restrita. Registrar autoria, atribuição, substituição e conclusão sem segredos.
- A janela exibe a senha temporária uma vez. Entregar diretamente à pessoa correta. A senha vale por 24 horas. Após informá-la em `/app/login`, definir e confirmar uma senha pessoal diferente em até 10 minutos para entrar. A troca consome a credencial sem marcar o e-mail como verificado.
- Reemitir somente antes da troca, em vínculo ativo e exclusivo, sem acesso ao portal, após verificar todos os perfis atuais do funcionário. A substituição invalida a senha anterior e a troca em andamento. Desativar a empresa ou o vínculo invalida a temporária, inclusive após reativação. Na definição de titularidade legada, aguardar a conclusão do primeiro acesso.
- Para vínculo local existente, consultar ou reativar o acesso. Para outra conta elegível, usar **Convites**. Preservar nome, senha e vínculos da conta global e a confidencialidade das demais empresas.

### 4.1 Três perfis de partida

Empresas novas começam sem perfis. Em **Perfis → Importar modelo**, confirmar a inclusão dos modelos ausentes. Todos podem ser renomeados, modificados, desativados ou excluídos. Empresas existentes mantêm inclusive os antigos papéis padrão, com seus nomes e atribuições. Não consolidar nem apagar papéis na migração.

**Importação opcional · 26/12/2026.** [ImportRoleTemplates](../../../app/Actions/Authorization/ImportRoleTemplates.php) exige `roles.manage` e delegação de todas as permissões dos perfis ausentes. Preservar nomes já existentes, inclusive inativos, e todas as atribuições. Registrar cada criação pela ação de salvar perfil. Para cadastrar um funcionário, oferecer **Novo usuário** quando houver perfil ativo delegável.

| Perfil | Permissões iniciais |
|---|---|
| Atendimento | `customers.manage`, `assets.manage`, `customer_requests.view`, `customer_requests.manage`, `asset_custody.record`. |
| Comercial | `customer_requests.view`, `customer_requests.convert`, `customers.manage`, `proposals.manage`, `proposals.share`, `proposals.delivery_history`, `proposals.record_decision`, `work_orders.manage`, `work_orders.release`, `work_orders.reconcile`. |
| Laboratório | `assets.manage`, `executions.record`, `certificates.draft`. |

O perfil Comercial mantém o conjunto anterior, inclusive liberação de OS. O titular gerencia a equipe e pode ajustar as concessões. Nenhum modelo atribui aprovação técnica. A inicialização por convite de empresa legada mantém Administrativo, Comercial e Técnico.

### 4.2 Edição, atribuição e exclusão

- **Novo perfil** e **Editar perfil** mostram nome, situação e permissões. A descrição livre do perfil fica oculta. Preservar os textos anteriores em `roles.description`. As descrições das permissões continuam visíveis e pesquisáveis. [Revisão dos campos](../../evidencias/UX-campos/README.md)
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
| `ListTenants`, `SaveTenant`, `DefineTenantOwner`, `OwnerFirstAccess` | Cadastro direto do titular, emissão, reemissão e troca de senha inicial. Convites continuam disponíveis para legado e recuperação. |
| `TenantRoleSeeder`, `PermissionKey` | Manter o seeder para os convites antigos e oferecer os três modelos sob confirmação. Verificar se rotinas de demonstração e testes dependem dos sete modelos antigos. Manter dados específicos de teste fora do provisionamento real. |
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

A aba **Convites** mantém a alternativa por e-mail. [ManageEmployeeAccess](../../../app/Actions/Authorization/ManageEmployeeAccess.php) exige empresa ativa, `users.manage` e SMTP verificado da empresa. O link vale por 30 minutos. Uma conta existente exige a senha atual no aceite. Atribuir os perfis depois do aceite. Falha no envio revoga o convite e registra o evento.

Antes do piloto, validar entrega, aceite, revogação, expiração e reenvio em caixa controlada. O convite inicial de empresas legadas usa o fluxo administrativo da plataforma. O [convite para o portal do cliente](../../../app/Actions/Portal/ManageCustomerPortal.php) é separado e a entrega externa continua pendente.

## 7. Critérios de aceite

| ID | Cenário | Evidência esperada |
|---|---|---|
| CA-01 | Criar empresa com titular e trocar a senha temporária | Um proprietário ativo em acesso total, sem perfis. Importar os três modelos duas vezes resulta em três perfis editáveis sem atribuição automática. |
| CA-02 | Disputar dois aceites, repetir convite ou tentar usar vínculo de outra empresa | Apenas um titular. Rejeições sem gravação parcial. A FK composta rejeita referência cruzada no MySQL. |
| CA-03 | Migrar empresa com aceite inicial válido e convite de recuperação posterior | O destinatário inicial ativo torna-se titular. Papéis e atribuições permanecem idênticos. Segunda execução não altera resultados. |
| CA-04 | Migrar dados ausentes, ambíguos ou inativos | Sem promoção automática. Super Admin resolve uma única vez, com registro de autoria e motivo. |
| CA-05 | Renomear ou excluir Atendimento e depois recuperar acesso | Não há dependência de nome, restauração dos modelos excluídos ou transferência da propriedade. |
| CA-06 | Titular atribui e revoga os próprios papéis, edita um papel que possui e exclui todos os perfis | Acesso total permanece, com possibilidade de recriar perfis. Histórico preservado. |
| CA-07 | Usuário com dois papéis perde um por exclusão confirmada | Mantém a conta e as permissões do outro papel. Cancelar a exclusão preserva tudo. |
| CA-08 | Funcionário com todas as permissões tenta usar o seletor ou desativar o dono. Gestor limitado tenta delegar permissão ausente | Servidor recusa inclusive chamadas diretas. Nenhuma alteração indevida. |
| CA-09 | Proprietário escolhe Técnico sem ter esse papel atribuído | Mesmos recursos permitidos ao técnico equivalente. Operação permitida salva de verdade, com ator e modo corretos. Ação proibida falha inclusive por URL e Livewire. |
| CA-10 | Perfil sem módulos, alterado, inativado ou excluído em outra sessão | Atualização segura, sem dados indevidos ou ampliação automática. Retorno ao acesso total funciona. |
| CA-11 | Trocar de modo com dados pendentes e usar outra aba, outra empresa ou nova sessão | Um único aviso de descarte. Cancelar preserva os dados. Nenhum envio antigo é processado com autoridade maior. |
| CA-12 | Aprovar com e sem permissão, alternar o critério e tentar autoconcessão por serviço | Exigir permissão nos dois critérios. Por serviço, exigir também autorização vigente e impedir autoconcessão. Por perfil, aceitar ambas as classificações sem cadastro adicional. Exigir nova aprovação das revisões afetadas pela troca. |
| CA-13 | Titular sem papéis convida funcionário e delegado repete a operação | Emissão e aceite respeitam a capacidade do emissor. Quem não tem permissão não convida. Informar o ambiente validado. |
| CA-14 | Conferir no computador, celular e teclado | Seletor acessível, aviso persistente, retorno visível e navegação coerente. Nenhum seletor no portal ou painel SaaS. |
| CA-15 | Cadastrar funcionário sem SMTP e abrir o painel | Vínculo e perfil gravados juntos. Mostrar a senha uma vez. Exigir senha pessoal antes da sessão. |
| CA-16 | Reemitir ou interromper o primeiro acesso e tentar usar conta compartilhada | Recusar senha e sessão intermediária anteriores. Nenhuma troca da senha de conta existente ou de outra empresa. |

## 8. Entrega ao Codex

Implementar na ordem abaixo para permitir revisão por etapa. Cada etapa deve incluir os testes correspondentes.

1. **Titularidade e convites** — migração aditiva, aceite inicial, identificação das empresas antigas, pendências e recuperação.
2. **Equipe e permissões** — resolução de acesso total, três modelos opcionais, gestão dos próprios papéis, proteção do titular e exclusão auditada.
3. **Modo de atuação** — seleção, autorização efetiva, interface, auditoria e regressão dos fluxos existentes.

Entregar a prévia da migração com totais de empresas elegíveis, pendentes, já definidas e ainda sem vínculos. Testar em base controlada antes de aplicar aos dados reais. Não apagar titularidades em reversão automática. Documentar a recuperação da versão anterior e o tratamento de titulares sem papel, que perderiam acesso se apenas o código antigo fosse restaurado.

Executar os testes relevantes em MySQL, a suíte de regressão disponível, Laravel Pint e o build do frontend. Atualizar as seções diretamente afetadas da documentação e apresentar evidências por critério. Indicar explicitamente o que não foi executado.

**Fora do escopo** — transferência de propriedade, múltiplos donos, perfil único obrigatório, permissões individuais adicionais, visualização combinada de perfis, sessão como outro usuário, novo pacote de RBAC, reformulação dos módulos de negócio ou alteração das regras técnicas e documentais.
