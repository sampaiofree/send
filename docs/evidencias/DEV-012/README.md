# DEV-012 — Catálogo de serviços

**Data:** 17/12/2026

**Referências:** CFG-02, RF-04, RN-SRV-001–006, CA-01, RF-15, UX-15/16.

**Situação:** implementada localmente e disponível para homologação.

## Compatibilidade do serviço

**23/12/2026 · CFG-02, RN-SRV-002/003 e RN-ATV-004.** O [cadastro completo e rápido](../../../app/Filament/Resources/ServiceResource.php) reúne a exigência de equipamento e a compatibilidade em uma escolha antes dos preços. A ajuda muda com a seleção.

| Escolha | Uso |
|---|---|
| Não se aplica | Serviço sem equipamento. A unidade aparece como “Unidade (por serviço)” e a periodicidade por equipamento fica oculta. |
| Todos os tipos | Opção inicial do catálogo. Aceita qualquer tipo ativo no planejamento. |
| Tipos específicos | Exige ao menos um tipo compatível. O cadastro rápido sugere o tipo da linha. |

As duas últimas opções permitem planejar por tipo e quantidade e exigem identificação individual na execução realizada. [SaveService](../../../app/Actions/Services/SaveService.php) deriva os campos persistidos da seleção. A conferência local encontrou quatro serviços com tipos específicos, dois com todos os tipos e um sem equipamento. Não houve migração nem regravação em lote. Continuam em vigor **Cadastros → Gerenciar o catálogo de serviços** (`services.manage`) e as permissões da operação de origem.

O teste de proposta com duas linhas incompatíveis verificou a correção individual, a preservação da outra linha e o bloqueio da emissão enquanto havia conflito. O PHPUnit local em MySQL passou com 108 testes e 1.921 asserções. A verificação complementar, com casos já incluídos na anterior, passou com 10 testes e 242 asserções. Pint passou nos arquivos PHP alterados.

No Chrome, um teste local com dados fictícios abriu o cadastro, selecionou **Não se aplica** pelo teclado e mudou para **Tipos específicos** em 1366, 820 e 390 px. Foram conferidos os textos de ajuda, os campos condicionais e a largura do painel. Veja o [cadastro no desktop](compatibilidade-tipos-1366.png) e o [cadastro no celular](compatibilidade-sem-equipamento-390.png).

## Nomes do catálogo local

Em 23/12/2026, seis serviços e três categorias perderam o sufixo “(Demo)” no catálogo local. As ações de edição verificaram a permissão `services.manage` e registraram as mudanças. A comparação antes e depois confirmou a preservação de IDs, códigos, preços, vínculos, configurações documentais e situação. A consulta final encontrou sete serviços e três categorias, todos sem o sufixo.

Os exemplos de serviços e a referência a Consultoria técnica na preparação de solicitações usam os novos nomes. Os exemplos de compatibilidade usam os [nomes atuais dos tipos de equipamento](../DEV-010/README.md#nomes-dos-tipos-no-catálogo-local). O PHPUnit passou em `ServiceCatalogTest` com 14 testes e 236 asserções. Pint e a verificação de sintaxe passaram nos dois arquivos PHP alterados.

## Entrega

- Catálogo em Configurações → Catálogo de serviços, com busca, filtros de categoria, modalidade e situação, paginação, indicação de preço sugerido e classificação. Código interno consultável na edição e na coluna opcional da listagem.
- Categorias acessíveis no catálogo, com cadastro e edição em painel lateral. Ativação e desativação de categorias e serviços por ações contextuais com confirmação central.
- Campos comerciais, modalidades campo/laboratório/ambos, tipos de equipamentos compatíveis, exigências de equipamento/documento/aprovação e classificação padrão. Compatibilidade geral é explícita e desvinculada de tipos específicos. Compatibilidade específica exige pelo menos um tipo válido.
- Preço opcional em DECIMAL(14,2), com validação de até duas casas decimais e aceitação de vírgula ou ponto decimal. Os códigos internos são gerados no servidor (UUID com prefixos SVC e CAT).
- Documento esperado por classificação com certificado como padrão e opção de laudo, importação como modalidade documental configurada e template nativo nulo. Serviço sem documento é admitido. Certificado esperado exige aprovação técnica. A classificação padrão é somente indicação inicial.
- RBAC existente (`services.manage`), Policy compartilhada entre o serviço e categoria, tenant obtido do contexto autorizado, FKs compostas e unicidade no MySQL. Actions transacionais registram mudanças, inclusive vínculos e configuração documental, em auditoria.
- Desativação preserva a identidade. Categorias inativas deixam de aceitar novos vínculos, preservando serviços associados e suas situações. Tipos inativos previamente vinculados continuam visíveis no cadastro. Inserções de novas relações requerem tipos ativos. Exclusão física de catálogo é bloqueada pela interface, Policies e models.
- Migration incremental aplica a categoria obrigatória, campos adicionais, `asset_type_service` e `service_document_defaults`. Preserva IDs, códigos e FKs da DEV-004. Para identidades preexistentes, cria categoria de revisão por tenant e mantém os serviços inativos até completar os dados de compatibilidade. A base de desenvolvimento tinha zero identidades de serviço e zero autorizações técnicas antes da migration. A migração local não percorreu registros legados. Os testes verificam integridade das FKs e preservação de autorizações após alteração e desativação.

A publicação, aprovação, execução, propostas e OS pertencem às respectivas tarefas futuras. Modelos nativos e homologação técnica continuam sujeitos a PV-03, PV-04 e PV-05.

## Verificações

| Comando / ambiente | Resultado |
|---|---|
| `php -v` e `php -m` | PHP Herd 8.5.1, extensões previstas presentes |
| `composer validate --strict` | Aprovado |
| `composer check-platform-reqs --lock` | Todos os requisitos satisfeitos |
| `php artisan migrate --force` | Migration incremental 000018 aplicada em send_dev; testes aplicaram a mesma migration em send_test |
| `PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" PDF_TEST_REDIS=true php artisan test` | 136 testes aprovados, 1.148 asserções, 23,57 s. MySQL 8.4 dedicado, Chromium e Redis reais |
| `vendor/bin/pint --test` | Aprovado |
| `npm run build` | Aprovado, Vite 8.4.4 |
| `git diff --check` | Aprovado |

A cobertura inclui criação e alteração pelo Filament, inativação, classificação técnica efetiva independente do catálogo, precisão monetária, rejeição de valores inválidos, relacionamentos estrangeiros entre tenants, unicidade, permissões, validação junto ao campo e preservação de vínculos históricos. Uma repetição da suíte perto da virada do dia UTC revelou uma fixture técnica preexistente que calculava vigência em UTC em vez da data civil do tenant. A fixture e o teste correspondente passaram a calcular as datas no fuso do tenant, com relógio de teste fixado no instante de diferença de calendário. O resolver de autorização de produção já seguia a data civil do tenant.

## Evidências de interface

Capturas do Filament real em Chrome pelo Laravel Herd, desktop 1440 × 1000 e celular 390 × 844. As larguras renderizadas foram conferidas em ambas as resoluções. A demonstração criou uma categoria e um serviço pelo navegador. O serviço foi salvo com dois tipos compatíveis, preço decimal 125,37 (persistido como `125.37`) e três defaults documentais com certificado. O foco por teclado permaneceu dentro do painel lateral. A confirmação de desativação foi exibida com ação vermelha e cancelamento neutro. A conta temporária de captura foi desativada e sua senha substituída. A demonstração interativa no Atlas utiliza somente dados fictícios.

| Tela | Desktop | Mobile |
|---|---|---|
| Catálogo | [Desktop](desktop-catalogo.png) | [Mobile](mobile-catalogo.png) |
| Categorias | [Desktop](desktop-categorias.png) | [Mobile](mobile-categorias.png) |
| Cadastro de categoria | [Desktop](desktop-categoria-formulario.png) | [Mobile](mobile-categoria-formulario.png) |
| Cadastro de serviço | [Desktop](desktop-servico-formulario.png) | [Mobile](mobile-servico-formulario.png) |
| Compatibilidade | [Desktop](desktop-documentacao.png) | [Mobile](mobile-compatibilidade.png) |
| Configuração documental | [Desktop](desktop-documentacao.png) | [Mobile](mobile-documentacao.png) |
| Serviço salvo | [Desktop](desktop-servico-salvo.png) | |
| Confirmação de desativação | [Desktop](desktop-confirmacao.png) | |

A homologação interativa está disponível no [catálogo de serviços](https://send.test/app/ui-preview-atlas/settings/services). O comando `php artisan send:preview --services` exige a identidade original da empresa de demonstração.

**Próxima etapa:** aguardar homologação e autorização específica da DEV-013.
