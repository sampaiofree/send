# Ativação por convite no portal e na equipe

26/12/2026 · POR-01 · RF-01 e RF-13 · RN-ACL-005, RN-POR-001 e RN-AUD-002 · AC02 a AC04 do [portal](../../modulos/portal/SEND-PRD-Portal-do-Cliente-Multiusuario-v1.0.md) e [convites da equipe](../../modulos/administracao/SEND-PRD-Equipe-e-Permissoes-v1.0.md#62-convites-internos-e-entrega-de-e-mail).

## O que mudou

A [tela compartilhada](../../../resources/views/portal/activation.blade.php) retirava o código do endereço ao abrir o convite. Quando o servidor devolvia um erro, o navegador substituía a página e perdia o código. O botão ficava desabilitado mesmo depois da correção.

Agora, sem o link completo, o aviso indica qual botão usar no e-mail mais recente e quando pedir outro convite. O link para o login atende quem já ativou o acesso. Com o convite, o formulário aponta o primeiro campo incorreto e permite uma nova tentativa após erro de validação. Contas existentes usam a senha atual. Para contas novas, a senha deve ter ao menos 12 caracteres.

A página usa o mesmo endereço de aceite e solicita JSON. O código sai da barra de endereços e fica em memória durante a tentativa. O servidor não devolve o código nem as senhas. Após o envio, a página limpa os dois campos de senha. A recusa de credenciais ou convite é genérica para preservar a privacidade da conta. Recarregar a página exige reabrir o convite original. O convite continua individual, de uso único e válido por 30 minutos.

## Verificação local

PHP 8.5.1 do Herd, MySQL 8.4 em `send_test`, Chrome local com Puppeteer e convites fictícios. O [teste integrado](../../../tests/Feature/Authorization/InviteActivationBrowserTest.php) entrega a página renderizada ao [navegador](../../../tests/Browser/invite-activation.cjs) e encaminha os envios ao Laravel na transação do teste. As falhas de conexão e respostas 419, 429 e 503 foram simuladas.

| Verificação | Portal, 1366 px | Equipe, 390 px |
|---|---|---|
| Endereço sem convite | [Aviso](convite-incompleto-1366.png) | [Aviso](convite-incompleto-390.png) |
| Senha curta de uma conta nova | [Erro junto ao campo](convite-senha-1366.png) | [Erro junto ao campo](convite-senha-390.png) |

- O navegador verificou JavaScript desativado, link incompleto, abertura do link na mesma aba, recarga, foco com teclado, confirmação divergente, preservação do e-mail, correção após duas recusas, envio duplo e sucesso confirmado.
- Os [testes HTTP](../../../tests/Feature/Authorization/InviteActivationTest.php) cobriram mensagens em português, limite de 72 bytes, respostas sem credenciais, senha atual de conta existente, vínculo em outra empresa e uso único.
- Rodada final de PHPUnit com os dois testes acima, casos de convite de TeamSettingsTest, OwnerAccessTest, PortalIdentityTest e CertificateDraftTest e o catálogo PermissionGroupsTest. Passaram 16 testes e 335 asserções. Também passaram o Pint dos arquivos PHP alterados, a validação do Composer, a conferência de plataforma pelo lock e o build do Vite.

Sem mudança de permissões ou de banco. O servidor revalida a autorização do emissor. A equipe usa `users.manage` em **Administração e equipe**. O portal usa `customers.manage` em **Cadastros** ou, para o escopo restrito, `certificates.publish` em **Certificados**. O destinatário do portal não ganha acesso interno.

A entrega real por e-mail e a abertura pelos aplicativos dos destinatários continuam no [roteiro de homologação](../../planejamento/homologacao.md#acervo-e-portal).
