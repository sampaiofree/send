# Evidências DEV-006 — administração SaaS e configurações

Capturas reais em Chrome, com PHP 8.5.1, MySQL 8.4 e frontend Filament/Vite compilado. Desktop 1440 × 1060, celular emulado 390 × 844. Utilizou-se um servidor PHP temporário exclusivamente em loopback ligado ao banco `send_test`, com empresas e contas fictícias. As fixtures foram removidas após a captura e a suíte completa foi executada novamente. O ambiente de trabalho continua no Laravel Herd.

## Administração SaaS

- [Listagem de empresas](desktop-saas-empresas.png)
- [Provisionamento do primeiro administrador](desktop-provisionamento.png)
- [Recuperação administrativa](desktop-recuperacao.png)
- [Página de aceite de convite](desktop-aceite-convite.png) (captura pelo Herd com fragmento fictício e sem submissão)
- [Confirmação de desativação](desktop-desativacao.png)
- [Histórico administrativo](desktop-historico.png)
- [Listagem em celular](celular-saas-empresas.png)

## Configuração empresarial

- [Formulário dedicado em desktop](desktop-configuracao-empresa.png)
- [Formulário dedicado em celular](celular-configuracao-empresa.png)

## Validação

- Suíte completa no MySQL real: 66 testes, 380 asserções.
- Laravel Pint: aprovado.
- Composer validate e check-platform-reqs com lockfile: aprovados.
- Build frontend Vite: aprovado.
- As rotas dos dois painéis foram abertas em navegador com identidades distintas e logins reais de teste.
- Emissão e aceitação de convites verificadas por testes com Mail fake. Entrega externa real depende da configuração de transporte.

Dependências incrementais e limitação de imutabilidade de SQL privilegiado documentadas na seção 8.2 da arquitetura. A DEV-007 permanece pendente de autorização.
