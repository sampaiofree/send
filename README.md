# SEND

Aplicação Laravel multiempresa de inspeção, calibração e certificados. Consulte a [documentação](docs/README.md), o [estado das funcionalidades](docs/planejamento/estado-atual.md), as [pendências para análise](docs/planejamento/pendencias.md) e as [instruções de desenvolvimento](AGENTS.md).

Para adicionar **Salvar e selecionar** em um formulário, consulte o [guia de cadastros rápidos do Filament](docs/engenharia/Cadastros_Rapidos_Filament.md).

## Ambiente local

- Laravel Herd com PHP 8.5.x, Composer 2 e Node 22 (22.12 ou superior).
- Docker Compose para MySQL 8.4 e Redis 8.4.
- Aplicação em https://send.test, MySQL em `127.0.0.1:3307` e Redis em `127.0.0.1:6380`.
- Bancos `send_dev` e `send_test`, cada um com seu usuário próprio e sem acesso ao outro banco.

Na primeira instalação, copie `.env.example` para `.env` e `.env.testing.example` para `.env.testing`. Preencha `DB_PASSWORD`, `MYSQL_ROOT_PASSWORD` e `MYSQL_TEST_PASSWORD` em `.env` com três valores aleatórios distintos de 48 caracteres hexadecimais (por exemplo, gerados com `openssl rand -hex 24`). Em `.env.testing`, preencha `DB_PASSWORD` com o valor de `MYSQL_TEST_PASSWORD`. Esses arquivos são ignorados pelo Git.

O acervo privado usa disco local por padrão. Para ativar o Cloudflare R2, siga o [guia de buckets privados por empresa](docs/operacao/cloudflare-r2.md). Preserve o disco e as credenciais de origem dos arquivos anteriores.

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

Para importar PDFs modernos no acervo e executar os testes de documentos, instale o [qpdf no ambiente de execução](docs/operacao/deploy-pdf.md#leitor-do-acervo). Confira `qpdf --version`. Se necessário, informe o caminho absoluto em `PDF_QPDF_PATH` e execute o [teste do leitor](docs/operacao/deploy-pdf.md#teste-do-leitor-do-acervo).

```bash
composer validate --strict
composer check-platform-reqs --lock
composer audit --locked
php -d memory_limit=1536M vendor/bin/phpunit
vendor/bin/pint --test
npm ci
npm run build
```

Se o Chrome do Puppeteer não estiver instalado, defina `PDF_CHROME_PATH` e `PUPPETEER_EXECUTABLE_PATH` com o caminho do executável local. Execute uma suíte por vez no banco de testes. Para produção, siga o [guia de instalação e validação do gerador de PDFs](docs/operacao/deploy-pdf.md).

A suíte Feature usa MySQL 8.4 em `send_test`. O teste base verifica servidor, base e usuário e aplica migrations pendentes de teste. Há testes transacionais e cenários de concorrência em conexões independentes com dados fictícios. A CI usa MySQL e Redis isolados e os lockfiles. Confira os requisitos de [validação local](docs/planejamento/estado-atual.md#verificação-local).

## Operação empresarial

Acesse o [painel empresarial local](https://send.test/app). Empresas novas começam com Atendimentos ativo, numeração contínua desde 1 e sem perfis pré-cadastrados. O proprietário pode importar os modelos Atendimento, Comercial e Laboratório em **Equipe e permissões → Perfis**. A empresa pode editar a série em **Configurações → Numeração de documentos** antes do primeiro atendimento. Empresas antigas com histórico seguem o procedimento de conciliação do [primeiro deploy](docs/operacao/primeiro-deploy.md).

Configure HTTPS no Herd e use a origem HTTPS da instalação em produção. Para enviar mensagens, configure e verifique o SMTP e, quando utilizado, o Chait da empresa em **Comunicações → Integrações**. O primeiro acesso do proprietário usa senha temporária.

## Administração SaaS (DEV-006)

Consulte o [roteiro do primeiro deploy e da primeira empresa](docs/operacao/primeiro-deploy.md) para conferir a instalação, a senha temporária e os perfis iniciais. A [configuração inicial](docs/evidencias/Configuracao-inicial/README.md) está disponível na Visão geral.

Aplique as migrations pendentes no banco local e inicialize a primeira identidade global pelo console confiável:

```bash
php artisan migrate
php artisan send:bootstrap-platform-admin
```

Acesse `https://send.test/admin/login`. A conta SaaS usa autenticação separada e não recebe vínculos operacionais. Em **Empresas → Nova empresa**, informe os dados da empresa, nome e e-mail inédito do proprietário. O cadastro cria o titular e os perfis editáveis Atendimento, Comercial e Laboratório. Nenhum convite ou e-mail de confirmação é necessário.

Entregue a senha temporária diretamente ao titular. A janela a exibe uma única vez. O titular acessa `/app/login` em até 24 horas e escolhe uma senha pessoal. Antes da primeira troca, o menu da empresa oferece **Gerar nova senha temporária**, que invalida a anterior. A administração SaaS não altera senhas pessoais. [Testes de primeiro acesso](docs/evidencias/Primeiro-acesso/README.md).

Em bases com empresas anteriores, execute `php artisan send:identify-owners` para revisar as titularidades. A opção `--apply` registra somente os aceites iniciais inequívocos. O Super Admin resolve as pendências em **Empresas → Definir proprietário**. A titularidade é permanente. Veja [validação e reversão segura](docs/evidencias/Equipe-e-perfis/README.md).

O proprietário começa com **Acesso total** e gerencia perfis em **Configurações → Equipe e permissões**. No topo, pode escolher um perfil ativo para trabalhar com as permissões dele. As operações são reais e ficam em nome do proprietário.

Para convites de empresas legadas ou recuperação administrativa, configure o transporte real de e-mail e a origem confiável `APP_URL` (HTTPS obrigatório fora do ambiente local). Transportes log/array são recusados para impedir exposição ou perda dos tokens. O link é único, expira em 30 minutos e pode ser cancelado. Contas existentes confirmam sua senha; administradores substitutos podem criar identidade própria ao aceitar o convite. A recuperação administrativa não redefine senhas globais.

A configuração em `/app/{tenant}/settings/company` exige `company.manage` e inclui identidade, contatos, configurações documentais e logotipo privado. Veja [configuração da empresa](docs/evidencias/DEV-006/README.md) e [arquivos e auditoria](docs/evidencias/DEV-007.md).
