# Esquema físico local

## Atendimento centralizado · 22/12/2026

As bases `send_dev` e `send_test` receberam as migrations até 000066. Ver [modelo lógico](Modelagem_Banco_Dados_MVP.md).

[Especificação DEV-ATD](../SEND-PRD-Atendimento-Centralizado-v1.0.md) · [Evidências e limites](../evidencias/DEV-ATD/README.md)

[Documentação](../README.md) · [Modelo lógico](Modelagem_Banco_Dados_MVP.md) · [Migrations](../../database/migrations)

Em 22/12/2026, `php artisan migrate:status` indicou 71 migrations aplicadas em `send_dev`, até `2026_12_22_000066`. A consulta anterior de metadados em `information_schema.columns` identificou **85 tabelas**. Os grupos abaixo refletem a finalidade das tabelas, sem reproduzir cadastros ou credenciais.

| Domínio | Tabelas observadas |
|---|---|
| Identidade e equipe | `tenants`, `tenant_settings`, `users`, `tenant_user`, `administrator_invites`, `employee_invites`, `permissions`, `role_permission`, `roles`, `tenant_user_role`, `technical_authorizations` |
| Cadastros e instalações | `customers`, `customer_contacts`, `customer_locations`, `customer_location_types`, `customer_location_sectors`, `sector_catalog`, `asset_location_movements`, `assets`, `asset_types`, `asset_type_versions`, `asset_type_service`, `services`, `service_categories`, `service_document_defaults` |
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

`tenant_settings` inclui `logo_file_id`, `requires_approved_proposal` e `allow_message_customization`. A autorização técnica usa `technical_authorizations.evidence_file_id`. A revisão vigente é apontada por `certificates.current_published_revision_id`. A existência de `password_reset_tokens` por si só não oferece um fluxo de recuperação de senha.

## Como conferir novamente

Compare as [migrations](../../database/migrations) com a base local autorizada em modo de leitura. Registre as diferenças de nomes, chaves e restrições ao alterar o domínio. O inventário acima não substitui a conferência das FKs compostas.

```sql
SELECT table_name, column_name, column_type, is_nullable
FROM information_schema.columns
WHERE table_schema = DATABASE()
ORDER BY table_name, ordinal_position;
```
