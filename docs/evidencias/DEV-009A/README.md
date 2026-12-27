# DEV-009A · Menu da ficha do cliente

**Verificação local · 24/12/2026.** PHP 8.5.1 do Herd, MySQL 8.4 na base de testes, Vite e Chrome em modo headless. Dados fictícios de empresa de demonstração. A homologação com a SEND continua pendente.

[Escopo e critérios](../../modulos/cadastros/menu-do-cliente.md) · [Contatos no desktop](contatos-1366.png) · [Menu no celular](menu-390.png) · [Contatos no celular](contatos-390.png)

## O que conferir

| Cenários | Cobertura |
|---|---|
| 01 e 02 | A ficha abre em Dados cadastrais. Os links das cinco seções usam `aba`. Consulta pelos antigos índices 0, 1 e 2, retorno com pesquisa e situação, salvamento e cancelamento da edição em Contatos. |
| 03 a 05 | Proprietário, perfil com Clientes, perfil com Equipamentos e combinação dos dois. Revogação de Equipamentos após abrir a lista, portal desabilitado, histórico do cliente inativo e bloqueio de Novo equipamento. |
| 06 | Navegação com Enter nas cinco seções a 1366 e 390 px. Abertura e fechamento do menu móvel com Escape. Conferência do nome longo, situação, seção ativa, ausência das abas e largura da tabela de contatos. |
| 07 | Edição em 1440 e 390 px, preservação após Escape, aviso ao recarregar a aba e descarte com navegação lenta para a seção de origem. Os testes de cadastro exercitam validação e salvamento nos painéis laterais. |
| 08 | Inspeção de SQL na tentativa de abrir Equipamentos sem permissão. A página volta aos dados sem buscar contatos nem equipamentos. Não houve medição de desempenho em volume representativo. |

Os testes de navegador usam páginas renderizadas pelo Laravel com sessão de teste e arquivos locais do build. O teste de navegação simula uma fila vazia de notificações. A alteração de dados e as autorizações são exercitadas por testes PHP e Livewire. Nenhum convite real foi enviado.

## Reprodução

Executar o build antes dos testes de navegador. Usar o Chrome configurado em `PDF_CHROME_PATH` ou `PUPPETEER_EXECUTABLE_PATH`. Para guardar novas imagens, apontar `CUSTOMER_CAPTURE_DIR` para uma pasta de trabalho separada.

- [Seções e parâmetros permitidos](../../../tests/Unit/CustomerSectionsTest.php)
- [Acesso, navegação e edição](../../../tests/Feature/Customers/CustomerNavigationTest.php)
- [Navegação no Chrome](../../../tests/Browser/customer-navigation.cjs)
- [Descarte com navegação lenta](../../../tests/Browser/discard-changes.cjs)

## Resultados

- `composer validate` e `composer check-platform-reqs --lock` passaram com PHP 8.5.1. O Pint passou nos 11 arquivos PHP da entrega e `npm run build` concluiu.
- `vendor/bin/phpunit` com PermissionGroupsTest, CustomerSectionsTest e SimplifiedInterfaceTest passou com 9 testes e 51 asserções.
- `vendor/bin/phpunit` com CustomerNavigationTest, CustomerInterfaceTest, CustomerPhonesTest, PortalIdentityTest e AssetTest passou com 30 testes e 596 asserções na primeira regressão completa. Os bloqueios na preparação de permissões em tentativas anteriores não se repetiram nessa execução.
- Na rodada complementar passaram a mudança de situação com retorno à seção, a navegação no Chrome com voltar, avançar e recarregar, o isolamento entre cadastros e a edição do cliente dentro de Atendimentos. O teste de acesso cruzado em Atendimento teve impasses de lock ao criar dados fictícios. A repetição isolada passou com 19 asserções, sem ajustes no banco. Ao todo, 43 testes distintos passaram nas rodadas, contando uma só vez a navegação no Chrome.
