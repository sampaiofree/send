# Visão geral · Resumo da operação

27/12/2026 · APP-01 · RF-16 · RN-TEN-002/003 · RN-ACL-001/002 · RN-OS-002

[Mapa da tela](../../../ux/Mapa_Telas_Navegacao_MVP.md#filas-da-visão-geral)

## Totais centralizados

[Consulta normal · 1440 px](totais-consulta-1440.png) · [Demonstração · 1024 px](totais-1024.png) · [1280 px](totais-1280.png) · [1440 px](totais-1440.png) · [1920 px](totais-1920.png)

No desktop, cada cartão destaca o total no centro do topo, mantém um ícone de 16 px no canto esquerdo e centraliza o título abaixo do número. **Maior espera** e **Tempo médio** ocupam uma linha cada. Nos cartões mais estreitos, **Máx.** e **Média** preservam espaço para os valores. Por exemplo, **1d 3h** representa um dia e três horas. O traço representa **Sem histórico**. Leitores de tela recebem o texto por extenso. A apresentação em tablet e celular permanece igual. As imagens de desktop abaixo registram versões anteriores.

**Validação local por Codex em 27/12/2026.** PHP 8.5.1, MySQL 8.4 em `send_test` e Chrome. A seleção de `ShellAccessTest`, `ActingModeTest` e `SimplifiedInterfaceTest` passou com 10 testes e 103 asserções. O navegador verificou a centralização, a separação entre ícone, total e título e a disposição de cada métrica em uma linha de 1024 a 1920 px, inclusive com total de quatro dígitos e espera de 365 dias e 23 horas. Também conferiu 820 e 390 px. `npm run build`, `node --check` e `git diff --check` passaram. Cálculos e acessos preservados. Homologação pela SEND pendente.

## Linha única no desktop

[Consulta normal · 1440 px](linha-consulta-1440.png) · [Demonstração · 1024 px](linha-demonstracao-1024.png) · [1366 px](linha-demonstracao-1366.png) · [1440 px](linha-demonstracao-1440.png)

A partir de 1024 px, todos os cartões ficam em uma linha, com totais alinhados e setas da esquerda para a direita. A largura de cada cartão determina como os títulos e os tempos se distribuem. Tablet e celular conservam o fluxo anterior. As capturas de desktop das seções seguintes registram o desenho anterior.

**Validação local por Codex em 27/12/2026.** A seleção de `ShellAccessTest` e `SimplifiedInterfaceTest` passou com 7 testes e 61 asserções em PHP 8.5.1, MySQL 8.4 e Chrome. O teste de navegador conferiu a demonstração em 1024, 1280, 1366, 1440 e 1920 px, com verificação de alinhamento, ordem, largura e separação entre títulos e tempos. Em 820 e 390 px, conferiu a disposição em duas e uma colunas. A consulta normal também preservou os links e o foco por teclado. `npm run build`, `node --check` e `git diff --check` passaram. Sem alterações de permissões, consultas ou cálculos.

## Modo demonstração

| Visão geral | Computador | Tablet | Celular |
|---|---|---|---|
| Consulta normal com o botão **Ver demonstração** | [1440 px](botao-demonstracao-1440.png) | [820 px](botao-demonstracao-820.png) | [390 px](botao-demonstracao-390.png) |
| **Modo demonstração · Dados fictícios** | [1440 px](demonstracao-1440.png) | [820 px](demonstracao-820.png) | [390 px](demonstracao-390.png) |

Na Visão geral, o proprietário em **Acesso total** pode clicar em **Ver demonstração**. O resumo mostra sete cartões de exemplo sem links, incluindo 12 atendimentos cancelados. A faixa identifica a apresentação. A configuração inicial e a criação de atendimento ficam ocultas. A identificação da empresa, o usuário e o menu continuam reais. **Sair da demonstração** ou recarregar a página restaura o resumo da empresa.

**Maior espera** mostra só a duração nos dois modos. Na consulta normal, clicar nessa área abre a fila do cartão. **Atendimentos cancelados** abre uma lista única, filtrada por cancelamento na solicitação, na proposta ou na OS. Cada atendimento aparece uma vez. A navegação anterior à conciliação mantém os destinos por documento.

**Validação local por Codex em 27/12/2026.** PHP 8.5.1, MySQL 8.4 em `send_test`, Chrome e dados fictícios. Na seleção final do PHPUnit, 33 testes passaram com 622 asserções, incluindo `PermissionGroupsTest`. Pint, `git diff --check` e `npm run build` passaram.

- `ActingModeTest` verificou o retorno ao checklist e aos indicadores originais, a ausência de gravações, o bloqueio da alteração direta da propriedade Livewire e a recusa do acesso por perfil e em outra empresa. A demonstração reutiliza a condição de proprietário em acesso total, sem nova permissão delegável.
- `CommercialIntegrationTest` conferiu o total e a lista de três fichas canceladas, uma por etapa. O perfil técnico com consulta a solicitações viu uma ficha. A proposta e a OS cancelada antes da liberação permaneceram fora do alcance desse perfil. O filtro reutiliza os acessos de Solicitações, Propostas comerciais, Ordens de serviço e Recebimento e execução.
- `ShellAccessTest` e `tests/Browser/theme.cjs` verificaram foco, ativação pelo teclado, saída pelo botão, recarga e ausência de links nos cartões de exemplo em três larguras.

Homologação pela SEND pendente.

## Tempos de espera

Registro da primeira versão dos indicadores. As capturas a seguir antecedem a remoção do número em **Maior espera** e a unificação dos cancelamentos.

[Desktop · 1440 px](tempos-1440.png) · [Tablet · 820 px](tempos-820.png) · [Celular · 390 px](tempos-390.png)

O atendimento fictício 14757 aguarda há 8 dias e 3 horas. A passagem já encerrada em Solicitações durou 3 dias e 5 horas e determina a média. O número abre a ficha e o restante do cartão abre a fila. Nos cartões vazios, a linha **Maior espera** fica oculta. As etapas sem passagens encerradas exibem **Sem histórico**. Os cartões de conclusão e cancelamento mantêm apenas o total.

**Validação local por Codex em 27/12/2026.** PHP 8.5.1, MySQL 8.4 em `send_test`, Chrome e dados fictícios. Na seleção final do PHPUnit, 24 testes passaram com 454 asserções.

- `CommercialIntegrationTest` conferiu a escolha da maior espera em caso de empate, o acesso à ficha e a média de 4 dias para duas esperas de aprovação de 2 e 6 dias no mesmo atendimento. O fim de cada espera corresponde ao registro da resposta. Uma revisão vencida, substituída ou cancelada sem resposta durante a vigência fica fora dessa média.
- A OS permaneceu 3 dias e 2 horas em espera, incluindo planejamento e liberação, e 1 hora e 30 minutos em execução. Foram conferidos o encerramento sem execução, o cancelamento no mesmo segundo da criação, o acesso técnico restrito e o isolamento entre empresas. `CustomerRequestTest` verificou o destino na navegação anterior.
- `ShellAccessTest` e `tests/Browser/theme.cjs` verificaram os dois destinos de clique, a disposição dos cartões e as setas nas três larguras, além da ordem de foco com Tab em desktop e celular. Pint, `git diff --check` e `npm run build` passaram.

Os cálculos usam os registros e eventos disponíveis no carregamento, sem filtro de período. Passagens sem datas suficientes ficam fora da média. Permanecem as permissões de Solicitações, Propostas comerciais, Ordens de serviço e Recebimento e execução. Não houve mudança de banco. Homologação pela SEND pendente.

## Sequência de solicitações, propostas e ordens de serviço

[Desktop · 1440 px](fluxo-1440.png) · [Tablet · 820 px](fluxo-820.png) · [Celular · 390 px](fluxo-390.png)

O Resumo da operação apresenta uma sequência única. As setas acompanham a leitura de Solicitações até OS concluídas. Os cancelamentos aparecem no fim com ligação pontilhada. A central de Certificados permanece no menu e os indicadores de certificados saíram da Visão geral. A ação de criação e a configuração inicial preservam as regras de acesso.

O primeiro aceite válido cria a OS em **Aguardando abertura**. O cartão **Aguardando execução** reúne esse status, **Em planejamento** e **Liberada**. Os demais cartões de OS são **Em execução**, **Concluídas** e **Canceladas**. Este último aparece somente com registros autorizados. Foram reutilizadas as permissões de Solicitações, Propostas comerciais, Ordens de serviço e Recebimento e execução.

**Validação local por Codex em 27/12/2026.** PHP 8.5.1, MySQL 8.4 em send_test, Chrome local e dados fictícios.

- CommercialIntegrationTest conferiu as três OS em espera, uma em cada situação. O técnico com acesso a execução viu apenas a liberada. O cancelamento antes da liberação apareceu no perfil autorizado e ficou oculto para o técnico, inclusive ao aplicar o filtro diretamente. A conclusão foi conferida no cenário de encerramento.
- ExecutionItemTest conferiu os links da navegação anterior e uma OS com várias divergências contada uma única vez. CertificateDraftTest verificou as filas documentais fora da Visão geral.
- Antes do ajuste da ordem dos cancelamentos, 18 testes passaram com 384 asserções, incluindo certificados, configuração e acesso. Na conferência final, 15 testes passaram com 358 asserções, incluindo filtros, operação, navegação, permissões e interface. As seleções têm testes em comum.
- ShellAccessTest e tests/Browser/theme.cjs verificaram setas e larguras nas três telas, ordem e foco por Tab no computador e celular. As capturas mostram o cenário sem OS cancelada. Pint, git diff --check e npm run build passaram.

Homologação pela SEND pendente.

## Etapas anteriores da alteração

Antes da sequência única, a Visão geral exibia o total de certificados não publicados e somente as OS liberadas e em execução. As capturas abaixo registram essas etapas.

### Propostas

[Desktop · 1440 × 844](propostas-1440.png) · [Celular · 390 × 844](propostas-390.png)

Em 27/12/2026, o cartão único de propostas deu lugar a três cartões no resumo. Na categoria Propostas comerciais, **Pendentes de ação** exige `proposals.manage`, **Aguardando aprovação** exige `proposals.record_decision` e **Canceladas** exige consulta pela política existente. Não houve novas permissões.

No cenário com os seis status, os totais foram 3, 1 e 1. Rascunho, recusada e vencida apareceram juntas. A aprovada ficou fora. O teste conferiu os atendimentos de cada link e os totais zerados em outra empresa. O teste de navegação anterior conferiu também a virada do dia no fuso da empresa e o início de nova revisão.

**Verificação local por Codex em 27/12/2026.** PHP 8.5.1, MySQL 8.4 em send_test, Chrome e dados fictícios. Passaram 21 testes selecionados do PHPUnit com 503 asserções, incluindo CommercialIntegrationTest, ProposalIssuanceTest, CustomerRequestTest, CertificateDraftTest, ShellAccessTest e PermissionGroupsTest. O Chrome confirmou os seis cartões, a largura e a navegação por Tab com foco visível nos cartões comerciais em ambas as larguras. Pint, git diff --check e npm run build passaram. Homologação pela SEND pendente.

### Verificação anterior à divisão de propostas

[Desktop com quatro cartões](resumo-1440.png) · [Celular com quatro cartões](resumo-390.png)


Codex · PHP 8.5.1 do Herd, MySQL 8.4 na base de testes, Chrome local e dados fictícios. As capturas mostram um perfil com acesso aos quatro cartões e filas sem registros.

- PHPUnit com 25 testes selecionados e 692 asserções aprovadas. SimplifiedInterfaceTest e PermissionGroupsTest cobrem a apresentação e o catálogo. ShellAccessTest e os cenários de CompanySetupTest e ActingModeTest verificam a navegação, configuração inicial e atuação por perfil.
- CustomerRequestTest, ProposalIssuanceTest, ExecutionItemTest e CertificateDraftTest verificam totais, filtros, visibilidade e isolamento. CommercialIntegrationTest verifica criação única, recusa e novo aceite na mesma OS.
- Chrome com Puppeteer em tests/Browser/theme.cjs. Conferidos ordem dos cartões, largura, foco com Tab e contraste no tema escuro.
- composer validate, composer check-platform-reqs --lock, Pint nos arquivos PHP alterados e npm run build passaram.

A homologação pela SEND permanece pendente.
