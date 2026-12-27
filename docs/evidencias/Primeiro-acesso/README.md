# Cadastro da empresa e primeiro acesso

[Primeiro deploy](../../planejamento/primeiro-deploy.md) · [Equipe e permissões](../../modulos/administracao/SEND-PRD-Equipe-e-Permissoes-v1.0.md) · [Estado atual](../../planejamento/estado-atual.md)

**24/12/2026 · DEV-006 · RF-01, RF-15 · CA-01 · RN-TEN-002/003/006/007, RN-ACL-001/002/006, RN-AUD-001/002 e EQ-01 a EQ-07.** Verificação automatizada local no PHP 8.5.1, MySQL 8.4 em `send_test` e Chrome instalado no Mac. Dados fictícios, sem envio de e-mail.

## Comportamento verificado

| Cenário | Resultado |
|---|---|
| Super Admin cadastra uma nova empresa | [Cadastro direto](../../../tests/Feature/Platform/DirectOwnerTest.php) com titular único e três perfis. Sem vínculo para o operador SaaS, sem convites e sem dados de clientes, equipamentos, serviços, tipos de instalação ou setores. |
| Acesso e delegação | Proprietário em acesso total, restrições pelos três perfis, outro tenant inacessível e nenhuma aprovação técnica automática. Funcionários sem acesso às ações SaaS. |
| Identidade existente e falha parcial | Recusa de e-mail duplicado, identidade preservada e transação desfeita em falha de criação dos perfis. |
| Senha temporária | Login comum não aceita o segredo. A troca exige confirmação e senha diferente. Expiração, reemissão e suspensão impedem uso da credencial anterior. A troca consome a credencial. A reemissão posterior é negada. |
| Navegador | [PHPUnit](../../../tests/Feature/Platform/FirstAccessBrowserTest.php) e [Puppeteer](../../../tests/Browser/owner-first-access.cjs) exercitam o formulário no desktop e celular, janela com credencial, fechamento sem retenção no HTML, entrada por teclado e troca. O teste usa respostas reais do Livewire na transação de teste e valida a autenticação no servidor. |

## Acesso e migração

O controle do cadastro continua em `TenantPolicy::create`. A reemissão usa `inviteAdministrator` e revalida titularidade e situação da conta. A edição empresarial continua em **Administração e equipe**, com `roles.manage` e `roles.assign`. Os modelos iniciais reutilizam **Solicitações**, **Propostas comerciais**, **Ordens de serviço**, **Cadastros**, **Recebimento e execução** e **Certificados**. Nenhuma chave nova.

A [migration 000010](../../../database/migrations/2026_12_24_000010_owner_first_access.php) foi aplicada isoladamente em `send_dev` e confirmada por `migrate:status`. As duas colunas aceitam nulo. Nenhuma conta local foi criada ou redefinida na implantação. Para voltar à aplicação anterior, preservar as colunas e resolver os primeiros acessos pendentes antes de retirar o suporte à troca.

## Validação e limites

- `composer validate --strict`, `composer check-platform-reqs --lock`, `vendor/bin/pint --test` nos arquivos alterados da entrega e `npm run build` passaram.
- O primeiro teste de navegador detectou que o Livewire conservava a senha em um atributo após fechar a janela. A correção remove esse dado do evento e do HTML. O teste passou após a correção.
- A regressão ampliada em `tests/Feature/Platform`, `tests/Feature/Authorization`, `tests/Feature/Filament`, `tests/Unit/PermissionGroupsTest.php` e `tests/Feature/Assets/AssetTest.php` teve 112 de 113 testes aprovados. O [teste de tema](../../../tests/Browser/theme.cjs) media o nome da empresa em 390 px enquanto o texto ainda tinha largura e altura zero. O teste passou a aguardar a visibilidade do próprio texto, mantendo todas as verificações de tamanho e reticências.
- Após o ajuste, a repetição de `ShellAccessTest`, `DirectOwnerTest` e `FirstAccessBrowserTest` passou com 18 testes e 240 asserções. A suíte ampliada usou `php -d memory_limit=768M vendor/bin/phpunit` e `PDF_CHROME_PATH` apontando para a instalação local. O limite padrão de 128 MB era insuficiente para o conjunto. O teste de grupos de permissões também passou isoladamente.
- O ensaio com a base operacional vazia, o checklist da Visão geral, a liberação dos módulos fora da prévia, o SMTP dos demais fluxos e o aceite da SEND continuam pendentes.
