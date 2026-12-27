# Empresa e identidade visual

[Índice de evidências](../README.md) · [Estado atual](../../planejamento/estado-atual.md)

A [consulta por CEP](../Cadastros/cep.md) complementa o catálogo local. Os resultados abaixo registram a etapa anterior.

## Catálogo de estados e municípios

**26/12/2026 · CFG-03, RF-01, RF-16, CA-01, RN-TEN-002/003 e UX-16.** A [tela Empresa](../../../app/Filament/Pages/CompanySettings.php) usa países e territórios da extensão Intl e um [catálogo local](../../../resources/data/ibge-municipalities.json) de 27 UFs e 5.571 registros municipais ou equivalentes. A pesquisa funciona sem acesso externo. A edição exige `company.manage` em **Configurações da empresa**. A mudança dispensa migrations, não altera documentos emitidos e não consulta CEP.

[Desktop em 1440 px](endereco-1440.png) · [Celular em 390 px](endereco-390.png)

O [teste no Chrome](../../../tests/Browser/company-masks.cjs) buscou São José dos Campos sem acentos pelo teclado, trocou a UF para a Bahia e selecionou Salvador. Depois de editar um endereço em Portugal, confirmou que voltar ao Brasil exige selecionar o estado antes da cidade. Salvou Viçosa em MG e conferiu o valor após reabrir. O [teste de integração](../../../tests/Feature/Filament/CompanyLocationTest.php) verificou endereços sem UF, grafias antigas, localidade desconhecida, troca de país, rejeição de cidades de outra UF e isolamento por empresa.

Em PHP 8.5.1, MySQL 8.4 de testes e Chrome local, `vendor/bin/phpunit` passou com **47 testes e 604 asserções** em `CompanyMasksBrowserTest`, `CompanyLocationTest`, `FeedbackTest`, `PlatformAdministrationTest`, `ActingModeTest`, `LocationCatalogTest`, `BrazilianMasksTest` e `PermissionGroupsTest`. A rodada incluiu o descarte de alterações em navegação lenta. Passaram também Pint, `node --check`, Composer, `npm run build` e `git diff --check` nos arquivos envolvidos. O aceite da SEND permanece pendente.

### Atualização do catálogo

A [ferramenta de atualização](../../../scripts/update-ibge-municipalities.php) usa a [API de Localidades do IBGE](https://servicodados.ibge.gov.br/api/v1/localidades/municipios). A conferência dos códigos pode ser feita na [tabela do IBGE](https://www.ibge.gov.br/explica/codigos-dos-municipios.php). A importação preserva as cidades homônimas de UFs distintas e usa a divisão regional imediata para incluir Boa Esperança do Norte (MT).

1. Executar `php scripts/update-ibge-municipalities.php` em desenvolvimento. Para repetir a importação de uma resposta já baixada, usar `php scripts/update-ibge-municipalities.php - < resposta.json`.
2. Conferir as alterações em `resources/data/ibge-municipalities.json`. Uma redução abaixo de 5.571 registros exige conferir a fonte e revisar o limite da ferramenta. Atualizar a contagem esperada em [LocationCatalogTest](../../../tests/Unit/LocationCatalogTest.php) se a divisão territorial mudar.
3. Executar os testes do catálogo, das máscaras e da tela. Versionar o arquivo revisado. A atualização não regrava os endereços salvos.

Em 26/12/2026, o download e a leitura da mesma resposta pela entrada padrão geraram o mesmo JSON, com SHA-256 `3b43f8357f759b372ea0eb386d83d9e540b7e39997db5adf52e4d56ecbc0fd00`. As cinco simulações de entrada inválida preservaram a versão anterior.

## Máscaras e validação da empresa

**26/12/2026 · CFG-03, RF-01, RF-16, CA-01, RN-TEN-002/003 e UX-16.** A [tela Empresa](../../../app/Filament/Pages/CompanySettings.php) formata CNPJ, inscrição estadual, telefone e CEP. O servidor confere os dígitos verificadores do CNPJ, o formato da inscrição conforme a UF, o telefone brasileiro com DDD, os oito dígitos do CEP e a sintaxe do e-mail e do site. A edição continua protegida por `company.manage` em **Configurações da empresa**.

[Desktop em 1440 px](mascaras-1440.png) · [Celular em 390 px](mascaras-390.png)

O [teste no Chrome](../../../tests/Browser/company-masks.cjs) usou dados fictícios e requisições Livewire locais. Verificou digitação, colagem, teclado, mudança entre SP, BA e MG, telefone com DDD 55, país estrangeiro, erro de CEP, correção, gravação e reabertura. Cancelar sem edição ou após salvar saiu sem aviso. O [teste de formatos](../../../tests/Unit/BrazilianMasksTest.php) conferiu a cobertura e os comprimentos das 27 UFs. Os [testes de formulário e da Action](../../../tests/Feature/Filament/FeedbackTest.php) verificaram erros por campo, preservação de valores antigos, permissão negada e isolamento entre empresas.

No PHP 8.5.1 e MySQL 8.4 de testes, `vendor/bin/phpunit` passou em `CompanyMasksBrowserTest`, `FeedbackTest`, `PlatformAdministrationTest`, `ActingModeTest`, `BrazilianMasksTest` e `PermissionGroupsTest` com 38 testes e 490 asserções. A rodada final dos casos de Empresa e das folhas de proposta e OS de `CommercialIntegrationTest` passou com 12 testes e 357 asserções, incluindo casos repetidos. Uma leitura de PDF falhou com HTTP 409 durante testes simultâneos e passou ao repetir separadamente. Passaram também Composer, Pint, `node --check` nos dois scripts, `npm run build` e `git diff --check` nos arquivos alterados.

O formato das inscrições segue as [referências estaduais do Sintegra](https://www.sintegra.gov.br/insc_est.html) e a [tabela de máscaras por UF](https://www.canalti.com.br/ferramentas/formatador-inscricao-estadual/). A validação não calcula os dígitos verificadores estaduais nem consulta cadastros fiscais, endereços, caixas de e-mail ou sites. O piloto ainda precisa confirmar os formatos utilizados pelas empresas.

## Identidade na barra superior

**26/12/2026 · RF-01, RF-16, CA-01, RN-TEN-002 e RN-TEN-003.** A logomarca da empresa ativa substitui SEND e o nome da empresa na barra fixa. O texto alternativo identifica a empresa e o link mantém o destino da marca SEND. Se a miniatura estiver ausente ou falhar, a barra mostra SEND e o nome da empresa. O seletor lateral continua com o nome. Envio e download do original continuam sujeitos a `company.manage` em **Configurações da empresa**.

| Chrome local | Com logomarca fictícia | Sem imagem |
|---|---|---|
| Desktop | [1440 px](barra-com-logo-1440.png) | [1440 px](barra-sem-logo-1440.png) |
| Celular | [390 px](barra-com-logo-390.png) | [390 px](barra-sem-logo-390.png) |

O [teste de navegador](../../../tests/Browser/theme.cjs) alternou entre ausência de imagem, PNG de teste e imagem inválida no painel com dois vínculos. Conferiu o texto visível, o nome acessível e o destino do link. [PrivateFilesTest](../../../tests/Feature/Files/PrivateFilesTest.php) verificou a miniatura gerada pelo servidor, o isolamento por empresa e a recusa de download sem permissão.

No PHP 8.5.1 com MySQL 8.4 de testes e Chrome local, `vendor/bin/phpunit` passou em `PrivateFilesTest`, `ShellAccessTest`, `PermissionGroupsTest` e `ActingModeTest` (25 testes, 241 asserções). O cenário de descarte em navegação lenta de `FeedbackTest` passou com 12 asserções. Também passaram as verificações do Composer, Pint nos dois arquivos PHP, `node --check tests/Browser/theme.cjs` e `npm run build`.

### Nitidez da logomarca

**26/12/2026 · RF-01, RF-16 e RN-TEN-002/003.** A [prévia do painel](../../../app/Filament/Support/CompanyLogoPreview.php) usa uma miniatura PNG de até 336 × 132 px para a barra e o seletor. A reamostragem preserva a proporção e a transparência. A chave por dimensões permite reutilizar os originais privados já cadastrados sem limpeza global do cache ou novo envio. A permissão `company.manage` em **Configurações da empresa** continua necessária para substituir ou baixar o original.

No Chrome local, a comparação da miniatura anterior e da nova usou as classes da barra e o tema compilado, com o logotipo da SEND em memória. O JPEG de 1024 × 410 px gerou uma prévia de 330 × 132 px, antes 112 × 45 px. A caixa observada manteve 104 × 44 px CSS nos dois cenários, em 1440 px com densidade 2× e 390 px com densidade 3×. As bordas e a legenda ficaram mais definidas. A prévia passou de 3.745 para 19.633 bytes antes de codificar em base64. A leitura foi local e o original permaneceu intacto.

Em PHP 8.5.1, MySQL e Chrome local, `vendor/bin/phpunit` passou em `PrivateFilesTest`, `ShellAccessTest`, `ActingModeTest` e `PermissionGroupsTest` com 26 testes e 257 asserções. Os testes incluem cache anterior, proporção, transparência, imagem pequena, integridade do original e isolamento entre empresas. Pint passou nos dois arquivos PHP. Os controles e estilos do painel foram mantidos.

## Endereço sempre visível

**24/12/2026 · RF-01, CFG-03 e UX-16.** Em [Configurações → Empresa](../../../app/Filament/Pages/CompanySettings.php), Endereço fica aberto e sem botão de recolher. Os oito campos continuam opcionais. A permissão permanece `company.manage` em **Configurações da empresa**.

O [teste de navegador](../../../tests/Browser/discard-changes.cjs) passou a verificar os oito campos e a ausência do botão. Uma execução temporária do cenário de Empresa no Chrome local cobriu endereço vazio e preenchido, Tab entre Logradouro e Número, cancelamento e descarte em navegação lenta em 1440 e 390 px. Os dois cenários passaram. No PHP 8.5.1 com MySQL 8.4, os oito testes selecionados de Empresa e padrões da proposta em `FeedbackTest` e `PlatformAdministrationTest` passaram com 131 asserções. Pint e `node --check` também passaram.

## Configurações documentais

**24/12/2026 · RF-01, CFG-03, RN-TEN-005.** A tela Empresa omite também **Configurações documentais** e **Rodapé padrão**. O [teste do formulário](../../../tests/Feature/Filament/FeedbackTest.php) verifica que editar o nome fantasia preserva o rodapé mesmo quando o navegador envia outro valor. As condições técnicas e gerais editadas em Padrões da proposta continuam disponíveis. O teste da acreditação agora altera o telefone para conferir a preservação dos seis campos. [Guia de reativação](../../modulos/administracao/campos-ocultos-da-empresa.md)

O PHPUnit executou 11 testes selecionados em `FeedbackTest`, `PlatformAdministrationTest`, `ActingModeTest` e `PrivateFilesTest`, com 189 asserções no PHP 8.5.1 e MySQL 8.4. Passaram também `PermissionGroupsTest`, Pint nos dois arquivos PHP alterados e as verificações do Composer. A permissão `company.manage` permanece em **Configurações da empresa**.

Um teste temporário verificou que o proprietário acessa a tela, o perfil sem permissão recebe HTTP 403 e o HTML inicial omite as duas seções e seus dados. No Chrome local em 1440 e 390 px, o cenário de Empresa adaptado de [discard-changes.cjs](../../../tests/Browser/discard-changes.cjs) passou com cancelamento sem edição, Escape, continuação da edição e descarte em navegação lenta sem aviso duplicado.

## Acreditação e responsabilidade técnica

**24/12/2026 · RF-01, CFG-03, RN-TEN-005.** A [página Empresa](../../../app/Filament/Pages/CompanySettings.php) omite os seis campos do formulário e do estado inicial enviado ao navegador. O [teste de regressão](../../../tests/Feature/Filament/FeedbackTest.php) confirmou que salvar o rodapé mantém os seis valores de `tenant_settings.accreditation_profile` mesmo com um identificador enviado manualmente no estado do formulário. A consulta e a edição continuam protegidas por `company.manage` na categoria **Configurações da empresa**.

No PHP 8.5.1 e MySQL 8.4 de testes, passaram 9 testes com 141 asserções nos casos selecionados de `FeedbackTest`, `PlatformAdministrationTest` e `ActingModeTest`. Também passaram `PermissionGroupsTest`, Pint nos dois arquivos PHP alterados e as verificações do Composer.

Um teste temporário confirmou o acesso do proprietário e a recusa em perfil sem permissão. No Chrome local, uma adaptação do [teste de descarte](../../../tests/Browser/discard-changes.cjs) verificou a página com dados fictícios em 1440 e 390 px. Cancelar sem alterações saiu sem aviso. Escape e **Continuar editando** mantiveram o valor digitado. O descarte com navegação lenta saiu sem segundo aviso.

## Inscrição estadual e site da empresa

**23/12/2026 · RF-01, CFG-03, RN-TEN-005.** Os dois campos são opcionais em **Identidade e contato** e no cadastro da plataforma. A edição empresarial continua protegida por `company.manage` em **Configurações da empresa**. Na plataforma, permanecem as autorizações de criação e edição da empresa. As migrations 000107 a 000109 foram aplicadas em `send_dev` e na base de testes.

No Chrome local, um teste temporário com dados fictícios verificou a navegação com Tab, o salvamento e a reabertura do formulário em [desktop](inscricao-estadual.png) e [celular](inscricao-estadual-celular.png). A inscrição preservou os zeros e a pontuação. O site recebeu HTTPS quando digitado sem protocolo e ficou restrito ao cadastro.

A [folha comercial e o PDF](../../../tests/Feature/Proposals/ProposalSheetTest.php), a [OS](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) e os [certificados nativos de manômetro](../../../tests/Feature/Certificates/CertificateDraftTest.php) usam a inscrição registrada na revisão. Sem valor, os modelos novos omitem também o rótulo. As versões anteriores continuam disponíveis. A validação é local e o aceite dos modelos pela SEND continua pendente.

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

[Sem logotipo](sem-logotipo.png) · [Prévia no envio](envio.png) · [Barra superior](barra-superior.png) · [Seletor lateral](seletor-lateral.png) · [Celular](celular.png) · [Tema escuro](tema-escuro.png)

No PHP 8.5.1 com MySQL de testes, o PHPUnit passou com 26 testes e 283 asserções em `PrivateFilesTest`, `FeedbackTest`, `ShellAccessTest`, `PermissionGroupsTest` e no caso `test_multi_page_pdf_embeds_logo_and_protects_original_bytes_after_brand_change` de `ProposalIssuanceTest`. A cobertura inclui isolamento, envio e download negados, imagem inválida ou corrompida, troca do logotipo, descarte em navegação lenta e preservação do PDF emitido. Também passaram `composer validate`, `composer check-platform-reqs --lock`, Pint nos quatro arquivos PHP da mudança, `npm run build` e `git diff --check`.

## Nome da empresa na lateral

**23/12/2026 · RF-16.** O seletor limita o nome da empresa ativa ao espaço entre a miniatura e a seta. O texto completo permanece no botão. O ajuste é visual e preserva a identificação nos documentos e no cadastro.

No Chrome local, um cenário com dois vínculos e logotipo fictício verificou a altura de uma linha, o alinhamento da imagem e da seta e a abertura do seletor pelo teclado. Capturas de [nome longo no desktop](nome-longo.png), [nome longo no celular](nome-longo-celular.png) e [nome curto no celular](nome-curto-celular.png).

O [teste de navegador](../../../tests/Browser/theme.cjs) passou em 1440 e 390 px. O comando `vendor/bin/phpunit tests/Feature/Filament/ShellAccessTest.php tests/Unit/PermissionGroupsTest.php` concluiu 10 testes com 90 asserções. Também passaram Pint, `node --check tests/Browser/theme.cjs`, `npm run build` e `git diff --check`.

## Menu da empresa

**23/12/2026 · RF-16.** O [teste de navegação](../../../tests/Feature/Filament/ShellAccessTest.php) verificou que a visão geral de uma empresa de demonstração autorizada mantém Configurações e omite o grupo Homologação visual e seus três links. O acesso direto às páginas de exemplo continua sujeito ao ambiente, à empresa e às permissões do vínculo ativo. No PHP 8.5.1 com MySQL de testes e Chrome local, `vendor/bin/phpunit tests/Feature/Filament/ShellAccessTest.php tests/Unit/PermissionGroupsTest.php` passou com 10 testes e 90 asserções. Pint, build e `git diff --check` também passaram.
