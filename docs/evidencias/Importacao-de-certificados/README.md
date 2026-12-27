# Importação de certificados já emitidos · 24/12/2026

[PRD e critérios de aceite](../../modulos/certificados/SEND-PRD-Importacao-de-Certificados-v1.0.md) · [Estado local](../../planejamento/estado-atual.md)

[Cadastro de unidade e contato durante a importação · 26/12/2026](cadastros/README.md)

## Operação

1. Em **Numeração de documentos**, configure a série compartilhada ou as séries por classificação. O primeiro contador livre precisa superar todas as reservas anteriores, inclusive as canceladas. Para iniciar em 5001, informe 5001. O limite histórico será 5000. No reinício anual, use **Ajustar contador** para definir o próximo número apenas no período atual e conserve o inicial dos anos seguintes. O ajuste pede motivo e permite corrigir o limite sem reduzir a sequência em uso.
2. Em **Equipe e permissões → Perfis → Certificados**, atribua **Importar certificados já emitidos** apenas aos operadores autorizados. A chave `certificates.import_existing` permite registrar originais, definir os acessos iniciais, solicitar o envio inicial e vincular equipamento. O cadastro rápido e a gestão de contatos continuam com `customers.manage`. Ações posteriores de acesso e envio usam `certificates.publish`. A configuração exige `numbering.manage`.
3. Em **Certificados → Importar certificado existente**, selecione o cliente e confira número, revisão, data e classificação contra o PDF. Comece pela revisão vigente. Confira a disponibilidade e os destinatários antes de importar. O portal continua limitado às empresas de demonstração autorizadas. Fora desse contexto a importação fica retida.
4. Filtre por **Acervo importado** e use **Ver acervo** para consultar os originais e a autoria. Uma revisão inferior vai ao histórico. Uma superior substitui a vigente sem restaurar concessões nem enviar novos e-mails. O vínculo posterior de equipamento preserva o PDF. O acervo fica fora dos indicadores de emissão interna da Visão geral.

A identificação completa é única por empresa e tipo. Prefixo, sufixo e ano configurados delimitam o contador, mesmo com diferença de preenchimento por zeros. O ano impresso determina o período de uma sequência anual. Consideramos encerrado o ano anterior sem contador do SEND, sujeito à unicidade. Para formato externo não reconhecido, o contador fica nulo. A série deve estar cadastrada. Havendo mais de uma opção compatível, o operador escolhe a série. A ação não modifica contadores.

## Verificações locais

| Critérios | Evidência automatizada |
|---|---|
| AC01, AC02, AC06, AC09 e AC13 | [Domínio](../../../tests/Feature/Certificates/ImportExistingCertificateTest.php) e [painel](../../../tests/Feature/Certificates/ArchiveImportDrawerTest.php). Sem OS, vínculo posterior, revisão 02 → 01 → 03, duplicidade, erro de gravação, isolamento de cliente e permissão. |
| AC03–AC05 | [Numeração](../../../tests/Feature/Numbering/ArchiveNumbersTest.php). Contador 5001, reserva abandonada, avanço para 5300, duas séries, prefixos e ano anterior. |
| AC07 | [Concorrência](../../../tests/Feature/Certificates/ArchiveConcurrencyTest.php). Dois processos MySQL tentam o mesmo registro. Restam um número, um arquivo e uma revisão vigente. |
| AC08, AC10–AC12 | [Portal](../../../tests/Feature/Certificates/ArchivePortalTest.php). Comparação de bytes, contatos restritos e totais, retenção, convite explícito, revogação, ZIP anterior e isolamento entre empresas. O caso AC08 usa assinatura digital fictícia. |

[Lista desktop](lista-1366.png) · [Painel desktop](painel-1366.png) · [Lista celular](lista-390.png) · [Painel celular](painel-390.png)

Chrome com dados fictícios e requisições atendidas pelo teste. Em ambas as larguras, o teste verificou o fechamento sem edição, a preservação do número por Escape e Continuar editando e o descarte confirmado. A verificação do painel usa eventos simulados de seleção e remoção para conferir a prévia local. O envio de um arquivo FPDF foi feito pelo teste Livewire. Não houve envio externo de e-mail.

## Execução de 24/12/2026

PHP 8.5.1 CLI do Herd e MySQL 8.4 isolado em `send_test`. Migrations aplicadas apenas nessa base. `php -m`, `composer validate`, `composer check-platform-reqs --lock`, Pint nos 36 arquivos PHP da entrega, `git diff --check` e `npm run build` concluídos. Para reproduzir, configure `PDF_CHROME_PATH` e `PUPPETEER_EXECUTABLE_PATH` para o Chrome local. Execute as suítes em sequência para evitar bloqueios entre os testes.

```sh
ARCHIVE_SCREENSHOTS=1 php -d memory_limit=1G vendor/bin/phpunit tests/Unit/PermissionGroupsTest.php tests/Feature/Authorization tests/Feature/Numbering tests/Feature/Certificates tests/Feature/Customers/PortalIdentityTest.php tests/Feature/Customers/PortalClaimConcurrencyTest.php
```

Regressão com 121 testes e 2.297 asserções aprovados, incluindo proteção da numeração de documentos internos publicados e cancelados. Após o ajuste do resumo de acessos, a inclusão do PDF assinado e a ampliação do teste de descarte, os testes específicos foram repetidos com sucesso, 14 testes e 143 asserções. Os totais se sobrepõem.

```sh
ARCHIVE_SCREENSHOTS=1 php -d memory_limit=1G vendor/bin/phpunit tests/Feature/Certificates/ArchivePortalTest.php tests/Feature/Certificates/ArchiveImportDrawerTest.php tests/Feature/Certificates/ImportExistingCertificateTest.php tests/Feature/Certificates/ArchiveConcurrencyTest.php tests/Feature/Numbering/ArchiveNumbersTest.php
```

## Limites de homologação

O validador admite PDFs compatíveis com FPDI de até 10 MiB e 100 páginas. Recusa conteúdo ativo detectado, arquivos protegidos ou ilegíveis. O [PDF fictício assinado](../../../tests/Fixtures/documents/archive-signed-test.pdf) contém um certificado de demonstração com assinatura destacada e certificado digital autoassinado efêmero. O comando `pdfsig -nocert -no-ocsp` indicou assinatura válida sobre o documento inteiro, sem verificar a confiança no emissor. O teste do portal compara os bytes entregues e o SHA-256 `76eafab3e76a17da3af51ad0a4b774bf3c9e8f7166756fcac602a3f87aff9f7b`. A equipe ainda precisa conferir originais assinados representativos, suas assinaturas no leitor adotado e as séries efetivas da SEND. O sistema não certifica a assinatura anterior, não insere QR e não altera o PDF. Nenhum dado real foi importado.

## Submenu de Certificados

Em 24/12/2026, [CertificateNavigationTest](../../../tests/Feature/Certificates/CertificateNavigationTest.php), ArchiveImportDrawerTest e os dois casos test_draft_queue de CertificateDraftTest passaram no send_test com Chrome local, 6 testes e 175 asserções. Verificados os links para a lista e a fila nas duas páginas, a ausência do link de elaboração para quem só importa e a recusa HTTP 403 na rota da fila. Pint passou nos quatro arquivos PHP da mudança. Sem novas permissões ou mudanças de banco.

## Filtro de cliente e acesso em lote

Em 24/12/2026, ArchivePortalTest, CertificateDraftTest e ProposalSharingTest com filtro `portal_|ArchivePortalTest|chait|overview_groups` passaram no MySQL de testes (13 testes, 501 asserções). Em AC24, o teste verificou o aviso de mistura de clientes, a filtragem por cliente, os dois estados do portal na coluna Situação e a concessão em lote preservando retenção e isolamento do outro cliente. Permissão mantida em Certificados, `certificates.publish`.

ArchiveImportDrawerTest com `ARCHIVE_SCREENSHOTS=1` passou (2 testes, 52 asserções). O Chrome abriu o painel de filtros e fechou com Escape em [1366 px](filtros-1366.png) e [390 px](filtros-390.png). O teste usou registros fictícios. Pint e build passaram.
