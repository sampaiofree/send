# Menu Ações por linha

24/12/2026 · Verificação local com dados fictícios · RF-05 a RF-07, RN-TEN-002/003, RN-PRO-002, RN-OS-003/004, RN-EXE-005, CA-01, CA-03 e CA-05.

## Telas e decisões

| Lista | Operações da linha | O que continua visível |
|---|---|---|
| Atendimento → Serviços | Editar, vincular equipamentos ou gerenciar vínculos, consultar equipamentos quando aplicável e excluir com confirmação | Quantidade, valores autorizados, contador e Ver detalhes. Na tabela de consulta, o link disponível acompanha o contador. |
| Atendimento → Equipamentos | Receber, vincular serviço, consultar especificações, movimentar e consultar o histórico conforme a situação | Situação, quantidade de serviços e lista expansível de vínculos. Adicionar equipamento continua no cabeçalho. |
| Itens nos formulários de solicitação, proposta e planejamento da OS | Editar e excluir com confirmação antes de retirar a linha do formulário | Campos de edição rápida, indicação de detalhes e erros. Quando a exclusão está indisponível, Editar permanece direto. |

As listas de clientes, contatos, unidades, equipamentos do cadastro, serviços do catálogo, categorias, solicitações, propostas, OS, equipe e perfis já usam menus de contexto. A revisão preservou a navegação direta para uma execução, a avaliação de divergências, o acesso ao PDF e os comandos de acervo e portal em Certificados. Essas operações têm destinos ou etapas próprios.

## Permissões reutilizadas

| Categoria em Perfis | Acesso existente |
|---|---|
| Solicitações | `customer_requests.view` e `customer_requests.manage` para editar itens do rascunho. A precificação após o encaminhamento continua sujeita às autorizações comerciais. |
| Propostas comerciais | `proposals.manage` para negociação e edição comercial autorizada. |
| Ordens de serviço | `work_orders.manage` para o planejamento autorizado. |
| Recebimento e execução | `asset_custody.record` para recebimento e movimentação e `executions.record` na execução autorizada. O vínculo também pode decorrer da permissão para editar o documento na etapa atual. |
| Cadastros | `assets.manage` para acesso às especificações do equipamento pelo cadastro. |

O [controle de acesso do Atendimento](../../../app/Services/ServiceCases/CaseAccess.php) e as políticas de cada documento continuam a decidir o que está disponível. A tela reaproveita as ações existentes e mantém separados vínculo, recebimento e execução. Nenhuma mudança de banco, perfil ou permissão.

## Edição de serviços no painel

Na ficha de Atendimento, **Ações → Editar** abre o painel com os campos permitidos na etapa. A tabela mantém os dados salvos durante a edição. **Salvar item** atualiza a linha e os totais. Descartar preserva os valores anteriores. O servidor confere se o item enviado é o mesmo que foi aberto. O fluxo mantém as permissões acima e as confirmações de revisão da proposta e da OS (RN-PRO-002 e RN-OS-003/004).

| Serviços | Computador | Tablet | Celular |
|---|---|---|---|
| Tabela | [1366 px](servicos-painel/itens-1366.png) | [820 px](servicos-painel/itens-820.png) | [390 px](servicos-painel/itens-390.png) |
| Quantidade, preço e prévia do total | [1366 px](servicos-painel/itens-valores-1366.png) | [820 px](servicos-painel/itens-valores-820.png) | [390 px](servicos-painel/itens-valores-390.png) |

No exemplo, o painel mostra a prévia de R$ 150,00 ao sair do campo, enquanto a tabela mantém os R$ 120,00 salvos. Em uma proposta emitida com OS liberada, a [mudança de preço](servicos-painel/confirmar-preco-1366.png) pede revisão comercial. A [mudança de quantidade](servicos-painel/confirmar-escopo-1366.png) também sinaliza a revisão da OS.

O PHPUnit passou em 38 testes de integração de solicitação e proposta (1.237 asserções) e em PermissionGroupsTest. A seleção inclui validação de quantidade, preços sugeridos e negociados, desconto, rejeição de gravação sem painel aberto, isolamento entre itens, permissões e revisão de documentos. Passaram também Composer, Pint nos dois arquivos PHP, a verificação de sintaxe de service-cases.cjs e o build.

Passaram no Chromium os quatro cenários de CommercialIntegrationTest em 1366, 820 e 390 px, cobrindo solicitação, proposta emitida, encaminhamento e retorno à proposta. Para reproduzir, habilitar `CASE_ITEM_SCREENSHOTS=1`, `CASE_ADVANCE_SCREENSHOTS=1` e `CASE_RETURN_SCREENSHOTS=1`. O cenário de solicitação reverte o preço salvo no celular antes das verificações do Livewire. Houve disputa pela sequência de documentos em `send_test` e uma recompilação de CSS durante os testes. As repetições foram executadas separadamente. A homologação com a SEND permanece pendente.

## Verificação inicial dos menus

As capturas e os resultados a seguir registram a etapa anterior à retirada da edição rápida em Serviços.

| Menu aberto | Computador | Tablet | Celular |
|---|---|---|---|
| Serviços | [1366 px](acoes-servico-1366.png) | [820 px](acoes-servico-820.png) | [390 px](acoes-servico-390.png) |
| Equipamentos | [1366 px](acoes-equipamento-1366.png) | [820 px](acoes-equipamento-820.png) | [390 px](acoes-equipamento-390.png) |

O [teste de navegador](../../../tests/Browser/service-cases.cjs) abre os menus pelo teclado e verifica se os itens estão dentro da tela e livres de sobreposição. Em Serviços, abrir o menu mantém a posição horizontal da tabela. As capturas mostram o foco na primeira opção. No celular, o teste também salva o segundo vínculo pelas duas listas em cenários independentes. Em Equipamentos, a opção Receber abre o painel com o ativo da linha já selecionado.

Ambiente local com PHP 8.5.1 do Herd, MySQL 8.4 na base isolada `send_test` e Chromium Headless Shell. Para reproduzir as capturas em [CommercialIntegrationTest](../../../tests/Feature/Proposals/CommercialIntegrationTest.php), indicar o executável em `PUPPETEER_EXECUTABLE_PATH`, uma pasta nova em `CASE_CAPTURE_DIR` e habilitar `CASE_EQUIPMENT_SCREENSHOTS`, `CASE_IDENTIFY_SCREENSHOTS` e `CASE_CUSTODY_SCREENSHOTS`. A homologação operacional com a SEND permanece pendente.

Com `CASE_ITEM_SCREENSHOTS=1`, a solicitação e a proposta passaram em 1366, 820 e 390 px. A verificação cobre o cancelamento da exclusão sem perder a linha, edição no painel, salvamento direto, ocultação de Excluir durante a edição rápida, confirmação do impacto sobre documentos e descarte. O [teste de navegação lenta](../../../tests/Feature/Filament/FeedbackTest.php) passou com 13 asserções. No formulário de solicitação, o navegador também verificou o foco, a abertura pelo teclado e o fechamento com Escape em cinco larguras.

Houve contenção entre processos na preparação de dados fictícios e uma colisão no armazenamento simulado. O catálogo de permissões foi inicializado com o `PermissionSeeder` apenas em `send_test`, sem atribuir permissões. As repetições usaram os cenários em sequência, com `TEST_TOKEN=send_row_menu` para separar os arquivos de teste. A bateria com 50 itens exigiu elevar o limite de memória apenas no comando de teste para 512 MB.

A rodada final de `php -d memory_limit=512M vendor/bin/phpunit --filter` passou com 22 testes e 761 asserções. A seleção abrange CustomerRequestTest, RequestEquipmentTest, ProposalDraftTest, WorkOrderTest, CommercialIntegrationTest e PermissionGroupsTest. Somando o teste de navegação lenta executado separadamente, foram 23 testes e 774 asserções. As repetições com capturas não entram na soma.

Passaram `composer validate`, `composer check-platform-reqs --lock`, `vendor/bin/pint --test` nos seis arquivos PHP alterados, `node --check` nos dois testes de navegador, `npm run build` e `git diff --check`.
