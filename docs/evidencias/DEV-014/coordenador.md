# Quem pode coordenar uma OS

Verificação local de 24/12/2026 com dados fictícios. RF-06, RN-OS-002, RN-OS-005/006, RN-ACL-001/002 e RN-TEN-002/003. A homologação da SEND permanece pendente.

## Regra aplicada

| Situação | Comportamento |
|---|---|
| Pessoa ativa com **Preparar ordens de serviço** em algum perfil ativo da empresa | Pode assumir a coordenação e ser indicada. Vários perfis habilitados resultam em uma única opção. |
| Proprietário ativo | Pode ser indicado mesmo sem perfil. Quando atua com perfil restrito, as ações seguem esse perfil. |
| Pessoa com permissão apenas para liberar ou atribuir | Essas permissões não habilitam a pessoa a coordenar. |
| Planejador sem permissão de atribuição | Pode manter o coordenador habilitado ou assumir a OS. |
| Planejador com permissão de atribuição | Pode indicar outro coordenador habilitado. |
| Revogação após seleção | O servidor revalida o vínculo no salvamento e na liberação, inclusive nas revisões. A versão já liberada mantém o coordenador original. |

As chaves `work_orders.manage` e `work_orders.assign` continuam na categoria **Ordens de serviço** de **Equipe e permissões → Perfis**. Nenhum perfil ou vínculo foi alterado. A consulta de OS, o acompanhamento interno do Atendimento e os responsáveis da execução continuam independentes do seletor de coordenação.

## Cobertura

- [Seleção, autorização e liberação](../../../tests/Feature/WorkOrders/WorkOrderTest.php) cobrem perfis ativos, acúmulo de permissões, proprietário com acesso total e restrito, desativação, tentativa de enviar outro identificador, isolamento entre empresas, revisão e preservação da autoria.
- [Atendimento centralizado](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) confere a distinção entre o responsável interno e o coordenador e simula a revogação da permissão entre a edição e a confirmação.
- [Consulta de permissões](../../../app/Services/Authorization/PermissionResolver.php) e [validação do plano](../../../app/Actions/WorkOrders/ResolvePlanning.php) aplicam a mesma regra sem consultar perfis por pessoa. A alteração não exige migração.

## Resultados locais

PHP 8.5.1 e MySQL de testes. `composer validate`, `composer check-platform-reqs --lock`, Pint nos dez arquivos PHP alterados, `npm run build` e `git diff --check` passaram.

| Recorte do PHPUnit | Testes | Asserções |
|---|---:|---:|
| `PermissionGroupsTest` e diretórios `WorkOrders`, `Authorization` e `Executions` | 104 | 1.382 |
| Cenários de `CommercialIntegrationTest` sobre ficha, coordenação, revisão e aceite | 10 | 544 |
| Repetição dos testes de coordenador com cobertura adicional de vínculo inativo e autoatribuição | 3 | 31 |

A repetição está incluída no primeiro grupo. Não foi executada a suíte integral do projeto.

O cenário `test_case_order_sheet_waits_for_acceptance_then_releases_once` também passou com `ORDER_SHEET_SCREENSHOTS=1` no Chrome, com 170 asserções. O teste percorreu a ficha em 390, 820 e 1.366 px, incluindo teclado e descarte de alterações. A lista de opções e a rejeição de um identificador indevido foram verificadas no teste Livewire do formulário.
