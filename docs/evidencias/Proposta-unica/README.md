# Proposta única e responsabilidades na OS

Decisão de 19/12/2026. Implementação local para homologação da SEND. Aplicam-se RF-05/06, RN-PRO-001/004/005/009, RN-OS-006/007, RN-TEN-002/003, RN-ACL-006, CA-01/03 e UX-16.

## Roteiro de homologação

Usar uma empresa de demonstração autorizada e dados fictícios. Conferir a OS com um segundo usuário que tenha somente a permissão de registrar execuções.

| Etapa | Resultado esperado |
| --- | --- |
| Criar proposta direta ou gerar pela solicitação. Informar escopo e instruções do item. | A seção opcional inicia recolhida. A prévia mostra **Proposta comercial**, o escopo e as instruções. |
| Preencher a responsabilidade da empresa com “Levar bancada 12” e a do cliente com “Abrir sala 42”. Recolher, salvar e reabrir. | O título muda para **Proposta técnico-comercial**. Os dois textos permanecem. Apagar um deles retira apenas essa parte. Apagar o último restaura o título comercial. |
| Emitir com as duas partes, registrar o aceite e liberar a OS. | O PDF e a OS separam os dois textos. O técnico lê as responsabilidades no resumo e no planejamento. O usuário técnico não vê o preço nem acessa a proposta. |
| Alterar só o preço em nova revisão e registrar o aceite. Depois alterar ou retirar uma responsabilidade e obter novo aceite. | O preço preserva a revisão da OS. A mudança de responsabilidade exige aplicação e liberação na mesma OS. A revisão anterior mantém os textos originais no histórico. |
| Abrir um rascunho antigo divergente, se disponível na demonstração. | A seção abre com aviso. O comercial confere ou remove o texto e salva para liberar prévia e emissão. O PDF anterior permanece intacto. |

O texto livre chega ao cliente e à equipe técnica. Quem redige deve conferir se incluiu preços ou condições comerciais por engano. O sistema preserva números técnicos, como a identificação de uma bancada.

## Verificações locais

- As propostas fictícias usam o MySQL `send_test` e armazenamento privado simulado. A suíte valida os PDFs renderizados pelo Chrome. Com `pdftotext` disponível, compara o texto das prévias e emissões em cinco cenários. A inspeção visual incluiu a prévia comercial e a emissão técnico-comercial com as duas partes.
- O teste de navegador usa a página renderizada pelo Laravel e arquivos locais no Chrome a 1440 e 390 px. Exercita teclado, expansão após sinalização simulada de erro, Escape e descarte com navegação lenta. O teste Livewire valida o limite real e a preservação do outro campo.
- O teste de integração verifica HTML, estado e respostas Livewire com perfil técnico, outra empresa, aceite pendente, aplicação, liberação, retirada, preço isolado e histórico. A simulação de documento comercial antigo conserva texto oculto e bloqueia a cópia até a revisão.
- A entrega reutiliza os templates e os vínculos existentes. Nenhuma migração ou atualização em lote foi necessária.

## Resultados no ambiente local

PHP 8.5.1 do Herd, MySQL 8.4 e Redis dedicado na porta 6380. Como o navegador esperado pelo Puppeteer estava ausente do cache, os testes usaram o Chrome instalado no Mac por meio de `PDF_CHROME_PATH` e `PUPPETEER_EXECUTABLE_PATH`, definidos apenas no processo.

| Verificação | Resultado |
| --- | --- |
| `composer validate` e `composer check-platform-reqs --lock` | Aprovados |
| `PDF_TEST_REDIS=true php -d memory_limit=512M vendor/bin/phpunit` | 300 testes e 4.697 asserções aprovados |
| Propostas, solicitações, ordens de serviço e permissões em execução isolada | 89 testes e 1.445 asserções aprovados |
| `vendor/bin/pint --test`, `npm run build` e `git diff --check` | Aprovados |

A repetição dos testes específicos coincidiu com outro processo do PHPUnit e foi interrompida após dois erros. A execução isolada concluiu sem erros. A homologação pela SEND permanece pendente.

## Arquivos desta alteração

- `app/Actions/Proposals/` — [CreateProposalRevision.php](../../../app/Actions/Proposals/CreateProposalRevision.php), [CreateWorkOrderFromProposal.php](../../../app/Actions/Proposals/CreateWorkOrderFromProposal.php), [IssueProposalRevision.php](../../../app/Actions/Proposals/IssueProposalRevision.php), [ResolveProposalDraft.php](../../../app/Actions/Proposals/ResolveProposalDraft.php), [SaveProposalDraft.php](../../../app/Actions/Proposals/SaveProposalDraft.php)
- `app/Actions/WorkOrders/` — [ApplyCommercialAcceptance.php](../../../app/Actions/WorkOrders/ApplyCommercialAcceptance.php), [ManageWorkOrderRevisions.php](../../../app/Actions/WorkOrders/ManageWorkOrderRevisions.php), [ReleaseWorkOrder.php](../../../app/Actions/WorkOrders/ReleaseWorkOrder.php)
- `app/Enums/` — [ProposalModelType.php](../../../app/Enums/ProposalModelType.php)
- `app/Filament/Resources/` — [ProposalResource.php](../../../app/Filament/Resources/ProposalResource.php)
- `app/Filament/Resources/ProposalResource/Pages/` — [EditProposal.php](../../../app/Filament/Resources/ProposalResource/Pages/EditProposal.php), [ViewProposal.php](../../../app/Filament/Resources/ProposalResource/Pages/ViewProposal.php)
- `app/Filament/Resources/WorkOrderResource/Pages/` — [ViewWorkOrder.php](../../../app/Filament/Resources/WorkOrderResource/Pages/ViewWorkOrder.php), [WorkOrderRevisionPage.php](../../../app/Filament/Resources/WorkOrderResource/Pages/WorkOrderRevisionPage.php)
- `app/Http/Controllers/` — [ProposalDocumentController.php](../../../app/Http/Controllers/ProposalDocumentController.php)
- `app/Models/` — [ProposalRevision.php](../../../app/Models/ProposalRevision.php), [WorkOrder.php](../../../app/Models/WorkOrder.php)
- `app/Services/Executions/` — [WorkOrderRevisionDiff.php](../../../app/Services/Executions/WorkOrderRevisionDiff.php)
- `app/Services/WorkOrders/` — [ProposalOperationalPlan.php](../../../app/Services/WorkOrders/ProposalOperationalPlan.php)
- `docs/` — [Arquitetura_Laravel_MVP.md](../../engenharia/Arquitetura_Laravel_MVP.md), [BRD_2.md](../../produto/BRD_2.md), [Mapa_Telas_Navegacao_MVP.md](../../ux/Mapa_Telas_Navegacao_MVP.md), [Modelagem_Banco_Dados_MVP.md](../../engenharia/Modelagem_Banco_Dados_MVP.md), [PRD_1.md](../../produto/PRD_1.md), [Planejamento_Desenvolvimento_MVP.md](../../planejamento/Planejamento_Desenvolvimento_MVP.md)
- `resources/views/filament/proposals/` — [view.blade.php](../../../resources/views/filament/proposals/view.blade.php)
- `resources/views/filament/work-orders/` — [responsibilities.blade.php](../../../resources/views/filament/work-orders/responsibilities.blade.php), [revision.blade.php](../../../resources/views/filament/work-orders/revision.blade.php), [view.blade.php](../../../resources/views/filament/work-orders/view.blade.php)
- `tests/Browser/` — [discard-changes.cjs](../../../tests/Browser/discard-changes.cjs)
- `tests/Feature/CustomerRequests/` — [CustomerRequestTest.php](../../../tests/Feature/CustomerRequests/CustomerRequestTest.php)
- `tests/Feature/Filament/` — [FeedbackTest.php](../../../tests/Feature/Filament/FeedbackTest.php)
- `tests/Feature/Proposals/` — [CommercialIntegrationTest.php](../../../tests/Feature/Proposals/CommercialIntegrationTest.php), [ProposalDraftTest.php](../../../tests/Feature/Proposals/ProposalDraftTest.php), [ProposalIssuanceTest.php](../../../tests/Feature/Proposals/ProposalIssuanceTest.php)
- `tests/Feature/WorkOrders/` — [WorkOrderTest.php](../../../tests/Feature/WorkOrders/WorkOrderTest.php)
- `docs/evidencias/Proposta-unica/README.md` — este roteiro e o registro das verificações.
