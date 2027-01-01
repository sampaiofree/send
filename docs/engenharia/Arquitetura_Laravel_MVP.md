# Arquitetura Laravel — Gestão de Serviços de Inspeção e Certificados

**Base v0.3 de 17/12/2026** · Revisão documental de 27/12/2026 · Stack e ADRs conforme ratificações registradas. A homologação técnica segue os pontos PV do BRD.

[Índice](../README.md) · [Módulos](../modulos/README.md) · [Implementação local](../planejamento/estado-atual.md) · [Pendências e decisões](../planejamento/pendencias.md)

[Stack](#2-decisões-de-tecnologia) · [Permissões](#72-permissões-de-novos-módulos-e-funcionalidades) · [Publicação](#12-certificados-publicação-e-revisão-adr-05) · [Testes](#18-estratégia-de-testes) · [ADRs](#19-adrs-e-decisões-pendentes)

**Cliente piloto:** SEND Metrologia e Engenharia

**Referências:** PRD v0.1, BRD v0.1 e Modelagem lógica v0.1, nos arquivos originais do projeto.

## Fluxo documental e acervo

| Fluxo | Onde conferir |
|---|---|
| Empresa nova | [Cadastro, acesso e configuração](#82-administração-saas-e-configurações-empresariais--dev-006) · [Atendimento](#atendimento-centralizado--23122026) |
| Certificado de serviço executado | [Autorização](#7-autorização-adr-02) · [Aprovação e publicação](#12-certificados-publicação-e-revisão-adr-05) · [Prova de etiqueta](#13-pdf-qr-e-armazenamento-adr-06) |
| Certificado emitido no sistema anterior | [Importação individual](../modulos/certificados/SEND-PRD-Importacao-de-Certificados-v1.0.md) · [QR do acervo](schema.md#qr-do-acervo--26122026) |
| Comunicação e consulta | [Portal](#8-superfícies-e-experiência-de-uso) · [E-mails institucionais](#85-e-mails-institucionais-para-clientes) · [Filas e agendador](#14-filas-jobs-e-eventos) |

As operações empresariais estão disponíveis às empresas ativas conforme suas configurações, permissões e regras de negócio. A [validação local](../evidencias/Operacao/README.md) inclui testes com perfis restritos. A operação no ambiente do piloto e a autorização de emissão oficial continuam pendentes.

**Acervo · índices comprimidos · 26/12/2026.** [PdfValidator](../../app/Services/Documents/PdfValidator.php) aciona [ArchivePdfReader](../../app/Services/Documents/ArchivePdfReader.php) durante a inspeção do acervo quando encontra índices ou objetos comprimidos, inclusive referências híbridas. O qpdf recebe um arquivo temporário privado, sem nome fornecido pelo navegador, e produz uma cópia de leitura em memória. Exigir verificação sem recuperação, rejeitar criptografia e avisos, preservar objetos sem referências para inspeção e conferir recursos bloqueados tanto no original quanto na cópia. O FPDI lê as páginas da cópia. A gravação usa os bytes recebidos e o hash original. A inspeção não autentica assinaturas. Os limites e procedimentos de instalação constam no [guia do leitor](../operacao/deploy-pdf.md#leitor-do-acervo). Ver [PDFs modernos no acervo](../evidencias/Importacao-de-certificados/pdf-moderno/README.md).

**Acervo e comunicação · 26/12/2026.** `ImportExistingCertificate` inclui a data opcional no snapshot de cada revisão. `ArchiveRegistration` e `RegisterFormOption` verificam a autorização para importar e para criar o equipamento ou a unidade. `RegisterArchiveContact` cria um contato restrito e atualiza a seleção validada sem antecipar autorizações. A primeira revisão guarda o nome e o tipo da unidade. `ClaimCustomerPortalInvite` aceita a permissão de importação isolada somente para convite restrito com origem comprovada na entrega inicial vigente. `CertificateAccess` reconstrói os destinatários autorizados no servidor. `SendCertificate` registra uma entrega por contato e canal, distinguindo números de WhatsApp na importação, e despacha após o commit. O servidor compara a seleção com o estado dos contatos, números e acessos no momento da gravação. Na fila `certificates`, `DeliverCertificate` revalida o contexto da empresa, o PDF, a política de acesso e os dados de destino. WhatsApp exige Chait verificado, telefone e consentimento confirmados. A auditoria registra a confirmação. Um contato sem conta pode receber o aviso com o login, sem geração de convite. O convite só pode ser gerado em uma entrega de e-mail. Ver [prazo, equipamento e avisos](../evidencias/Importacao-de-certificados/prazo-envio/README.md).

**QR do acervo · 26/12/2026.** [ArchiveQr](../../app/Actions/Certificates/ArchiveQr.php) reserva a URL na abertura com `certificates.import_existing` em **Certificados**. A [rota do PNG](../../app/Http/Controllers/ArchiveQrController.php) exige a mesma permissão e o autor enquanto pendente. Depois do vínculo, exige a autorização `view` para o certificado. A importação consome a reserva uma única vez sob trava, na transação que registra a revisão. [Consulta pública](../../app/Services/Certificates/PublicCertificateVerification.php) usa o mesmo limite de requisições e a mesma rota das emissões. O prefixo `a-` separa o UUID v4 do acervo. A consulta exige empresa ativa e vínculo por empresa, cliente e revisão. A projeção mínima identifica a prestadora pelo nome registrado na importação. A URL completa fica preservada, inclusive se mudar a configuração do domínio.

**Fluxo documental · 24/12/2026.** [Execução e Certificados e laudos no Atendimento](../modulos/atendimento/SEND-PRD-Atendimento-Execucao-Certificados-v1.0.md) usa `RecordExecutionItem` para conclusão e `SaveCertificateDraft` para criação posterior. `AssignCertificateDraft` valida o estado e a atribuição sob bloqueio. A permissão `certificates.assign` pertence à categoria Certificados. `RequestTechnicalCorrection` registra o motivo vinculado à versão de origem.

**Acervo de certificados · 24/12/2026.** [ImportExistingCertificate](../../app/Actions/Certificates/ImportExistingCertificate.php) usa `certificates.import_existing` em Certificados. O arquivo privado é verificado antes da transação de autorização. A transação serializa a reserva, o vínculo do PDF, a troca da vigente, a política inicial e a auditoria. O envio explícito roda após o commit. A entrega inicial revalida a permissão de importar. Ações posteriores usam `certificates.publish`, gestão de contatos usa `customers.manage` e ajustes usam `numbering.manage`. [Testes e limites](../evidencias/Importacao-de-certificados/README.md).

## Atendimento centralizado · 23/12/2026

| Ponto de entrada | Comportamento local |
|---|---|
| [Transição](../../app/Actions/ServiceCases/TransitionCases.php) | O [comando](../../app/Console/Commands/TransitionServiceCases.php) `send:service-cases` simula por padrão e opera no contexto do titular. A Action exige `numbering.manage` e vínculo ativo. Confere série, vínculos, reservas e colisões antes da ativação explícita. Enquanto houver exceções no relatório, a aplicação fica bloqueada. |
| [Configuração](../../app/Models/ServiceCase.php) | A navegação segue `tenants.service_case_format`. O provisionamento inicial grava a série contínua desde 1, editável antes do uso. Empresas legadas sem formato mantêm as rotas anteriores até a conciliação. |
| [Acesso](../../app/Policies/ServiceCasePolicy.php) | [CaseAccess](../../app/Services/ServiceCases/CaseAccess.php) respeita as permissões de origem para fichas, documentos e rascunhos, incluindo OS diretas legadas. |
| [Fluxo](../../app/Services/ServiceCases/CaseFlow.php) | A etapa e as pendências são calculadas a partir dos documentos visíveis, custódia e execução. [CaseNavigation](../../app/Filament/Support/CaseNavigation.php) organiza as áreas da ficha. O [catálogo de status](../produto/Catalogo_de_Status.md) distingue rótulos calculados e estados persistidos. |
| [Edição](../../app/Actions/ServiceCases/EditCase.php) | Revalida versão, permissão e revisão de referência. Delega o preparo às Actions de cada documento. [CaseImpact](../../app/Services/ServiceCases/CaseImpact.php) calcula diferenças para consulta, sem conceder autorização. |

O processamento de propostas usa `lazyById(200)`. A conciliação reúne os grupos e outras coleções em memória, dentro de uma transação por empresa. Medir consumo e duração das travas em volume representativo antes de definir o processamento em lotes para o piloto. Para o piloto, conferir a série inicial, os contadores e as reservas da empresa antes de operar no destino (PV-09 e PV-12).

[Especificação DEV-ATD](../modulos/atendimento/SEND-PRD-Atendimento-Centralizado-v1.0.md) · [Evidências e limites](../evidencias/DEV-ATD/README.md)

## 1. Objetivo e limites

Implementar um monólito modular em PHP/Laravel, multiempresa, com foco na emissão e disponibilização segura de certificados. A arquitetura não altera o escopo funcional aprovado. Cálculos metrológicos, gestão de padrões, uso offline, assinaturas comerciais SaaS e automações de vencimento permanecem fora do MVP. O sistema não substitui a validação técnica do laboratório.

As seções 4, 7, 8 e 14 indicam pontos de entrada do código local. Confira `composer.json`, `composer.lock`, migrations, estrutura e testes antes de alterar a stack. Veja o [histórico por entrega](../historico/arquitetura.md) para a evolução da arquitetura.

## 2. Decisões de tecnologia

| Componente | Seleção técnica | Uso e limites |
|---|---|---|
| PHP | 8.5.x (aprovado) | Mesma série em desenvolvimento, CI, workers e produção; usar patch atualizado e validar a plataforma real |
| Laravel | 13.x | Versão estável documentada; fixar major e versionar lockfile |
| Banco | MySQL 8.4 LTS, InnoDB | Banco compartilhado e integridade por chaves compostas; mesma versão nos testes de integração |
| Painel interno | Filament 5.x | Resources para CRUD e páginas específicas para operações |
| Frontend | Livewire 4.x, Blade, Alpine e Tailwind CSS 4.x | Não adicionar React/Vue/Inertia em paralelo sem necessidade |
| Portal | [Rotas e controllers](../../routes/web.php) com [views Blade](../../resources/views/portal) e layout próprio | Sessão e cliente autorizados, sem funções administrativas |
| RBAC | Laravel Gates/Policies + RBAC relacional da modelagem | Uma única fonte de permissões; ver ADR-02 |
| Filas/cache | Redis e Laravel Queue | Publicação, envio de propostas e avisos de certificados. O ZIP do portal é gerado sob demanda. |
| PDF | Spatie Browsershot 5.x, Puppeteer e Chrome | Geração local com `PdfRenderer`. Validar fontes, paginação e dependências no destino. |
| QR | `endroid/qr-code` | Geração local, sem enviar dados a serviço externo. |
| PDF importado | `setasign/fpdi`, `setasign/fpdf` e qpdf para o acervo moderno | Preservar originais. Na execução técnica, manter o tratamento específico de documentos incompatíveis ou assinados. |
| Storage | Laravel Filesystem, disco privado local em dev e S3 compatível em produção | Sem acesso público ao bucket |
| Auditoria | `activity_logs` estruturado + eventos de domínio | Não depender de observer genérico para fatos técnicos |
| Qualidade | PHPUnit 12 e Laravel Pint | Testes de navegador com Puppeteer. |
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

O [lockfile](../../composer.lock) registra a seleção de pacotes. A DEV-002 inicializou o projeto Laravel 13 e a [DEV-008](../evidencias/DEV-008.md) verificou localmente a renderização de PDF e o QR. A validação no ambiente de destino pertence à implantação.

### 2.2 Baseline DEV-002 (17/12/2026)

Instalação nova sobre o repositório Git existente. PHP Herd 8.5.1 (CLI e FPM), Composer 2.11.2, Laravel 13.48.0, Filament 5.12.6, Livewire 4.4.13, Tailwind CSS 4.3.5, Vite 8.4.4, PHPUnit 12.5.50 e Pint 1.33.0. Node 22.21.1 e npm 10.9.4.

MySQL 8.4.13/InnoDB em Docker, porta local 3307, com bancos e usuários distintos `send_dev` e `send_test`. Redis 8.4.10 dedicado ao SEND na porta local 6380. O MariaDB e o Redis existentes nas portas 3306 e 6379 foram preservados. O servidor web permanece no Herd, em http://send.test. Os lockfiles são a referência das versões efetivamente resolvidas.

A DEV-002 validou o ambiente inicial, incluindo a conexão ao MySQL. Consulte a [configuração da integração contínua](../../.github/workflows/ci.yml) e o [esquema local atualizado](schema.md). Esta revisão não verificou a execução remota da integração contínua.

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
  Queue --> Worker[Worker Laravel: publicação e envios]
  Worker --> DB
  Worker --> Store
```

Uma aplicação, um repositório, um deploy web e processos de worker separados. Não introduzir microserviços, API REST genérica, CQRS, event sourcing, Kubernetes ou repositórios que apenas embrulham o Eloquent.

## 4. Organização das pastas

| Responsabilidade | Caminho no repositório |
|---|---|
| Casos de uso e serviços por domínio | [Actions](../../app/Actions) e [Services](../../app/Services) |
| Dados e autorização | [Models](../../app/Models), [Enums](../../app/Enums), [Policies](../../app/Policies), [migrations](../../database/migrations) |
| Painéis | [Providers Filament](../../app/Providers/Filament), [SaaS](../../app/Filament/Admin), [Resources](../../app/Filament/Resources), [Pages](../../app/Filament/Pages) e [componentes compartilhados](../../app/Filament/Support) |
| Portal, consultas públicas, arquivos e convites | [Rotas web](../../routes/web.php), [controllers](../../app/Http/Controllers) e [views](../../resources/views) |
| Processamento assíncrono e rotinas | [Jobs](../../app/Jobs), [comandos](../../app/Console/Commands) e [agendador](../../routes/console.php) |
| Testes | [Unit](../../tests/Unit), [Feature](../../tests/Feature) e [cenários de navegador](../../tests/Browser) |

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
- Os contratos Filament `FilamentUser`, `HasTenants` e `HasName` estão preparados. O painel empresarial usa ID `app`, `tenant(Tenant::class, slugAttribute: 'slug')` e `tenantMiddleware([ResolveTenantContext::class], isPersistent: true)`. O painel global usa ID `admin`. A seção 7 descreve o catálogo de permissões e a verificação de acesso. A flag `is_platform_admin` concede acesso ao painel global quando a conta está ativa; o contexto empresarial requer vínculo ativo como qualquer funcionário.
- A chave candidata única `tenant_user(tenant_id,id)` e a unicidade `tenant_user(tenant_id,user_id)` foram verificadas no MySQL 8.4 real. As FKs de relações futuras deverão referenciar a chave composta aplicável.

Validação local da DEV-003: MySQL 8.4.13, seis migrations aplicadas exclusivamente no banco de testes (incluindo as três do scaffold), suíte completa com 24 testes e 112 asserções aprovados, Pint e build Vite aprovados. A prova de FK composta utilizou uma tabela descartável de teste criada e removida no banco dedicado. Nenhuma tabela foi criada no banco de desenvolvimento.

G01 ratificado para a fundação: monólito modular, isolamento pelo ADR-01, RBAC próprio pelo ADR-02 e stack conforme ADR-07/08. A questão dos laudos multiativos permanece pendente até a etapa documental, antes das respectivas migrations.

## 7. Autorização (ADR-02)

A modelagem prevê `roles`, `permissions`, `role_permission`, `tenant_user_role`. A decisão aprovada em 17/12/2026 é preservar essas tabelas e aplicar RBAC por meio de um `PermissionResolver` pequeno e Laravel Gates/Policies, em vez de manter essas tabelas e as do Spatie simultaneamente. O Spatie laravel-permission com teams é uma alternativa madura, mas adotá-lo exigiria mapear seu esquema e validar constraints/vínculos do BRD antes das migrations. Se o projeto já o utiliza, avaliar a adaptação antes de trocar. Não criar duas fontes de verdade.

Catálogo de permissões globais estáveis (ex.: `work_orders.release`, `executions.record`, `certificates.approve`, `certificates.publish`, `certificates.cancel`, `customers.manage`). Papéis e atribuições são por tenant e configuráveis. Permissões de plataforma ficam em domínio separado. Proibir escalonamento de privilégios por edição do próprio papel quando não autorizado. Não usar `Gate::before` para transformar um administrador SaaS em signatário de todas as empresas.

Policies verificam vínculo ativo + contexto + permissão + propriedade/estado do recurso. Actions verificam adicionalmente pré-condições do negócio em transação. A aprovação exige permissão efetiva e aplica o critério da empresa. Por serviço, verifica também `technical_authorizations` por serviço, classificação, vigência e escopo validado. Acesso excepcional do administrador SaaS deve ser autorizado, delimitado e auditado; sem impersonação automática no MVP.

### 7.1 Fundação implementada na DEV-004

- O enum `PermissionKey` define o catálogo operacional e `PermissionSeeder` materializa as chaves. `PermissionResolver` exige contexto, empresa, usuário e vínculo ativos. Funcionários acumulam os papéis ativos. O titular em acesso total recebe o catálogo vigente. Por perfil recebe só as chaves reconhecidas do perfil ativo escolhido na empresa. Perfil inválido nega as operações. A capacidade vigente do emissor de um convite é verificada separadamente da sessão do destinatário.
- Os Gates operacionais usam `PermissionKey` e as Policies validam recursos e ações. `certificates.approve` exige serviço e classificação efetiva. No critério por perfil, a permissão cobre ambos os tipos de classificação. Por serviço, exige ainda autorização técnica vigente. Na publicação, `PublishCertificateRevision` revalida autorização, conteúdo aprovado, arquivos e impedimentos aplicáveis.
- `SaveRole`, `ManageRoleAssignment` e `DeleteRole` revalidam as Policies em transação serializada por empresa. Exigem `roles.manage` para perfis e `roles.assign` para atribuições. A delegação considera os poderes atuais e pretendidos. Só o titular em acesso total altera seus papéis ou edita perfil próprio. A exclusão individual ou em lote usa as mesmas permissões de **Administração e equipe**, inclusive `roles.assign` quando há atribuições. A confirmação vincula a seleção exata, nomes, situação, atribuições, permissões e impacto conjunto. A transação revalida todo o lote, retira apenas as associações dos perfis excluídos e registra um evento `role.deleted` por perfil. Qualquer impedimento cancela a operação inteira (RN-ACL-006, RN-AUD-001/008, CA-06/07 de Equipe e permissões).
- `ImportRoleTemplates` cria os perfis ausentes sob confirmação, com `roles.manage` e validação de delegação por `SaveRole`. O convite legado conserva Administrativo, Comercial e Técnico. O titular dispensa atribuições. Perfis personalizados, nomes e atribuições de empresas antigas são preservados.
- `TenantContext` resolve a seleção por vínculo na sessão. A troca via POST é exclusiva do titular ativo e invalida formulários Livewire anteriores por versão. Eventos registram o ator real, modo e perfil. Publicação e envio de propostas levam o perfil à fila para revalidação sem sessão. O lote mantém a seleção inclusive na recuperação de entregas.
- `ChangeCertificateApprovalMode` exige titular em acesso total. Revalida o impacto sob lock da empresa, registra auditoria, incrementa a versão do critério, invalida aprovações pendentes e impede publicação por solicitações antigas. A publicação confere o vínculo e a permissão atual de quem aprovou, incluindo o perfil de atuação registrado. As aprovações anteriores à migração seguem o critério por serviço na versão 1.
- No modo por serviço, `TechnicalAuthorizationResolver` verifica o vínculo, serviço do mesmo tenant, classificação, datas inclusivas no fuso civil do tenant e ausência de revogação. `ManageTechnicalAuthorization` exige autorização operacional específica, vínculo destinatário ativo, serviço referenciado, e atribui o concedente do contexto no servidor. A autoconcessão é recusada como proteção contra escalonamento. A revogação é preservada no registro, sem reativação ou alteração do conteúdo concedido. Textos livres de restrição exigem avaliação homologada: até PV-03, autorizações com notas de escopo não vazias não geram aprovação automática. A granularidade inicial não constitui homologação da competência técnica.
- `services` tem categoria, preços, modalidades, compatibilidades e padrões documentais. `technical_authorizations` referencia o serviço da mesma empresa e admite evidência privada.
- **DEV-012 implementada:** catálogo com `SaveService` e `SaveServiceCategory` sob a transação de autorização existente, Policies associadas à permissão `services.manage`, auditoria por entidade e FKs compostas. A identidade `services` permanece vinculada às autorizações técnicas. A indicação de acreditação do catálogo usa enum próprio para admitir `not_applicable` sem alterar as classificações da autorização técnica. O catálogo grava defaults importados sem template nativo; a aprovação de certificado continua obrigatória.
- `ActivityRecorder` registra mudanças de perfis, atribuições e autorizações técnicas nas Actions. A gravação em pivôs de autorização é centralizada nessas operações.

Na validação inicial da DEV-004, três migrations incrementais foram aplicadas somente no MySQL 8.4.13 de testes. Naquela etapa o banco de desenvolvimento estava vazio e passaram 43 testes, 223 asserções, Pint e build Vite. A implementação posterior inclui armazenamento de evidências, auditoria e fluxos documentais. PV-03 continua em aberto.

O [catálogo](../../app/Enums/PermissionKey.php) de 27/12 contém 38 chaves ativas nas [oito categorias](../../app/Filament/Support/PermissionGroups.php). Em **Certificados**, `certificates.import_existing` permite registrar o acervo anterior e `certificates.assign` permite transferir a elaboração entre pessoas habilitadas. A prova de etiqueta requer `certificates.print_label` na mesma categoria. `work_orders.cancel` é independente de `work_orders.close`. As cinco chaves históricas `service_cases.complete`, `service_cases.cancel`, `templates.manage`, `location_catalog.manage` e `sectors.create` constam em `RETIRED`. [SaveRole](../../app/Actions/Authorization/SaveRole.php) preserva os vínculos anteriores dessas chaves ao editar um perfil. [PermissionResolver](../../app/Services/Authorization/PermissionResolver.php) as ignora no acesso efetivo. Nas listas com [RendersPermissionSnapshot](../../app/Filament/Support/RendersPermissionSnapshot.php), o reaproveitamento de consultas de autorização termina com a renderização. Gravações e downloads exigem nova verificação.

**Seleção do coordenador da OS · 24/12/2026.** [PermissionResolver](../../app/Services/Authorization/PermissionResolver.php) usa a mesma consulta de concessões para resolver perfis e listar vínculos habilitados, incluindo o proprietário ativo. A lista usa `membersWith(PermissionKey::WorkOrdersManage)` sem consultar cada perfil individualmente. A Policy controla quem pode atribuir a terceiros. [ResolvePlanning](../../app/Actions/WorkOrders/ResolvePlanning.php) revalida a pessoa indicada sob a trava da empresa no salvamento e na liberação. A ficha usa a mesma validação ao confirmar alterações do planejamento.

### 7.2 Permissões de novos módulos e funcionalidades

**Retenção de clientes · CLI-04.** [CustomerPolicy::viewMetrics](../../app/Policies/CustomerPolicy.php) exige `customers.manage` e `customers.view_retention` em **Cadastros**. A segunda chave permite delegar a consulta dos indicadores, dos segmentos por cliente e da data do último serviço sem liberar documentos de outras áreas. [CustomerMetrics](../../app/Services/Customers/CustomerMetrics.php) autoriza a contagem e a filtragem, agrega por empresa e cliente e usa as mesmas condições nas duas consultas. O [modo demonstração](../../app/Filament/Support/HasDemonstration.php) é temporário e restrito ao proprietário em acesso total.

**Movimentação de equipamentos · ATV-04.** [AssetPolicy::viewMovement](../../app/Policies/AssetPolicy.php) combina `assets.manage` e `assets.view_movement` em **Cadastros**. [AssetMovement](../../app/Services/Assets/AssetMovement.php) autoriza as consultas, agrega os eventos por empresa, cliente e equipamento e cruza a última custódia com a OS correspondente. [AssetMovementPlan](../../app/Services/Assets/AssetMovementPlan.php) identifica vínculos vigentes. A página usa a consulta autorizada de Atendimentos para oferecer os atalhos em lote. A demonstração usa o componente compartilhado e exemplos em memória. Atualizar com `php artisan db:seed --class=PermissionSeeder` sem conceder a chave automaticamente.

Aplicam-se ADR-02, RN-TEN-002/003, RN-ACL-001/002/006 e EQ-01 a EQ-07. Ao projetar uma ação empresarial, verifique se uma permissão existente cobre o mesmo poder de decisão. Quando a ação precisar de delegação independente, registre uma chave própria. Documente a decisão junto à funcionalidade.

Para RN-ATV-008, manter `assets.manage` em **Cadastros**. A criação exige também acesso à ficha e à operação de origem ou a permissão de importação no acervo. `AssetPolicy` e `SaveAsset` revalidam a origem no servidor. [Cadastro rápido](Cadastros_Rapidos_Filament.md)

1. **Catálogo.** Em [PermissionKey](../../app/Enums/PermissionKey.php), defina uma chave estável, um rótulo com verbo de ação e uma descrição em português que explique o efeito, os limites e eventuais pré-requisitos. Inclua a execução de `PermissionSeeder` no procedimento de atualização do catálogo. Ele materializa as chaves ausentes sem concedê-las aos perfis.
2. **Categoria.** Em [PermissionGroups](../../app/Filament/Support/PermissionGroups.php), inclua cada chave exatamente uma vez. Escolha a categoria pela tarefa que o administrador procura ao montar o perfil. Por exemplo, compartilhar uma proposta fica em **Propostas comerciais** e configurar o modelo da mensagem fica em **Configurações da empresa**. Confira o resultado em **Equipe e permissões → Perfis**. A tela agrupa somente chaves delegáveis e omite categorias vazias.
3. **Autorização.** Use o resolvedor, Gates, Policies e Actions existentes. Proteja inclusive URLs diretas, ações Livewire, downloads e filas aplicáveis. O acesso total acompanha o catálogo automaticamente. Em atuação restrita vale apenas o perfil escolhido. Preserve empresa, vínculo, habilitação técnica e demais regras do fluxo. Avalie separadamente os modelos de primeiro provisionamento e mantenha intactos os perfis e atribuições existentes.
4. **Verificação.** Execute `vendor/bin/phpunit tests/Unit/PermissionGroupsTest.php` e os testes de autorização e da funcionalidade. O teste do catálogo identifica rótulos e descrições ausentes, chaves sem categoria e repetições. A revisão funcional confirma a adequação da categoria e do texto. Teste a operação permitida, a recusa sem permissão e o isolamento entre empresas.

| Categoria em Perfis | Tarefas relacionadas |
|---|---|
| Solicitações | Consultar, tratar e converter solicitações de clientes |
| Propostas comerciais | Elaborar, emitir, enviar e cancelar propostas, acompanhar envios e registrar decisões |
| Ordens de serviço | Planejar, liberar, atribuir, revisar, conciliar, concluir e cancelar ordens |
| Recebimento e execução | Registrar custódia, atendimento, execução e evidências |
| Certificados | Elaborar, conferir, aprovar, publicar, revisar e cancelar certificados e imprimir provas de etiquetas de calibração |
| Cadastros | Manter clientes, equipamentos, tipos de equipamento, serviços e unidades de clientes. Consultar retenção de clientes e movimentação de equipamentos |
| Administração e equipe | Gerir usuários, perfis, autorizações técnicas e consultar auditoria |
| Configurações da empresa | Configurar a empresa, integrações, modelos e numeração |

## 8. Superfícies e experiência de uso

| Superfície | Rota registrada | Acesso |
|---|---|---|
| Administração SaaS | `/admin` | Administradores da plataforma |
| Gestão empresarial | `/app/{tenant}` | Funcionários com vínculo ativo |
| Atendimento | `/app/{tenant}/atendimentos` e `/app/{tenant}/atendimentos/{record}` | Navegação ativa e autorização sobre os documentos de origem |
| Portal | `/portal/{tenant}` | Empresa ativa, transição sem bloqueio e vínculo autorizado por cliente e contato |
| Validação | `/certificate-verification/{token}` | Verificação pública da revisão, projeção mínima e limite de requisições |

O [portal multiusuário](../modulos/portal/SEND-PRD-Portal-do-Cliente-Multiusuario-v1.0.md) usa `customers.manage` em Cadastros para vínculos, escopo e convites. Em Certificados, `certificates.publish` controla concessões individuais e em lote, disponibilidade e envio. O convite restrito pode acompanhar a entrega. Um novo convite de acesso total exige também gestão de clientes. `PortalCertificates` aplica a política antes de paginar. `DeliverCertificate` revalida o contexto, a revisão, o PDF e as versões de contato e política depois do commit. O [TenantMailer](../../app/Services/Integrations/TenantMailer.php) exige origem HTTPS e SMTP ativo e verificado da empresa para convites, recuperação de senha e avisos por e-mail. A entrega externa precisa ser verificada com destinatários autorizados.

A edição de e-mail em `ManageCustomers` e a desvinculação em `ManageCustomerPortal` compartilham a transação. Cancelar convites e invalidar as versões anteriores de contato e vínculo preserva os demais clientes da conta. O bloqueio manual revoga as concessões. O envio direto pelos contatos usa `managePortal` para os dois canais e dispensa permissão de publicação. O link de login não confere acesso. O convite de uso único continua exclusivo do e-mail.

[PortalAccess](../../app/Services/Portal/PortalAccess.php) verifica se a empresa está ativa e se há bloqueio em `portal_transition_reports`. A consulta exige vínculo ativo, contato autorizado, cliente ativo e identidade correspondente ao e-mail do contato, sem duplicação no cliente. Se houver mais de um cliente autorizado, a seleção precisa ser explícita. A retenção do documento prevalece sobre a concessão.

A [recuperação de senha](../../app/Http/Controllers/PortalPasswordController.php) por link atende ao portal. O painel interno tem [troca autenticada](../../app/Filament/Pages/AccountProfile.php) e procedimentos de primeiro acesso. A recuperação interna por autoatendimento permanece em [análise](../planejamento/pendencias.md#1-lacunas-de-implementação).

Usabilidade: listas limpas, filtros de busca, formulários abertos sob demanda (painel lateral para cadastros simples, página dedicada para documentos e fluxos longos, modal para confirmações e interações breves). Endereço principal dentro do cadastro de clientes; permitir adicionar outros endereços/unidades no próprio cadastro, sem obrigar o usuário a operar uma tela de unidades separada. Isso mantém o relacionamento `customer_locations` sem impor complexidade de navegação. Ver o [mapa de telas](../ux/Mapa_Telas_Navegacao_MVP.md). OS deve mostrar execução real, revisão vigente, divergências e publicação por item. Não esconder tarefas críticas em modais encadeados. Interface do técnico funciona em celular, com feedback de carregamento, mensagens de erro e prevenção de envio duplicado. Não colocar painel complexo de indicadores de vencimentos nesta fase.

### 8.1 Shell implementado na DEV-005

O painel empresarial usa o provider do Filament, login, contexto revalidado a cada requisição com middleware persistente, tema Vite e Inter Variable local. A navegação usa Gates e as ações revalidam a permissão no servidor. A operação independe de ambiente, prefixo e dados de demonstração. O SMTP empresarial exige configuração ativa e verificada. O portal seleciona a empresa pelo vínculo autorizado e o transporte é isolado por envio, inclusive em processos persistentes.

[PanelAppearance](../../app/Filament/Support/PanelAppearance.php) define o tema compartilhado dos painéis empresarial e SaaS. O modo inicial é claro. O seletor nativo também oferece escuro e sistema. Ver [evidências de tema](../evidencias/Temas/README.md).

O padrão inicial teve aprovação técnica e visual em 17/12/2026. As [capturas e verificações da DEV-005](../evidencias/DEV-005/README.md) registram a primeira versão. O [mapa de telas](../ux/Mapa_Telas_Navegacao_MVP.md) acompanha a navegação atual.

### 8.2 Administração SaaS e configurações empresariais — DEV-006

- Painéis Filament separados: `/admin` usa guard `platform`, identidade global ativa e Policy de tenant. `/app/{tenant}` exige vínculo empresarial ativo e contexto revalidado. O operador SaaS não recebe vínculo, papel ou autorização técnica automaticamente.
- Cadastro, edição cadastral, ativação e desativação de empresas por Actions transacionais. Identificador de URL imutável após criação. Desativação preserva histórico e vínculos e invalida convites pendentes.
- Primeiro operador global criado pelo comando interativo `send:bootstrap-platform-admin`, uma única vez, sem senha fixa. O registro global de bootstrap é auditado.
- [CompanyReadiness](../../app/Services/Company/CompanyReadiness.php) confere cadastro da empresa, confirmação da numeração, serviço ativo em categoria ativa, compatibilidade com equipamentos e armazenamento privado. A verificação é obrigatória nas empresas com `setup_required_since` preenchido. A criação de solicitação e a proposta direta reavaliam os requisitos sob bloqueio da empresa, após reconhecer reenvios. O resultado remoto vem do [teste de armazenamento](../../app/Services/Company/CompanyStorageCheck.php) no cache por empresa, disco e configuração. A verificação manual exige `company.manage`. A [importação de séries](../../app/Actions/Numbering/ImportNumberingDefaults.php) usa `numbering.manage` e as ações de configuração na mesma transação. Ambas pertencem a **Configurações da empresa**. A importação de perfis pertence a **Administração e equipe**. Não há novas permissões.
- [SaveTenant::create](../../app/Actions/Platform/SaveTenant.php) valida o operador pela TenantPolicy e cria empresa, identidade inédita, vínculo, titularidade, catálogo de permissões e auditoria em transação única. O contexto temporário pertence ao titular e é limpo ao terminar. As unidades usam tipo livre. Em Cadastros, `customers.manage` permite manter unidades e `assets.manage` permite vincular e movimentar equipamentos. `location_catalog.manage` e `sectors.create` ficam aposentadas em `PermissionKey::RETIRED`, sem efeito e com as atribuições anteriores preservadas.
- [EmployeeFirstAccess](../../app/Actions/Authorization/EmployeeFirstAccess.php) exige `users.manage` e `roles.assign` em **Administração e equipe**. Cria usuário novo, vínculo e perfil delegável, com `ManageRoleAssignment` e auditoria em transação por empresa. Reemitir exige que o gestor possa delegar todos os perfis atuais. Contas compartilhadas e vínculos de portal impedem a emissão. A desativação do vínculo ou empresa invalida a temporária.
- [InitialPassword](../../app/Services/Authorization/InitialPassword.php) atende o cadastro de funcionários e o do [proprietário](../../app/Actions/Platform/OwnerFirstAccess.php). Gera senha temporária aleatória válida por 24 h, com hash separado da senha de autenticação. O painel mostra o segredo uma vez. A [entrada empresarial](../../app/Filament/Pages/CompanyLogin.php) limita tentativas, mantém a validação intermediária na sessão por até 10 minutos e só autentica pelo Filament após a troca. A transação bloqueia empresa, vínculo e usuário, revalida titularidade, validade e versão e consome a credencial. A reemissão do proprietário exige operador SaaS ativo, titular novo ainda pendente e empresa ativa. O login revalida o vínculo exato e sua condição de titular ou funcionário antes da troca. A suspensão invalida a senha inicial. O e-mail de conta existente é rejeitado no cadastro direto.
- Convite inicial de empresa legada e recuperação administrativa exigem justificativa, confirmação da senha atual do operador e destinatário por e-mail. Convite de 256 bits, hash SHA-256 persistido, validade de 30 minutos, uso único, limite de tentativas. O fragmento da URL evita transmissão em GET; a entrega usa origem configurada e transporte real de e-mail. O destinatário prova posse do convite; identidade existente confirma senha atual, identidade nova define a própria senha. A recuperação restabelece a administração por identidade verificada ou por administrador substituto. A recuperação de senha global é um fluxo distinto. Revogação explícita, novo convite ou desativação invalidam pendências. O aceite inicial grava vínculo, titularidade, três perfis e auditoria na mesma transação. A recuperação mantém o titular e pode delegar acesso por perfil sem restaurar modelos. Nenhum convite cria competência técnica. Para o legado, `DefineTenantOwner` exige aceite inicial inequívoco ou resolução única da pendência com operador SaaS, senha e justificativa.
- O [catálogo local](../../app/Services/Company/LocationCatalog.php) reúne países e territórios da extensão Intl e lê as UFs e cidades do [JSON versionado do IBGE](../../resources/data/ibge-municipalities.json). Os dados de referência são públicos e compartilhados. A tela consulta apenas a lista da UF selecionada. A validação no servidor confere a combinação e admite como exceção os valores anteriores da própria empresa mantidos no mesmo contexto. A [atualização manual](../../scripts/update-ibge-municipalities.php) roda fora do fluxo de cadastro e não altera registros empresariais. [Fonte e revisão do catálogo](../evidencias/Empresa/README.md#catálogo-de-estados-e-municípios).
- Em CFG-03, [UpdateCompanySettings](../../app/Actions/Company/UpdateCompanySettings.php) autoriza `company.manage` e passa a empresa ativa a [TenantProfile](../../app/Services/Company/TenantProfile.php). [CompanyFields](../../app/Services/Company/CompanyFields.php) valida os dados editados e preserva os valores anteriores equivalentes. O cadastro administrativo segue suas regras próprias. [BrazilianMasks](../../app/Services/Company/BrazilianMasks.php) fornece os formatos de inscrição estadual ao servidor e à [interface](../../resources/js/company-masks.js). A formatação inicial não altera o estado do Livewire. A validação e a gravação independem da consulta de CEP.
- O [campo de CEP](../../app/Filament/Support/PostalCodeField.php) chama o [controlador](../../app/Http/Controllers/PostalCodeController.php) por POST no painel autenticado. O servidor resolve a empresa pelo vínculo ativo e exige `customers.manage` em Cadastros para clientes e instalações ou `company.manage` em Configurações da empresa para CFG-03, conforme o perfil em uso. A consulta não recebe identificador de cliente e não grava dados cadastrais.
- [PostalCodeLookup](../../app/Services/Locations/PostalCodeLookup.php) envia apenas os oito dígitos ao [ViaCEP](https://viacep.com.br/) por HTTPS, sem redirecionar ou repetir a chamada. A conexão tem limite de 1 s e a requisição de 3 s. Confere CEP, UF e cidade no retorno e limita os textos sugeridos. Por empresa, o cache do Laravel guarda resultados válidos por 24 h e o SEND admite até 30 tentativas externas por minuto. Esse limite local reduz o risco de uso massivo. Falhas geram registro técnico sem o CEP ou corpo da resposta. [Verificação da integração](../evidencias/Cadastros/cep.md).
- `company.manage` permite configurar identidade, contatos, dados documentais e logotipo privado na empresa ativa, inclusive baixar o original. O vínculo ativo permite ver a miniatura da própria empresa. Ela substitui SEND e o nome da empresa na barra superior e acompanha o nome no seletor lateral. [CompanyLogoPreview](../../app/Filament/Support/CompanyLogoPreview.php) confere contexto, finalidade, estado e integridade ao gerar a imagem. A miniatura de navegação usa reamostragem proporcional com transparência até 336 × 132 px para a caixa de 112 × 44 px em telas de até 3×. Originais menores conservam a resolução. Somente essa miniatura fica em cache por até uma hora, com chave por empresa, dimensões de destino, identificador de arquivo e hash. A troca usa uma nova chave imediatamente. A imagem é incorporada ao painel autenticado e o arquivo continua privado. As integrações usam credenciais protegidas por empresa. O envio de propostas possui permissões próprias.
- `activity_logs` registra eventos administrativos e operacionais. A aplicação protege a escrita pelas Actions e conserva a autoria. Para garantia contra alterações externas, verificar os privilégios e controles da instalação alvo.
- Validação local: 66 testes e 380 asserções no MySQL real; Pint, Composer e build Vite aprovados. [Capturas reais](../evidencias/DEV-006/README.md) em desktop e celular. Entrega de e-mail validada por simulação de transporte; entrega externa ainda requer configuração e homologação.


### 8.3 Configurações → Comunicações → Integrações · DEV-INT-01

[MessageEvent](../../app/Enums/MessageEvent.php) separa propostas de avisos de certificado. [SaveMessageTemplate](../../app/Actions/Integrations/SaveMessageTemplate.php) exige versão esperada e valida o texto comum aos dois canais. Versões antigas por canal continuam preservadas. A fila do portal recupera a versão solicitada na empresa, interpola somente variáveis permitidas e usa o endereço do login. O convite de primeiro acesso conserva o fluxo próprio de ativação por e-mail.

`CommunicationSettings` compartilha título, navegação e a view das páginas `IntegrationSettings` e `MessageTemplates`. As rotas e autorizações das abas permanecem independentes. A preferência de edição antes do envio usa `UpdateCompanySettings::setMessageCustomization`, com `company.manage`, transação e auditoria. A gestão dos textos exige `message_templates.manage`. As duas chaves pertencem a **Configurações da empresa**.

`CommunicationQueue` registra no cache compartilhado por 60 segundos um sinal booleano do evento `JobPopping` na conexão configurada e fila `communications`. A consulta verifica pausa e usa o escopo de `CommunicationDelivery` para obter apenas contagens e a data mais antiga de cada estado aberto da empresa. O sinal informa atividade recente, sem garantir entrega. A consulta não inicia workers nem despacha jobs.

`IntegrationSettings` e `ManageIntegrations` reutilizam o Gate `company.manage`, `TenantContext`, `AuthorizationTransaction` e `ActivityRecorder`. A credencial usa entrada local sem vínculo com o estado público do Livewire. A edição exige HTTPS. Configuração e auditoria são gravadas juntas. No teste SMTP, o formulário aceita apenas o destinatário. A Action valida o endereço antes da trava e do limite de tentativas e o repassa ao transporte sem persistência. A conexão fica entre duas transações curtas que revalidam o acesso e a versão. Uma trava de 30 s e uma janela móvel de três tentativas em 60 s compartilham o cache Redis por empresa e canal.

`PublicDestination` verifica todos os endereços A e AAAA. A conexão usa um IP validado e o nome DNS original para TLS. O SMTP exclusivo usa Symfony Mailer com autenticação obrigatória, STARTTLS obrigatório ou TLS implícito e 5 s por operação. DNS e SMTP usam processos PHP CLI síncronos via Symfony Process, com entrada por stdin e um prazo total de 20 s incluindo o DNS. O ambiente web precisa de `proc_open` e PHP CLI 8.5 acessível. O POST HTTPS do Chait usa cURL sem proxy nem redirecionamentos, com 3 s para conectar, 5 s no total e resposta de até 16 KiB.

`CHAIT_ALLOWED_HOSTS` recebe nomes DNS exatos da instalação separados por vírgulas. Sem domínio autorizado, o Chait só permite consulta e desativação. O SMTP administrativo da plataforma, os convites, as filas e os fluxos de negócio permanecem independentes. Ver [operação e validações](../evidencias/DEV-INT-01/README.md).

### 8.4 Compartilhamento de propostas · DEV-INT-02

`ShareProposal` e `SendProposal` aplicam a Policy de proposta no contexto empresarial. A confirmação compara a prévia, bloqueia a proposta, grava o lote e agenda `DeliverProposal` após o commit. A fila `communications` transporta IDs. O worker usa `WithTenantContext`, revalida as condições, assume a pendência uma única vez e libera as travas do MySQL antes do SMTP ou POST HTTPS. O Chait tem trava adicional por empresa e destino. `ChaitWebhook::payload` limita o JSON de teste e o comercial a `event_id`, `whatsapp`, `nome` e `mensagem`. O teste usa dados fictícios. O envio preserva o UUID da entrega e o texto confirmado com o link resolvido. O webhook dedicado inicia o fluxo sem filtro por evento. A recuperação de resultado incerto exige conferência comercial.

A consulta sem sessão `GET /p/{token}` é exclusiva da proposta compartilhada e depende da vigência do link. A origem HTTPS vem da configuração. A projeção mínima resolve o digest, confere titularidade, hashes, prazo e vigência e lê o arquivo original com `PrivateFileContents`. Nunca redirecionar ao storage. A rota de certificados continua sem PDF. Omitir URL, consultas sensíveis, corpos e credenciais no proxy, nos logs e no monitoramento. Ver [operação e recuperação](../evidencias/DEV-INT-02/README.md).

### 8.5 E-mails institucionais para clientes

[InstitutionalEmail](../../app/Services/Integrations/InstitutionalEmail.php) compõe texto simples e HTML escapado pelo [modelo Blade fixo](../../resources/views/mail/institutional.blade.php). A proposta usa a identidade da revisão emitida, inclusive a referência da marca. Convites, avisos de acesso, recuperação e certificados usam a empresa autorizada no portal ou na operação interna. A leitura da imagem verifica empresa, finalidade, estado, chave e integridade, mesmo sem vínculo interno durante a recuperação. A imagem reduzida entra como PNG incorporado por CID. Sem imagem válida, o nome permanece visível.

[SendTemplateSample](../../app/Actions/Integrations/SendTemplateSample.php) exige `message_templates.manage` em **Configurações da empresa**. Confere a versão do modelo salvo, usa apenas o e-mail do operador e compartilha trava e limite de tentativas com o teste da integração SMTP. O envio da amostra para a própria conta exige SMTP verificado e usa conteúdo fictício. A prévia visual funciona sem SMTP. Nenhuma das duas operações gera links de acesso ou chama o Chait.

## 9. Campos técnicos e templates

- Em Cadastros e Atendimento, `SaveAsset::updateDetails` compara o estado original dos dados básicos e técnicos sob bloqueio. A gravação é única. `CaseAccess::equipmentCase` confere empresa, cliente, acesso e presença do equipamento na ficha. A complementação em execução e certificados mantém o fluxo técnico próprio.
- `RemoveCaseEquipment` revalida a prévia da remoção sob a mesma transação de autorização da custódia. O histórico do atendimento exibe o evento. A trilha de auditoria guarda os vínculos atingidos, sem expor especificações ou valores comerciais na prévia.

- `asset_type_versions` e `certificate_template_versions` preservam schemas com chaves estáveis e tipos permitidos (`text`, decimal, integer, date, enum, boolean, etc.). Especificações e resultados são JSON validados no servidor contra a versão associada.
- Um `SpecificationValidator` interpreta apenas tipos declarativos conhecidos; sem `eval`, PHP, Blade ou JavaScript informado por empresa. Regras de tamanho, faixa e obrigatoriedade; validação cruzada quando prevista no schema. O cadastro permanente valida os valores preenchidos e admite campos ausentes; [CertificateReviewReadiness](../../app/Services/Certificates/CertificateReviewReadiness.php) confere a presença dos campos obrigatórios na cópia dos dados do equipamento e valida os valores segundo a versão vinculada. Não aceitar campos desconhecidos sem política explícita de migração.
- O tipo técnico `range` usa `from` e `to` decimais exatos em uma chave. `SpecificationValidator::partialInput` normaliza vírgula e omite o par vazio na entrada. A validação do snapshot exige a estrutura completa para toda faixa presente. `CertificateSheet` formata a faixa em uma cópia para os templates versionados, que acrescentam a unidade. A faixa calibrada continua independente.
- Resultados metrológicos são dados de entrada da execução (strings decimais com unidade explícita onde necessário). Preservar precisão e representação; não recalcular nem inferir conformidade. Valores comerciais usam decimal/centavos e regra de arredondamento explícita.
- Templates nativos `pressure_gauge_accredited` e `pressure_gauge_non_accredited` mapeiam para views versionadas e allowlist de renderer. Não montar caminho de view com dados recebidos do usuário.
- Padrões utilizados são lista estruturada manual em snapshot técnico. Não criar módulo de padrões neste momento.
- Alteração de schema/template não migra documentos históricos automaticamente. Testes de regressão com fixtures sem dados reais sensíveis. A SEND precisa homologar os dois layouts e campos, inclusive textos e marcas de acreditação (PV-04).

## 10. Propostas, OS e execução (ADR-03)

**Vínculo no painel Adicionar equipamento · 27/12/2026.** [AddCaseEquipment](../../app/Actions/ServiceCases/AddCaseEquipment.php) resolve a linha vigente antes de salvar o vínculo. Em proposta, [assignEquipment](../../app/Policies/ProposalPolicy.php) autoriza o preenchimento de vagas pelo comercial em ficha aberta e proposta pendente de primeiro aceite. Manter `update` restrito ao rascunho. Para quem pode receber pela solicitação, usar a revisão operacional de `ItemEquipment::receiptDocument` e proteger preços e condições. Conferir a identidade tipada da linha sob bloqueio, inclusive na transição para OS. O interruptor de entrada determina se haverá evento de custódia. [Regra e critérios AC14/15](../modulos/atendimento/SEND-PRD-Servicos-e-Equipamentos-v1.0.md#44-vínculo-antes-do-recebimento).

**RN-PRO-010 · Cancelar negociação.** [CancelProposal](../../app/Actions/Proposals/CancelProposal.php) usa a transação de autorização e trava a proposta antes de revalidar a [política](../../app/Policies/ProposalPolicy.php). A ação reutiliza `proposals.manage` em **Propostas comerciais**, exige ausência de aceite em todas as revisões e registra `proposal.cancelled`. A revogação de links e o cancelamento dos envios pendentes ocorrem na mesma transação. O acesso público também verifica o cancelamento. A consulta dos arquivos privados e a devolução seguem as autorizações próprias.

`SaveProposalDraft` → `IssueProposalRevision` → `RecordProposalDecision` → `CreateWorkOrderFromProposal`. O primeiro aceite válido cria uma OS em **Aguardando abertura** ou reaproveita vínculo legado válido. A RN-OS-002 vale para todas as empresas. `WorkOrderPolicy` impede criação direta e `WorkOrderBuilder` exige a revisão aprovada e sua decisão. [StartWorkOrderPlanning](../../app/Actions/WorkOrders/StartWorkOrderPlanning.php) revalida empresa, permissão, estado e aceite em transação com bloqueio da OS. Registra a abertura, coordenação e auditoria uma vez. `UpdateWorkOrderDraft` só altera o plano em **Em planejamento**. A liberação inicial exige o aceite aplicado e a permissão `work_orders.release`. Mantêm-se `proposals.record_decision` em Propostas comerciais e `work_orders.manage` em Ordens de serviço. Nenhum perfil dispensa o aceite.

`RecordServiceExecution` e `RecordExecutionItem` registram visitas e fatos, inclusive divergências com o planejamento. Registrar um adicional não autoriza sua execução.

Manter status operacionais, comerciais, técnicos e documentais separados conforme modelo. Encerramento deriva dos itens e disposições válidas, não de um botão que altera `status` arbitrariamente. Não implementar motor de regras genérico nem conciliação comercial de saldo antes de PV-01/02/10. Autorizações técnicas e comerciais são distintas.

**Observações da proposta · RN-PRO-001/005.** A [conversão](../../app/Actions/CustomerRequests/ConvertCustomerRequest.php) inicia a nota comercial vazia. O [formulário](../../app/Filament/Resources/ProposalResource.php) consulta a origem autorizada em separado, sem incluir a nota interna no estado editável. Para proteger rascunhos já importados, [ProposalRevision](../../app/Models/ProposalRevision.php) compara os textos após remover espaços externos e uniformizar quebras de linha. Uma cópia integral fica fora da edição, da prévia e do snapshot de uma nova emissão. A gravação recusa a repetição integral com erro no campo. A regra abrange a preparação de revisões e preserva o PDF e o snapshot de cada emissão anterior.

**Revisão na confirmação · ATD-08.** [EditCase](../../app/Actions/ServiceCases/EditCase.php) confere a versão e o conteúdo confirmado, cria a revisão justificada e aplica todos os dados na transação com as mesmas permissões da revisão manual. Falhas preservam a versão emitida e eventuais pendências antigas. [ShareProposal](../../app/Actions/Proposals/ShareProposal.php) revalida a elegibilidade na cópia, na conferência, na confirmação e na fila. [RecordProposalDecision](../../app/Actions/Proposals/RecordProposalDecision.php) aplica a mesma restrição ao aceite antes da primeira OS.

**Edição comercial na ficha · RF-05 e RF-16.** [EmbedsProposalForm](../../app/Filament/Resources/ProposalResource/Pages/EmbedsProposalForm.php) separa os campos editáveis de atendimento e proposta. [SavesCaseItems](../../app/Filament/Support/SavesCaseItems.php) grava uma linha por vez. Cada gravação recompõe os demais campos a partir da versão protegida, passa pela autorização e confere a versão do documento. [SaveProposalDraft](../../app/Actions/Proposals/SaveProposalDraft.php) identifica as linhas importadas pendentes mantidas sem alteração sob bloqueio. A edição de outra parte do rascunho preserva essas pendências. A emissão mantém a conferência integral. O retorno usa destinos definidos pela aplicação e o atendimento vinculado. A [política](../../app/Policies/ProposalPolicy.php) exige `proposals.manage` em **Propostas comerciais** para editar e preparar revisões. A conversão continua exigindo `customer_requests.convert` em **Solicitações**.

Na ficha, [ManageCustomerRequests](../../app/Actions/CustomerRequests/ManageCustomerRequests.php) conclui a solicitação ao encaminhá-la. A partir daí, o comercial completa os itens no rascunho da proposta. A precificação da própria solicitação encaminhada é exclusiva do fluxo anterior. A [Policy da solicitação](../../app/Policies/CustomerRequestPolicy.php) exige consulta e `customer_requests.cancel` em ambos os fluxos. A ação exige rascunho e justificativa. Na ficha, é preciso ainda permitir mudanças, não ter proposta ou OS e devolver os equipamentos pendentes.

[CancelWorkOrder](../../app/Actions/WorkOrders/CancelWorkOrder.php) exige acesso à ficha e autorização para cancelar a OS. Confere a versão da ficha, a revisão liberada e a justificativa. A [Policy](../../app/Policies/WorkOrderPolicy.php) restringe a operação aos estados `draft`, `open` e `in_progress`. Uma OS cancelada admite devoluções pendentes. A conclusão usa [CompleteWorkOrder](../../app/Actions/WorkOrders/CompleteWorkOrder.php) e preserva os critérios de encerramento. Os [cenários de integração](../../tests/Feature/Proposals/CommercialIntegrationTest.php) cobrem solicitações, custódia, aplicação do aceite e cancelamentos.

### 10.1 Preço por classificação do serviço

Os comportamentos a seguir refletem a implementação local. O preço negociado cabe ao comercial (D1). As decisões D2 e D3 no [PRD de preços](../modulos/comercial/SEND-PRD-Precos-por-Classificacao-v1.0.md) ainda dependem de homologação.

- **Cadastro.** [SaveService](../../app/Actions/Services/SaveService.php) grava o padrão e as sugestões na transação autorizada por `services.manage` em **Cadastros**. Registra em auditoria o mapa de valores por classificação antes e depois da alteração. [Service](../../app/Models/Service.php) resolve apenas a classificação solicitada em `suggestedPriceFor()`. O preço único anterior serve à [revisão dos dados migrados](schema.md). Os campos de preço e a relação de preços ficam ocultos na serialização comum do serviço.
- **Solicitação.** [ManageCustomerRequests](../../app/Actions/CustomerRequests/ManageCustomerRequests.php) carrega as sugestões em lote e fixa a classificação e a sugestão ao selecionar ou substituir o serviço. Manter o serviço preserva a referência salva. O acesso ao pedido ou ao catálogo, isoladamente, não concede poder de negociação. Na conversão, [CustomerRequestItem](../../app/Models/CustomerRequestItem.php) prioriza o preço negociado, inclusive zero, depois a sugestão registrada e, se ausente, o valor atual da mesma classificação. Um preço legado sem classificação segue como manual para conferência.
- **Rascunho.** [ResolveProposalDraft](../../app/Actions/Proposals/ResolveProposalDraft.php) confere os itens sob a autorização comercial existente em **Propostas comerciais**. Exige classificação ao incluir ou editar a linha. A importação pode preservar pendências da solicitação. A edição individual compara as outras linhas com o rascunho bloqueado antes de aceitar pendências sem alteração. A referência é obtida do documento, da solicitação ou do catálogo da empresa. A troca de classificação com preço negociado exige decisão do comercial. A escolha de manter o valor ou usar a sugestão determina a origem salva. `CreateProposalRevision` copia classificação, referência, origem e valores da revisão de base.
- **Emissão.** [IssueProposalRevision](../../app/Actions/Proposals/IssueProposalRevision.php) confere a revisão e os impedimentos antes da reserva de número e revalida o conteúdo antes da formalização. A prévia em PDF e a emissão exigem classificação definida. **Não aplicável** é admitida se o serviço dispensa documento ou prevê laudo nessa classificação. A proposta comunica a previsão e o preço acordados. A OS recebe a previsão sem os preços comerciais. A confirmação técnica permanece na execução e na aprovação.

## 11. Numeração e concorrência (ADR-04)

Com Atendimento ativado, [CaseRegistry](../../app/Services/ServiceCases/CaseRegistry.php) reúne os vínculos na transação da origem sob trava da empresa. O primeiro salvamento válido atribui a referência da ficha com trava em `service_case_counters` por empresa e período. Na conciliação, referências legadas inequívocas são aproveitadas. Referências documentais distintas permanecem nos documentos originais.

| Operação | Método de [DocumentNumberAllocator](../../app/Services/Numbering/DocumentNumberAllocator.php) |
|---|---|
| [Emissão da proposta](../../app/Actions/Proposals/IssueProposalRevision.php) | `reserveForProposal` reserva antes da geração e `assignToProposal` confirma na formalização. |
| [Liberação da OS](../../app/Actions/WorkOrders/ReleaseWorkOrder.php) | `assignToWorkOrder` exige autorização da liberação e confirma o número na transação da OS. |
| [Identificação de certificado ou laudo](../../app/Actions/Certificates/PrepareCertificateIdentification.php) | `assignToCertificate` usa a identidade documental própria e confere a classificação com a execução. |

Proposta e OS novas da empresa ativada usam a mesma referência da ficha em registros tipados distintos com origem `inherited` e contador nulo. Sem ativação, seguem as séries documentais independentes. Certificados e laudos mantêm suas séries nos dois fluxos. A [prévia de Atendimento](../../app/Filament/Pages/NumberingSettings.php) lê o último contador da empresa e período sem reservá-lo. Com herança ativa, a página impede configurar ou ajustar isoladamente as séries de proposta e OS.

Para números gerados pela série documental, `DocumentNumberAllocator` reserva número em transação curta com `SELECT ... FOR UPDATE` (`lockForUpdate`) no contador de `document_sequence_counters`. Chave única por tenant/série/período; contador inicial criado com restrição única e estratégia explícita para corrida de inicialização. Persistir reserva em `document_numbers`, número formatado e snapshot da configuração. Restrições únicas são a última defesa contra duplicatas.

Período anual usa fuso do tenant; contínuo usa chave 0. Revisões mantêm número base. Reservas abandonadas e canceladas não são reutilizadas. Idempotência por identidade/solicitação evita nova reserva em reenvio. Não usar `MAX(number)+1`, contagem de registros ou timestamp como sequência.

Locks de domínio em ordem consistente (OS → item → certificado → revisão; reserva de número em transação própria quando necessário). Deadlocks podem ser repetidos de forma limitada apenas em operações idempotentes; evitar rede, Chromium e uploads em transações longas. Testar simultaneidade com conexões/processos distintos no MySQL, não com SQLite em memória.

**DEV-013 (17/12/2026):** `DocumentNumberAllocator` utiliza a transação de autorização existente para serializar a configuração e as reservas por tenant, seguida da trava da série e do contador. A inicialização de período ocorre sob essas travas, com restrição única no MySQL. Chave de solicitação única no tenant é consultada sob lock antes de alocar e vincula a tentativa à série/origem. Reserva persistida é devolvida nas repetições, inclusive se abandonada ou em período anterior. Configuração e ajuste verificam colisões com números registrados no período aplicável e outras séries ativas. Cada nova reserva verifica novamente a identificação normalizada, com constraint como defesa final. Ajuste de contador audita motivo e período; se a confirmação aberta no navegador pertencer a período anterior, a operação é recusada. A prévia utiliza somente leituras. O fuso civil é consultado da empresa sob lock durante a reserva e registrado no snapshot. A reserva deve estar confirmada por commit antes do uso em PDF, QR ou outros efeitos externos. A atribuição verifica o tipo documental e as revisões mantêm a referência da identidade. Numeração real, momento de reserva no fluxo e reclassificação sujeitam-se a G02/PV-09.

**Seleção automática na DEV-013.** A prévia e a primeira reserva usam os mesmos formatos de `NumberingDefaults`. A leitura da tela não grava registros. Para um tipo principal sem sequências, a primeira edição ou reserva cria o padrão sob a trava do tenant. `ConfigureDocumentNumbering` valida as escolhas, o formato e os conflitos, preserva os contadores e audita cada mudança de vínculo em uma transação. A página Filament `NumberingSettings` expõe somente edição e ajuste de contador. O servidor resolve os vínculos por tenant, tipo e finalidade sob trava. Ao salvar de novo ou retornar a um modo de certificados, recupera o vínculo existente, inclusive se estava pausado. Apenas uma finalidade prevista e ainda ausente pode ser inicializada. O ajuste revalida o modo de emissão e o período na confirmação. Se o tipo só tiver sequências legadas sem vínculo, a edição fica bloqueada até a conferência e vinculação inicial explícita pela operação interna. Essa operação é separada dos dados Livewire e não permite substituir vínculos configurados. A aplicação não deduz a finalidade a partir do prefixo ou da chave.

A API genérica de reserva da DEV-013 é `DocumentNumberAllocator::reserveForIssuance`. Recebe ator, tipo e chave idempotente. Para certificados exige ainda `TechnicalClassification` confirmada na execução (RN-SRV-005 e RN-CER-006), inclusive no modo único. A identificação e a aprovação seguem as operações próprias descritas nesta seção e na seção 12. A reserva seleciona a sequência dentro da transação, sem receber identificador de sequência do navegador. Configuração ambígua, incompleta ou sequência escolhida inativa bloqueia a nova reserva. A seleção e a classificação ficam no snapshot. Tentativas repetidas recuperam a reserva original antes de consultar a configuração atual. Tipo, origem ou classificação incompatíveis são recusados. Revisões preservam o vínculo original, conforme RN-NUM-004/008. A API interna da DEV-013 mantém a autorização de numeração e o uso de dados fictícios até G02.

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
```

O diagrama resume as transições implementadas. [CancelCertificateRevision](../../app/Actions/Certificates/CancelCertificateRevision.php) admite apenas a revisão publicada vigente. O eventual cancelamento de revisão já substituída e o estado conceitual `abandoned` exigiriam definição e implementação próprias. `Certificate` é identidade; `CertificateRevision` é versão. A publicação parcial é por documento/ocorrência apta, não por conclusão da OS inteira.

Fluxo técnico:

1. Criar revisão, reservar número/token no momento previsto e congelar snapshots de cliente, ativo, emissor, serviço e resultados. Gerar hash canônico com ordenação explícita de chaves e representação estável de decimais/datas; hash não equivale a assinatura digital.
2. Preparar PDF candidato nativo ou importado (QR antes da assinatura final). Arquivo privado; registrar SHA-256 dos bytes e relação com revisão. Um job de renderização não altera sozinho estado para `published`.
3. Submeter para conferência e aprovação. Registrar hash do conteúdo, hash candidato, autorização e evidências. Mudanças materiais invalidam aprovação. Conferência e assinatura conforme procedimento homologado.
4. Receber ou gerar PDF final permitido pelo fluxo homologado. Verificar que corresponde ao candidato aprovado; assinatura externa exige comprovação da cadeia candidato/final. Não presumir igualdade de hashes após assinatura nem aprovar qualquer PDF enviado posteriormente.
5. `PublishCertificateRevision` revalida escopo, versão esperada, autorização, pendências relevantes e arquivo privado `ready`. Em transação, marcar anterior como substituída, publicar nova, atualizar ponteiro vigente, gravar eventos, prazo e auditoria. Usar constraint de unicidade de revisão vigente conforme modelagem. Falha mantém versão anterior.
6. Publicação repetida para mesma revisão não cria número, PDF ou evento adicional indevido. Cancelar não reativa versão anterior. Alteração cadastral nunca modifica documento histórico.

Não implementar bypass de aprovação. PDF gerado/importado não significa documento publicado. Arquivo assinado não é editado para inserir QR; casos já assinados, históricos e exceções dependem de PV-05. Se não houver procedimento aprovado, manter documento em estado não publicável até tratamento autorizado. O QR verifica status no sistema, não prova criptograficamente que toda cópia apresentada coincide com o original.

## 13. PDF, QR e armazenamento (ADR-06)

**Prova de etiqueta · 27/12/2026.** A [política](../../app/Policies/CertificatePolicy.php) exige consulta e `certificates.print_label` para a revisão vigente publicada de um certificado interno nativo de manômetro com modelo numerado. [PrintCalibrationLabel](../../app/Actions/Certificates/PrintCalibrationLabel.php) confere os dados e a cronologia, compara a prévia antes de renderizar e revalida a autorização e a revisão sob trava antes de entregar o PDF. A auditoria registra `certificate.label_generated`. A [prova individual](../evidencias/Etiqueta-de-calibracao/2026-12-27/README.md) permanece identificada como **PROVA • SEM VALIDADE**.

**CER-02 · RN-CER-007/009/012.** A [rota privada da prévia](../../app/Http/Controllers/CertificateDraftPreviewController.php) exige a empresa ativa e `CertificatePolicy::view`. Para rascunho nativo, [CertificateSheet](../../app/Services/Documents/CertificateSheet.php) prepara o mesmo Blade versionado usado no envio para conferência. A consulta retorna HTML sem cache, sem chamar o Chromium, reservar número ou gerar arquivo. O editor compara `X-Certificate-Draft` com o identificador de estado da revisão antes de montar a folha. O [paginador de tela](../../resources/js/certificate-preview.js) isola o estilo do modelo e usa a [escala compartilhada](../../resources/js/sheet-zoom.js). A conferência exige o PDF candidato exato. O original importado apto, o candidato e o PDF final vêm do armazenamento privado conforme a situação da revisão.

O [PdfRenderer](../../app/Services/Documents/PdfRenderer.php) usa Browsershot com templates locais para recibos de entrega, revisões de certificado, propostas e ordens de serviço. Nas novas emissões de proposta e OS, não há marca de demonstração. O [modelo de manômetro v5](../../resources/views/pdf/pressure-gauge-reference-v5.blade.php) preserva o aviso **SEM VALIDADE TÉCNICA**. A emissão oficial depende das decisões técnicas da SEND e da saída versionada correspondente. O checksum cobre o Blade, os subconjuntos de Cambria normal e negrito e a marca SEND. O snapshot dos novos rascunhos nativos inclui o site e a referência ao logotipo privado do emissor (ID e SHA-256). A leitura valida empresa, finalidade e integridade. Na ausência de logotipo, só o CNPJ da SEND usa a imagem local. A [seleção de versão](../../app/Services/Certificates/PressureGaugeTemplate.php) usa a mesma família na prévia e na numeração de rascunhos compatíveis. Revisões já numeradas conservam a versão registrada. As prévias de rascunho continuam identificadas. A publicação do certificado passa pela fila. Requisitos de operação incluem rede externa desabilitada ou restrita, sem URLs arbitrárias, sem HTML/PHP de tenant, escape Blade e assets locais confiáveis. Executar Chromium com isolamento e usuário não privilegiado; não desabilitar sandbox indiscriminadamente. Homologar A4, tabelas multipágina, fontes, logotipos, caracteres e legibilidade do QR impresso. Para importação, não presumir suporte de FPDI a todos os formatos; rejeitar arquivo criptografado/ilegível ou encaminhar a tratamento manual.

O perfil empresarial e o cadastro da plataforma permitem informar a inscrição estadual e o site da empresa. Ambos são opcionais. O site fica no cadastro e aceita HTTP ou HTTPS, com HTTPS por padrão. Os modelos novos só exibem a inscrição estadual quando preenchida. A proposta captura `issuer.state_registration` na emissão, a OS captura `tenant.state_registration` na liberação e o certificado nativo usa `issuer_snapshot.state_registration` desde a criação do rascunho. Não preencher campos ausentes em revisões anteriores a partir do cadastro atual. PDFs importados, documentos já emitidos e a projeção pública do QR permanecem inalterados (RN-TEN-005).

Para novas propostas, [ProposalSnapshot](../../app/Services/Proposals/ProposalSnapshot.php) identifica `pdf.proposal-v8`. A revisão congela os rótulos de [PlannedMode](../../app/Services/PlannedMode.php) em `mode_labels`. A folha e o PDF leem esse mapa. Antes desse registro, a folha usava “Campo” e “Laboratório”. A consulta dessas emissões mantém a grafia original. O nome livre em `terms.reviewer_name` é exibido com escape Blade. Não consultar o usuário atual para preencher documentos históricos. A faixa usa a revisão fornecida por `CaseProposalSheet` na prévia e a revisão preservada em `revision_no` no PDF. O hash do modelo cobre as duas views da proposta, a marca da ficha, o CSS e o [paginador da v8](../../resources/js/proposal-pagination-v8.js). A prévia e o PDF selecionam o mesmo script pela versão do modelo. As propostas v3 a v7 e a folha operacional conservam o [paginador anterior](../../resources/js/proposal-pagination.js). O driver executa esse paginador com o JavaScript do documento desabilitado. A [folha compartilhada](../../resources/views/pdf/proposal-page-v7.blade.php) identifica a prévia como rascunho. Os modelos anteriores seguem reconhecidos para integridade do histórico.

Para arquivos, validar tamanho, extensão e MIME por conteúdo, armazenamento em quarentena quando aplicável, verificação antimalware antes de liberar (motor operacional a definir), nomes aleatórios, metadados de `stored_files`, checksum e prefixo `tenants/{tenant}/...`. Nunca aceitar path arbitrário do cliente. Sem `storage:link` para certificados privados. Downloads por controller/policy com revalidação ou URL temporária curta somente se política aceitar a janela de acesso após revogação; streaming autenticado é padrão conservador. Logs não incluem URLs secretas nem conteúdo técnico completo.

**R2 por empresa · DEV-007 / ADR-06.** [PrivateStorage](../../app/Services/Files/PrivateStorage.php) aceita somente `private`, `s3` e `r2`. No R2, monta um disco S3 por operação com o ID validado no servidor e o prefixo da instalação. Remove a ACL de objeto que o Flysystem envia por padrão, pois a [API do R2](https://developers.cloudflare.com/r2/api/s3/api/) não oferece esse recurso. O bucket precisa ser privado. A aplicação conserva a autorização, a chave por empresa e a verificação de integridade. `stored_files.disk` e `portal_download_batches.disk` mantêm o destino original inclusive após troca do padrão. O [provisionamento manual](../operacao/primeiro-deploy.md#cloudflare-r2) exige associação estável entre ambiente, conta, prefixo e IDs.

Storage e BD não formam uma transação única. Persistir arquivo imutável, verificar existência/hash e estado antes de publicar; reconciliar órfãos privados e falhas; não regenerar PDF publicado a partir de cadastros atuais. Validar backup e restauração conjunta de BD/arquivos.

[PublicCertificateVerification](../../app/Services/Certificates/PublicCertificateVerification.php) consulta o token UUIDv4 por revisão e devolve emissor, número, revisão, data de emissão, tipo de documento e situação. A consulta exige empresa ativa e token de revisão válido. Token de rascunho não mostra autenticidade; sem PDF público, cliente/TAG sensível ou resultados técnicos por padrão até PV-06. Aplicar rate limit, `noindex` e `Cache-Control: no-store` para impedir estado público obsoleto; não expor relações Eloquent/JSON completas. Data de próxima intervenção e autenticidade são conceitos independentes.

## 14. Filas, jobs e eventos

| Trabalho | Execução local |
|---|---|
| Publicação de certificado | Na fila `certificates`, [PublishCertificate](../../app/Jobs/PublishCertificate.php) delega a `PublishCertificateRevision` com identificação da solicitação e revalidação na fila. |
| Envio de certificado | [DeliverCertificate](../../app/Jobs/DeliverCertificate.php) usa a fila `certificates` para avisos por e-mail ou WhatsApp. A entrega revalida o acesso e a versão vigente. |
| Envio de proposta | [DeliverProposal](../../app/Jobs/DeliverProposal.php) processa entregas na fila `communications`. `send:recover-proposals {tenant}` é um comando de recuperação explícito. O lote mantém o perfil usado na solicitação. |
| PDF da OS | [GenerateOrderPdf](../../app/Actions/WorkOrders/GenerateOrderPdf.php) programa a geração após o commit da liberação em empresas ativadas. O callback executa diretamente, verifica autorização e hashes do snapshot e do modelo da revisão (`pdf.work-order-v5` para novas liberações, com data e hora no fuso da empresa e quantidade sem zeros à direita, versões v1 a v4 para as anteriores) e usa armazenamento privado. Falhas deixam a saída pendente. |
| Via operacional da OS | A [rota de impressão](../../app/Http/Controllers/WorkOrderPrintController.php) exige autenticação, contexto da empresa e consulta à ficha e à OS. Valida a revisão liberada vigente e o hash do plano quando há registro de saída. Reutiliza a [folha da ficha](../../resources/views/filament/service-cases/work-order-page.blade.php) e o paginador local sem depender do arquivo privado ou da permissão de liberar. Uma OS cancelada não oferece a via operacional. |
| PDF da proposta | [IssueProposalRevision](../../app/Actions/Proposals/IssueProposalRevision.php) trata o PDF comercial na emissão. |
| Armazenamento remoto | A cada dez minutos, [company:check-storage](../../routes/console.php) verifica empresas ativas com configuração inicial obrigatória em disco remoto. O [resultado](../../app/Services/Company/CompanyStorageCheck.php) expira após 30 minutos. |
| ZIP no portal | `PortalDownloadBatches` prepara o arquivo a pedido. `portal:expire-downloads` está agendado a cada dez minutos em `routes/console.php`. Conferir a execução do agendador no ambiente alvo. |

Jobs só são despachados depois do commit (`after_commit`/`afterCommit`). Usar retries/backoff, timeout inferior ao `retry_after` e chaves idempotentes persistentes; locks de fila/cache são auxiliares, não substitutos de constraints e estado. Registrar `failed_jobs`, contexto técnico não sensível e mecanismos de reprocessamento. Operação assíncrona mostra andamento, erro recuperável e botão de tentar novamente quando autorizado. Não prometer publicação automática por retry sem aprovação vigente.

[PortalDownloadBatches](../../app/Services/Portal/PortalDownloadBatches.php) prepara o ZIP de forma síncrona. Aceita até 15 revisões distintas e 20 MiB somados de PDFs, com expiração em 10 minutos. O download exige o vínculo do portal, a versão de acesso e a conferência de cada item do manifesto. Uma alteração de vigência ou perda de acesso impede a entrega. O eventual processamento em fila depende de medições e deve conservar essas verificações (PV-07).

## 15. Vencimentos

[SaveService](../../app/Actions/Services/SaveService.php) valida a periodicidade opcional em `services.manage` (Cadastros). [RecordExecutionItem](../../app/Actions/Executions/RecordExecutionItem.php) usa `executions.record` (Recebimento e execução) e as regras de responsabilidade da OS. Congela período e origem na ocorrência. [NextIntervention](../../app/Services/Interventions/NextIntervention.php) calcula em dias, meses ou anos sobre `performed_on`, sem passar para o mês seguinte quando o dia não existe. A interface reutiliza o cálculo do servidor. Omissão preserva os ajustes existentes e remoção explícita limpa o prazo.

Com documento obrigatório, [PublishCertificateRevision](../../app/Actions/Certificates/PublishCertificateRevision.php) registra `service_due_records` para a revisão publicada com equipamento. Sem documento, o registro da execução confirma a data na mesma transação da versão técnica, com autoria e vínculo à versão. [CurrentDueDateQuery](../../app/Services/Interventions/CurrentDueDateQuery.php) considera a cronologia real e só aceita confirmação vigente. O portal não consulta intervenções. As confirmações internas sem documento não ampliam o acesso do portal. Empates, cancelamentos e ausência de prazo mantêm os critérios de PV-08.

## 16. Auditoria e segurança

Registrar no mesmo commit da ação crítica o ator (vínculo), tenant, cliente quando aplicável, entidade, ação, motivo, mudanças relevantes, data e correlation ID. Eventos técnicos e aprovações são históricos próprios append-only. Não registrar senha, token de sessão ou conteúdo integral desnecessário. Não permitir edição/exclusão de logs pela UI; isso não garante inviolabilidade perante administrador de infraestrutura. Acesso excepcional global é registrado.

Autenticação com mecanismos do Laravel, proteção CSRF, cookies secure/HttpOnly, rate limits e rotação de sessão. A recuperação de senha por autoatendimento está [pendente](../planejamento/pendencias.md). MFA recomendado para administradores e signatários; política final a aprovar. Restringir carregamento de conteúdo externo, mass assignment, HTML não confiável e exports. Proteger dados industriais e pessoais; retenção, exclusão legal, backups e transferência de dados precisam de política da empresa. Não usar dados de clientes reais em seeds ou testes.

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
| Commercial | proposta sem ativo individual, aprovação manual, bloqueio de OS direta | CA-03 |
| WorkOrders/Executions | adicionais, substituição, ausência, histórico preservado, campo sem recebimento, conciliação por item | CA-04/05 |
| Certificates | aprovação vinculada a hash, pendência impeditiva, publicação parcial, dois templates, importação, falha de arquivo, revisão imutável | CA-06/07/10 |
| PublicVerification | token correto, rascunho, substituído, cancelado, sem PDF ou dados privados | CA-08 |
| Portal | downloads autorizados, ZIP, revogação entre geração/download, vínculos independentes por contato e retenção prioritária | CA-02/09 |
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
| 06 | Renderizador de PDF substituível e storage privado | Implementação local, validar a infraestrutura de destino |
| 07 | Filament 5/Laravel 13, Livewire 4 e Tailwind 4 | Aprovado em 17/12/2026 |
| 08 | PHP 8.5.x em desenvolvimento, CI, produção e workers, com validação de plataforma real do Composer | Aprovado em 17/12/2026; ambiente local verificado, destino de produção pendente até a implantação |

PV-01 a PV-12 continuam abertos conforme BRD. A modelagem atual vincula o certificado interno a uma ocorrência. Definir com a SEND se será necessário um laudo para vários equipamentos antes de ampliar esse modelo. Antes de publicação oficial, validar assinatura e QR, conteúdo público, modelos acreditados/não acreditados, escopo do signatário e autorização de campo com SEND. Não presumir que conformidade técnica foi homologada.

## 20. Operação e homologação

Consulte o [mapa de telas](../ux/Mapa_Telas_Navegacao_MVP.md), as [pendências do piloto](../planejamento/pendencias.md) e a [evidência de operação local](../evidencias/DEV-042/README.md).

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
