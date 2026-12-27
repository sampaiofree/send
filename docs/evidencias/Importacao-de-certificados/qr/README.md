# QR Code antes da importação · 26/12/2026

[Critérios AC14–AC16](../../../modulos/certificados/SEND-PRD-Importacao-de-Certificados-v1.0.md#7-critérios-de-aceite) · [Painel em 1366 px](painel-1366.png) · [Painel em 390 px](painel-390.png)

Em **Certificados → Importar certificado existente**, use **Baixar QR Code** ou **Copiar link**. Se for incluir a imagem, faça isso antes de assinar. Mantenha o painel aberto enquanto prepara o PDF e importe o original na mesma tentativa. A imagem é opcional. Não modifique um documento já assinado.

**Antes de importar.** A URL representa uma tentativa e fica sem resultado público. A reserva vale por até 24 horas, enquanto o usuário mantém a sessão e o painel. Descartar encerra a tentativa. Abrir outro painel cria outro endereço. O número do certificado permanece livre até a importação válida.

**Depois de importar.** Em **Ver acervo**, cada revisão com link permite baixar o PNG novamente. O link passa a identificar essa revisão sem prazo de expiração. A consulta exibe a empresa responsável pela importação, o número, a revisão original, a emissão e a situação no acervo. O original continua privado. Importações anteriores à mudança não receberam links retroativos.

## Verificações locais

| Verificação | Evidência |
|---|---|
| Acesso | [Permissões](../../../../tests/Feature/Authorization/ActingModeTest.php) e [isolamento](../../../../tests/Feature/Certificates/ImportExistingCertificateTest.php). A reserva exige `certificates.import_existing` em **Certificados**. Somente quem abriu a tentativa pode baixar o PNG pendente. Depois da importação vale a autorização de consulta ao certificado. Nenhuma chave nova. |
| Formulário | [Livewire](../../../../tests/Feature/Certificates/ArchiveImportDrawerTest.php) e [Chrome](../../../../tests/Browser/archive-import.cjs). Cadastro rápido, validação, cancelamento, confirmação de descarte, Escape, manutenção dos dados e troca da URL ao reabrir. O teste em 1366 e 390 px baixou o PNG da rota autenticada. A API de área de transferência foi simulada para testar sucesso e cópia manual. A prévia usou eventos simulados. |
| Arquivo e consulta | [Importação](../../../../tests/Feature/Certificates/ImportExistingCertificateTest.php). Leitura do PNG, inclusão em PDF fictício com FPDF, comparação de bytes e SHA-256, revisão 0002, alteração posterior do nome da empresa, histórico, empresa desativada e resposta de reserva pendente igual à de link desconhecido. |
| Concorrência | [Dois processos](../../../../tests/Feature/Certificates/ArchiveConcurrencyTest.php) disputaram a mesma reserva para números diferentes. Apenas um registro, um PDF e uma revisão ficaram vinculados. |
| Ambiente | PHP 8.5.1 CLI do Herd, MySQL 8.4 em `send_test`, arquivos simulados e Chrome local. A [migration aditiva](../../../../database/migrations/2026_12_26_235903_create_archive_qr_reservations.php) também foi aplicada em `send_dev`. No Herd, um token fictício desconhecido retornou HTTP 404 com `no-store`, `noindex` e `no-referrer`. |

## Reprodução

Defina `PDF_CHROME_PATH` e `PUPPETEER_EXECUTABLE_PATH` com o executável do Chrome local. Execute as suítes em sequência, com o banco de testes livre.

```sh
TEST_TOKEN=archiveqr php -d memory_limit=1G vendor/bin/phpunit --colors=never tests/Unit/PermissionGroupsTest.php tests/Feature/Authorization/ActingModeTest.php tests/Feature/Authorization/OwnerAccessTest.php tests/Feature/Numbering tests/Feature/Certificates tests/Feature/Documents/DocumentServicesTest.php
TEST_TOKEN=frontqr ARCHIVE_SCREENSHOTS=1 php -d memory_limit=1G vendor/bin/phpunit --colors=never tests/Feature/Certificates/ArchiveImportDrawerTest.php
```

**Resultado.** A regressão em série passou com 125 testes e 2.450 asserções. A repetição do painel com Chrome passou com 4 testes e 107 asserções, com sobreposição. Passaram também `php -m`, `composer validate`, `composer check-platform-reqs --lock`, `vendor/bin/pint --test` nos 17 arquivos PHP, `node --check tests/Browser/archive-import.cjs`, `git diff --check` nos arquivos rastreados da entrega e `npm run build`.

Na primeira regressão, 21 casos foram interrompidos por deadlocks no MySQL compartilhado de testes. Rodadas preliminares também tiveram interferência no armazenamento simulado e uma falha intermitente no cenário sem QR. A execução final sequencial usou `TEST_TOKEN` para separar os arquivos simulados. Os erros não se repetiram. A disputa intencional entre dois processos permaneceu ativa nos testes de concorrência.

## Limites

O domínio local é `send.test`. Antes de distribuir imagens reais, homologar o domínio HTTPS de verificação, a impressão e as amostras assinadas com a SEND (PV-05 e PV-06). A base da URL vem de `DOCUMENT_VERIFICATION_URL` ou `APP_URL` e fica preservada na reserva. A conferência da imagem no PDF é manual. Nenhum certificado real foi importado.
