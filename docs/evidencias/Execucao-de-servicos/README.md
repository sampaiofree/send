# Execução de serviços · 24/12/2026

> A [tabela de serviços](../Execucao-tabela/README.md) substituiu as listas agrupadas da aba Execução. As capturas anteriores ficam como histórico.

[PRD e matriz AC01–AC36](../../modulos/operacao/SEND-PRD-Execucao-de-Servicos-v1.0.md) · [Estado atual](../../planejamento/estado-atual.md)

## Listas de execução

Na OS liberada, cada equipamento identificado aparece uma vez. M01 permite continuar, M02 abre o início preenchido e M03 permite escolher um serviço compatível com saldo. **Vincular e continuar** grava o vínculo mesmo se o técnico cancelar o início depois. O início exige confirmação própria e mantém a permissão `executions.record`. Por serviço, expandir o nome revela os totais e os equipamentos.

| Tela | Desktop | Tablet | Celular |
|---|---|---|---|
| Equipamentos | [1366](listas/execucao-equipamento-1366.png) | [820](listas/execucao-equipamento-820.png) | [390](listas/execucao-equipamento-390.png) |
| Vínculo | [1366](listas/execucao-vincular-1366.png) | [820](listas/execucao-vincular-820.png) | [390](listas/execucao-vincular-390.png) |
| Início pelo equipamento | [1366](listas/execucao-inicio-1366.png) | [820](listas/execucao-inicio-820.png) | [390](listas/execucao-inicio-390.png) |
| Serviços | [1366](listas/execucao-servico-1366.png) | [820](listas/execucao-servico-820.png) | [390](listas/execucao-servico-390.png) |
| Início pelo serviço | [1366](listas/execucao-selecionado-1366.png) | [820](listas/execucao-selecionado-820.png) | [390](listas/execucao-selecionado-390.png) |

## Alterações e compatibilidade

A implementação local parte de `ed2bfbd` com os vínculos múltiplos de serviços e equipamentos da árvore de trabalho. Mantém a restrição da homologação visual. Não altera modelos oficiais, documentos já publicados, preços nem as séries de numeração.

- RN-EXE e RN-OS-013. Iniciar, assumir, devolver, recolher, trocar o equipamento e cancelar por engano são operações por ocorrência. A fila conserva o saldo ocupado e a autoria. A versão da atribuição invalida abas antigas mesmo após reassunção. Uma repetição preserva a origem.
- RN-DIV. O adicional explícito tem motivo e divergência. Só essa marca exclui a pendência comercial ainda não avaliada do bloqueio documental. Uma avaliação impeditiva prevalece. A conciliação continua necessária para encerrar a OS. O aviso aparece no fluxo do atendimento e a leitura é independente da resolução.
- RN-CER e RN-REV. A ficha guarda o complemento do modelo nativo na versão técnica. A prévia exige classificação e data real e não reserva número. Na conclusão combinada, a revisão inicial e o pedido de envio são gravados na mesma transação. A renderização ocorre depois. A tentativa seguinte compara o conteúdo com o original, preserva a identidade reservada e reutiliza a conferência existente.

As migrações `2026_12_24_000002` e `000003` foram aplicadas exclusivamente em `send_test`, após `000001`. Itens anteriores começam fora da fila e sem propriedade de vínculos. Divergências antigas não recebem a exceção comercial. A reversão exige migração corretiva para preservar os registros.

## Acesso

Não foram criadas chaves nem alteradas atribuições de perfis.

| Categoria em Perfis | Permissão | Alcance |
|---|---|---|
| Recebimento e execução | `executions.record` | Iniciar, assumir e repetir. O responsável edita, anexa, devolve e conclui. |
| Ordens de serviço | `work_orders.assign` | Indicar responsável no planejamento pendente e recolher com motivo. Para editar, assumir com permissão de execução. |
| Ordens de serviço | `work_orders.reconcile` | Receber avisos, consultar e conciliar divergências. |
| Certificados | `certificates.draft` | Preparar e encaminhar o documento. Durante a execução exige responsabilidade pelo item. |

## Revisão visual da aba Execução · 24/12/2026

A primeira versão oferecia até quatro botões amarelos e repetia o atalho para a aba que já estava aberta. O grupo “A identificar (1)” contava linhas e podia sugerir que sobrava um equipamento. Na OS de demonstração há uma linha com 20 unidades e uma execução iniciada.

A revisão reserva o destaque para **Iniciar serviço** no cabeçalho. O menu de ações reúne adicionais, lançamentos posteriores, não realização, vínculos e visitas. A lista abre expandida, mostra o responsável e separa a situação da execução da situação documental. O saldo de 19 aparece junto ao serviço. A visão por serviço traz os seis indicadores da linha.

| Etapa | Computador | Tablet | Celular |
|---|---|---|---|
| Por equipamento | [1366](revisao-visual/execucao-equipamento-1366.png) | [820](revisao-visual/execucao-equipamento-820.png) | [390](revisao-visual/execucao-equipamento-390.png) |
| Por serviço | [1366](revisao-visual/execucao-servico-1366.png) | [820](revisao-visual/execucao-servico-820.png) | [390](revisao-visual/execucao-servico-390.png) |
| Iniciar serviço | [1366](revisao-visual/execucao-inicio-1366.png) | [820](revisao-visual/execucao-inicio-820.png) | [390](revisao-visual/execucao-inicio-390.png) |
| Serviço selecionado | [1366](revisao-visual/execucao-selecionado-1366.png) | [820](revisao-visual/execucao-selecionado-820.png) | [390](revisao-visual/execucao-selecionado-390.png) |
| Ficha individual | [1366](revisao-visual/execucao-ficha-1366.png) | [820](revisao-visual/execucao-ficha-820.png) | [390](revisao-visual/execucao-ficha-390.png) |

Em Chrome com dados fictícios, o teste de integração `test_execution_service_drawer_and_queue` com capturas passou com 54 asserções PHP. A automação verificou abertura com Enter, saída com Escape, alternância das visões, saldo, painel contextual e ausência de rolagem horizontal da página. Para repetir, usar `CASE_EXECUTION_SCREENSHOTS=1` e `CASE_CAPTURE_DIR=docs/evidencias/Execucao-de-servicos/revisao-visual` com o Chrome indicado nas variáveis de teste. O cenário usa uma linha de serviço. A seleção pesquisável acima de cinco linhas ainda precisa de verificação visual.

O build, o Pint dos dois arquivos PHP da revisão e `git diff --check` passaram. Os testes complementares de cancelamento de OS e custódia individual não chegaram às asserções por deadlocks na preparação das fixtures no MySQL compartilhado, inclusive nas repetições. Não houve mudança em permissões, transições ou persistência nesta revisão visual.

## Telas anteriores com dados fictícios

| Visão | Computador | Tablet | Celular |
|---|---|---|---|
| Por equipamento | [1366](execucao-equipamento-1366.png) | [820](execucao-equipamento-820.png) | [390](execucao-equipamento-390.png) |
| Por serviço | [1366](execucao-servico-1366.png) | [820](execucao-servico-820.png) | [390](execucao-servico-390.png) |
| Ficha | [1366](execucao-ficha-1366.png) | [820](execucao-ficha-820.png) | [390](execucao-ficha-390.png) |

As capturas documentam o cenário do teste de interface com uma linha de vinte unidades. Foram feitas antes dos últimos ajustes de navegação, filtros, paginação e PDF.

## Roteiro para homologação

1. Liberar uma OS fictícia com três calibrações de manômetro e duas de termômetro. Vincular M01, M02, M03 e T01.
2. João inicia M01. Pedro inicia M02 e T01. Alternar as visões e conferir uma vaga disponível em cada linha. Iniciar M03 pelo vínculo e identificar T02 na hora.
3. Pedro devolve M02. João assume. Tentar gravar na aba anterior de Pedro e confirmar a preservação do rascunho de João.
4. Registrar M04 como adicional com motivo. Confirmar o aviso, a ausência de baixa regular e o bloqueio do encerramento. Avaliar separadamente um impedimento técnico.
5. Preencher um modelo nativo, visualizar e enviar. Simular falha do PDF e retomar o envio. Conferir uma única revisão, reserva e submissão. Repetir o serviço físico e comparar com a revisão documental do mesmo número.

## Verificações locais e limites

PHP 8.5.1 CLI do Herd com pdo_mysql. `php -m`, `composer validate` e `composer check-platform-reqs --lock` conferidos. Chrome local indicado por PDF_CHROME_PATH e PUPPETEER_EXECUTABLE_PATH. PHPUnit com memory_limit de 1G no processo de testes.

| Verificação | Resultado |
|---|---|
| `vendor/bin/phpunit tests/Unit/PermissionGroupsTest.php` | 1 teste e 1 asserção passaram |
| Execuções, OS, certificados e grupos de permissões | 105 testes, 2.048 asserções. A primeira rodada apontou um erro na indicação de responsável e uma falha na classificação da conclusão. Ambos corrigidos e reexecutados nos filtros seguintes. |
| Revalidação de ficha, prévia, falha do renderizador, aviso, fila, acesso, disputa concorrente, custódia e navegação | 19 testes e 329 asserções passaram após atualizar a expectativa de destino de Continuar execução para a aba do atendimento |
| Acesso, indicação de responsável, descarte no navegador, revisão, conciliação e integração com o comercial | 11 testes e 505 asserções passaram |
| Última rodada de correção vinculada ao cancelamento, painel, recolhimento, adicional, prévia e concorrência MySQL | 6 testes e 84 asserções passaram |
| `vendor/bin/pint --test`, `npm run build`, `git diff --check` | Passaram |

As rodadas têm testes em comum. A suíte geral de 616 testes foi interrompida por limite de memória e, na segunda tentativa, pela concorrência entre processos de teste na mesma base. Os filtros foram repetidos em série. Não houve reexecução integral da suíte geral.

O PDF importado segue no editor de certificados após a conclusão, pois o fluxo exige identificação formal e QR antes do upload. A ficha permite consultar o arquivo preparado. A prévia nativa exige data real e classificação. A paginação limita a apresentação a 25 grupos, mas a agregação carrega a OS em memória. Ainda falta validar a matriz integral no navegador com múltiplos usuários e abas, o volume de 50 equipamentos e 70 serviços, a equivalência de documentos históricos reais e os modelos oficiais da SEND. Não houve homologação do cliente nem alteração de produção.
