# DEV-025 — Comparação planejado × executado

Implementada em 19/12/2026, para homologação local. RN-DIV-001/002/004/005, RN-EXE-003/004/011 e CT-06/07. A comparação está na aba **Comparativo** da OS liberada.

## Cenários de homologação

| OS fictícia | Resultado esperado e confirmado |
|---|---|
| [DEMO-OS-00307](http://send.test/app/ui-preview-atlas/work-orders/19?tab=comparison) | 20 equipamentos previstos, cinco identificados e executados, 15 em aberto, seis ocorrências (uma repetição). Nenhum adicional ou falta definitiva gerado. |
| [DEMO-OS-00308](http://send.test/app/ui-preview-atlas/work-orders/20?tab=comparison) | A realizado, B não localizado, C substituto de B, D adicional, E com serviço alterado. Quatro divergências registradas, previsão original preservada e saldos correspondentes em aberto. |
| [DEMO-OS-00309](http://send.test/app/ui-preview-atlas/work-orders/21?tab=comparison) | Dois equipamentos previstos e três vinculados/executados. Excedente de um, motivo explícito, previsão e total vinculado registrados na divergência. |

![Comparativo da previsão genérica](desktop-generico.png)

## Comportamento

- Identificação de previsão genérica por equipamento, serviço e tipo correspondente é contabilizada na linha liberada. Pendentes e em andamento ocupam a disponibilidade de vinculação; somente realizados abatem o saldo a executar. Equipamentos com ocorrência exclusivamente não realizada não aumentam o indicador de identificação. Repetições correspondentes contam uma vez para cobertura e são preservadas individualmente no histórico.
- Serviço alterado ou substituto permanece vinculado à origem histórica, com diferença explícita e saldo previsto aberto até avaliação. A quantidade faltante durante uma OS aberta permanece como saldo a executar.
- Em situação Não realizado, a tela permite distinguir a não localização do equipamento e outros motivos, exigindo justificativa. O tipo e motivo originais da diferença são preservados, inclusive se houver nova tentativa.
- Comparativo apresenta situação e quantidades por linha, lista de diferenças com previsão e fato real, motivo, autor, data e atalho para a execução, com paginação e isolamento de tenant. A lista de execuções também apresenta saldos, repetições e rótulos dos tipos de diferença.
- A seleção de origem automática e a comparação reutilizam o cálculo decimal de cobertura. A detecção de novas diferenças inclui auditoria. A revisão liberada conserva seu snapshot; o registro dos fatos continua permitido e as regras vigentes de publicação continuam aplicáveis. A destinação, autorizações complementares e resolução seguem DEV-026. G03 permanece pendente para operação real.

## Evidências visuais

Chrome desktop (1440 × 1000) e celular (390 × 844). As abas se acomodam em mais de uma linha no celular quando necessário.

| Cenário | Desktop | Celular |
|---|---|---|
| Previsão genérica | [Comparativo](desktop-generico.png) | [Comparativo](mobile-generico.png) |
| Divergências | [Comparativo](desktop-divergencias.png) | [Comparativo](mobile-divergencias.png) |
| Excedente | [Comparativo](desktop-excedente.png) | [Comparativo](mobile-excedente.png) |
| Execuções | [Listagem](desktop-execucoes.png) | [Listagem](mobile-execucoes.png) |
| Não localização | | [Formulário](mobile-nao-localizado-formulario.png), [validação](mobile-nao-localizado-validacao.png), [ocorrência](mobile-ausencia-registrada.png) |

Durante a validação foi verificado que o campo de motivo obrigatório exibia corretamente o erro junto ao campo após o ajuste de mapeamento das mensagens do formulário. Descarte de dados não salvos por modal nativo confirmado. Sem rolagem horizontal, erros JavaScript ou diálogos nativos nos cenários exercitados. A conta interna temporária de homologação foi desativada após as capturas. As três OS de demonstração foram preservadas.

## Arquivos e validações

- `PlannedItemProgress`, `RecordExecutionItem`, `ExecutionDiscrepancyKind`, `ExecutionDiscrepancy` e relação em `WorkOrder`.
- `ViewWorkOrder`, `ServiceExecutionItemPage` e views da central, comparação e execução individual.
- `ExecutionItemTest` com cenários de quantidade genérica parcial, repetição após ausência, excedente, quantidades decimais sem equipamento, serviço alterado, acesso cruzado e validação do formulário.
- PHP 8.5.1, extensões, Composer e requisitos de plataforma verificados. MySQL 8.4.13 e Redis dedicados. Migration incremental `000031` aplicada em `send_test` e `send_dev`; amplia somente `actual_quantity` para `DECIMAL(32,3)`, preservando os totais históricos e permitindo acumular várias ocorrências válidas. O teste do limite confirmou 1.999.999.999,998 acumulados sem perda de precisão.
- Regressão inicial da DEV-025: 219 testes e 2.551 asserções aprovadas. Após os ajustes de identificação e formulário: 219 testes e 2.559 asserções aprovadas. Teste específico da ampliação de precisão: um teste e duas asserções aprovadas.
- Regressão final após a migration de precisão: **220 testes e 2.561 asserções aprovadas** (2 min 16 s), incluindo Redis e Chrome reais. Comando `PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" PDF_TEST_REDIS=true php -d memory_limit=512M vendor/bin/phpunit`. As tentativas intermediárias sem configuração explícita do Chrome ou com limite de memória de 128 MiB foram interrompidas; a regressão final utilizou a configuração local validada.
- Verificação direcionada do atalho ao item previsto após serviço alterado: um teste e sete asserções aprovadas.
- Pint, build Vite e verificação de whitespace aprovados.

Homologação aprovada em 19/12/2026. DEV-026 autorizada na mesma data.
