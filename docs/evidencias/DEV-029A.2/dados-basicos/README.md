# Fabricante e Modelo na solicitação

**Atualização posterior na mesma data.** O [agrupamento dos campos técnicos](../campos-agrupados/README.md) substituiu a escolha de visibilidade. As capturas e os resultados abaixo registram a etapa anterior.

Verificação local de 27/12/2026 · DEV-029A.2 · RN-ATV-002 · Homologação com a SEND pendente.

Ao criar ou editar um tipo, o laboratório escolhe quais campos técnicos exibir na solicitação. Fabricante e Modelo já ficam disponíveis em **Dados do equipamento** quando o atendente seleciona o tipo ou um equipamento. O preenchimento é opcional, inclusive no cadastro rápido de um tipo sem campos técnicos.

Exemplo com dados fictícios: ao escolher um manômetro, informar **Instrumentos Demo** e **M-12** no item ou deixar os dois campos em branco. O pedido mantém seus próprios valores sem alterar o equipamento do cliente. A mudança preserva as versões do tipo e não preenche pedidos anteriores. Itens antigos sem versão mantêm o comportamento anterior enquanto a seleção permanecer a mesma.

| Tela | Desktop | Celular |
| --- | --- | --- |
| Editar tipo sem campos técnicos | [1366 px](tipo-1366.png) | [390 px](tipo-390.png) |
| Adicionar serviço na solicitação | [1366 px](dados-basicos-1366.png) | [390 px](dados-basicos-390.png) |

## Verificação

Testes locais com PHP 8.5.1 e MySQL de testes. As capturas usam registros fictícios e páginas renderizadas pelo Laravel com as chamadas do Livewire processadas na sessão de teste.

- PHPUnit em AssetTypeTest, RequestEquipmentTest e cenários relacionados de CustomerRequestTest, ServiceCatalogTest e CommercialIntegrationTest passou em 31 testes com 533 asserções. Inclui tipo antigo com apenas Modelo, limite de 160 caracteres, campos homônimos e cadastro rápido.
- AssetTest passou em 18 testes com 267 asserções.
- CommercialIntegrationTest com CASE_ADD_SCREENSHOTS=1 passou em um teste com 64 asserções. O Chrome abriu o painel em 1366, 820 e 390 px, preencheu os dois campos e confirmou o descarte ao mudar para **Identificar depois**.
- Verificação avulsa de edição do tipo em Chrome com Livewire passou em um teste com quatro asserções PHP e verificações no navegador em 1366 e 390 px. Conferidos os campos técnicos, a ausência dos seletores antigos e a largura da página.
- Pint nos 11 arquivos PHP, verificação de sintaxe de tests/Browser/service-cases.cjs e npm run build concluídos com sucesso.

Permanecem as permissões de **Cadastros** para gerenciar tipos (`asset_types.manage`) e equipamentos (`assets.manage`) e de **Solicitações** para consultar (`customer_requests.view`) e editar (`customer_requests.manage`). Sem mudança de permissões, migração ou atualização em lote.
