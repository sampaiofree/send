# DEV-015 — Central da OS e visita técnica

Implementação local em revisão técnica e visual. A interface utiliza a nomenclatura aprovada **Registrar execução** para campo e laboratório. OS-02, EXE-01, RF-07, RN-OS-007/009/011/012, RN-EXE-001/005/007, RN-ACL, RN-AUD e CA-05. CT-08 tem sua parte de campo coberta. A custódia de laboratório pertence à DEV-017.

## Conferência visual

Capturas do Chrome local usando a OS fictícia DEMO-OS-00300 no Atlas. A conta temporária de técnico foi desativada após a sessão e os registros fictícios foram preservados.

| Tela | Desktop 1440 × 1000 | Celular 390 × 844 |
|---|---|---|
| Central da OS | [Resumo](desktop-central.png) | [Resumo](mobile-central.png) |
| Planejamento | [Revisão 00](desktop-planejamento.png) | [Revisão 00](mobile-planejamento.png) |
| Execuções | [Lista](desktop-visitas.png) | [Lista](mobile-visitas.png) |
| Histórico autorizado | [Histórico](desktop-historico.png) | [Histórico](mobile-historico.png) |
| Execução | [Detalhe](desktop-detalhe.png) | [Detalhe](mobile-detalhe.png) |
| Registro | [Formulário](desktop-registro.png) | [Formulário](mobile-registro.png) |
| Alterações pendentes | [Descarte](desktop-descarte.png) | [Descarte](mobile-descarte.png) |

Foram verificadas a largura do viewport, a consulta das abas, a navegação de retorno sem alterações, a preservação do conteúdo após Escape e a confirmação de descarte sem alerta nativo duplicado. O teste automatizado de navegador usa também navegação deliberadamente lenta.

## Roteiro para homologação

1. Acessar Operacional → Ordens de serviço no Atlas fictício em `http://send.test/app/ui-preview-atlas/work-orders`. O comando `php artisan send:preview --work-orders` habilita as permissões de demonstração necessárias na conta já preparada.
2. Abrir a OS DEMO-OS-00300. Conferir os totais de execuções e o planejamento. A execução em campo concluída, a execução em andamento e a execução de laboratório aberta demonstram situações independentes dentro da mesma OS.
3. Acionar **Registrar execução**, escolher modalidade e responsável, informar instalação ou local efetivo e datas reais. Deixar ambas as datas vazias cria uma execução aberta. Informar apenas o início cria uma execução em andamento. Início e término válidos registram um atendimento concluído.
4. Iniciar uma execução aberta e concluir uma execução em andamento. Conferir a situação da OS e a revisão 00 preservada. Confirmar que o término anterior ao início ou em horário futuro é recusado.
5. Consultar Histórico com a permissão de auditoria e o filtro Minhas OS. Com o papel de técnico, a consulta abrange OS liberadas do tenant e a gravação é restrita às execuções próprias, salvo permissão adicional de atribuição.

## Validação

- Plataforma Laravel Herd PHP 8.5.1. Extensões inspecionadas, `composer validate --strict` e `composer check-platform-reqs --lock` aprovados.
- Migration 000024 aplicada nas bases locais `send_test` e `send_dev` MySQL 8.4.13.
- Testes de visita incluem retorno idempotente, chave única MySQL, datas retroativas, transições proibidas, isolamento, revogação, FKs e histórico preservado. O filtro Minhas OS inclui o responsável da visita. Teste de navegador reutiliza a proteção de alterações pendentes e verifica descarte com navegação lenta.
- `PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" php -d memory_limit=512M vendor/bin/phpunit tests/Feature/Executions/ServiceExecutionTest.php` — 4 testes e 54 asserções aprovados.
- `PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" PDF_TEST_REDIS=true php -d memory_limit=512M vendor/bin/phpunit` — 183 testes e 1.983 asserções aprovados.
- `vendor/bin/pint --test`, `npm run build` e `git diff --check` aprovados. A execução inicial da suíte com limite PHP de 128 MB interrompeu por memória na administração SaaS. A regressão acima completou com pico de memória de 129 MB.

## Limites de homologação

Ambientes fictícios autorizados. G02 e G03 estão pendentes. Os estados habilitados da visita são aberta, em andamento e concluída. A conclusão registra o término físico do atendimento e preserva a abertura operacional da OS. A DEV-016 implementará itens reais, registros técnicos e anexos, e a DEV-017 implementará custódia e devolução. A DEV-028 tratará o encerramento da OS.
