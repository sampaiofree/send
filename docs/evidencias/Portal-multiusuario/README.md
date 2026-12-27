# Portal do Cliente Multiusuário · 24/12/2026

[Escopo e critérios AC01–AC28](../../modulos/portal/SEND-PRD-Portal-do-Cliente-Multiusuario-v1.0.md) · [Computador, 1366 px](meus-certificados-1366.png) · [Celular, 390 px](meus-certificados-390.png)

Validação local com registros fictícios. A [captura no Chromium](../../../tests/Browser/portal-certificates.cjs) usa a resposta autenticada do teste da matriz, CSS do build local, filtros abertos por teclado e seleção da página inteira. Login, troca de cliente e transferência de arquivos são exercitados pelas requisições HTTP de teste. As ações internas são verificadas por Livewire. A homologação do cliente permanece pendente.

## Acesso observado

| Pessoa | Escopo | C-101 | C-102 | C-103 | C-104 retido | Total |
|---|---|---|---|---|---|---|
| Ana | Restrito | Sim | Não | Sim | Não | 2 |
| Bruno | Restrito | Não | Sim | Sim | Não | 2 |
| Carla | Total | Sim | Sim | Sim | Não | 3 |

Os identificadores C-101 a C-104 representam os quatro cenários do PRD. A emissão gera a numeração de demonstração normal. O [teste de certificados](../../../tests/Feature/Certificates/CertificateDraftTest.php) compara contagem, busca, visualização, PDF e ZIP. Confere também a recusa de um lote após remoção de acesso e de um lote de outra pessoa.

Em **Cadastros**, `customers.manage` permite gerir contatos, convites e escopo total. Em **Certificados**, `certificates.publish` permite publicar, reter, liberar, conceder ou retirar acesso pessoal em lote e solicitar entregas. O primeiro envio pode convidar um contato restrito. Para convidar alguém com acesso total, exige-se também gestão de clientes. Nenhum perfil recebe chaves novas.

## Mensagens simuladas

| Destino fictício | Assunto | Ação |
|---|---|---|
| Contato novo | Ativar meu acesso ao portal | Ativar meu acesso, uso único em até 30 minutos |
| Vínculo ativo | Certificado disponível no portal | Acessar portal |
| Recuperação | Redefinir senha do portal | Usar o link temporário para criar nova senha |

As mensagens usam o transporte Laravel `array` em memória. Não há entrega real nem caixa persistente na prévia. O estado aceito indica somente aceitação pelo transporte. O job `DeliverCertificate` usa a fila `certificates` após o commit, com uma operação por revisão e destinatário. Uma mudança de versão da política ou do contato suprime avisos pendentes. Após falha, conferir o resultado por pessoa antes de pedir novo envio.

## Transição e reversão

1. Manter a prévia fechada ao tráfego durante a atualização e drenar os workers antigos. Conferir a cópia isolada e a configuração efetiva da prévia. A [migração](../../../database/migrations/2026_12_24_000004_multi_user_portal.php) preserva a unicidade da conta por cliente e remove a limitação de uma pessoa ao final. A [conversão](../../../app/Services/Portal/TransitionPortalAccess.php) associa apenas correspondências individuais normalizadas no mesmo cliente. Convites legados sem associação comprovada são invalidados.
2. Consultar internamente `portal_transition_reports` por `tenant_id`. O resumo registra vínculos ativos e inativos, convites, contatos duplicados, IDs sem correspondência, publicações vigentes e concessões. Nenhum relatório é exposto pelo portal. Conflitos de vínculo bloqueiam a prestadora. Antes de liberar, verificar a titularidade, corrigir o cadastro e conciliar os vínculos e autorizações com rastreabilidade. Manter o bloqueio até a revisão administrativa. Não apagar o relatório para repetir a conversão.
3. Comparar os totais com o legado. Somente a conta ativa identificada recebe concessões pessoais para os documentos então disponíveis. Documentos sem exposição comprovada ficam retidos. Teste sintético de transição com tabela temporária de políticas na conexão MySQL de teste verifica conversão, ausência de envio e repetição após revogação.
4. Em caso de reversão, suspender a prévia e a fila de entregas. Preservar tabelas, vínculos, hashes, histórico e relatórios. Não executar rollback destrutivo, recriar a unicidade por cliente ou expor a aplicação antiga com leitura por empresa. Subir versão compatível com as políticas atuais e conferir a matriz antes de reabrir.

O portal exige ambiente local ou de teste, prévia habilitada, prestadora ativa com prefixo `ui-preview-` e ausência de bloqueio. Para bases maiores, medir o custo de conferir a integridade dos arquivos filtrados antes da contagem. A entrega do ZIP reconfere as fontes e o próprio arquivo. Produção, transporte externo e homologação técnica seguem fora desta validação.

## Reprodução dos testes

Ambiente local com PHP 8.5.1, MySQL 8.4 em `send_test`, extensões verificadas com `php -m` e Chromium Headless Shell local. Definir `PDF_CHROME_PATH` e `PUPPETEER_EXECUTABLE_PATH` com o executável disponível. Usar um `TEST_TOKEN` próprio separa a pasta dos discos simulados de outros processos PHPUnit. Evitar suítes simultâneas no mesmo MySQL.

```sh
composer validate
composer check-platform-reqs --lock
vendor/bin/pint --test
npm run build
TEST_TOKEN=portal24 php -d memory_limit=512M vendor/bin/phpunit tests/Feature/Customers tests/Feature/Certificates tests/Feature/Executions/ExecutionItemTest.php tests/Unit/PermissionGroupsTest.php tests/Unit/SimplifiedInterfaceTest.php
PORTAL_CAPTURE=1 TEST_TOKEN=portal24 php -d memory_limit=512M vendor/bin/phpunit tests/Feature/Certificates/CertificateDraftTest.php --filter test_portal_matrix
```

A primeira execução conjunta atingiu os 128 MiB do PHP. Em nova execução houve bloqueios concorrentes no MySQL e desaparecimento de arquivos de teste no disco compartilhado. Após separar o armazenamento, o recorte de portal, identidade e cancelamento passou com 8 testes e 339 verificações. Outros 8 testes de certificados repetidos passaram com 206 verificações. O teste de ativação em duas conexões MySQL confirmou um único vínculo e um único aceite. O teste de envio simulou uma falha entre três contatos, repetiu os trabalhos e conferiu a supressão depois de reter e liberar. Composer, Pint e build passaram.

**Última execução conjunta.** Dos 105 testes selecionados, 103 passaram e dois foram interrompidos por deadlocks MySQL 1213 ao preparar os registros fictícios. O PHPUnit contabilizou 2.068 verificações nessa execução. Os dois casos, revisão publicada e idempotência de rascunho, passaram na repetição isolada com 67 verificações. Não houve uma execução única com os 105 verdes.

## WhatsApp para certificados

Em 24/12/2026, com PHP 8.5.1 e MySQL local, o PHPUnit executou ArchivePortalTest, CertificateDraftTest e ProposalSharingTest com filtro `portal_|ArchivePortalTest|chait`. Passaram 11 testes com 319 asserções. O teste Livewire cobriu o aviso exclusivo por WhatsApp e o atalho ao cadastro sem destinatário elegível. A fila simulada verificou o conteúdo do aviso, a combinação de canais, deduplicação, confirmação, seleção inválida e supressão por mudança de telefone ou revogação do acesso. Pint e `npm run build` passaram. Sem disparo externo ou homologação de recebimento.
