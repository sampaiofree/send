# Movimentação de equipamentos

27/12/2026 · ATV-04 · RF-03/07/10/16 · CA-01/05 · RN-EXE-005 e RN-MOV-006

Em **Cadastros → Equipamentos**, **Lista de equipamentos** continua sendo o cadastro. **Movimentação** abre na lista de equipamentos ainda na empresa, da entrada mais antiga para a mais recente. O painel mostra cliente, identificação, tempo de permanência e a etapa que explica a situação. Por exemplo, um equipamento pode estar em uma solicitação sem proposta, em execução ou liberado para devolução. A ficha do atendimento só tem atalho para quem pode consultá-la.

| Tela com dados de teste | Computador | Celular |
|---|---|---|
| Consulta com entradas e devolução parcial | [1366 px](painel-1366.png) | [390 px](painel-390.png) |
| Ver demonstração | [1366 px](demonstracao-1366.png) | [390 px](demonstracao-390.png) |

## Como ler as contagens

Cada indicador conta equipamentos distintos da empresa ativa. Um mesmo equipamento pode aparecer em mais de um indicador. Somar as etapas não produz o total físico. A pesquisa filtra apenas a lista selecionada.

| Indicador | Critério |
|---|---|
| Na empresa | Recebidos sem devolução posterior, inclusive antes da proposta ou após cancelamento. Conferir a condição e liberar para devolução mantêm o aparelho na empresa. |
| Entradas hoje e Saídas hoje | Equipamentos com o respectivo movimento no dia local da empresa. Se um aparelho sair e voltar, aparece em ambos. O tempo de permanência recomeça na nova entrada. |
| Cadastrados | Base de equipamentos dos clientes, inclusive inativos e sem movimentação. |
| Aguardando recebimento | Equipamentos fora da empresa vinculados a serviço de laboratório em solicitação, proposta ou OS vigente sem movimento naquele atendimento. Exclui quantidades ainda sem identificação e trabalho externo. Executar um serviço não registra a entrada. |
| Aguardando execução | Na empresa, com OS liberada e serviço pendente ou vinculado a iniciar, sem outro em execução nessa OS. |
| Em execução | Na empresa com serviço em andamento na OS correspondente. |
| Aguardando certificação | Na empresa com serviço realizado na OS ativa, documento obrigatório sem publicação vigente e sem dispensa ou outra destinação vigente. |
| Certificados | Na empresa, com documento publicado e PDF final pronto na OS correspondente, sem outra publicação obrigatória pendente para o equipamento. A aprovação por si só mantém a pendência. |
| Aguardando devolução | Liberação para devolução registrada, com entrega física ainda pendente. |
| Entregues | A última movimentação é a devolução ao cliente. |

## Acesso e demonstração

Em **Equipe e permissões → Perfis → Cadastros**, combinar **Gerenciar equipamentos** (`assets.manage`) e **Consultar movimentação de equipamentos** (`assets.view_movement`). A atualização do catálogo usa `php artisan db:seed --class=PermissionSeeder`. Preservar perfis existentes. O painel não concede autorização para registrar custódia, executar serviços ou consultar documentos.

No acesso total do proprietário, **Ver demonstração** mostra onze indicadores com valores de exemplo, incluindo 1.280 cadastrados e 86 na empresa. Selecionar um indicador troca a amostra. A faixa de dados fictícios permanece visível. Pesquisa, paginação e links da tabela ficam fora da amostra. **Sair da demonstração** ou recarregar retoma a consulta real. O sistema não grava exemplos nem reserva números.

## Verificação local

PHP 8.5.1 do Herd, MySQL 8.4 em `send_test`, Vite e Chrome local via Puppeteer. As capturas usam registros fictícios dentro da transação dos testes. Em `send_dev`, o PermissionSeeder atualizou o catálogo sem modificar permissões dos perfis.

- [Consulta](../../../../tests/Feature/Assets/AssetMovementTest.php) e [página](../../../../tests/Feature/Assets/AssetMovementPageTest.php) cobrem isolamento, atuação restrita, revogação durante a consulta, pesquisa, paginação, fuso, reentrada, cancelamento, modalidades, dois serviços e dispensa documental.
- [Navegador](../../../../tests/Browser/theme.cjs) verifica o painel em 320, 390, 820, 1024 e 1366 px, teclado, seleção, busca vazia, limpeza, amostra e retorno à consulta. A variável `SEND_MOVEMENT_SCREENSHOTS` indica a pasta de capturas do teste `equipment_movement` de ShellAccessTest.
- A validação com a SEND e a medição com volume de produção continuam [pendentes](../../../planejamento/pendencias.md).

### Resultados de 27/12/2026

- `php -v`, `php -m`, `composer validate` e `composer check-platform-reqs --lock` confirmaram a plataforma CLI local e os requisitos do lock. Não houve instalação de dependências nem migração nova.
- `vendor/bin/phpunit tests/Unit/PermissionGroupsTest.php` passou. A suíte do navegador também verificou a categoria Cadastros em Perfis.
- `php -d memory_limit=512M vendor/bin/phpunit tests/Unit/PermissionGroupsTest.php tests/Feature/Assets tests/Feature/Custody/AssetCustodyTest.php tests/Feature/Authorization/TeamSettingsTest.php tests/Feature/Filament/ShellAccessTest.php` executou 62 testes. O único erro foi de sincronização do teclado ao abrir Configurações no celular. O teste passou a aguardar a abertura da lateral e o foco no botão. O limite de memória valeu apenas para o processo de teste.
- `php -d memory_limit=512M vendor/bin/phpunit tests/Feature/Filament/ShellAccessTest.php tests/Feature/Proposals/CommercialIntegrationTest.php tests/Feature/Certificates/CertificateDraftTest.php --filter "ShellAccessTest|test_equipment_movement"` passou após o ajuste, com 14 testes e 164 asserções. Inclui a suíte inteira de navegação e os cenários de aceite, continuidade da entrada, publicação, cancelamento e entrega. Ao todo, 64 testes distintos passaram nas rodadas.
- `vendor/bin/pint --test` nos arquivos PHP alterados, `node --check` nos dois scripts de navegador, `npm run build` e `git diff --check` nos arquivos da entrega passaram.
