# CER-02 · Prévia HTML do certificado

**24/12/2026 · Desenvolvimento local**

RF-09, RF-10, RN-CER-007 a RN-CER-012, CA-07 e CA-10. [Editor por serviço](../../../modulos/atendimento/SEND-PRD-Atendimento-Execucao-Certificados-v1.0.md#editor-por-serviço--cer-01-e-cer-02).

## Visualização

**Visualizar** abre a folha do rascunho nativo salvo. A prévia mantém a identificação de rascunho e a revisão selecionada. Na demonstração Atlas, a abertura direta da revisão 00 do certificado 12 em `#pdf` no Firefox exibiu o logotipo da SEND, o equipamento REV027-F-A e a folha HTML com o controle **Ampliar**.

[Desktop · 1366 px](previa-1366.png) · [Tablet · 820 px](previa-820.png) · [Celular · 390 px](previa-390.png)

As capturas usam dados fictícios da base de testes. O [roteiro do navegador](../../../../tests/Browser/service-cases.cjs) recebe o HTML do editor e da rota de prévia pelo [teste do Laravel](../../../../tests/Feature/Certificates/CertificateDraftTest.php). O Chrome verificou o ajuste à largura, o zoom, a navegação por teclado, a proteção de alterações e a atualização após salvar. Para testar várias folhas, o roteiro ampliou a tabela da cópia em memória para 100 medições e incluiu 280 linhas de observações. Conferiu a ordem das medições, os cabeçalhos repetidos, a altura das páginas e a integridade do texto.

## Acesso e emissão

A prévia reutiliza a consulta da categoria **Certificados** por `CertificatePolicy::view`. A consulta requer o contexto da empresa. Não houve alteração de perfis ou de permissões. A abertura da folha não reserva número e não grava arquivo. No envio para conferência, a [geração do PDF candidato](../../../../app/Actions/Certificates/ReviewCertificate.php) usa o mesmo [modelo e dados da revisão](../../../../app/Services/Documents/CertificateSheet.php), com a identificação preparada para o envio.

As quebras de página em tela podem variar conforme o navegador. A conferência técnica usa o PDF candidato preservado. A homologação do modelo, do QR impresso e das assinaturas pela SEND continua pendente.

## Verificações locais

- PHP 8.5.1 e MySQL 8.4 em `send_test`. A seleção do PHPUnit passou com 63 testes e 2.084 asserções em `CertificateDraftTest`, `CertificateNavigationTest`, `PermissionGroupsTest`, `ProposalSheetTest` e nos cenários de folha da proposta e da OS em `CommercialIntegrationTest`. A execução usou `php -d memory_limit=512M` e o Chrome local para a geração de PDFs.
- O teste da prévia nativa verificou a resposta HTML privada, a ausência de chamada ao gerador de PDF, o escape de texto, a seleção de revisão e a recusa de acesso sem permissão. A suíte também cobriu acesso cruzado, o PDF candidato, o original importado e o arquivo publicado.
- `composer validate`, `composer check-platform-reqs --lock`, `vendor/bin/pint --test` nos arquivos PHP alterados e `npm run build` passaram.
- Repetição com Chrome e capturas em três larguras, com `CASE_DOCUMENT_SCREENSHOTS=1`, `ORDER_SHEET_SCREENSHOTS=1` e `PROPOSAL_SHEET_SCREENSHOTS=1`. Os três testes passaram com 93 asserções no PHPUnit e verificações adicionais no navegador. O roteiro simulou uma resposta de outra versão a 820 px, confirmou o bloqueio da folha e repetiu a consulta com sucesso. As folhas longas da proposta e da OS mantiveram a paginação e a largura disponível.
