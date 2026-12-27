# Unidade e contato na importação de certificados

Verificação local de 26/12/2026 · [AC25 a AC27](../../../modulos/certificados/SEND-PRD-Importacao-de-Certificados-v1.0.md) · RN-CLI-002 e 003, RN-INS-005 e 007, RN-POR-001 e 007.

## Como usar

1. Em **Certificados → Importar certificado existente**, selecione o cliente. Escolha uma unidade ativa ou use **Cadastrar unidade ou instalação**. Informe o tipo e o nome. O endereço é opcional.
2. Em **Contatos autorizados**, escolha **Cadastrar contato**. Informe nome, e-mail individual e, se desejar, WhatsApp com DDI. **Salvar e selecionar** acrescenta a pessoa à lista sem remover os demais contatos.
3. Confira os canais e os destinatários. Pode escolher e-mail, WhatsApp, ambos ou nenhum. Uma alteração na seleção exige confirmar o consentimento novamente para WhatsApp. A ativação do portal continua pelo convite de e-mail.
4. Confirme a importação. O contato selecionado recebe a autorização individual desse certificado. Os avisos solicitados vão para a fila após a gravação. Cancelar antes de importar preserva os cadastros salvos sem conceder acesso nem enviar avisos.

Em **Ver acervo**, a identificação da unidade permanece a da primeira importação, inclusive em revisões e após renomear ou desativar a unidade. O vínculo não movimenta o equipamento, não altera o PDF e não aparece no QR público.

| Tela com dados fictícios | Computador | Celular |
|---|---|---|
| Cadastro da unidade | [1366 px](unidade-1366.png) | [390 px](unidade-390.png) |
| Cadastro do contato | [1366 px](contato-1366.png) | [390 px](contato-390.png) |
| Seleção e avisos dos dois canais | [1366 px](envio-1366.png) | [390 px](envio-390.png) |

## Regras verificadas

- Em **Certificados**, `certificates.import_existing` permite selecionar registros existentes e solicitar o envio inicial. A criação de unidade e contato exige também `customers.manage` em **Cadastros**. Reenvio pelo certificado continua com `certificates.publish`. Nenhuma permissão nova.
- [RegisterArchiveContact](../../../../app/Actions/Certificates/RegisterArchiveContact.php) confere empresa, cliente ativo, permissões, e-mail individual e estado dos contatos. [ImportExistingCertificate](../../../../app/Actions/Certificates/ImportExistingCertificate.php) valida a unidade e registra o vínculo. Trocar o cliente limpa unidade, equipamento, contatos e avisos. A reserva do QR continua ligada à tentativa de importação.
- [ClaimCustomerPortalInvite](../../../../app/Actions/Portal/ClaimCustomerPortalInvite.php) verifica a origem do convite quando a permissão do emissor se limita à importação. A entrega precisa corresponder ao cliente e ao contato, com acesso restrito, revisão vigente, política disponível e concessão individual. Convites manuais anteriores não ganham essa autorização.
- [Migrations 235908 e 235909](../../../engenharia/schema.md#importação-e-comunicações--26122026) aplicadas em `send_dev` e `send_test` locais. As colunas aceitam valores nulos para o histórico. A reversão bloqueia perda de vínculos já gravados.

## Testes

No PHP 8.5.1, com MySQL 8.4 isolado, SMTP e Chait simulados, a rodada conjunta passou em 81 testes e 1.360 asserções. Incluiu [formulário](../../../../tests/Feature/Certificates/ArchiveImportDrawerTest.php), [contato rápido](../../../../tests/Feature/Certificates/RegisterArchiveContactTest.php), [convite restrito](../../../../tests/Feature/Certificates/ArchiveInviteTest.php), [unidade e PDF](../../../../tests/Feature/Certificates/ImportExistingCertificateTest.php), ArchivePortalTest, ArchiveConcurrencyTest, PortalIdentityTest, PortalClaimConcurrencyTest, SendPortalAccessTest, PermissionGroupsTest e BrowserDialogsTest.

A regressão de publicação, convites e portal em CertificateDraftTest passou em mais 7 testes e 309 asserções, totalizando 88 testes distintos. O cenário do painel foi repetido com captura em navegador e passou em 213 asserções.

O [fluxo no Chrome](../../../../tests/Browser/archive-import.cjs) usa `ARCHIVE_SCREENSHOTS=cadastros` com o teste `test_import_preserves_the_selected_equipment_due_date_and_qr_and_confirms_each_channel`. Cobre teclado, Escape, retorno ao cadastro, seleção automática, consentimento, datas, download de QR e descarte. Composer, Pint nos arquivos PHP envolvidos, verificação de espaços e build do Vite passaram.

Sem implantação em produção ou envio externo. Homologação de entrega real e aprovação do piloto permanecem no [roteiro](../../../planejamento/homologacao.md).
