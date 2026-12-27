# Certificados e prova individual de etiqueta · 27/12/2026

[Especificação](../../../modulos/certificados/etiqueta-de-calibracao.md) · [Referência de 24/12](../README.md) · [PDF de prova](prova.pdf)

## Lista e prévia

Dados fictícios de testes em MySQL 8.4, PHP 8.5.1 e Chrome local. O QR do arquivo de exemplo contém a URL de uma revisão temporária da base de testes. Essa revisão deixa de existir ao fim do teste.

| Largura | Certificados | Menu da publicação nativa | Página de impressão |
|---|---|---|---|
| 390 px | [Lista](lista-390.png) | [Ações](acoes-390.png) | [Prévia](previa-390.png) |
| 820 px | [Lista](lista-820.png) | [Ações](acoes-820.png) | [Prévia](previa-820.png) |
| 1.366 px | [Lista](lista-1366.png) | [Ações](acoes-1366.png) | [Prévia](previa-1366.png) |
| 1.702 px | [Lista](lista-1702.png) | [Ações](acoes-1702.png) | [Prévia](previa-1702.png) |

## Verificações locais

- [Navegador](../../../../tests/Browser/certificate-list.cjs) com páginas reais do Filament geradas em teste. Verifica largura da página e da tabela, legibilidade do número e cliente, menu de acervo sem etiqueta, acionamento por Enter, retorno de foco com Escape, navegação por seta e prévia proporcional.
- [Integração](../../../../tests/Feature/Certificates/ChecksCalibrationLabel.php) com autorização por perfil, proprietário total e restrito, empresa diferente, acesso sem consulta, revisão em elaboração, cancelamento, cronologia ambígua e alteração das dimensões depois da prévia. Confere auditoria sem token, reimpressão e preservação dos bytes do certificado oficial.
- O [teste acreditado](../../../../tests/Feature/Certificates/CertificateDraftTest.php) gera a prova sem arte de acreditação e sem prazo definido. O outro cenário gera e lê um QR em PDF com prazo diferente de um ano. O campo Nº do Instrumento permanece vazio com ou sem TAG.
- Uma página de 156 × 84,96 pontos no PDF de prova, correspondente a aproximadamente 55 × 30 mm. Poppler e ZXing verificaram texto e endereço do QR após rasterização em 450 dpi.
- Catálogo local atualizado por `php artisan db:seed --class=PermissionSeeder`. A chave `certificates.print_label` fica em **Certificados**. A inclusão de chaves não altera os perfis existentes.
- PHP CLI e binário FPM do Herd na série 8.5.1, GD e FreeType presentes. Composer, Pint, build Vite e `PermissionGroupsTest` aprovados. Testes de banco executados somente em `send_test` com Chrome do sistema. Para reproduzir a verificação com captura, definir os caminhos de Chrome conforme o README, executar `npm run build` e depois `LABEL_SCREENSHOTS=1 php -d memory_limit=512M vendor/bin/phpunit --filter 'calibration_label|reference_accredited' tests/Feature/Certificates/CertificateDraftTest.php`. Manter o build estável durante o teste de navegador.

## Resultado das execuções

Em 27/12, a execução ampliada de Certificados, acervo, RBAC e auditoria usou `php -d memory_limit=512M vendor/bin/phpunit` após atingir o limite padrão de 128 MB. Passaram 119 de 120 testes. A lista foi carregada sem CSS em uma execução durante a troca dos arquivos compilados. Com o build estável, passaram os 10 testes direcionados de etiqueta, modelo acreditado, navegação, portal em lote e perfis (353 asserções). A verificação final do navegador com capturas e retorno de foco passou com 16 asserções do PHPUnit e as verificações do Puppeteer. A execução ampliada não foi repetida por inteiro.

## Pendências

Conferir mídia, margens e impressão em tamanho real, leitura em celular no instrumento, domínio de consulta e arte autorizada. A confirmação do cliente sobre o número do instrumento continua pendente. As provas geradas aqui não têm validade técnica.
