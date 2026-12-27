# Meus certificados

26/12/2026 · POR-03 e POR-04 · RF-13 · RN-POR-001 a RN-POR-005 · [Portal multiusuário, AC19 a AC23 e AC27](../../../modulos/portal/SEND-PRD-Portal-do-Cliente-Multiusuario-v1.0.md).

## Capturas locais com dados fictícios

| Situação | Computador | Celular |
|---|---|---|
| Lista inicial | [Tabela](certificados-1366.png) | [Cartões](certificados-390.png) |
| Seleção da página | [Filtros e ZIP](selecao-1366.png) | [Barra do ZIP ao final da lista](selecao-390.png) |
| Busca sem resultados | [Computador](busca-1366.png) | [Celular](busca-390.png) |
| Período invertido | [Computador](periodo-1366.png) | [Celular](periodo-390.png) |

## Decisões de interface

A busca e a tabela ficam na mesma área. O cabeçalho mostra a prestadora e a consulta identifica o cliente e o total filtrado. Cada revisão tem uma única caixa de seleção. Marcar uma ou mais linhas revela a contagem, os limites de 15 certificados e 20 MiB e a ação de baixar o ZIP. Trocar de página mantém a pesquisa e inicia outra seleção.

O número e **Visualizar** solicitam o PDF autenticado em nova aba. **Baixar PDF** solicita o mesmo conteúdo como anexo. A página não carrega prévias automáticas. O aviso de rodapé distingue a consulta no portal da validade técnica dos documentos de demonstração.

O [controller](../../../../app/Http/Controllers/PortalCertificateController.php) aceita início ou fim isolados e intervalos de um dia. Um intervalo invertido ou formato inválido retorna a própria consulta com HTTP 422, mensagens junto aos campos e sem consultar arquivos. A tela diferencia filtros sem resultado de uma conta sem documentos disponíveis.

O servidor continua exigindo o vínculo do portal, o cliente selecionado, o escopo do contato e a revisão vigente disponível. Nenhuma alteração de banco, políticas ou permissões internas. As categorias Cadastros e Certificados continuam responsáveis pela gestão de clientes e pela disponibilização de certificados, respectivamente.

## Validação

PHP 8.5.1 do Herd, MySQL 8.4 em `send_test`, Vite e Chrome local. O [teste de navegador](../../../../tests/Browser/portal-certificates.cjs) recebeu as respostas autenticadas da [matriz de acesso](../../../../tests/Feature/Certificates/CertificateDraftTest.php). Verificou larguras de 320, 390, 820 e 1366 px, texto longo, teclado, marcação individual e da página, dados do formulário de lote, links de visualização e download, busca vazia e erro de data. Os testes HTTP verificaram autorização, conteúdo do PDF e ZIP, revogação, substituição de revisão e isolamento. Os [testes da interface](../../../../tests/Unit/SimplifiedInterfaceTest.php) verificaram também paginação, filtros, identificadores com zeros e ausência de dados.

Passaram 16 testes e 428 asserções na rodada abaixo. Também passaram o Pint dos três arquivos PHP alterados, a validação do Composer, os requisitos de plataforma do lock, a sintaxe do teste de navegador e o build do Vite. Para repetir com o Chrome local, configurar os caminhos conforme o [README](../../../../README.md).

```sh
PORTAL_CAPTURE=1 php -d memory_limit=512M vendor/bin/phpunit \
  --filter 'test_portal_|test_restricted_full_hold_|test_cross_tenant_customer_|test_independent_invitations_|InviteActivationBrowserTest|PermissionGroupsTest' \
  tests/Feature/Certificates/CertificateDraftTest.php tests/Feature/Certificates/ArchivePortalTest.php \
  tests/Feature/Customers/PortalIdentityTest.php tests/Feature/Authorization/InviteActivationBrowserTest.php \
  tests/Unit/SimplifiedInterfaceTest.php tests/Unit/PermissionGroupsTest.php
```

A visualização pelo leitor nativo de cada dispositivo e o aceite da SEND continuam no [roteiro de homologação](../../../planejamento/homologacao.md#acervo-e-portal).
