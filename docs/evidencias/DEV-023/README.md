# DEV-023 — Conta e portal do cliente

Homologação local aprovada em 18/12/2026. CLI-02, POR-01/02/03, RN-ACL-004/005, RN-POR-001/002/004/006/007, CA-02/09 e download individual de CT-02.

## Roteiro

- [Cliente Atlas Equipamentos (Demo)](http://send.test/app/ui-preview-atlas/customers/13). A seção Acesso ao portal apresenta a conta ativa criada na homologação. Permite consultar o portal e desativar o vínculo mediante confirmação.
- [Cliente Brisa Naval (Demo)](http://send.test/app/ui-preview-atlas/customers/14). A seção Acesso ao portal permite gerar convite informando nome e e-mail; copie e compartilhe o link de ativação. A entrega nesta demonstração é manual. O destinatário define a senha ao aceitar o convite; se já possui identidade no sistema, confirma a senha existente. Convite expira em 30 minutos e pode ser cancelado ou substituído.
- [Portal do cliente](http://send.test/portal/ui-preview-atlas/login). A conta fictícia `portal.atlas@send.test` está ativa para homologar a listagem e o download do certificado DEMO-CN-00045/2026. A senha de demonstração é fornecida ao responsável pela homologação, sem registro neste arquivo.
- A ativação concede apenas acesso ao cliente indicado. Ao desativar o acesso, tentativas posteriores de consulta e download ficam bloqueadas. A identidade global e o histórico são preservados.

## Evidências

| Tela | Desktop | Celular |
|---|---|---|
| Cadastro sem acesso | [Cliente](desktop-cliente-sem-acesso.png) | — |
| Gerar convite | [Painel lateral](desktop-convite.png) | — |
| Ativar acesso | [Ativação](desktop-ativacao.png) | — |
| Acesso ativado | [Confirmação](desktop-ativado.png) | — |
| Cadastro com acesso ativo | [Cliente](desktop-cliente-ativo.png) | [Cliente](mobile-cliente-ativo.png) |
| Login | [Login](desktop-login.png) | [Login](mobile-login.png) |
| Certificados vigentes | [Certificados](desktop-certificados.png) | [Certificados](mobile-certificados.png) |

Fluxo executado no Chrome local, desktop 1440 × 1000 e celular 390 × 844. O convite real de demonstração foi criado pelo cadastro, aceito em contexto de navegador separado, e o login permitiu baixar o PDF publicado. O documento aprovado ainda não publicado ficou fora da lista. A seleção direta do campo de link foi conferida e o convite de teste adicional foi cancelado pelo modal nativo. O SHA-256 do PDF baixado no portal corresponde ao arquivo final da DEV-021:

`85de1c930e8464dc83a40308ff8ef104369e98610a8f8dd3bc715b81d067bf24`

A conta interna temporária de homologação foi desativada. A conta de portal fictícia Atlas permanece ativa, sem vínculo de funcionário. A fila Redis local de certificados foi iniciada novamente para que novas publicações fictícias possam ser homologadas pelo portal.

## Validações

- PHP 8.5.1, extensões, Composer e requisitos do lockfile verificados.
- Migration incremental 000030 aplicada às bases locais MySQL 8.4.13 de desenvolvimento e testes.
- Testes de geração, expiração, revogação, reemissão, aceite único, preservação da senha de identidade existente, uma conta ativa por cliente, seleção de vínculo, autenticação independente e download individual. URLs diretas de outro cliente/empresa e arquivo interno foram rejeitadas. Desativação revogou o acesso posterior, inclusive após reativação da mesma conta sem um novo login. A unicidade de conta ativa também foi verificada diretamente na constraint MySQL. Os limites de frequência de login, ativação e download usam chaves independentes.
- Regressão completa em PHP 8.5, MySQL, Chrome e Redis — 215 testes e 2.484 asserções aprovadas.
- Pint, build Vite e verificação de whitespace aprovados.

## Limites de homologação

A demonstração está restrita aos tenants fictícios autorizados, com aprovação de G05 ainda pendente para uso real. A entrega do convite é manual. A recuperação de senha global por e-mail depende de canal seguro configurado. A listagem completa de equipamentos, histórico, filtros, prazos e download em lote integram as tarefas posteriores do MVP. A DEV-024 foi autorizada em 18/12/2026.

**Ajuste de homologação (18/12/2026).** A conta fictícia estava ativa e a autenticação anterior foi reproduzida com sucesso; a senha de demonstração foi simplificada a pedido de recuperação do acesso e a tela recebeu a ação Mostrar/Ocultar senha. O login com a nova senha foi confirmado em navegador com sessão nova e com sessão empresarial já aberta. Testes específicos do portal: 2 testes e 53 asserções aprovadas.
