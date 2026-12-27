# Operação empresarial · 24/12/2026

## Instalação local

- PHP 8.5.1, Laravel Herd, MySQL 8.4 na porta 3307. Validações de plataforma com `php -v`, `php -m`, `composer validate` e `composer check-platform-reqs --lock`.
- O Herd respondeu HTTP 200 em `https://send.test/app/login`. A origem local passou a usar HTTPS. Para acesso externo, configurar um domínio HTTPS acessível aos destinatários.
- `php artisan send:service-cases send 1` encontrou zero solicitações, propostas, OS, números, arquivos, fichas e exceções. Aplicação com `--apply` concluída, nova simulação sem exceções. Não houve emissão ou criação de dados operacionais na SEND.
- Verificação do painel no contexto do titular em `send_dev` confirmou consulta de Atendimentos e Certificados, portal disponível e série contínua editável, início em 1. Nenhuma integração estava configurada nessa empresa.

## Autorização

O catálogo de Configurações da empresa aposenta `templates.manage`. Atribuições legadas são preservadas e ignoradas. A edição inicial da série usa `numbering.manage`. A equipe usa `users.manage`, o portal revalida o contato autorizado e as demais ações mantêm as permissões dos módulos. A consulta pública por QR continua limitada aos campos públicos da revisão.

## Verificações locais

- `composer validate`, `composer check-platform-reqs --lock`, `npm run build`, `vendor/bin/pint --test` nos arquivos PHP da entrega e `git diff --check` passaram. Conferência com `php artisan route:list` e `php artisan list` confirmou a retirada das ferramentas de demonstração e a manutenção da prévia de rascunhos de certificados.
- `PermissionGroupsTest` e `SmtpDeliveryTest` passaram com 5 testes e 24 asserções. A verificação de acesso cobriu o proprietário e perfis restritos, incluindo execução com o ambiente da aplicação definido como produção sobre a base de testes.
- Regressão em lotes sobre `send_test` com `php -d memory_limit=1536M vendor/bin/phpunit`. A primeira execução de 622 testes teve 44 erros e 20 falhas. As reexecuções usaram o Chrome instalado no sistema em `PDF_CHROME_PATH` e `PUPPETEER_EXECUTABLE_PATH`, com ajustes nas consultas e testes e repetição dos casos afetados por concorrência no MySQL. Os casos pendentes passaram na rodada de 25 testes e 761 asserções. A rodada final de aceitação passou com 24 testes e 373 asserções. Há sobreposição entre os lotes.
- No Chrome, verificados os menus Atendimentos e Certificados em telas de 1440 e 390 px e o descarte de alterações em formulários de cadastro com navegação lenta.

## Gerador de PDFs

Na revisão do [roteiro de deploy](../../planejamento/deploy-pdf.md#4-validar-após-o-deploy), o teste em memória retornou `PDF OK (1 página)` com código 0 no macOS, PHP CLI, Node 22.21.1, Puppeteer 26.3.0 e Chrome instalado no sistema. Com caminho inexistente, retornou falha com código 1. O teste usa HTML fictício e valida os bytes com o `PdfValidator` do SEND. A instalação Linux, o PHP-FPM e os workers da hospedagem ainda precisam de validação no destino.

## Limites

Os testes de transporte usam destinatários fictícios e substituem a conexão externa. Não houve entrega real por SMTP ou Chait, exposição externa de PDFs, implantação em produção ou aceite de validade técnica dos modelos. PV-03 e PV-04 seguem abertas.
