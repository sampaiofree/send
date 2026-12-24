# Esquema físico local

[Documentação](../README.md) · [Modelo lógico](Modelagem_Banco_Dados_MVP.md) · [Migrations](../../database/migrations)

**Revisão de 23/12/2026.** Os 86 arquivos de migration até `2026_12_23_000111` definem 84 tabelas e uma visão. Com a tabela `migrations` do Laravel, o esquema esperado tem **85 tabelas e uma visão**. A visão [`asset_custody_history`](../../database/migrations/2026_12_19_000054_receive_equipment_on_customer_requests.php) reúne o histórico de custódia por solicitação e OS. Os identificadores saltam de 000069 para 000100.

A contagem resulta da leitura dos arquivos. Os registros de execução abaixo correspondem a verificações anteriores. Confirmar separadamente a situação de cada ambiente.

## Preços por classificação · 23/12/2026

As [mudanças de catálogo, solicitação e proposta](../modulos/comercial/SEND-PRD-Precos-por-Classificacao-v1.0.md) incluem os campos e restrições a seguir. A [verificação do lote local 54](../evidencias/Precos-por-classificacao/README.md) registrou a aplicação de 000100 a 000102. Naquela conferência, 19 dos 28 preços anteriores foram classificados e nove ficaram para revisão.

| Migration | Estrutura |
|---|---|
| [000069](../../database/migrations/2026_12_22_000069_allow_pending_details_on_imported_proposal_items.php) | Acrescenta `proposal_items.needs_completion`. A restrição `pi_import_check` admite serviço, modalidade ou preço pendente em linhas de origem identificada, sem snapshot de emissão. Se o preço é nulo, o total também é nulo e o desconto é zero. |
| [000100](../../database/migrations/2026_12_23_000100_create_service_classification_prices.php) | Cria `service_classification_prices` com FK composta para `services(tenant_id,id)`, unicidade por empresa, serviço e classificação e preço não negativo em `DECIMAL(14,2)`. Acrescenta `services.legacy_price_pending`. |
| [000101](../../database/migrations/2026_12_23_000101_add_classification_hint_to_customer_request_items.php) | Acrescenta `customer_request_items.classification_hint VARCHAR(32) NULL`. O banco só aceita classificação definida em linhas com serviço. As linhas anteriores conservam valores e ficam sem previsão inferida. |
| [000102](../../database/migrations/2026_12_23_000102_add_proposal_item_pricing.php) | Acrescenta `proposal_items.suggested_price DECIMAL(14,2) NULL` não negativo e `price_source ENUM('manual','automatic')` com padrão `manual` para preservar negociações anteriores. |

A simulação da 000100 funciona antes da aplicação. Em uma sessão Laravel conectada à base de teste, a expressão abaixo apenas lê as linhas com preço anterior ainda sem processamento e retorna as contagens `mapped` e `pending` por empresa.

```php
(require database_path('migrations/2026_12_23_000100_create_service_classification_prices.php'))->backfill(true);
```

A migration copia cada valor apenas para o padrão registrado. Sem padrão válido, mantém o preço histórico para revisão. Após a aplicação, consulte as pendências no catálogo ou com a consulta abaixo. Uma nova simulação deve retornar um conjunto vazio enquanto não surgirem outros valores legados sem processamento.

```sql
SELECT tenant_id, COUNT(*) AS pending
FROM services
WHERE legacy_price_pending = 1
GROUP BY tenant_id;
```

## Permissões e modelos de certificado · 23/12/2026

No lote 55 de `send_dev`, em 23/12/2026, foram registrados dois acréscimos de dados sem alteração estrutural.

| Migration | Efeito |
|---|---|
| [000103](../../database/migrations/2026_12_23_000103_add_customer_request_cancellation_permission.php) | Cadastra `customer_requests.cancel` sem atribuição automática a perfis. |
| [000104](../../database/migrations/2026_12_23_000104_add_pressure_gauge_reference_v2_templates.php) | Acrescenta as versões 7 e 8 do modelo não acreditado e 3 e 4 do acreditado, com `pdf.pressure-gauge-reference-v2`. Preserva as versões anteriores. |

## Periodicidade e confirmação de prazos · 23/12/2026

Lote 56 aplicado em `send_dev`. As dez confirmações documentais anteriores permaneceram vinculadas às revisões. Nenhum serviço recebeu um prazo por padrão e nenhuma execução antiga recebeu confirmação automática.

| Migration | Efeito |
|---|---|
| [000105](../../database/migrations/2026_12_23_000105_add_service_recurrence.php) | Período, unidade e origem opcionais em `services` com restrição de preenchimento conjunto. |
| [000106](../../database/migrations/2026_12_23_000106_confirm_service_due_dates_from_execution.php) | `service_due_records` passa a aceitar revisão documental ou versão técnica, com origem exclusiva, unicidade e FK composta para o mesmo item, cliente e empresa. |

## Nome na proposta · 23/12/2026

O lote 60 de `send_dev` aplicou a [000111](../../database/migrations/2026_12_23_000111_add_reviewer_name_to_proposal_revisions.php). A coluna `proposal_revisions.reviewer_name` é `VARCHAR(255) NULL`. Somente rascunhos existentes receberam o nome do criador, pelo vínculo da mesma empresa.

## Condições da proposta · 23/12/2026

O lote 59 de `send_dev` aplicou a [000110](../../database/migrations/2026_12_23_000110_add_general_conditions_to_proposal_revisions.php). A coluna `proposal_revisions.general_conditions` é `TEXT NULL`. Rascunhos anteriores receberam uma cópia de `tenant_settings.document_defaults.conditions` da respectiva empresa. Revisões emitidas mantêm o snapshot original. Quando falta a chave `terms.general_conditions`, ler `issuer.conditions` daquele snapshot. O padrão técnico usa o JSON existente e o campo `technical_scope` da revisão.

## Cadastro da emitente · 23/12/2026

Em `send_dev`, o lote 57 aplicou as migrations 000107 e 000108. O lote 58 aplicou a 000109. Os dados anteriores foram preservados.

| Migration | Efeito |
|---|---|
| [000107](../../database/migrations/2026_12_23_000107_add_state_registration_to_tenants.php) | Acrescenta `tenants.state_registration` como `VARCHAR(20) NULL`. |
| [000108](../../database/migrations/2026_12_23_000108_add_pressure_gauge_reference_v3_templates.php) | Cadastra `pdf.pressure-gauge-reference-v3` para as versões 9 e 10 do modelo não acreditado e 5 e 6 do acreditado. |
| [000109](../../database/migrations/2026_12_23_000109_add_website_to_tenants.php) | Acrescenta `tenants.website` como `VARCHAR(255) NULL`. |

## Atendimento centralizado · 22/12/2026

O registro de 22/12 indica a aplicação até 000068 em `send_dev` e `send_test`. Naquele momento, `php artisan migrate:status` indicou 73 migrations em `send_dev`. A contagem anterior de 85 objetos incluía a visão de custódia e antecede a criação de `service_classification_prices`.

[Especificação DEV-ATD](../SEND-PRD-Atendimento-Centralizado-v1.0.md) · [Evidências e limites](../evidencias/DEV-ATD/README.md)

## Inventário previsto por domínio em 23/12/2026

| Domínio | Tabelas e visão |
|---|---|
| Identidade e equipe | `tenants`, `tenant_settings`, `users`, `tenant_user`, `administrator_invites`, `employee_invites`, `permissions`, `role_permission`, `roles`, `tenant_user_role`, `technical_authorizations` |
| Cadastros e instalações | `customers`, `customer_contacts`, `customer_locations`, `customer_location_types`, `customer_location_sectors`, `sector_catalog`, `asset_location_movements`, `assets`, `asset_types`, `asset_type_versions`, `asset_type_service`, `services`, `service_categories`, `service_document_defaults`, `service_classification_prices` |
| Atendimento e custódia | `service_cases`, `service_case_counters`, `customer_requests`, `customer_request_items`, `customer_request_files`, `customer_request_conversions`, `asset_custody_events`, `asset_custody_history` |
| Propostas | `proposals`, `proposal_items`, `proposal_revisions`, `proposal_decisions`, `proposal_communications`, `proposal_share_links` |
| Integrações e comunicação | `tenant_integrations`, `message_templates`, `communication_batches`, `communication_deliveries`, `communication_attempts` |
| Ordens de serviço | `work_orders`, `work_order_documents`, `work_order_revisions`, `work_order_revision_items`, `work_order_item_dispositions`, `work_order_revision_execution_links`, `work_order_revision_discrepancies`, `work_order_commercial_acceptances`, `work_order_commercial_applications`, `operational_authorizations` |
| Execução e conciliação | `service_executions`, `service_execution_items`, `technical_records`, `execution_attachments`, `execution_discrepancies`, `discrepancy_affected_items`, `discrepancy_events`, `service_due_records` |
| Certificados e numeração | `certificates`, `certificate_revisions`, `certificate_revision_files`, `certificate_publication_requests`, `certificate_review_events`, `certificate_template_versions`, `document_dispositions`, `document_numbers`, `document_sequences`, `document_sequence_counters` |
| Portal | `customer_portal_invites`, `customer_portal_users`, `portal_download_batches` |
| Auditoria e arquivos | `activity_logs`, `stored_files` |
| Infraestrutura da aplicação | `migrations`, `cache`, `cache_locks`, `failed_jobs`, `job_batches`, `jobs`, `password_reset_tokens`, `sessions` |

## Alterações que afetam a leitura do modelo lógico

| Migration | Efeito local |
|---|---|
| 000053–054 | A proposta preserva a localização dos equipamentos. A custódia pode começar na solicitação salva e continuar na OS. |
| 000055–056 | Integrações, preferências de edição de mensagens, modelos, links, lotes, entregas e tentativas são persistidos por empresa. |
| 000057 | `customer_request_items.suggested_price` e `negotiated_price` atendem à precificação comercial. A camada de aplicação controla a visibilidade. |
| 000058 | `customer_requests.registration_key` apoia a proteção contra cadastro repetido. |
| 000059 | `tenants.owner_membership_id` referencia o vínculo da própria empresa. Pode estar vazio antes do aceite ou em legado pendente. |
| 000060 | `communication_batches.acting_role_id` preserva o perfil original para a revalidação do envio. |
| 000061–062 | Criam a ficha e o contador de atendimentos e o registro de documentos de OS. |
| [000063](../../database/migrations/2026_12_21_000063_add_execution_mode_defaults.php) | Acrescenta `default_mode` em `customer_requests`, `proposal_revisions` e `work_order_revisions`, `planned_mode` em `customer_request_items` e `mode_override` em `proposal_items` e `work_order_revision_items`. Os seis campos aceitam `laboratory`, `field` ou `NULL`. |
| [000064](../../database/migrations/2026_12_22_000064_add_internal_follow_up_to_service_cases.php) | Adiciona `service_cases.internal_assignee_id` com FK composta por empresa e `internal_delivery_date`, ambos opcionais e exclusivos do acompanhamento interno. |
| [000065](../../database/migrations/2026_12_22_000065_add_service_case_status.php) | Status independente, dados de encerramento da ficha, índice, FK por empresa, permissões de conclusão e cancelamento. |
| [000066](../../database/migrations/2026_12_22_000066_enable_work_order_cancellation.php) | Cancelamento de OS com data, autoria, motivo e permissão própria. Conserva dados de liberação anteriores. |
| [000067](../../database/migrations/2026_12_22_000067_add_requested_item_location.php) | `customer_request_items.customer_location_id` opcional com FK por empresa, cliente e unidade. Preserva o texto livre anterior. |
| [000068](../../database/migrations/2026_12_22_000068_use_document_status_for_service_cases.php) | Inclui `completed` em `customer_requests.status`. Renomeia `service_cases.status` para `legacy_status`, opcional e sem valor inicial. Mantém encerramentos históricos. As duas chaves de encerramento da ficha de 000065 foram aposentadas no código. |

`tenant_settings` inclui `logo_file_id` e `allow_message_customization`. A coluna legada `requires_approved_proposal` foi preservada sem efeito operacional. Toda nova OS exige proposta aprovada (RN-OS-002). A autorização técnica usa `technical_authorizations.evidence_file_id`. A revisão vigente é apontada por `certificates.current_published_revision_id`. A existência de `password_reset_tokens` por si só não oferece um fluxo de recuperação de senha.

## Como conferir novamente

Consulte `php artisan migrate:status` na conexão correspondente. Para distinguir tabelas e visões, use `information_schema.tables`. Compare as [migrations](../../database/migrations) com a base local autorizada em modo de leitura. Registre as diferenças de nomes, chaves e restrições ao alterar o domínio. O inventário acima não substitui a conferência das FKs compostas.

```sql
SELECT table_type, COUNT(*) AS total
FROM information_schema.tables
WHERE table_schema = DATABASE()
GROUP BY table_type;

SELECT table_name, column_name, column_type, is_nullable
FROM information_schema.columns
WHERE table_schema = DATABASE()
ORDER BY table_name, ordinal_position;
```
