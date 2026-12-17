# SEND

Base de desenvolvimento do sistema de gestão de serviços de inspeção e certificados. Consulte [AGENTS.md](AGENTS.md) e o [planejamento oficial](docs/Planejamento_Desenvolvimento_MVP.md).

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

A DEV-003 adiciona identidade, empresas e vínculos. A DEV-004 acrescenta o RBAC próprio, as autorizações técnicas e somente a identidade de serviço necessária para a FK. As migrations foram aplicadas no banco de testes. O banco de desenvolvimento permanece vazio. O catálogo de permissões é inicializado com o `PermissionSeeder`; o `TenantRoleSeeder` requer contexto autorizado explícito e não atribui usuários aos papéis. Painéis, auditoria persistente, armazenamento de evidências e catálogo de serviços completo pertencem às próximas tarefas autorizadas.
