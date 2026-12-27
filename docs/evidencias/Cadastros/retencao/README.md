# Retenção de clientes

**DEV-009B · CLI-04 · 27/12/2026** · Validação local com dados fictícios. Homologação da SEND pendente.

[Computador, 1440 px](retencao-1440.png) · [Celular, 390 px](retencao-390.png) · [Navegação](../../../ux/Mapa_Telas_Navegacao_MVP.md#retenção-de-clientes) · [Critérios de contagem](../../../produto/BRD_2.md#3-clientes-unidades-e-equipamentos-rf-02-rf-03)

## Como interpretar o painel

Em **Cadastros → Clientes → Retenção de clientes**, a demonstração mostra 350 clientes atendidos. Desses, 175 ficaram pelo menos seis meses sem serviço. A faixa de 6 a menos de 12 meses reúne 84 clientes, ou 24% dos 350 atendidos. As faixas seguintes reúnem 56 e 35. Os demais atendidos tiveram um serviço mais recente.

Na consulta real, abrir uma faixa mostra os clientes do grupo com a data do último serviço, dos mais antigos para os mais recentes. O filtro **Relacionamento** pode ser combinado com pesquisa, tipo e situação do cadastro. Abrir a ficha permite consultar os contatos e o retorno preserva o filtro.

As três faixas são exclusivas. Os cartões de relacionamento respondem a perguntas independentes. Por exemplo, um cliente pode ter uma OS nova em planejamento e continuar sem serviço realizado há dois anos. O painel considera o histórico registrado na empresa. Um cliente que tenha apenas certificados importados pode aparecer entre os que nunca contrataram no sistema.

## Acesso

Em **Equipe e permissões → Perfis → Cadastros**, combinar **Gerenciar clientes** (`customers.manage`) e **Consultar retenção de clientes** (`customers.view_retention`). A consulta inclui a data do último serviço e a associação de cada cliente aos grupos. Acesso a documentos continua sujeito às permissões de cada área. Para atualizar o catálogo, usar `php artisan db:seed --class=PermissionSeeder`. O comando foi executado no ambiente local e preserva as atribuições dos perfis.

O proprietário em **Acesso total** pode escolher **Ver demonstração**. O sistema exibe exemplos fixos, identifica o modo e remove os links dos indicadores. **Sair da demonstração** e recarregar a página restauram a consulta. O menu e a identificação da empresa continuam reais.

## Verificação local

PHP 8.5.1 do Herd, MySQL 8.4 na base de testes `send_test` e Chrome local via Puppeteer. Referências RF-02/16, CA-01, RN-TEN-002/003, RN-ACL-001/006, RN-CLI-001 a 003, RN-OS-002 e UX-15.

- [CustomerMetricsTest](../../../../tests/Feature/Customers/CustomerMetricsTest.php) cobre corte no fuso da empresa, fim do mês, limites de 6, 12 e 24 meses, repetições, não realização, cancelamento, clientes inativos, solicitações convertidas, isolamento e igualdade entre cartões e filtros.
- [CustomerRetentionTest](../../../../tests/Feature/Customers/CustomerRetentionTest.php) cobre permissões combinadas, revogação, acesso por URL, atuação restrita, demonstração sem escrita, filtros, ordenação e retorno à lista.
- [ShellAccessTest](../../../../tests/Feature/Filament/ShellAccessTest.php) e [Chrome](../../../../tests/Browser/theme.cjs) cobrem o estado vazio, os oito destinos, foco de teclado, demonstração preenchida sem links, saída e recarga. Larguras verificadas de 320, 390, 820, 1024 e 1440 px. As capturas acima mostram a demonstração.

### Resultados

- `composer validate`, `composer check-platform-reqs --lock`, `vendor/bin/pint --test` nos 12 arquivos PHP da entrega, `git diff --check` no escopo e `npm run build` passaram. O catálogo passou em `vendor/bin/phpunit tests/Unit/PermissionGroupsTest.php`. A categoria Cadastros foi verificada no navegador.
- `CustomerMetricsTest` e `CustomerRetentionTest` passaram com 8 testes e 79 asserções. A regressão incluiu também PermissionGroupsTest, CustomerSectionsTest, CustomerInterfaceTest, CustomerNavigationTest, ShellAccessTest, ActingModeTest e TeamSettingsTest. O limite local de 128 MB foi insuficiente para a execução conjunta. Com `php -d memory_limit=512M vendor/bin/phpunit`, passaram 67 de 68 testes. O teste de tema do painel empresarial excedeu o tempo de espera pelo aviso de proposta em Configurações.
- Após recompilar o tema, `php -d memory_limit=512M vendor/bin/phpunit tests/Feature/Filament/ShellAccessTest.php --filter "native_theme_switcher|customer_retention"` passou com 3 testes e 34 asserções. O Chrome instalado foi indicado pelas variáveis `PDF_CHROME_PATH` e `PUPPETEER_EXECUTABLE_PATH` nos comandos de navegador.
