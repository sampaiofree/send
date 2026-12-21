# Modelagem inicial e evolução das migrations

> Registro das etapas anteriores. As datas, resultados e limites referem-se à época de cada entrega. Consulte o [estado atual](../planejamento/estado-atual.md) antes de planejar trabalho.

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
