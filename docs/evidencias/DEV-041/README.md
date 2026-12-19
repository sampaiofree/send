# DEV-041 — Regressão de segurança e integridade

Ambiente local PHP 8.5.1, MySQL 8.4 (banco de testes dedicado), Redis e Chromium. `PDF_TEST_REDIS=true` exercita workers reais, e os testes concorrentes de numeração e OS usam conexões MySQL independentes. Sem dados reais de clientes nas fixtures. A execução inicial completa passou em 19/12/2026 com 255 testes e 3405 asserções. Foram reforçados cenários de ZIP misto com documento realmente publicado de outro cliente, registro tardio seguido de revisão, desativação de signatário e revogação de permissão durante uma lista aberta. A regressão final integra as melhorias DEV-042.

## Cenários CT

| CT | Testes executados / evidência |
|---|---|
| 01 | TenantScopeTest, CompositeMembershipForeignKeyTest, `test_foreign_work_order_routes_and_relations_are_inaccessible`, PrivateFilesTest |
| 02 | `test_portal_invitation_login_and_download_are_bound_to_the_selected_customer` (ZIP misto com PDF de outro cliente, acesso direto, vínculo e revogação) |
| 03 | `test_generic_quantities_exact_prices_and_revision_draft_identity` |
| 04 | `test_permissions_and_tenant_isolation` e `test_direct_release_freezes_generic_and_specific_items_and_authorization_once` |
| 05 | `test_preview_issue_and_new_revision_preserve_exact_pdf_price_number_and_snapshot` e CommercialIntegrationTest |
| 06 | `test_twenty_generic_equipment_keep_an_open_balance_after_five_identifications` |
| 07 | `test_specific_asset_absence_substitution_and_additional_preserve_plan` |
| 08 | `test_visits_preserve_plan_and_record_actual_times_and_retries`, `test_receive_before_release_preserves_order_and_tracks_individual_events` |
| 09 | ServiceExecutionTest, ExecutionItemTest (data real, registro e versões) |
| 10 | `test_revised_order_preserves_occurrences_and_maps_coverage_across_versions`, `test_reconciliation_preserves_independent_revision_requirements_authorizations_and_history` |
| 11 | `test_reconciliation_blocks_only_affected_publications_and_revalidates_queued_requests` |
| 12 | `test_administrator_and_signatory_permission_alone_cannot_approve`, `test_review_requires_complete_specifications_and_vigente_authorization_and_preserves_the_candidate` |
| 13 | `test_return_and_reopen_invalidate_prior_approval_without_losing_files`, `test_corrupt_candidate_blocks_conference_and_return_allows_new_draft`, publicação com hash exato |
| 14 | `test_reference_accredited_template_requires_matching_technical_authorization_and_preserves_manual_values`, `test_imported_pdf_identity_qr_and_exact_bytes_through_review_and_publication`, modelos nativos prévios DEV-032 |
| 15 | `test_failed_publication_can_retry_and_does_not_duplicate_identity`, `test_failed_numbered_candidate_render_preserves_reserved_identity_for_retry`, PrivateFilesTest e jobs Redis |
| 16 | `test_publication_preserves_exact_approved_bytes_number_and_due_record`, `test_multi_page_pdf_embeds_logo_and_protects_original_bytes_after_brand_change` |
| 17 | `test_revising_a_published_certificate_preserves_current_version_until_atomic_replacement` |
| 18 | `test_cancelled_current_revision_preserves_history_and_requires_new_publication` |
| 19 | `test_public_verification_exposes_only_the_published_demo_revision` |
| 20 | `test_next_intervention_preserves_versions_and_orders_by_real_service_date` (vencido/a vencer por serviço), QR publicado independente do prazo |
| 21 | `test_revising_a_published_certificate_preserves_current_version_until_atomic_replacement` (ocorrência anterior publicada depois da recente e revisão da recente) |
| 22 | DocumentNumberConcurrencyTest, WorkOrderConcurrencyTest, DocumentNumberingTest (reserva abandonada/ocupada) |
| 23 | `test_cancelled_current_revision_preserves_history_and_requires_new_publication` (ZIP preparado antes do cancelamento) |
| 24 | `test_disabled_signer_loses_access_after_approval_and_history_remains`, TechnicalAuthorizationTest, RbacTest |
| 25 | `test_closure_requires_final_destinations_and_rechecks_permissions_and_balance` |
| 26 | `test_basic_registration_is_independent_of_the_schema_required_fields`, `test_six_fields_no_tag_or_serial_and_immutable_schema`, `test_review_requires_complete_specifications_and_vigente_authorization_and_preserves_the_candidate` |

## Critérios CA

CA-01: CT-01/22; CA-02: CT-02; CA-03: CT-03–05 e integração comercial; CA-04: CT-06/07/10; CA-05: CT-08/09; CA-06: CT-11/12; CA-07: CT-14; CA-08: CT-17–19; CA-09: CT-02/23; CA-10: CT-16/17; CA-11: CT-20/21; CA-12: CT-22; CA-13: CT-26. Os testes exercitam as regras locais sobre fixtures. Escopos oficiais, assinatura e regras normativas pendentes continuam destinados à homologação, conforme G03–G07.

As restrições de FKs compostas, jobs consecutivos sem vazamento de contexto, checks de integridade, hashes e transições, numeração concorrente e arquivos privados integram a suíte. Os relatórios anteriores incluem evidências visuais, PDFs fictícios e testes de cada etapa.

## Regressão final

`PDF_CHROME_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' PDF_TEST_REDIS=true php -d memory_limit=512M vendor/bin/phpunit --log-junit /tmp/send-dev043-junit-final.xml` executado com **259 testes e 3470 asserções, sem falhas/erros**, em 2 min 35,775 s, pico de memória 157 MB. O resultado integra os testes de regressão da DEV-040 e as otimizações da DEV-042. Pint (`--test --dirty`), `git diff --check` e build aprovados. A validação automatizada não constitui aceite oficial das decisões PV.
