# SEND

Base de desenvolvimento do sistema de gestão de serviços de inspeção e certificados. Consulte [AGENTS.md](AGENTS.md) e o [planejamento oficial](docs/Planejamento_Desenvolvimento_MVP.md).

Para adicionar **Salvar e selecionar** em um formulário, consulte o [guia de cadastros rápidos do Filament](docs/Cadastros_Rapidos_Filament.md).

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

Os testes usam MySQL 8.4 no banco `send_test`, com cache e sessão em memória e fila síncrona. Antes de qualquer migration ou transação da suíte Feature, o teste base valida a versão do servidor, a base e o usuário efetivos. Ele executa somente migrations pendentes no banco de testes e os testes de dados usam transações revertidas. A CI usa um serviço MySQL isolado e os lockfiles.

A DEV-003 adiciona identidade, empresas e vínculos. A DEV-004 acrescenta o RBAC próprio, as autorizações técnicas e somente a identidade de serviço necessária para a FK. As migrations da fundação foram aplicadas primeiro no banco de testes e depois, na DEV-005, no banco de desenvolvimento para a prévia fictícia. O catálogo de permissões é inicializado com o `PermissionSeeder`; o `TenantRoleSeeder` requer contexto autorizado explícito e não atribui usuários aos papéis. Auditoria persistente, armazenamento de evidências, catálogo de serviços completo e os demais painéis pertencem às próximas tarefas autorizadas.

## Homologação visual local (DEV-005)

O painel empresarial está disponível em `http://send.test/app`. Para reproduzir a demonstração em um ambiente local já preparado, habilite `UI_PREVIEW_ENABLED=true` no arquivo local `.env`, aplique as migrations existentes em `send_dev` e execute:

```bash
php artisan migrate
php artisan send:preview
npm run build
```

O comando solicita uma senha exclusiva (mínimo 12 caracteres), cria ou atualiza somente a conta fictícia `ui-preview@send.test` e prepara as duas empresas de demonstração. O login é em `http://send.test/app/login`. Nenhuma senha fixa está no repositório. O comando exige ambiente local e base `send_dev` no MySQL da porta 3307. A empresa Atlas demonstra as três páginas; Norte demonstra a restrição de acesso ao formulário. As amostras da listagem e dos formulários são temporárias.

As evidências estão em [docs/evidencias/DEV-005](docs/evidencias/DEV-005/README.md). A DEV-006 implementa o provisionamento e a recuperação de administração empresarial.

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

O administrador empresarial acessa `/app/{tenant}/settings/company` com a permissão `company.manage`. Cadastro, contatos e dados documentais textuais estão disponíveis. Logo e evidências de arquivo receberão campo e FK composta quando o armazenamento privado for implementado na DEV-007. As capturas estão em [docs/evidencias/DEV-006](docs/evidencias/DEV-006/README.md).
