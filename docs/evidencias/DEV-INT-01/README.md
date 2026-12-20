# DEV-INT-01 · Configurações → Integrações

PRD v1.0 de 20/12/2026. Acesse `/app/{tenant}/settings/integrations` com conta, empresa e vínculo ativos e permissão `company.manage`.

| Situação | O que significa |
|---|---|
| Não configurado | Nunca foi salvo. Abrir a tela não cria registros. |
| Desativado | Os dados estão preservados. O teste está bloqueado. |
| Pendente de teste | A configuração vigente está habilitada e ainda não foi verificada. |
| Teste concluído | O SMTP aceitou o e-mail ou o Chait confirmou a captura do exemplo. |
| Falha no teste | A tentativa não foi confirmada. Abra **Ver orientação**. |

A aceitação pelo servidor SMTP não garante chegada à caixa de entrada. A captura pelo Chait não comprova a titularidade do workspace, a execução de fluxos ou a entrega de WhatsApp. Nenhuma situação dispara comunicações de negócio.

## Preparação

- A migração incremental `2026_12_20_000055_create_tenant_integrations` cria uma tabela vazia. A reversão impede a exclusão de registros. Preserve a chave de criptografia da aplicação.
- Use HTTPS para configurar credenciais. O formulário permanece fechado em HTTP. No Herd, use o domínio local protegido. O painel requer PHP 8.5, OpenSSL, cURL, `proc_open`, PHP CLI 8.5 acessível pelo FPM e cache compartilhado Redis. Verifique se o CLI dispõe das autoridades certificadoras aplicáveis.
- Defina `CHAIT_ALLOWED_HOSTS` com os nomes completos da instalação autorizada, separados por vírgulas. Um exemplo fictício é `hooks.example.com,hooks2.example.com`. Não inclua protocolo, porta, caminho, chave ou curinga. O valor vazio permite desativar um cadastro existente e bloqueia cadastro, habilitação e teste do Chait. O SMTP continua independente.
- Não inclua o conteúdo das requisições Livewire, dados da conexão ou respostas dos provedores em logs de aplicação, proxy ou monitoramento. Consulte as recomendações da OWASP sobre [destinos externos](https://cheatsheetseries.owasp.org/cheatsheets/Server_Side_Request_Forgery_Prevention_Cheat_Sheet.html) e [dados excluídos de logs](https://cheatsheetseries.owasp.org/cheatsheets/Logging_Cheat_Sheet.html#data-to-exclude).

## Homologação local com dados fictícios

1. Abra a página em duas empresas. Confira a ordem do menu e os dois canais. Tente acessar com conta sem permissão, administrador da plataforma sem vínculo ou vínculo inativo.
2. Em HTTPS, preencha o SMTP. Alterne entre STARTTLS e TLS implícito e confira as sugestões 587 e 465. Informe uma porta personalizada e confira sua preservação. Desmarque **Habilitar integração** e salve. Confira o fechamento do painel, a ausência de teste e o estado desativado.
3. Habilite o canal. Confira a pendência. Edite somente a senha e pressione Escape. Confira uma única confirmação. Pressione Escape novamente e confira a preservação. Informe um host inválido e salve. Confira o erro local, o campo de senha vazio e os demais campos preservados.
4. Altere o servidor e deixe a senha vazia. Confira a exigência de nova senha. Ao alterar apenas o remetente, confirme que é possível preservar a senha. Confira que alterações efetivas removem o resultado anterior e que um cadastro idêntico o preserva.
5. Abra o exemplo do Chait. Confira os cinco campos fixos. Use apenas um domínio autorizado e confira o workspace antes de salvar. Reabra a edição e confira que a URL nunca aparece. Verifique a independência do SMTP.
6. Em duas abas, edite a mesma versão. Confirme que a gravação antiga é recusada. Desative o canal pelo menu de contexto, confira a confirmação e a nova pendência ao habilitar. Repita em tela móvel e por teclado.
7. Verifique os eventos com uma conta que possua `audit.view`. Confira as ações `integration.created`, `updated`, `enabled`, `disabled`, `test_started`, `test_completed` e `test_discarded` sob o prefixo `integration.`. Somente a conclusão da tentativa na versão vigente pode confirmar sucesso.

## Testes externos pendentes de ambiente autorizado

- Use exclusivamente um administrador de teste com caixa de e-mail própria e uma conta SMTP dedicada. Confirme o endereço exibido e acione **Enviar e-mail de teste** uma vez. Compare o aceite SMTP com a chegada efetiva, inclusive na pasta de spam.
- Use um webhook externo dedicado no workspace de teste. Coloque-o em modo **Teste** no Chait. A captura pode substituir o exemplo anterior. Acione **Enviar teste** uma vez e confira a amostra. Somente HTTP 200 com objeto JSON e `status` igual a `received` verifica o canal.
- Em caso de conclusão inconclusiva, confira o destino antes de tentar outra vez. Há uma tentativa simultânea e até três tentativas em 60 segundos por empresa e canal. A aplicação não repete envios automaticamente.

## Testes automatizados

| Critérios | Cobertura |
|---|---|
| CA-INT-01 a 05 | Página, Gate, ações, adulteração do estado, escopo por empresa, versões e substituição de segredos |
| CA-INT-06 a 09 | Configuração real do transporte SMTP sem abrir socket, mensagens de teste, respostas HTTP simuladas, DNS misto e limites de resposta |
| CA-INT-10 a 12 | Bloqueio simultâneo, janela móvel, mudança durante a conexão, falha de conclusão, revogação, criptografia, auditoria, isolamento e regressão dos convites |
| CA-INT-13 | Recebimento, formalização, aceite e publicação com os canais habilitados e chamadas aos adaptadores proibidas |
| CA-INT-14 | Chrome a 1440 e 390 px com HTML autenticado e atualizações Livewire encaminhadas ao próprio PHPUnit, incluindo teclado, Escape e navegação atrasada em 1,6 s |

O MySQL 8.4 de testes é `send_test`. A resolução A/AAAA, a comunicação SMTP e as respostas do Chait são simuladas. Os testes de integração usam cache em memória para controlar o tempo. O teste de concorrência do canal intercala operações durante a conexão simulada. Os testes de regressão do projeto também usam Redis e Chrome. Execute as suítes em sequência para evitar concorrência sobre as mesmas tabelas e arquivos de teste.

```sh
export PDF_CHROME_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
php -d memory_limit=512M vendor/bin/phpunit tests/Feature/Integrations
PDF_TEST_REDIS=true php -d memory_limit=512M vendor/bin/phpunit
vendor/bin/pint --test
npm run build
git diff --check
```

## Resultado local de 20/12/2026

- PHP 8.5.1 do Herd na CLI e no FPM. `php -m`, `php85-fpm -m`, `composer validate` e `composer check-platform-reqs --lock` conferidos. Sem instalação de dependências.
- Migração 000055 aplicada em `send_dev` e `send_test` no MySQL 8.4.13 local. A tabela de desenvolvimento permaneceu vazia.
- A regressão com Chrome e Redis passou com 329 testes e 5.364 asserções em 4 min 16 s. O limite inicial de 128 MB e o Chrome ausente do cache foram resolvidos com os parâmetros acima. A execução isolada evitou conflitos de bloqueio e armazenamento temporário observados na sobreposição de suítes.
- Após incluir a espera pelo bloqueio do banco no prazo da tentativa, alinhar as colunas e ampliar a cobertura de horário, confirmação do Chait e sugestão de portas, a rodada direcionada passou com 27 testes e 442 asserções. O filtro usado foi `--filter 'IntegrationSettingsTest|test_receipt_policy_joins_original_events|test_publication_preserves_exact_approved|AdministratorInvitationTest'`. Os testes de navegador validaram que uma porta personalizada permanece ao mudar a segurança.
- Pint, build Vite e verificação de espaços do Git passaram. A busca pelos marcadores de credenciais e respostas fictícias no log local retornou zero ocorrências.
- O ambiente de desenvolvimento está sem domínios do Chait configurados. Nenhum teste foi enviado a serviços externos. A homologação com provedores reais permanece pendente.

| Capturas com dados fictícios | Computador | Celular |
|---|---|---|
| Integrações | [1440 px](integracoes-1440.png) | [390 px](integracoes-390.png) |
| Edição SMTP | [1440 px](smtp-1440.png) | [390 px](smtp-390.png) |
