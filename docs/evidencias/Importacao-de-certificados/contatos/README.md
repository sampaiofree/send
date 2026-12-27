# Acervo · contatos, consentimento para WhatsApp e erros de PDF

Verificação local de 26/12/2026. [AC09 e AC19 a AC22](../../../modulos/certificados/SEND-PRD-Importacao-de-Certificados-v1.0.md) · [RN-POR-001, 002 e 007](../../../produto/BRD_2.md#12-portal-do-cliente-rf-13)

## Telas com dados fictícios

| Fluxo | Computador | Celular |
|---|---|---|
| Contato sem conta ativada e contato sem telefone | [1366 px](primeiro-acesso-1366.png) | [390 px](primeiro-acesso-390.png) |
| Seleção automática, dois números e confirmação | [1366 px](envio-1366.png) | [390 px](envio-390.png) |
| Modelo de aviso e primeiro acesso | [1440 px](modelo-certificado-1440.png) | [390 px](modelo-certificado-390.png) |

## Revisão da implementação

- **Importação.** Em [ArchiveImport](../../../../app/Filament/Support/ArchiveImport.php), selecionar os contatos uma vez. O e-mail usa o endereço de cada pessoa selecionada. WhatsApp seleciona o primeiro telefone válido e permite marcar outros da mesma pessoa. A tela mostra os destinos e os motivos de indisponibilidade. Uma mudança na seleção exige reconfirmar os números.
- **Acesso.** [CertificateAccess](../../../../app/Actions/Portal/CertificateAccess.php) confere a seleção na empresa e no cliente. O acesso total continua independente dos avisos. [CertificateWhatsApp](../../../../app/Services/Portal/CertificateWhatsApp.php) permite avisar antes da ativação mediante confirmação do consentimento. Suspensão, revogação, retenção, troca de telefone ou integração inválida impedem entregas indevidas.
- **Envio.** [SendCertificate](../../../../app/Actions/Portal/SendCertificate.php) registra a confirmação do operador em auditoria. [DeliverCertificate](../../../../app/Jobs/DeliverCertificate.php) revalida cada entrega. O aviso por WhatsApp contém o endereço de login. Não envia PDF, credencial ou convite. A ativação segue por e-mail quando solicitada. A migração [235906](../../../../database/migrations/2026_12_26_235906_allow_multiple_archive_phones.php) distingue telefones na importação inicial e impede repetição do mesmo número e de e-mail na operação. Aplicada em desenvolvimento e teste locais.
- **Permissões.** Em Certificados, `certificates.import_existing` permite solicitar a entrega inicial e `certificates.publish` controla envios posteriores. Em Cadastros, `customers.manage` continua protegendo o convite para ativar um acesso total. Em Configurações da empresa, `message_templates.manage` protege os modelos. Nenhuma permissão nova.
- **PDF.** [PdfValidator](../../../../app/Services/Documents/PdfValidator.php) apresenta mensagens específicas para formato inválido, fim de arquivo ausente, limite de páginas, criptografia, índice comprimido, ações automáticas, anexos e outros recursos bloqueados. Informa a página quando localizada. Um erro sem causa determinada informa a etapa de leitura. O acervo aceita o PDF assinado compatível sem modificá-lo. O formulário mantém a reserva do QR quando o usuário substitui um PDF rejeitado.

## Validação

PHP 8.5.1, MySQL 8.4 e Chrome. Execuções sequenciais. O primeiro comando passou com 70 testes e 896 asserções. O segundo passou com 5 testes e 227 asserções. O terceiro passou com 1 teste e 74 asserções.

```sh
TEST_TOKEN=sendtemplates PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" PUPPETEER_EXECUTABLE_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" php -d memory_limit=1G vendor/bin/phpunit --colors=never \
  tests/Feature/Documents/ArchivePdfValidationTest.php \
  tests/Feature/Certificates/ArchivePortalTest.php \
  tests/Feature/Documents/DocumentServicesTest.php \
  tests/Feature/Certificates/ImportExistingCertificateTest.php \
  tests/Feature/Certificates/ArchiveConcurrencyTest.php \
  tests/Feature/Numbering/ArchiveNumbersTest.php \
  tests/Feature/Certificates/CertificateDraftTest.php \
  tests/Feature/Integrations/MessageTemplatesTest.php \
  tests/Feature/Authorization/ActingModeTest.php \
  tests/Unit/PermissionGroupsTest.php \
  --filter 'Archive|DocumentServicesTest|ImportExistingCertificateTest|test_portal_|test_imported_|PermissionGroupsTest|MessageTemplatesTest'
ARCHIVE_SCREENSHOTS=1 TEST_TOKEN=sendtemplates PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" PUPPETEER_EXECUTABLE_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" php -d memory_limit=1G vendor/bin/phpunit --colors=never tests/Feature/Certificates/ArchiveImportDrawerTest.php
SEND_INTEGRATION_SCREENSHOTS="$(mktemp -d)" TEST_TOKEN=sendtemplates PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" PUPPETEER_EXECUTABLE_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" php -d memory_limit=1G vendor/bin/phpunit --colors=never tests/Feature/Integrations/IntegrationSettingsTest.php --filter test_browser_drawer_desktop_mobile_keyboard_and_slow_navigation
```

Pint nos arquivos PHP alterados, `node --check tests/Browser/archive-import.cjs`, `composer validate`, `composer check-platform-reqs --lock`, `npm run build` e `git diff --check` passaram. Testes com transporte simulado, incluindo o cenário de WhatsApp sem conta e com convite de e-mail pendente. Nenhum disparo externo. A recepção por SMTP e Chait reais precisa de homologação. O arquivo que motivou o relato não foi anexado, então os diagnósticos foram verificados com amostras fictícias.
