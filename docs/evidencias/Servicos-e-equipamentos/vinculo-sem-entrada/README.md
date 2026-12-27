# Vincular serviço antes do recebimento

27/12/2026 · ATD-11 · RN-ATV-008 · RN-PRO-005 · RN-EXE-005 · [Regra do painel e critérios AC14 e AC15](../../../modulos/atendimento/SEND-PRD-Servicos-e-Equipamentos-v1.0.md#44-vínculo-antes-do-recebimento)

## Referência visual

Em **Equipamentos e serviços → Equipamentos → Adicionar equipamento**, o operador selecionou MAN-001 e um serviço de laboratório. A proposta aguarda aprovação. **Registrar recebimento agora** continua desligado e o botão principal mostra **Adicionar equipamento**.

[Desktop · 1366 px](vinculo-1366.png) · [Tablet · 820 px](vinculo-820.png) · [Celular · 390 px](vinculo-390.png)

## Referência para manutenção

- O [painel único](../../../../app/Filament/Resources/AssetCustodyEventResource/AddEquipment.php) oferece serviços compatíveis com saldo antes de registrar uma entrada. Ao selecionar um serviço externo, ocultar a opção de recebimento. Preservar a seleção válida ao alternar o controle.
- [AddCaseEquipment](../../../../app/Actions/ServiceCases/AddCaseEquipment.php) confere novamente o documento e os identificadores dos itens sob bloqueio. Com o controle desligado, a operação grava a identificação e os vínculos. Após o aceite, os vínculos acompanham a OS. A linha de proposta enviada por uma tela antiga deixa de ser válida.
- **Propostas comerciais** usa `proposals.manage` com [assignEquipment](../../../../app/Policies/ProposalPolicy.php). O comercial pode vincular na proposta vigente, inclusive direta, sem iniciar a custódia. O acesso à edição do documento e à remoção de vínculos permanece separado.
- **Solicitações** e **Recebimento e execução** usam `customer_requests.view` e `asset_custody.record` para o operador autorizado a receber pela solicitação. Este perfil acessa os serviços sem valores ou condições comerciais. A decisão do cliente, isoladamente, não autoriza o vínculo. O cadastro rápido permanece sujeito a `assets.manage` em **Cadastros**. Sem mudança de esquema, chaves de permissão ou atribuições.

## Verificação local

Dados fictícios no MySQL de testes, PHP 8.5.1 e renderizador de PDF simulado no teste comercial. A integração compara os campos da revisão emitida, incluindo o conteúdo congelado, o hash e a referência ao arquivo. Nenhum PDF de cliente foi alterado.

- [Integração comercial](../../../../tests/Feature/Proposals/CommercialIntegrationTest.php) com `CASE_ASSIGNMENT_SCREENSHOTS=1` e filtro `test_add_equipment_links_to_issued`. O [roteiro de Chrome](../../../../tests/Browser/service-cases.cjs) abre o painel pelo teclado, busca pela TAG e seleciona o serviço com o controle desligado nas três larguras. O teste Livewire salva o vínculo, confere o acesso restrito e verifica a OS após o aceite. Passou 1 teste com 59 asserções.
- A regressão de inclusão, vínculo, recebimento, modalidade, proposta direta, [remoção](../../../../tests/Feature/ServiceCases/RemoveCaseEquipmentTest.php) e [perfis](../../../../tests/Unit/PermissionGroupsTest.php) passou com 23 testes e 511 asserções. Essa rodada inclui o cenário acima sem capturas. O teste isolado de categorias também passou.
- Composer, Pint nos arquivos PHP envolvidos, sintaxe do roteiro de navegador e verificação das diferenças passaram. Homologação com a SEND pendente no [roteiro do piloto](../../../planejamento/homologacao.md#serviços-e-equipamentos).
