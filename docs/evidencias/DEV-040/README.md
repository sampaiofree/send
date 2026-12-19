# DEV-040 — Revisão funcional e visual transversal

Revisão das rotas locais e telas previstas no Mapa de Telas, RF-01–16 e UX-01–17. A implementação conserva as páginas de operação já homologadas e as permissões no servidor. Os fluxos de demonstração usam empresas fictícias e os mecanismos conservadores dos gates.

## Inventário

| Destino | Estado local e evidência |
|---|---|
| APP-01 | Visão geral e atalhos autorizados (DEV-039) |
| CLI-01–03 | Clientes, contatos, instalações e convite de portal contextual (DEV-009/023) |
| ATV-01–03 | Cadastro básico, especificações versionadas, prazos por serviço e filtros (DEV-010/018/038) |
| CFG-01/02 | Tipos, serviços, agrupamento de categorias e instalações (DEV-010/012/046–050) |
| PRO-01–03 | Propostas, revisão, PDF, decisão e vínculo à OS (DEV-029–031). Revisões em elaboração no editor contextual |
| OS-01–03, REC-01 | OS, planejamento e revisão, liberação, custódia e devolução (DEV-014/017/027/028) |
| EXE-01/02, DIV-01 | Execução individual por equipamento/serviço, divergências e conciliação (DEV-016/026) |
| CER-01–03 | Fila, elaboração nativa ou importação, conferência, aprovação, revisão e cancelamento (DEV-019–022/032–035) |
| CFG-03/05 | Empresa e numeração (DEV-006/013) |
| CFG-04 | Equipe, papéis, atribuição/revogação e autorizações técnicas; convite manual individual local. Corrigida a lacuna de acesso aos casos de uso existentes nesta revisão |
| AUD-01 | Trilha administrativa filtrada e detalhe somente leitura (DEV-039) |
| ACC-01 | Perfil em `/app/profile`; mudança de senha com confirmação da atual, sem alteração indiscriminada do e-mail global |
| POR-01–07 | Login, cliente selecionado, documentos, histórico, ZIP, equipamentos, prazos e conta com mudança da senha autenticada. Recuperação de senha por e-mail pendente de G05/G07 |
| PUB-01 | QR opaco, revisão exata e metadados mínimos |
| ADM-01 | Painel administrativo SaaS separado; provisionamento inicial e recuperação continuam sujeitos às configurações de entrega e regras aplicáveis |

## Equipe e conta

A página `/settings/users` concentra usuários, papéis, autorizações técnicas e convites. `ManageEmployeeAccess` permite convite de uso único com validade de 30 min para demonstração, valida titularidade e emissor vigente no resgate, reaproveita identidade global mediante senha atual e cria vínculo sem papéis. Atribuições de papéis e concessões técnicas utilizam as Actions/Policies já existentes e revalidam a delegação. Revogação de convite/vínculo/role preserva histórico. Migração `000049` aplicada. A senha autenticada do portal pode ser alterada com a senha atual; a sessão anterior é invalidada e o novo acesso exige autenticação. Recuperação de credenciais depende de entrega segura e identidade homologadas.

[Equipe](01-equipe.png), [papéis](02-papeis.png), [autorizações](03-autorizacoes.png), [perfil](04-perfil.png), [mobile](05-equipe-mobile.png). Chrome/Herd confirmou HTTP 200 em propostas, OS, recebimento, certificados, equipamentos, equipe e auditoria. Confirmou abas, navegação e ausência de overflow horizontal em visão geral, OS, certificados, equipamentos e equipe a 390 px. Testes automatizados de descarte em formulários permanecem na suíte. A consulta de código não encontrou `alert()`, `confirm()`, `prompt()` ou `wire:confirm` próprios nas telas. Os componentes nativos e o modal compartilhado continuam como padrão.

## Rastreabilidade UX

| Critério | Evidência técnica |
|---|---|
| UX-01/02 | Listagens e formulários sob demanda, cadastro de cliente e instalações contextualizados, testes de recursos e evidências DEV-009/010 |
| UX-03/04 | Quantidades genéricas da proposta e OS direta com autorização, testes ProposalDraft/WorkOrder |
| UX-05/06 | Cadastro e execução individual, ausência/substituição/adicional, versão da OS e histórico, testes ExecutionItem/WorkOrder |
| UX-07/08/09 | Bloqueio por documento, valores manuais, PDF assinado/incompatível preservado, testes CertificateDraft e DEV-032/033 |
| UX-10/11/12/13 | Revisão somente leitura, falhas recuperáveis, ZIP vigente, QR histórico e portal, DEV-034–037 |
| UX-14 | Prazos independentes e confirmação atual, DEV-038 |
| UX-15 | Permissões de rota, ações, contexto e lista aberta, testes de segurança DEV-041 |
| UX-16 | Notificações, estados de interface, descarte e verificação desktop/mobile; testes Browser/discard-changes.cjs e evidências locais. Revisão humana de acessibilidade e experiência permanece DEV-043 |
| UX-17 | Medições de volume, auditoria e consulta paginada DEV-042 |

Homologação visual e funcional consolidada segue DEV-043. As alterações da etapa exigem regressão conjunta com DEV-041/042.

Regressão final integrada aprovada (259 testes, 3470 asserções). O teste de convite verifica isolamento, revogação do emissor, validade de uso único, atribuição de papel e desativação/reativação. A alteração autenticada de senha interna e do portal foi exercitada, com limpeza dos campos de credenciais, invalidação da sessão e autenticação com a nova senha. As telas de convites também oferecem revogação explícita.
