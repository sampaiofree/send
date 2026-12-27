# Modelagem lógica de dados — Gestão de Serviços de Inspeção e Certificados

**Base v0.1 de 16/12/2026** · Revisão documental de 27/12/2026 · Modelo lógico e decisões de integridade. Para os nomes físicos, consulte o [inventário do MySQL](schema.md).

[Índice](../README.md) · [Módulos](../modulos/README.md) · [Implementação local](../planejamento/estado-atual.md) · [Pendências e decisões](../planejamento/pendencias.md)

[Diagrama](#3-diagrama-lógico) · [Esquema físico](schema.md) · [Isolamento](#15-integridade-referencial-e-isolamento-multiempresa) · [Concorrência](#16-transações-e-concorrência) · [Testes](#19-cobertura-de-requisitos-e-testes-de-integridade)

**Cliente piloto:** SEND Metrologia e Engenharia

**Referências:** [PRD_1.md](../produto/PRD_1.md) v0.1 e [BRD_2.md](../produto/BRD_2.md) v0.1.

**Destino:** Laravel / MySQL compartilhado, monólito modular, arquitetura multiempresa.

## Execução e certificados

**Cadastros no acervo · 26/12/2026.** `certificates.customer_location_id` é opcional, exclusivo do acervo e vinculado ao cliente e à empresa. `customer_snapshot.location` preserva identificação, nome e tipo entre revisões. A autorização usa `portal_certificate_grants`. `customer_portal_invites.archive_delivery_id` vincula o convite inicial restrito à entrega pelo mesmo cliente, empresa e contato.

**Importação e entrega · 26/12/2026.** `certificate_revisions.archive_next_due_date` é uma data opcional exclusiva do acervo. Preservar cada revisão sem criar registros de prazo operacional. A entrega inicial permite um e-mail e vários telefones distintos por contato autorizado. Para WhatsApp, a chave de destino usa o HMAC do telefone vinculado à empresa e ao contato. `portal_certificate_deliveries.template_version` identifica a versão comum do evento `certificate_available` da empresa. Entregas anteriores sem versão usam o padrão.

**QR do acervo · 26/12/2026.** Uma tentativa pertence à empresa e ao membro que iniciou a importação. `archive_qr_reservations` guarda UUID v4 e URL pública. Cliente e revisão começam nulos e são preenchidos juntos ao confirmar. Uma revisão histórica pode ter zero ou uma reserva vinculada. A reserva vinculada é permanente. A empresa que importou fica identificada por `issuer_snapshot.legal_name`. O token das emissões internas em `certificate_revisions.public_token` continua separado.

**Elaboração · 24/12/2026.** `certificate_revisions.drafter_membership_id` é opcional, com FK composta por empresa para `tenant_user`. `assignment_version` invalida edições anteriores à mudança de responsável. O criador permanece em `created_by_membership_id`. O evento `execution.correction_requested` referencia a versão técnica que motivou o pedido. Ver [Execução e Certificados e laudos no Atendimento](../modulos/atendimento/SEND-PRD-Atendimento-Execucao-Certificados-v1.0.md).

**Acervo anterior · 24/12/2026.** Em certificados e revisões, `origin` distingue `internal` de `archive`. A FK composta preserva empresa, cliente, certificado e origem. Apenas o acervo dispensa execução e data do serviço. O vínculo opcional `certificates.asset_id` respeita o mesmo cliente. `original_revision` preserva zeros e `revision_no` define ordem e unicidade. O PDF final é o original. Ver [esquema](schema.md).

**Execução de serviços · 24/12/2026.** Em `service_execution_items`, `queued` suspende a edição sem apagar o último responsável. `assignment_version` distingue reassunções. `owns_equipment_link` identifica o vínculo operacional removível. `cancelled` conserva o histórico. Em `technical_records.data.document`, o complemento nativo acompanha a versão técnica. `execution_discrepancies.commercial_addition` identifica o adicional explícito. `execution_notices` vincula destinatário e divergência da mesma empresa com entrega única e leitura independente.

## Vínculos de equipamentos · 24/12/2026

A identificação explícita em `service_case_assets` independe dos movimentos de custódia e das linhas contratadas. Ela acompanha a ficha na conversão e permanece quando se remove um vínculo de serviço.

Em RN-ATV-008, a criação operacional grava `assets`, `service_case_assets` e a auditoria em uma única transação. A relação permite reutilizar o ativo em vários atendimentos. O acervo e os registros anteriores podem existir sem essa relação. A remoção explícita preenche `removed_at` e `removed_by_membership_id` com FK composta. Uma chave única por empresa, atendimento, equipamento e `active_slot` (1 se ativo, NULL se removido) permite nova inclusão em outra linha. A auditoria também registra os itens diretos e os vínculos múltiplos atingidos, inclusive quando não havia uma identificação explícita.

A quantidade inteira positiva de um serviço com equipamento independe do tipo informado. O campo legado asset_id indica uma unidade específica. A relação [service_item_assets](schema.md#vínculos-de-equipamentos--24122026) representa a identificação progressiva das demais linhas e preserva a origem entre etapas. No painel de inclusão, um vínculo sem entrada usa `origin=assignment` na linha vigente, inclusive em proposta emitida. Não grava evento em `asset_custody_events` nem modifica a linha comercial congelada.

## Atendimento centralizado · 23/12/2026

**Operação empresarial · 24/12/2026.** A criação empresarial inicializa o JSON `tenants.service_case_format`. O primeiro atendimento cria o contador na mesma transação. Os registros históricos com finalidade `demo_pdf` e as atribuições antigas de `templates.manage` permanecem legíveis para compatibilidade, sem conceder acesso operacional.

As migrations 000061 e 000062 acrescentam a configuração opcional em `tenants.service_case_format`, contador em `service_case_counters` por empresa e período, `service_cases` e `work_order_documents`. O atendimento tem unicidade por empresa e número normalizado, chave de origem e cada vínculo. As referências opcionais à solicitação, proposta e OS incluem empresa e cliente. Ao menos uma origem é obrigatória. O responsável pela abertura referencia o vínculo empresarial.

A migração 000063 registra a modalidade padrão por solicitação e por revisão de proposta ou OS. Na solicitação, `planned_mode` guarda a escolha manual do item. Na proposta e na OS, `mode_override` guarda a exceção e `planned_mode` registra a modalidade efetiva. A modalidade fixa do serviço prevalece sobre a exceção e o padrão. A migração mantém os dados dos itens antigos e não recalcula documentos emitidos.

A migration 000065 acrescentou `service_cases.status` (aberto por padrão), `closed_at`, `closed_by_membership_id` e `closure_reason`. A migração 000068 renomeia o campo para `legacy_status` e mantém o índice e os encerramentos antigos. Novas fichas deixam o campo nulo. A restrição de `customer_requests.status` admite `completed` e preserva os códigos anteriores. A criação da proposta registra o vínculo em `customer_request_conversions` sem alterar a solicitação concluída. A migration 000066 trata do cancelamento da OS com `operational_status=cancelled`, o campo existente `cancelled_at`, `cancelled_by_membership_id` e `cancellation_reason`. As FKs de responsáveis incluem a empresa. As verificações do MySQL distinguem cancelamento antes e depois da liberação, sem retirar a referência à revisão liberada. A 000065 conservou os cancelamentos anteriores de solicitações avulsas sem inventar um responsável histórico. Em [ServiceCase](../../app/Models/ServiceCase.php), `closed_at` preserva o bloqueio de mudanças em fichas encerradas no fluxo anterior. A etapa visível da ficha é derivada dos documentos autorizados. Ver o [catálogo de status](../produto/Catalogo_de_Status.md).

A migração 000064 acrescenta dois campos opcionais a `service_cases`. A chave estrangeira composta de `tenant_id` e `internal_assignee_id` referencia o vínculo em `tenant_user`. A data `internal_delivery_date` é uma previsão interna. Ambos usam a versão da ficha e o evento `service_case.follow_up`, sem integrar os dados impressos ou os snapshots. Nenhum valor anterior foi copiado.

O campo `commercial_changes` preserva pendências comerciais anteriores à criação do rascunho na própria confirmação. As novas alterações comerciais passam diretamente à revisão em rascunho, com referência à base e motivo. O campo `planning_changes` mantém a preparação operacional separada com versão otimista. O rascunho documental existente continua sendo o conteúdo de trabalho na sua etapa. O número documental de origem `inherited` tem contador nulo e referência ao atendimento em `format_snapshot`. A saída privada `work_order_pdf` tem vínculo único à revisão, hash do snapshot e identificação e hash do modelo. A ausência do arquivo em uma linha de saída indica geração pendente. Revisões legadas sem linha continuam em consulta.

[Especificação DEV-ATD](../modulos/atendimento/SEND-PRD-Atendimento-Centralizado-v1.0.md) · [Evidências e limites](../evidencias/DEV-ATD/README.md)

## 1. Objetivo e limites

Os relacionamentos e critérios abaixo orientam a evolução do esquema. A estrutura física é definida pelas [migrations](../../database/migrations). O [inventário local](schema.md) distingue nomes implementados e propostas conceituais. O [histórico](../historico/dados.md) preserva a sequência inicial e os registros por entrega.

O dicionário reúne propostas técnicas e notas das migrations. Os parágrafos identificados por DEV descrevem a evolução na ordem de entrega. Para o resultado consolidado, ver o [esquema físico](schema.md). As decisões pendentes PV-01 a PV-12 do BRD continuam abertas, principalmente homologação dos modelos, assinatura e autorização em campo.

## 2. Convenções de modelagem

- Tabelas e colunas em inglês, `snake_case`; tabelas no plural, exceto pivôs conforme convenção Laravel. Interface em português.
- Chave primária interna: `BIGINT UNSIGNED` (`id`), autoincremento. IDs internos não são mecanismo de autorização. QR usa token público aleatório independente; não expor sequências internas como prova de autenticidade.
- MySQL com InnoDB, `utf8mb4`, modo estrito, datas/horas técnicas armazenadas em UTC. Datas civis e metrológicas sem horário: `DATE`. Fuso por tenant, sugerido `America/Sao_Paulo` para a SEND.
- Valores financeiros `DECIMAL`, nunca `FLOAT`. Quantidades comerciais/planejadas `DECIMAL(12,3)` para admitir diárias/horas; quando representam equipamentos individualizados, exigir inteiro positivo. Resultados metrológicos não são calculados pelo sistema: valores fornecidos podem ser preservados como strings decimais de precisão e unidade explícitas.
- Estados em `VARCHAR(32)` com enum PHP e restrição `CHECK` quando aplicável; não usar enum nativo MySQL como requisito. Transições são regras de domínio, não mera edição do campo.
- `JSON` para especificações técnicas tipadas, snapshots e detalhes variáveis; relações, chaves, filtros frequentes e status em colunas relacionais.
- Exclusão física restrita a cadastros/rascunhos sem referências, quando autorizada. Preferir desativação em cadastros; documentos formalizados, execuções e histórico não são apagáveis pelo fluxo comum. FKs históricas com `RESTRICT`/`NO ACTION`.
- Todas as tabelas empresariais têm `tenant_id` obrigatório, inclusive filhos e pivôs. As exceções globais serão expressas no dicionário. Em tabelas com cliente, `customer_id` é obrigatório quando a entidade pertence a um único cliente.
- `created_at`, `updated_at` em tabelas mutáveis; `created_at` em registros append-only. Horário de criação não substitui data real do serviço, aprovação ou autorização.

### 2.1 Legenda do dicionário

`PK` = chave primária; `FK` = chave estrangeira; `UQ` = unicidade; `IDX` = índice. `!` indica obrigatório; `?` indica anulável. Tipos abreviados: `id` = BIGINT UNSIGNED, `str(n)` = VARCHAR(n), `text` = TEXT, `bool` = BOOLEAN, `date` = DATE, `ts` = DATETIME(6), `json` = JSON, `uint` = INT UNSIGNED, `money` = DECIMAL(14,2), `qty` = DECIMAL(12,3), `hash` = CHAR(64) hexadecimal. Salvo indicação, `id! PK`, `tenant_id! FK tenants`, timestamps e índices de contexto são implícitos. O dicionário enumera colunas de negócio; as migrations definirão tamanhos e nomes físicos finais mantendo estas garantias.

## 3. Diagrama lógico

```mermaid
erDiagram
    TENANTS ||--o{ TENANT_USER : memberships
    USERS ||--o{ TENANT_USER : joins
    TENANTS ||--o{ CUSTOMERS : serves
    CUSTOMERS ||--o{ CUSTOMER_CONTACTS : contacts
    CUSTOMERS ||--o{ CUSTOMER_PORTAL_USERS : accesses
    CUSTOMER_CONTACTS o|--o{ CUSTOMER_PORTAL_USERS : identifies
    CUSTOMER_CONTACTS ||--o{ PORTAL_CERTIFICATE_GRANTS : receives
    USERS ||--o{ CUSTOMER_PORTAL_USERS : authenticates
    CUSTOMERS ||--o{ CUSTOMER_LOCATIONS : owns
    CUSTOMERS ||--o{ ASSETS : owns
    ASSET_TYPES ||--o{ ASSETS : classifies
    ASSET_TYPES ||--o{ ASSET_TYPE_VERSIONS : defines
    ASSET_TYPES ||--o{ ASSET_TYPE_SERVICE : supports
    SERVICES ||--o{ ASSET_TYPE_SERVICE : accepts
    SERVICES ||--o{ SERVICE_CLASSIFICATION_PRICES : suggests
    CUSTOMERS ||--o{ SERVICE_CASES : requests
    SERVICE_CASES ||--o{ SERVICE_CASE_ASSETS : includes
    ASSETS ||--o{ SERVICE_CASE_ASSETS : identified
    SERVICE_CASES o|--o| CUSTOMER_REQUESTS : tracks
    SERVICE_CASES o|--o| PROPOSALS : tracks
    SERVICE_CASES o|--o| WORK_ORDERS : tracks
    CUSTOMER_REQUESTS ||--o{ CUSTOMER_REQUEST_ITEMS : contains
    CUSTOMERS ||--o{ PROPOSALS : receives
    PROPOSALS ||--o{ PROPOSAL_REVISIONS : versions
    PROPOSAL_REVISIONS ||--o{ PROPOSAL_ITEMS : contains
    PROPOSALS o|--o| WORK_ORDERS : originates
    PROPOSAL_REVISIONS o|--o| WORK_ORDERS : initial_acceptance
    CUSTOMERS ||--o{ WORK_ORDERS : requests
    WORK_ORDERS ||--o{ WORK_ORDER_REVISIONS : plans
    WORK_ORDER_REVISIONS ||--o{ WORK_ORDER_REVISION_ITEMS : contains
    WORK_ORDERS ||--o{ SERVICE_EXECUTIONS : visits
    SERVICE_EXECUTIONS ||--o{ SERVICE_EXECUTION_ITEMS : records
    WORK_ORDER_REVISION_ITEMS o|--o{ SERVICE_EXECUTION_ITEMS : planned_origin
    ASSETS o|--o{ SERVICE_EXECUTION_ITEMS : serviced
    WORK_ORDER_REVISIONS ||--o| WORK_ORDER_DOCUMENTS : generates
    CUSTOMER_REQUESTS o|--o{ ASSET_CUSTODY_EVENTS : custody
    WORK_ORDERS o|--o{ ASSET_CUSTODY_EVENTS : custody
    ASSETS ||--o{ ASSET_CUSTODY_EVENTS : received
    SERVICE_EXECUTION_ITEMS o|--o{ ASSET_CUSTODY_EVENTS : reference
    SERVICES ||--o{ SERVICE_EXECUTION_ITEMS : performed
    SERVICE_EXECUTION_ITEMS ||--o{ TECHNICAL_RECORDS : versions
    WORK_ORDERS ||--o{ EXECUTION_DISCREPANCIES : flags
    EXECUTION_DISCREPANCIES ||--o{ DISCREPANCY_AFFECTED_ITEMS : impacts
    SERVICE_EXECUTION_ITEMS o|--o{ CERTIFICATES : produces
    CUSTOMERS ||--o{ CERTIFICATES : receives
    CERTIFICATES ||--o| PORTAL_CERTIFICATE_POLICIES : controls
    CERTIFICATES ||--o{ PORTAL_CERTIFICATE_GRANTS : grants
    CERTIFICATE_REVISIONS o|--o| ARCHIVE_QR_RESERVATIONS : links
    CERTIFICATES ||--o{ CERTIFICATE_REVISIONS : versions
    CERTIFICATE_TEMPLATE_VERSIONS o|--o{ CERTIFICATE_REVISIONS : renders
    CERTIFICATE_REVISIONS ||--o{ CERTIFICATE_REVIEW_EVENTS : reviews
    CERTIFICATE_REVISIONS ||--o{ CERTIFICATE_REVISION_FILES : files
    STORED_FILES ||--o{ CERTIFICATE_REVISION_FILES : stores
```

O diagrama mostra as relações principais, sem todos os vínculos auxiliares. Relações opcionais são detalhadas no dicionário. `work_orders` não contém resultados técnicos; `service_execution_items` não é reescrito quando o planejamento muda; `certificates` identifica o documento permanente e `certificate_revisions` contém cada versão.

## 4. Multiempresa, identidade e acesso

### 4.1 `tenants` — empresas prestadoras do SaaS (global)

| Colunas | Tipo / finalidade |
|---|---|
| `id` | id! PK |
| `slug` | str(100)! UQ global, identificador de contexto |
| `owner_membership_id` | bigint unsigned preenchido na transação de cadastro. Admite nulo até o aceite ou resolução do legado. FK restritiva `(id, owner_membership_id) → tenant_user(tenant_id, id)` |
| `legal_name`, `trade_name` | str(255)! / str(255)? |
| `tax_id` | str(20)? CNPJ normalizado; não é a chave do tenant |
| `state_registration` | str(20)? Inscrição estadual da emitente. Preserva zeros iniciais e pontuação. Valor em branco grava `NULL`. |
| `email`, `phone` | str(255)? / str(40)? |
| `website` | str(255)? URL HTTP ou HTTPS da empresa, opcional. Valor em branco grava `NULL`. |
| `address` | json? endereço estruturado. Em CFG-03, novas seleções gravam o nome do país em `country`, a sigla da UF em `state` e o município em `city`. No exterior, estado e cidade são textos livres. Códigos IBGE ficam no catálogo local. |
| `timezone` | str(64)! |
| `service_case_format` | json? formato que ativa a identidade centralizada do Atendimento |
| `certificate_approval_mode` | str(16)! Critério de aprovação. A migração preservou `service` nas empresas anteriores. Novas empresas começam em `profile`. |
| `certificate_approval_version` | bigint unsigned! Versão inicial 1. Incrementada na troca do critério para revalidar as aprovações. |
| `setup_required_since` | timestamp? preenchido na criação da empresa. Nulo nas anteriores à migration 2026_12_26_235902. |
| `numbering_confirmed_at` | timestamp? primeira confirmação explícita da numeração de Atendimento, sem reserva de número. O evento `service_case.numbering_confirmed` identifica o responsável. |
| `status` | str(32)! `active`, `inactive` |

Em CFG-03, um novo CNPJ é gravado sem pontuação, com letras em maiúsculas. Alterações de telefone brasileiro e de `address.postal_code` brasileiro gravam sequências de dígitos em texto, incluindo o DDD no telefone. A máscara não migra dados anteriores e o cadastro da plataforma mantém as regras existentes.

`IDX(status)`. Um único perfil de empresa emissora por tenant. Outros CNPJs de faturamento podem ser descritos em texto comercial; não modelar filiais fiscais agora.

### 4.2 `tenant_settings`

`tenant_id! UQ`; `logo_file_id? FK stored_files`; `accreditation_profile? json` (organismo, identificação do laboratório, referências, textos aprovados; não implica acreditação de todos os serviços); `document_defaults? json` (rodapé, condições e configurações aprovadas). 1:1 com tenant. Dados de identidade usados em documentos devem ser copiados em snapshot. Configurações de acesso público não habilitam download público no MVP.

Em `document_defaults`, `technical_scope` e `conditions` são padrões opcionais por empresa para as condições técnicas e gerais da proposta, com até 10.000 caracteres cada. A tela Empresa preserva `document_defaults.footer` e `accreditation_profile` sem expô-los no formulário. Ver [chaves, limites e reativação](../modulos/administracao/campos-ocultos-da-empresa.md).

A identidade e as configurações da empresa usam vínculo único por tenant. O logotipo é um arquivo privado referenciado por `logo_file_id` com FK composta. A configuração de comunicação controla a edição pontual das mensagens.

### 4.2.1 `tenant_integrations` — DEV-INT-01

A migração 000055 cria a tabela vazia. O modelo usa `BelongsToTenant`, chave primária `id`, FK restritiva de `tenant_id` para `tenants` e unicidades em `(tenant_id, id)` e `(tenant_id, channel)`. A reversão recusa uma tabela com registros.

| Campo | Regra |
|---|---|
| `channel`, `enabled`, `version` | `smtp` ou `chait`, booleano inicialmente falso no banco, inteiro positivo a partir de 1 |
| `configuration` | TEXT oculto, cast `encrypted:array`. SMTP admite `host`, `port`, `encryption`, `username`, `password`, `from_address` e `from_name`. Chait admite apenas `webhook_url` |
| `last_test_at`, `last_test_result`, `last_error_code`, `verified_at` | Nulos antes do teste ou quando desativado. Em `success`, datas idênticas e código nulo. Em `failure`, data da tentativa e código controlado, sem verificação |
| `created_at`, `updated_at` | Datas UTC com microssegundos, assim como as datas de teste |

A configuração independe dos dados da empresa e de `tenant_settings.document_defaults`. A situação é derivada. A auditoria usa `tenant_integration` e o ID do registro, sem cópia do conteúdo.

### 4.3 `users` — identidade global

`name! str(255)`, `email! str(255) UQ` normalizado, `password! str(255)` hash de senha, `email_verified_at? ts`, `is_platform_admin! bool default false`, `disabled_at? ts`, `remember_token? str(100)`. Sem `tenant_id` porque a identidade pode pertencer a mais de uma empresa. A conta global desabilitada bloqueia todos os contextos. Contas de portal não ganham acesso interno por existir em `users`.

A [migration de primeiro acesso](../../database/migrations/2026_12_24_000010_owner_first_access.php) acrescenta `initial_password_hash` e `initial_password_expires_at`, ambos opcionais e ocultos na serialização. Titulares e funcionários cadastrados diretamente usam esses campos. O cadastro do funcionário cria registros em `users`, `tenant_user`, `tenant_user_role` e auditoria em uma transação, sem nova tabela ou convite. A unicidade global do e-mail protege cadastros concorrentes. A senha normal nasce aleatória e inacessível. A troca grava a senha pessoal e limpa ambos os campos na mesma transação. O cadastro direto preserva `email_verified_at` nulo.

### 4.4 `tenant_user` — vínculo de funcionário

`user_id! FK users`, `status! str(32)` (`active`, `inactive`), `joined_at! ts`, `disabled_at? ts`. `UQ(tenant_id,user_id)` e `UQ(tenant_id,id)`. É a identidade operacional do funcionário para autoria e papéis. Não excluir vínculo usado historicamente. A definição de proprietário bloqueia a empresa e grava somente quando a referência ainda está vazia. O servidor protege o vínculo contra troca de usuário ou empresa. O modo de atuação fica na sessão, separado por vínculo, sem escrita em `tenant_user_role`.

**Convites administrativos (DEV-006)** — `administrator_invites`: tenant obrigatório, UQ(tenant_id,id), emissor global, destinatário por e-mail normalizado e identidade global opcional vinculada, propósito provision/recovery, motivo, hash único, expiração, aceite e revogação. FK composta para vínculo que aceitou o convite. Convites pendentes são serializados por lock no tenant; aceites exigem identidade ativa e vinculam somente a empresa indicada.

### 4.5 RBAC: `roles`, `permissions`, `role_permission`, `tenant_user_role`

| Tabela | Colunas específicas e restrições |
|---|---|
| `roles` | `name! str(120)`, `description? text`, `active! bool`; UQ(tenant_id,name) |
| `permissions` (global) | `key! str(120) UQ`, `description? text`; catálogo de ações definido pela aplicação |
| `role_permission` | `role_id! FK roles`, `permission_id! FK permissions`; UQ(tenant_id,role_id,permission_id) |
| `tenant_user_role` | `tenant_user_id! FK tenant_user`, `role_id! FK roles`; UQ(tenant_id,tenant_user_id,role_id) |

Conferência, aprovação, publicação, cancelamento e prova de etiqueta têm permissões próprias. O [catálogo operacional](Arquitetura_Laravel_MVP.md#71-fundação-implementada-na-dev-004) distingue chaves vigentes de chaves retiradas. As atribuições históricas permanecem no banco. O titular pode importar perfis iniciais sem substituir os personalizados. O RBAC próprio segue o ADR-02.

### 4.6 `technical_authorizations` — autorização de signatário

`tenant_user_id! FK tenant_user`, `service_id! FK services`, `classification! str(32)` (`accredited`, `non_accredited`), `valid_from! date`, `valid_until? date`, `revoked_at? ts`, `scope_notes? text`, `granted_by_membership_id! FK tenant_user`, `evidence_file_id? FK stored_files`. `IDX(tenant_id,tenant_user_id,service_id,classification,valid_from)`. Registra autorização adicional no critério por serviço. Nesse critério, validade e limites de escopo são verificados na aprovação; registrar snapshot da autorização aplicada. Granularidade por serviço/classificação é a proposta inicial; confirmar se é necessário restringir por modelo, faixa, grandeza ou procedimento antes de homologar (PV-03). Texto livre sozinho não é uma garantia automática de competência.

**Implementação incremental DEV-004.** A tabela `technical_authorizations` já possui FKs compostas para os dois vínculos e para `services`. A [DEV-007](../../database/migrations/2026_12_17_000010_create_stored_files_table.php) acrescentou `evidence_file_id` opcional e a FK composta para o arquivo privado da mesma empresa. A revogação preserva o conteúdo original; a vigência usa a data civil da empresa. A política adicional de competência permanece pendente (PV-03).

### 4.7 `customer_portal_users` — acesso externo

O portal aceita vários usuários por cliente. Cada vínculo preserva a unicidade por `(tenant_id, customer_id, user_id)`. A coluna gerada `active_contact_id` garante no máximo um vínculo ativo por contato na empresa. Vínculos e convites referenciam `customer_contacts` por FK composta. Contatos têm `portal_full_access`, `portal_revoked_at` e `portal_version`. A correção de e-mail incrementa a versão, preserva os dois primeiros campos e mantém `portal_certificate_grants`. O vínculo antigo passa a inativo e recebe nova `access_version`. Um vínculo inativo no histórico não representa bloqueio atual do contato. Ver [esquema físico](schema.md).

A política de cada certificado fica em `portal_certificate_policies`. As concessões por contato ficam em `portal_certificate_grants`. A entrega em `portal_certificate_deliveries` registra o canal e as versões aplicáveis. Um convite originado da importação pode apontar para a entrega por `customer_portal_invites.archive_delivery_id`. O vínculo é restrito à mesma empresa, cliente e contato. Ver [importação e comunicações](schema.md#importação-e-comunicações--26122026).

## 5. Clientes e ativos

### 5.1 `customers`

As [máscaras de cadastro](../evidencias/Cadastros/edicao-cliente.md) são visuais. Novos documentos são armazenados sem pontuação. Clientes e contatos usam `phones` em JSON com país e número internacional com DDI, sem o sinal de mais. Preservar o campo legado `phone`. Novos CEPs brasileiros do endereço principal e das unidades são textos de oito dígitos. Preservar os zeros à esquerda e os formatos estrangeiros.

`internal_code! str(80)`, `person_type! str(16)` (`individual`,`company`), `legal_name! str(255)`, `trade_name? str(255)`, `tax_id? str(20)`, `email? str(255)`, `phone? str(40)`, `primary_location_id? FK customer_locations` (DEV-009), `notes? text`, `active! bool`. `UQ(tenant_id,internal_code)`, `IDX(tenant_id,tax_id)`, `IDX(tenant_id,active,legal_name)`. Não impor unicidade de CNPJ sem validar duplicidades e estrutura de cadastro do cliente.

### 5.2 `customer_contacts`

`customer_id! FK customers`, `name! str(255)`, `position? str(120)`, `email? str(255)`, `phone? str(40)`, `is_primary! bool`, `active! bool`, `notes? text`. `IDX(tenant_id,customer_id,active)`. Contato não é usuário de portal automaticamente.

### 5.3 `customer_locations`

`customer_id! FK customers`, `code! str(80)`, `name! str(255)`, `type_name! str(160)` livre, `type! str(32)` interno (`site`,`vessel`,`facility`,`other`), `address? json`, `notes? text`, `active! bool`. `UQ(tenant_id,customer_id,code)`, `IDX(tenant_id,customer_id,active)`. Unidade não é tenant nem cliente independente.

### 5.4 `asset_types` e `asset_type_versions`

| Tabela | Colunas |
|---|---|
| `asset_types` | `code! str(80)`, `name! str(160)`, `description? text`, `active! bool`, `current_version_id? FK asset_type_versions`; UQ(tenant_id,code) |
| `asset_type_versions` | `asset_type_id! FK asset_types`, `version_no! uint`, `schema! json`, `created_by_membership_id! FK tenant_user`, `change_reason? text`; UQ(tenant_id,asset_type_id,version_no) |

O schema é uma lista de campos com chave estável, rótulo, tipo (`string`, `decimal`, `integer`, `range`, `boolean`, `date`, `select`), unidade, obrigatório na conferência/aprovação quando aplicável, opções e limites permitidos. Sem código arbitrário, HTML livre ou fórmulas executáveis. Cada versão é imutável depois de referenciada; alterar rótulo, tipo ou regra cria nova versão. A versão vigente do tipo é referência para novos registros; atualizar ativo existente de versão exige validação e mapeamento explícitos. Campos antigos não são descartados silenciosamente.

```json
{
  "fields": [
    {"key": "field_abc", "label": "Faixa de medição", "type": "range", "unit": "°C", "required": false},
    {"key": "field_def", "label": "Resolução", "type": "decimal", "unit": "°C", "required": false}
  ]
}
```

Com as chaves abreviadas do exemplo, `assets.specifications` e `customer_request_items.equipment_data` podem conter, de forma independente, `{"field_abc":{"from":"-50","to":"300"}}`. A versão guarda a unidade e os limites opcionais `min` e `max`. Cada extremo informado deve respeitar ambos os limites. O par vazio é omitido. Campos de versões anteriores permanecem separados conforme a definição original.

**Implementação DEV-010.** A ordem dos itens no array `fields` é a ordem de apresentação. O código do tipo e as chaves de novos campos são gerados no servidor com UUID. A edição preserva as chaves presentes na versão vigente e recusa chaves externas ou descontinuadas. Os atributos declarativos suportados são `key`, `label`, `type`, `required`, `unit` (campos numéricos), `min` e `max` (limites numéricos), `max_length` (texto) e `options` (seleção). Limites e valores numéricos são strings de até 65 dígitos inteiros e, nos decimais, até 65 casas; a comparação é exata. O formulário admite até 100 campos e cada seleção até 100 opções. Versão inicial 1, contador derivado da versão vigente sob lock transacional e UQ composta. Alterações de metadados do tipo conservam sua versão se os campos permanecerem idênticos.

### 5.5 `assets` — Equipamentos e Instrumentos

| Colunas | Tipo / finalidade |
|---|---|
| `customer_id` | id! FK customers |
| `customer_location_id` | id? FK customer_locations, mesmo cliente |
| `asset_type_id`, `asset_type_version_id` | id! / id! FKs, versão pertence ao tipo |
| `internal_code` | str(80)! UQ por tenant |
| `name` | str(255)? descrição livre |
| `tag`, `serial_number` | str(120)? / str(120)? |
| `manufacturer`, `model` | str(160)? / str(160)? |
| `location_detail` | str(512)? Complemento livre e pesquisável, independente da unidade. [Conversão de registros anteriores](schema.md#localização-de-equipamentos--26122026). |
| `specifications` | json! valores opcionais conforme a versão vinculada, inclusive no cadastro pelo Atendimento. A coleção pode ficar vazia. Os valores do item em `customer_request_items.equipment_data` são independentes. |
| `status` | str(32)! `active`, `inactive`, `out_of_service` |
| `notes` | text? |

`UQ(tenant_id,internal_code)`. `IDX(tenant_id,customer_id,tag)`, `IDX(tenant_id,customer_id,serial_number)`, `IDX(tenant_id,customer_id,customer_location_id)`, `IDX(tenant_id,asset_type_id,status)`. TAG e série podem se repetir. Coincidências no mesmo cliente, inclusive com variações de espaços ou pontuação, exigem confirmação auditada. Identificador interno gerado mesmo se TAG desconhecida. Não armazenar `expiration_date` genérico. Local e especificações históricos ficam nos snapshots da execução e documento. A base permanente admite especificações vazias ou incompletas; os valores informados são validados pela versão vinculada. Resultados metrológicos pertencem aos registros técnicos da execução.

## 6. Catálogo de serviços

### 6.1 `service_categories`

`name! str(160)`, `code! str(80)`, `active! bool`, `description? text`; `UQ(tenant_id,code)`.

### 6.2 `services`

`service_category_id! FK service_categories`, `code! str(80)`, `name! str(200)`, `commercial_description? text`, `suggested_price? money` (histórico), `legacy_price_pending? bool`, `billing_unit! str(32)` ([ServiceBillingUnit](../../app/Enums/ServiceBillingUnit.php) com `unidade`, `hora`, `diária` ou `km`), `execution_modes! str(16)` (`field`,`laboratory`,`both`), `default_classification? str(32)` (`accredited`,`non_accredited`,`not_applicable`), `requires_asset! bool`, `requires_document! bool`, `requires_technical_approval! bool`, `active! bool`. `UQ(tenant_id,code)`; `IDX(tenant_id,service_category_id,active)`. Preço sugerido não altera valores históricos. O cadastro não autoriza automaticamente a acreditação. Para a SEND, configurar emissão e aprovação como padrão. Não permitir que configuração de serviço contorne aprovação exigida para publicação de certificado.

**Evolução DEV-004 e DEV-012.** A tabela `services` começou com a identidade necessária à autorização técnica. A DEV-012 completou o catálogo, os índices e a FK composta da categoria, preservando os IDs.

**Implementação DEV-012 (17/12/2026).** A migration incremental `2026_12_17_000018_complete_service_catalog` mantém IDs, códigos e FKs das autorizações existentes. Categoria obrigatória com FK composta e índice por tenant/categoria/situação. Para identidades anteriores, a categoria de revisão é criada por tenant e os serviços permanecem inativos, com compatibilidade específica ainda a completar e indicação de certificado importado. O cadastro operacional exige a definição de compatibilidade. `compatibility_mode! str(16)` distingue `all` (sem restrição, sem vínculos) e `specific` (tipos selecionados, ao menos um no cadastro concluído). Categorias e serviços são desativáveis, com código interno UUID gerado pelo servidor e preservado. Novos vínculos exigem categoria e tipos ativos; vínculos anteriores com cadastros desativados permanecem consultáveis. A alteração de categoria não modifica a situação dos serviços vinculados. Preço sugerido preservado em DECIMAL(14,2), sem conversão monetária em ponto flutuante na gravação.

**Compatibilidade no cadastro · 26/12/2026.** [SaveService](../../app/Actions/Services/SaveService.php) valida `compatibility_mode` como `all` (sem vínculos de tipos) ou `specific` (ao menos um tipo da empresa). [Service](../../app/Models/Service.php) verifica a compatibilidade sem consultar `requires_asset`. Esse booleano, ligado por padrão, exige identificação ao executar. O tipo ou equipamento planejado e os vínculos efetivos também exigem identificação. Os cadastros antes apresentados como “Não se aplica” já armazenam `all` e `false`. Preservar ambos, os registros de planejamento e os documentos. Sem migração.

### 6.3 `asset_type_service` e `service_document_defaults`

- `asset_type_service`: `asset_type_id! FK`, `service_id! FK`, UQ(tenant_id,asset_type_id,service_id). Ausência de relação não implica compatibilidade geral de serviço que exige ativo; avaliar explicitamente.
- `services.recurrence_value`, `recurrence_unit` e `recurrence_source` são opcionais em conjunto. O valor é inteiro de 1 a 9999, a unidade é `days`, `months` ou `years` e a origem é `customer`, `procedure` ou `technical`. Copiar os três para `service_execution_items.service_snapshot` ao registrar a ocorrência.
- `service_document_defaults`: `service_id! FK`, `classification! str(32)`, `template_key? str(100)` (catálogo global de modelos nativos), `document_kind! str(32)` (`certificate`,`report`), `generation_mode! str(16)` (`native`,`imported`); UQ(tenant_id,service_id,classification). Permite modelos diferentes por acreditação. Se nativo, o template deve estar habilitado para o tenant e ser compatível. Importação não requer template Blade. Na DEV-012, a configuração documental por classificação é gravada com `generation_mode=imported` e `template_key=NULL`; certificado é o padrão quando há exigência de documento, com opção de laudo. Serviços sem documento não precisam de defaults documentais. Quando houver certificado esperado, a aprovação técnica é obrigatória. A escolha de modelos nativos fica sujeita à habilitação e homologação na etapa documental.

### 6.4 `service_classification_prices`

A [migration 000100](../../database/migrations/2026_12_23_000100_create_service_classification_prices.php) registra `tenant_id`, `service_id`, `classification VARCHAR(32)` e `suggested_price DECIMAL(14,2)` obrigatórios, com FK composta para o serviço da empresa e chave única `(tenant_id,service_id,classification)`. Cada serviço admite até três sugestões independentes de documento, na mesma `billing_unit`. O banco aceita `accredited`, `non_accredited` e `not_applicable` com preço maior ou igual a zero. Sem linha, a sugestão está ausente. **A confirmar** corresponde a `NULL` no padrão ou na previsão do item.

`services.suggested_price` conserva o valor anterior para consulta restrita. A migração processa os preços por empresa e deixa `legacy_price_pending = 0` para o valor copiado ao padrão válido e `1` para os que precisam de classificação. Salvar um preço explícito no catálogo resolve a pendência. O marcador fica nulo quando não houve preço a migrar. A reexecução ignora linhas processadas, inclusive após remover uma sugestão ou trocar o padrão. Consulte a [simulação e a contagem de pendências](schema.md).

## 7. Propostas comerciais

### 7.1 `proposals` — identidade comercial

`customer_id! FK customers`, `document_number_id? FK document_numbers`, `current_revision_id? FK proposal_revisions`, `created_by_membership_id! FK tenant_user`, `archived_at? ts`. `UQ(tenant_id,document_number_id)` quando não nulo. Identificação reservada na formalização. O ponteiro indica a revisão comercial corrente utilizável, não necessariamente o último rascunho criado.

**RN-PRO-010 · 27/12/2026.** A [migração de cancelamento](../../database/migrations/2026_12_27_000003_add_proposal_cancellation.php) acrescenta `cancelled_at` (UTC, microssegundos), `cancelled_by_membership_id` (FK composta com `tenant_id` para `tenant_user`) e `cancellation_reason` a `proposals`. Os três campos ficam nulos ou são preenchidos juntos, com justificativa de 1 a 2.000 caracteres após aparar espaços. A reversão é bloqueada se houver cancelamentos. O ponteiro para a revisão emitida permanece para consulta. A situação comercial considera o cancelamento antes da última revisão.

### 7.2 `proposal_revisions`

| Colunas | Tipo / finalidade |
|---|---|
| `proposal_id`, `customer_id` | id! / id! FKs |
| `revision_no`, `status`, `model_type` | uint!; str(32)!; str(32)! (`commercial`,`technical`) |
| `customer_contact_id`, `customer_location_id` | id? / id? FKs mesmo cliente |
| `issue_date`, `valid_until` | date? / date? no rascunho. Ambas obrigatórias na emissão, com validade vigente no fuso da empresa. |
| `purchase_order_reference` | str(120)? |
| `payment_terms`, `delivery_terms`, `freight_terms` | text? cada |
| `billing_instructions` | text? informações manuais do CNPJ faturador |
| `technical_scope`, `general_conditions` | text? cada. Copiados na criação e editáveis no rascunho. Exigir ambos os textos na emissão. O rascunho admite campos vazios. |
| `supplier_responsibilities`, `customer_responsibilities` | text? cada |
| `commercial_conditions`, `notes` | text? cada |
| `subtotal`, `discount_total`, `grand_total` | money! cada |
| `snapshot` | json? obrigatório ao formalizar (emissor, cliente, contato, termos, modelo e itens) |
| `pdf_file_id` | id? FK stored_files; obrigatório quando formalizada |
| `created_by_membership_id`, `change_reason`, `formalized_at` | id! FK tenant_user; text?; ts? |

`UQ(tenant_id,proposal_id,revision_no)`; `IDX(tenant_id,customer_id,status,valid_until)`. Os estados persistidos são `draft`, `awaiting_approval`, `approved` e `rejected`. [ProposalRevision::displayStatus()](../../app/Models/ProposalRevision.php) exibe `expired` quando a revisão aguarda aprovação e a validade já passou no fuso da empresa. Revisão anterior mantém seu aceite; o primeiro aceite da revisão vigente origina a OS. Nova revisão em rascunho não sobrescreve a formalizada. Não admitir duas revisões editáveis simultâneas por proposta (trava transacional).

**Decisão de 19/12/2026 — RF-05, RN-PRO-001/004.** O servidor deriva `model_type` de `supplier_responsibilities` e `customer_responsibilities` ao salvar, com limite de 10.000 caracteres por campo. Mantém-se o valor original em cópias até a conferência de eventual divergência. Não há migração nem reclassificação de documentos. Os snapshots operacionais novos incluem `responsibilities` somente quando há texto impresso e aplicado. Nesse objeto cabem apenas as duas chaves de responsabilidade preenchidas. A ausência do objeto preserva o hash dos planos sem responsabilidades. Aceites, aplicações e autorizações existentes identificam a versão acordada inclusive para consulta de revisões anteriores.

### 7.3 `proposal_items`

Em `proposal_items` e `customer_request_items`, `sort_order? uint` guarda a ordem manual, única por empresa e revisão ou solicitação. Os itens com posição nula vêm ao final, seguindo `line_no` na proposta e `id` na solicitação. Assim, os documentos antigos mantêm a sequência original e novas linhas entram no fim. A revisão copia a posição e mantém `line_no` para identificar a mesma linha entre revisões. A OS recebe as linhas na sequência do snapshot aceito.

`classification_hint` admite nulo para preservar pendências da solicitação. Ao incluir ou editar um item na proposta, [ResolveProposalDraft](../../app/Actions/Proposals/ResolveProposalDraft.php) exige uma das três classificações do serviço. A regra de salvamento não altera o schema.

A migração 000069 admite pendências nos itens da solicitação importados por **Iniciar proposta**. A restrição `pi_import_check` exige uma origem e ausência de snapshot de emissão para `needs_completion`. Permite serviço e modalidade pendentes, além de preço unitário e total da linha ambos nulos quando falta preço. Preservam-se vínculos compostos, quantidade e cálculos. Enquanto faltar preço, a soma das linhas precificadas fica interna e a interface indica total a definir. A edição validada remove a pendência. A prévia em PDF e a emissão exigem todos os itens completos.

`proposal_revision_id! FK`, `customer_id! FK`, `line_no! uint`, `service_id? FK services`, `asset_type_id? FK asset_types`, `asset_id? FK assets`, `description! text`, `quantity! qty`, `unit_price? money`, `discount! money`, `line_total? money`, `classification_hint? str(32)`, `suggested_price? money`, `price_source! enum`, `notes? text`, `technical_instructions? text`, `service_snapshot? json`. `UQ(tenant_id,proposal_revision_id,line_no)`. Quantidade >0, valores >=0, desconto <= subtotal; ativo específico implica quantidade 1. Usar aritmética decimal e política única de arredondamento monetário. Total da proposta derivado de itens menos desconto adicional, se houver; definir `discount_total` como soma dos descontos de itens no MVP, sem duplicar desconto no cabeçalho. Snapshot obrigatório na formalização.

A [migration 000102](../../database/migrations/2026_12_23_000102_add_proposal_item_pricing.php) preserva a sugestão de referência e a origem do unitário por linha. `automatic` indica uso da sugestão. `manual` indica negociação ou origem anterior desconhecida. As linhas antigas mantêm valores e classificação, com origem manual e sugestão nula. Uma nova revisão copia os três campos de preço e a classificação. Só o unitário efetivo entra no cálculo. A emissão exige classificação definida.

### Implementação DEV-029A — Solicitações do cliente

A migration incremental `2026_12_19_000050_create_customer_requests` cria quatro tabelas. As referências aos cadastros da empresa incluem `tenant_id`. Vínculos com contatos, instalações, ativos, solicitações, arquivos e propostas incluem também `customer_id`.

| Tabela | Responsabilidade |
|---|---|
| `customer_requests` | Identificação, atendente, datas, versão, observações e situação. Cancelamento exige justificativa. O ID é interno. Quando há Atendimento, o primeiro salvamento válido registra a referência em `service_cases` e usa o contador da ficha. |
| `customer_request_items` | Serviço opcional, equipamento ou tipo, quantidade positiva e detalhes informados. Sem serviço, o relato é obrigatório. Equipamento individual exige quantidade 1. |
| `customer_request_files` | Vínculo exclusivo do arquivo privado com a solicitação. A finalidade `customer_request_attachment` admite JPEG, PNG e PDF até 10 MiB por arquivo. |
| `customer_request_conversions` | Unicidade por empresa e solicitação e por empresa e proposta. A coluna `link_type` distingue `conversion` (padrão e vínculos anteriores) de `receipt` (solicitação iniciada explicitamente para proposta direta). Sem solicitação não há linha. |

A trilha de alterações usa `activity_logs`. Em empresas com Atendimento ativo, a solicitação usa `draft`, `completed` e `cancelled`. [CustomerRequestStatus::forCase()](../../app/Enums/CustomerRequestStatus.php) apresenta os códigos anteriores `awaiting_proposal`, `converted` e `linked` como concluídos na ficha, preservando as linhas originais. Para saber se ainda cabe gerar proposta, [CustomerRequest::awaitingProposal()](../../app/Models/CustomerRequest.php) considera também a ausência de vínculo comercial. As migrations 000057 e [000101](../../database/migrations/2026_12_23_000101_add_classification_hint_to_customer_request_items.php) permitem guardar `suggested_price`, `negotiated_price` e `classification_hint` na linha da solicitação. Os três campos são opcionais. A classificação só pode ser definida quando há serviço. Preservam-se os valores das linhas legadas sem atribuir retroativamente o padrão atual. A proposta mantém seus próprios unitários e totais. O texto legado `work_orders.customer_request` mantém a finalidade e os dados anteriores.

### Implementação DEV-029A.1 — Instruções por item

A migration incremental `2026_12_19_000051_add_technical_instructions_to_planned_items` acrescenta `technical_instructions` do tipo `TEXT` opcional em `proposal_items` e `work_order_revision_items`. O rascunho comercial aceita até 10.000 caracteres. `proposal_items.notes` continua destinado ao cliente no PDF. `work_order_revision_items.notes` permanece reservado às observações manuais do planejamento. Os campos estruturados da solicitação permanecem na origem. Não há reclassificação de texto antigo nem atualização de snapshots anteriores.

### Implementação DEV-029A.2 — Dados informados por equipamento

A solicitação apresenta `manufacturer` e `model` (até 160 caracteres cada) e todos os campos de `asset_type_versions.schema.fields` na ordem da versão do item. A projeção é opcional e preserva tipo, limites, opções e unidade. A exigência de `required` permanece na versão usada para conferência e aprovação. As chaves antigas `request_attributes` e `fields[].show_in_customer_request` não afetam exibição nem comparação de versões. Preservar as versões originais sem preencher pedidos anteriores. A migration aditiva 000052 mantém nulos os novos campos nas linhas preexistentes.

| Campo | Uso |
|---|---|
| `customer_request_items.asset_type_version_id` | Referência por empresa e versão. Para item por tipo, uma segunda FK exige que a versão pertença ao tipo. Para equipamento identificado, o tipo é derivado do ativo na seleção e o campo `asset_type_id` continua nulo. |
| `customer_request_items.equipment_data` | JSON de respostas pela chave estável ou atributo básico. Exige versão quando preenchido. Números preservam a representação decimal e booleanos usam verdadeiro ou falso. Ausência de resposta omite a chave. |
| `customer_request_items.tag` | Coluna legada, fora dos dados editáveis. A seleção original conserva o valor anterior. Uma troca de tipo ou equipamento limpa a coluna e preserva a identificação anterior na auditoria. Consultar `assets.tag` no seletor. |
| `customer_request_items.equipment_label` | Texto de identificação na data da seleção para preservar a leitura do detalhe. |
| `proposal_items.source_request_item_id` | FK opcional por empresa, cliente e ID de origem, preservada nas revisões. Propostas diretas e linhas comerciais acrescentadas manualmente ficam sem esse vínculo. |

O campo legado `measurement_range` mantém o texto e o destino originais. Uma resposta de capacidade do equipamento permanece na solicitação. Cabe ao comercial conferir o texto de `technical_instructions` antes da formalização.

### Implementação DEV-029 — rascunhos

**Observações · RN-PRO-001/005.** `customer_requests.notes` pertence ao atendimento interno. `proposal_revisions.notes` guarda o texto comercial opcional de cada revisão e alimenta `terms.notes`. A conversão mantém os campos independentes. A origem é o vínculo `conversion` em `customer_request_conversions`. Um vínculo de recebimento não fornece texto à proposta. Sem mudança de esquema.

**Identificação na proposta · 23/12/2026.** A [migration 000111](../../database/migrations/2026_12_23_000111_add_reviewer_name_to_proposal_revisions.php) acrescenta `proposal_revisions.reviewer_name` (texto opcional, até 255 caracteres). Cada rascunho guarda o texto da folha independentemente dos vínculos do criador e do emissor. Na emissão, o snapshot preserva `terms.reviewer_name`. A OS não recebe esse dado.

As tabelas `proposals`, `proposal_revisions` e `proposal_items` são disponibilizadas com cliente fixo, FKs compostas, revisão 00 e estado `draft`. `registration_key` (UUID único por tenant) identifica a solicitação de criação. O item inclui `planned_mode` e `customer_location_id` opcional para reaproveitamento operacional. Quantidades genéricas de equipamento são inteiras e ativos específicos têm quantidade 1. Para serviços fracionáveis sem equipamento, admitir três casas decimais. O valor bruto por item é arredondado para centavos (metade para cima); `discount` é monetário, `line_total = bruto − discount`, e os totais da revisão somam as respectivas linhas. Constraints verificam valores, tipo de modelo, validade e estado inicial. O número, o ponteiro comercial corrente e o snapshot são preenchidos na formalização da proposta (DEV-030). As decisões comerciais seguem DEV-031.

### Implementação DEV-030 — formalização

A revisão passa de `draft` a `awaiting_approval` na confirmação da formalização. `base_revision_id` referencia a revisão anterior da mesma proposta, `draft_slot` derivado do estado garante um único rascunho por proposta, `formalized_by_membership_id` identifica o responsável e `content_hash` registra SHA-256 do snapshot canônico. A combinação de snapshot, PDF privado obrigatório e metadados de formalização é protegida por constraints. `proposal_items.service_snapshot` conserva os dados da linha na formalização. O arquivo `proposal_pdf` tem vínculo composto por tenant/cliente e referência única por revisão. O número comercial reservado em `document_numbers` usa chave estável por proposta e é atribuído em transação junto à revisão formalizada. Revisões subsequentes mantêm o mesmo número, substituindo apenas o ponteiro comercial corrente após formalização bem-sucedida. O estado de aceite e o vínculo com a OS foram ampliados na DEV-031.

**Local solicitado por item (migração 000067).** A FK de `customer_request_items` para `customer_locations` combina `tenant_id`, `customer_id` e `customer_location_id`. Na solicitação e na proposta, `customer_location_id` do item guarda somente uma escolha explícita para campo. Nulo herda a unidade do cabeçalho em campo. As demais modalidades descartam a escolha. O texto legado `execution_location` permanece no registro original e fica fora das novas conversões.

A emissão registra a origem em `location_source` (`item`, `header` ou `laboratory`) e a unidade resolvida em `location`. A OS usa essa revisão aceita. A origem antiga `asset` continua válida nas revisões emitidas. O campo `proposal_items.asset_location_hash` da migração 000053 identifica rascunhos da regra anterior para conferência antes da emissão. A constraint `woi_planned_location_check` permite `work_order_revision_items.location_kind = asset_unlocated` para equipamento identificado em campo sem unidade e sem nome alternativo. Esse item tem snapshot de local nulo mesmo com local geral preenchido. As FKs compostas existentes permanecem em vigor.

### DEV-INT-02 · Comunicação manual da revisão emitida

A migração incremental 000056 adiciona `tenant_settings.allow_message_customization` com padrão falso e a identidade única da revisão por empresa, cliente, proposta, revisão e PDF. A reversão bloqueia perda de histórico ou política habilitada.

| Tabela | Integridade e proteção |
|---|---|
| `message_templates` | Versões por empresa e evento em `shared`, preservando registros anteriores `smtp` e `chait`. Assunto e corpo cifrados, autor vinculado, padrão inicial v1. |
| `proposal_share_links` | Digest exclusivo, token cifrado até a revogação, hash do snapshot e SHA-256 do PDF. A coluna gerada `active_slot` limita a uma URL não revogada por revisão. |
| `communication_batches` | Funcionário, cliente, operação UUID única por empresa e HMAC da solicitação. `acting_role_id` opcional guarda o perfil original para revalidar entregas. Identificador histórico sem FK para permitir exclusão do perfil e negar novas tentativas nesse modo. |
| `proposal_communications` | Uma linha por lote. FKs compostas conferem o cliente do lote e a identidade completa do link, revisão e arquivo. |
| `communication_deliveries` | Evento UUID único, HMAC por empresa e canal para deduplicação no lote, versões, estado e referência de reenvio. Destino, origem, cabeçalhos e mensagem ficam cifrados sem token. |
| `communication_attempts` | Sequência única por entrega, início e conclusão, código controlado e recibos cifrados. Tentativas concluídas permanecem intactas. |

### 7.4 `proposal_decisions` (append-only)

`proposal_revision_id! FK`, `customer_id! FK`, `decision! str(16)` (`approved`,`rejected`), `decided_at! ts` (data real do aceite), `recorded_by_membership_id! FK tenant_user`, `method! str(32)` (e-mail, pedido de compra, telefone, escrito, outro), `authorized_by_name! str(255)`, `reference? str(255)`, `evidence_file_id? FK stored_files`, `notes? text`. `IDX(tenant_id,proposal_revision_id,decided_at)`. A resposta guarda a data efetiva e a de registro. [RecordProposalDecision](../../app/Actions/Proposals/RecordProposalDecision.php) exige referência ou evidência e recusa o aceite se a data da resposta ou a data de registro ultrapassar a validade. Exceções dependem de PV-10. O histórico de cada decisão é preservado.

### Implementação DEV-031 — decisão e conversão

`proposal_decisions` possui unicidade por revisão, FKs compostas, `content_hash` e `pdf_sha256` da versão formalizada. A decisão altera o estado para `approved` ou `rejected` e preserva o snapshot. A evidência, quando anexada, possui finalidade privada `proposal_decision_evidence`. `work_orders.source_proposal_id` é único por empresa e proposta; `source_proposal_revision_id` conserva a primeira revisão aprovada. `customer_request` é o texto opcional de solicitação. `work_order_revision_items.source_proposal_item_id` identifica a linha comercial incorporada. `work_order_commercial_acceptances` registra cada aceite e hash do planejamento; `work_order_commercial_applications` registra sua aplicação às revisões da mesma OS. Ambos são append-only e usam FKs compostas. `operational_authorizations.commercial_acceptance_id` vincula a autorização comercial à liberação. A coluna `tenant_settings.requires_approved_proposal` permanece apenas como dado legado, sem leitura ou edição na aplicação. A RN-OS-002 aplica-se a todas as empresas.

## 8. Ordens de serviço — planejamento

### 8.1 `work_orders`

| Colunas | Tipo / finalidade |
|---|---|
| `customer_id` | id! FK customers |
| `document_number_id` | id? FK document_numbers, atribuído na liberação |
| `source_proposal_id` | id? FK proposals, único por empresa quando informado |
| `source_proposal_revision_id` | id? FK proposal_revisions aprovada, mesmo cliente |
| `origin` | str(16)! `proposal`,`direct` |
| `direct_reason` | text? exigido quando `direct` |
| `current_released_revision_id` | id? FK work_order_revisions, da mesma OS |
| `operational_status` | str(32)! `awaiting_opening`,`draft`,`open`,`in_progress`,`completed`,`cancelled` |
| `coordinator_membership_id`, `created_by_membership_id` | id? / id! FKs tenant_user |
| `planning_started_at`, `planning_started_by_membership_id` | Data UTC e vínculo de quem abriu, ambos nulos ou preenchidos, FK composta por empresa |
| `opened_at`, `completed_at`, `cancelled_at` | Liberação inicial, conclusão e cancelamento |
| `closure_reason`, `completed_by_membership_id` | Motivo e vínculo responsável pela conclusão |
| `cancellation_reason`, `cancelled_by_membership_id` | Motivo e vínculo responsável pelo cancelamento |

A [migration 000112](../../database/migrations/2026_12_23_000112_add_work_order_planning_start.php) preserva `draft` para **Em planejamento**. O tempo de espera pode ser calculado do `decided_at` do primeiro aceite até `planning_started_at`. A criação da OS registra a entrada no sistema. Novos aceites não reiniciam o intervalo. Não inferir datas ou responsáveis dos registros anteriores.

`UQ(tenant_id,document_number_id)`; `IDX(tenant_id,customer_id,operational_status)`; `IDX(tenant_id,coordinator_membership_id,operational_status)`. A origem `proposal` exige FK para a revisão aceita. A origem `direct` permanece no banco para preservar o histórico. A [restrição `wo_one_per_proposal_uq`](../../database/migrations/2026_12_19_000043_enable_proposal_decisions_and_work_orders.php) limita o vínculo a uma OS por proposta e empresa. Permitir várias OS e controlar saldo contratado exigiria decisão em PV-10 e revisão dessa restrição. Andamentos comercial, técnico e documental derivados, não campos livres editáveis.

### 8.2 `work_order_revisions`

`work_order_id! FK`, `customer_id! FK`, `revision_no! uint`, `status! str(32)` (`draft`,`released`,`superseded`,`abandoned`), `customer_contact_id? FK`, `default_location_id? FK customer_locations`, `scope? text`, `expected_start_date? date`, `expected_delivery_date? date`, `purchase_order_reference? str(120)`, `notes? text`, `snapshot? json`, `created_by_membership_id! FK`, `released_by_membership_id? FK`, `released_at? ts`, `change_reason? text`. UQ(tenant_id,work_order_id,revision_no). Snapshot e dados de liberação obrigatórios ao liberar. Nova revisão não toma o lugar da liberada até transação de aprovação. Revisão inicial pode ser 0. Ponteiro da OS referencia a última liberada, mesmo se existir rascunho. Revisão liberada anterior passa a `superseded` sem alterar conteúdo. O campo legado `work_order_revisions.pdf_file_id` permanece nulo pela [restrição da 000034](../../database/migrations/2026_12_19_000034_enable_work_order_revisions.php). A saída privada de cada revisão tem vínculo em [`work_order_documents.stored_file_id`](../../database/migrations/2026_12_21_000062_create_work_order_documents.php).

Na liberação da OS vinculada à proposta, `snapshot.reviewer_name` preserva o nome da análise crítica de `snapshot.terms.reviewer_name` da revisão comercial aceita e aplicada, quando preenchido. A projeção segue o mesmo vínculo de aceite das responsabilidades. Revisões liberadas sem a chave continuam sem o nome. Não há atualização retroativa nem nova coluna.

### 8.3 `work_order_revision_items`

`work_order_revision_id! FK`, `customer_id! FK`, `line_no! uint`, `lineage_key! CHAR(36)` (UUID estável do item lógico dentro da OS), `source_proposal_item_id? FK`, `previous_item_id? FK work_order_revision_items`, `service_id! FK`, `asset_type_id? FK`, `asset_id? FK`, `customer_location_id? FK`, `quantity! qty`, `classification_hint? str(32)`, `planned_mode? str(16)`, `description! text`, `notes? text`, `technical_instructions? text`, `planning_snapshot? json`.

`UQ(tenant_id,work_order_revision_id,line_no)`, `UQ(tenant_id,work_order_revision_id,lineage_key)`. `IDX(tenant_id,lineage_key)` para comparar versões. Ativo específico exige quantidade 1. Tipo pode ser genérico; serviço sem ativo admite ambos nulos. `previous_item_id` só pode apontar para item da mesma OS em revisão anterior; linha mantida ou alterada retém `lineage_key`, nova linha recebe chave nova. Remoção de item não exclui linha histórica. Split/merge não é automatizado: criar novas linhas e justificar a correspondência na conciliação. Snapshot do serviço, identificação disponível e local ao liberar.

### Implementação DEV-014 — planejamento direto

As migrations 000022 e 000023 criam as quatro tabelas das seções 8.1–8.3 e 9.5 e alinham as datas de evento a `DATETIME(6)` UTC. A origem habilitada é `direct`. A revisão 00 passa de `draft` para `released`, e a OS passa de `draft` para `open`. A numeração definitiva é única por tenant e vinculada por FK composta com `document_type` fixado em `work_order`. O ponteiro da revisão liberada e a autorização só podem referenciar a revisão da própria OS. Contatos, locais e equipamentos usam chaves compostas com empresa e cliente.

O planejamento usa `quantity DECIMAL(12,3)`. Tipos de equipamentos exigem quantidade inteira positiva e equipamentos identificados exigem uma unidade. O UUID de linhagem acompanha as linhas mantidas. A modalidade é definida por item e a classificação sugerida é apenas informativa. O snapshot da revisão inclui dados do cliente, local, solicitante, responsável, escopo, prazos, itens, autorização e número. Cada linha preserva o serviço e a identificação disponível.

A autorização operacional é de inclusão única no fluxo de liberação, com `kind=direct_order` e `decision=authorized`. Referências de proposta, item anterior, execução, divergência, PDF e arquivo de evidência permanecem nulas por restrição de banco. As etapas correspondentes deverão ampliar as restrições e completar as FKs antes de habilitar esses vínculos.

**Implementação DEV-027.** A migration incremental 000034 habilita `draft`, `released`, `superseded` e `abandoned` nas revisões, acrescentando `base_revision_id`, `coordinator_membership_id`, `registration_key`, `preview_snapshot`, `abandoned_at`, `abandoned_by_membership_id` e `abandon_reason`. Slots gerados anuláveis com UQ por tenant/OS garantem uma revisão em elaboração e uma revisão liberada. A numeração de revisão é obtida sob lock da OS e do tenant, com UQ existente, sem reservar número documental. O responsável é preservado por revisão; o cabeçalho da OS projeta o responsável da vigente após liberação. As revisões 00 existentes recebem a referência do responsável em coluna nova, sem alterar seus snapshots.

`work_order_revision_items` guarda também `work_order_id` para assegurar a pertinência da linha à OS e do `previous_item_id` ao mesmo tenant/cliente/OS via FK composta. A linhagem é preservada ao copiar itens da base e permanece na linha editada; uma linha nova recebe UUID próprio. A referência de predecessor só é criada ao copiar a revisão vigente. O rascunho possui snapshot de conferência salvo, e o snapshot definitivo fica congelado na liberação.

`work_order_revision_discrepancies` associa divergências à revisão com FK composta de mesma OS/cliente e UQ por revisão e divergência. A associação permanece nas versões históricas, inclusive abandonadas. `work_order_revision_execution_links` associa cada ocorrência histórica a no máximo uma linha da nova revisão, via UQ por tenant/revisão/ocorrência e FKs compostas da revisão, linha e execução. O vínculo é preservado após liberação; a origem na ocorrência e sua revisão original não mudam. A cobertura considera a linhagem, vínculos históricos, divergências relacionadas e identificação inequívoca por IDs de equipamento/serviço. Casos ambíguos sem correspondência permanecem para tratamento autorizado; a destinação definitiva de saldo segue DEV-028.

As autorizações admitem `revision_release` e o evento de divergência `revised_order` com `reconciled_revision_id`. O aceite comercial e a autorização anterior do adicional permanecem independentes. A liberação da revisão relacionada só resolve as diferenças cujo atendimento e autorização foram verificados. A projeção de impedimento, a lista de execuções afetadas e o evento permanecem coerentes. Reabrir ou registrar autorização posterior conserva os eventos anteriores.

## 9. Execução real e registros técnicos

### 9.1 `service_executions` — atendimento/visita

`work_order_id! FK`, `customer_id! FK`, `reference_work_order_revision_id! FK` (revisão liberada ou já substituída que serviu de referência), `customer_location_id? FK`, `mode! str(16)` (`field`,`laboratory`), `location_snapshot! json`, `responsible_membership_id! FK tenant_user`, `status! str(32)` (`open`,`in_progress`,`completed`,`cancelled`), `started_at? ts`, `ended_at? ts`, `created_by_membership_id! FK`, `notes? text`. `IDX(tenant_id,work_order_id,status)`, `IDX(tenant_id,responsible_membership_id,status)`. Uma OS admite N visitas, inclusive diferentes locais. A revisão referenciada não pode ser rascunho. Registrar posterior à visita é permitido e auditado. Não inferir que qualquer item já foi autorizado a partir da existência da visita.

**Implementação DEV-015.** A migration 000024 cria `service_executions` com FKs compostas para OS, revisão da mesma OS, instalação do mesmo cliente e vínculos empresariais. Os eventos reais são `DATETIME(6)` UTC. A chave técnica `registration_key` é única por tenant e evita duplicidade de submissão. Os estados habilitados são `open`, `in_progress` e `completed`, com constraint de coerência entre estado, início e término. O estado `cancelled` permanece previsto para uma etapa posterior. A constraint `wo_direct` admite `in_progress` após a liberação, preservando número, revisão e autorização. A revisão de referência é verificada na Action e o histórico da visita é protegido pelo fluxo Eloquent.

**Ajuste de homologação DEV-016.** O operador registra diretamente cada serviço por equipamento, com modalidade, local, técnico e datas reais. `service_executions` permanece como contexto interno, criado automaticamente na mesma transação de cada nova ocorrência. Os dados já registrados permanecem válidos e os históricos de atendimento anteriormente gravados são preservados.

### 9.2 `service_execution_items` — unidade real de trabalho

| Colunas | Tipo / finalidade |
|---|---|
| `service_execution_id`, `work_order_id`, `customer_id` | id! FKs, contexto consistente |
| `planned_item_id` | id? FK work_order_revision_items; origem histórica, não atualizada quando OS muda |
| `asset_id` | id? FK assets; obrigatório para serviço realizado que exige ativo |
| `service_id` | id! FK services; serviço real, mesmo que diferente do previsto |
| `responsible_membership_id` | id! FK tenant_user |
| `repeated_from_item_id` | id? FK service_execution_items; nova tentativa, não revisão documental |
| `quantity` | qty!; 1 para equipamento individual, >0 para serviço mensurável sem ativo |
| `status` | str(32)! `pending`,`in_progress`,`performed`,`not_performed`,`interrupted` |
| `classification` | str(32)? classificação efetiva; confirmar antes de aprovação |
| `requires_document`, `requires_technical_approval` | bool! snapshots das exigências aplicáveis |
| `performed_on`, `started_at`, `ended_at` | date? / ts? / ts?; data real civil obrigatória quando executado |
| `asset_snapshot`, `service_snapshot`, `location_snapshot` | json? / json! / json! |
| `non_execution_reason`, `notes` | text? / text? |
| `current_technical_record_id` | id? FK technical_records; registro mais recente desta ocorrência |
| `created_by_membership_id` | id! FK tenant_user |

`IDX(tenant_id,work_order_id,status)`, `IDX(tenant_id,service_execution_id,status)`, `IDX(tenant_id,planned_item_id)`, `IDX(tenant_id,asset_id,service_id,performed_on,id)`. A origem planejada pode ser nula para adicional ou desconhecido, ou apontar a item que descreve outro ativo/serviço quando houver substituição. Nesse caso, não rejeitar o registro por incompatibilidade: abrir divergência. Exigir que a origem pertença à revisão de referência da visita e à mesma OS/cliente. Ativo obrigatório na execução não impede registrar ausência com ativo ainda não identificado; registrar `not_performed` e justificativa. Não usar `quantity` para agrupar resultados metrológicos de ativos diferentes. Quando resultado formalizado precisar correção, preservar versão técnica anterior e avaliar impacto documental.

**Implementação DEV-016.** A migration 000025 cria `service_execution_items`, `technical_records`, `execution_discrepancies` e `execution_attachments`. Acrescenta a referência explícita à revisão no item de execução para garantir via FK composta a correspondência entre atendimento, origem planejada, OS e cliente. O UUID de registro impede submissões duplicadas. O vínculo da versão técnica corrente é restrito ao próprio item. A detecção inicial de diferenças conserva o tipo, motivo, autor e ocorrência afetada em estado pendente de avaliação. O vínculo direto à ocorrência delimita o item afetado nesta etapa. A conciliação e o encerramento registram resoluções e destinações (DEV-026 a DEV-028). Anexos usam propósito `execution_attachment` e cliente obrigatório no arquivo privado. A execução individual com ativo tem quantidade um. O registro de ausência admite o ativo ainda desconhecido.

**Implementação DEV-025.** A comparação deriva quantidades da revisão liberada e das ocorrências correspondentes, sem persistir contadores redundantes. A diferença `not_found` registra declaração explícita de equipamento não localizado, com ocorrência `not_performed` e motivo obrigatório. Registros históricos `not_performed` conservam seu tipo original. Uma diferença `quantity_change` por excedente registra `expected_quantity` da linha liberada e `actual_quantity` vinculada cumulativa no instante da detecção. Novas ocorrências e repetições não reescrevem divergências anteriores. A migration incremental 000031 amplia somente `execution_discrepancies.actual_quantity` para `DECIMAL(32,3)`, pois a soma de várias ocorrências válidas pode ultrapassar a capacidade de uma quantidade individual. As demais constraints permanecem aplicáveis.

### 9.3 `asset_custody_events` — recebimento/devolução (condicional)

**Recibos de entrega.** `custody_receipts` vincula a ficha, guarda o snapshot e referencia o PDF privado em `stored_files`. `custody_receipt_entries` vincula cada evento de entrada a um único recibo por empresa. As FKs também verificam o cliente. Seleção e vínculos são gravados sob transação. O PDF e o instante de emissão são vinculados depois de gerar e validar o arquivo. A mesma seleção pode ser retomada em caso de falha.

`work_order_id? FK`, `customer_request_id? FK`, `customer_id! FK`, `asset_id! FK`, `execution_item_id? FK` (quando já houver item de execução correspondente), `event_type! str(32)` (`received`,`condition_checked`,`released`,`returned`), `occurred_at! ts`, `recorded_by_membership_id! FK`, `external_person_name? str(255)`, `condition_notes? text`, `evidence_file_id? FK stored_files`. Append-only; `IDX(tenant_id,work_order_id,occurred_at)`, `IDX(tenant_id,asset_id,occurred_at)`. A OS, ativo e item de execução indicado devem pertencer ao mesmo tenant e cliente; o item também deve corresponder à OS e ao ativo. A migração 000054 exige exatamente uma origem por evento, com FK composta por empresa e cliente. Sem OS o item de execução deve ser nulo. O vínculo fica no cabeçalho da solicitação, independente das linhas comerciais. A visão `asset_custody_history` resolve `related_request_id` e `related_order_id` pelo vínculo único da proposta e pela OS de origem `proposal`. A última situação por atendimento e ativo usa o maior ID de evento dessa combinação. Eventos antigos mantêm a OS original. Nenhum evento é copiado ou alterado no aceite. Múltiplos ativos recebidos juntos podem compartilhar evidência, mantendo evento por ativo. A identificação do vínculo posterior à execução deve preservar a trilha original de custódia. Recebimento não é pré-requisito de atendimento em campo.

**Implementação DEV-017.** A migration 000026 acrescenta o contexto físico descrito acima, com FKs compostas para OS, cliente, equipamento, ocorrência opcional, autor e evidência privada. Cada evento guarda `asset_snapshot`, o instante real e `created_at` do registro. A chave UUID de submissão e o identificador do ativo são únicos por tenant. A situação atual é derivada do último evento registrado para a OS e o equipamento. O vínculo com a execução pode ser identificado pela mesma OS e ativo, preservando o evento original. Um novo evento pode referenciar uma ocorrência correspondente existente.

### 9.4 `technical_records` — versões dos dados técnicos

`execution_item_id! FK`, `customer_id! FK`, `version_no! uint`, `schema_key? str(100)`, `schema_version? uint`, `data! json`, `created_by_membership_id! FK`, `change_reason? text`, `content_hash! hash`. UQ(tenant_id,execution_item_id,version_no). Cada salvamento formal de registro técnico é append-only; rascunho de formulário pode ficar na UI até salvar. JSON inclui procedimentos, condições ambientais, resultados manuais e padrões. O item aponta para versão atual; aprovação de certificado referencia versão específica. Dados anteriores não desaparecem ao corrigir. Anexar planilhas e fotos à versão técnica ou execução conforme relação explícita. Nenhum cálculo é realizado no servidor nesta etapa.

### 9.5 `operational_authorizations` — autorizações de escopo

`work_order_id! FK`, `customer_id! FK`, `work_order_revision_id? FK`, `execution_item_id? FK`, `discrepancy_id? FK`, `kind! str(32)` (`direct_order`,`scope_change`,`field_authorization`,`final_disposition`,`reopen`), `decision! str(32)` (`authorized`,`refused`,`acknowledged`), `authorized_by_name! str(255)`, `authorized_by_membership_id? FK`, `occurred_at! ts`, `method! str(32)`, `scope! text`, `reference? str(255)`, `evidence_file_id? FK stored_files`, `recorded_by_membership_id! FK`. Append-only; todos os vínculos específicos devem pertencer à mesma OS. Autorização posterior jamais é tratada como prévia; `occurred_at` e `created_at` separados. A existência de autorização genérica não elimina exigência técnica.

## 10. Divergências e conciliação

### 10.1 `execution_discrepancies`

`work_order_id! FK`, `customer_id! FK`, `reference_revision_id! FK work_order_revisions`, `planned_item_id? FK`, `execution_item_id? FK`, `kind! str(32)` (`additional`,`substitution`,`not_found`,`service_change`,`quantity_change`,`not_performed`,`other`), `impact! str(32)` (`commercial`,`technical`,`both`,`unclassified`), `scope! str(16)` (`items`,`whole_order`), `blocking_status! str(32)` (`unassessed`,`blocking`,`non_blocking`), `status! str(32)` (`pending`,`in_review`,`resolved`), `dedupe_key! hash`, `detected_at! ts`, `detected_by_membership_id? FK`, `description! text`, `expected_quantity? qty`, `actual_quantity? DECIMAL(32,3)`, `current_resolution_id? FK discrepancy_events`. `UQ(tenant_id,work_order_id,dedupe_key)`; `IDX(tenant_id,work_order_id,status,blocking_status)`.

Chave de deduplicação é determinística por fato/origem (por exemplo tipo + revisão de referência + item lógico + ocorrência); quantidades mutáveis ficam fora da chave quando se trata do mesmo alerta acumulado. Uma diferença ainda não avaliada que afete item em publicação é conservadoramente impeditiva até decisão autorizada. A ausência de vínculo de item não significa automaticamente escopo global; em caso de impacto indeterminado, avaliar antes da emissão pertinente.

### 10.2 `discrepancy_affected_items`

`discrepancy_id! FK`, `execution_item_id! FK`, `work_order_id! FK`, `customer_id! FK`. UQ(tenant_id,discrepancy_id,execution_item_id). IDX(tenant_id,execution_item_id). Permite bloquear somente certificados afetados; escopo global é explícito na divergência. Registro de item adicional preserva relação de origem mesmo se planejamento revisado.

### 10.3 `discrepancy_events` (append-only)

`discrepancy_id! FK`, `customer_id! FK`, `event_type! str(32)` (`assessment`,`resolution`,`reopened`), `actor_membership_id! FK`, `impact! str(32)`, `blocking_status! str(32)`, `disposition? str(32)` (`accepted_without_revision`,`revised_order`,`authorized_waiver`,`not_publish`,`other`), `reconciled_revision_id? FK work_order_revisions`, `authorization_id? FK operational_authorizations`, `reason! text`, `evidence_file_id? FK stored_files`, `affected_items_snapshot? json`. IDX(tenant_id,discrepancy_id,id). A projeção atual em `execution_discrepancies` e a lista de itens afetados são alteradas na mesma transação do evento. Reabrir preserva decisão anterior. Resolução com `not_publish` não autoriza publicar: a disposição final impeditiva deve permanecer verificável mesmo com status `resolved`.

**Implementação DEV-026.** As migrations 000032 e 000033 habilitam `discrepancy_affected_items`, `discrepancy_events` e autorizações de escopo. Os eventos incluem `work_order_id`, `reference_revision_id`, `scope`, `requires_revision` e `requires_commercial_acceptance` (decisões independentes), `matched_planned_item_id` opcional da revisão de referência, `created_at` e snapshots das execuções afetadas. FKs compostas preservam o contexto do cliente, OS, divergência, revisão e ocorrência. O ponteiro `current_resolution_id` só permanece preenchido enquanto resolvida. A lista de itens afetados é uma projeção transacional, e as listas anteriores permanecem no histórico de cada evento. `operational_authorizations` admite `scope_change` com autor, alcance, referência/evidência e data real. Resoluções `accepted_without_revision` exigem autorização afirmativa; `not_publish` mantém `blocking_status=blocking`. Uma revisão da OS necessária mantém a divergência em avaliação. Evidências privadas usam propósito `discrepancy_evidence`. A criação de revisões e disposição de saldos seguem DEV-027/028; o módulo de propostas, preços e aceite comercial integrado segue DEV-029–031.

### 10.4 `work_order_item_dispositions` (append-only)

`work_order_revision_item_id! FK`, `customer_id! FK`, `quantity! qty`, `disposition! str(32)` (`fulfilled`,`substituted`,`waived`,`not_performed`), `execution_item_id? FK`, `discrepancy_id? FK`, `authorization_id? FK`, `actor_membership_id! FK`, `reason? text`, `reverses_disposition_id? FK self`. `IDX(tenant_id,work_order_revision_item_id,id)`; uma reversão referencia mesma linha e não pode ocorrer duas vezes. Este vínculo registra a destinação do planejamento, inclusive item que nunca foi executado. Execução de item pode originar destinação `fulfilled` automaticamente ou confirmada. Quantidades contabilizadas não podem duplicar a mesma ocorrência; política inicial: uma ocorrência individual cumpre no máximo uma unidade prevista; para serviços fracionáveis, soma de alocações <= quantidade da ocorrência. Ao revisar OS, relacionar itens mantidos por `lineage_key` e considerar destinações anteriores sem contá-las duas vezes. Encerramento valida cobertura de todos os itens da revisão vigente e pendências históricas aplicáveis. Não criar motor complexo de reconciliação comercial.

DEV-028 implementa as destinações excepcionais `substituted`, `waived` e `not_performed` em tabela append-only, com FKs compostas de OS/cliente, autorização final e reversão única. A cobertura `fulfilled` é derivada dos fatos de execução e consolidada no evento de conclusão. A linhagem mantém destinações aplicáveis ao escopo preservado, sem duplicar ocorrências. A OS registra `completed_by_membership_id` junto a `completed_at` e `closure_reason`. PV-02 segue pendente para retomada.

## 11. Certificados, modelos e publicação

### 11.1 `certificate_template_versions` — catálogo global

`id! PK`, `template_key! str(100)`, `version_no! uint`, `name! str(160)`, `document_kind! str(32)`, `classification! str(32)`, `renderer_key! str(120)` (chave de código Blade conhecida, não caminho fornecido pelo cliente), `field_schema! json`, `renderer_checksum? hash`, `active! bool`, timestamps. UQ(template_key,version_no). Versões iniciais: `pressure_gauge_accredited`, `pressure_gauge_non_accredited`. Versão publicada não é editada; release de código deve preservar definição necessária para rastreabilidade. Campo de template não permite PHP/Blade arbitrário. A exatidão visual e requisitos dos dois modelos precisam de homologação.

`tenant_certificate_templates`: `template_key! str(100)`, `template_version_id! FK certificate_template_versions`, `enabled! bool`; UQ(tenant_id,template_key). A versão habilitada pode mudar para novas emissões sem reescrever as anteriores. Modelos importados dispensam template nativo.

### 11.2 `certificates` — identidade permanente do documento

`customer_id! FK customers`, `origin! str(16)` (`internal`, `archive`), `execution_item_id? FK service_execution_items`, `asset_id? FK assets`, `customer_location_id? FK customer_locations`, `document_kind! str(32)` (`certificate`,`report`), `document_number_id? FK document_numbers`, `current_published_revision_id? FK certificate_revisions`, `replaces_certificate_id? FK certificates` (reemissão com outro número, excepcional), `created_by_membership_id! FK`. `UQ(tenant_id,document_number_id)`, `IDX(tenant_id,execution_item_id,document_kind)`, `IDX(tenant_id,customer_id,current_published_revision_id)`. Um item pode originar N documentos por necessidade real; controlar duplicidade da emissão principal na aplicação com trava do item. Não criar um novo documento para mera correção. Um certificado interno pertence a uma ocorrência individual. O agrupamento de várias ocorrências em um único laudo depende de decisão da SEND e exigiria outro relacionamento.

A [restrição por origem](../../database/migrations/2026_12_24_000006_import_existing_certificates.php) exige `execution_item_id` no documento interno. O acervo anterior exige certificado numerado, sem execução associada, e admite equipamento e [unidade](../../database/migrations/2026_12_26_235909_link_archive_certificate_location.php) opcionais do mesmo cliente e empresa.

### 11.3 `certificate_revisions` — conteúdo e estado da versão

**Estados por origem.** Os sete estados internos são distintos dos estados do acervo. A hipótese `abandoned` do modelo inicial permanece fora dos estados implementados de certificado. Consulte o [catálogo de status](../produto/Catalogo_de_Status.md) para os códigos implementados e a distinção entre **Para conferir** e **Para aprovar**.

| Colunas | Tipo / finalidade |
|---|---|
| `certificate_id`, `customer_id` | id! / id! FKs |
| `origin`, `execution_item_id` | Mesma origem do certificado pela FK composta. Execução obrigatória apenas na origem interna. |
| `original_revision`, `archive_next_due_date` | Revisão impressa obrigatória no acervo e próxima intervenção opcional do original. |
| `drafter_membership_id`, `assignment_version` | Responsável pela elaboração quando atribuído e versão de controle da atribuição. |
| `revision_no` | uint! começa em 0 |
| `status` | Interno admite `draft`, `awaiting_approval`, `returned`, `approved`, `published`, `superseded` e `cancelled`. Acervo admite `archiving`, `published` e `superseded`. |
| `generation_mode`, `classification` | str(16)! (`native` ou `imported` para execução e `archive` para acervo), str(32)! |
| `template_version_id` | id? FK certificate_template_versions; obrigatório se nativo |
| `technical_record_id` | id? FK technical_records; pertence à ocorrência do certificado |
| `public_token` | UUID aleatório da revisão interna. O acervo mantém o token em [archive_qr_reservations](schema.md#qr-do-acervo--26122026). |
| `issuer_snapshot`, `customer_snapshot`, `asset_snapshot`, `service_snapshot` | json? cada; congelados para aprovação |
| `technical_snapshot` | json? inclui dados técnicos e padrões manuais utilizados |
| `performed_on`, `issue_date` | date? / date? exigidos na aprovação/publicação conforme modelo |
| `next_due_date`, `due_date_source` | date? / str(32)? (`customer`,`procedure`,`technical`); não presumir prazo |
| `recurrence_value`, `recurrence_unit` | uint? / str(16)? (`days`,`months`,`years`) |
| `due_date_notes` | text? |
| `content_hash` | hash? digest da representação canônica submetida à aprovação |
| `final_pdf_file_id`, `pdf_sha256` | id? FK stored_files / hash?; exigidos na publicação |
| `approved_event_id` | id? FK certificate_review_events; evento válido para conteúdo exato |
| `published_at`, `superseded_at`, `cancelled_at` | ts? cada |
| `created_by_membership_id`, `published_by_membership_id` | id! / id? FKs tenant_user |
| `change_reason` | text? obrigatório para revisão posterior |

UQ(tenant_id,certificate_id,revision_no), UQ(public_token). IDX(tenant_id,customer_id,status,published_at), IDX(tenant_id,customer_id,next_due_date), IDX(tenant_id,certificate_id,status). Criar coluna gerada anulável `published_certificate_id = CASE WHEN status='published' THEN certificate_id ELSE NULL END` com UQ(tenant_id,published_certificate_id) para garantir no máximo uma versão publicada vigente. Índice semelhante ou transação exclusiva por certificado limita uma revisão em elaboração. A revisão vigente só muda quando nova revisão estiver publicada; cancelamento zera ponteiro, não reativa anterior. Imutabilidade de conteúdo de versões publicadas/superseded/cancelled é regra de domínio (e pode receber defesa adicional por trigger/conta de BD quando operacionalmente viável); mudanças de status são eventos auditados.

**Exemplo mínimo de `technical_snapshot` de manômetro** (estrutura ilustrativa, não homologada):

```json
{
  "schema": "pressure_gauge_v1",
  "procedure": {"code": "IT-LAB-016", "description": "Descrição aprovada"},
  "environment": {"temperature": {"value": "20.8", "unit": "°C"}, "humidity": {"value": "54.5", "unit": "%"}, "test_fluid": "Água"},
  "standards": [{"identifier": "MNP-019", "serial_number": "011265", "certificate_number": "CAL-268607/26", "laboratory": "ABSI", "due_date": "2027-08-20", "uncertainty": {"value": "0.02", "unit": "%"}, "traceability": "BAL-2116/21"}],
  "results": {"indicated_unit": "psi", "reference_unit": "psi", "rows": [{"indicated": "3600.00", "cycle_1_up": "3652.82", "cycle_1_down": "3631.06", "cycle_2_up": "3649.92", "cycle_2_down": "3629.61", "expanded_uncertainty": "0.31", "coverage_factor": "2.00", "effective_dof": "620.24"}]},
  "observations": "Texto aprovado pelo laboratório"
}
```

Amostra apenas para demonstrar formato. Unidades, número de casas, campos, terminologia e representação de infinito precisam do schema homologado. Preservar os valores inseridos, não recomputar resultados nem inferir aprovação metrológica. Padrões não têm tabela mestre no MVP.

**Implementação incremental DEV-019.** A migration 000027 estabelece `certificate_template_versions` com uma versão global de código para o modelo de demonstração de manômetro não acreditado, `certificates` e `certificate_revisions`. A configuração do modelo habilitado nesta entrega reaproveita `service_document_defaults` por classificação em demonstração local. A identidade de certificado e a revisão 00 estão vinculadas à ocorrência individual do equipamento, com FKs compostas de tenant, cliente, item e versão técnica da mesma ocorrência. A FK da numeração tem o tipo documental correspondente, com valor nulo para rascunho. A revisão contém snapshots, dados técnicos estruturados, datas e hash canônico que conserva a ordem das linhas manuais. O estado nesta fatia é `draft`; o catálogo de modelos é protegido contra alterações pelo fluxo da aplicação. O UUID público, arquivos de aprovação e publicação, eventos de revisão, ponteiro vigente e registros confirmados de prazo foram acrescentados nas entregas posteriores. A DEV-019 limita-se ao certificado individual previsto em RF-09; a cardinalidade dos laudos agregados segue pendente de decisão. A definição do layout e campos técnicos de produção continua em PV-04.

### 11.4 `certificate_review_events` — conferência, aprovação e eventos documentais

`certificate_revision_id! FK`, `customer_id! FK`, `event_type! str(32)` (`submitted`,`checked`,`returned`,`approved`,`approval_invalidated`,`published`,`superseded`,`cancelled`), `actor_membership_id! FK`, `technical_authorization_id? FK technical_authorizations`, `authorization_snapshot? json`, `content_hash? hash`, `pdf_sha256? hash`, `reason? text`, `evidence_file_id? FK stored_files`, `occurred_at! ts`. Append-only. IDX(tenant_id,certificate_revision_id,occurred_at,id). A aprovação registra hash do pacote de dados exato, versão do modelo, identificação do PDF candidato e evidência de assinatura quando aplicável. Aprovação anterior não vale para conteúdo alterado; inserir evento de invalidação e limpar ponteiro. Conferência é independente do papel de signatário e obrigatória quando o procedimento assim exigir.

**Critério por empresa · 26/12/2026.** `tenants.certificate_approval_mode` admite `profile` ou `service`. A cada troca, incrementar `certificate_approval_version`. Registrar modo, versão, vínculo, permissão, perfil de atuação se houver, serviço e classificação em `authorization_snapshot`. Somente por serviço exigir a FK da autorização técnica. Aprovações legadas sem modo ou versão correspondem a `service` versão 1. A troca mantém a conferência e limpa apenas o ponteiro de aprovação das revisões aprovadas ainda não publicadas.

**Implementação incremental DEV-020.** A migration 000028 abre os estados `draft`, `awaiting_approval`, `returned` e `approved`, e cria os registros append-only de conferência e arquivos candidatos. A revisão mantém `candidate_file_id`, `checked_event_id` e `approved_event_id`, com FKs compostas da revisão, cliente, tenant e candidato. Os eventos associam o ator e, para aprovação, a autorização técnica do próprio ator, o snapshot da autorização, o hash do conteúdo e o SHA-256 do PDF candidato. O evento de envio preserva o pacote canônico de conteúdo. Os eventos de conferência e aprovação pertencem ao mesmo candidato. O retorno preserva o candidato; a reabertura limpa os ponteiros ativos e registra invalidação quando havia aprovação. A constraint de estado exige candidato e conferência para aprovação. A DEV-021 integrou os estados de publicação e o arquivo final.

### 11.5 `certificate_revision_files`

`certificate_revision_id! FK`, `customer_id! FK`, `stored_file_id! FK`, `purpose! str(32)` (`source_pdf`,`candidate_pdf`,`signature_evidence`,`final_pdf`,`supporting_file`); UQ(tenant_id,certificate_revision_id,stored_file_id,purpose). IDX(tenant_id,certificate_revision_id,purpose). Diferenciar arquivo recebido, candidato à aprovação e arquivo final imutável. `final_pdf_file_id` em revisão identifica inequivocamente o arquivo de download; validar que o arquivo consta como final e pertence à mesma revisão. Arquivos candidatos substituídos permanecem privados conforme política de retenção. PDF importado deve ser conferido com metadados, nunca assumir que é equivalente apenas porque o nome coincide.

### 11.6 `document_dispositions` — exceção de encerramento (append-only)

`execution_item_id! FK`, `customer_id! FK`, `disposition! str(32)` (`waived`,`not_publish`,`invalidated`,`other`), `reason! text`, `actor_membership_id! FK`, `authorization_id? FK operational_authorizations`, `reverses_disposition_id? FK self`. IDX(tenant_id,execution_item_id,id). Permite destinação formal de documento obrigatório quando o procedimento autoriza; não equivale a certificado publicado. Invalidação de ocorrência não apaga resultado. Retificação usa evento reverso autorizado. A regra de negócio determina quais disposições permitem concluir a OS (PV-02).

DEV-028 disponibiliza `waived` e `not_publish` com autorização `final_disposition`, FKs compostas por OS/cliente e reversão única. A destinação ativa é verificada antes da solicitação e da efetivação da publicação. Outras disposições dependem da etapa e do procedimento correspondentes.

## 12. Vencimentos — preservar dados agora, indicadores depois

Não criar módulo de notificações nem tabela duplicada com data atualizada manualmente. A data fica em `certificate_revisions` quando documentada e no registro técnico quando não há documento (serviços configurados sem certificado). Para permitir consulta relacional sem extrair JSON, utilizar a seguinte tabela de histórico de definições de prazo, sem agenda ou motor de recorrência.

**Implementação incremental DEV-018.** A previsão operacional é gravada no objeto estruturado `technical_records.data.next_intervention` da versão técnica da ocorrência, com `next_due_date`, `source`, `recurrence_value`, `recurrence_unit`, `notes` e `performed_on` de referência quando informados. O vínculo ao ativo, serviço e cliente deriva do item de execução. Uma alteração ou retirada da previsão cria nova versão, preservando o conteúdo, hash, autor e data anteriores. A ausência do objeto em uma versão representa prazo não definido. O índice existente de item por tenant, ativo, serviço e data real sustenta a consulta provisória. A DEV-018 reaproveita esta estrutura e não requer migration. A projeção confirmada `service_due_records` registra os prazos confirmados conforme as regras abaixo.

### 12.1 `service_due_records` (append-only)

**Origem documental.** A [migration 000029](../../database/migrations/2026_12_17_000029_create_certificate_publication.php) introduziu uma linha por revisão e empresa. A [publicação](../../app/Actions/Certificates/PublishCertificateRevision.php) cria essa linha para revisão com equipamento, inclusive sem data de próxima intervenção. A versão técnica fornece a sugestão inicial do rascunho.

**Origem na execução · 23/12/2026.** A [migration 000106](../../database/migrations/2026_12_23_000106_confirm_service_due_dates_from_execution.php) permite `certificate_revision_id` nulo e adiciona `technical_record_id`. O banco exige exatamente uma origem e vincula a versão técnica à mesma empresa, cliente e ocorrência com FK composta. [RecordExecutionItem](../../app/Actions/Executions/RecordExecutionItem.php) cria a confirmação ao gravar a versão técnica de um item realizado com equipamento, data prevista e `requires_document = false`. Remover a data cria versão sem prazo e deixa a confirmação anterior apenas no histórico. Não há confirmação retroativa.

`execution_item_id! FK`, `customer_id! FK`, `asset_id! FK`, `service_id! FK`, `certificate_revision_id? FK`, `technical_record_id? FK`, `next_due_date? date`, `source? str(32)`, `recurrence_value? uint`, `recurrence_unit? str(16)`, `notes? text`, `confirmed_by_membership_id! FK`, `confirmed_at! ts`. UQ(tenant_id,certificate_revision_id) para registros documentais; UQ(tenant_id,technical_record_id) para registros sem documento. IDX(tenant_id,asset_id,service_id,execution_item_id), IDX(tenant_id,customer_id,next_due_date). Para certificado, inserir a linha na mesma transação da publicação, copiando os dados da revisão (incluindo data nula). Para serviço sem documento, vincular a versão técnica salva pelo técnico autorizado. Ambas as origens são mutuamente exclusivas. O prazo de certificado tem como fonte de verdade a revisão; esta tabela é histórico relacional derivado, não cadastro paralelo editável.

### 12.2 Consulta de prazo atual

1. Selecionar ocorrências realmente executadas para `tenant_id + asset_id + service_id`, usando `performed_on` e, quando conhecido, horário real, não `created_at` nem data de publicação.
2. Identificar a ocorrência concluída mais recente apta conforme procedimento e revisar qualquer ocorrência posterior pendente: não apresentar prazo antigo como confirmação de que a intervenção mais recente foi válida.
3. Considerar o prazo da revisão publicada vigente daquela ocorrência. Para serviço sem documento exigido, considerar somente a confirmação ligada a `current_technical_record_id`. Cancelamento/invalidação, ausência de prazo, empate sem resolução ou documentos vigentes conflitantes produzem estado sem confirmação, nunca retorno silencioso ao prazo antigo. Uma nova revisão substitui somente a definição do mesmo documento, não cria nova intervenção.
4. Classificar a data no fuso do tenant: `overdue` (< hoje), `due_today`, `upcoming` (> hoje), `undefined` (sem definição), `unconfirmed` (invalidação/ambiguidade/pendência relevante).

No MVP, realizar consulta/serviço de leitura com índices, sem materialização de dashboard. Futuramente uma projeção `asset_service_due_status` pode acelerar indicadores; manter o histórico como fonte. Não confundir vencimento da próxima intervenção com autenticidade documental.

## 13. Numeração documental

### 13.1 `document_sequences`

`document_type! str(32)` (`proposal`,`work_order`,`certificate`,`report`), `series_key! str(80)` (por exemplo `accredited`), `prefix? str(40)`, `suffix? str(40)`, `year_format! str(16)` (`none`,`yy`,`yyyy`), `reset_annually! bool`, `padding! uint`, `initial_counter! uint`, `active! bool`. UQ(tenant_id,document_type,series_key). Formato construído por código conhecido, sem execução de formato arbitrário. Separadores/prefixos configuráveis. Mudança de regra afeta futuras alocações; preservar o formato efetivamente utilizado em cada número. Na DEV-013, tipo e identificação da série são permanentes. O banco preserva todas as séries independentes, inclusive registros legados e inativos. CFG-05 expõe apenas as finalidades previstas para propostas, ordens de serviço e certificados. Formato implementado para homologação: prefixo + contador com preenchimento mínimo por zeros + ano opcional após `/` + sufixo. Reinício anual exige ano na identificação.

**Seleção automática na DEV-013.** As migrations 000020 e 000021 acrescentam `issuance_scope? str(32)` e `issuance_paused! bool` com valor inicial falso. UQ(tenant_id,document_type,issuance_scope) permite várias sequências independentes sem vínculo e uma escolha por finalidade. O escopo `default` indica a numeração única. Os escopos `accredited` e `non_accredited` são exclusivos de certificados. A pausa conserva a escolha de um modo de certificado enquanto o outro está em uso e exige escopo preenchido. A situação `active` continua controlando a disponibilidade da sequência. A aplicação altera o conjunto em uma transação. O modo único usa uma escolha e o separado exige duas escolhas distintas. Cada sequência conserva seus próprios contadores. A migração mantém intactas as chaves anteriores e aguarda conferência de vínculos legados antes da associação interna. A tela não recebe IDs de sequência. Novas chaves da interface são UUIDs gerados no servidor. O reinício anual fica protegido após a primeira reserva, importação ou inicialização de contador.

### 13.2 `document_sequence_counters`

`sequence_id! FK document_sequences`, `period_key! uint` (ano civil ou 0 para sequência contínua), `last_allocated! id` (BIGINT UNSIGNED numérico), timestamps. UQ(tenant_id,sequence_id,period_key). Bloqueio de linha em transação para incremento; inicializar com `initial_counter - 1` quando contador começa em 1 ou superior. Alterar contador jamais autoriza reutilizar número. Na DEV-013, `last_allocated` representa o limite superior já consumido ou deliberadamente retirado pelo ajuste de contador. Antes de inicializar um período é possível corrigir o contador inicial. Depois da inicialização, ajustes do próximo número apenas avançam esse limite. O contador inicial configura a base dos novos períodos.

### 13.3 `document_numbers` — registro de reservas

`sequence_id! FK`, `document_type! str(32)`, `period_key! uint`, `counter_value? id` (nulo para origem herdada ou legado sem contador reconhecível), `display_number! str(160)`, `normalized_number! str(160)`, `format_snapshot! json`, `source! str(16)` (`generated`, `imported`, `inherited`), `reserved_by_membership_id! FK`, `reserved_at! ts`, `state! str(16)` (`reserved`,`assigned`,`abandoned`), `request_key! str(128)` (chave opaca de solicitação persistente para idempotência). UQ(tenant_id,sequence_id,period_key,counter_value), UQ(tenant_id,document_type,normalized_number), UQ(tenant_id,request_key). Número canônico deve distinguir séries/anos na apresentação; impedir colisão mesmo se a configuração mudar. Propostas, OS e certificados apontam para a reserva com FK única por tipo. Atribuição deve ser validada contra tipo correto; `certificates` admite `certificate` ou `report` conforme `document_kind`. Reserva abandonada permanece ocupada. Importar número existente sem renumerar exige verificação de duplicidade e compatibilidade com sequência. Se número externo corresponder a contador futuro, ajustar contador sob lock ou impedir colisão com nova reserva. Não prometer sequência sem lacunas.

**Implementação DEV-013 (17/12/2026).** FKs compostas de tenant para série/contador/membership. A FK de número inclui o tipo documental da série. A chave candidata (tenant, ID, tipo) delimita a identidade documental. Com a [000061](../../database/migrations/2026_12_21_000061_create_service_cases.php), `inherited` é exclusiva de `proposal` e `work_order` e exige `service_case_id` em `format_snapshot`. O mesmo número visível identifica duas reservas distintas, uma por tipo, sem avançar novamente o contador da ficha. Número normalizado em Unicode NFC, maiúsculas e sem espaços externos, com unicidade também pela collation MySQL. Snapshot registra formato, ano civil, fuso, origem identificada pelo campo próprio e configuração aplicada. Reservas geradas começam como `reserved`; a atribuição e o abandono são transições definitivas e idempotentes. O cancelamento documental mantém a reserva atribuída ocupada. A API interna de legado recebe a identificação externa exata e o ano civil explícito; quando o contador puder ser reconhecido no formato da série, sua posição é ocupada e o limite avança se necessário. Identificações sem contador reconhecível permanecem com contador nulo. Colisões de número normalizado impedem reserva sem consumir o contador. A DEV-013 disponibiliza apenas a configuração de séries na interface. A numeração real e os procedimentos de revisão/reclassificação seguem pendentes de PV-09/G02.

## 14. Arquivos e auditoria

### 14.1 `stored_files`

`customer_id? FK customers` (nulo apenas para arquivo de escopo empresarial, como logotipo), `disk! str(64)`, `storage_key! str(512)`, `original_name! str(255)`, `mime_type! str(120)`, `size_bytes! id`, `sha256! hash`, `status! str(32)` (`pending_scan`,`ready`,`rejected`,`quarantined`), `uploaded_by_membership_id? FK tenant_user`, `created_at! ts`. UQ(disk,storage_key); IDX(tenant_id,customer_id,status), IDX(tenant_id,sha256). Chaves privadas com prefixo tenant/identificador aleatório; nomes do usuário não viram caminhos. Arquivo `ready` significa persistido e aprovado no tratamento de upload. Bytes de arquivo referenciado por documento publicado não são substituídos. Hash identifica bytes, não assinatura digital. Não fornecer bucket ou URL pública permanente. IDs relacionados devem respeitar cliente e tenant; arquivos empresariais não ficam automaticamente acessíveis ao portal.

### 14.2 `execution_attachments`

`service_execution_id! FK`, `execution_item_id? FK`, `technical_record_id? FK`, `customer_id! FK`, `stored_file_id! FK`, `purpose! str(32)` (`photo`,`worksheet`,`evidence`,`other`), `description? text`, `created_by_membership_id! FK`. IDX(tenant_id,service_execution_id,execution_item_id). Quando houver registro técnico, exigir item correspondente. Planilhas XLSM são arquivos privados; não executar macros. As evidências de aprovação/autorizações possuem FKs diretas próprias. Não usar um anexo polimórfico sem verificação de pertencimento no núcleo do sistema.

### 14.3 `activity_logs` — auditoria append-only

`tenant_id? FK tenants` (somente nulo para evento estritamente global), `actor_user_id? FK users`, `actor_membership_id? FK tenant_user`, `actor_portal_link_id? FK customer_portal_users`, `actor_type! str(32)` (`internal`,`portal`,`platform`,`system`), `action! str(120)`, `subject_type! str(100)` (lista fechada de entidades), `subject_id? id`, `customer_id? FK customers`, `before_data? json`, `after_data? json`, `context? json` (motivo, request/job id), `occurred_at! ts`. IDX(tenant_id,subject_type,subject_id,occurred_at), IDX(tenant_id,actor_user_id,occurred_at), IDX(tenant_id,action,occurred_at). O vínculo genérico é deliberado apenas no log; registros técnicos críticos têm FKs e eventos específicos. Não registrar senhas, tokens privados, URLs temporárias ou dados excessivos. Usuários operacionais não podem alterar logs. Eventos de negócio e trilha de auditoria são complementares, não substitutos. Acesso excepcional do administrador global deve identificar motivo e contexto do tenant.

A trilha de `activity_logs` cobre administração, autenticação e operações empresariais e do portal. Mantém o ator, o vínculo aplicável e o contexto do evento. Em atuação por perfil, o ID fica preservado no contexto histórico.

## 15. Integridade referencial e isolamento multiempresa

A existência de `tenant_id` não é suficiente. Recomenda-se garantir isolamento por três camadas:

**Banco de dados:** toda entidade tenant-scoped declara `UNIQUE(tenant_id,id)` como chave candidata, além de PK(id). Toda FK entre entidades empresariais referencia `(tenant_id,parent_id) → (tenant_id,id)`. Para registros pertencentes a cliente, declarar também `UNIQUE(tenant_id,customer_id,id)` e usar FK com as três colunas quando a referência tiver cliente. FKs opcionais só são dispensadas quando o ID opcional é nulo, mantendo tenant e cliente do filho obrigatórios. `customers` usa sua chave `(tenant_id,id)` para validar `customer_id` do filho. Para `stored_files` com cliente anulável, usar FK de tenant e exigir no domínio que arquivo de cliente tenha cliente exato; arquivo empresarial somente quando finalidade explicitamente permitida. Não depender do comportamento de `NULL` para impor pertencimento.

Para relações que exigem o mesmo pai lógico, adicionar chaves compostas específicas ou validação transacional de domínio, por exemplo:

| Relação | Garantia necessária |
|---|---|
| ativo → unidade | mesmo tenant e cliente |
| ativo → versão de tipo | versão pertence ao tipo escolhido |
| OS → proposta | mesmo cliente, revisão aprovada utilizável |
| OS → revisão vigente | revisão pertence à própria OS |
| visita → revisão de referência | revisão da própria OS, não rascunho |
| item de execução → item planejado | mesma OS e revisão de referência da visita; não exigir mesmo ativo/serviço |
| divergência → item afetado | mesma OS e cliente |
| certificado → ocorrência → revisão técnica | mesma ocorrência e cliente |
| certificado → revisão publicada | revisão do próprio certificado, estado publicado |
| revisão → evento de aprovação | evento da própria revisão e hash de conteúdo coincidente |
| vínculo técnico → usuário/papel | mesmo tenant; usuário global ativo e vínculo autorizado |

Exemplo conceitual: `FOREIGN KEY (tenant_id, customer_id, customer_location_id) REFERENCES customer_locations (tenant_id, customer_id, id)`. E `FOREIGN KEY (tenant_id, id, current_released_revision_id) REFERENCES work_order_revisions (tenant_id, work_order_id, id)` garante ponteiro da OS para a própria revisão. Chaves candidatas equivalentes precisam ser declaradas explicitamente antes das FKs. Relações cíclicas (ponteiros atuais) são adicionadas após criação das tabelas e começam nulas; sem cascata de deleção. Validar constraints compostas e performance nas migrations reais.

**Aplicação Laravel:** contexto do tenant resolvido por sessão + vínculo ativo; scopes obrigatórios nas consultas, Policies e validação de IDs de entrada; Model binding não pode retornar registro de outro tenant. Scopes não substituem autorização e não são suficientes para queries raw, jobs, exportações e rotas públicas. Jobs carregam tenant e ator/escopo, revalidam permissões no momento da execução e limpam contexto ao terminar. Cache e storage usam namespace do tenant. Portal aplica filtro por tenant + cliente, inclusive downloads e ZIP.

**Testes:** tentar inserir relações cruzadas diretamente no BD, acessar IDs por rotas/ações Filament, exportar, usar downloads mistos, acessar job com contexto trocado. Administrador SaaS não recebe acesso implícito aos dados operacionais.

## 16. Transações e concorrência

### 16.1 Liberação/revisão de OS

[ReleaseWorkOrder](../../app/Actions/WorkOrders/ReleaseWorkOrder.php) valida o rascunho sob trava, registra a autorização, atribui o número inicial e confirma o snapshot, a revisão e o ponteiro da OS. Revisões preservam itens e fatos executados. Com Atendimento ativo, [GenerateOrderPdf](../../app/Actions/WorkOrders/GenerateOrderPdf.php) cria o registro de saída dentro da transação e tenta gerar o PDF após o commit. A falha de geração deixa a saída pendente e conserva a liberação.

**Decisão de 23/12/2026.** O PDF da OS é uma saída documental. A consulta, a impressão operacional e a execução autorizada dependem do plano liberado, inclusive quando a geração do arquivo falha. A [impressão](../../app/Http/Controllers/WorkOrderPrintController.php) é uma leitura da revisão vigente. O certificado continua exigindo aprovação e arquivo íntegro antes da publicação.

### 16.2 Registro e conciliação da execução

Lock da OS para alterações de escopo e concorrência com encerramento/publicação; criar visita/item, snapshot da identificação, registro técnico e divergência deduplicada conforme caso. Não bloquear o registro apenas por diferença de planejamento. Não gerar falta final durante atendimento ainda aberto. Conciliar usando evento, vínculos afetados e revisão liberada quando necessária. Manter lock consistente: OS → itens → certificado → revisão → sequência/counter quando aplicável; evitar operações de rede durante locks longos. A reserva de número pode ocorrer em transação própria antes da operação de emissão, com reconciliação de reserva abandonada.

### 16.3 Emissão e publicação de certificado

1. Reservar número e token; preencher snapshot de emissor, cliente, ativo, serviço, técnico, data e resultados; guardar arquivos externos. O token ainda não representa documento público vigente.
2. Produzir PDF candidato com QR da revisão antes da assinatura final. Para PDF já assinado não modificar automaticamente; seguir PV-05. Calcular hash canônico do pacote de dados e do candidato; encaminhar à conferência/aprovação.
3. Registrar aprovação vinculada ao conteúdo e arquivo exatos, autorização técnica e evidência aplicável. Alterações materiais exigem nova aprovação; assinatura final permitida após aprovação somente pelo procedimento homologado, preservando cadeia de correspondência candidato/final, sem alteração de conteúdo técnico.
4. Persistir arquivo final privado e confirmar hash/estado `ready`. Em transação curta, travar OS, certificado e revisão; revalidar conteúdo, autorização, pendências relevantes e arquivo. Se houver revisão vigente, marcar como substituída antes de publicar a nova dentro da mesma transação. Atualizar ponteiro, evento de publicação, prazo e auditoria. Falha reverte a alteração de vigência.
5. Jobs e tentativas devem ser idempotentes por revisão/operação. Repetir publicação não cria nova numeração nem novo certificado. Arquivos órfãos de tentativa falha continuam privados e sujeitos à política de retenção; reserva não é reaproveitada.

BD e storage não compartilham a mesma transação: arquivo é persistido antes do commit de publicação. Monitoramento e backup precisam preservar esse vínculo; detectar arquivo ausente/corrompido e tratar como incidente, não regenerar documento publicado de cadastro atual.

### 16.4 Cancelamento e QR

Travar a identidade e conferir se a revisão é a publicada vigente. [CancelCertificateRevision](../../app/Actions/Certificates/CancelCertificateRevision.php) registra o motivo, cancela a revisão e retira o ponteiro de vigência. Preservar o arquivo, o hash e o token sem reativar revisão anterior. A consulta pública busca apenas o token opaco e estado; campos permitidos por lista explícita, sem PDF, dados técnicos completos, cliente/TAG sensível por padrão. Token reservado/rótulo de rascunho não prova autenticidade. A [consulta atual](../../app/Services/Certificates/PublicCertificateVerification.php) exige empresa ativa de demonstração. A política para empresa desativada no uso oficial depende de PV-06.

### 16.5 Download do portal

Resolver vínculo e contato ativos. Exigir disponibilidade explícita e escopo total ou concessão vigente. Buscar somente revisão vigente `published`, pertencente a cliente/tenant, arquivo final `ready`. Revalidar imediatamente antes de responder. ZIP: validar cada item na preparação e na entrega; se revisão mudou ou acesso foi revogado, descartar lote e exigir nova solicitação, sem entregar versão cancelada como vigente. Usar arquivos ZIP temporários privados, limites de quantidade/tamanho e limpeza. Download público nunca habilitado no MVP. Uma vez que bytes já foram entregues ao destinatário, o sistema não pode revogá-los retroativamente; QR informa situação atual.

## 17. Estados e índices de leitura

| Agregado | Fonte de verdade |
|---|---|
| Proposta | revisão corrente + decisão, validade calculada na data pertinente |
| OS operacional | `work_orders.operational_status` + transições autorizadas |
| OS comercial | divergências, avaliação e destinações; não um status livre |
| OS técnico | itens executados, conferências, aprovações válidas e disposições |
| OS documental | documentos exigidos versus revisões vigentes publicadas ou disposição formal |
| Certificado | revisão vigente apontada, histórico de estados e eventos |
| Prazo | ocorrência real + definição confirmada, nunca status fixo no ativo |

Não contar certificados para medir progresso de equipamentos sem distinguir itens repetidos, documentos extras e serviços que não exigem ativo/documento. Para 20 itens genéricos e cinco identificados, o saldo ainda aberto não é divergência final. Filtros e totais devem distinguir quantidade planejada, unidades identificadas, ocorrências realizadas e documentos publicados.

Índices de consulta adicionais a validar com volume real e `EXPLAIN`: `work_orders(tenant_id,operational_status,opened_at)`, `service_execution_items(tenant_id,customer_id,performed_on)`, `certificates(tenant_id,customer_id,execution_item_id)`, `certificate_revisions(tenant_id,customer_id,status,published_at)`. Índices com tenant na esquerda; índice global somente onde apropriado (login, token QR, storage key). Não indexar todos os campos JSON por antecipação. Campos técnicos que futuramente exigirem filtro intensivo podem ganhar coluna gerada/indexada sem abandonar schema versionado.

## 18. Evolução do esquema

O [inventário por módulo](schema.md) cobre os arquivos de migration até `2026_12_27_000003` e distingue os registros de aplicação por ambiente. A criação e atualização usam as migrations incrementais versionadas. A [sequência planejada originalmente](../historico/dados.md) fica como referência histórica.

## 19. Cobertura de requisitos e testes de integridade

| Área / referência BRD | Verificação mínima da modelagem |
|---|---|
| RN-TEN, RN-ACL / CT-01,02,12,24 | FK cross-tenant e cross-client rejeitada; papéis isolados; um vínculo ativo por contato; signatário sem autorização negado |
| RN-ATV, RN-SRV / CT-03,06,16,26 | ativo sem TAG; versão de schema preservada; serviço genérico sem identificação; atualização cadastral não muda snapshot |
| RN-PRO / CT-03,04,05 | revisão e itens históricos, aceite exato e bloqueio da criação direta |
| RN-OS, RN-EXE / CT-07,08,09,10,25 | substituição/adicional registrados; campo sem custódia; várias visitas; data real; revisão não reescreve execução; encerramento coerente |
| RN-DIV / CT-06,07,10,11 | alerta deduplicado; impacto granular; resolução não apaga fato; decisão não publicar continua impeditiva |
| RN-CER, RN-REV / CT-11,13,14,15,16,17 | dois modelos nativos e importado; hash de conteúdo e PDF; revisão vigente única; falha de storage sem status publicado |
| RN-QR, RN-POR / CT-18,19,23 | QR exato da revisão, sem download público; ZIP revalidado; rascunho invisível |
| RN-VEN / CT-20,21 | prazos por ativo+serviço; revisão e importação antiga não alteram indevidamente prazo; cancelamento sem fallback automático |
| RN-NUM / CT-22 | transações concorrentes e unicidade mesmo em mudança de série; número abandonado não reutilizado |
| RN-AUD / CT-01 a CT-25 | auditoria de operações críticas; backup restaurável; histórico íntegro |

Cenário adicional: técnico registra A executado, B não localizado, C substituição de B e D adicional. A e C podem gerar registros técnicos distintos; B possui destinação não realizada; D não precisa de linha de planejamento prévia. Apenas itens afetados por pendência impeditiva têm publicação bloqueada. Revisão 01 da OS concilia planejamento, preservando revisão 00 e as quatro ocorrências/identificações. Certificados publicados de A não são regenerados.

## 20. Decisões técnicas propostas e validações pendentes

| Tema | Proposta / limite |
|---|---|
| Identificadores | BIGINT interno e UUID aleatório para QR, em vez de UUID em todas as PKs. |
| Definição de tipos | A tabela `asset_type_versions` preserva versões para a validação dos campos técnicos. Preservar os valores das versões anteriores. |
| Usuários | Identidade global com vínculos interno e externo separados. Vários contatos por cliente, com no máximo um vínculo ativo por contato. |
| Autorização técnica | Critério por perfil ou por serviço e classificação. Homologação técnica continua em PV-03. |
| Documentos multiativos | Modelo inicial 1 ocorrência → N documentos. Laudo agrupado de múltiplas ocorrências não está modelado; confirmar antes de congelar esquema. |
| Vencimentos | Histórico relacional derivado de revisão/registro técnico e consulta atual por data real; sem dashboard ou notificações. Política de empate e ausência de prazo depende de PV-08. |
| Numeração | Atendimento contínuo desde 1 nas empresas novas. Confirmar a série e os contadores do piloto, inclusive reservas de certificados e laudos por período (PV-09). |
| Imutabilidade | Policies + serviços de domínio transacionais + constraints e testes. Controles de banco adicionais serão avaliados; não afirmar que log é inviolável por administrador de infraestrutura. |
| Assinatura/QR | PDF final aprovado e preservado; workflow de assinatura e documento já assinado depende de PV-04/05. |
| Portal e validação pública | Sem PDF público; histórico interno; confirmar metadados e continuidade após desativação (PV-06/07). |
| Conciliação | Não automatizar autorização ou saldo comercial complexo; critérios de campo e retomada de OS pendentes (PV-01/02/10). |
| Migração | Nenhuma importação em massa de cadastros/certificados antigos incluída por presunção; validar formato, retenção e volume (PV-11). |
| Infraestrutura | MySQL 8.4 compartilhado, RBAC próprio, isolamento por empresa, Redis e armazenamento privado. Ver a [arquitetura](Arquitetura_Laravel_MVP.md) para dependências e validações no destino. |

**Bloqueios para produção:** homologação dos modelos e procedimentos pelo laboratório, definição de assinatura e QR de importados, validação das permissões técnicas, política de retenção/backup e validação operacional com o cliente. A modelagem é lógica. Na DEV-002 foi validada a conectividade com MySQL 8.4 em bancos vazios; nenhuma migration ou teste das constraints de domínio foi executado. Não implica conformidade normativa já comprovada.
