# Certificados e laudos por serviço

**24/12/2026 · Desenvolvimento local.** CER-01, CER-02, CA01, CA09, CA10, RN-ACL-001/003, RN-CER-007/009/012/013 e RN-REV-002. [Escopo e navegação](../../modulos/atendimento/SEND-PRD-Atendimento-Execucao-Certificados-v1.0.md#editor-por-serviço--cer-01-e-cer-02).

## Plano e implementação

1. **Entrada pela ficha.** A [lista de serviços](../../../app/Livewire/ServiceCases/CaseCertificates.php) distingue o documento a elaborar, o rascunho sob responsabilidade da pessoa, a consulta e as etapas de revisão. Os botões apontam para a revisão indicada na linha. A [central](../../../app/Filament/Resources/CertificateResource.php) também ganhou uma ação explícita para documentos do fluxo interno.
2. **Menu do serviço selecionado.** A [navegação do editor](../../../app/Filament/Support/CertificateNavigation.php) identifica serviço, equipamento e revisão. A ligação com a ficha requer acesso à OS e ao atendimento. A seção aberta usa o fragmento da URL, sem alterar a revisão ou reenviar o formulário. No celular, **Seções do documento** abre o menu lateral.
3. **Prévia e histórico.** O [editor](../../../resources/views/filament/certificates/edit-draft.blade.php) carrega o PDF privado somente ao abrir a prévia com os dados salvos. Há um link para abrir em outra aba. Pendências de validação levam à seção do campo. O [controlador da prévia](../../../app/Http/Controllers/CertificateDraftPreviewController.php) e a conferência usam a mesma verificação do original importado. O PDF vigente continua disponível enquanto outra revisão está em trabalho.

## Capturas com dados fictícios

| Tela | Desktop | Tablet | Celular |
|---|---|---|---|
| Botões na ficha | [1366](editor-por-servico/documentos-servico-1366.png) | [820](editor-por-servico/documentos-servico-820.png) | [390](editor-por-servico/documentos-servico-390.png) |
| Editor | [1366](editor-por-servico/editor-1366.png) | [820](editor-por-servico/editor-820.png) | [390](editor-por-servico/editor-390.png) |
| Procedimento | [1366](editor-por-servico/procedimento-1366.png) | | |

## Verificações

- Na demonstração Atlas, o Firefox exibiu o atendimento DEMO-OS-00313, o menu do serviço e o PDF privado da revisão 00 do certificado 12 dentro do editor. Pelo retorno à ficha, o 12 mostrou **Continuar edição** e **Prévia PDF**. O 5 mostrou **Visualizar certificado**.
- O [roteiro de navegador](../../../tests/Browser/service-cases.cjs) usa o HTML da aplicação em teste, recursos compilados locais e respostas Livewire reais do Laravel. Intercepta a navegação de saída e a resposta da moldura de PDF. Os testes HTTP e o Firefox verificam o conteúdo PDF separadamente. Executar com `CASE_DOCUMENT_SCREENSHOTS=1`, `CASE_CAPTURE_DIR` separado e `PUPPETEER_EXECUTABLE_PATH` apontando para o Chrome instalado.
- O teste de edição inclui troca de seção pelo teclado, preservação de campos, prévia com e sem alterações, erro de temperatura ao salvar pela prévia, correção e novo salvamento. No retorno à lista, verifica o filtro e a busca, saída sem alterações, continuar editando, Escape e descarte com navegação lenta. A primeira prova revelou que as mensagens vindas da validação da Action podiam ficar numa seção oculta. O editor agora dispara o evento de validação do Filament também nesse caso.
- As permissões da categoria **Certificados** foram reutilizadas. A elaboração exige `certificates.draft` e responsabilidade pelo rascunho. A transferência usa `certificates.assign`. Conferência, aprovação, publicação, revisão e cancelamento mantêm as políticas específicas. A visualização continua protegida pela política de consulta. Nenhuma mudança em dados, catálogo de permissões ou esquema foi necessária.

## Resultado

Na rodada final com PHP 8.5.1, MySQL de teste e Chrome, passaram **20 testes e 579 asserções**. A seleção incluiu [CertificateDraftTest](../../../tests/Feature/Certificates/CertificateDraftTest.php), [CertificateNavigationTest](../../../tests/Feature/Certificates/CertificateNavigationTest.php) e [PermissionGroupsTest](../../../tests/Unit/PermissionGroupsTest.php). A verificação do navegador incluiu a ficha, o editor e as especificações nas larguras de 1366, 820 e 390 pixels.

Foram conferidas as extensões da CLI. Passaram `composer validate`, `composer check-platform-reqs --lock`, `vendor/bin/pint --test` nos arquivos PHP da entrega, `node --check tests/Browser/service-cases.cjs`, `npm run build` e `git diff --check`. O teste local não homologa a emissão oficial, os modelos, as assinaturas ou os aparelhos do laboratório.
