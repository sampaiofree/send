# Evidências por área

[Coordenador da OS](DEV-014/coordenador.md) · [Abertura da OS pelo laboratório](DEV-031/abertura-os.md) · [Aceite obrigatório para OS](DEV-031/aceite-obrigatorio.md) · [Atendimento](DEV-ATD/README.md) · [Cadastros e duplicidade](Cadastros/README.md) · [Preços, proposta e OS](Precos-por-classificacao/README.md) · [Revisão por perfil](UX-por-perfil/README.md)

[Índice](../README.md) · [Estado atual](../planejamento/estado-atual.md) · [Pendências](../planejamento/pendencias.md)

Os relatórios registram os testes, imagens e limitações de cada entrega. Os resultados têm a data e o ambiente da execução original. As pastas mantêm seus identificadores para preservar referências em testes e documentação. Para validar o piloto, consultar o [roteiro DEV-043](DEV-043/README.md).

[Ordem de serviço na ficha · 23/12/2026](DEV-ATD/README.md#ordem-de-serviço-na-ficha) · [Planejamento e análise crítica da OS](DEV-ATD/README.md#planejamento-e-análise-crítica-da-os) · [Local previsto por item](DEV-ATD/README.md#local-previsto-por-item-na-os) · [Detalhes do item](DEV-ATD/README.md#detalhes-do-item)

[DEV-ATD · Atendimento centralizado, transição e testes](DEV-ATD/README.md) · [Iniciar proposta](DEV-ATD/README.md#iniciar-proposta) · [Analisado criticamente por](DEV-ATD/README.md#nome-na-proposta) · [Edição comercial por aba](DEV-ATD/README.md#edição-comercial-por-aba) · [Consulta do cliente](DEV-ATD/README.md#consulta-do-cliente-no-atendimento) · [Status por etapa](DEV-ATD/README.md#status-por-etapa) · [Novo atendimento](DEV-ATD/README.md#novo-atendimento) · [Cadastro separado de cliente e contato](DEV-009/README.md#cliente-e-contato-em-painéis-separados) · [Solicitante obrigatório](DEV-ATD/README.md#solicitante-na-abertura)

## Inscrição estadual e site da empresa

**23/12/2026 · RF-01, CFG-03, RN-TEN-005.** Os dois campos são opcionais em **Identidade e contato** e no cadastro da plataforma. A edição empresarial continua protegida por `company.manage` em **Configurações da empresa**. Na plataforma, permanecem as autorizações de criação e edição da empresa. As migrations 000107 a 000109 foram aplicadas em `send_dev` e na base de testes.

No Chrome local, um teste temporário com dados fictícios verificou a navegação com Tab, o salvamento e a reabertura do formulário em [desktop](Empresa/inscricao-estadual.png) e [celular](Empresa/inscricao-estadual-celular.png). A inscrição preservou os zeros e a pontuação. O site recebeu HTTPS quando digitado sem protocolo e ficou restrito ao cadastro.

A [folha comercial e o PDF](../../tests/Feature/Proposals/ProposalSheetTest.php), a [OS](../../tests/Feature/Proposals/CommercialIntegrationTest.php) e os [certificados nativos de manômetro](../../tests/Feature/Certificates/CertificateDraftTest.php) usam a inscrição registrada na revisão. Sem valor, os modelos novos omitem também o rótulo. As versões anteriores continuam disponíveis. A validação é local e o aceite dos modelos pela SEND continua pendente.

No PHP 8.5.1 e MySQL 8.4 de testes, `vendor/bin/phpunit` concluiu **40 testes e 1.085 asserções**. A execução conjunta atingiu o limite de 128 MB e a conferência foi repetida em três grupos, mantendo esse limite.

| Escopo | Testes | Asserções |
|---|---:|---:|
| Campos de Empresa em `FeedbackTest`, `PlatformAdministrationTest`, `PermissionGroupsTest`, `ProposalSheetTest` e `ProposalIssuanceTest` | 27 | 573 |
| Folhas de proposta e OS, numeração compartilhada e manômetro identificado em `CommercialIntegrationTest` | 9 | 386 |
| Versões, classificação, local de execução e preservação da publicação em `CertificateDraftTest` | 4 | 126 |

Também passaram `vendor/bin/pint --test` nos arquivos PHP alterados, `npm run build` e `git diff --check`. A consulta `php artisan migrate:status --pending` confirmou que não há migrations pendentes na base local de desenvolvimento.

## Logotipo da empresa

**23/12/2026 · RF-01, RF-16, CFG-03 e RN-TEN-005.** Em **Configurações → Empresa**, a seção **Identidade e contato** concentra a prévia, a troca e o download. A permissão `company.manage` permanece na categoria **Configurações da empresa**. O vínculo ativo permite ver a miniatura na navegação.

No Chrome local, um teste temporário com empresa fictícia abriu o painel pelo teclado, enviou a imagem de demonstração e confirmou a atualização da prévia e das miniaturas com o nome fantasia ainda em edição. Foram verificadas larguras de 1366, 390 e 320 px, sem rolagem horizontal. A imagem de demonstração foi usada apenas no armazenamento de testes.

[Sem logotipo](Empresa/sem-logotipo.png) · [Prévia no envio](Empresa/envio.png) · [Barra superior](Empresa/barra-superior.png) · [Seletor lateral](Empresa/seletor-lateral.png) · [Celular](Empresa/celular.png) · [Tema escuro](Empresa/tema-escuro.png)

No PHP 8.5.1 com MySQL de testes, o PHPUnit passou com 26 testes e 283 asserções em `PrivateFilesTest`, `FeedbackTest`, `ShellAccessTest`, `PermissionGroupsTest` e no caso `test_multi_page_pdf_embeds_logo_and_protects_original_bytes_after_brand_change` de `ProposalIssuanceTest`. A cobertura inclui isolamento, envio e download negados, imagem inválida ou corrompida, troca do logotipo, descarte em navegação lenta e preservação do PDF emitido. Também passaram `composer validate`, `composer check-platform-reqs --lock`, Pint nos quatro arquivos PHP da mudança, `npm run build` e `git diff --check`.

## Nome da empresa na lateral

**23/12/2026 · RF-16.** O seletor limita o nome da empresa ativa ao espaço entre a miniatura e a seta. O texto completo permanece no botão. O ajuste é visual e preserva a identificação nos documentos e no cadastro.

No Chrome local, um cenário com dois vínculos e logotipo fictício verificou a altura de uma linha, o alinhamento da imagem e da seta e a abertura do seletor pelo teclado. Capturas de [nome longo no desktop](Empresa/nome-longo.png), [nome longo no celular](Empresa/nome-longo-celular.png) e [nome curto no celular](Empresa/nome-curto-celular.png).

O [teste de navegador](../../tests/Browser/theme.cjs) passou em 1440 e 390 px. O comando `vendor/bin/phpunit tests/Feature/Filament/ShellAccessTest.php tests/Unit/PermissionGroupsTest.php` concluiu 10 testes com 90 asserções. Também passaram Pint, `node --check tests/Browser/theme.cjs`, `npm run build` e `git diff --check`.

## Menu da empresa

**23/12/2026 · RF-16.** O [teste de navegação](../../tests/Feature/Filament/ShellAccessTest.php) verificou que a visão geral de uma empresa de demonstração autorizada mantém Configurações e omite o grupo Homologação visual e seus três links. O acesso direto às páginas de exemplo continua sujeito ao ambiente, à empresa e às permissões do vínculo ativo. No PHP 8.5.1 com MySQL de testes e Chrome local, `vendor/bin/phpunit tests/Feature/Filament/ShellAccessTest.php tests/Unit/PermissionGroupsTest.php` passou com 10 testes e 90 asserções. Pint, build e `git diff --check` também passaram.

## Plataforma, acesso e provas técnicas

- [Temas dos painéis empresarial e administrativo](Temas/README.md)
- [DEV-005 · Evidências de homologação visual — DEV-005](DEV-005/README.md)
- [DEV-006 · Evidências DEV-006 — administração SaaS e configurações](DEV-006/README.md)
- [DEV-007 — Auditoria e armazenamento privado](DEV-007.md)
- [DEV-008 — Prova técnica de PDF e QR Code](DEV-008.md)
- [Proprietário, perfis e modo de atuação](Equipe-e-perfis/README.md)

## Cadastros, locais e numeração

- [Busca e prevenção de duplicidade em quatro cadastros](Cadastros/README.md)

- [DEV-009 — Cadastro de clientes, contatos e endereços](DEV-009/README.md)
- [DEV-010 — Tipos e schemas técnicos versionados](DEV-010/README.md)
- [DEV-011 — Equipamentos e instrumentos](DEV-011/README.md)
- [DEV-011-Ajustes · DEV-011 — Ajustes após homologação](DEV-011-Ajustes/README.md)
- [DEV-012 — Catálogo de serviços](DEV-012/README.md)
- [Periodicidade do serviço e confirmação na execução](DEV-018/README.md#periodicidade-do-serviço-e-confirmação-na-execução)
- [DEV-013 — Numeração transacional e configuração](DEV-013/README.md)
- [DEV-046-050 · DEV-046–050 — instalações, setores e localização](DEV-046-050/README.md)

## Comercial, custódia e operação

- [DEV-014 — Ordem de serviço direta e revisão 00](DEV-014/README.md)
- [DEV-015 — Central da OS e visita técnica](DEV-015/README.md)
- [DEV-016 — Execução por equipamento e serviço](DEV-016/README.md)
- [DEV-017 — Recebimento e custódia de equipamentos](DEV-017/README.md)
- [DEV-018 — Próxima intervenção](DEV-018/README.md)
- [DEV-018-Ajustes · DEV-018 — Ajuste visual de próximas intervenções](DEV-018-Ajustes/README.md)
- [DEV-025 — Comparação planejado × executado](DEV-025/README.md)
- [DEV-026 — Conciliação e evidências](DEV-026/README.md)
- [DEV-027 — Revisão da ordem de serviço e histórico](DEV-027/README.md)
- [DEV-028 — Liberação parcial e encerramento da OS](DEV-028/README.md)
- [DEV-029 — Propostas e itens](DEV-029/README.md)
- [DEV-029A — Solicitação do Cliente](DEV-029A/README.md)
- [DEV-029A.1 — Instruções técnicas da solicitação à execução](DEV-029A.1/README.md)
- [DEV-029A.2 — Campos do equipamento na solicitação do cliente](DEV-029A.2/README.md)
- [DEV-030 — PDFs comerciais e revisões](DEV-030/README.md)
- [DEV-031 — Aprovação e conversão em ordem de serviço](DEV-031/README.md)
- [Localização do equipamento na proposta](Localizacao-na-proposta/README.md)
- [Proposta única e responsabilidades na OS](Proposta-unica/README.md)
- [Recebimento na solicitação e criação da OS após o aceite](Recebimento-na-solicitacao/README.md)

## Certificados, prazos e portal

- [DEV-019 — Elaboração de certificado de manômetro](DEV-019/README.md)
- [DEV-020 — Conferência e aprovação técnica](DEV-020/README.md)
- [DEV-021 — Geração e publicação segura](DEV-021/README.md)
- [DEV-022 — Página pública de verificação](DEV-022/README.md)
- [DEV-023 — Conta e portal do cliente](DEV-023/README.md)
- [DEV-032 — Modelos nativos de certificados de manômetro](DEV-032/README.md)
- [DEV-033 — Importação de PDFs externos](DEV-033/README.md)
- [DEV-034 — Revisão e substituição de documentos](DEV-034/README.md)
- [DEV-035 — Cancelamento documental](DEV-035/README.md)
- [DEV-036 — Portal completo](DEV-036/README.md)
- [DEV-037 — Download em lote](DEV-037/README.md)
- [DEV-038 — Consulta de vencimentos](DEV-038/README.md)

## Integrações e comunicação

- [DEV-INT-01 · Comunicações, integrações e fila de envios](DEV-INT-01/README.md)
- [DEV-INT-02 · Envio manual de propostas](DEV-INT-02/README.md)

## Interface e experiência de uso

- [DEV-024 — Jornada integrada e revisão de UX](DEV-024/README.md)
- [DEV-039 — Visão geral e auditoria](DEV-039/README.md)
- [DEV-039.1 — Visão geral e filas de trabalho](DEV-039.1/README.md)
- [DEV-040 — Revisão funcional e visual transversal](DEV-040/README.md)
- [Padronização global de alertas e feedback visual](Feedback-Global/README.md)
- [SEND · Homologação da UX 2.1](UX-2.1/README.md)
- [SEND · Exibição progressiva nos cadastros](UX-2.2/README.md)
- [UX 2.3 · Itens de Solicitações](UX-2.3/README.md)

## Regressão, operação e homologação

- [DEV-041 — Regressão de segurança e integridade](DEV-041/README.md)
- [DEV-042 — Performance e operação local](DEV-042/README.md)
- [DEV-043 — Roteiro de homologação consolidada](DEV-043/README.md)
