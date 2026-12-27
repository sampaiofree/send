# Contatos e acesso ao portal

26/12/2026 · DEV-036 · RF-02 e RF-13 · RN-ACL-005, RN-POR-001 e RN-POR-007 · AC06, AC07 e AC25 do [portal multiusuário](../../modulos/portal/SEND-PRD-Portal-do-Cliente-Multiusuario-v1.0.md).

## Fluxo validado localmente

Em Clientes → Contatos, abra o menu da pessoa e escolha **Enviar acesso ao portal**. O contato precisa estar ativo, com e-mail individual válido. O e-mail vem marcado. É possível escolher somente WhatsApp ou os dois canais. Para o WhatsApp, a equipe confirma o consentimento e o modo Ativo do Chait. Se houver um único telefone válido, o formulário já o seleciona. Se houver vários, a equipe escolhe um.

| Situação | E-mail | WhatsApp |
|---|---|---|
| Primeiro acesso ou endereço corrigido | Convite de ativação individual válido por 30 minutos, substituindo o anterior | Link de entrada e orientação para ativar pelo convite por e-mail |
| Acesso ativo | Link de entrada | Link de entrada |

O envio registra o resultado por canal e dispensa a seleção de um certificado. O WhatsApp não cria uma conta ou um convite. O telefone, o token e o endereço de e-mail ficam fora dos eventos de solicitação e resultado. Uma resposta de SMTP inconclusiva mantém o convite disponível até expirar ou ser substituído. Conferir o recebimento antes de repetir.

Corrigir o e-mail preserva acesso total, concessões individuais e bloqueios anteriores. O login antigo deixa de valer nesse cliente. Pedidos pendentes da versão antiga são suprimidos na fila. O histórico distingue o cadastro alterado. **Bloquear acesso** funciona antes e depois da ativação, exige confirmação e retira as autorizações. **Reativar como restrito** exige nova concessão. Não há alteração em massa de contatos anteriores.

## Permissões e implantação

A gestão usa `customers.manage` em **Cadastros** e a autorização `managePortal`. Em **Certificados**, o envio de certificado e a primeira entrega da importação continuam usando respectivamente `certificates.publish` e `certificates.import_existing`. Sem migration, pacote ou permissão nova. Para homologar os transportes, seguir o [roteiro de deploy](../../planejamento/primeiro-deploy.md) e o [roteiro de homologação](../../planejamento/homologacao.md).

## Evidência automatizada

PHP 8.5.1, PHPUnit 12.5.50, MySQL isolado `send_test`, SMTP e Chait simulados. Foram executados 91 testes distintos em duas rodadas com seis cenários em comum.

| Execução com vendor/bin/phpunit | Resultado |
|---|---|
| CustomerInterfaceTest, CustomerNavigationTest, CustomerRegistryTest, CustomerPhonesTest, PortalIdentityTest, PortalClaimConcurrencyTest, ArchivePortalTest, ArchiveImportDrawerTest, AuditHistoryTest, PermissionGroupsTest e BrowserDialogsTest | 75 testes, 1.493 asserções |
| CertificateDraftTest, SendPortalAccessTest, CustomerInterfaceTest e PortalIdentityTest com filtro `portal\|editing_an_active\|blocking_a_contact\|SendPortalAccessTest` | 22 testes, 619 asserções |

O [teste de navegador](../../../tests/Browser/contact-access.cjs) abriu as ações em 1366 e 390 px por teclado, marcou WhatsApp, conferiu o telefone e o consentimento inicialmente desmarcado e fechou com Escape. Também foram verificados o descarte com navegação lenta, a troca de telefone durante o envio, uma falha parcial, o isolamento de empresa, a autorização negada, o aceite concorrente e o reenvio após troca de e-mail. Passaram a validação do Composer, os requisitos do lock, Pint nos arquivos PHP envolvidos, a verificação de espaços nas alterações e o build do Vite.

Os testes locais não comprovam entrega por provedor real ou aceite da SEND. O aceite de convite emitido na importação por perfil com permissão exclusiva de importar permanece como [pendência](../../planejamento/pendencias.md). A ação em Contatos exige gestão de clientes.
