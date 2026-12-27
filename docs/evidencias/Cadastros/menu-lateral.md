# Menu lateral de Cadastros

24/12/2026 · RF-02 a RF-04, RN-TEN-002 e RN-ACL-001 · [Mapa de telas](../../ux/Mapa_Telas_Navegacao_MVP.md#3-superfícies-e-menus) · [Navegação empresarial](../../../app/Providers/Filament/AppPanelProvider.php)

O menu exibe os itens abaixo na ordem indicada, conforme o vínculo ativo. As permissões permanecem na categoria **Cadastros**. Os caminhos são relativos a `/app/{tenant}`.

| Item | Caminho | Permissão |
|---|---|---|
| Clientes | `/customers` | `customers.manage` |
| Equipamentos | `/assets` | `assets.manage` |
| Instalações e setores | `/settings/locations` | `location_catalog.manage` |
| Tipos de equipamentos | `/settings/asset-types` | `asset_types.manage` |
| Catálogo de serviços | `/settings/services` | `services.manage` |

O rótulo curto de Tipos de equipamentos vale para a lateral. A página mantém o título completo. A ação **Categorias** continua dentro do Catálogo de serviços. A ficha do cliente mantém suas próprias instalações. Configurações conserva Empresa, Padrões da proposta, Comunicações, Numeração de documentos, Equipe e permissões e Auditoria. Grupos vazios ficam ocultos.

## Verificação local

Em PHP 8.5.1 e MySQL 8.4 de testes, [ShellAccessTest](../../../tests/Feature/Filament/ShellAccessTest.php) e `PermissionGroupsTest` passaram com 10 testes e 89 asserções. O cenário `test_registry_menu_follows_the_owners_selected_profile` de [ActingModeTest](../../../tests/Feature/Authorization/ActingModeTest.php) passou com 7 asserções. A cobertura inclui acesso total e restrito do proprietário, perfis diferentes da mesma conta em empresas distintas, recusa por URL e omissão de grupos vazios.

O [teste no Chrome](../../../tests/Browser/theme.cjs) verificou os rótulos e a ordem dos dois grupos em 1440 e 390 px. Também passaram a validação do Composer, os requisitos de plataforma, Pint nos arquivos PHP alterados, `node --check tests/Browser/theme.cjs`, o build com saída temporária e `git diff --check` nos arquivos acompanhados da mudança.
