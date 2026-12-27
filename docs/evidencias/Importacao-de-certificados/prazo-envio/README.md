# Acervo · próxima calibração, equipamento e comunicação

Validação local de 26/12/2026. [Importação individual, AC17 a AC20](../../../modulos/certificados/SEND-PRD-Importacao-de-Certificados-v1.0.md) · [Portal](../../../modulos/portal/SEND-PRD-Portal-do-Cliente-Multiusuario-v1.0.md) · [Modelos, RF-COM-05](../../../modulos/integracoes/DEV-INT-02-envio-de-propostas.md)

| Tela | Computador | Celular |
|---|---|---|
| Importação e data opcional | [1366 px](painel-1366.png) | [390 px](painel-390.png) |
| Cadastro básico de equipamento | [1366 px](equipamento-1366.png) | [390 px](equipamento-390.png) |
| Telefone e confirmação | [1366 px](envio-1366.png) | [390 px](envio-390.png) |
| Configurações → Comunicações → Modelos de mensagens | [1440 px](modelos-1440.png) | [390 px](modelos-390.png) |
| Editor do aviso de certificado | [1440 px](modelo-certificado-1440.png) | [390 px](modelo-certificado-390.png) |

## Comportamento conferido

- **AC17 · RN-VEN-001 a 008 e RN-QR-004.** O campo opcional preserva a data da revisão em Ver acervo. Datas inválidas são rejeitadas. O registro não substitui a próxima intervenção por equipamento e serviço, não aciona lembretes e não altera o PDF ou sua autenticidade.
- **AC18.** Salvar e selecionar o equipamento mantém o cliente, o PDF, o QR e a próxima calibração. O equipamento salvo é permanente.
- **AC19 · RN-POR-005.** E-mail e WhatsApp começam desmarcados. A primeira importação permite escolher destinatários por canal. A entrega exige autorização e disponibilidade no portal. O WhatsApp usa Chait verificado, conta ativa e telefone confirmado. A fila revalida o destino. A ativação da conta continua por e-mail. Acrescentar revisões não dispara avisos.
- **AC20 · RN-COM-02 e 03.** Um corpo por empresa e evento, com assunto exclusivo do e-mail. O aviso usa o link de entrada no portal, sem PDF anexo. A solicitação guarda a versão. No teste, a equipe restaurou o padrão antes de processar a fila e os dois canais ainda usaram o texto escolhido. Propostas antigas com textos divergentes mantêm as respectivas versões por canal até a escolha do texto comum.

## Acesso

| Categoria em Perfis | Ação e permissão reutilizada |
|---|---|
| Certificados | Importação e entrega inicial com `certificates.import_existing`. Gestão posterior da entrega com `certificates.publish`. |
| Cadastros | Criar equipamento exige também `assets.manage`. Permanecem as regras de gestão de acesso do cliente para convites. |
| Configurações da empresa | Editar e restaurar os dois modelos com `message_templates.manage`. Integrações e política de edição pontual de propostas com `company.manage`. |

## Verificações

PHP 8.5.1, MySQL local e Chrome. As migrations 235904 e 235905 foram aplicadas em desenvolvimento local e teste. Nenhum dado de cliente foi importado. A regressão em uma única execução passou com **96 testes e 1.673 asserções**. A execução serial evitou a disputa de recursos observada em rodadas paralelas. Os testes específicos de concorrência do acervo continuaram ativos.

```sh
TEST_TOKEN=sendtemplates PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" PUPPETEER_EXECUTABLE_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" php -d memory_limit=1G vendor/bin/phpunit --colors=never \
  tests/Unit/PermissionGroupsTest.php \
  tests/Feature/Integrations/MessageTemplatesTest.php \
  tests/Feature/Integrations/IntegrationSettingsTest.php \
  tests/Feature/Proposals/ProposalSharingTest.php \
  tests/Feature/Certificates/ArchivePortalTest.php \
  tests/Feature/Certificates/ArchiveImportDrawerTest.php \
  tests/Feature/Certificates/ImportExistingCertificateTest.php \
  tests/Feature/Certificates/ArchiveConcurrencyTest.php \
  tests/Feature/Numbering/ArchiveNumbersTest.php \
  tests/Feature/Filament/RegistrationActionsTest.php \
  tests/Feature/Certificates/CertificateDraftTest.php \
  tests/Feature/Authorization/ActingModeTest.php \
  --filter 'PermissionGroupsTest|MessageTemplatesTest|IntegrationSettingsTest|ProposalSharingTest|Archive|ImportExistingCertificateTest|RegistrationActionsTest|test_portal_'
```

- A rodada com `ARCHIVE_SCREENSHOTS=1` em `ArchiveImportDrawerTest` incluiu o Chrome com 5 testes e 169 asserções. A captura de modelos usou `SEND_INTEGRATION_SCREENSHOTS` no teste de navegador de `IntegrationSettingsTest` com 73 asserções. Não somar essas rodadas à regressão.
- `composer validate`, `composer check-platform-reqs --lock`, Pint nos arquivos PHP alterados, `node --check` nos dois testes de navegador e `npm run build` passaram.
- Chrome com dados fictícios, teclado, cancelamento, Escape e navegação lenta em Comunicações. SMTP e Chait simulados nos testes de entrega. Sem disparos externos. Homologar as integrações e a recepção com contas de teste autorizadas antes do uso oficial.
