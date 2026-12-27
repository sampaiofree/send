# Revisão dos campos de formulário

24/12/2026 · [Índice](../README.md) · [Mapa de telas](../../ux/Mapa_Telas_Navegacao_MVP.md) · [Estado atual](../../planejamento/estado-atual.md)

## Decisões

| Tela | O que mudou | Dados e permissões |
|---|---|---|
| Equipe e permissões → Perfis | Ocultar **Descrição** em Novo perfil e Editar perfil. O texto livre só era exibido no editor. A busca e as explicações de cada permissão continuam disponíveis. | O [editor](../../../app/Filament/Pages/TeamSettings.php) preserva `roles.description` do registro autorizado. Perfis novos ficam com valor nulo. A [política](../../../app/Policies/RolePolicy.php) continua exigindo `roles.manage` em **Administração e equipe** e respeita os limites de delegação. |
| Proposta → Enviar ao cliente → Informado manualmente | No WhatsApp e no reenvio individual, o único tipo permitido é **Para**. O [formulário compartilhado](../../../app/Filament/Resources/ProposalResource/Pages/SharesProposals.php) assume esse valor. Novos e-mails mantêm **Tipo** com **Para** e **Cópia visível**. | [ProposalRecipients](../../../app/Services/Proposals/ProposalRecipients.php) valida o canal, o destino e a confirmação. [SendProposal](../../../app/Actions/Proposals/SendProposal.php) limita o reenvio a um destinatário principal no canal original. Além do acesso à proposta, enviar exige `proposals.share` e reenviar também exige `proposals.delivery_history`, em **Propostas comerciais**. |

As decisões anteriores em **Empresa** estão no [guia de reativação do rodapé, da acreditação e da responsabilidade técnica](../../modulos/administracao/campos-ocultos-da-empresa.md). Nenhuma coluna ou permissão foi removida.

## Campos que continuam úteis

| Área | Campo ou grupo | Uso confirmado |
|---|---|---|
| Empresa e administração | Site, inscrição estadual e dados de contato | O [modelo de manômetro](../../../resources/views/pdf/pressure-gauge-reference-v4.blade.php) usa a identificação registrada na revisão. |
| Equipe | Escopo e restrições | [Restrições livres impedem a aprovação automática pela autorização](../../../app/Services/Authorization/TechnicalAuthorizationResolver.php) enquanto não houver procedimento homologado para avaliá-las. |
| Clientes | Código no cliente, dados de embarcação, responsável e observações | A [consulta no Atendimento](../../../resources/views/filament/service-cases/customer-details.blade.php) exibe esses dados, inclusive os do contato e da instalação. |
| Equipamentos e tipos | Especificações, limites, unidades e motivo da alteração | A [configuração](../../../app/Filament/Resources/AssetTypeResource.php) define os campos técnicos. O [salvamento](../../../app/Actions/AssetTypes/SaveAssetType.php) registra o motivo quando cria uma versão, inclusive a inicial. Alterar só nome, descrição ou situação não cria versão. |
| Serviços e categorias | Descrição da categoria, descrição comercial e aprovação técnica | A [lista de categorias](../../../app/Filament/Resources/ServiceCategoryResource.php) exibe a descrição. A [proposta](../../../app/Actions/Proposals/ResolveProposalDraft.php) usa a descrição comercial quando a linha está vazia. [SaveService](../../../app/Actions/Services/SaveService.php) exige aprovação quando há certificado. |
| Solicitação e proposta | Data desejada, análise crítica, frete, faturamento e responsabilidades | A [conversão](../../../app/Actions/CustomerRequests/ConvertCustomerRequest.php) aproveita a data quando informada. A [folha comercial](../../../resources/views/pdf/proposal-page-v7.blade.php) apresenta os termos e a análise. |
| Atendimento, custódia e OS | Responsável e prazo internos, contato externo e estado do equipamento | O [acompanhamento da OS](../../../resources/views/filament/service-cases/work-order.blade.php) e o [histórico de custódia](../../../resources/views/filament/custody/history.blade.php) exibem os registros. |
| Execução | Justificativa da diferença e observações técnicas | [RecordExecutionItem](../../../app/Actions/Executions/RecordExecutionItem.php) usa a justificativa em divergências, repetições e conflitos. Para anotações gerais, usar as observações do [registro técnico](../../../resources/views/filament/work-orders/technical-summary.blade.php). |
| Certificados e acervo | Campos técnicos, confirmação de identidade e restrições de entrega | A [elaboração](../../../app/Filament/Resources/CertificateResource/Pages/EditCertificateDraft.php), a [importação](../../../app/Filament/Support/ArchiveImport.php) e o [controle do portal](../../../app/Filament/Support/CertificatePortal.php) dependem do modelo, da origem e das autorizações. |
| Comunicações e numeração | Assunto de e-mail, texto por canal, sufixo, dígitos e reinício anual | [SendProposal](../../../app/Actions/Proposals/SendProposal.php) resolve chaves dinâmicas por canal. A [configuração de numeração](../../../app/Filament/Pages/NumberingSettings.php) usa o formato para a prévia e a gravação. |
| Portal e acesso | Seleção de vínculo, pesquisa, datas e seleção de documentos | O portal limita a consulta ao cliente escolhido. A [consulta de certificados](../../../app/Services/Portal/PortalCertificates.php) aplica os filtros e a [lista](../../../resources/views/portal/document-rows.blade.php) identifica as revisões do lote. |

## Cobertura e limites

A varredura estática abrangeu 169 arquivos Blade em `resources/views` (124 Filament, 27 PDF, 13 portal, 2 e-mails, 1 autenticação, 1 erro e 1 público), 120 arquivos em `app/Filament` e 6 em `app/Livewire`. Foram localizados 19 arquivos Blade com controles diretos ou vínculos de formulário e 49 arquivos PHP com 499 declarações de componentes, incluindo campos ocultos, repetidores e expressões dinâmicas. Um mesmo componente pode aparecer em várias telas.

A avaliação cruzou os candidatos com validações, ações, consultas, histórico, snapshots, PDFs e testes. Campos opcionais, internos ou condicionais foram mantidos quando havia uso identificado. A verificação no navegador se concentrou nos fluxos alterados. A análise não mediu frequência de preenchimento nem consultou dados reais.

## Validação local

Referências aplicáveis em [regras de negócio](../../produto/BRD_2.md) e [equipe](../../modulos/administracao/SEND-PRD-Equipe-e-Permissoes-v1.0.md) incluem RN-ACL-001, EQ-02 a EQ-06, RN-COM-02 e RF-COM-03 de [envio de propostas](../../modulos/integracoes/DEV-INT-02-envio-de-propostas.md).

- Em PHP 8.5.1 e MySQL 8.4 de testes, `TeamSettingsTest`, `RbacTest`, `OwnerAccessTest` e `PermissionGroupsTest` passaram com 28 testes e 407 asserções. A cobertura inclui a tentativa de gravar uma descrição pelo navegador, a preservação do texto anterior, a busca de permissões, a atuação restrita e o isolamento entre empresas.
- Para validar a equipe, o SMTP fictício passou a usar o mesmo instante de teste e verificação, conforme a restrição do MySQL. O cenário de revogação lê os dois convites no transporte em memória. Nenhum e-mail real foi enviado.
- O [cenário de destinatários manuais](../../../tests/Feature/Proposals/ProposalSharingTest.php) exercita o seletor no novo e-mail, o valor automático no WhatsApp e no reenvio de um e-mail, a confirmação manual e a recusa de cópias indevidas. As integrações de envio foram simuladas.
- Os 28 casos de `ProposalSharingTest` passaram em execuções separadas. Houve falhas intermitentes na preparação das propostas fictícias, incluindo bloqueio mútuo no MySQL durante a inserção em `document_sequences` e falha na verificação do PDF de teste. A execução com `TEST_TOKEN` próprio separa o armazenamento fictício do Laravel, mantendo as verificações de integridade. A suíte completa de propostas não teve uma execução única sem falhas.
- O Chrome local executou [perfis](../../../tests/Browser/role-permissions.cjs) e [envio pela ficha e pelo painel lateral](../../../tests/Browser/proposal-sharing.cjs) em 1440 e 390 px, com teclado e confirmação de descarte. A verificação específica do tipo manual foi feita no Livewire.
- Passaram `composer validate`, `composer check-platform-reqs --lock`, `vendor/bin/pint --test` nos arquivos PHP alterados, `node --check tests/Browser/role-permissions.cjs`, `npm run build` com saída temporária e `git diff --check` nos arquivos acompanhados da revisão.

## Para reativar

Se a descrição do perfil passar a orientar a escolha de um perfil, definir onde o texto será consultado e por quem. Restaurar a leitura, o campo opcional e a gravação em `TeamSettings::roleEditor()`, respeitando o limite de 10.000 caracteres de [SaveRole](../../../app/Actions/Authorization/SaveRole.php). Conferir os valores anteriores e atualizar os testes de criação e edição.

Se um canal passar a aceitar outros tipos de destinatário, revisar primeiro as regras de privacidade, destinatário principal e reenvio de [RF-COM-03](../../modulos/integracoes/DEV-INT-02-envio-de-propostas.md). Atualizar a validação no servidor, o seletor, a prévia e os testes em conjunto.
