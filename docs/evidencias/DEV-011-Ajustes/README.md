# DEV-011 — Ajustes após homologação

**Data:** 17/12/2026. **Situação:** ajustes implementados e validados localmente.

Referências aprovadas: RF-03, RF-06, RF-07, RF-10, ATV-01–03, RN-ATV-001–007, RN-OS-002, RN-EXE-005/006, RN-CER-008, CA-05/13 e CT-08/26.

## Cadastro e especificações técnicas

- Cadastro inicial e edição básica apresentam somente os dados comuns do equipamento: cliente, tipo, identificação, situação, TAG, série, fabricante, modelo, localização e observações. A identificação interna continua automática.
- A versão vigente do schema é associada sob lock na criação, mesmo com especificações vazias. A edição de dados básicos preserva os valores e a versão registrados quando o tipo é mantido. Troca explícita de tipo permanece sujeita ao reconhecimento do usuário e à preservação do histórico por auditoria.
- O detalhe do equipamento traz a seção Especificações técnicas inicialmente recolhida, com a versão, situação de preenchimento e a ação Editar especificações. A página dedicada identifica o equipamento e renderiza os campos de sua versão exata.
- O cadastro e a edição técnica admitem valores ausentes. Os valores informados passam pela validação centralizada de todos os tipos, formato, limites e opções. O atributo obrigatório permanece no schema e o modo completo do validador permanece disponível para a futura conferência e aprovação, conforme aplicabilidade técnica.
- A edição técnica usa a permissão existente `assets.manage`, com AssetPolicy e TenantContext. O salvamento revalida autorização, versão e valores originalmente carregados sob transação e lock. Alterações concorrentes são recusadas preservando a edição. A auditoria registra valores anteriores e posteriores, com a identificação da versão.
- Durante a validação pelo navegador, foi identificada uma falha no observador de criação do Filament, que consultava o relacionamento de tenant antes da sincronização de atributos do Eloquent. A correção em `BelongsToTenant` registra o identificador original do tenant somente após a validação pelo contexto autorizado. Os scopes, as Policies e a verificação de propriedade continuam ativos. Acrescentado teste HTTP Livewire do salvamento real.

## Navegação

O painel empresarial apresenta Visão geral e os grupos Cadastros (Clientes, Equipamentos e Instrumentos) e Configurações conforme a autorização do usuário. Os grupos Comercial (Propostas) e Operacional (Ordens de serviço, Recebimento de equipamentos, Certificados) ficam documentados para habilitação por módulo implementado. A homologação visual permanece disponível exclusivamente aos contextos fictícios autorizados.

## Decisões para as etapas futuras

Atualizados PRD, BRD, mapa de telas, planejamento, modelagem, arquitetura e AGENTS.md. A base de equipamentos é permanente. Recebimento físico é evento de custódia vinculado à OS e ao ativo, inclusive com OS ainda em rascunho e sem proposta. O equipamento pode ser cadastrado ou selecionado durante recebimento e execução em campo. Em campo, o recebimento físico é opcional. O técnico autorizado pode complementar especificações durante a execução. Resultados metrológicos pertencem às ocorrências de execução.

A modelagem conceitual de custódia foi atualizada para admitir o vínculo à OS e ao equipamento antes de existir um item de execução. A exigência de informações técnicas aplicáveis foi incluída no aceite de DEV-020 e o recebimento na DEV-017. Os fluxos correspondentes permanecem nas tarefas futuras do planejamento. As tabelas, dados, versões e relações já existentes na DEV-011 suportam os ajustes, sem migrations adicionais.

## Validação

| Verificação | Resultado |
|---|---|
| PHP Herd CLI e FPM | 8.5.1, extensões previstas verificadas |
| Composer validate --strict / check-platform-reqs --lock | Aprovados |
| Suíte integral, MySQL dedicado, Chromium e Redis reais | 131 testes, 1.060 asserções, 19,25 s |
| Laravel Pint --test | Aprovado |
| npm run build | Aprovado, Vite 8.4.4 |
| git diff --check | Aprovado |

Comando da suíte: `PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" PDF_TEST_REDIS=true php artisan test`.

A cobertura revisada em `AssetTest`, `AssetTypeTest`, `TenantScopeTest` e `ShellAccessTest` inclui criação sem especificações, complementação vazia/parcial, entradas inválidas, modo completo de validação, preservação de especificações e versões em edições básicas, bloqueio de conflitos concorrentes de valor e tipo, preservação do conteúdo no formulário, autorização e isolamento na nova página/Action, salvamento HTTP real e visibilidade de módulos autorizados.

## Evidências visuais

Capturas do Filament real em Chromium, desktop 1440 × 1000 e celular 390 × 844. Foi criado pelo navegador um equipamento fictício com cliente e tipo, sem TAG, série ou especificações. A complementação de somente um campo decimal foi salva apesar dos demais campos do schema marcados como obrigatórios para a conferência. O valor persistido foi conferido ao reabrir a edição técnica no celular. A largura do documento foi verificada em ambas as resoluções. A conta temporária das capturas foi desativada.

| Tela | Desktop | Mobile |
|---|---|---|
| Navegação | [Desktop](desktop-menu.png) | [Mobile](mobile-menu.png) |
| Cadastro básico | [Desktop](desktop-cadastro-basico.png) | [Mobile](mobile-cadastro-basico.png) |
| Detalhe e seção técnica | [Desktop](desktop-detalhe.png) | [Mobile](mobile-detalhe.png) |
| Edição técnica independente | [Desktop](desktop-especificacoes.png) | [Mobile](mobile-especificacoes.png) |

A homologação interativa permanece disponível no [tenant Atlas Demo](http://send.test/app/ui-preview-atlas/assets), com os equipamentos anteriores preservados.

**Próxima etapa:** aguardar autorização específica para DEV-012.
