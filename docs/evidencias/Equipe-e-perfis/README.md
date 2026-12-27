# Proprietário, perfis e modo de atuação

Validação local de 21/12/2026 sobre a base `739afd0`. [Requisitos EQ-01 a EQ-07](../../modulos/administracao/SEND-PRD-Equipe-e-Permissoes-v1.0.md), RN-TEN-002/003/006/007, RN-ACL-001 a 006, ADR-02 e UX-16.

[Critério de aprovação de certificados e laudos · 26/12/2026](criterio-aprovacao.md)

## Cadastro direto de funcionários

Verificação local de 26/12/2026 para CFG-04, RF-01 e [CA-15 e CA-16](../../modulos/administracao/SEND-PRD-Equipe-e-Permissoes-v1.0.md#7-critérios-de-aceite). PHP 8.5.1 do Herd, MySQL 8.4 em `send_test` e Chrome local via Puppeteer. O cadastro e a reemissão reutilizam `users.manage` e `roles.assign` em Administração e equipe. Sem migração ou nova permissão.

- [Cadastro](../../../tests/Feature/Authorization/EmployeeFirstAccessTest.php) cobre perfil inicial sem SMTP, reversão em falha, convites pendentes, auditoria, reativação, permissões do titular e do gestor, isolamento, conta compartilhada e invalidação por suspensão.
- [Login](../../../tests/Feature/Authorization/EmployeeLoginTest.php) verifica ausência de sessão antes da troca, perfil efetivo após a troca, uso único, invalidação de troca em curso e proteção do titular no legado.
- [Interface](../../../tests/Feature/Authorization/EmployeeAccessInterfaceTest.php) e [Chrome](../../../tests/Browser/employee-first-access.cjs) verificam perfis disponíveis, erros no painel, pesquisa, descarte, Escape, cópia em memória, remoção da credencial da página e reemissão em tela de 390 px. O teste usa dados fictícios e não escreve na área de transferência do computador.

```sh
export PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
vendor/bin/phpunit -d memory_limit=768M --colors=never tests/Unit/PermissionGroupsTest.php tests/Feature/Authorization tests/Feature/Platform tests/Feature/Filament/AuditHistoryTest.php tests/Feature/Filament/ShellAccessTest.php tests/Feature/Customers/PortalIdentityTest.php
```

Resultado da rodada final, 109 testes e 1.220 asserções aprovados. Também passaram `composer validate`, `composer check-platform-reqs --lock`, `vendor/bin/pint --test` nos arquivos PHP alterados e `npm run build`. Permanecem pendentes a homologação pela SEND e o ensaio de entrega externa dos convites opcionais.

## Nomes da equipe local

Em 24/12/2026, a consulta de **Equipe e permissões → Usuários** em `send_dev` retornou 17 nomes fictícios distintos na SEND, sem “Demo” ou códigos de teste. Os 6 vínculos ativos e 11 inativos mantiveram a situação anterior. A comparação antes e depois confirmou a preservação das credenciais, da titularidade, dos perfis atribuídos, das permissões e das autorizações técnicas. A conta compartilhada com a Norte aparece como Marina Costa nas duas empresas. Os convites já aceitos mantêm os dados originais.

O Pint aprovou `PrepareUiPreview.php`. Com PHP 8.5.1, MySQL de testes e Chrome local, `TeamSettingsTest` e `OwnerAccessTest` passaram com 15 testes e 322 asserções.

## Identificação de empresas antigas

Validamos as migrations aditivas `000059` e `000060` em MySQL de testes antes da aplicação em `send_dev`. A primeira protege a referência ao vínculo da mesma empresa. A segunda mantém o perfil usado no lote de comunicação para revalidar entregas.

| Execução local inicial | Elegíveis | Pendentes | Já definidas | Sem vínculos |
|---|---:|---:|---:|---:|
| Prévia | 0 | 17 | 0 | 0 |
| Aplicação | 0 | 17 | 0 | 0 |
| Nova prévia | 0 | 17 | 0 | 0 |

As empresas de 1 a 17 ficaram pendentes nessa execução. Nenhuma promoção automática. Os comandos abaixo listam a decisão por empresa. A aplicação grava somente casos com aceite inicial único e elegível e registra `tenant.owner_defined` com a origem `backfill`.

```sh
php artisan send:identify-owners
php artisan send:identify-owners --apply
php artisan send:identify-owners
```

Para implantação, validar o backup e conferir a prévia no ambiente alvo antes de autorizar a aplicação. Usar a mesma versão no servidor web, filas e agendador. Em **Empresas → Definir proprietário**, o Super Admin deve conferir empresa e destinatário, justificar e confirmar com a senha. O destinatário precisa ter conta e vínculo ativos e estar fora da administração SaaS. A definição é permanente. Uma empresa sem vínculos segue pelo convite inicial.

## Evidências de aceite

Os nomes abaixo remetem aos testes de [plataforma](../../../tests/Feature/Platform/), [autorização](../../../tests/Feature/Authorization/) e [propostas](../../../tests/Feature/Proposals/ProposalSharingTest.php).

| Critério | Verificação |
|---|---|
| CA-01 | `AdministratorInvitationTest` e `RbacTest` verificam aceite, titular sem papel obrigatório e os três modelos de perfis. |
| CA-02 | `OwnerConcurrencyTest` disputa o mesmo convite em duas conexões MySQL. Um aceite, um titular e um evento. `AdministratorInvitationTest` verifica repetição e FK composta. |
| CA-03 | `AdministratorInvitationTest` preserva papéis e atribuições após identificação pelo aceite inicial, recuperação posterior e reexecução. |
| CA-04 | `AdministratorInvitationTest` e `PlatformAdministrationTest` cobrem ausência, ambiguidade, inatividade, confirmação do operador, justificativa e nova tentativa de definição. |
| CA-05 | `AdministratorInvitationTest` cobre recuperação do titular e delegação após personalizar ou remover os perfis. |
| CA-06 | `OwnerAccessTest` cobre edição, atribuição e revogação próprias, remoção do último perfil e recriação. |
| CA-07 | `OwnerAccessTest` cobre cancelamento, revalidação do impacto e preservação dos demais perfis do funcionário. |
| CA-08 | `OwnerAccessTest`, `RbacTest` e `ActingModeTest` verificam limites da delegação, proteção do titular e recusa do seletor a funcionário. |
| CA-09 | `ActingModeTest` compara permissões efetivas com as de um funcionário, altera um vínculo com auditoria e bloqueia propostas e formulários antigos. `ProposalSharingTest` e o teste do worker de publicação revalidam o perfil fora da sessão. |
| CA-10 | `ActingModeTest` verifica renomeação, retirada de permissões, tela neutra, inativação, exclusão e saída segura. |
| CA-11 | `ActingModeTest` usa requisições HTTP e snapshots Livewire assinados. O servidor recusa reenvio antigo com 409 inclusive após voltar ao acesso total. Também verifica empresa distinta e logout. O navegador verifica descarte e Escape. |
| CA-12 | `ActingModeTest` e `TechnicalAuthorizationTest` verificam exigência de habilitação e proibição de autoconcessão. |
| CA-13 | `OwnerAccessTest` e `TeamSettingsTest` exercitam convites por titular, delegado e ator sem permissão em ambiente de teste. Transporte de e-mail simulado fora da prévia. |
| CA-14 | [Cenário no Chrome](../../../tests/Browser/acting-mode.cjs) com HTML do painel e respostas locais controladas, teclado, aviso e retorno em [desktop de 1440 px](acting-1440.png) e [celular de 390 px](acting-390.png). O seletor é registrado apenas no painel empresarial. `PlatformAdministrationTest` e [`CertificateDraftTest`](../../../tests/Feature/Certificates/CertificateDraftTest.php) verificam ausência no SaaS e no portal autenticado. |

## Ambiente e limites

PHP 8.5.1 CLI, MySQL 8.4, Redis de teste na porta 6380 e Chrome local. `php -v`, `php -m`, `composer validate`, `composer check-platform-reqs --lock`, `vendor/bin/pint --test` e `npm run build` concluídos. O limite padrão de 128 MB foi insuficiente para os PDFs. A execução de regressão usou 768 MB somente no processo PHP.

| Comando ou etapa | Resultado |
|---|---|
| `PDF_TEST_REDIS=true PDF_TEST_REDIS_PORT=6380 php -d memory_limit=768M vendor/bin/phpunit --colors=never` com Chrome local | 397 testes e 6.435 asserções em 6 min 59 s. Pico de 193 MB. Sem falhas. |
| Após ajustar o texto dos convites e acrescentar verificações de portal e arquivos privados, mesmo comando com `--filter 'ActingModeTest\|AdministratorInvitationTest\|OwnerConcurrencyTest\|test_portal_invitation_login_and_download_are_bound_to_the_selected_customer'` | 22 testes e 293 asserções em 18 s. Sem falhas. Parte dos testes repete a regressão. |
| `git diff --check` | Sem erros. |

O teste de arquivos privados usa o cabeçalho `X-Acting-Mode` com o valor de `stamp` do seletor para o POST direto de upload pelo proprietário. O servidor recusa uma versão antiga com 409. Com a versão atual, respeita as permissões de upload e download do perfil.

Sem alteração em produção, teste de SMTP externo ou validação do PHP-FPM de produção. O transporte local `log` impede envio real de convites. O link de demonstração permanece restrito à prévia autorizada. As capturas mostram dados fictícios. O teste de navegador exercita a interface com respostas controladas e os testes HTTP exercitam separadamente a autorização no servidor.

## Reversão com preservação de acesso

1. Suspender novas operações, agendamentos e consumo de filas em janela autorizada. Registrar versão, backup validado, titulares, atribuições, convites e operações em curso por empresa.
2. Preferir uma versão corretiva que mantenha as regras de titularidade e atuação. O código anterior a este complemento ignora a titularidade. Proprietários sem papéis perderiam suas permissões.
3. Se for indispensável voltar ao código anterior, antes da troca conferir os acessos necessários de cada titular. Com o código atual, o titular em acesso total pode criar e atribuir ao próprio vínculo um perfil temporário auditado com as permissões aprovadas. Registrar as atribuições anteriores e validar o acesso em ambiente controlado. Se algum titular ficar sem acesso, interromper a reversão.
4. Preservar colunas, FKs, registros e auditoria. As duas migrations recusam reversão automática. Manter bloqueadas no código antigo as alterações de equipe, convites e titularidade. Não entregar a workers antigos operações iniciadas sob perfil restrito. Processar essas operações somente na versão compatível, com revalidação.
5. Reimplantar aplicação e assets compatíveis em conjunto, renovar sessões e reiniciar workers de forma coordenada. Validar isolamento, acessos e filas antes de reabrir. Ao retornar à versão com titularidade, conferir os vínculos e retirar apenas as delegações temporárias autorizadas, com auditoria. O procedimento de reversão não foi executado.

## CFG-04 · Permissões por categoria

O [teste de navegador](../../../tests/Browser/role-permissions.cjs) abre o painel em [desktop](perfil-1440.png) e [celular](perfil-390.png) e salva quatro permissões em três categorias. Confere busca sem acentos, navegação por teclado, preservação das seleções, contadores na edição e descarte. Os dados de demonstração pertencem à transação de teste. Para gerar as capturas, defina `SEND_PERMISSION_SCREENSHOTS` com o caminho de um diretório local existente.

O comando `vendor/bin/phpunit tests/Unit/PermissionGroupsTest.php tests/Feature/Authorization` passou com 37 testes e 420 asserções locais, incluindo os testes de integração em MySQL. O [teste do catálogo](../../../tests/Unit/PermissionGroupsTest.php) verifica rótulos, descrições e a presença de cada chave em uma única categoria. Gestores com acesso parcial recebem apenas as categorias correspondentes às permissões que podem delegar.

Em cópias temporárias, a verificação indicou chaves sem categoria, duplicadas na mesma categoria ou entre categorias e sem rótulo ou descrição. Uma chave fictícia com textos e categoria passou sem alterar os totais nos testes. A adequação da categoria à tarefa é conferida na revisão funcional.

## CFG-04 · Exclusão de vários perfis

Na confirmação em [desktop](excluir-perfis-1440.png) e [celular](excluir-perfis-390.png), um funcionário fictício tem os dois perfis selecionados. A tela conta uma única pessoa que ficará sem perfil ativo. O teste de navegador marca as linhas com o teclado, cancela com Escape, confere a seleção e confirma a exclusão. O perfil do gestor permanece protegido.

Os [testes de autorização](../../../tests/Feature/Authorization/OwnerAccessTest.php) cobrem CA-06/07/08 de Equipe e permissões, isolamento entre empresas, proteção do proprietário, atuação restrita, seleção adulterada, mudança de atribuições e perda de permissão antes de confirmar. Cada exclusão gera auditoria individual. A categoria **Administração e equipe** mantém as chaves existentes `roles.manage` e `roles.assign`.

Com Chrome local via `PDF_CHROME_PATH`, PHP 8.5.1 e MySQL 8.4, `vendor/bin/phpunit --colors=never tests/Unit/PermissionGroupsTest.php tests/Feature/Authorization` passou com 42 testes e 495 asserções. `vendor/bin/pint --test` e `npm run build` também passaram.

## CFG-04 · Seleção de permissões por categoria

Em [desktop](selecionar-todas-1440.png) e [celular](selecionar-todas-390.png), o teste de navegador usa o teclado para selecionar uma categoria, completar uma seleção parcial, desmarcar o grupo e preservar os demais. Confere também a seleção dos resultados de busca, a gravação das quatro permissões esperadas e o descarte de uma alteração na edição. A operação continua protegida por `roles.manage` em **Administração e equipe** e pela validação de delegação de `SaveRole` (RN-ACL-001/006).

Com Chrome local e MySQL 8.4, `vendor/bin/phpunit --colors=never tests/Unit/PermissionGroupsTest.php tests/Feature/Authorization` passou com 42 testes e 497 asserções. `vendor/bin/pint --test` e `npm run build` também passaram.
