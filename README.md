# SEND

Aplicação Laravel multiempresa de inspeção, calibração e certificados. Consulte a [documentação](docs/README.md), o [estado das funcionalidades](docs/planejamento/estado-atual.md), as [pendências para análise](docs/planejamento/pendencias.md) e as [instruções de desenvolvimento](AGENTS.md).

Para adicionar **Salvar e selecionar** em um formulário, consulte o [guia de cadastros rápidos do Filament](docs/engenharia/Cadastros_Rapidos_Filament.md).

## Ambiente local

- Laravel Herd com PHP 8.5.x, Composer 2 e Node 22 (22.12 ou superior).
- Docker Compose para MySQL 8.4 e Redis 8.4.
- Aplicação em http://send.test, MySQL em `127.0.0.1:3307` e Redis em `127.0.0.1:6380`.
- Bancos `send_dev` e `send_test`, cada um com seu usuário próprio e sem acesso ao outro banco.

Na primeira instalação, copie `.env.example` para `.env` e `.env.testing.example` para `.env.testing`. Preencha `DB_PASSWORD`, `MYSQL_ROOT_PASSWORD` e `MYSQL_TEST_PASSWORD` em `.env` com três valores aleatórios distintos de 48 caracteres hexadecimais (por exemplo, gerados com `openssl rand -hex 24`). Em `.env.testing`, preencha `DB_PASSWORD` com o valor de `MYSQL_TEST_PASSWORD`. Esses arquivos são ignorados pelo Git.

Execute na raiz do projeto:

```bash
composer install
php artisan key:generate
php artisan key:generate --env=testing
docker compose up -d --build --wait
npm ci
npm run build
```

Os comandos de geração de chave se destinam a instalações novas. Em uma instalação existente, preserve as chaves e senhas. O MySQL cria os bancos/usuários na primeira inicialização do volume do projeto. Se o diretório ainda não for servido pelo Herd, use `herd link send`. Os containers são exclusivos do SEND. Use `docker compose stop` para pausá-los, preservando os volumes.

## Verificações

```bash
composer validate --strict
composer check-platform-reqs --lock
composer audit --locked
php artisan test
vendor/bin/pint --test
npm ci
npm run build
```

A suíte Feature usa MySQL 8.4 em `send_test`. O teste base verifica servidor, base e usuário e aplica migrations pendentes de teste. Há testes transacionais e cenários de concorrência em conexões independentes com dados fictícios. A CI usa MySQL e Redis isolados e os lockfiles. Confira os requisitos de [validação local](docs/planejamento/estado-atual.md#verificação-local).

A base inclui empresas, isolamento, perfis, auditoria, arquivos privados e catálogo de serviços. O fluxo de solicitação, proposta, OS, execução, certificado e portal tem restrições de demonstração. Confira os [limites por ambiente](docs/planejamento/pendencias.md) antes de preparar uma instalação.

## Homologação visual local (DEV-005)

O painel empresarial está disponível em `http://send.test/app`. Para reproduzir a demonstração em um ambiente local já preparado, habilite `UI_PREVIEW_ENABLED=true` no arquivo local `.env`, aplique as migrations existentes em `send_dev` e execute:

```bash
php artisan migrate
php artisan send:preview
npm run build
```

O comando solicita uma senha exclusiva (mínimo 12 caracteres), cria ou atualiza somente a conta fictícia `ui-preview@send.test` e prepara as duas empresas de demonstração. O login é em `http://send.test/app/login`. Nenhuma senha fixa está no repositório. O comando exige ambiente local e base `send_dev` no MySQL da porta 3307. A empresa Atlas demonstra as três páginas; Norte demonstra a restrição de acesso ao formulário. As amostras da listagem e dos formulários são temporárias.

[Evidências da interface inicial](docs/evidencias/DEV-005/README.md) · [Roteiro de homologação](docs/evidencias/DEV-043/README.md). Os dados e atalhos dos roteiros correspondem à data da coleta.

## Administração SaaS (DEV-006)

Aplique as migrations pendentes no banco local e inicialize a primeira identidade global pelo console confiável:

```bash
php artisan migrate
php artisan send:bootstrap-platform-admin
```

Acesse `http://send.test/admin/login`. A conta SaaS usa autenticação separada e não recebe vínculos operacionais. A listagem permite cadastrar empresas, editar o cadastro, ativar/desativar, convidar o proprietário, resolver titularidades pendentes, recuperar a administração e consultar o histórico. Convites exigem justificativa e a senha atual do operador.

Depois das migrations, execute `php artisan send:identify-owners` para revisar as empresas. A opção `--apply` registra somente os aceites iniciais inequívocos. O Super Admin resolve as pendências em **Empresas → Definir proprietário**. A titularidade é permanente. Veja [validação e reversão segura](docs/evidencias/Equipe-e-perfis/README.md).

O proprietário começa com **Acesso total** e gerencia perfis em **Configurações → Equipe e permissões**. No topo, pode escolher um perfil ativo para trabalhar com as permissões dele. As operações são reais e ficam em nome do proprietário.

Configure o transporte real de e-mail e a origem confiável `APP_URL` antes de emitir convites (HTTPS obrigatório fora do ambiente local). Transportes log/array são recusados para impedir exposição ou perda dos tokens. O link é único, expira em 30 minutos e pode ser cancelado. Contas existentes confirmam sua senha; administradores substitutos podem criar identidade própria ao aceitar o convite. A recuperação administrativa não redefine senhas globais.

A configuração em `/app/{tenant}/settings/company` exige `company.manage` e inclui identidade, contatos, configurações documentais e logotipo privado. Veja [configuração da empresa](docs/evidencias/DEV-006/README.md) e [arquivos e auditoria](docs/evidencias/DEV-007.md).
