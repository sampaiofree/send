# Abertura da OS pelo laboratório

Verificação local de 23/12/2026 com dados fictícios. RF-06, CA-03, CT-04, RN-OS-002, RN-OS-005 a 008, RN-OS-010 e RN-EXE-005. A homologação da SEND permanece pendente.

## Fluxo verificado

| Ação | Resultado |
|---|---|
| Registrar primeiro aceite válido | Uma única OS em **Aguardando abertura**, com custódia acessível e sem número de OS reservado. |
| Consultar ou cancelar a confirmação | Mantém a fila, sem atribuição de responsável. |
| Confirmar **Abrir OS** | **Em planejamento**. Registra data e autoria e atribui a coordenação inicial. Duas aberturas concorrentes resultam em uma transição. |
| Confirmar **Liberar OS** | **Liberada**. Numeração, autorização e revisão 00 preservada. A geração do PDF segue a liberação. |
| Receber novo aceite | Antes da abertura, atualiza o plano. Durante o planejamento, preserva dados internos e exige aplicação explícita diante de conflito. Depois da liberação, preserva revisões emitidas e o vínculo das execuções. |

A abertura usa **Preparar ordens de serviço** (`work_orders.manage`) em **Ordens de serviço**. O aceite continua com `proposals.record_decision` em **Propostas comerciais**. A liberação exige `work_orders.release`. Nenhuma chave nova ou transferência de responsabilidade foi adicionada.

A [ação de abertura](../../../app/Actions/WorkOrders/StartWorkOrderPlanning.php) registra `work_order.planning_started`. Para medir a espera desde a autorização, comparar a data de decisão do primeiro aceite com a abertura. O horário de liberação permanece separado. Não estimar aberturas anteriores à mudança.

## Verificações

- PHP 8.5.1, MySQL 8.4 em `send_test`, Composer validado e requisitos do lock atendidos. A migration 000112 foi aplicada sem excluir registros.
- PHPUnit com 30 testes selecionados de Atendimento e integração comercial, 1.117 asserções. Nova verificação de cinco cenários comerciais incluindo consulta sem acesso a preço, proteção da autoria e conflitos de planejamento, 231 asserções. Os recortes têm sobreposição.
- PHPUnit em `tests/Feature/WorkOrders`, `AssetCustodyTest`, `RequestConversionConcurrencyTest` e `PermissionGroupsTest` com 34 testes e 570 asserções.
- Chrome e Puppeteer com `ORDER_SHEET_SCREENSHOTS=1` no teste `test_case_order_sheet_waits_for_acceptance_then_releases_once`. Teclado, Enter, Escape e ausência de diálogos nativos. [Celular](os-abertura-390.png) · [Tablet](os-abertura-820.png) · [Desktop](os-abertura-1366.png).
- Pint nos 30 arquivos PHP do fluxo, `npm run build` e `git diff --check` sem falhas.

As primeiras execuções incluíram uma referência de variável indevida no histórico comercial, corrigida, e concorrência entre processos de teste que disputavam o banco. Os casos com falha foram reexecutados em série. Os recortes acima não representam a suíte completa.
