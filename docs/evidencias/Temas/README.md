# Tema dos painéis do SEND

22/12/2026 · RF-16 · UX-16 · Verificação local com dados fictícios

No canto superior direito, abra o avatar e escolha o sol (claro), a lua (escuro) ou o monitor (sistema). O modo inicial é claro, mesmo se o sistema estiver em modo escuro. A opção do sistema acompanha as mudanças do dispositivo com a página aberta.

O [tema compartilhado](../../../app/Filament/Support/PanelAppearance.php) usa o seletor nativo do Filament. A escolha fica no armazenamento local do navegador, na chave `filament:theme:mode`. Contas e painéis da mesma origem compartilham a preferência. O portal, a consulta pública e a geração de PDFs ficam fora do ajuste. A escolha de tema não acessa dados empresariais e não requer chave ou categoria de permissão. Continuam valendo os controles de acesso dos painéis (CA-01, RN-TEN-002/003 e UX-15).

## Como conferir

[ShellAccessTest](../../../tests/Feature/Filament/ShellAccessTest.php) fornece as páginas autenticadas e atende as requisições Livewire dentro de transações do MySQL de testes. O [teste de navegador](../../../tests/Browser/theme.cjs) usa contextos novos do Chrome a 1440 e 390 px. Verifica a seleção por teclado, o estado anunciado pelo menu, a altura mínima de 44 px, a persistência após recarregar, a reação a mudanças do sistema e a volta ao claro. Mede também o contraste no tema escuro entre texto e fundo da página, da opção ativa e do cartão de pendências empresarial, com mínimo de 4,5 para 1.

Para reproduzir, configure o Chrome local em `PUPPETEER_EXECUTABLE_PATH` e use o banco isolado `send_test`. Para guardar capturas, defina `SEND_THEME_SCREENSHOTS` com uma pasta de destino existente.

```sh
npm run build
vendor/bin/phpunit tests/Feature/Filament/ShellAccessTest.php --filter=theme_switcher
```

A verificação cobre os cenários indicados. A homologação pela SEND e uma auditoria integral de acessibilidade seguem pendentes.

## Capturas em modo escuro

| Tela | Computador | Celular |
|---|---|---|
| Visão geral | [Menu aberto](app-1440.png) | [Menu aberto](app-390.png) |
| Administração SaaS | [Menu aberto](admin-1440.png) | [Menu aberto](admin-390.png) |
| Itens de Atendimento | [Tabela](itens-pedido-1366.png) | [Edição lateral](itens-pedido-editar-390.png) |
| Fluxo do Atendimento | [Marcos e indicadores](fluxo-aprovacao-1366.png) | [Etapas](fluxo-aprovacao-390.png) |
| Proposta | [Folha A4](proposta-1366.png) | [Ajuste à tela](proposta-390.png) |

## Cenários locais

- PHP 8.5.1 (Herd), MySQL 8.4 em `send_test`, Chrome e Puppeteer. `php -m`, `composer validate`, `composer check-platform-reqs --lock`, `npm run build`, Pint nos arquivos PHP da mudança e `git diff --check` concluídos.
- A execução de Filament, PlatformAdministrationTest, TeamSettingsTest e PermissionGroupsTest cobriu 36 testes. A primeira execução registrou três falhas de navegador. A repetição dos dois seletores e do formulário de perfis passou com 3 testes e 58 asserções. A verificação de descarte em navegação lenta passou na execução inicial.
- [Atendimento](../../../tests/Browser/service-cases.cjs) em 1366, 820 e 390 px. A primeira execução registrou indisponibilidade do arquivo de teste e falha de geometria A4. Com armazenamento de teste separado, passaram Itens e Proposta. Houve um impasse de banco em Fluxo durante execuções simultâneas. Fluxo passou isoladamente com 28 asserções. A captura carrega a paleta do painel antes da primeira renderização Livewire.
- Após o ajuste de contraste das abas, a execução final de `ShellAccessTest` e `test_case_proposal_sheet_shows_saved_terms_and_issues_the_existing_draft` passou com 10 testes e 124 asserções. A suíte integral do projeto não foi executada.
- Para repetir, use `SEND_DARK_MODE=1`, `CASE_CAPTURE_DIR` em uma pasta de saída própria e a opção correspondente de captura de Atendimento. Os cenários usam dados fictícios e renderizador de PDF simulado. A verificação da folha em tela não homologa o PDF de emissão.

```sh
SEND_DARK_MODE=1 CASE_CAPTURE_DIR="$(mktemp -d)" CASE_FLOW_SCREENSHOTS=1 CASE_ITEM_SCREENSHOTS=1 PROPOSAL_SHEET_SCREENSHOTS=1 \
  vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php \
  --filter='test_case_flow_tracks_revisions|test_case_items_quick_changes|test_case_proposal_sheet_shows'
```
