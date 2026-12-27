# Unidades e localização dos equipamentos

26/12/2026 · Verificação local · RF-02/03 · RN-INS, RN-MOV, RN-LOC e revisão das RN-SET no [BRD](../../produto/BRD_2.md#instalações-e-locais-de-atendimento--revisão-aprovada-em-26122026).

## Fluxo entregue

1. Na ficha do cliente ou em **Cadastrar unidade ou instalação**, informar o tipo livre e o nome. O endereço é opcional. As sugestões incluem tipos usuais e até 100 valores distintos da empresa ativa. A opção **Embarcação** preserva a classificação usada pelos modelos atuais.
2. No equipamento, selecionar uma unidade do cliente e preencher **Complemento da localização** quando necessário. É possível salvar só o complemento ou deixar ambos em branco. A pesquisa da lista considera o nome da unidade e o complemento.
3. Na movimentação individual ou em massa, conferir origem, destino, data e autor de cada alteração efetiva. A custódia e o planejamento do atendimento continuam independentes. Rascunhos antigos mostram o setor junto ao detalhe. Documentos publicados, PDFs e eventos anteriores permanecem inalterados.

A rota de gestão de tipos e setores foi retirada. Em **Equipe e permissões → Perfis → Cadastros**, manter unidades exige `customers.manage` e vincular ou mover equipamentos exige `assets.manage`, com as condições de cada origem. As atribuições antigas de `location_catalog.manage` e `sectors.create` permanecem sem efeito. Nenhuma permissão nova.

## Migração e limites

Aplicada a [235907](../../../database/migrations/2026_12_26_235907_simplify_customer_locations.php) em MySQL 8.4 local, nas bases send_test e send_dev. A consulta prévia em desenvolvimento encontrou zero instalações, equipamentos e movimentações. O [teste da conversão](../../../tests/Feature/Customers/LocationMigrationTest.php) usa dados fictícios e verifica texto multibyte de 160 + 255 caracteres, setor sozinho, detalhe “0”, ausência de ambos, repetição sem duplicidade, edição do tipo e transferência após a conversão. As referências anteriores ficam arquivadas conforme o [esquema](../../engenharia/schema.md#localização-de-equipamentos--26122026).

O teste de [rascunho](../../../tests/Feature/Certificates/CertificateDraftTest.php) confere a preservação do conteúdo e do hash quando o texto combinado não muda. O desenho de campos livres dos certificados fica para outra decisão. A homologação da SEND segue o [roteiro](../../planejamento/homologacao.md).

## Verificação local

PHP 8.5.1 via Herd. Conferidos módulos PHP, Composer validate, check-platform-reqs --lock, Pint nos arquivos da entrega, build Vite e ausência da rota em route:list. PermissionGroupsTest passou com uma asserção. Os testes de navegador usaram Chrome instalado com PDF_CHROME_PATH e PUPPETEER_EXECUTABLE_PATH.

A seleção ampla executou 120 testes. Houve um conflito de bloqueio do MySQL ao inserir uma solicitação. O cenário passou nas reexecuções. No teste de navegação móvel, a automação aguardou a abertura da barra lateral e conferiu o foco antes de pressionar Enter. O teste mantém o atraso de navegação e a verificação de descarte sem aviso duplicado.

A execução final direcionada passou com **39 testes e 756 asserções**, incluindo isolamento, autorizações, histórico, compatibilidade de rascunhos, migração, CEP, teclado e descarte em desktop e celular. Comando após configurar o Chrome local:

```sh
php -d memory_limit=1536M vendor/bin/phpunit --filter 'LocationMigrationTest|PermissionGroupsTest|test_.*(location|case_customer_tab|additional_equipment_can_be_registered|inline_registration|inline_options|contextual_registration|retired_case_grants|registry_navigation|edit_returns_to_contacts_after_save_and_slow_discard)'
```

## Endereço da instalação sempre aberto

27/12/2026 · RF-02 · RN-INS-003, 004 e 008 · UX-16

[Desktop, 1366 px](instalacao-1366.png) · [Tablet, 820 px](instalacao-820.png) · [Celular, 390 px](instalacao-390.png)

O formulário compartilhado de unidade ou instalação exibe todos os campos do endereço desde a abertura, sem controle de recolhimento. O endereço continua opcional. O campo **Tipo de instalação** usa a lista de sugestões do navegador e aceita digitação livre. No cadastro rápido da solicitação, permanecem as permissões de consulta e gestão em **Solicitações** e `customers.manage` em **Cadastros** para o cliente autorizado. Sem alteração de permissões ou banco de dados.

Em teste local adicional no Chrome com dados fictícios e respostas do Laravel, o fluxo de Novo atendimento nas três larguras incluiu a seleção de cliente e a abertura de **Cadastrar unidade ou instalação**. A lista do campo continha Embarcação e o tipo Terminal marítimo usado pela empresa de teste. O cadastro aceitou Hangar digitado, sem endereço, e selecionou a unidade no retorno. A apresentação da lista nativa depende do navegador.

Em PHP 8.5.1 e MySQL 8.4 de testes, passaram 25 testes do projeto com 583 asserções em duas execuções. PostalCodeTest, RegistrationActionsTest e PermissionGroupsTest cobriram CEP, acesso e catálogo. CustomerInterfaceTest e o cenário `test_request_and_proposal_save_and_select_the_same_customer_location_fields` de CustomerRequestTest cobriram a edição e o cadastro rápido sem endereço, com o novo tipo sugerido na proposta. Passaram também as verificações do Composer, Pint nos três arquivos PHP da mudança, `node --check tests/Browser/customer-postal-code.cjs`, `npm run build` e `git diff --check` nos arquivos rastreados afetados. Homologação pela SEND pendente.

## Lista de tipos de instalação

27/12/2026 · RF-02 · RN-INS-003 · UX-16

O [campo compartilhado](../../../resources/views/filament/customers/location-type.blade.php) passou a exibir uma seta própria na borda direita. Clicar no campo ou na seta mostra os tipos comuns e até 100 tipos distintos da empresa ativa. A digitação filtra as sugestões sem distinguir acentuação e caixa. É possível aceitar uma opção por clique ou com as setas e Enter. Escape fecha só a lista. Tab mantém o texto digitado. A validação de tipo obrigatório e o limite de 160 caracteres permanecem.

| Largura | Antes de digitar | Sugestões |
| --- | --- | --- |
| 1366 px | [Seta](seta-instalacao-1366.png) | [Lista aberta](tipos-instalacao-1366.png) |
| 820 px | [Seta](seta-instalacao-820.png) | [Lista aberta](tipos-instalacao-820.png) |
| 390 px | [Seta](seta-instalacao-390.png) | [Lista aberta](tipos-instalacao-390.png) |

O [teste de navegador do cadastro de cliente](../../../tests/Browser/customer-postal-code.cjs) verifica a seta antes da digitação, a lista, Escape, a busca por “embarcacao”, a seleção com o teclado e a digitação de “Terminal portuário”. PostalCodeTest confere a gravação no MySQL. CustomerInterfaceTest cobre o isolamento das sugestões. Em verificação local complementar no Chrome com dados fictícios, o cadastro rápido de Novo atendimento permitiu escolher “Terminal marítimo” e salvar “Hangar” sem endereço. Permissão de cadastro mantida em **Cadastros** (`customers.manage`).

A verificação complementar no WebKit também passou nas três larguras, incluindo [toque simulado a 390 px](webkit-tipos-instalacao-390.png) para abrir e fechar a lista e escolher uma opção. O teste usou WebKit local com Playwright. A homologação em aparelhos da SEND permanece pendente. [Resultado da validação conjunta](../DEV-ATD/README.md#modalidade-de-atendimento).
