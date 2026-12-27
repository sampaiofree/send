# Importação de PDFs com índice comprimido

**26/12/2026 · RF-09, RN-CER-013 e AC23–AC24.** [Requisito](../../../modulos/certificados/SEND-PRD-Importacao-de-Certificados-v1.0.md) · [Guia de deploy](../../../planejamento/deploy-pdf.md#leitor-do-acervo) · [Computador](importacao-1366.png) · [Celular](importacao-390.png)

## Resultado local

- A autorização permanece em **Certificados**, com `certificates.import_existing`. Não há nova permissão ou migration. O [painel](../../../../app/Filament/Support/ArchiveImport.php) mantém o campo de arquivo original. O teste Livewire substituiu uma amostra truncada pela [amostra PDF 1.7](../../../../tests/Fixtures/documents/archive-compressed.pdf) e conferiu reserva, dados, hash e bytes gravados.
- O [leitor](../../../../app/Services/Documents/ArchivePdfReader.php) usa qpdf com prazo de 10 segundos, sem tentar reparar a estrutura. O [validador](../../../../app/Services/Documents/PdfValidator.php) verifica os recursos do original e da cópia expandida em memória. O arquivo temporário não é usado como PDF oficial. O teste de navegador comparou os bytes da prévia local com a amostra, em larguras de 1366 e 390 pixels.
- Os testes validaram o índice comprimido, o índice híbrido, os nomes escapados, a rejeição de índice inválido, conteúdo proibido dentro de objetos comprimidos, página vazia, mais de 100 páginas, criptografia e saída expandida acima de 20 MiB. Em caso de leitor ausente, a revisão anterior e o QR são preservados para nova tentativa. A emissão técnica mantém as restrições anteriores.
- O [teste da documentação de deploy](../../../planejamento/deploy-pdf.md#teste-do-leitor-do-acervo) retornou `Acervo OK · PDF com índice comprimido` no terminal. PHP 8.5.1, MySQL 8.4 local e qpdf 12.4.2. Versão e extensões consultadas também com `php85-fpm -v` e `php85-fpm -m` no Herd.

## Comandos e limites

O primeiro comando passou com 76 testes e 889 asserções. O segundo passou com 5 testes e 239 asserções, incluindo Chrome em computador e celular.

```sh
TEST_TOKEN=sendtemplates PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" PUPPETEER_EXECUTABLE_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" php -d memory_limit=1G vendor/bin/phpunit --colors=never \
  tests/Feature/Documents/ArchivePdfReaderTest.php \
  tests/Feature/Documents/ArchivePdfValidationTest.php \
  tests/Feature/Documents/DocumentServicesTest.php \
  tests/Feature/Certificates/ImportExistingCertificateTest.php \
  tests/Feature/Certificates/ArchiveConcurrencyTest.php \
  tests/Feature/Certificates/ArchivePortalTest.php \
  tests/Feature/Numbering/ArchiveNumbersTest.php \
  tests/Feature/Certificates/CertificateDraftTest.php \
  tests/Feature/Authorization/ActingModeTest.php \
  --filter 'Archive|DocumentServicesTest|ImportExistingCertificateTest|test_portal_|test_imported_'
ARCHIVE_SCREENSHOTS=pdf TEST_TOKEN=sendtemplates PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" PUPPETEER_EXECUTABLE_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" php -d memory_limit=1G vendor/bin/phpunit --colors=never tests/Feature/Certificates/ArchiveImportDrawerTest.php
```

`composer validate`, `composer check-platform-reqs --lock`, Pint nos arquivos PHP da entrega, `node --check tests/Browser/archive-import.cjs`, `npm run build` e `git diff --check` passaram. O fluxo de CI passou a instalar qpdf. A execução remota, o PHP-FPM do servidor e o ensaio com o documento que originou o relato ainda não foram verificados. Os testes utilizaram arquivos fictícios. Não houve conferência da autenticidade de assinaturas, envio externo ou deploy.
