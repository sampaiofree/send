# Atendimento · execução e elaboração separadas

> A [tabela de serviços](../Execucao-tabela/README.md) substituiu as listas agrupadas da aba Execução. As capturas anteriores ficam como histórico.

**24/12/2026 · Ambiente local.** [PRD e critérios CA01–CA10](../../modulos/atendimento/SEND-PRD-Atendimento-Execucao-Certificados-v1.0.md). Dados fictícios no MySQL de testes. As capturas exercitam perfis e atendimentos diferentes. A série com dois paquímetros mostra o menu e a fila. O manômetro mostra o editor nativo e o retorno ao cadastro.

## Telas

A [prévia HTML de rascunhos nativos](previa-html/README.md) atualiza a visualização descrita no registro do editor por serviço.

| Área | Desktop | Tablet | Celular |
|---|---|---|---|
| Por equipamento | [1366](execucao-equipamento-1366.png) | [820](execucao-equipamento-820.png) | [390](execucao-equipamento-390.png) |
| Por serviço | [1366](execucao-servico-1366.png) | [820](execucao-servico-820.png) | [390](execucao-servico-390.png) |
| Início com vínculo | [1366](execucao-inicio-1366.png) | [820](execucao-inicio-820.png) | [390](execucao-inicio-390.png) |
| Vínculo antes do início | [1366](execucao-vincular-1366.png) | [820](execucao-vincular-820.png) | [390](execucao-vincular-390.png) |
| Início pelo serviço | [1366](execucao-selecionado-1366.png) | [820](execucao-selecionado-820.png) | [390](execucao-selecionado-390.png) |
| Ficha técnica | [1366](execucao-ficha-1366.png) | [820](execucao-ficha-820.png) | [390](execucao-ficha-390.png) |
| Equipamentos | [1366](recebimento-1366.png) | [820](recebimento-820.png) | [390](recebimento-390.png) |
| Menu do atendimento | — | [820](menu-820.png) | [390](menu-390.png) |
| Certificados e laudos | [1366](certificados-1366.png) | [820](certificados-820.png) | [390](certificados-390.png) |
| Elaboração | [1366](editor-1366.png) | [820](editor-820.png) | [390](editor-390.png) |
| Especificações | [1366](especificacoes-1366.png) | [820](especificacoes-820.png) | [390](especificacoes-390.png) |

## Verificações

- PHP 8.5.1, extensões da CLI, `composer validate` e `composer check-platform-reqs --lock`. Migração [000009](../../../database/migrations/2026_12_24_000009_assign_certificate_drafts.php) e `PermissionSeeder` aplicados a `send_dev` e `send_test`. A permissão `certificates.assign` consta na categoria **Certificados**. Atribuições personalizadas continuam sob administração da empresa.
- `vendor/bin/phpunit tests/Unit/PermissionGroupsTest.php`, Pint nos arquivos da entrega, `node --check tests/Browser/service-cases.cjs`, `npm run build` e `git diff --check`.
- A rodada ampliada com CertificateDraftTest, CertificateNavigationTest, Executions e PermissionGroupsTest executou 88 testes. Três cenários exigiram nova verificação. A fila global passou a carregar a atribuição para reabrir devolvidos e mostrar o responsável. O teste de publicação usa um procedimento fictício cujo texto não colide com a verificação de ausência da marca de demonstração no PDF. Foram repetidos com sucesso o retorno para correção, o modelo acreditado e a preservação do PDF aprovado.
- [Atribuição e correção](../../../tests/Feature/Certificates/ChecksDraftAssignment.php) e [ações do editor](../../../tests/Feature/Certificates/ChecksCaseEditor.php) cobrem autoria, transferência, perfil restrito, empresa distinta, inativação, gravação obsoleta, versão técnica e rascunho legado. O elaborador não consegue alterar valores herdados do serviço. O pedido de correção impede o envio até a nova versão.
- O [teste de integração](../../../tests/Feature/Certificates/CertificateDraftTest.php) verifica que a conclusão não renderiza PDF, o rascunho exige ação explícita e as origens incompatíveis são recusadas. Com `CASE_DOCUMENT_SCREENSHOTS=1`, o Chrome conferiu menu ativo, largura, Escape, continuar editando, preservação do valor e descarte com retorno ao editor em navegação lenta, sem diálogo nativo. O destino do clique é interceptado pelo teste. A página do editor é exercitada separadamente.
- O [teste comercial](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) com `CASE_EXECUTION_SCREENSHOTS=1` e `CASE_OPERATIONS_SCREENSHOTS=1` exercita as listas de execução, acesso pelo teclado, vínculos, recebimento, menu e fila documental. Usar `CASE_CAPTURE_DIR` dedicado para novas capturas. A rotina de navegador usa HTML servido pelo Laravel em teste, respostas Livewire e recursos compilados locais. Repetir sem outra compilação simultânea e sem concorrência pelo cadastro de permissões na base de teste.

- Em uma rodada adicional de 15 testes de integração, 11 passaram na primeira execução e quatro encontraram bloqueios concorrentes do MySQL (1213) na preparação dos dados em `send_test`. Reexecutados em separado, os quatro passaram com 95 asserções.

## Da central ao Atendimento

**24/12/2026 · CER-01, CA01, CA09, CA10 e RN-ACL-001/003.** O [editor aberto pela fila](../../../app/Filament/Support/CertificateNavigation.php) conserva a navegação da ficha autorizada e a lista de origem. As permissões de elaborar, conferir, aprovar, publicar e revisar continuam na categoria **Certificados**. A consulta da OS e do atendimento segue as políticas vigentes. Não houve alteração de catálogo, banco ou concessões.

- [Desktop](fila-editor-1366.png), [tablet](fila-editor-820.png) e [celular](fila-editor-390.png). O [roteiro do Chrome](../../../tests/Browser/service-cases.cjs) conferiu a área ativa, o botão **Voltar à fila**, o filtro de situação e a busca. Testou Enter sem alterações no tablet, continuar editando, Escape e descarte em navegação lenta no desktop e no celular. A edição de especificações preservou a origem ao voltar ao certificado. O navegador usou páginas de teste do Laravel e interceptou a navegação de saída.
- O [teste com MySQL](../../../tests/Feature/Certificates/CertificateDraftTest.php) cobriu o início na segunda página, a retomada na fila e a entrada pela lista geral. Ao sair o último item da página, a fila exibiu os demais resultados na página anterior. Um elaborador sem acesso à OS abriu o editor independente. Um destino externo informado como lista foi ignorado.
- PHP 8.5.1, `composer validate`, `composer check-platform-reqs --lock`, Pint nos arquivos da alteração, `node --check tests/Browser/service-cases.cjs`, `npm run build` e `git diff --check` passaram. Para a verificação de navegador, usar `CASE_DOCUMENT_SCREENSHOTS=1`, `CASE_CAPTURE_DIR` separado e `PUPPETEER_EXECUTABLE_PATH` do Chrome instalado. O teste `test_case_certificates_link_the_execution_to_the_draft_and_preserve_the_global_queue` passou com 42 asserções.
- Os dez testes selecionados passaram em rodadas separadas. Além da verificação no navegador, executamos seis cenários de `CertificateDraftTest` (retorno filtrado, revisão vigente, contagem, reabertura, isolamento e prévia privada), os dois de `CertificateNavigationTest` e `PermissionGroupsTest`. Quatro dos nove testes dessa seleção encontraram bloqueios 1205 ou 1213 na preparação das fixtures em `send_test`. Três passaram na repetição e o de isolamento passou em execução individual com 60 asserções. O primeiro teste de PDF precisou do caminho do Chrome local porque não havia navegador no cache do Puppeteer.

## Limites

A homologação com a equipe da SEND, os modelos oficiais, a assinatura, o acervo real e o ambiente de produção permanecem fora da verificação local. Validar também a atribuição de rascunhos legados cujo criador perdeu o acesso. Um supervisor habilitado pode transferir o rascunho para outro elaborador ativo.
