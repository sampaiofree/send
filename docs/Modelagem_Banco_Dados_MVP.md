# Modelagem lógica de dados — Gestão de Serviços de Inspeção e Certificados

**Versão:** 0.1 · **Data:** 16/12/2026 · **Situação:** proposta técnica para aprovação

**Cliente piloto:** SEND Metrologia e Engenharia

**Referências:** `PRD_1.md` v0.1 e `BRD_2.md` v0.1.

**Destino:** Laravel / MySQL compartilhado, monólito modular, arquitetura multiempresa.

## 1. Objetivo e limites

Este documento define o modelo lógico que orientará migrations, models, relacionamentos, policies e serviços de domínio. Não é uma migration pronta nem uma especificação normativa do laboratório. O escopo aprovado permanece inalterado: cálculos externos, preenchimento manual dos resultados e dos padrões, dois modelos nativos de manômetro, importação de outros PDFs, execução flexível e portal de certificados. Nenhum módulo fiscal, cobrança SaaS, funcionamento offline, cadastro central de padrões ou editor visual é acrescentado.

Os campos e escolhas de implementação a seguir são propostas técnicas. As decisões pendentes PV-01 a PV-12 do BRD continuam abertas, principalmente homologação dos modelos, assinatura e autorização em campo.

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
    CUSTOMERS ||--o{ CUSTOMER_PORTAL_USERS : accesses
    USERS ||--o{ CUSTOMER_PORTAL_USERS : authenticates
    CUSTOMERS ||--o{ CUSTOMER_LOCATIONS : owns
    CUSTOMERS ||--o{ ASSETS : owns
    ASSET_TYPES ||--o{ ASSETS : classifies
    ASSET_TYPES ||--o{ ASSET_TYPE_VERSIONS : defines
    ASSET_TYPES ||--o{ ASSET_TYPE_SERVICE : supports
    SERVICES ||--o{ ASSET_TYPE_SERVICE : accepts
    CUSTOMERS ||--o{ PROPOSALS : receives
    PROPOSALS ||--o{ PROPOSAL_REVISIONS : versions
    PROPOSAL_REVISIONS ||--o{ PROPOSAL_ITEMS : contains
    PROPOSAL_REVISIONS o|--o{ WORK_ORDERS : originates
    CUSTOMERS ||--o{ WORK_ORDERS : requests
    WORK_ORDERS ||--o{ WORK_ORDER_REVISIONS : plans
    WORK_ORDER_REVISIONS ||--o{ WORK_ORDER_REVISION_ITEMS : contains
    WORK_ORDERS ||--o{ SERVICE_EXECUTIONS : visits
    SERVICE_EXECUTIONS ||--o{ SERVICE_EXECUTION_ITEMS : records
    WORK_ORDER_REVISION_ITEMS o|--o{ SERVICE_EXECUTION_ITEMS : planned_origin
    ASSETS o|--o{ SERVICE_EXECUTION_ITEMS : serviced
    WORK_ORDERS ||--o{ ASSET_CUSTODY_EVENTS : custody
    ASSETS ||--o{ ASSET_CUSTODY_EVENTS : received
    SERVICE_EXECUTION_ITEMS o|--o{ ASSET_CUSTODY_EVENTS : reference
    SERVICES ||--o{ SERVICE_EXECUTION_ITEMS : performed
    SERVICE_EXECUTION_ITEMS ||--o{ TECHNICAL_RECORDS : versions
    WORK_ORDERS ||--o{ EXECUTION_DISCREPANCIES : flags
    EXECUTION_DISCREPANCIES ||--o{ DISCREPANCY_AFFECTED_ITEMS : impacts
    SERVICE_EXECUTION_ITEMS ||--o{ CERTIFICATES : produces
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
| `owner_membership_id` | bigint unsigned opcional até o aceite inicial ou resolução do legado. FK restritiva `(id, owner_membership_id) → tenant_user(tenant_id, id)` |
| `legal_name`, `trade_name` | str(255)! / str(255)? |
| `tax_id` | str(20)? CNPJ normalizado; não é a chave do tenant |
| `email`, `phone` | str(255)? / str(40)? |
| `address` | json? endereço estruturado |
| `timezone` | str(64)! |
| `status` | str(32)! `active`, `inactive` |

`IDX(status)`. Um único perfil de empresa emissora por tenant. Outros CNPJs de faturamento podem ser descritos em texto comercial; não modelar filiais fiscais agora.

### 4.2 `tenant_settings`

`tenant_id! UQ`; `logo_file_id? FK stored_files`; `accreditation_profile? json` (organismo, identificação do laboratório, referências, textos aprovados; não implica acreditação de todos os serviços); `document_defaults? json` (rodapé, condições e configurações aprovadas). 1:1 com tenant. Dados de identidade usados em documentos devem ser copiados em snapshot. Configurações de acesso público não habilitam download público no MVP.

**DEV-006:** identidade e configurações textuais implementadas com UQ(tenant_id), UQ(tenant_id,id) e FK restritiva para tenants. `logo_file_id` e FK composta `(tenant_id,logo_file_id)` serão introduzidos juntos após a criação de `stored_files` na DEV-007.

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

Permissões de conferência, aprovação, publicação e cancelamento são distintas. Papéis iniciais são seeds configuráveis. A estrutura lógica foi ratificada para RBAC próprio no ADR-02; as tabelas permanecem a única fonte de permissões.

### 4.6 `technical_authorizations` — autorização de signatário

`tenant_user_id! FK tenant_user`, `service_id! FK services`, `classification! str(32)` (`accredited`, `non_accredited`), `valid_from! date`, `valid_until? date`, `revoked_at? ts`, `scope_notes? text`, `granted_by_membership_id! FK tenant_user`, `evidence_file_id? FK stored_files`. `IDX(tenant_id,tenant_user_id,service_id,classification,valid_from)`. Registra autorização técnica independentemente do papel. Validade e limites de escopo são verificados na aprovação; registrar snapshot da autorização aplicada. Granularidade por serviço/classificação é a proposta inicial; confirmar se é necessário restringir por modelo, faixa, grandeza ou procedimento antes de homologar (PV-03). Texto livre sozinho não é uma garantia automática de competência.

**Implementação incremental DEV-004.** A tabela `technical_authorizations` já possui FKs compostas para os dois vínculos e para `services`. O campo opcional `evidence_file_id` e sua FK de mesmo tenant serão criados juntos na DEV-007 (armazenamento privado). Até lá, nenhuma evidência de arquivo pode ser associada. A revogação preserva o conteúdo original; a vigência usa a data civil da empresa. A política adicional de competência permanece pendente (PV-03).

### 4.7 `customer_portal_users` — acesso externo

`customer_id! FK customers`, `user_id! FK users`, `status! str(32)`, `activated_at? ts`, `disabled_at? ts`. `UQ(tenant_id,customer_id,user_id)`. Para impor máximo de uma conta ativa no MVP, coluna gerada anulável `active_customer_id = CASE WHEN status='active' THEN customer_id ELSE NULL END`; UQ(tenant_id,active_customer_id). Desabilitar não apaga histórico; reativar sob a mesma restrição. Futuramente remover essa unicidade para múltiplas contas e adicionar acesso por unidade; não criar módulo de permissões de unidades agora. Sessão do portal determina um vínculo exato, nunca apenas e-mail/ID de cliente fornecido pelo navegador.

## 5. Clientes e ativos

### 5.1 `customers`

`internal_code! str(80)`, `person_type! str(16)` (`individual`,`company`), `legal_name! str(255)`, `trade_name? str(255)`, `tax_id? str(20)`, `email? str(255)`, `phone? str(40)`, `primary_location_id? FK customer_locations` (DEV-009), `notes? text`, `active! bool`. `UQ(tenant_id,internal_code)`, `IDX(tenant_id,tax_id)`, `IDX(tenant_id,active,legal_name)`. Não impor unicidade de CNPJ sem validar duplicidades e estrutura de cadastro do cliente.

### 5.2 `customer_contacts`

`customer_id! FK customers`, `name! str(255)`, `position? str(120)`, `email? str(255)`, `phone? str(40)`, `is_primary! bool`, `active! bool`, `notes? text`. `IDX(tenant_id,customer_id,active)`. Contato não é usuário de portal automaticamente.

### 5.3 `customer_locations`

`customer_id! FK customers`, `code! str(80)`, `name! str(255)`, `type! str(32)` (`site`,`vessel`,`facility`,`other`), `address? json`, `notes? text`, `active! bool`. `UQ(tenant_id,customer_id,code)`, `IDX(tenant_id,customer_id,active)`. Unidade não é tenant nem cliente independente.

### 5.4 `asset_types` e `asset_type_versions`

| Tabela | Colunas |
|---|---|
| `asset_types` | `code! str(80)`, `name! str(160)`, `description? text`, `active! bool`, `current_version_id? FK asset_type_versions`; UQ(tenant_id,code) |
| `asset_type_versions` | `asset_type_id! FK asset_types`, `version_no! uint`, `schema! json`, `created_by_membership_id! FK tenant_user`, `change_reason? text`; UQ(tenant_id,asset_type_id,version_no) |

O schema é uma lista de campos com chave estável, rótulo, tipo (`string`, `decimal`, `integer`, `boolean`, `date`, `select`), unidade, obrigatório na conferência/aprovação quando aplicável, opções e limites permitidos. Sem código arbitrário, HTML livre ou fórmulas executáveis. Cada versão é imutável depois de referenciada; alterar rótulo, tipo ou regra cria nova versão. A versão vigente do tipo é referência para novos registros; atualizar ativo existente de versão exige validação e mapeamento explícitos. Campos antigos não são descartados silenciosamente.

```json
{
  "fields": [
    {"key": "range_min", "label": "Faixa inicial", "type": "decimal", "required": false},
    {"key": "range_max", "label": "Faixa final", "type": "decimal", "required": false},
    {"key": "unit", "label": "Unidade", "type": "select", "options": ["psi", "bar", "MPa"]},
    {"key": "resolution", "label": "Resolução", "type": "decimal"}
  ]
}
```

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
| `location_detail` | str(255)? |
| `specifications` | json! valores preenchidos tipados conforme versão do schema; coleção vazia admitida no cadastro |
| `status` | str(32)! `active`, `inactive`, `out_of_service` |
| `notes` | text? |

`UQ(tenant_id,internal_code)`. `IDX(tenant_id,customer_id,tag)`, `IDX(tenant_id,customer_id,serial_number)`, `IDX(tenant_id,customer_id,customer_location_id)`, `IDX(tenant_id,asset_type_id,status)`. TAG/série não são únicos; pesquisa de possíveis duplicidades é alerta. Identificador interno gerado mesmo se TAG desconhecida. Não armazenar `expiration_date` genérico. Local e especificações históricos ficam nos snapshots da execução e documento. A base permanente admite especificações vazias ou incompletas; os valores informados são validados pela versão vinculada. Resultados metrológicos pertencem aos registros técnicos da execução.

## 6. Catálogo de serviços

### 6.1 `service_categories`

`name! str(160)`, `code! str(80)`, `active! bool`, `description? text`; `UQ(tenant_id,code)`.

### 6.2 `services`

`service_category_id! FK service_categories`, `code! str(80)`, `name! str(200)`, `commercial_description? text`, `suggested_price? money`, `billing_unit! str(32)` (unidade, hora, diária etc.), `execution_modes! str(16)` (`field`,`laboratory`,`both`), `default_classification? str(32)` (`accredited`,`non_accredited`,`not_applicable`), `requires_asset! bool`, `requires_document! bool`, `requires_technical_approval! bool`, `active! bool`. `UQ(tenant_id,code)`; `IDX(tenant_id,service_category_id,active)`. Preço sugerido não altera valores históricos. O cadastro não autoriza automaticamente a acreditação. Para a SEND, configurar emissão e aprovação como padrão. Não permitir que configuração de serviço contorne aprovação exigida para publicação de certificado.

**Implementação incremental DEV-004.** Para preservar a FK técnica, apenas a identidade de `services` já foi criada com ID, tenant, código, nome, timestamps e chaves candidatas únicas. A DEV-012 completará os demais campos e índices desta seção, incluindo a FK composta para categoria. Nenhum catálogo ou serviço real é disponibilizado nesta etapa; manter IDs existentes caso seja necessário completar dados na migração posterior.

**Implementação DEV-012 (17/12/2026).** A migration incremental `2026_12_17_000018_complete_service_catalog` mantém IDs, códigos e FKs das autorizações existentes. Categoria obrigatória com FK composta e índice por tenant/categoria/situação. Para identidades anteriores, a categoria de revisão é criada por tenant e os serviços permanecem inativos, com compatibilidade específica ainda a completar e indicação de certificado importado. O cadastro operacional exige a definição de compatibilidade. `compatibility_mode! str(16)` distingue `all` (sem restrição, sem vínculos) e `specific` (tipos selecionados, ao menos um no cadastro concluído). Categorias e serviços são desativáveis, com código interno UUID gerado pelo servidor e preservado. Novos vínculos exigem categoria e tipos ativos; vínculos anteriores com cadastros desativados permanecem consultáveis. A alteração de categoria não modifica a situação dos serviços vinculados. Preço sugerido preservado em DECIMAL(14,2), sem conversão monetária em ponto flutuante na gravação.

### 6.3 `asset_type_service` e `service_document_defaults`

- `asset_type_service`: `asset_type_id! FK`, `service_id! FK`, UQ(tenant_id,asset_type_id,service_id). Ausência de relação não implica compatibilidade geral de serviço que exige ativo; avaliar explicitamente.
- `service_document_defaults`: `service_id! FK`, `classification! str(32)`, `template_key? str(100)` (catálogo global de modelos nativos), `document_kind! str(32)` (`certificate`,`report`), `generation_mode! str(16)` (`native`,`imported`); UQ(tenant_id,service_id,classification). Permite modelos diferentes por acreditação. Se nativo, o template deve estar habilitado para o tenant e ser compatível. Importação não requer template Blade. Na DEV-012, a configuração documental por classificação é gravada com `generation_mode=imported` e `template_key=NULL`; certificado é o padrão quando há exigência de documento, com opção de laudo. Serviços sem documento não precisam de defaults documentais. Quando houver certificado esperado, a aprovação técnica é obrigatória. A escolha de modelos nativos fica sujeita à habilitação e homologação na etapa documental.

## 7. Propostas comerciais

### 7.1 `proposals` — identidade comercial

`customer_id! FK customers`, `document_number_id? FK document_numbers`, `current_revision_id? FK proposal_revisions`, `created_by_membership_id! FK tenant_user`, `archived_at? ts`. `UQ(tenant_id,document_number_id)` quando não nulo. Identificação reservada na formalização. O ponteiro indica a revisão comercial corrente utilizável, não necessariamente o último rascunho criado.

### 7.2 `proposal_revisions`

| Colunas | Tipo / finalidade |
|---|---|
| `proposal_id`, `customer_id` | id! / id! FKs |
| `revision_no`, `status`, `model_type` | uint!; str(32)!; str(32)! (`commercial`,`technical`) |
| `customer_contact_id`, `customer_location_id` | id? / id? FKs mesmo cliente |
| `issue_date`, `valid_until` | date? / date?; exigidas na formalização conforme política |
| `purchase_order_reference` | str(120)? |
| `payment_terms`, `delivery_terms`, `freight_terms` | text? cada |
| `billing_instructions` | text? informações manuais do CNPJ faturador |
| `technical_scope`, `supplier_responsibilities`, `customer_responsibilities` | text? cada |
| `commercial_conditions`, `notes` | text? cada |
| `subtotal`, `discount_total`, `grand_total` | money! cada |
| `snapshot` | json? obrigatório ao formalizar (emissor, cliente, contato, termos, modelo e itens) |
| `pdf_file_id` | id? FK stored_files; obrigatório quando formalizada |
| `created_by_membership_id`, `change_reason`, `formalized_at` | id! FK tenant_user; text?; ts? |

`UQ(tenant_id,proposal_id,revision_no)`; `IDX(tenant_id,customer_id,status,valid_until)`. Estados: `draft`, `awaiting_approval`, `approved`, `rejected`, `expired`. Revisão anterior mantém seu aceite; vigência para nova OS depende de ponteiro e política comercial. Nova revisão em rascunho não sobrescreve a formalizada. Não admitir duas revisões editáveis simultâneas por proposta (trava transacional).

**Decisão de 19/12/2026 — RF-05, RN-PRO-001/004.** O servidor deriva `model_type` de `supplier_responsibilities` e `customer_responsibilities` ao salvar, com limite de 10.000 caracteres por campo. Mantém-se o valor original em cópias até a conferência de eventual divergência. Não há migração nem reclassificação de documentos. Os snapshots operacionais novos incluem `responsibilities` somente quando há texto impresso e aplicado. Nesse objeto cabem apenas as duas chaves de responsabilidade preenchidas. A ausência do objeto preserva o hash dos planos sem responsabilidades. Aceites, aplicações e autorizações existentes identificam a versão acordada inclusive para consulta de revisões anteriores.

### 7.3 `proposal_items`

`proposal_revision_id! FK`, `customer_id! FK`, `line_no! uint`, `service_id! FK services`, `asset_type_id? FK asset_types`, `asset_id? FK assets`, `description! text`, `quantity! qty`, `unit_price! money`, `discount! money`, `line_total! money`, `classification_hint? str(32)`, `notes? text`, `technical_instructions? text`, `service_snapshot? json`. `UQ(tenant_id,proposal_revision_id,line_no)`. Quantidade >0, valores >=0, desconto <= subtotal; ativo específico implica quantidade 1. Usar aritmética decimal e política única de arredondamento monetário. Total da proposta derivado de itens menos desconto adicional, se houver; definir `discount_total` como soma dos descontos de itens no MVP, sem duplicar desconto no cabeçalho. Snapshot obrigatório na formalização.

### Implementação DEV-029A — Solicitações do cliente

A migration incremental `2026_12_19_000050_create_customer_requests` cria quatro tabelas. As referências aos cadastros da empresa incluem `tenant_id`. Vínculos com contatos, instalações, ativos, solicitações, arquivos e propostas incluem também `customer_id`.

| Tabela | Responsabilidade |
|---|---|
| `customer_requests` | Identificação, atendente, datas, versão, observações e situação. Cancelamento exige justificativa. O ID é interno e não consome sequência documental. |
| `customer_request_items` | Serviço opcional, equipamento ou tipo, quantidade positiva e detalhes informados. Sem serviço, o relato é obrigatório. Equipamento individual exige quantidade 1. |
| `customer_request_files` | Vínculo exclusivo do arquivo privado com a solicitação. A finalidade `customer_request_attachment` admite JPEG, PNG e PDF até 10 MiB por arquivo. |
| `customer_request_conversions` | Unicidade por empresa e solicitação e por empresa e proposta. A coluna `link_type` distingue `conversion` (padrão e vínculos anteriores) de `receipt` (solicitação iniciada explicitamente para proposta direta). Sem solicitação não há linha. |

A trilha de alterações usa `activity_logs`. Os estados são `draft`, `awaiting_proposal`, `converted`, `linked` e `cancelled`. Os dados financeiros permanecem na proposta. O texto legado `work_orders.customer_request` mantém a finalidade e os dados anteriores.

### Implementação DEV-029A.1 — Instruções por item

A migration incremental `2026_12_19_000051_add_technical_instructions_to_planned_items` acrescenta `technical_instructions` do tipo `TEXT` opcional em `proposal_items` e `work_order_revision_items`. O rascunho comercial aceita até 10.000 caracteres. `proposal_items.notes` continua destinado ao cliente no PDF. `work_order_revision_items.notes` permanece reservado às observações manuais do planejamento. Os campos estruturados da solicitação permanecem na origem. Não há reclassificação de texto antigo nem atualização de snapshots anteriores.

### Implementação DEV-029A.2 — Dados informados por equipamento

A versão imutável em `asset_type_versions.schema` admite `fields[].show_in_customer_request` e a lista `request_attributes` para `manufacturer` e `model`. Ausência significa oculto. Esses controles são independentes de `required`. A migration aditiva 000052 mantém nulos os novos campos nas linhas preexistentes.

| Campo | Uso |
|---|---|
| `customer_request_items.asset_type_version_id` | Referência por empresa e versão. Para item por tipo, uma segunda FK exige que a versão pertença ao tipo. Para equipamento identificado, o tipo é derivado do ativo na seleção e o campo `asset_type_id` continua nulo. |
| `customer_request_items.equipment_data` | JSON de respostas pela chave estável ou atributo básico. Exige versão quando preenchido. Números preservam a representação decimal e booleanos usam verdadeiro ou falso. Ausência de resposta omite a chave. |
| `customer_request_items.equipment_label` | Texto de identificação na data da seleção para preservar a leitura do detalhe. |
| `proposal_items.source_request_item_id` | FK opcional por empresa, cliente e ID de origem, preservada nas revisões. Propostas diretas e linhas comerciais acrescentadas manualmente ficam sem esse vínculo. |

O campo legado `measurement_range` mantém o texto e o destino originais. Uma resposta de capacidade do equipamento permanece na solicitação. Cabe ao comercial conferir o texto de `technical_instructions` antes da formalização.

### Implementação DEV-029 — rascunhos

As tabelas `proposals`, `proposal_revisions` e `proposal_items` são disponibilizadas com cliente fixo, FKs compostas, revisão 00 e estado `draft`. `registration_key` (UUID único por tenant) identifica a solicitação de criação. O item inclui `planned_mode` e `customer_location_id` opcional para reaproveitamento operacional. Quantidades genéricas de equipamento são inteiras e ativos específicos têm quantidade 1. Para serviços fracionáveis sem equipamento, admitir três casas decimais. O valor bruto por item é arredondado para centavos (metade para cima); `discount` é monetário, `line_total = bruto − discount`, e os totais da revisão somam as respectivas linhas. Constraints verificam valores, tipo de modelo, validade e estado inicial. O número, o ponteiro comercial corrente e o snapshot serão preenchidos na formalização DEV-030, após a extensão das constraints para os estados correspondentes. As decisões comerciais seguem DEV-031.

### Implementação DEV-030 — formalização

A revisão passa de `draft` a `awaiting_approval` na confirmação da formalização. `base_revision_id` referencia a revisão anterior da mesma proposta, `draft_slot` derivado do estado garante um único rascunho por proposta, `formalized_by_membership_id` identifica o responsável e `content_hash` registra SHA-256 do snapshot canônico. A combinação de snapshot, PDF privado obrigatório e metadados de formalização é protegida por constraints. `proposal_items.service_snapshot` conserva os dados da linha na formalização. O arquivo `proposal_pdf` tem vínculo composto por tenant/cliente e referência única por revisão. O número comercial reservado em `document_numbers` usa chave estável por proposta e é atribuído em transação junto à revisão formalizada. Revisões subsequentes mantêm o mesmo número, substituindo apenas o ponteiro comercial corrente após formalização bem-sucedida. O estado de aceite e o vínculo com a OS serão ampliados na DEV-031.

**Localização na proposta (migration 000053).** `proposal_items.asset_location_hash` é opcional e calculado no servidor para equipamentos em campo. A comparação inclui equipamento, unidade, vínculo setorial e detalhe permanente. Linhas antigas ficam intactas. O campo `customer_location_id` registra a unidade do equipamento ou a escolha manual. Para linhas genéricas, o valor nulo acompanha mudanças no cabeçalho até a emissão.

O snapshot registra `location_source` (`asset`, `item`, `header` ou `laboratory`) e a unidade resolvida em `location`. A constraint `woi_planned_location_check` permite `work_order_revision_items.location_kind = asset_unlocated` para equipamento identificado em campo sem unidade e sem nome alternativo. Esse item tem snapshot de local nulo mesmo com local geral preenchido. As FKs compostas existentes permanecem em vigor.

### DEV-INT-02 · Comunicação manual da revisão emitida

A migração incremental 000056 adiciona `tenant_settings.allow_message_customization` com padrão falso e a identidade única da revisão por empresa, cliente, proposta, revisão e PDF. A reversão bloqueia perda de histórico ou política habilitada.

| Tabela | Integridade e proteção |
|---|---|
| `message_templates` | Versões por empresa, evento e canal. Assunto e corpo cifrados, autor vinculado, padrão inicial v1. |
| `proposal_share_links` | Digest exclusivo, token cifrado até a revogação, hash do snapshot e SHA-256 do PDF. A coluna gerada `active_slot` limita a uma URL não revogada por revisão. |
| `communication_batches` | Funcionário, cliente, operação UUID única por empresa e HMAC da solicitação. `acting_role_id` opcional guarda o perfil original para revalidar entregas. Identificador histórico sem FK para permitir exclusão do perfil e negar novas tentativas nesse modo. |
| `proposal_communications` | Uma linha por lote. FKs compostas conferem o cliente do lote e a identidade completa do link, revisão e arquivo. |
| `communication_deliveries` | Evento UUID único, HMAC por empresa e canal para deduplicação no lote, versões, estado e referência de reenvio. Destino, origem, cabeçalhos e mensagem ficam cifrados sem token. |
| `communication_attempts` | Sequência única por entrega, início e conclusão, código controlado e recibos cifrados. Tentativas concluídas permanecem intactas. |

### 7.4 `proposal_decisions` (append-only)

`proposal_revision_id! FK`, `customer_id! FK`, `decision! str(16)` (`approved`,`rejected`), `decided_at! ts` (data real do aceite), `recorded_by_membership_id! FK tenant_user`, `method! str(32)` (e-mail, pedido de compra, telefone, escrito, outro), `authorized_by_name? str(255)`, `reference? str(255)`, `evidence_file_id? FK stored_files`, `notes? text`. `IDX(tenant_id,proposal_revision_id,decided_at)`. Decisão tardia preserva data efetiva e data do registro. Aceite válido e revisão comercial utilizável devem ser validados antes de abrir OS. Alterar aceite requer novo evento autorizado; não editar fato histórico.

### Implementação DEV-031 — decisão e conversão

`proposal_decisions` possui unicidade por revisão, FKs compostas, `content_hash` e `pdf_sha256` da versão formalizada. A decisão altera o estado para `approved` ou `rejected` e preserva o snapshot. A evidência, quando anexada, possui finalidade privada `proposal_decision_evidence`. `work_orders.source_proposal_id` é único por empresa e proposta; `source_proposal_revision_id` conserva a primeira revisão aprovada. `customer_request` é o texto opcional de solicitação. `work_order_revision_items.source_proposal_item_id` identifica a linha comercial incorporada. `work_order_commercial_acceptances` registra cada aceite e hash do planejamento; `work_order_commercial_applications` registra sua aplicação às revisões da mesma OS. Ambos são append-only e usam FKs compostas. `operational_authorizations.commercial_acceptance_id` vincula a autorização comercial à liberação. `tenant_settings.requires_approved_proposal` rege criação, vínculo manual e liberação, com exigência inicial para a SEND.

## 8. Ordens de serviço — planejamento

### 8.1 `work_orders`

| Colunas | Tipo / finalidade |
|---|---|
| `customer_id` | id! FK customers |
| `document_number_id` | id? FK document_numbers, atribuído na liberação |
| `source_proposal_revision_id` | id? FK proposal_revisions aprovada, mesmo cliente |
| `origin` | str(16)! `proposal`,`direct` |
| `direct_reason` | text? exigido quando `direct` |
| `current_released_revision_id` | id? FK work_order_revisions, da mesma OS |
| `operational_status` | str(32)! `draft`,`open`,`in_progress`,`completed`,`cancelled` |
| `coordinator_membership_id`, `created_by_membership_id` | id? / id! FKs tenant_user |
| `opened_at`, `completed_at`, `cancelled_at` | ts? cada |
| `closure_reason` | text? para cancelamento e disposições excepcionais |

`UQ(tenant_id,document_number_id)`; `IDX(tenant_id,customer_id,operational_status)`; `IDX(tenant_id,coordinator_membership_id,operational_status)`. ORIGEM `proposal` exige FK; `direct` exige justificativa e evidência/autorização aplicável. Uma proposta pode originar mais de uma OS estruturalmente; política de saldo ainda não homologada (PV-10). Andamentos comercial, técnico e documental derivados, não campos livres editáveis.

### 8.2 `work_order_revisions`

`work_order_id! FK`, `customer_id! FK`, `revision_no! uint`, `status! str(32)` (`draft`,`released`,`superseded`,`abandoned`), `customer_contact_id? FK`, `default_location_id? FK customer_locations`, `scope? text`, `expected_start_date? date`, `expected_delivery_date? date`, `purchase_order_reference? str(120)`, `notes? text`, `snapshot? json`, `pdf_file_id? FK stored_files`, `created_by_membership_id! FK`, `released_by_membership_id? FK`, `released_at? ts`, `change_reason? text`. UQ(tenant_id,work_order_id,revision_no). Snapshot e dados de liberação obrigatórios ao liberar. Nova revisão não toma o lugar da liberada até transação de aprovação. Revisão inicial pode ser 0. Ponteiro da OS referencia a última liberada, mesmo se existir rascunho. Revisão liberada anterior passa a `superseded` sem alterar conteúdo.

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

**Implementação DEV-016.** A migration 000025 cria `service_execution_items`, `technical_records`, `execution_discrepancies` e `execution_attachments`. Acrescenta a referência explícita à revisão no item de execução para garantir via FK composta a correspondência entre atendimento, origem planejada, OS e cliente. O UUID de registro impede submissões duplicadas. O vínculo da versão técnica corrente é restrito ao próprio item. A detecção inicial de diferenças conserva o tipo, motivo, autor e ocorrência afetada em estado pendente de avaliação. O vínculo direto à ocorrência delimita o item afetado nesta etapa. Resoluções e destinações serão implementadas nas tarefas de conciliação. Anexos usam propósito `execution_attachment` e cliente obrigatório no arquivo privado. A execução individual com ativo tem quantidade um. O registro de ausência admite o ativo ainda desconhecido.

**Implementação DEV-025.** A comparação deriva quantidades da revisão liberada e das ocorrências correspondentes, sem persistir contadores redundantes. A diferença `not_found` registra declaração explícita de equipamento não localizado, com ocorrência `not_performed` e motivo obrigatório. Registros históricos `not_performed` conservam seu tipo original. Uma diferença `quantity_change` por excedente registra `expected_quantity` da linha liberada e `actual_quantity` vinculada cumulativa no instante da detecção. Novas ocorrências e repetições não reescrevem divergências anteriores. A migration incremental 000031 amplia somente `execution_discrepancies.actual_quantity` para `DECIMAL(32,3)`, pois a soma de várias ocorrências válidas pode ultrapassar a capacidade de uma quantidade individual. As demais constraints permanecem aplicáveis.

### 9.3 `asset_custody_events` — recebimento/devolução (condicional)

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

`customer_id! FK customers`, `execution_item_id! FK service_execution_items`, `document_kind! str(32)` (`certificate`,`report`), `document_number_id? FK document_numbers`, `current_published_revision_id? FK certificate_revisions`, `replaces_certificate_id? FK certificates` (reemissão com outro número, excepcional), `created_by_membership_id! FK`. `UQ(tenant_id,document_number_id)`, `IDX(tenant_id,execution_item_id,document_kind)`, `IDX(tenant_id,customer_id,current_published_revision_id)`. Um item pode originar N documentos por necessidade real; controlar duplicidade da emissão principal na aplicação com trava do item. Não criar um novo documento para mera correção. Um certificado pertence a uma ocorrência individual; se no futuro houver laudos que reúnam diversos ativos/serviços em um só documento, adicionar relacionamento N:N com itens — não presumir suporte multiativo no MVP. Confirmar necessidade de laudos agregados com SEND antes de fechar migrations.

### 11.3 `certificate_revisions` — conteúdo e estado da versão

| Colunas | Tipo / finalidade |
|---|---|
| `certificate_id`, `customer_id` | id! / id! FKs |
| `revision_no` | uint! começa em 0 |
| `status` | str(32)! `draft`,`awaiting_approval`,`returned`,`approved`,`published`,`superseded`,`cancelled`,`abandoned` |
| `generation_mode`, `classification` | str(16)! (`native`,`imported`), str(32)! |
| `template_version_id` | id? FK certificate_template_versions; obrigatório se nativo |
| `technical_record_id` | id? FK technical_records; pertence à ocorrência do certificado |
| `public_token` | CHAR(36)? UUID aleatório v4, UQ global; reservado antes de inserir QR |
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

**Implementação incremental DEV-019.** A migration 000027 estabelece `certificate_template_versions` com uma versão global de código para o modelo de demonstração de manômetro não acreditado, `certificates` e `certificate_revisions`. A configuração do modelo habilitado nesta entrega reaproveita `service_document_defaults` por classificação em demonstração local. A identidade de certificado e a revisão 00 estão vinculadas à ocorrência individual do equipamento, com FKs compostas de tenant, cliente, item e versão técnica da mesma ocorrência. A FK da numeração tem o tipo documental correspondente, com valor nulo para rascunho. A revisão contém snapshots, dados técnicos estruturados, datas e hash canônico que conserva a ordem das linhas manuais. O estado nesta fatia é `draft`; o catálogo de modelos é protegido contra alterações pelo fluxo da aplicação. O UUID público, arquivos de aprovação e publicação, eventos de revisão, ponteiro vigente e registros confirmados de prazo serão acrescentados quando houver seus processos produtores. A DEV-019 limita-se ao certificado individual previsto em RF-09; a cardinalidade dos laudos agregados segue pendente de decisão. A definição do layout e campos técnicos de produção continua em PV-04.

### 11.4 `certificate_review_events` — conferência, aprovação e eventos documentais

`certificate_revision_id! FK`, `customer_id! FK`, `event_type! str(32)` (`submitted`,`checked`,`returned`,`approved`,`approval_invalidated`,`published`,`superseded`,`cancelled`), `actor_membership_id! FK`, `technical_authorization_id? FK technical_authorizations`, `authorization_snapshot? json`, `content_hash? hash`, `pdf_sha256? hash`, `reason? text`, `evidence_file_id? FK stored_files`, `occurred_at! ts`. Append-only. IDX(tenant_id,certificate_revision_id,occurred_at,id). A aprovação registra hash do pacote de dados exato, versão do modelo, identificação do PDF candidato e evidência de assinatura quando aplicável. Aprovação anterior não vale para conteúdo alterado; inserir evento de invalidação e limpar ponteiro. Conferência é independente do papel de signatário e obrigatória quando o procedimento assim exigir.

**Implementação incremental DEV-020.** A migration 000028 abre os estados `draft`, `awaiting_approval`, `returned` e `approved`, e cria os registros append-only de conferência e arquivos candidatos. A revisão mantém `candidate_file_id`, `checked_event_id` e `approved_event_id`, com FKs compostas da revisão, cliente, tenant e candidato. Os eventos associam o ator e, para aprovação, a autorização técnica do próprio ator, o snapshot da autorização, o hash do conteúdo e o SHA-256 do PDF candidato. O evento de envio preserva o pacote canônico de conteúdo. Os eventos de conferência e aprovação pertencem ao mesmo candidato. O retorno preserva o candidato; a reabertura limpa os ponteiros ativos e registra invalidação quando havia aprovação. A constraint de estado exige candidato e conferência para aprovação. Os estados de publicação e o arquivo final serão integrados nas etapas seguintes.

### 11.5 `certificate_revision_files`

`certificate_revision_id! FK`, `customer_id! FK`, `stored_file_id! FK`, `purpose! str(32)` (`source_pdf`,`candidate_pdf`,`signature_evidence`,`final_pdf`,`supporting_file`); UQ(tenant_id,certificate_revision_id,stored_file_id,purpose). IDX(tenant_id,certificate_revision_id,purpose). Diferenciar arquivo recebido, candidato à aprovação e arquivo final imutável. `final_pdf_file_id` em revisão identifica inequivocamente o arquivo de download; validar que o arquivo consta como final e pertence à mesma revisão. Arquivos candidatos substituídos permanecem privados conforme política de retenção. PDF importado deve ser conferido com metadados, nunca assumir que é equivalente apenas porque o nome coincide.

### 11.6 `document_dispositions` — exceção de encerramento (append-only)

`execution_item_id! FK`, `customer_id! FK`, `disposition! str(32)` (`waived`,`not_publish`,`invalidated`,`other`), `reason! text`, `actor_membership_id! FK`, `authorization_id? FK operational_authorizations`, `reverses_disposition_id? FK self`. IDX(tenant_id,execution_item_id,id). Permite destinação formal de documento obrigatório quando o procedimento autoriza; não equivale a certificado publicado. Invalidação de ocorrência não apaga resultado. Retificação usa evento reverso autorizado. A regra de negócio determina quais disposições permitem concluir a OS (PV-02).

DEV-028 disponibiliza `waived` e `not_publish` com autorização `final_disposition`, FKs compostas por OS/cliente e reversão única. A destinação ativa é verificada antes da solicitação e da efetivação da publicação. Outras disposições dependem da etapa e do procedimento correspondentes.

## 12. Vencimentos — preservar dados agora, indicadores depois

Não criar módulo de notificações nem tabela duplicada com data atualizada manualmente. A data fica em `certificate_revisions` quando documentada e no registro técnico quando não há documento (serviços configurados sem certificado). Para permitir consulta relacional sem extrair JSON, utilizar a seguinte tabela de histórico de definições de prazo, sem agenda ou motor de recorrência.

**Implementação incremental DEV-018.** A previsão operacional é gravada no objeto estruturado `technical_records.data.next_intervention` da versão técnica da ocorrência, com `next_due_date`, `source`, `recurrence_value`, `recurrence_unit`, `notes` e `performed_on` de referência quando informados. O vínculo ao ativo, serviço e cliente deriva do item de execução. Uma alteração ou retirada da previsão cria nova versão, preservando o conteúdo, hash, autor e data anteriores. A ausência do objeto em uma versão representa prazo não definido. O índice existente de item por tenant, ativo, serviço e data real sustenta a consulta provisória. A DEV-018 reaproveita esta estrutura e não requer migration. A projeção confirmada `service_due_records` será integrada quando a origem documental ou a aprovação da versão técnica estiver implementada, conforme as regras abaixo.

### 12.1 `service_due_records` (append-only)

`execution_item_id! FK`, `customer_id! FK`, `asset_id! FK`, `service_id! FK`, `certificate_revision_id? FK`, `technical_record_id? FK`, `next_due_date? date`, `source? str(32)`, `recurrence_value? uint`, `recurrence_unit? str(16)`, `notes? text`, `confirmed_by_membership_id! FK`, `confirmed_at! ts`. UQ(tenant_id,certificate_revision_id) para registros documentais; UQ(tenant_id,technical_record_id) para registros sem documento quando aplicável. IDX(tenant_id,asset_id,service_id,execution_item_id), IDX(tenant_id,customer_id,next_due_date). Para certificado, inserir a linha na mesma transação da publicação, copiando os dados da revisão (incluindo data nula). Para serviço sem documento, vincular a versão técnica aprovada. Ambas as origens são mutuamente exclusivas. O prazo de certificado tem como fonte de verdade a revisão; esta tabela é histórico relacional derivado, não cadastro paralelo editável.

### 12.2 Consulta de prazo atual

1. Selecionar ocorrências realmente executadas para `tenant_id + asset_id + service_id`, usando `performed_on` e, quando conhecido, horário real, não `created_at` nem data de publicação.
2. Identificar a ocorrência concluída mais recente apta conforme procedimento e revisar qualquer ocorrência posterior pendente: não apresentar prazo antigo como confirmação de que a intervenção mais recente foi válida.
3. Considerar prazo de revisão publicada vigente daquela ocorrência ou de registro técnico apto se não há documento exigido. Cancelamento/invalidação, ausência de prazo, empate sem resolução ou documentos vigentes conflitantes produzem estado sem confirmação, nunca retorno silencioso ao prazo antigo. Uma nova revisão substitui somente a definição do mesmo documento, não cria nova intervenção.
4. Classificar a data no fuso do tenant: `overdue` (< hoje), `due_today`, `upcoming` (> hoje), `undefined` (sem definição), `unconfirmed` (invalidação/ambiguidade/pendência relevante).

No MVP, realizar consulta/serviço de leitura com índices, sem materialização de dashboard. Futuramente uma projeção `asset_service_due_status` pode acelerar indicadores; manter o histórico como fonte. Não confundir vencimento da próxima intervenção com autenticidade documental.

## 13. Numeração documental

### 13.1 `document_sequences`

`document_type! str(32)` (`proposal`,`work_order`,`certificate`,`report`), `series_key! str(80)` (por exemplo `accredited`), `prefix? str(40)`, `suffix? str(40)`, `year_format! str(16)` (`none`,`yy`,`yyyy`), `reset_annually! bool`, `padding! uint`, `initial_counter! uint`, `active! bool`. UQ(tenant_id,document_type,series_key). Formato construído por código conhecido, sem execução de formato arbitrário. Separadores/prefixos configuráveis. Mudança de regra afeta futuras alocações; preservar o formato efetivamente utilizado em cada número. Na DEV-013, tipo e identificação da série são permanentes. O banco preserva todas as séries independentes, inclusive registros legados e inativos. CFG-05 expõe apenas as finalidades previstas para propostas, ordens de serviço e certificados. Formato implementado para homologação: prefixo + contador com preenchimento mínimo por zeros + ano opcional após `/` + sufixo. Reinício anual exige ano na identificação.

**Seleção automática na DEV-013.** As migrations 000020 e 000021 acrescentam `issuance_scope? str(32)` e `issuance_paused! bool` com valor inicial falso. UQ(tenant_id,document_type,issuance_scope) permite várias sequências independentes sem vínculo e uma escolha por finalidade. O escopo `default` indica a numeração única. Os escopos `accredited` e `non_accredited` são exclusivos de certificados. A pausa conserva a escolha de um modo de certificado enquanto o outro está em uso e exige escopo preenchido. A situação `active` continua controlando a disponibilidade da sequência. A aplicação altera o conjunto em uma transação. O modo único usa uma escolha e o separado exige duas escolhas distintas. Cada sequência conserva seus próprios contadores. A migração mantém intactas as chaves anteriores e aguarda conferência de vínculos legados antes da associação interna. A tela não recebe IDs de sequência. Novas chaves da interface são UUIDs gerados no servidor. O reinício anual fica protegido após a primeira reserva, importação ou inicialização de contador.

### 13.2 `document_sequence_counters`

`sequence_id! FK document_sequences`, `period_key! uint` (ano civil ou 0 para sequência contínua), `last_allocated! id` (BIGINT UNSIGNED numérico), timestamps. UQ(tenant_id,sequence_id,period_key). Bloqueio de linha em transação para incremento; inicializar com `initial_counter - 1` quando contador começa em 1 ou superior. Alterar contador jamais autoriza reutilizar número. Na DEV-013, `last_allocated` representa o limite superior já consumido ou deliberadamente retirado pelo ajuste de contador. Antes de inicializar um período é possível corrigir o contador inicial. Depois da inicialização, ajustes do próximo número apenas avançam esse limite. O contador inicial configura a base dos novos períodos.

### 13.3 `document_numbers` — registro de reservas

`sequence_id! FK`, `document_type! str(32)`, `period_key! uint`, `counter_value? id` (nulo para legado sem contador reconhecível), `display_number! str(160)`, `normalized_number! str(160)`, `format_snapshot! json`, `source! str(16)` (`generated`,`imported`), `reserved_by_membership_id! FK`, `reserved_at! ts`, `state! str(16)` (`reserved`,`assigned`,`abandoned`), `request_key! str(128)` (chave opaca de solicitação persistente para idempotência). UQ(tenant_id,sequence_id,period_key,counter_value), UQ(tenant_id,document_type,normalized_number), UQ(tenant_id,request_key). Número canônico deve distinguir séries/anos na apresentação; impedir colisão mesmo se a configuração mudar. Propostas, OS e certificados apontam para a reserva com FK única por tipo. Atribuição deve ser validada contra tipo correto; `certificates` admite `certificate` ou `report` conforme `document_kind`. Reserva abandonada permanece ocupada. Importar número existente sem renumerar exige verificação de duplicidade e compatibilidade com sequência. Se número externo corresponder a contador futuro, ajustar contador sob lock ou impedir colisão com nova reserva. Não prometer sequência sem lacunas.

**Implementação DEV-013 (17/12/2026).** FKs compostas de tenant para série/contador/membership. A FK de número inclui o tipo documental da série. Chave candidata (tenant, ID, tipo) preparada para os vínculos futuros. Número normalizado em Unicode NFC, maiúsculas e sem espaços externos, com unicidade também pela collation MySQL. Snapshot registra formato, ano civil, fuso, origem identificada pelo campo próprio e configuração aplicada. Reservas geradas começam como `reserved`; a atribuição e o abandono são transições definitivas e idempotentes. Cancelamento documental futuro mantém a reserva atribuída ocupada. A API interna de legado recebe a identificação externa exata e o ano civil explícito; quando o contador puder ser reconhecido no formato da série, sua posição é ocupada e o limite avança se necessário. Identificações sem contador reconhecível permanecem com contador nulo. Colisões de número normalizado impedem reserva sem consumir o contador. A DEV-013 disponibiliza apenas a configuração de séries na interface. A numeração real e os procedimentos de revisão/reclassificação seguem pendentes de PV-09/G02.

## 14. Arquivos e auditoria

### 14.1 `stored_files`

`customer_id? FK customers` (nulo apenas para arquivo de escopo empresarial, como logotipo), `disk! str(64)`, `storage_key! str(512)`, `original_name! str(255)`, `mime_type! str(120)`, `size_bytes! id`, `sha256! hash`, `status! str(32)` (`pending_scan`,`ready`,`rejected`,`quarantined`), `uploaded_by_membership_id? FK tenant_user`, `created_at! ts`. UQ(disk,storage_key); IDX(tenant_id,customer_id,status), IDX(tenant_id,sha256). Chaves privadas com prefixo tenant/identificador aleatório; nomes do usuário não viram caminhos. Arquivo `ready` significa persistido e aprovado no tratamento de upload. Bytes de arquivo referenciado por documento publicado não são substituídos. Hash identifica bytes, não assinatura digital. Não fornecer bucket ou URL pública permanente. IDs relacionados devem respeitar cliente e tenant; arquivos empresariais não ficam automaticamente acessíveis ao portal.

### 14.2 `execution_attachments`

`service_execution_id! FK`, `execution_item_id? FK`, `technical_record_id? FK`, `customer_id! FK`, `stored_file_id! FK`, `purpose! str(32)` (`photo`,`worksheet`,`evidence`,`other`), `description? text`, `created_by_membership_id! FK`. IDX(tenant_id,service_execution_id,execution_item_id). Quando houver registro técnico, exigir item correspondente. Planilhas XLSM são arquivos privados; não executar macros. As evidências de aprovação/autorizações possuem FKs diretas próprias. Não usar um anexo polimórfico sem verificação de pertencimento no núcleo do sistema.

### 14.3 `activity_logs` — auditoria append-only

`tenant_id? FK tenants` (somente nulo para evento estritamente global), `actor_user_id? FK users`, `actor_membership_id? FK tenant_user`, `actor_portal_link_id? FK customer_portal_users`, `actor_type! str(32)` (`internal`,`portal`,`platform`,`system`), `action! str(120)`, `subject_type! str(100)` (lista fechada de entidades), `subject_id? id`, `customer_id? FK customers`, `before_data? json`, `after_data? json`, `context? json` (motivo, request/job id), `occurred_at! ts`. IDX(tenant_id,subject_type,subject_id,occurred_at), IDX(tenant_id,actor_user_id,occurred_at), IDX(tenant_id,action,occurred_at). O vínculo genérico é deliberado apenas no log; registros técnicos críticos têm FKs e eventos específicos. Não registrar senhas, tokens privados, URLs temporárias ou dados excessivos. Usuários operacionais não podem alterar logs. Eventos de negócio e trilha de auditoria são complementares, não substitutos. Acesso excepcional do administrador global deve identificar motivo e contexto do tenant.

**DEV-006:** base de `activity_logs` implementada para administração e configurações. Campos e FKs de cliente/portal ficam para quando suas tabelas existirem. Projeção de leitura com escrita explícita append-only na aplicação. O MySQL local rejeitou triggers sem privilégio SUPER (erro 1419); proteção adicional contra SQL privilegiado permanece pendente na DEV-007.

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

Lock da OS; validar revisão em rascunho e autorização; reservar número inicial quando necessário (reserva persistida, não reutilizada se emissão abortar); gerar snapshot e persistir PDF quando exigido; confirmar revisão liberada, atualizar ponteiro e situação da anterior, gravar evento/auditoria. Revisão anterior mantém itens. Se PDF necessário falhar, não marcar revisão liberada. Nenhuma linha de execução é atualizada por mudança de planejamento.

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

Lock da identidade e revisão; evento de cancelamento com motivo; status cancelado, remover ponteiro se era vigente e preservar arquivo/hash/token. Não restaurar automaticamente revisão substituída. A consulta pública busca apenas o token opaco e estado; campos permitidos por lista explícita, sem PDF, dados técnicos completos, cliente/TAG sensível por padrão. Token reservado/rótulo de rascunho não prova autenticidade. A decisão de continuidade de validação pública com tenant desativado está pendente (PV-06).

### 16.5 Download do portal

Resolver vínculo de portal ativo. Buscar somente revisão vigente `published`, pertencente a cliente/tenant, arquivo final `ready`. Revalidar imediatamente antes de responder. ZIP: validar cada item na preparação e na entrega; se revisão mudou ou acesso foi revogado, descartar lote e exigir nova solicitação, sem entregar versão cancelada como vigente. Usar arquivos ZIP temporários privados, limites de quantidade/tamanho e limpeza. Download público nunca habilitado no MVP. Uma vez que bytes já foram entregues ao destinatário, o sistema não pode revogá-los retroativamente; QR informa situação atual.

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

## 18. Sequência sugerida de criação das migrations (não executar nesta etapa)

| Ordem | Grupo | Dependências |
|---|---|---|
| 1 | Tenants, users, memberships, permissões e papéis | base global |
| 2 | Clientes, contatos, locais, vínculo do portal | tenant e identidade |
| 3 | Arquivos privados, configurações da empresa | tenant, cliente, membership |
| 4 | Tipos/versões de ativo, ativos, serviços, categorias, pivôs | clientes e tenant |
| 5 | Modelos/versionamento de template, defaults de serviço, autorizações técnicas | catálogo e membership |
| 6 | Sequências, contadores, números | tenant e membership |
| 7 | Propostas, revisões, itens, decisões | cliente, catálogo, arquivos, número |
| 8 | OS, revisões e itens planejados | proposta e catálogo |
| 9 | Visitas, itens reais, registros técnicos, custódia e anexos | OS e ativos |
| 10 | Divergências, impactos, eventos, autorizações e destinações | execução e planejamento |
| 11 | Certificados, revisões, eventos, arquivos e disposições documentais | execução e modelos |
| 12 | Registros de vencimento e auditoria | certificados e execução |
| 13 | FKs de ponteiros e ciclos, restrições compostas, índices e seeds iniciais | tabelas criadas |

Adicionar chaves candidatas necessárias no momento de criação, mesmo quando FKs cíclicas forem aplicadas posteriormente. Não desabilitar checagem de FK como estratégia permanente.

## 19. Cobertura de requisitos e testes de integridade

| Área / referência BRD | Verificação mínima da modelagem |
|---|---|
| RN-TEN, RN-ACL / CT-01,02,12,24 | FK cross-tenant e cross-client rejeitada; papéis isolados; vínculo portal único ativo; signatário sem autorização negado |
| RN-ATV, RN-SRV / CT-03,06,16,26 | ativo sem TAG; versão de schema preservada; serviço genérico sem identificação; atualização cadastral não muda snapshot |
| RN-PRO / CT-03,04,05 | revisão e itens históricos, aceite exato e OS direta autorizada |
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
| Definição de tipos | Versionar schema JSON em tabela separada; exige implementar validação dinâmica e migração explícita de valores. |
| Usuários | Identidade global com vínculo interno e vínculo portal separados; um acesso ativo por cliente até fase 2. |
| Autorização técnica | Cadastro mínimo por serviço/classificação, a refinar com SEND (PV-03). |
| Documentos multiativos | Modelo inicial 1 ocorrência → N documentos. Laudo agrupado de múltiplas ocorrências não está modelado; confirmar antes de congelar esquema. |
| Vencimentos | Histórico relacional derivado de revisão/registro técnico e consulta atual por data real; sem dashboard ou notificações. Política de empate e ausência de prazo depende de PV-08. |
| Numeração | Registro persistente de reservas e contador por período; formatos e sequência inicial ainda não informados (PV-09). |
| Imutabilidade | Policies + serviços de domínio transacionais + constraints e testes. Controles de banco adicionais serão avaliados; não afirmar que log é inviolável por administrador de infraestrutura. |
| Assinatura/QR | PDF final aprovado e preservado; workflow de assinatura e documento já assinado depende de PV-04/05. |
| Portal e validação pública | Sem PDF público; histórico sem download por padrão; confirmar metadados e continuidade após desativação (PV-06/07). |
| Conciliação | Não automatizar autorização ou saldo comercial complexo; critérios de campo e retomada de OS pendentes (PV-01/02/10). |
| Migração | Nenhuma importação em massa de cadastros/certificados antigos incluída por presunção; validar formato, retenção e volume (PV-11). |
| Infraestrutura | MySQL compartilhado; versão, pacote RBAC, estratégia de tenancy, filas, PDF e storage serão definidos na arquitetura. Testar suporte de constraints/colunas geradas na versão efetivamente escolhida. |

**Bloqueios para produção:** homologação dos modelos e procedimentos pelo laboratório, definição de assinatura e QR de importados, validação das permissões técnicas, política de retenção/backup e validação operacional com o cliente. A modelagem é lógica. Na DEV-002 foi validada a conectividade com MySQL 8.4 em bancos vazios; nenhuma migration ou teste das constraints de domínio foi executado. Não implica conformidade normativa já comprovada.

## 21. Próxima etapa

Após aprovação desta modelagem, elaborar a **Arquitetura Laravel**: módulos, namespaces, escolha de pacotes, tenant context, models/Policies, serviços de domínio, actions, jobs, geração e armazenamento de PDF, estratégia de testes e organização do repositório. Só então transformar o dicionário em migrations e implementação incremental.

### Registro incremental DEV-007

`stored_files` implementada com `identifier` UUID único para acesso autenticado, `purpose` para distinguir logotipo empresarial e evidência técnica, metadados, índices e FKs compostas. `customer_id` possui CHECK exigindo NULL até a DEV-009, quando deverá ser substituído pela FK composta de cliente e pela autorização de escopo específico. `tenant_settings.logo_file_id` e `technical_authorizations.evidence_file_id` possuem as FKs compostas previstas. Evidência associada no momento da concessão e preservada. A projeção de auditoria continua append-only pela aplicação.

### Registro incremental DEV-008

`stored_files` acrescenta a finalidade local `demo_pdf`, os campos opcionais `document_request_id` (UUID de solicitação) e `document_request_hash` (SHA-256 da entrada congelada). UQ(tenant_id,document_request_id), CHECK de finalidade exige ambos os campos e MIME application/pdf para a prova e exige ambos nulos nas finalidades anteriores. O identificador privado de cada arquivo continua independente do ID de solicitação e do token público demonstrativo. FKs compostas e restrição de cliente da DEV-007 preservadas. Não foram criadas entidades de emissão ou revisão documental.

### Registro incremental DEV-009

A seção 5.1 passa a usar `customers.primary_location_id` em substituição ao JSON `customers.address`. O endereço principal possui uma única fonte de verdade em `customer_locations.address` e FK composta `(tenant_id,id,primary_location_id) → customer_locations(tenant_id,customer_id,id)`. O ponteiro é nulo enquanto o endereço principal não for informado. Na primeira gravação, a localização recebe nome, tipo site e código interno opaco gerado pelo servidor. Edições mantêm o mesmo ID; limpar seus campos mantém a referência e torna o JSON nulo. A localização principal é editada pelo cadastro do cliente; o fluxo de endereços adicionais não permite desativá-la. A desativação do cliente preserva o estado próprio dos contatos e localizações. Operações futuras devem considerar a situação conjunta do cliente e de suas unidades.

As tabelas `customers`, `customer_contacts` e `customer_locations` possuem índices e chaves candidatas da modelagem, FKs RESTRICT, CHECKs dos enums e vínculos compostos para filhos. Código interno único por tenant e código de localização único por cliente/tenant. CPF/CNPJ normalizado e validado quando fornecido, com índice não único. E-mail e telefone gerais permanecem no cliente; contatos adicionais têm nome, função, meios de contato, observações e situação. O campo modelado `is_primary` permanece disponível com default falso, sem fluxo de seleção de contato principal nesta fatia.

A constraint temporária `files_customer_deferred_check` foi substituída pela FK `stored_files(tenant_id,customer_id) → customers(tenant_id,id)`. A Policy vigente continua exigindo `customer_id IS NULL` para as finalidades empresariais já implementadas. A DEV-009 introduz o relacionamento de banco; o uso operacional de arquivos de clientes depende de finalidade e autorização específicas das respectivas etapas. A auditoria recebeu `activity_logs.customer_id` com FK composta e CHECK exigindo tenant quando cliente está presente. Eventos de cliente/contato/localização registram os campos alterados e estados relevantes sem copiar CPF, CNPJ, endereços ou observações pessoais para a trilha.

**Ajuste de homologação DEV-009:** o código de localização permanece obrigatório e único por tenant/cliente, mas é gerado exclusivamente no servidor no formato LOC-001, LOC-002 etc., inclusive para novos endereços principais. A coluna `customers.next_location_number` mantém o próximo número; a reserva e a gravação ocorrem na mesma transação com lock do tenant e constraint existente. Os códigos anteriores são preservados, inclusive de localizações inativas, e eventuais códigos já ocupados são saltados. O usuário identifica a localização pelo nome; o código fica fora dos formulários e da listagem.

**Ajuste de homologação — código do cliente:** `customers.internal_code` também é automático, CLI-001, CLI-002 etc. O contador persistente `tenants.next_customer_number` é reservado na mesma transação com lock do tenant e constraint UQ(tenant_id,internal_code). Códigos legados permanecem associados aos registros; números já ocupados são saltados. A interface cadastral identifica o cliente por nome/razão social e documento, mantendo o código exclusivamente para uso interno.

**Ajuste de homologação — telefones:** `customers.phones` e `customer_contacts.phones` são listas JSON ordenadas de objetos com `country` (ISO 3166-1 alpha-2) e `number` (DDI e número nacional em dígitos, formato E.164 sem o sinal +). Cada telefone informado é validado segundo o plano de numeração do país, incluindo código de área quando aplicável. Números repetidos no mesmo cadastro são rejeitados. O campo legado `phone` é preservado para rastreabilidade; números válidos são migrados, e valores não reconhecidos continuam visíveis para correção. Após informar a lista, ela passa a ser a fonte dos telefones atuais. O cadastro pode permanecer sem telefone.

**Registro DEV-011 — identificação do equipamento:** `tenants.next_asset_number` é um contador BIGINT UNSIGNED inicializado em 1. A Action reserva o próximo identificador no formato EQP-000001 com lock do tenant, transação e UQ(tenant_id,internal_code), preservando o código nas edições. A tabela `assets` segue a seção 5.5, inclui UQ(tenant_id,customer_id,id) para futuras referências e FKs compostas de cliente, localização, tipo e versão. Um CHECK restringe as três situações operacionais. TAG e série permanecem índices não únicos. O cadastro associa a versão exata do schema e preserva a versão em edições do mesmo tipo.

**Ajuste de homologação DEV-011:** as especificações inicialmente vazias utilizam a versão do tipo vigente sob lock no cadastro; a identificação pode ser editada sem alterar valores ou a versão técnica já vinculada. A edição técnica é independente, com validação dos valores informados e auditoria. A futura custódia vincula-se à OS e ao equipamento, inclusive antes de uma execução; ver seção 9.3. A estrutura física já criada para os equipamentos permanece válida.

### Registro incremental DEV-021

A migration 000029 acrescenta à revisão documental token público opaco (UUID único), URL de verificação congelada, arquivo final privado, SHA-256, data e vínculo do publicador. O estado `published` exige esses campos e a aprovação associada; a identidade documental recebe o ponteiro para a revisão publicada e a constraint limita a uma revisão publicada por certificado nesta fatia. O modelo de demonstração numerado recebe versão 2, com checksum próprio, preservando a versão anterior. A numeração é atribuída uma única vez à identidade documental com chave de reserva persistente.

`certificate_publication_requests` vincula revisão, cliente, candidato, aprovação, solicitante e chave de solicitação, com estados `queued`, `failed` e `completed`. A finalização registra o vínculo `final_pdf`, evento `published`, data e hash do mesmo candidato aprovado. `service_due_records` preserva o prazo definido por equipamento, serviço e ocorrência, inclusive quando a data não foi definida, com origem, periodicidade, revisão e responsável pela confirmação. As FKs compostas preservam o isolamento e a gravação do prazo ocorre na transação da publicação. A projeção pública, substituição de revisões e cancelamento serão completados nas etapas correspondentes.

### Registro incremental DEV-022

A consulta pública de demonstração utiliza o token global único já criado na migration 000029, o estado publicado e o ponteiro vigente da identidade. A projeção por consulta dedicada seleciona exclusivamente nome do emissor congelado no snapshot, número atribuído, revisão e data de emissão, vinculados ao tenant ativo de demonstração. A etapa reutiliza as constraints da DEV-021, sem nova migration. O prazo de intervenção e os campos privados não integram a projeção pública até o aceite de PV-06/G05.

### Registro incremental DEV-023

A migration 000030 implementa `customer_portal_users`, conforme seção 4.7, com coluna gerada `active_customer_id`, UQ de conta ativa por tenant/cliente, UQ por tenant/cliente/usuário, FK composta de cliente e estado ativo/inativo. A coluna `access_version` é incrementada na desativação e reativação; a sessão seleciona ID do vínculo, tenant e versão. `customer_portal_invites` associa tenant, cliente, vínculo emissor, nome/e-mail do destinatário, identidade global opcional, hash SHA-256 único de token, expiração, aceite, revogação e FK composta do vínculo ativado. A emissão invalida convites pendentes, e o aceite transacional atribui o vínculo exato preservando contas globais preexistentes. `activity_logs.actor_portal_link_id` recebe FK composta tenant/cliente/vínculo e CHECK de consistência do ator de portal.


### Evolução DEV-046–050 (19/12/2026)

- customer_location_types: tenant, código estável, nome único normalizado, classificação técnica compatível com site/vessel/facility/other e situação. O catálogo contém os sete tipos funcionais previstos e a classificação genérica Instalação para compatibilidade com registros facility legados. customer_locations referencia o catálogo pelo tenant, ID e classificação e mantém LOC e endereço principal. Campos opcionais external_code, vessel_type, imo_number, responsible_name, phone e email.
- sector_catalog: tenant, tipo, nome único com collation insensível a maiúsculas e acentos, situação. customer_location_sectors: vínculo único instalação/setor, FKs compostas de tenant, cliente, instalação e tipo. assets.customer_location_sector_id é opcional, com CHECK exigindo instalação e FK composta garantindo compatibilidade.
- asset_location_movements: ativo e cliente no mesmo tenant, autor por vínculo, snapshots anteriores e novos, motivo opcional e data real do registro. Histórico append-only.
- work_order_revisions.default_location_kind/default_location_name e work_order_revision_items.location_kind/location_name representam origem e local livre. null mantém compatibilidade histórica, inherit usa o padrão, own_laboratory ignora instalação herdada, customer_location exige referência compatível, other exige descrição. Os snapshots liberados existentes permanecem intactos.
- asset_snapshot de execução recebe installation, sector, location_detail e customer_address. location_snapshot registra a origem e localização efetiva do atendimento. Certificados novos copiam dados congelados da execução. Modelos de demonstração v3/v4 preservam v1/v2, com checksums próprios.

### Implementação DEV-032 — Modelos de manômetro

A migration incremental adiciona `pressure_gauge_non_accredited` versões 5/6 e `pressure_gauge_accredited` versões 1/2 a `certificate_template_versions`. Os modelos históricos continuam versionados. A constraint de fluxo aceita ambas as classificações técnicas, mantendo a FK composta versão/classificação e os demais estados de emissão existentes. O schema adicional inclui dados informados de faixa calibrada, variação ambiental, indicação em SI, unidade da incerteza, instrumento padrão e características metrológicas. O hash de conteúdo incorpora a versão, checksum do renderer e snapshot técnico, sem alteração da representação histórica.

### Implementação DEV-033 — PDF externo

`certificate_revisions.generation_mode` aceita `imported`, com `template_version_id` nulo e campos `source_pdf_file_id`, `source_pdf_sha256`, `source_identity_hash` e `import_status` (`ready`, `requires_treatment`). A FK composta liga a referência ao original da mesma revisão. `certificate_revision_files.purpose` admite `source_pdf`; `stored_files.purpose` admite `certificate_source`, PDF privado com cliente obrigatório. A revisão com original incompatível permanece em `draft`. A versão externa apta segue os estados de conferência/publicação e preserva o SHA-256 do original no candidato e arquivo final. `certificates.document_kind` admite `report`, com sequência correspondente e sem prazo quando não há equipamento.

### Implementação DEV-034 — Revisões de certificados

`certificate_revisions.base_revision_id`, `change_reason` e `superseded_by_revision_id` registram a origem e a sucessora. FKs compostas exigem a mesma identidade de documento e cliente. `working_certificate_id` derivado da situação assegura uma revisão editável/em aprovação por certificado. `superseded` conserva PDF final, hash, token, aprovação e data de emissão. O evento `superseded` é append-only e registra motivo, responsável e data. A substituição e a atualização de `current_published_revision_id` são transacionais.

### Implementação DEV-035 — Cancelamento

`certificate_revisions.status=cancelled` preserva os campos finais obrigatórios, e `certificate_review_events.event_type=cancelled` registra motivo, autor, data, hash e candidato. O ponteiro de certificado vigente torna-se nulo no cancelamento autorizado da revisão vigente. Uma substituída conserva seu estado. A numeração e o token permanecem reservados à identidade e revisão históricas.

DEV-037: `portal_download_batches` é registro temporário escopado por FK composta do vínculo, versão de acesso, UUID, manifesto de revisão/arquivo/hash, disco privado, integridade, criação e expiração. A preparação e a entrega verificam o ponteiro publicado e autorização. O scheduler remove somente lotes expirados; eventos de auditoria persistem independentemente do registro temporário.

DEV-040: `employee_invites` vincula o convite interno ao tenant e emissor via FKs compostas, guarda apenas hash do token, validade, revogação e confirmação com membro criado. O resgate verifica identidade e permissão atual do emissor, e cria vínculo ativo sem papéis. Papéis e autorizações técnicas são atribuídos separadamente. Credenciais globais são preservadas em vínculos adicionais e o histórico permanece após desativação.
