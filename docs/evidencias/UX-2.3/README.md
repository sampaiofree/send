# UX 2.3 · Itens de Solicitações

Primeira etapa para homologação visual. No painel da empresa, abra **Comercial → Solicitações** e escolha **Nova solicitação** ou **Editar rascunho**. Propostas comerciais e ordens de serviço aguardam a aprovação desta etapa.

[Desktop amplo](tabela-1672.png) · [Notebook](tabela-1366.png) · [Tablet](cards-820.png) · [Celular](cards-390.png) · [Celular estreito](cards-320.png)

![Tabela com cinco itens solicitados e o terceiro botão Detalhes destacado](tabela-1672.png)

## Visualização da solicitação

Ao abrir uma solicitação, cada item ocupa uma linha na tabela de consulta. Em telas estreitas, o botão com o ícone de olho abre as informações completas, incluindo serviço, equipamento e instruções. O link de origem na proposta aponta para a linha correspondente.

[Consulta no desktop](consulta-1366.png) · [Consulta no celular](consulta-390.png) · [Detalhes de leitura](consulta-detalhes-390.png)

## O que conferir

| Interação | Resultado esperado |
| --- | --- |
| Escolher o cliente | A seção de itens aparece com quantidade inicial 1. É possível buscar um equipamento pela TAG ou usar o botão + para cadastrá-lo. |
| Informar o pedido | A descrição ou o serviço libera as instruções em Detalhes. A quantidade fica bloqueada em 1 ao selecionar um equipamento identificado. |
| Adicionar item | O foco vai para a descrição da nova linha. Tab avança pelos controles habilitados. A numeração e o contador acompanham as inclusões e exclusões. |
| Abrir Detalhes | O painel exibe os complementos da linha. Aplicar mantém os dados no formulário, sem gravar a solicitação. O fundo azul indica detalhes preenchidos, inclusive o valor zero. |
| Cancelar ou pressionar Escape | Sem alterações, o painel fecha. Com alterações, é possível continuar editando ou descartar apenas o que mudou no painel. |
| Salvar com erro técnico | A linha e o botão ficam marcados em vermelho. Se o primeiro erro estiver nos detalhes, o painel se abre com o valor preservado e a mensagem junto ao campo. |

| Tela | 1.366 × 768 | 390 × 844 |
| --- | --- | --- |
| Instruções do serviço | [Painel](detalhes-1366.png) | [Painel](detalhes-390.png) |
| Cancelamento com alteração | [Confirmação](descarte-1366.png) | [Confirmação](descarte-390.png) |
| Capacidade acima do limite | [Validação](erro-1366.png) | [Validação](erro-390.png) |

## Verificação

Chrome com Puppeteer, aplicação Laravel e chamadas Livewire processadas no ambiente de testes com dados fictícios. As larguras de celular e tablet foram simuladas. O mesmo formulário fornece as células e os cards.

- Em 1.366 e 390 px, foram testados rascunhos com 1, 10 e 50 itens. Em cada caso foram conferidos o contador, a inclusão com foco, a digitação sem requisições, a aplicação de uma TAG e a remoção de uma linha anterior, comparando o conteúdo das demais.
- No MySQL de testes, a gravação nos três volumes foi conferida pelos IDs, descrições, quantidades e observações dos itens mantidos.
- Os testes de permissões verificam a ausência de preços e descrições comerciais no HTML, nos dados e nos efeitos Livewire de Solicitações, inclusive ao abrir e fechar Detalhes. Aplicam-se RN-TEN-002, RN-TEN-003, RN-ACL-001 e RN-ACL-006 do [BRD](../../produto/BRD_2.md).
- A [exibição progressiva da UX 2.2](../../ux/SEND-PRD-UX-2.2-Exibicao-Progressiva.md) continua ativa. Rascunhos retomados mantêm acesso direto aos complementos.
