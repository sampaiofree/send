# TAG do equipamento na solicitação

Verificação local de 27/12/2026 · RN-ATV-001, RN-ATV-002, RN-ATV-003, RN-ATV-008 e RF-05.

A TAG identifica o equipamento do cliente. **Identificar depois** e **Por tipo** deixam a identificação individual em aberto. **Equipamento do cliente** mostra a TAG, quando cadastrada, no próprio seletor. Trocar ou retirar o equipamento atualiza o texto. O item não oferece entrada manual de TAG, inclusive na solicitação avulsa.

O cadastro de equipamento mantém a edição da TAG com `assets.manage`. Consultar e editar a solicitação continua sujeito a `customer_requests.view` e `customer_requests.manage`. Os responsáveis pela proposta conservam as permissões existentes. Não foram criadas permissões ou categorias.

## Histórico

- A gravação da solicitação rejeita uma TAG avulsa enviada no item. A busca por TAG usa o cadastro do equipamento.
- A coluna histórica `customer_request_items.tag` permanece no banco, fora do formulário. Uma edição que mantém a seleção preserva o valor legado. Na troca de ativo ou tipo, o valor anterior fica na auditoria.
- A conversão deixa de copiar a TAG manual para as instruções técnicas. Faixa, pontos de calibração e observações continuam no fluxo. A consulta da identificação registrada na solicitação e os documentos já emitidos são preservados.
- Não há migração ou atualização em massa.

## Testes

[CustomerRequestTest](../../../../tests/Feature/CustomerRequests/CustomerRequestTest.php) cobre a seleção, o valor zero, o equipamento sem TAG, a proteção do histórico e o envio de uma TAG adulterada. [RequestEquipmentTest](../../../../tests/Feature/CustomerRequests/RequestEquipmentTest.php) cobre a edição das especificações e a troca de tipo. [SaveAndGenerateProposalTest](../../../../tests/Feature/CustomerRequests/SaveAndGenerateProposalTest.php) e [CommercialIntegrationTest](../../../../tests/Feature/Proposals/CommercialIntegrationTest.php) acompanham os dados da solicitação até a proposta e o planejamento.

## Telas do Atendimento

[Identificar depois](identificar-depois-390.png) · [Por tipo](por-tipo-820.png) · [Equipamento no computador](equipamento-1366.png) · [Equipamento no celular](equipamento-390.png)

O cenário `itens-inclusao` de [service-cases.cjs](../../../../tests/Browser/service-cases.cjs) usa Chrome com larguras de 1366, 820 e 390 px. No item de serviço, ele confere a ausência do campo de TAG, pesquisa o equipamento pela TAG, verifica a seleção e volta para **Identificar depois**. Dados fictícios. Para repetir a captura, definir `CASE_ADD_SCREENSHOTS=1` e `CASE_CAPTURE_DIR` antes de executar o teste `test_case_item_without_equipment_keeps_the_active_catalog_and_accepts_a_report`.

## Resultado local

97 casos distintos passaram em rodadas de PHPUnit com PHP 8.5.1 e MySQL 8.4 na base de testes. Na primeira seleção, 93 de 95 passaram e dois foram interrompidos por bloqueio mútuo ao preparar os dados. Ambos passaram na repetição. O teste de navegador passou nas três larguras. A última rodada, com seis casos e 164 verificações, também cobriu a manutenção do serviço após escolher um equipamento compatível. A homologação pela SEND permanece aberta.

Passaram também `composer validate`, `composer check-platform-reqs --lock`, `vendor/bin/pint --test` nos arquivos selecionados, `node --check tests/Browser/service-cases.cjs`, `npm run build` e `git diff --check`.
