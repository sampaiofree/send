# Campos técnicos agrupados

27/12/2026 · RF-03, RN-ATV-002/004/005, CA-13, DEV-029A.2. Verificação local no Chrome com registros fictícios. Homologação com a SEND pendente.

## Como conferir

- Editar um tipo com vários campos. Os campos existentes começam recolhidos e cada resumo identifica o nome, o tipo, a unidade e a exigência de conferência quando aplicável. Campos novos abrem para preenchimento. Ao salvar, um erro de intervalo abre a linha afetada.
- Criar um campo numérico “Limite superior” em bar, de 0 a 100, obrigatório na conferência. A unidade é opcional, em texto livre de até 80 caracteres para números inteiros ou decimais. O sistema mostra o sufixo ao lado do número e mantém os valores na unidade informada, sem conversão.
- Na solicitação, escolher o tipo ou um equipamento. **Dados do equipamento** exibe Fabricante e Modelo, seguidos do grupo **Especificações técnicas** quando há campos. Todos ficam disponíveis e podem ficar vazios. Se o atendente informar um valor, aplicam-se os limites, o formato e as opções da versão associada.
- A seleção de um equipamento pode sugerir valores compatíveis já cadastrados, inclusive dos campos antes ocultos. Alterar a sugestão modifica apenas o pedido. Reabrir o pedido mantém inclusive as respostas em branco. A mudança não preenche itens antigos nem regrava versões.
- O cadastro completo e o rápido dispensam a opção de visibilidade. A configuração de obrigatoriedade permanece válida nas etapas técnicas correspondentes. Sem novas permissões ou migrações. O acesso continua sujeito a **Gerenciar tipos de equipamento** em **Cadastros** e às permissões da origem.

| Etapa | Desktop | Tablet | Celular |
| --- | --- | --- | --- |
| Resumos no editor | [1366 px](tipo-1366.png) | [820 px](tipo-820.png) | [390 px](tipo-390.png) |
| Configuração da unidade | [1366 px](campo-1366.png) | [820 px](campo-820.png) | [390 px](campo-390.png) |
| Grupo aberto na solicitação | [1366 px](retorno-1366.png) | [820 px](retorno-820.png) | [390 px](retorno-390.png) |

## Validações locais

PHP 8.5.1 e MySQL de testes. O Chrome usou páginas Laravel e atualizações Livewire no ambiente de testes. Não houve alterações em cadastros da empresa.

- 38 testes de integração com 663 asserções em AssetTypeTest, RequestEquipmentTest e cenários de CustomerRequestTest, CommercialIntegrationTest, AssetTest e WorkOrderTest. Incluem as versões anteriores, chaves indevidas, valores compatíveis, obrigatoriedade, unidade e autorização.
- Atendimento em três larguras com e sem campos técnicos. Em CommercialIntegrationTest, o cenário `test_case_item_without_equipment_keeps_the_active_catalog_and_accepts_a_report` com `CASE_TYPE_SCREENSHOTS=1 CASE_ADD_SCREENSHOTS=1` passou em 1 teste com 116 asserções PHP, além das verificações do navegador em [service-cases.cjs](../../../../tests/Browser/service-cases.cjs).
- Edição do tipo em um teste avulso com cinco asserções PHP e verificações do Chrome nas três larguras. O editor exibiu os resumos, permitiu expandir e recolher cada campo e reabriu a linha após uma tentativa de salvar o máximo abaixo do mínimo.
- Pint, sintaxe JavaScript, build e verificação do diff passaram.
