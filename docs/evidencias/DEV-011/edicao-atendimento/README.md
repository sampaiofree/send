# Editar equipamento e remover do atendimento

27/12/2026 · RF-03, RN-ATV-002/004/005/007/008, CA-13, CT-26 e UX-16. Validação local com dados fictícios. A homologação pela SEND continua pendente.

## Roteiro de verificação

1. Em **Equipamentos e serviços → Equipamentos**, abrir **Ações → Editar equipamento**. Conferir identificação, fabricante e modelo, campos técnicos da versão vinculada, localização e observações. O cliente e o tipo ficam fixos nesse acesso. Ao salvar, o cadastro permanente é atualizado e a ficha volta à mesma aba. Em Cadastros, a troca de tipo continua exigindo confirmação e limpa as especificações do tipo anterior.
2. Alterar o nome e informar uma faixa invertida. Corrigir o erro, conferir que o nome continua no formulário e salvar. Repetir a partir de uma edição aberta antes da alteração e conferir o bloqueio. Validar que uma sugestão já registrada na solicitação mantém o valor próprio.
3. Em **Remover do atendimento**, conferir o impacto, cancelar e abrir novamente. Confirmar para um equipamento sem recebimento, em rascunho editável. Preservar quantidades, preços, instruções e os demais equipamentos. Ao retirar uma seleção direta da solicitação, limpar seus dados técnicos próprios. Se for um vínculo secundário, manter as informações comuns da linha.
4. Conferir o evento no Histórico da ficha e tentar nova inclusão. A trilha de auditoria registra os itens afetados, a pessoa responsável e a data. Nova inclusão cria outra identificação e não restabelece as associações anteriores.
5. Verificar bloqueio em caso de recebimento, inclusive após devolução, equipamento indicado em proposta aprovada, vínculo na OS, execução em campo, encerramento e edição concorrente. A confirmação compara os vínculos apresentados com o estado atual. Os certificados vinculados à execução continuam protegidos.

## Permissões

Em **Cadastros**, a edição usa `assets.manage`. A edição pelo atendimento exige ainda acesso à ficha e presença do equipamento do mesmo cliente. A remoção reaproveita a autorização de identificação da etapa. Alterar serviços vinculados requer permissão para editar o rascunho de origem, em **Solicitações** ou **Propostas comerciais**. O acesso apenas à custódia não permite editar o rascunho. O catálogo de permissões permanece inalterado.

## Chrome com Livewire e MySQL de testes

| Tela | Computador | Tablet | Celular |
| --- | --- | --- | --- |
| Menu do equipamento | [1366 px](menu-1366.png) | [820 px](menu-820.png) | [390 px](menu-390.png) |
| Edição | [1366 px](editar-1366.png) | [820 px](editar-820.png) | [390 px](editar-390.png) |
| Seção técnica | [1366 px](tecnica-1366.png) | [820 px](tecnica-820.png) | [390 px](tecnica-390.png) |
| Confirmação | [1366 px](remover-1366.png) | [820 px](remover-820.png) | [390 px](remover-390.png) |

## Resultados locais

- PHP 8.5.1, extensões, `composer validate` e `composer check-platform-reqs --lock` conferidos. A migração `2026_12_27_000001_allow_service_case_asset_removal` foi aplicada em MySQL de testes e na base local de desenvolvimento.
- A seleção de regressão do PHPUnit passou com 39 testes e 710 asserções em AssetTest, RemoveCaseEquipmentTest, CustodyReceiptTest, CommercialIntegrationTest e CertificateDraftTest. A nova verificação do histórico e a cobertura adicional de encerramento foram conferidas na rodada final de remoção, com 10 testes e 76 asserções.
- O cenário `editar-equipamento` de `tests/Browser/service-cases.cjs` passou com Chrome local. Foram verificados menu por teclado, saída sem alterações, preservação por Escape e Continuar editando, descarte com navegação lenta, gravação, retorno à ficha, cancelamento da remoção e remoção confirmada. Para repetir, executar o método `test_case_equipment_registration_suggests_permanent_values_without_overwriting_them_from_the_request` de CommercialIntegrationTest com `CASE_ASSET_EDIT_SCREENSHOTS=1` e Chrome configurado.
- Passaram Pint nos arquivos PHP envolvidos, `node --check tests/Browser/service-cases.cjs`, `npm run build` e `git diff --check`.
