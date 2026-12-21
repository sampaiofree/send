# Arquitetura Laravel — Gestão de Serviços de Inspeção e Certificados

**Versão:** 0.3 · **Data:** 17/12/2026 · **Status:** stack aprovada em 17/12/2026; demais decisões conforme ADRs

**Cliente piloto:** SEND Metrologia e Engenharia

**Referências:** PRD v0.1, BRD v0.1 e Modelagem lógica v0.1, nos arquivos originais do projeto.

## 1. Objetivo e limites

Implementar um monólito modular em PHP/Laravel, multiempresa, com foco na emissão e disponibilização segura de certificados. A arquitetura não altera o escopo funcional aprovado. Cálculos metrológicos, gestão de padrões, offline, múltiplas contas por cliente, assinaturas comerciais SaaS e automações de vencimento permanecem fora do MVP. O sistema não substitui a validação técnica do laboratório.

Este documento é uma especificação arquitetural. O estado da instalação está registrado na seção 2.2. Se houver repositório iniciado, conferir `composer.json`, `composer.lock`, migrations, estrutura de frontend e testes antes de instalar pacotes ou mudar a arquitetura. Não substituir a stack já instalada sem decisão explícita. Os nomes de classes são propostas, não classes existentes.

## 2. Decisões de tecnologia

| Componente | Stack aprovada / candidatos | Motivo / limite |
|---|---|---|
| PHP | 8.5.x (aprovado) | Mesma série em desenvolvimento, CI, workers e produção; usar patch atualizado e validar a plataforma real |
| Laravel | 13.x | Versão estável documentada; fixar major e versionar lockfile |
| Banco | MySQL 8.4 LTS, InnoDB | Banco compartilhado e integridade por chaves compostas; mesma versão nos testes de integração |
| Painel interno | Filament 5.x | Resources para CRUD e páginas específicas para operações |
| Frontend | Livewire 4.x, Blade, Alpine e Tailwind CSS 4.x | Não adicionar React/Vue/Inertia em paralelo sem necessidade |
| Portal | Blade + Livewire, layout próprio | Experiência simples, sem funções administrativas |
| RBAC | Laravel Gates/Policies + RBAC relacional da modelagem | Uma única fonte de permissões; ver ADR-02 |
| Filas/cache | Redis; Laravel Queue | PDF/ZIP e tarefas longas; sem fila para CRUD comum |
| PDF | Spatie Browsershot 5.x + Chromium, atrás de `PdfRenderer` (candidato) | Validar ambiente, fontes, paginação e geração reprodutível antes de consolidar; a série 4.x foi bloqueada por avisos de segurança do Composer |
| QR | `endroid/qr-code` (candidato) | QR local, sem envio de dados a serviço externo; a seleção da biblioteca de emissão pertence à DEV-008 |
| PDF importado | `setasign/fpdi` (candidato) | Apenas documentos compatíveis e não assinados; não modificar assinados |
| Storage | Laravel Filesystem, disco privado local em dev e S3 compatível em produção | Sem acesso público ao bucket |
| Auditoria | `activity_logs` estruturado + eventos de domínio | Não depender de observer genérico para fatos técnicos |
| Qualidade | Pest ou PHPUnit (escolher o já instalado), Laravel Pint | Não duplicar frameworks de testes |
| Dependências frontend | Vite, npm e lockfile | Build estático em produção; dev server apenas em desenvolvimento |

As versões exatas são fixadas nos lockfiles do Composer e npm na DEV-002. Evitar bibliotecas redundantes e plugins de tenancy com modelos de segurança conflitantes.

### 2.1 PHP 8.5 — validação de compatibilidade (17/12/2026)

O PHP 8.5 substitui a referência anterior ao PHP 8.4 por decisão aprovada do desenvolvedor. O mínimo aceito pelo Laravel 13 não define a versão deste projeto. Na DEV-002, alinhar a restrição de PHP do `composer.json` a `~8.5.0` e, se mantida a configuração `config.platform.php`, usar `8.5.0` como versão mínima de resolução. Verificar sempre a versão e as extensões efetivamente disponíveis com `composer check-platform-reqs`. É proibido usar `--ignore-platform-reqs`, `--ignore-platform-req` ou simular extensões ausentes para resolver incompatibilidades. Manter também o bloqueio de dependências com avisos de segurança.

**Registro histórico:** as verificações abaixo foram relatadas em um ambiente anterior. Na DEV-001, o repositório SEND não continha aplicação ou lockfiles. Os resultados históricos não representam a suíte ou a instalação atual.

| Verificação relatada anteriormente | Resultado histórico |
|---|---|
| Herd local: PHP CLI e binário PHP-FPM 8.5.1; Composer 2.11.2; Node 22.21.1 | Disponíveis |
| `composer validate --no-check-publish` e `composer check-platform-reqs --lock`, com e sem `--no-dev` | Relatados como aprovados para o lockfile anterior |
| `composer prohibits php 8.5.1 --locked` | Nenhum pacote bloqueia a versão 8.5.1 |
| Extensões no PHP CLI e no binário PHP-FPM do Herd | Extensões de Laravel e de PDF/ZIP, `pdo_mysql`, `pdo_sqlite`, `intl`, `gd`, `redis` presentes; `pcntl` e OPcache disponíveis no CLI |
| Suíte anterior com PHPUnit 11.5.58 e SQLite em memória | 22 testes, 292 asserções, sem falhas |
| Simulação do Composer em cópia temporária, com PHP 8.5.0, Laravel 13, Tinker 3, PHPUnit 12 e sem Sail | Resolução bem-sucedida: Laravel 13.48.0, Filament 5.12.6, Livewire 4.4.13, Tinker 3.2.0 e PHPUnit 12.5.50 |
| Simulação conjunta dos candidatos de PDF e storage com a stack alvo | Browsershot 4.x bloqueado por avisos de segurança; Browsershot 5.5.5, FPDI 2.6.12 e Flysystem AWS S3 3.35.3 resolvidos sem ignorar requisitos ou avisos |

As simulações históricas indicaram viabilidade da resolução. A DEV-002 inicializa o projeto Laravel 13 e substitui a referência ao lockfile anterior de Laravel 12. A prova de renderização real do Browsershot, com Node, Puppeteer, Chromium, fontes e QR, pertence à DEV-008. O ambiente de produção será definido posteriormente, conforme orientação do desenvolvedor; a validação do destino fica para a etapa de implantação.

### 2.2 Baseline DEV-002 (17/12/2026)

Instalação nova sobre o repositório Git existente. PHP Herd 8.5.1 (CLI e FPM), Composer 2.11.2, Laravel 13.48.0, Filament 5.12.6, Livewire 4.4.13, Tailwind CSS 4.3.5, Vite 8.4.4, PHPUnit 12.5.50 e Pint 1.33.0. Node 22.21.1 e npm 10.9.4.

MySQL 8.4.13/InnoDB em Docker, porta local 3307, com bancos e usuários distintos `send_dev` e `send_test`. Redis 8.4.10 dedicado ao SEND na porta local 6380. O MariaDB e o Redis existentes nas portas 3306 e 6379 foram preservados. O servidor web permanece no Herd, em http://send.test. Os lockfiles são a referência das versões efetivamente resolvidas.

A DEV-002 validou o Composer com e sem dependências de desenvolvimento, auditou dependências, executou o build Vite, Pint e três testes (sete asserções), incluindo conexão ao MySQL real. O pipeline CI está configurado e aguarda execução no GitHub. Os bancos estão vazios e não houve execução das migrations. A instalação das dependências Filament/Livewire precede a implementação de painéis e identidade nas tarefas correspondentes. A prova técnica de PDF e QR permanece na DEV-008.

A revisão do patch PHP no Herd deverá respeitar a utilização compartilhada por outros projetos. O servidor de produção continua pendente de validação.

## 3. Topologia

```mermaid
flowchart TB
  SaaS[Administração SaaS] --> Laravel
  Staff[Painel empresarial responsivo] --> Laravel
  Portal[Portal do cliente] --> Laravel
  QR[Validação pública por token] --> Laravel
  subgraph Laravel[Aplicação Laravel única]
    Auth[Autenticação e contexto]
    Policies[Policies e RBAC]
    Actions[Actions e serviços de domínio]
    Models[Eloquent e consultas]
    Auth --> Policies --> Actions --> Models
  end
  Models --> DB[(MySQL compartilhado)]
  Actions --> Store[(Storage privado)]
  Actions --> Queue[Redis / Queue]
  Queue --> Worker[Worker Laravel: PDF e ZIP]
  Worker --> DB
  Worker --> Store
```

Uma aplicação, um repositório, um deploy web e processos de worker separados. Não introduzir microserviços, API REST genérica, CQRS, event sourcing, Kubernetes ou repositórios que apenas embrulham o Eloquent.

## 4. Organização das pastas

```text
app/
  Actions/
    Customers/
    Assets/
    Proposals/
    WorkOrders/
    Executions/
    Discrepancies/
    Certificates/
    Portal/
  Models/
  Enums/
  Policies/
  Services/
    Tenancy/
    Authorization/
    Numbering/
    Documents/
    Specifications/
    DueDates/
    Audit/
  Data/                       # DTOs somente quando úteis
  Events/
  Listeners/
  Jobs/
  Http/
    Controllers/Portal/
    Controllers/Public/
    Middleware/
    Requests/
  Filament/
    Admin/                    # administração global
    App/                      # gestão da empresa
  Livewire/Portal/
  Providers/Filament/
config/
  certificates.php
  filesystems.php
  queue.php
  tenancy.php
resources/
  views/
    portal/
    public/
    documents/
      proposals/
      work-orders/
      certificates/pressure-gauge/v1/
  css/
  js/
routes/
  web.php
  console.php
  portal.php                  # registrado explicitamente
  public.php                  # registrado explicitamente
database/
  migrations/
  factories/
  seeders/
tests/
  Unit/
  Feature/
    Tenancy/
    Authorization/
    Customers/
    Assets/
    Proposals/
    WorkOrders/
    Executions/
    Certificates/
    Portal/
    Concurrency/
```

Manter `app/Models`, `app/Policies` e demais convenções do Laravel. Não criar namespaces extras só para aplicar DDD. Um domínio pode ganhar subpastas quando crescer. Resources do Filament utilizam a estrutura que a versão instalada gera.

## 5. Responsabilidades das camadas

| Camada | Responsabilidade | Não deve fazer |
|---|---|---|
| Resource/Page/Controller | Interação, autorização inicial, validação de entrada e chamada de Action | Implementar workflow documental ou regras de aprovação |
| Form Request / schema Filament | Validar formato, campos permitidos e mensagens | Ser a única proteção de domínio |
| Policy/Gate | Autorizar ator, contexto, registro e operação | Alterar estado |
| Action | Caso de uso com invariantes, autorização de domínio e transação quando necessária | Renderizar interface ou manter estado de sessão |
| Model | Relacionamentos, casts, scopes, comportamento local simples | Concentrar fluxos de múltiplos agregados em observers |
| Service | Capacidade reutilizada: numeração, schema, PDF, hash, storage | Tornar-se classe genérica com dezenas de responsabilidades |
| Job | Executar trabalho assíncrono idempotente com contexto explícito | Presumir usuário/tenant de sessão |
| Event | Fato ocorrido após commit para efeitos secundários | Ser única garantia de auditoria ou integridade |

CRUD simples pode usar Resource + Policy + validação e serviço de contexto. Para operações críticas, usar Actions explícitas como `ReleaseWorkOrder`, `RegisterExecutionItem`, `ReconcileDiscrepancy`, `SubmitCertificateRevision`, `ApproveCertificateRevision` e `PublishCertificateRevision`. Não criar Action vazia para cada leitura. Transações pertencem ao caso de uso, não ao componente visual.

## 6. Multiempresa (ADR-01)

- A identidade global (`users`) é separada de `tenant_user` e `customer_portal_users`. O mesmo usuário pode possuir vínculos diferentes, mas a sessão opera em um contexto específico e autorizado.
- Resolver contexto a partir do tenant na rota/sessão e verificar vínculo ativo a cada requisição, inclusive atualizações Livewire. Painel Filament implementa `canAccessPanel`, listagem de tenants e `canAccessTenant`, conforme versão instalada. A interface do Filament não é a única fronteira de segurança.
- `TenantContext` guarda tenant e ator/vínculo em serviço de ciclo de vida delimitado (scoped). Não guardar contexto em propriedade estática global. Falhar fechado quando não houver contexto operacional válido.
- Trait `BelongsToTenant`: escopo de leitura obrigatório e associação do `tenant_id` no servidor em operações ordinárias. Rejeitar alteração/mismatch de tenant; não aceitar esse campo via mass assignment. Exceções globais explícitas (catálogo, identidade, administração SaaS e projeção QR).
- Relações Eloquent, queries diretas, joins, agregações, imports, search, validação `exists/unique` e route binding precisam ter contexto explícito. Escopo Eloquent não protege automaticamente SQL bruto nem validação de IDs.
- Preservar FKs compostas `(tenant_id, foreign_id)` e, onde necessário, `(tenant_id, customer_id, foreign_id)` conforme modelagem. Não remover constraints para contornar falhas de seed/teste. O isolamento de dados é defesa em profundidade, não mera convenção.
- Dados do portal exigem `tenant_id` **e** `customer_id` do vínculo autenticado, além de status permitido. Funcionário e cliente não compartilham autoridade apenas porque têm o mesmo usuário global.
- Prefixar chaves de cache com tenant e, se aplicável, cliente e ator. Arquivos privados com prefixo do tenant; o prefixo não autoriza download.
- Jobs carregam IDs de contexto, IDs do recurso e versão esperada, reestabelecem e limpam contexto em `finally`; não serializar modelos com relações sensíveis para confiar em restauração automática. Revalidar as permissões/estado necessários antes de efeitos sensíveis; se acesso for revogado, falhar sem publicar.
- Comandos administrativos exigem tenant explícito ou iteração controlada por tenant; sem modo global implícito. Exceções de consulta pública usam serviço de projeção próprio, não `withoutGlobalScopes()` disperso.

**Teste obrigatório:** dois tenants com códigos iguais; tentar acesso cruzado em listagem, filtros, select, URL, Livewire, ação, upload/download, exportação, fila, cache e FKs. Testar worker atendendo A e B consecutivamente.

### 6.1 Fundação implementada na DEV-003

O contexto interno é resolvido por `ResolveTenantContext` a partir do slug de tenant na rota e do usuário autenticado, consultando em MySQL um vínculo ativo, com usuário e empresa ativos. A rota é uma seleção de contexto; o `tenant_id` da entrada não define sua autoridade. A resolução ocorre antes do model binding. A ausência de um contexto válido nega acesso. O provider de autenticação exclui identidades desativadas, inclusive na recuperação de sessões e tokens remember-me.

- `TenantContext` é registrado como serviço scoped. `ResetTenantContext` limpa antes e após cada requisição, inclusive em falhas. O contexto não admite alternar para outro vínculo durante a mesma requisição. `ResolveTenantContext` é middleware persistente do Livewire e revalida a autorização da página original na atualização.
- `TenantMembership` mapeia `tenant_user`. Identidades e vínculos são a exceção explícita para resolver o contexto antes de existir um tenant ativo. Consultas de autorização usam o escopo `authorizedFor`; as colunas de identidade do vínculo são protegidas na atribuição em massa. A administração de vínculos permanece em tarefa posterior.
- `BelongsToTenant` aplica escopo Eloquent obrigatório, associa o tenant no servidor e protege gravações, refresh e restauração de instâncias. `TenantBuilder` protege operações ordinárias em lote; operações como upsert e truncate são recusadas. Código que acesse SQL bruto, joins ou o query builder diretamente deve validar explicitamente o pertencimento e as FKs, conforme ADR-01. Jobs futuros recebem IDs e restabelecem o contexto em vez de serializar models.
- Os contratos Filament `FilamentUser`, `HasTenants` e `HasName` estão preparados. O painel empresarial usa ID `app`, `tenant(Tenant::class, slugAttribute: 'slug')` e `tenantMiddleware([ResolveTenantContext::class], isPersistent: true)`. O painel global usará ID `admin`. As permissões operacionais detalhadas serão implementadas na DEV-004 e os painéis nas suas tarefas próprias. A flag `is_platform_admin` concede acesso ao painel global quando a conta está ativa; o contexto empresarial requer vínculo ativo como qualquer funcionário.
- A chave candidata única `tenant_user(tenant_id,id)` e a unicidade `tenant_user(tenant_id,user_id)` foram verificadas no MySQL 8.4 real. As FKs de relações futuras deverão referenciar a chave composta aplicável. Não há migrations documentais nesta etapa.

Validação local da DEV-003: MySQL 8.4.13, seis migrations aplicadas exclusivamente no banco de testes (incluindo as três do scaffold), suíte completa com 24 testes e 112 asserções aprovados, Pint e build Vite aprovados. A prova de FK composta utilizou uma tabela descartável de teste criada e removida no banco dedicado. Nenhuma tabela foi criada no banco de desenvolvimento.

G01 ratificado para a fundação: monólito modular, isolamento pelo ADR-01, RBAC próprio pelo ADR-02 e stack conforme ADR-07/08. A questão dos laudos multiativos permanece pendente até a etapa documental, antes das respectivas migrations.

## 7. Autorização (ADR-02)

A modelagem prevê `roles`, `permissions`, `role_permission`, `tenant_user_role`. A decisão aprovada em 17/12/2026 é preservar essas tabelas e aplicar RBAC por meio de um `PermissionResolver` pequeno e Laravel Gates/Policies, em vez de manter essas tabelas e as do Spatie simultaneamente. O Spatie laravel-permission com teams é uma alternativa madura, mas adotá-lo exigiria mapear seu esquema e validar constraints/vínculos do BRD antes das migrations. Se o projeto já o utiliza, avaliar a adaptação antes de trocar. Não criar duas fontes de verdade.

Catálogo de permissões globais estáveis (ex.: `work_orders.release`, `executions.record`, `certificates.approve`, `certificates.publish`, `certificates.cancel`, `customers.manage`). Papéis e atribuições são por tenant e configuráveis. Permissões de plataforma ficam em domínio separado. Proibir escalonamento de privilégios por edição do próprio papel quando não autorizado. Não usar `Gate::before` para transformar um administrador SaaS em signatário de todas as empresas.

Policies verificam vínculo ativo + contexto + permissão + propriedade/estado do recurso. Actions verificam adicionalmente pré-condições do negócio em transação. A aprovação verifica `technical_authorizations` por serviço, classificação, vigência e escopo validado; papel não equivale a competência técnica. Acesso excepcional do administrador SaaS deve ser autorizado, delimitado e auditado; sem impersonação automática no MVP.

### 7.1 Fundação implementada na DEV-004

- O enum `PermissionKey` define o catálogo operacional e `PermissionSeeder` materializa as chaves. `PermissionResolver` exige contexto, empresa, usuário e vínculo ativos. Funcionários acumulam os papéis ativos. O titular em acesso total recebe o catálogo vigente. Por perfil recebe só as chaves reconhecidas do perfil ativo escolhido na empresa. Perfil inválido nega as operações. A capacidade vigente do emissor de um convite é verificada separadamente da sessão do destinatário.
- Gates operacionais são registrados para as chaves do catálogo, com Policies para papéis e autorizações técnicas. `User::hasPermission()` consulta a permissão RBAC pura, inclusive para a futura interface Filament. Para aprovar, o Gate `certificates.approve` exige adicionalmente o serviço e a classificação efetiva; sem esses argumentos, nega. A permissão de publicação permanece distinta e a DEV-020/021 deverá verificar o conteúdo, aprovação, pendências e demais invariantes documentais.
- `SaveRole`, `ManageRoleAssignment` e `DeleteRole` revalidam as Policies em transação serializada por empresa. Exigem `roles.manage` para perfis e `roles.assign` para atribuições. A delegação considera os poderes atuais e pretendidos. Só o titular em acesso total altera seus papéis ou edita perfil próprio. A exclusão individual ou em lote usa as mesmas permissões de **Administração e equipe**, inclusive `roles.assign` quando há atribuições. A confirmação vincula a seleção exata, nomes, situação, atribuições, permissões e impacto conjunto. A transação revalida todo o lote, retira apenas as associações dos perfis excluídos e registra um evento `role.deleted` por perfil. Qualquer impedimento cancela a operação inteira (RN-ACL-006, RN-AUD-001/008, CA-06/07 de Equipe e permissões).
- `TenantRoleSeeder` inicializa Administrativo, Comercial e Técnico no primeiro aceite. O titular dispensa atribuições. Perfis personalizados, nomes e atribuições de empresas antigas são preservados.
- `TenantContext` resolve a seleção por vínculo na sessão. A troca via POST é exclusiva do titular ativo e invalida formulários Livewire anteriores por versão. Eventos registram o ator real, modo e perfil. Publicação e envio de propostas levam o perfil à fila para revalidação sem sessão. O lote mantém a seleção inclusive na recuperação de entregas.
- `TechnicalAuthorizationResolver` verifica o vínculo, serviço do mesmo tenant, classificação, datas inclusivas no fuso civil do tenant e ausência de revogação. `ManageTechnicalAuthorization` exige autorização operacional específica, vínculo destinatário ativo, serviço referenciado, e atribui o concedente do contexto no servidor. A autoconcessão é recusada como proteção contra escalonamento. A revogação é preservada no registro, sem reativação ou alteração do conteúdo concedido. Textos livres de restrição exigem avaliação homologada: até PV-03, autorizações com notas de escopo não vazias não geram aprovação automática. A granularidade inicial não constitui homologação da competência técnica.
- **Dependências incrementais:** a DEV-004 cria somente a identidade `services` (ID, tenant, código, nome, timestamps; UQ por tenant/código e tenant/ID). Isso permite a FK composta `technical_authorizations(tenant_id,service_id)` desde sua primeira escrita. A DEV-012 completará a mesma tabela com categoria obrigatória, modalidade, preços, estados, classificações, defaults e compatibilidades conforme seção 6 da modelagem. A DEV-004 não introduz cadastro de serviços reais, UI ou seed de serviço. Se existirem identidades quando a DEV-012 for autorizada, completar os campos obrigatórios por backfill validado antes de impor as novas constraints, preservando IDs e referências. O campo opcional `evidence_file_id` e sua FK composta serão adicionados juntos na DEV-007, depois de `stored_files`; não existe referência de evidência desprotegida nesta versão.
- **DEV-012 implementada:** catálogo com `SaveService` e `SaveServiceCategory` sob a transação de autorização existente, Policies associadas à permissão `services.manage`, auditoria por entidade e FKs compostas. A identidade `services` permanece vinculada às autorizações técnicas. A indicação de acreditação do catálogo usa enum próprio para admitir `not_applicable` sem alterar as classificações da autorização técnica. O catálogo grava defaults importados sem template nativo; a aprovação de certificado continua obrigatória.
- A auditoria persistente das alterações de papéis, atribuições e autorizações técnicas será integrada às Actions na DEV-007, na mesma transação, antes de expor operações administrativas reais. As futuras telas Filament devem chamar as Actions, Policies e Gates, sem CRUD genérico de pivôs ou grants. Não há superfícies públicas/administrativas de mutação nesta entrega.

Validação DEV-004 local: três migrations incrementais aplicadas em MySQL 8.4.13 exclusivamente no banco de testes. A suíte completa passou com 43 testes e 223 asserções; Pint e build Vite passaram. O banco de desenvolvimento permanece vazio. PV-03, o armazenamento de evidências, a auditoria persistente e a integração com os fluxos documentais permanecem nas respectivas etapas.

### 7.2 Permissões de novos módulos e funcionalidades

Aplicam-se ADR-02, RN-TEN-002/003, RN-ACL-001/002/006 e EQ-01 a EQ-07. Ao projetar uma ação empresarial, verifique se uma permissão existente cobre o mesmo poder de decisão. Quando a ação precisar de delegação independente, registre uma chave própria. Documente a decisão junto à funcionalidade.

1. **Catálogo.** Em [PermissionKey](../app/Enums/PermissionKey.php), defina uma chave estável, um rótulo com verbo de ação e uma descrição em português que explique o efeito, os limites e eventuais pré-requisitos. Inclua a execução de `PermissionSeeder` no procedimento de atualização do catálogo. Ele materializa as chaves ausentes sem concedê-las aos perfis.
2. **Categoria.** Em [PermissionGroups](../app/Filament/Support/PermissionGroups.php), inclua cada chave exatamente uma vez. Escolha a categoria pela tarefa que o administrador procura ao montar o perfil. Por exemplo, compartilhar uma proposta fica em **Propostas comerciais** e configurar o modelo da mensagem fica em **Configurações da empresa**. Confira o resultado em **Equipe e permissões → Perfis**. A tela agrupa somente chaves delegáveis e omite categorias vazias.
3. **Autorização.** Use o resolvedor, Gates, Policies e Actions existentes. Proteja inclusive URLs diretas, ações Livewire, downloads e filas aplicáveis. O acesso total acompanha o catálogo automaticamente. Em atuação restrita vale apenas o perfil escolhido. Preserve empresa, vínculo, habilitação técnica e demais regras do fluxo. Avalie separadamente os modelos de primeiro provisionamento e mantenha intactos os perfis e atribuições existentes.
4. **Verificação.** Execute `vendor/bin/phpunit tests/Unit/PermissionGroupsTest.php` e os testes de autorização e da funcionalidade. O teste do catálogo identifica rótulos e descrições ausentes, chaves sem categoria e repetições. A revisão funcional confirma a adequação da categoria e do texto. Teste a operação permitida, a recusa sem permissão e o isolamento entre empresas.

| Categoria em Perfis | Tarefas relacionadas |
|---|---|
| Solicitações | Consultar, tratar e converter solicitações de clientes |
| Propostas comerciais | Elaborar, enviar e acompanhar propostas e decisões |
| Ordens de serviço | Planejar, liberar, atribuir, revisar, conciliar e encerrar ordens |
| Recebimento e execução | Registrar custódia, atendimento, execução e evidências |
| Certificados | Elaborar, conferir, aprovar, publicar, revisar e cancelar certificados |
| Cadastros | Manter clientes, equipamentos, tipos, serviços, locais e setores |
| Administração e equipe | Gerir usuários, perfis, autorizações técnicas e consultar auditoria |
| Configurações da empresa | Configurar a empresa, integrações, modelos e numeração |

## 8. Superfícies e experiência de uso

| Superfície | Rota proposta | Acesso |
|---|---|---|
| Administração SaaS | `/admin` | Administradores da plataforma |
| Gestão empresarial | `/app/{tenant}` | Funcionários com vínculo ativo |
| Portal | `/portal/{tenant}` | Conta vinculada ao cliente |
| Validação | `/validar/{token}` | Pública, projeção mínima, rate limit |

Slug de tenant é identificador de navegação, não autorização. Se houver mais de um vínculo de portal para o mesmo usuário no tenant, resolver explicitamente o cliente autorizado; não escolher pelo primeiro registro arbitrariamente. No MVP, apenas uma conta ativa por cliente. Layouts internos em português, nomes de código em inglês.

Usabilidade: listas limpas, filtros de busca, formulários abertos sob demanda (modal/painel lateral para cadastros curtos, página dedicada para documentos e fluxos longos). Endereço principal dentro do cadastro de clientes; permitir adicionar outros endereços/unidades no próprio cadastro, sem obrigar o usuário a operar uma tela de unidades separada. Isso mantém o relacionamento `customer_locations` sem impor complexidade de navegação. Proposta de interface a detalhar no mapa de telas. OS deve mostrar execução real, revisão vigente, divergências e publicação por item. Não esconder tarefas críticas em modais encadeados. Interface do técnico funciona em celular, com feedback de carregamento, mensagens de erro e prevenção de envio duplicado. Não colocar painel complexo de indicadores de vencimentos nesta fase.

### 8.1 Shell implementado na DEV-005

O painel empresarial usa o provider oficial do Filament, login nativo, contexto revalidado a cada requisição com middleware persistente, tema Vite e Inter Variable local. O menu é montado novamente com Gates por contexto; as páginas e ações revalidam acesso no servidor. A demonstração está limitada ao ambiente local/de testes, configuração explícita e tenants fictícios de prefixo reservado. A identidade fictícia para homologação pode ser preparada pelo comando local `send:preview`; ele não é o provisionamento empresarial do SaaS. O mecanismo de provisionamento e recuperação administrativa e o painel SaaS foram implementados na DEV-006, descrita a seguir.

Ver [Mapa de telas e navegação](Mapa_Telas_Navegacao_MVP.md) para os tokens, padrões e evidências aprováveis. As migrations existentes da fundação foram aplicadas no banco de desenvolvimento para permitir login das duas empresas e da conta fictícia; não foram criadas novas migrations ou registros de negócio. A demonstração não grava suas amostras no banco. Validação local da DEV-005: suíte completa com 48 testes e 274 asserções, Pint, Composer e build Vite aprovados. Capturas reais no Chrome (desktop 1440 × 1160; celular emulado 390 × 844), incluindo skeleton nativo em requisição pendente. A homologação técnica e visual foi aprovada em 17/12/2026. A primeira execução remota da CI está pendente.

### 8.2 Administração SaaS e configurações empresariais — DEV-006

- Painéis Filament separados: `/admin` usa guard `platform`, identidade global ativa e Policy de tenant. `/app/{tenant}` exige vínculo empresarial ativo e contexto revalidado. O operador SaaS não recebe vínculo, papel ou autorização técnica automaticamente.
- Cadastro, edição cadastral, ativação e desativação de empresas por Actions transacionais. Identificador de URL imutável após criação. Desativação preserva histórico e vínculos e invalida convites pendentes.
- Primeiro operador global criado pelo comando interativo `send:bootstrap-platform-admin`, uma única vez, sem senha fixa. O registro global de bootstrap é auditado.
- Provisionamento inicial e recuperação administrativa exigem justificativa, confirmação da senha atual do operador e destinatário por e-mail. Convite de 256 bits, hash SHA-256 persistido, validade de 30 minutos, uso único, limite de tentativas. O fragmento da URL evita transmissão em GET; a entrega usa origem configurada e transporte real de e-mail. O destinatário prova posse do convite; identidade existente confirma senha atual, identidade nova define a própria senha. A recuperação restabelece a administração por identidade verificada ou por administrador substituto. A recuperação de senha global é um fluxo distinto. Revogação explícita, novo convite ou desativação invalidam pendências. O aceite inicial grava vínculo, titularidade, três perfis e auditoria na mesma transação. A recuperação mantém o titular e pode delegar acesso por perfil sem restaurar modelos. Nenhum convite cria competência técnica. Para o legado, `DefineTenantOwner` exige aceite inicial inequívoco ou resolução única da pendência com operador SaaS, senha e justificativa.
- Configurações empresariais exigem `company.manage` no tenant ativo. Identidade, contato, endereço, fuso, dados cadastrais de acreditação/responsável e defaults textuais de documentos. Logo depende de armazenamento privado: campo e FK composta serão adicionados juntos na DEV-007. A modelagem mantém a referência prevista. Nenhum upload ou URL de arquivo nesta tarefa.
- Base de auditoria criada para eventos administrativos com FKs existentes, inclusive vínculo de mesmo tenant. A projeção Eloquent é somente leitura e as Actions gravam via append explícito. A tentativa de imposição por trigger MySQL foi rejeitada (erro 1419, privilégio SUPER exigido com binary logging). A configuração do servidor e os privilégios foram preservados. A imutabilidade contra SQL privilegiado fica pendente para a DEV-007 junto da expansão de auditoria; as referências a cliente e portal serão adicionadas com suas tabelas.
- Validação local: 66 testes e 380 asserções no MySQL real; Pint, Composer e build Vite aprovados. [Capturas reais](evidencias/DEV-006/README.md) em desktop e celular. Entrega de e-mail validada por simulação de transporte; entrega externa ainda requer configuração e homologação.


### 8.3 Configurações → Integrações · DEV-INT-01

`IntegrationSettings` e `ManageIntegrations` reutilizam o Gate `company.manage`, `TenantContext`, `AuthorizationTransaction` e `ActivityRecorder`. A credencial usa entrada local sem vínculo com o estado público do Livewire. A edição exige HTTPS. Configuração e auditoria são gravadas juntas. A conexão fica entre duas transações curtas que revalidam o acesso e a versão. Uma trava de 30 s e uma janela móvel de três tentativas em 60 s compartilham o cache Redis por empresa e canal.

`PublicDestination` verifica todos os endereços A e AAAA. A conexão usa um IP validado e o nome DNS original para TLS. O SMTP exclusivo usa Symfony Mailer com autenticação obrigatória, STARTTLS obrigatório ou TLS implícito e 5 s por operação. DNS e SMTP usam processos PHP CLI síncronos via Symfony Process, com entrada por stdin e um prazo total de 20 s incluindo o DNS. O ambiente web precisa de `proc_open` e PHP CLI 8.5 acessível. O POST HTTPS do Chait usa cURL sem proxy nem redirecionamentos, com 3 s para conectar, 5 s no total e resposta de até 16 KiB.

`CHAIT_ALLOWED_HOSTS` recebe nomes DNS exatos da instalação separados por vírgulas. Sem domínio autorizado, o Chait só permite consulta e desativação. O SMTP administrativo da plataforma, os convites, as filas e os fluxos de negócio permanecem independentes. Ver [operação e validações](evidencias/DEV-INT-01/README.md).

### 8.4 Compartilhamento de propostas · DEV-INT-02

`ShareProposal` e `SendProposal` aplicam a Policy de proposta no contexto empresarial. A confirmação compara a prévia, bloqueia a proposta, grava o lote e agenda `DeliverProposal` após o commit. A fila `communications` transporta IDs. O worker usa `WithTenantContext`, revalida as condições, assume a pendência uma única vez e libera as travas do MySQL antes do SMTP ou POST HTTPS. O Chait tem trava adicional por empresa e destino. A recuperação de resultado incerto exige conferência comercial.

A consulta sem sessão `GET /p/{token}` é exclusiva da proposta compartilhada no ambiente autorizado. A origem HTTPS vem da configuração. A projeção mínima resolve o digest, confere titularidade, hashes, prazo e vigência e lê o arquivo original com `PrivateFileContents`. Nunca redirecionar ao storage. A rota de certificados continua sem PDF. Omitir URL, consultas sensíveis, corpos e credenciais no proxy, nos logs e no monitoramento. Ver [operação e recuperação](evidencias/DEV-INT-02/README.md).

## 9. Campos técnicos e templates

- `asset_type_versions` e `certificate_template_versions` preservam schemas com chaves estáveis e tipos permitidos (`text`, decimal, integer, date, enum, boolean, etc.). Especificações e resultados são JSON validados no servidor contra a versão associada.
- Um `SpecificationValidator` interpreta apenas tipos declarativos conhecidos; sem `eval`, PHP, Blade ou JavaScript informado por empresa. Regras de tamanho, faixa e obrigatoriedade; validação cruzada quando prevista no schema. O cadastro permanente valida os valores preenchidos e admite campos ausentes; a completude dos campos técnicos aplicáveis será exigida na conferência e aprovação. Não aceitar campos desconhecidos sem política explícita de migração.
- Resultados metrológicos são dados de entrada da execução (strings decimais com unidade explícita onde necessário). Preservar precisão e representação; não recalcular nem inferir conformidade. Valores comerciais usam decimal/centavos e regra de arredondamento explícita.
- Templates nativos `pressure_gauge_accredited` e `pressure_gauge_non_accredited` mapeiam para views versionadas e allowlist de renderer. Não montar caminho de view com dados recebidos do usuário.
- Padrões utilizados são lista estruturada manual em snapshot técnico. Não criar módulo de padrões neste momento.
- Alteração de schema/template não migra documentos históricos automaticamente. Testes de regressão com fixtures sem dados reais sensíveis. A SEND precisa homologar os dois layouts e campos, inclusive textos e marcas de acreditação (PV-04).

## 10. Propostas, OS e execução (ADR-03)

`CreateProposal` → `IssueProposalRevision` → `RecordProposalDecision` → `CreateWorkOrderFromProposal`; alternativa `CreateDirectWorkOrder` exige autorização e motivo. Revisões e itens planejados não são linhas da execução. Quantidades planejadas podem não identificar individualmente os ativos; registrar ocorrências reais vinculadas quando possível.

`RegisterExecutionItem` permite adicionais, substituições e diferenças de quantidade; sinaliza divergência e registra fato, motivo e evidência aplicável. Não confundir registro com autorização para executar fora de escopo. Recebimento e devolução são eventos por ativo vinculados à solicitação antes do aceite e à OS quando disponível. O planejamento continua independente da custódia. Custódia física em campo é opcional. `ReconcileDiscrepancy` registra evento e nova revisão quando necessário, sem apagar ou reescrever execução anterior. Pendências impeditivas são vinculadas aos itens afetados.

Manter status operacionais, comerciais, técnicos e documentais separados conforme modelo. Encerramento deriva dos itens e disposições válidas, não de um botão que altera `status` arbitrariamente. Não implementar motor de regras genérico nem conciliação comercial de saldo antes de PV-01/02/10. Autorizações técnicas e comerciais são distintas.

## 11. Numeração e concorrência (ADR-04)

`DocumentNumberAllocator` reserva número em transação curta com `SELECT ... FOR UPDATE` (`lockForUpdate`) no contador de `document_sequence_counters`. Chave única por tenant/série/período; contador inicial criado com restrição única e estratégia explícita para corrida de inicialização. Persistir reserva em `document_numbers`, número formatado e snapshot da configuração. Restrições únicas são a última defesa contra duplicatas.

Período anual usa fuso do tenant; contínuo usa chave 0. Revisões mantêm número base. Reservas abandonadas e canceladas não são reutilizadas. Idempotência por identidade/solicitação evita nova reserva em reenvio. Não usar `MAX(number)+1`, contagem de registros ou timestamp como sequência.

Locks de domínio em ordem consistente (OS → item → certificado → revisão; reserva de número em transação própria quando necessário). Deadlocks podem ser repetidos de forma limitada apenas em operações idempotentes; evitar rede, Chromium e uploads em transações longas. Testar simultaneidade com conexões/processos distintos no MySQL, não com SQLite em memória.

**DEV-013 (17/12/2026):** `DocumentNumberAllocator` utiliza a transação de autorização existente para serializar a configuração e as reservas por tenant, seguida da trava da série e do contador. A inicialização de período ocorre sob essas travas, com restrição única no MySQL. Chave de solicitação única no tenant é consultada sob lock antes de alocar e vincula a tentativa à série/origem. Reserva persistida é devolvida nas repetições, inclusive se abandonada ou em período anterior. Configuração e ajuste verificam colisões com números registrados no período aplicável e outras séries ativas. Cada nova reserva verifica novamente a identificação normalizada, com constraint como defesa final. Ajuste de contador audita motivo e período; se a confirmação aberta no navegador pertencer a período anterior, a operação é recusada. A prévia utiliza somente leituras. O fuso civil é consultado da empresa sob lock durante a reserva e registrado no snapshot. Para futuras emissões, a reserva deve estar confirmada por commit antes de uso em PDF, QR ou outros efeitos externos. A transição de atribuição verifica o tipo documental e as futuras identidades aplicarão suas próprias FKs únicas. Revisões usarão a mesma referência da identidade. Numeração real, momento de reserva no fluxo e reclassificação sujeitam-se a G02/PV-09.

**Seleção automática na DEV-013.** A prévia e a primeira reserva usam os mesmos formatos de `NumberingDefaults`. A leitura da tela não grava registros. Para um tipo principal sem sequências, a primeira edição ou reserva cria o padrão sob a trava do tenant. `ConfigureDocumentNumbering` valida as escolhas, o formato e os conflitos, preserva os contadores e audita cada mudança de vínculo em uma transação. A página Filament `NumberingSettings` expõe somente edição e ajuste de contador. O servidor resolve os vínculos por tenant, tipo e finalidade sob trava. Ao salvar de novo ou retornar a um modo de certificados, recupera o vínculo existente, inclusive se estava pausado. Apenas uma finalidade prevista e ainda ausente pode ser inicializada. O ajuste revalida o modo de emissão e o período na confirmação. Se o tipo só tiver sequências legadas sem vínculo, a edição fica bloqueada até a conferência e vinculação inicial explícita pela operação interna. Essa operação é separada dos dados Livewire e não permite substituir vínculos configurados. A aplicação não deduz a finalidade a partir do prefixo ou da chave.

O ponto de entrada para as futuras emissões é `DocumentNumberAllocator::reserveForIssuance`. Recebe ator, tipo e chave idempotente. Para certificados exige ainda `TechnicalClassification` confirmada na execução (RN-SRV-005 e RN-CER-006), inclusive no modo único. A identificação do documento e a aprovação técnica pertencem aos fluxos futuros. A reserva seleciona a sequência dentro da transação, sem receber identificador de sequência do navegador. Configuração ambígua, incompleta ou sequência escolhida inativa bloqueia a nova reserva. A seleção e a classificação ficam no snapshot. Tentativas repetidas recuperam a reserva original antes de consultar a configuração atual. Tipo, origem ou classificação incompatíveis são recusados. Revisões preservam o vínculo original, conforme RN-NUM-004/008. A API interna da DEV-013 mantém a autorização de numeração e o uso de dados fictícios até G02.

## 12. Certificados: publicação e revisão (ADR-05)

```mermaid
stateDiagram-v2
    [*] --> draft
    draft --> awaiting_approval: submeter candidato
    awaiting_approval --> returned: devolver
    returned --> draft: corrigir
    awaiting_approval --> approved: aprovar conteúdo exato
    approved --> draft: invalidar aprovação por alteração
    approved --> published: validar e publicar PDF final
    published --> superseded: publicar nova revisão
    published --> cancelled: cancelamento autorizado
    superseded --> cancelled: conforme regra aplicável
```

O diagrama é resumido; abandono e demais transições seguem BRD e modelagem. `Certificate` é identidade; `CertificateRevision` é versão. A publicação parcial é por documento/ocorrência apta, não por conclusão da OS inteira.

Fluxo técnico:

1. Criar revisão, reservar número/token no momento previsto e congelar snapshots de cliente, ativo, emissor, serviço e resultados. Gerar hash canônico com ordenação explícita de chaves e representação estável de decimais/datas; hash não equivale a assinatura digital.
2. Preparar PDF candidato nativo ou importado (QR antes da assinatura final). Arquivo privado; registrar SHA-256 dos bytes e relação com revisão. Um job de renderização não altera sozinho estado para `published`.
3. Submeter para conferência e aprovação. Registrar hash do conteúdo, hash candidato, autorização e evidências. Mudanças materiais invalidam aprovação. Conferência e assinatura conforme procedimento homologado.
4. Receber ou gerar PDF final permitido pelo fluxo homologado. Verificar que corresponde ao candidato aprovado; assinatura externa exige comprovação da cadeia candidato/final. Não presumir igualdade de hashes após assinatura nem aprovar qualquer PDF enviado posteriormente.
5. `PublishCertificateRevision` revalida escopo, versão esperada, autorização, pendências relevantes e arquivo privado `ready`. Em transação, marcar anterior como substituída, publicar nova, atualizar ponteiro vigente, gravar eventos, prazo e auditoria. Usar constraint de unicidade de revisão vigente conforme modelagem. Falha mantém versão anterior.
6. Publicação repetida para mesma revisão não cria número, PDF ou evento adicional indevido. Cancelar não reativa versão anterior. Alteração cadastral nunca modifica documento histórico.

Não implementar bypass de aprovação. PDF gerado/importado não significa documento publicado. Arquivo assinado não é editado para inserir QR; casos já assinados, históricos e exceções dependem de PV-05. Se não houver procedimento aprovado, manter documento em estado não publicável até tratamento autorizado. O QR verifica status no sistema, não prova criptograficamente que toda cópia apresentada coincide com o original.

## 13. PDF, QR e armazenamento (ADR-06)

`PdfRenderer` recebe DTO congelado, versão do template e token. `BrowsershotPdfRenderer` é implementação candidata. Renderização por worker, rede externa desabilitada ou restrita, sem URLs arbitrárias, sem HTML/PHP de tenant, escape Blade e assets locais confiáveis. Executar Chromium com isolamento e usuário não privilegiado; não desabilitar sandbox indiscriminadamente. Homologar A4, tabelas multipágina, fontes, logotipos, caracteres e legibilidade do QR impresso. Para importação, não presumir suporte de FPDI a todos os formatos; rejeitar arquivo criptografado/ilegível ou encaminhar a tratamento manual.

Arquivos: validar tamanho, extensão e MIME por conteúdo, armazenamento em quarentena quando aplicável, verificação antimalware antes de liberar (motor operacional a definir), nomes aleatórios, metadados de `stored_files`, checksum e prefixo `tenants/{tenant}/...`. Nunca aceitar path arbitrário do cliente. Sem `storage:link` para certificados privados. Downloads por controller/policy com revalidação ou URL temporária curta somente se política aceitar a janela de acesso após revogação; streaming autenticado é padrão conservador. Logs não incluem URLs secretas nem conteúdo técnico completo.

Storage e BD não formam uma transação única. Persistir arquivo imutável, verificar existência/hash e estado antes de publicar; reconciliar órfãos privados e falhas; não regenerar PDF publicado a partir de cadastros atuais. Validar backup e restauração conjunta de BD/arquivos.

`PublicCertificateVerification` consulta token UUIDv4 global e retorna projeção allowlist (emissor, número, revisão, datas e status autorizado). Token de rascunho não mostra autenticidade; sem PDF público, cliente/TAG sensível ou resultados técnicos por padrão até PV-06. Aplicar rate limit, `noindex` e `Cache-Control: no-store` para impedir estado público obsoleto; não expor relações Eloquent/JSON completas. Data de próxima intervenção e autenticidade são conceitos independentes.

## 14. Filas, jobs e eventos

| Job proposto | Idempotência / resultado |
|---|---|
| `RenderCertificateCandidate` | revisão + hash do conteúdo + template; candidato privado |
| `RenderCommercialDocument` | revisão + hash; PDF candidato para emissão formal |
| `BuildCertificateZip` | solicitação + escopo + seleção; ZIP privado de curta retenção |
| `ReconcileDocumentArtifacts` | identificar arquivos órfãos, jobs abandonados e inconsistências; não apagar sem política |

Jobs só são despachados depois do commit (`after_commit`/`afterCommit`). Usar retries/backoff, timeout inferior ao `retry_after` e chaves idempotentes persistentes; locks de fila/cache são auxiliares, não substitutos de constraints e estado. Registrar `failed_jobs`, contexto técnico não sensível e mecanismos de reprocessamento. Operação assíncrona mostra andamento, erro recuperável e botão de tentar novamente quando autorizado. Não prometer publicação automática por retry sem aprovação vigente.

ZIP: limitar quantidade/tamanho, revalidar acesso na geração e no download, não disponibilizar arquivo com certificado revogado/substituído ou agora proibido conforme PV-07. Expirar e limpar temporários com scheduler auditado. Para lotes pequenos, avaliar geração síncrona com limites; evitar carregar todos os PDFs em RAM.

## 15. Vencimentos

`DueDateRecorder` mantém `service_due_records` append-only associado ao ativo + serviço + ocorrência/revisão. `CurrentDueDateQuery` considera data real da execução e política de revisão/cancelamento; não escolher pelo último upload. Ausência de data é situação explícita. Registros distintos por serviço coexistem no mesmo ativo. Preservar periodicidade, fonte e justificativa. Implementar filtros simples; não construir dashboard avançado, disparos ou previsão de receita nesta entrega. Regras de empate/ausência precisam de PV-08.

## 16. Auditoria e segurança

Registrar no mesmo commit da ação crítica o ator (vínculo), tenant, cliente quando aplicável, entidade, ação, motivo, mudanças relevantes, data e correlation ID. Eventos técnicos e aprovações são históricos próprios append-only. Não registrar senha, token de sessão ou conteúdo integral desnecessário. Não permitir edição/exclusão de logs pela UI; isso não garante inviolabilidade perante administrador de infraestrutura. Acesso excepcional global é registrado.

Autenticação com mecanismos do Laravel, proteção CSRF, cookies secure/HttpOnly, rate limits, recuperação de senha e rotação de sessão. MFA recomendado para administradores e signatários; política final a aprovar. Restringir carregamento de conteúdo externo, mass assignment, HTML não confiável e exports. Proteger dados industriais e pessoais; retenção, exclusão legal, backups e transferência de dados precisam de política da empresa. Não usar dados de clientes reais em seeds ou testes.

## 17. Performance e operação

- Paginação no servidor, eager loading nas listas, selecionar colunas necessárias, índices do modelo para tenant/cliente/status/prazo e evitar `N+1` em colunas Filament. Medir consultas e latência antes de cachear dados sensíveis.
- Evitar renderização de formulários complexos junto à listagem; carregamento sob demanda. Debounce na busca e feedback visível em ações lentas; loading não corrige consultas lentas.
- Produção: Nginx + PHP-FPM 8.5.x + MySQL + Redis + workers supervisionados + cron `schedule:run` com PHP 8.5.x; TLS, APP_DEBUG=false, secrets fora do repositório, usuário de banco com menor privilégio. `npm ci && npm run build` durante release; não rodar `npm run dev` em produção.
- Antes de implantar, confirmar no destino a disponibilidade de PHP 8.5.x atualizado no CLI, FPM e processos de fila, incluindo as extensões reais (`ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `mbstring`, `openssl`, `pcre`, `PDO`, `session`, `tokenizer`, `xml`, `intl`, `gd`, `pdo_mysql`, `xmlreader`, `xmlwriter`, `zip` e `redis` para o cliente phpredis; `pcntl` para workers e OPcache para FPM). Verificar `php -v`, `php -m`, a configuração efetiva de FPM e workers, `composer install --no-dev` e `composer check-platform-reqs --no-dev`. Validar também o renderizador PDF selecionado, seus binários e extensões adicionais. Registrar resultados antes do release; a hospedagem ainda não foi validada.
- Pipeline: instalar dependências do lock, lint, testes com MySQL, build, backup pré-migration, migrations revisadas e rollout coordenado; reiniciar workers após deploy. Mudanças destrutivas somente com autorização, backup e plano de restauração. Evitar `migrate:fresh` fora de banco descartável.
- Logs estruturados, métricas de tempo de resposta/fila, alarmes de jobs falhos, storage indisponível e erros de renderização. Definir SLOs depois de medir carga real. Backup criptografado fora do servidor, política de retenção e teste de restauração em ambiente isolado. RPO/RTO a validar com cliente.

## 18. Estratégia de testes

| Suite | Cenários mínimos | Referência |
|---|---|---|
| Tenancy/Authorization | cross-tenant, cross-customer, IDs manipulados, Livewire, jobs e cache, autorização signatário | CA-01/02; RN-TEN/ACL |
| Commercial | proposta sem ativo individual, aprovação manual, OS direta autorizada | CA-03 |
| WorkOrders/Executions | adicionais, substituição, ausência, histórico preservado, campo sem recebimento, conciliação por item | CA-04/05 |
| Certificates | aprovação vinculada a hash, pendência impeditiva, publicação parcial, dois templates, importação, falha de arquivo, revisão imutável | CA-06/07/10 |
| PublicVerification | token correto, rascunho, substituído, cancelado, sem PDF ou dados privados | CA-08 |
| Portal | downloads autorizados, ZIP, revogação entre geração/download, uma conta ativa por cliente | CA-02/09 |
| DueDates | diferentes serviços, ausência de data, importação tardia, cancelamento | CA-11 |
| Concurrency | números simultâneos, publicação concorrente, retry sem duplicar, restrições relacionais | CA-12 |

Unit tests para schemas, enums, numeração formatada, hash canônico e regras puras. Feature tests com factories e MySQL real para policies, constraints e transações; casos negativos obrigatórios. Mocks/fakes para falhas de storage/renderização e jobs, mais integração real com Chromium e arquivos de teste. Testes de layout e leitura de QR, homologação humana dos modelos e fluxo de assinatura. Não usar dados industriais reais. CI deve falhar se os testes de isolamento ou integridade falharem. Não considerar automação de teste equivalente à validação ISO do laboratório.

## 19. ADRs e decisões pendentes

| ADR | Escolha | Situação |
|---|---|---|
| 01 | Monólito modular, contexto tenant + escopos + policies + FKs compostas | Aprovado em 17/12/2026 |
| 02 | RBAC da modelagem com Gates/Policies; avaliar Spatie somente se necessário ou já instalado | Aprovado em 17/12/2026: RBAC próprio com Gates/Policies |
| 03 | Actions explícitas, planejamento separado de execução | Alinhado ao BRD |
| 04 | Numeração transacional e reservas persistidas | Alinhado à modelagem |
| 05 | Snapshots, aprovação por hash e publicação atômica de revisão | Alinhado à modelagem; assinatura pendente |
| 06 | Renderizador de PDF substituível e storage privado | Proposta técnica; validar pacotes/infra |
| 07 | Filament 5/Laravel 13, Livewire 4 e Tailwind 4 | Aprovado em 17/12/2026 |
| 08 | PHP 8.5.x em desenvolvimento, CI, produção e workers, com validação de plataforma real do Composer | Aprovado em 17/12/2026; ambiente local verificado, destino de produção pendente até a implantação |

PV-01 a PV-12 continuam abertos conforme BRD. Antes das migrations, confirmar se um certificado/laudo pode reunir múltiplos ativos, como já sinalizado na modelagem. Antes de publicação oficial, validar assinatura e QR, conteúdo público, modelos acreditados/não acreditados, escopo do signatário e autorização de campo com SEND. Não presumir que conformidade técnica foi homologada.

## 20. Próxima etapa

Mapa de telas e navegação, priorizando um fluxo de ponta a ponta: cliente → proposta ou OS direta → execução → certificado → portal. Validar a experiência antes de transformar cada tabela em um menu ou Resource. Só depois detalhar backlog, migrations e implementação. A implementação incremental segue o planejamento; esta especificação registra as decisões e a situação documentada.

## Referências técnicas consultadas

- PHP — versões suportadas: https://www.php.net/supported-versions.php
- Laravel 13 — requisitos de servidor: https://laravel.com/docs/13.x/deployment
- Laravel 13 — guia de atualização: https://laravel.com/docs/13.x/upgrade

- Laravel 13 — releases: https://laravel.com/docs/13.x/releases
- Laravel 13 — database: https://laravel.com/docs/13.x/database
- Laravel 13 — queues: https://laravel.com/docs/13.x/queues
- Filament 5 — instalação: https://filamentphp.com/docs/5.x/introduction/installation
- Filament 5 — multitenancy: https://filamentphp.com/docs/5.x/users/tenancy
- Spatie — teams permissions (alternativa): https://spatie.be/docs/laravel-permission/v8/basic-usage/teams-permissions

### Registro DEV-007 — armazenamento privado e auditoria

- Disco dedicado `private`, fora da raiz de arquivos servíveis do disco local, com abstração Storage e configuração `PRIVATE_FILESYSTEM_DISK`. S3 requer instalação e configuração futura do adaptador, bucket privado e validação operacional.
- Upload/download autenticados por finalidade e vínculo ativo, UUID de acesso, chave construída no servidor, hash conferido na gravação e na leitura, resposta privada. PNG/JPEG decodificáveis, máximo de 2 MiB para logo e 10 MiB para evidência, limite de 16 milhões de pixels. Tipos adicionais e motor antimalware aguardam definição operacional.
- Logo atualizado junto à metadata e à auditoria, preservando arquivos anteriores. Compensação de falha na escrita e no commit. Falha de limpeza ou interrupção abrupta pode deixar objeto órfão privado. Conciliação operacional futura sem exclusão automática.
- Auditoria de papéis, atribuições, autorizações técnicas, autenticação e arquivos, preservando eventos anteriores. Contexto de jobs por IDs explícitos, revalidação de vínculo e limpeza em finally. A fila Redis já usa after_commit.
- RN-TEN-003/006, RN-AUD-001/002/004/008, RF-01/15, CA-01. Proteção MySQL adicional e homologação de interfaces reais sujeitas às validações registradas no relatório DEV-007.

### Registro DEV-008 — prova de PDF e QR

- Browsershot 5.5.5, Puppeteer 26.3.0, QR Endroid 6.4.0, FPDI 2.6.12/FPDF 1.9.0 aprovados para a prova local após resolução do Composer em PHP 8.5.1. Template Blade `pdf.demo-v1` registrado explicitamente e DTO fictício congelado. Sem editor ou template fornecido por tenant.
- Render A4 por Chromium com sandbox padrão, JavaScript desativado, imagens PNG incorporadas, CSP e bloqueio de recursos locais, remotos e navegações não autorizadas. O worker de produção deve ter isolamento de processos, filesystem e rede, fontes homologadas e limites de CPU/memória.
- PDF válido até 20 MiB/100 páginas para a prova. Ação de geração privada com autorização `templates.manage`, somente local/teste, e armazenamento `demo_pdf` na estrutura da DEV-007. UUID de solicitação, fingerprint de entrada/template e unicidade por tenant dão idempotência persistente, inclusive após retry. Escrita em chave aleatória e verificação SHA-256 antes do commit.
- Job Redis após commit, timeout 75 s (render 60 s), retry_after 90 s e contexto explícito com limpeza. Teste com worker Laravel e Redis real executou dois tenants e repetiu o primeiro job sem duplicar o arquivo. CI recebeu serviço efêmero Redis para repetir o teste.
- Serviço QR local usa UUIDs v4 reservados exclusivamente à demonstração e URL base configurável. Página pública local/teste com dados fictícios, noindex, no-store, throttle e nenhum download público. Leitura dos QR nas páginas rasterizadas confirmada.
- FPDI cria uma nova cópia de um PDF externo estático compatível com página adicional de QR demonstrativo. Formulários, campos de assinatura, permissões, revisões incrementais e formatos não reconhecidos são rejeitados preventivamente. Uma amostra PKCS#7 com assinatura criptograficamente válida foi rejeitada e preservada. PV-04/05/06 e antivírus permanecem pendentes para emissão real.
- Relatório, limites, resultados e evidências em `docs/evidencias/DEV-008.md`. A prova não introduz entidades de certificado, cálculo metrológico ou autorização de publicação.

### Registro DEV-009 — cadastro de clientes

- Resource Filament `CustomerResource` no painel empresarial, menu **Clientes**, listagem com busca por nome/razão social, código, documento normalizado e contatos, filtros PF/PJ e situação, ordenação e paginação. Cadastro e edição integrados em página dedicada sob demanda; seções expansíveis para novos contatos/localizações, detalhe com dois gerenciadores contextuais e formulários laterais nativos. Sem itens de navegação separados para filhos.
- `CustomerPolicy` reutiliza customers.manage e vínculo ativo; autorização revalidada em mount/hydrate e em Action. `PreservesCustomerRecord` mantém global scope e bloqueia exclusões e troca de proprietário nas mutações Eloquent usuais. `ManageCustomers` usa AuthorizationTransaction para validação e integridade das relações, endereço principal de fonte única e auditoria atômica. CPF/CNPJ numérico ou CNPJ alfanumérico validado por dígitos verificadores, sem consulta de inscrição na Receita Federal.
- Chaves compostas de cliente/localização, referências de arquivos e auditoria adicionadas juntas nas migrations. Permissão de acesso a arquivos empresariais continua restrita ao escopo original. Nenhuma entidade ou vínculo de portal foi antecipado.
- Evidências desktop/mobile reais em `docs/evidencias/DEV-009/`; relatório em `docs/evidencias/DEV-009/README.md`. DEV-008 aprovada técnica e visualmente, DEV-009 em revisão.

### Registro DEV-010 — tipos técnicos versionados

- `AssetTypeResource` em Configurações, com listagem, páginas dedicadas de criação/edição, campos reordenáveis e prévia interativa. Permissão existente `asset_types.manage`, `AssetTypePolicy` e contexto de vínculo ativo.
- `SaveAssetType` obtém lock do tenant e do tipo, revalida a permissão, compara a versão informada pelo editor com a versão vigente e grava a nova definição, ponteiro e auditoria na mesma transação. A unicidade da versão por tipo é garantida no MySQL; as FKs compostas vinculam tipo, versão e autor ao tenant correto.
- `SpecificationValidator` centraliza a normalização de schema e a validação das especificações contra a versão explícita. Valores inteiros e decimais são strings, comparados pelo BigDecimal do Brick Math já presente no Laravel. A definição usa somente tipos declarativos e preserva a representação decimal. A futura DEV-011 deverá utilizar a versão associada ao equipamento.
- Versões imutáveis pelas operações Eloquent de atualização e exclusão. O bloqueio adicional por trigger no MySQL exigiria privilégios indisponíveis no ambiente aprovado. A proteção contra escrita SQL direta fica sujeita à configuração de privilégios do ambiente de implantação.
- Relatório e capturas desktop/mobile em `docs/evidencias/DEV-010/`. DEV-011 depende de homologação.

### Registro DEV-011 — equipamentos e instrumentos

- `AssetResource` no painel empresarial, menu Equipamentos e Instrumentos, com listagem, páginas dedicadas de cadastro/edição/detalhes e gerenciador contextual em CLI-02. O parâmetro de cliente preseleciona um registro ativo do tenant e é validado novamente na Action. O formulário de campos comuns e técnicos pode ser reutilizado em futuras entradas autorizadas.
- `SaveAsset` reutiliza `AuthorizationTransaction`, `SpecificationValidator::values()`, `AssetPolicy`, permissão existente `assets.manage` e `ActivityRecorder`. O contador interno, as relações, a situação e a auditoria são persistidos sob lock de tenant. A Action compara a versão exibida com a versão vigente para novos vínculos e com a versão registrada para edições do mesmo tipo. Em conflito, preserva os valores no formulário e requer atualização explícita dos campos; as definições idênticas retêm os valores anteriores. Troca de tipo exige confirmação e preserva a versão e especificações anteriores na auditoria.
- FKs compostas garantem o pertencimento ao tenant, cliente e tipo corretos. Novos vínculos com entidades inativas são recusados; vínculos existentes permanecem consultáveis. A busca por TAG ou série dentro do cliente é um alerta com confirmação e rechecagem transacional. Alterações de situação usam confirmação nativa e auditoria; exclusões físicas pelo fluxo Eloquent são bloqueadas.
- Evidências, comandos executados e resultados em [DEV-011](evidencias/DEV-011/README.md). Homologação técnica e visual pendente.

### Ajuste de homologação DEV-011 — identificação e especificações independentes

- O formulário básico seleciona cliente e tipo e grava a versão vigente sob lock no cadastro, independentemente de valores técnicos. Editar identificação preserva a versão e os valores existentes quando o tipo é mantido. A troca explícita de tipo continua auditada e confirmada.
- `EditAssetSpecifications` tem entrada na seção própria do detalhe e usa a permissão `assets.manage` com `AssetPolicy`. `SaveAsset::saveSpecifications()` revalida a permissão, bloqueia alterações concorrentes de versão ou valores e registra o antes/depois na auditoria. `SpecificationValidator::values()` mantém o modo completo por padrão para a futura conferência/aprovação e valida apenas os valores fornecidos quando chamado em modo parcial pelo cadastro.
- A inserção Eloquent sincroniza o atributo original `tenant_id` somente após validar e atribuir o tenant pelo TenantContext. Isso permite ao observador Filament no evento `created` resolver a relação de propriedade com a verificação original intacta. O fluxo HTTP de criação e os testes de isolamento foram repetidos.
- A tabela `assets`, os schemas imutáveis e as FKs existentes dão suporte ao cadastro básico e à complementação técnica. A modelagem conceitual da custódia foi ajustada para permitir evento anterior à execução; a sua implementação pertence à DEV-017.

### Cadastros rápidos compartilhados

RF-02, RF-03, RF-04, RF-06, RN-CLI, RN-ATV, RN-SRV, RN-OS-003/004 e UX-16. O componente `App\Filament\Support\RegistrationActions` fornece os cinco painéis de cadastro e a seleção no campo de origem. `RegisterFormOption` exige um `RegistrationContext` para autorizar cada gravação sob bloqueio do tenant antes de chamar as ações de domínio. As regras específicas do rascunho ficam em `WorkOrderRegistration`. Consulte o [guia de integração com exemplos e testes](Cadastros_Rapidos_Filament.md).

### DEV-014 — liberação de OS direta

RF-06, RN-OS-001–010, RN-NUM, RN-ACL, RN-AUD e ADR-01 a ADR-04. A aplicação disponibiliza o fluxo apenas em testes e em demonstrações locais com `ui.preview_enabled` e slug iniciado por `ui-preview-`. G02 e G03 permanecem abertos.

- `WorkOrderPolicy` consulta as permissões efetivas do vínculo no `TenantContext`. Gerenciar rascunhos exige `work_orders.manage`. Atribuir outra pessoa exige também `work_orders.assign`. A liberação exige `work_orders.release`. Um liberador pode conferir o plano sem permissão de edição.
- `SaveDirectWorkOrder` grava a identidade e a revisão 00 em rascunho. `ResolvePlanning` resolve os vínculos dentro da empresa e do cliente, valida dados e compatibilidade e monta os dados da revisão. As operações usam `AuthorizationTransaction`, com bloqueio do tenant, seguido da OS, revisão, itens e cadastros necessários. O formulário usa uma impressão SHA-256 do planejamento salvo, protegida pelo Livewire, para detectar alterações entre a leitura e a gravação.
- `ReleaseWorkOrder` repete as validações sob bloqueio, registra a autorização para o escopo salvo e chama `DocumentNumberAllocator::assignToWorkOrder`. O caminho é restrito à liberação, usa a sequência ativa de OS e a chave interna `work-order.{id}.release.0`. A configuração padrão só é criada na ausência de qualquer sequência de OS. Um vínculo legado indefinido, sequência pausada ou inativa, colisão ou chave já consumida interrompe a primeira liberação. A permissão de configurar numeração continua separada.
- Número, contador, autorização, snapshots, estado e auditoria são confirmados juntos. Uma repetição autorizada para OS já aberta retorna a mesma OS. O registro de autorização conserva horário ocorrido em UTC, horário do lançamento, referência e responsável pelo registro. O histórico de auditoria identifica empresa, cliente, ator e revisão.
- As consultas de revisão liberada usam o snapshot. Os modelos e o builder Eloquent protegem o planejamento liberado contra edições e exclusões, inclusive em lote. Apenas itens em rascunho podem ser removidos. As garantias contra alterações históricas são do fluxo da aplicação. SQL administrativo direto permanece fora desse fluxo.


### DEV-015 — Central da OS e visita técnica

- `WorkOrderPolicy` admite a consulta de OS liberadas por `executions.record`. Rascunhos continuam restritos à gestão/liberação. `ServiceExecutionPolicy` associa a visita à OS autorizada e controla o registro pelo técnico responsável ou por quem possui também `work_orders.assign`.
- `RecordServiceExecution` registra a visita e suas transições reais em transação com o bloqueio do tenant e da OS. O vínculo com cliente e revisão liberada deriva da OS, e o local e o responsável são revalidados no servidor. A chave UUID do formulário evita duplicidade e as datas de ocorrência em UTC preservam a data de lançamento. A primeira visita iniciada avança a situação operacional da OS. Os eventos de visita e de início da OS são auditados no mesmo commit.
- A revisão e o planejamento liberados continuam protegidos. A mudança operacional é restrita à transição de aberta para em execução. A consulta utiliza o snapshot de planejamento. A DEV-015 registra a conclusão do atendimento independentemente dos controles de item, custódia, aprovação e encerramento geral.
- OS-02 e EXE-01 ficam restritas a testes e demonstração local. A confirmação compartilhada de alterações pendentes foi exercitada no navegador em desktop e celular, inclusive com navegação lenta. G02/G03 continuam pendentes.


### DEV-016 — Registro individual da execução

- `RecordExecutionItem` usa o contexto do tenant e bloqueio da OS. Resolve a revisão liberada, correspondência com previsão genérica, serviço, ativo e atendimento. A criação do contexto de atendimento e do item ocorre na mesma transação. A chave UUID do formulário torna o registro idempotente. A identificação, o serviço real e os snapshots ficam vinculados à ocorrência. Repetições são registros novos.
- Diferenças de serviço, ativo, quantidade, modalidade ou compatibilidade e não execução são registradas com motivo e referência ao item afetado. A distinção entre identificação genérica e adicional preserva as quantidades planejadas. A resolução comercial/técnica permanece nas etapas próprias.
- Os estados do serviço são pendente, em execução, executado, não realizado e interrompido. As informações reais da ocorrência e a data do registro ficam distintas. Registros técnicos manuais usam versões com hash e motivo para correção, e sua projeção atual está vinculada ao próprio item.
- Os arquivos de execução são armazenados pelo serviço de arquivos privados, com vínculo explícito à ocorrência e ao cliente, autorização revalidada no download e integridade por hash. O upload suporta foto PNG/JPEG, planilha XLSX/XLSM e PDF para evidência no ambiente fictício. As planilhas são armazenadas como arquivos e macros nunca são executadas. A validação operacional de antimalware real continua sujeita à implantação homologada.
- O fluxo principal da OS fornece ações individuais por planejamento e por serviço efetivo. A homologação da DEV-016 eliminou o cadastro separado de atendimento e a seleção do agrupamento. O contexto interno da execução é criado automaticamente em conjunto com a ocorrência individual. Os registros de atendimento anteriores são preservados. A edição de especificações permanentes reutiliza a página de cadastro de equipamentos.

### DEV-017 — Custódia física por equipamento

- `RecordAssetCustody` valida a permissão efetiva, a solicitação ou OS, os ativos do cliente e as transições sob bloqueio do tenant, da origem e dos ativos em ordem de ID. Uma entrada aberta bloqueia qualquer nova entrada do ativo. A chave UUID permite repetir a submissão de um lote sem duplicação. A gravação e a auditoria de todos os eventos são atômicas. Cada evento preserva a identificação disponível no momento do registro.
- `AssetCustodyEventPolicy` controla consulta e registro conforme o contexto autorizado. A permissão `asset_custody.record` permite a custódia antes do aceite em conjunto com `customer_requests.view`, sem exigir preços. O cadastro de ativo exige a permissão própria. A OS admite consulta em rascunho e devolução mesmo no legado. As permissões de gestão, liberação e execução da OS são independentes. A execução em campo permanece possível sem custódia.
- `PrivateFiles::recordCustodyEvidence` permite evidência privada compartilhada pelos equipamentos de uma submissão, com validação de tipo, cliente, hash e vínculo. O download revalida a autorização de consulta do evento.
- REC-01 utiliza os painéis laterais de cadastro rápido e a proteção de descarte compartilhada. A listagem, a execução, os históricos e o encerramento usam `CustodyHistory`, projeção da origem e do vínculo aceito por empresa e cliente. O fluxo operacional mantém o isolamento e a restrição a testes e demonstrações locais conforme G02/G03.

### DEV-018 — Previsões de próxima intervenção

- `NextIntervention` valida os campos estruturados no contexto do item efetivamente executado em equipamento identificado. A data de referência é a do serviço, a periodicidade é opcional e a origem é requerida quando há data ou periodicidade. A divergência entre periodicidade e data informada exige justificativa.
- `RecordExecutionItem` inclui a previsão no versionamento imutável já existente, usando a transação de autorização, fingerprint do item e hash do conteúdo. As versões técnicas preservam a definição anterior inclusive quando a data é retirada.
- `CurrentDueDateQuery` consulta cada ativo autorizado e agrupa por serviço, usando data da ocorrência e horário real quando disponível. Registros tardios, datas indefinidas e empates não fazem regressão silenciosa de prazo. A data prevista é classificada no fuso da empresa e exibida como previsão sem confirmação técnica.
- O histórico confirmado e o vínculo à revisão documental seguem a seção 12 da modelagem, após as etapas de revisão e aprovação. A DEV-018 não antecipa publicação, confirmação técnica ou a política definitiva de PV-08. Reutiliza os índices e tabelas das etapas anteriores.

### DEV-019 — Identidade e rascunho documental

- `SaveCertificateDraft` usa a transação de autorização e bloqueio do item de execução para a criação idempotente do certificado principal. A revisão 00 captura dados do emissor, cliente, equipamento, serviço, versão técnica e definição de próxima intervenção. Os dados do equipamento na ocorrência são preservados, aproveitando complementações do schema técnico correspondente quando ainda vinculado ao ativo. A gravação valida o conteúdo manual sem recalcular metrologia e compara o hash esperado do rascunho para evitar sobrescrita concorrente.
- `CertificatePolicy` aplica as permissões documentais do RBAC ao tenant ativo. A consulta e edição de rascunho são disponibilizadas exclusivamente em testes e demonstrações locais. A revisão e identidade usam FKs compostas e limite de estado de rascunho no MySQL.
- `PressureGaugeTemplate` disponibiliza a chave Blade de código conhecida, versão, schema e checksum. `PdfRenderer::renderCertificateDraft` reutiliza a execução restrita do Chromium, com validação de integridade estrutural do PDF. A rota de prévia autentica, revalida autorização e tenant, responde com PDF em memória sem cache, número ou token público, e sinaliza falha recuperável. A prévia renderiza somente os dados gravados no rascunho.
- O catálogo de serviço reutiliza a seleção de documento por classificação e permite o modelo nativo de demonstração com tipo específico de manômetro. Os modelos definitivos aguardam PV-04. `certificate_review_events`, arquivos candidatos e finais, publicação oficial e histórico de prazos confirmados continuam nas respectivas tarefas.

### DEV-020 — Conferência e aprovação técnica

- `ReviewCertificate` encaminha o rascunho, registra conferência, devolução, aprovação e reabertura. O renderizador gera os bytes do candidato fora da transação. `PrivateFiles` persiste o arquivo em chave privada, revalida o fingerprint sob bloqueio do tenant e da revisão, e grava vínculo, evento de envio e transição no mesmo commit. Falha limpa o objeto próprio que ficou sem referência. O candidato fica associado ao pacote canônico submetido.
- `CertificateReviewReadiness` verifica correspondência da ocorrência e completude do modelo provisório, além dos campos obrigatórios do schema de equipamento gravado no snapshot. As especificações podem ser complementadas no cadastro e atualizadas deliberadamente no rascunho da versão aplicável. A validação de conferência e aprovação reexecuta os critérios sem cálculos metrológicos.
- A aprovação verifica o candidato persistido, seu hash, a conferência referente a esse mesmo arquivo, a permissão de aprovação e a autorização técnica corrente retornada pelo resolver da DEV-004. Datas, serviço, classificação, vínculo e revogação são avaliados no contexto da empresa. A autorização aplicada fica registrada no evento.
- O conteúdo fica em leitura durante conferência e após aprovação. A reabertura para correção exige motivo quando aprovado, grava a invalidação e mantém os eventos e PDFs candidatos anteriores privados. As alterações concorrentes usam fingerprint de estado e conteúdo.
- Os critérios de preenchimento e a conferência explícita desta fatia destinam-se à demonstração enquanto PV-03/PV-04 estão abertos. O candidato de demonstração tem marcação de rascunho e não possui numeração ou QR oficial. A DEV-021 deverá preparar o pacote final de identificação e QR antes do aceite válido de publicação; qualquer alteração dos bytes ou conteúdo exige novo aceite conforme ADR-05. A aprovação de demonstração não autoriza uso real.

### DEV-021 — Geração e publicação segura

- `PrepareCertificateIdentification` reserva e atribui número sob lock do tenant e da sequência, com chave persistente por certificado. Congela token, URL de verificação e versão 2 do modelo antes da renderização de candidato. A identidade permanece estável em nova tentativa de renderização. A aprovação anterior de candidato sem identificação precisa ser invalidada e refeita, preservando os respectivos eventos e arquivos.
- `PublishCertificateRevision` registra a solicitação e despacha `PublishCertificate` após commit, na fila `certificates`, com contexto explícito de tenant e ator. A Action verifica autorização de publicação, aprovação do conteúdo e bytes exatos, escopo técnico registrado ainda vigente, data de emissão e divergências impeditivas aplicáveis ao item ou à OS.
- O job relê o candidato privado pelo serviço de arquivos, verifica a integridade e grava uma cópia final privada com os mesmos bytes. A transação registra estado publicado, ponteiro documental, evento, SHA-256, prazo confirmado e solicitação concluída conjuntamente. Solicitações repetidas durante o intervalo de processamento reutilizam a solicitação existente; após publicação retornam o registro concluído. Solicitações interrompidas podem ser retomadas após o intervalo de recuperação da fila, com chave nova. Chaves antigas são ignoradas. Falhas recuperáveis mantêm a revisão aprovada e possibilitam nova tentativa.
- O download exige policy e contexto do tenant; os snapshots e hashes preservados orientam a consulta do arquivo final. O QR possui endereço estável reservado e responde com indisponibilidade até DEV-022. A versão do certificado, a autorização e a numeração usadas em homologação são fictícias. G02/G03/G04 continuam pendentes para uso real.

### DEV-022 — Verificação pública de demonstração

- `PublicCertificateVerification` é uma consulta de leitura dedicada, com seleção explícita dos campos públicos e junções compostas da revisão, certificado, número e tenant. A busca usa apenas UUIDv4 da revisão; os global scopes das entidades operacionais permanecem em vigor. O emissor vem do snapshot publicado. A consulta exige revisão publicada indicada pelo ponteiro vigente, número atribuído e tenant ativo de demonstração, com ambiente local ou de testes e preview habilitado.
- O controller público retorna 200 com projeção mínima, 404 uniforme para token desconhecido/reservado ou registro indisponível e 503 genérico para falha de consulta. Limite de 30 solicitações por minuto por IP, inclusive entre tokens diferentes, com retorno 429 e Retry-After. Respostas possuem `Cache-Control: no-store`, `X-Robots-Tag: noindex, nofollow, noarchive` e `Referrer-Policy: no-referrer`. A rota de leitura não exige sessão ou cookies. Downloads privados exigem autenticação e policy.
- A próxima intervenção não participa da determinação de autenticidade. Revisões substituídas e canceladas serão integradas nas DEV-034/035. PV-06/G05 permanece aberto para a política real de exposição e tenants inativos.

### DEV-023 — Conta e portal inicial

- `ManageCustomerPortal`, sob `CustomerPolicy::managePortal` e `AuthorizationTransaction`, cria convite de 256 bits (hash persistido), expiração de 30 minutos e uso único. A entrega local de demonstração é manual por link com token no fragmento, evitando transmissão do token em requisição GET. `ClaimCustomerPortalInvite` valida tenant/cliente ativos, estado/validade do convite, concessão vigente do emissor e credencial do destinatário. Aceite transacional cria ou reativa vínculo, preservando a senha de identidade existente. A recuperação de senha global requer entrega segura de e-mail e procedimento próprio.
- O guard `portal` usa o mesmo provedor de identidades ativas, com autenticação e seleção de vínculo independentes do guard `web`. `PortalAccess` resolve tenant, ator, cliente e versão do vínculo por consulta explícita de identidade. Sem criar `TenantMembership`, a conta externa não adquire permissões internas. Login, aceite de convite e download têm limites de frequência independentes. A sessão rotaciona no login e na troca de contexto; o vínculo e sua versão são revalidados em cada requisição. A desativação incrementa versão e bloqueia o acesso subsequente mesmo em sessão anteriormente autenticada.
- `PortalCertificates` é a fronteira de leitura do portal: junções compostas e filtro obrigatório por tenant/cliente do vínculo, ponteiro de revisão vigente, estado publicado e arquivo final pronto com SHA-256 correspondente. `PrivateFileContents` reutiliza a verificação dos bytes privados com o leitor interno. Após leitura, nova verificação do vínculo e arquivo sob lock do tenant precede o registro auditável e a entrega. A rota interna de arquivos conserva sua própria policy.
- A experiência inicial é Blade responsivo, com login, ativação, seleção de cliente e lista paginada de certificados; a documentação técnica, rascunhos, anexos internos e histórico não integram esta lista. Somente contextos de demonstração local habilitados são acessíveis até PV-06/07/08/G05.

### DEV-024 — Jornada integrada

A validação local reutilizou Actions, Policies e migrations das DEV-014–023. O navegador gravou a OS direta, custódia, execução, especificações, conteúdo, conferência e aprovação e solicitou a publicação pela fila Redis. O arquivo candidato, final e download do portal apresentaram o mesmo SHA-256; a previsão de intervenção foi confirmada pelo documento publicado. A projeção de certificados na central da OS usa carregamento antecipado de revisão e número para perfis autorizados, mantendo a policy na consulta de cada certificado. A apresentação do planejamento separa o endereço do cliente do local de execução laboratorial. Não foi necessária migration ou alteração de stack.

### DEV-025 — Comparação planejado × executado

- `PlannedItemProgress` calcula cobertura da linha liberada, usando serviço, equipamento e tipo do snapshot da ocorrência. A seleção de vínculos em `RecordExecutionItem` utiliza a mesma regra sob os locks existentes. Para equipamentos, as ocorrências correspondentes são agrupadas por ativo; para serviços sem ativo, pela origem da repetição. Uma repetição preserva a maior quantidade correspondente do grupo e não duplica a cobertura. Quantidades são calculadas com BCMath na escala 3.
- Ocorrências pendentes, em andamento ou realizadas consomem capacidade de vinculação. Apenas as realizadas reduzem o saldo a executar. Uma ocorrência anterior realizada mantém sua cobertura quando uma tentativa posterior falha. O indicador de identificação considera equipamentos com ocorrência correspondente em situação diferente de não realizado. A ausência explícita e a interrupção permanecem no histórico; o saldo em aberto não gera falta definitiva automaticamente.
- Novas diferenças gravam motivo, autoria e instante, com evento `execution_discrepancy.detected`. Excedente armazena a previsão e quantidade correspondente vinculada no instante da detecção. A comparação consulta a revisão liberada, sem mutá-la, e apresenta previsão e fatos reais lado a lado, com paginação e atalho para a ocorrência autorizada. Conciliação e destinação de diferenças seguem DEV-026. A migration incremental 000031 amplia a precisão de `actual_quantity` para comportar totais acumulados, com proteção contra redução de capacidade quando existirem valores maiores.

### DEV-026 — Conciliação e evidências

- `ReconcileDiscrepancy` exige `WorkOrderPolicy::reconcile` (`work_orders.reconcile`, OS liberada em andamento e contexto de demonstração). Autorizações externas e eventos da decisão são append-only. A Action utiliza `AuthorizationTransaction`, lock da OS/divergência e chave de versão do último evento, revalidando permissão e pertencimento dos itens. Escopo explícito por ocorrência ou toda a OS. A avaliação preserva a ocorrência original, decisões anteriores e snapshot da revisão liberada.
- Conforme a atualização 8c9c848, impacto e requisitos de novo aceite comercial e revisão operacional são independentes. Aceitar exige autorização afirmativa documentada e ausência de revisão operacional necessária. Ciência ou recusa permanecem registráveis em avaliação. Para adicional já executado, a anterioridade da autorização deve ser demonstrável no fluxo de demonstração. Se uma autorização afirmativa foi registrada anteriormente para o mesmo alcance e condição comercial, o responsável pode confirmá-la na resolução, preservando a data e o registro original. Revisão necessária mantém pendência aberta; resolução de não publicação mantém o bloqueio. As decisões não aprovam resultados técnicos.
- O propósito privado `discrepancy_evidence` reutiliza validação e gravação transacional de evidências da OS. `StoredFilePolicy` valida vínculo à divergência e acesso à OS. A projeção de bloqueio e a lista de ocorrências afetadas são atualizadas na mesma transação do evento. `PublishCertificateRevision` verifica origem, alcance global e ocorrências afetadas tanto na solicitação quanto na efetivação. Não há alteração de documentos publicados.
- A DEV-026 registra encaminhamentos e relações manuais à revisão histórica. A DEV-027 implementará a revisão liberada correspondente; a DEV-028 tratará as destinações e encerramento. Proposta obrigatória configurável, com exigência inicial na SEND, criação idempotente de uma OS por proposta e vínculos das revisões comerciais/operacionais permanecem no planejamento DEV-029–031. A regra real de autorização de campo segue PV-01/G03.

### DEV-027 — Revisão da OS e histórico

- `ManageWorkOrderRevisions` cria rascunhos de revisões liberadas, edita o planejamento com `ResolvePlanning` e `SavePlanningItems`, vincula divergências e abandona com justificativa. O `WorkOrderPolicy` distingue `work_orders.revise` para criação/edição/abandono, `work_orders.release` para liberação e `work_orders.reconcile` para vincular e resolver divergências. O identificador UUID de submissão e token de conferência evitam duplicidade e edição concorrente; o hash inclui conteúdo, motivo, snapshot de conferência e últimas decisões relacionadas.
- `ReleaseWorkOrderRevision` volta a validar o planejamento, revisões e autorizações sob lock de tenant e OS, verifica correspondência exata ao snapshot conferido, cria autorização de liberação e o snapshot final, atualiza estados e ponteiro na mesma transação. Não usa o alocador de numeração documental. O número da OS e seu estado operacional são preservados. A revisão substituída permanece intocada quanto ao conteúdo. A guarda do modelo e o builder restringem edição e exclusão do histórico.
- `RevisionCoverage` associa ocorrências anteriores à nova revisão por linhagem persistida, correspondência explícita de divergência e instrumento/serviço específico inequivocamente identificado. A UQ impede dupla associação na mesma revisão. `PlannedItemProgress` utiliza a união da origem na revisão vigente e dos vínculos transportados, preservando repetições e fatos reais. Novas ocorrências apontam para a vigente; repetições usam a correspondência histórica na vigente quando existente.
- `ResolveRevisionDiscrepancies` verifica a alteração e a autorização afirmativa de cada divergência vinculada. Para adicional já realizado, exige comprovação de autorização prévia conforme o procedimento de demonstração DEV-026. Requisitos técnicos, comerciais e revisão são independentes. Impactos globais ou ambiguidades não comprovadas permanecem em avaliação para decisão autorizada. Se o aceite necessário for obtido depois da liberação, a conciliação explícita pode fundamentar a resolução na revisão vigente relacionada quando comprovadamente compatível. Enquanto houver rascunho vinculado, o impedimento não pode ser removido pela mera alteração da decisão; o vínculo deve ser tratado primeiro.
- A página dedicada de revisão utiliza o formulário de planejamento existente e apresenta comparação por linhagem a partir dos snapshots. A aba Revisões consulta justificativas, autorias, liberações, vínculos e histórico. A aprovação operacional ocorre na confirmação da liberação, com registro da autorização e da versão conferida. A destinação de saldos, encerramento da OS, módulo comercial e demais mudanças de certificados seguem as etapas previstas.

### DEV-028 — Destinações finais e encerramento da OS

- A central da OS adiciona a aba Encerramento. `WorkOrderClosureReadiness` reúne cobertura da revisão vigente, destinações ativas, divergências históricas, situações das execuções e documentos e custódia registrada. A cobertura realizada reutiliza `PlannedItemProgress` e é registrada no snapshot do evento de encerramento. Destinações excepcionais são eventos append-only, com autorização externa de escopo final e reversões justificadas.
- `RecordFinalDisposition` exige `work_orders.reconcile` e valida a revisão vigente, saldo decimal e a autorização sob lock transacional. Substituição contabiliza uma ocorrência individual compatível, conciliada e ainda sem cobertura. Destinações de linhagem são herdadas quando o escopo permanece compatível; alterações de escopo exigem nova avaliação. Disposição de documento impede sua publicação, inclusive em solicitação enfileirada. O histórico conserva eventos anteriores.
- `CompleteWorkOrder` exige `work_orders.close`, revalida os controles sob `AuthorizationTransaction` e registra o estado Concluída, instante, membro responsável, justificativa e snapshot da cobertura/documentos. As policies impedem novas execuções, revisões, destinações e custódia após conclusão. A consulta histórica permanece disponível. Serviço exclusivamente em campo sem custódia registrada pode ser encerrado. O procedimento real de exceções, custódia aplicável e retomada depende de PV-02/G03.


### DEV-046–050 — instalações e localização

Catálogo e movimentações seguem AuthorizationTransaction, contexto explícito e FKs compostas. As permissões location_catalog.manage e sectors.create separam administração de catálogo e cadastro rápido. A migração disponibiliza as permissões aos papéis que já possuem company.manage, preservando as demais concessões. Inativação preserva vínculos e continuidade; novas associações a tipos ou setores inativos são recusadas. A edição do ativo e a ação em massa compartilham a resolução de setores e o registro transacional de movimentações; as mudanças cadastrais são independentes da custódia. O planejamento mantém origem explícita do local e snapshots liberados. Divergência identificável de local efetivo é tratada individualmente pela conciliação existente, preservando PV-01.

Os dados históricos de localização do equipamento vêm da ocorrência de execução. Correção controlada no rascunho recalcula o hash e é auditada. O renderizador de demonstração é versionado, com v3 para prévia e v4 para numeração/QR. Os modelos de referência disponibilizados no Google Drive da SEND, inclusive nas planilhas de calibração, devem orientar o desenvolvimento acreditado e não acreditado. PV-04/G04 mantêm validações e homologações para uso oficial; o desenvolvimento dos modelos pode prosseguir.

### Localização de equipamentos na proposta — 19/12/2026

`MoveProposalAsset` revalida o contexto comercial, a origem da solicitação quando aplicável, o cliente, o serviço e a permissão de edição do equipamento dentro de `AuthorizationTransaction`. O painel usa os campos de `AssetResource` e delega a movimentação individual a `SaveAsset::move`. A versão conferida ao abrir o painel impede substituir uma movimentação concorrente.

`ResolveProposalDraft` obtém a unidade e a versão de localização do equipamento sob bloqueio. A conferência ocorre antes da prévia e nas duas verificações da emissão, antes e depois de renderizar. `ProposalSnapshot` fornece a mesma projeção à consulta e ao modelo PDF v2. `ProposalOperationalPlan` lê a unidade congelada. Snapshots sem `location_source` conservam a regra anterior de herança. `ResolvePlanning` preserva a ausência explícita apenas no item comercial de origem. O local efetivo permanece sob responsabilidade da execução.

### DEV-029A — Atendimento e origem da proposta

- O recurso interno de solicitações segue a mesma restrição de demonstração local das propostas. A Policy exige vínculo ativo e `customer_requests.view`. Para registrar, editar rascunhos, anexar, encaminhar e cancelar, exige também `customer_requests.manage`. Para gerar proposta, exige `customer_requests.convert` e autorização de criação pela `ProposalPolicy`. Os papéis padrão novos separam Atendimento e Comercial. Papéis já configurados conservam as concessões existentes.
- `ManageCustomerRequests` valida os dados na empresa ativa, compara a versão do rascunho, revalida no encaminhamento e registra alterações com `ActivityRecorder`. O serviço é consultado por ID e nome no atendimento. O formulário não incorpora o cadastro rápido de serviços com preços. `PrivateFiles` valida tipo, tamanho e conteúdo, grava em chave privada e confirma o vínculo com o rascunho sob bloqueio. O download verifica novamente o acesso à solicitação.
- `ConvertCustomerRequest::prepare` monta a cópia editável exclusivamente após autorização comercial. O identificador da origem fica protegido por `Locked` no Livewire. Ao salvar, `execute` usa `AuthorizationTransaction`, bloqueia e revalida a solicitação, mantém o cliente e chama `SaveProposalDraft` com chave de criação própria. `ResolveProposalDraft` continua validando os itens e valores. Vínculo, mudança de situação e auditoria participam do mesmo commit. A criação direta continua independente. A análise crítica é externa e o aceite da DEV-031 permanece separado.

### DEV-029A.1 — Instruções técnicas da revisão aprovada

- A conversão monta uma cópia editável da faixa, TAG, pontos, local e observações do item. `ProposalItem::FIELDS` mantém `technical_instructions` em propostas diretas, cópias e snapshots. A versão `pdf.proposal-v2` identifica instruções e observações comerciais para o cliente nos dois modelos. Reutiliza o layout imutável da v1 e inclui ambos os arquivos no checksum. Os arquivos históricos conservam seus checksums.
- `ProposalOperationalPlan` projeta os dados operacionais da revisão aprovada. O hash omite a nova chave quando vazia para manter a comparação com aceites antigos. A comparação por item inclui o texto técnico. Alterações exclusivamente financeiras ou em observações comerciais não exigem nova revisão operacional.
- `ApplyCommercialAcceptance` preserva observações manuais ao reconhecer a linha pela identidade operacional e, em repetições, pela numeração do item na proposta. Se uma observação ficaria sem correspondência, a aplicação é revertida e o aceite permanece pendente de conferência. O bloqueio de liberação e as permissões vigentes continuam aplicáveis.
- `ResolvePlanning` ignora instruções enviadas pelo formulário de OS. A liberação lê o valor persistido. `ServiceExecutionItemPage` consulta o snapshot da linha na revisão liberada da OS ou o vínculo histórico da execução existente. A tela não carrega a proposta.

### DEV-029A.2 — Campos do equipamento na solicitação

- A versão do tipo define os dados do primeiro contato. `AssetTypeVersion::requestFields()` reúne os atributos básicos selecionados e os campos técnicos visíveis em ordem. A obrigatoriedade da conferência continua no schema integral. O atendimento usa `SpecificationValidator::values` com preenchimento parcial.
- A seleção de equipamento exige cliente compatível e empresa ativa. A busca é limitada e os rótulos selecionados são consultados em lote. `RequestEquipment` sugere valores pela chave estável, tipo e unidade e os valida contra os limites e opções vigentes. A edição de um rascunho lê os valores salvos, inclusive respostas omitidas.
- `ManageCustomerRequests` resolve e valida as linhas sob a transação de autorização. Compara a versão da solicitação e a versão técnica aplicável. A gravação usa o ID do item vinculado à solicitação e o cast do modelo também na inclusão em lote. As versões preservadas permitem ler valores antigos após mudanças na configuração. O formulário verifica também as chaves brutas do Livewire antes da gravação.
- A conversão associa cada linha à origem validada na solicitação bloqueada. A revisão copia esse vínculo interno fora dos dados contratuais. A OS continua referenciando o item da proposta e a execução consulta as instruções aprovadas conforme DEV-029A.1. A consulta ao pedido original passa pela autorização de solicitações.

### DEV-029 — Propostas e itens comerciais

- `SaveProposalDraft` grava identidade da proposta, revisão 00 e itens numa transação autorizada. `ResolveProposalDraft` valida cliente, contato, locais, serviço, tipo/ativo, modalidade e preços sob contexto da empresa. `ProposalTotals` centraliza o cálculo monetário decimal, com arredondamento por linha de metade para cima, desconto absoluto por item e totais do documento calculados a partir das linhas. A prévia interativa utiliza o mesmo cálculo.
- `ProposalPolicy` exige `proposals.manage` no contexto autorizado de demonstração. As referências usam FKs compostas. A edição preserva a identidade das linhas mantidas, valida fingerprint do rascunho e registra auditoria. Chave de criação evita duplicação por reenvio. A numeração e o ponteiro da revisão comercial corrente serão atribuídos na formalização na DEV-030; decisões e integração com a OS seguem DEV-031.

### Proposta única — decisão de 19/12/2026

- RF-05 e RN-PRO-001/004 usam `ProposalModelType::forResponsibilities` no editor, na resolução do rascunho e na conferência do tipo salvo. A prévia e a emissão verificam a divergência sob bloqueio antes de renderizar ou reservar número. A cópia parte dos termos congelados. Os templates e PDFs históricos mantêm a apresentação original.
- RN-PRO-005/009 e RN-OS-006/007 vinculam o texto visível ao template e aos termos congelados do aceite aplicado. `ProposalOperationalPlan` projeta apenas as responsabilidades impressas. Na liberação vale o aceite da autorização. Revisões operacionais manuais herdam o acordo da base liberada. O servidor compara os planos das duas revisões comerciais sob a mesma regra, inclusive para aceites antigos cujo hash ignorava as responsabilidades. Preservar os hashes históricos e restringir os dados financeiros ao comercial.

### DEV-030 — Formalização e revisões comerciais

- `IssueProposalRevision` valida o rascunho e seus totais sob lock do tenant, reserva o número da proposta por identificação idempotente e captura o conteúdo com `ProposalSnapshot`. A numeração de proposta utiliza a sequência comercial aprovada. Uma falha do renderizador conserva a reserva para nova tentativa. A prévia usa o modelo de rascunho sem alocação de número.
- Os modelos Blade v1 comercial e técnico-comercial são uma allowlist versionada, com checksum do renderizador e dados congelados de emissor, logo, cliente, contato, itens e termos. O renderizador existente gera o PDF fora da transação. A gravação privada revalida a versão e o snapshot, congela a revisão e seus itens, atribui o número e atualiza o ponteiro comercial numa única transação. Alteração durante a geração rejeita a formalização e elimina somente o arquivo temporário sem vínculo.
- `CreateProposalRevision` exige justificativa, utiliza a revisão formalizada como base e copia as condições da proposta em novo rascunho. Constraint por proposta garante uma revisão editável de cada vez. O número permanece o mesmo. Histórico e PDF das revisões anteriores são consultáveis por usuários com autorização comercial. A finalidade `proposal_pdf` exige cliente, arquivo PDF e verificação do vínculo da revisão para o acesso privado. O PDF formalizado é lido pelos bytes persistidos, com SHA-256 verificado. O aceite e a conversão permanecem na DEV-031.


### DEV-031 — Decisão comercial e integração ao planejamento

- `RecordProposalDecision` exige `proposals.record_decision`, revisão corrente formalizada, snapshot e PDF íntegros. A decisão append-only registra data real na zona da empresa, responsável externo, responsável interno, método e referência ou evidência privada. O reenvio idêntico retorna a decisão existente. A validade é calculada na zona da empresa. Em homologação, o aceite e seu registro devem ocorrer dentro da validade (PV-10).
- `StartReceiptRequest` inicia uma solicitação vinculada sem alterar a proposta direta nem registrar conversão. Exige gestão da proposta e criação de solicitação. `LinkProposalDraft` só está disponível quando a política admite OS direta. Exige permissão comercial e de gestão da OS e valida mesmo cliente, rascunho e ausência de vínculo concorrente. `CreateWorkOrderFromProposal` cria ou adota a OS na transação da decisão, mantendo sua identidade e recebimentos. `ProposalOperationalPlan` extrai o escopo e os itens sem valores comerciais. O prazo comercial fica disponível para orientar o planejamento operacional.
- Aceites e aplicações preservam vínculos por revisão comercial e operacional. `ApplyCommercialAcceptance` reutiliza o fluxo de elaboração de revisão existente. Alteração somente comercial mantém o planejamento; alterações operacionais aguardam aplicação quando falta autorização ou existe rascunho concorrente. A liberação explícita usa a autorização comercial registrada quando aplicável. `CommercialReleaseGuard` verifica vínculo e conformidade do planejamento. A configuração `requires_approved_proposal` impede criação direta e vínculo manual desde o rascunho. A gestão da OS aceita e as revisões mantêm autorizações independentes.

### DEV-032 — Modelos de manômetro baseados nas referências SEND

- `PressureGaugeTemplate` seleciona o modelo pela classificação efetiva da execução e pelo documento esperado configurado no serviço. Manômetro não acreditado usa versões 5 (prévia) e 6 (numeração/QR); manômetro acreditado usa versões 1 e 2. Os quatro registros têm schema e checksum do renderer `pdf.pressure-gauge-reference-v1`, separado dos renderers históricos. A definição do modelo e a classificação são vinculadas por FK composta, e a aprovação continua exigindo autorização técnica vigente para o serviço e a classificação.
- A referência em PDF e as planilhas SEND orientam identificação, instrumentos padrão, rastreabilidade, procedimento, condições de calibração, tabela de leitura em SI e unidades informadas, características metrológicas e observações. Valores decimais são armazenados como texto, sem avaliação de fórmulas ou conversões. O prazo permanece opcional. Os rascunhos e candidatos de demonstração apresentam marcação explícita, sem declaração ou marca oficial de acreditação. G04 segue aplicável ao uso oficial.

### DEV-033 — PDF elaborado externamente

`CertificateDraftEligibility` seleciona a configuração de documento por classificação, inclusive PDF importado. `PrepareCertificateIdentification` prepara número e token mesmo antes de existir o arquivo; endpoint privado `certificates.draft-qr` fornece PNG do token da revisão exata. `ImportCertificatePdf` valida estrutura e tamanho, registra o original privado e sua confirmação de identidade, preserva o histórico e vincula SHA-256 e hash dos metadados. Arquivos estruturalmente legíveis incompatíveis com a importação estática aguardam tratamento. A conferência manual verifica dados, QR e número; o envio e a publicação copiam os bytes exatos e verificam sua integridade. Os laudos individuais utilizam a sequência própria e o mesmo controle de autorização. O procedimento oficial de assinatura/importação permanece em PV-05/G04.

### DEV-034 — Revisão documental e substituição atômica

`CreateCertificateRevision` valida `certificates.revise`, referência à vigente e justificativa. Copia dados congelados para nova revisão, sem herdar o aceite, número de revisão pública ou arquivo anterior. A sequência documental mantém o mesmo número e a nova versão recebe token próprio. `PublishCertificateRevision` exige base ainda vigente, substitui a revisão-base e registra evento e ponteiro da nova na mesma transação. Uma revisão em andamento por certificado e uma vigente são garantidas por constraints. Consultas privadas permitem acessar a revisão histórica exata; a projeção pública do QR expõe situação substituída com metadados mínimos; portal e prazos seguem o ponteiro vigente.

### DEV-035 — Cancelamento documental

`CancelCertificateRevision` exige autorização `certificates.cancel` e motivo. A mudança de status e a limpeza condicional do ponteiro de revisão vigente ocorrem na mesma transação, com evento append-only. O arquivo histórico continua privado e íntegro. A consulta pública informa cancelamento da revisão exata; o portal e o prazo corrente deixam de considerá-la vigente. Uma nova versão pode seguir seu próprio fluxo técnico após cancelamento da base, sem reativação automática.

DEV-036/037 (19/12/2026): portal com projeções explicitamente limitadas ao vínculo cliente/tenant, detalhes históricos sem download e prazos atuais por ocorrência. ZIP pequeno síncrono limitado a 15 itens e 20 MiB, com manifesto privado, revalidação na entrega, expiração de 10 minutos e limpeza agendada (`portal:expire-downloads`). O histórico é preservado na trilha de auditoria.

DEV-038/039: a cronologia compartilhada calcula a situação atual por ocorrência efetiva, com filtros por serviço e data em lotes de equipamentos. Indicadores usam as queries e permissões das listagens. A tela de auditoria projeta somente metadados autorizados e alterações de estado selecionadas, sem disponibilizar os payloads brutos.

DEV-040–042: painel de equipe, convite interno local com token opaco, perfis e troca autenticada de senha reaproveitam RBAC e identidades. As listas empresariais reautorizam mount/hydrate; durante a renderização, um snapshot de leitura das permissões vigentes evita consultas por linha. O snapshot é limpo ao final da renderização e pelo middleware; mutações e downloads fazem verificações atuais. Relatórios de desempenho, restauração isolada e pendências do staging externo em `evidencias/DEV-042/README.md`.

A fila de aprovação em APP-01 utiliza a mesma definição de vigência e restrições de escopo do `TechnicalAuthorizationResolver`, correlacionada ao serviço executado e à classificação exata da revisão. A autorização da ação técnica continua independente e revalidada no procedimento de aprovação.
