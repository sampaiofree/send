# DEV-029 — Propostas e itens

Implementada para homologação local em 19/12/2026, após a aprovação da DEV-028. Referências RN-PRO-001–004, RN-SRV-004, RN-NUM-006 e CT-03.

## Cenários

Empresa fictícia Atlas Metrologia (Demo), utilizando a conta de homologação anterior com a permissão `proposals.manage` concedida nesse contexto.

| Cenário | Acesso | Resultado |
| --- | --- | --- |
| Lista | [Propostas](http://send.test/app/ui-preview-atlas/proposals) | Menu Comercial, pesquisa, filtros e criação em página própria |
| CT-03 | [Técnico-comercial](http://send.test/app/ui-preview-atlas/proposals/2) | 20 manômetros genéricos, R$ 165,50 por unidade, subtotal R$ 3.310,00, desconto R$ 100,00 e total R$ 3.210,00 |
| Comercial | [Comercial simples](http://send.test/app/ui-preview-atlas/proposals/1) | Cinco equipamentos por quantidade e um identificado; total R$ 800,00 |

A proposta técnica foi criada e editada na interface. O desconto inicial de R$ 110,00 resultou em R$ 3.200,00; a edição para R$ 100,00 resultou em R$ 3.210,00. Conferidos os rascunhos no banco, inclusive a quantidade genérica sem `asset_id` e a ausência de número reservado.

## Evidências

- [Listagem de propostas](01-lista-inicial.png)
- [Editor inicial](02-editor-inicial.png)
- [Editor técnico-comercial](03-editor-tecnico.png)
- [Proposta criada](04-proposta-tecnica.png)
- [Confirmação de descarte](05-descarte.png)
- [Proposta editada](06-proposta-editada.png)
- [Consulta móvel](07-mobile.png)
- [Modelo comercial simples](08-proposta-comercial.png)

## Implementação

- Migration incremental `2026_12_19_000041_create_proposal_drafts.php`: identidade, revisão 00 e itens com FKs compostas e constraints de estado, quantidades e valores.
- `SaveProposalDraft`, `ResolveProposalDraft`, `ProposalTotals`, policy e models centralizam transação, isolamento, compatibilidade, cálculo decimal, idempotência e proteção contra edição concorrente. O desconto é absoluto por item e o arredondamento aplicado ao bruto de cada linha é metade para cima.
- O editor reutiliza as ações de cadastro rápido autorizadas, apresenta total em tempo real, mantém preços negociados e aceita campos monetários com vírgula. O cliente da proposta permanece fixo após a criação.
- Formalização, numeração definitiva, PDF e revisões pertencem à DEV-030; aceite comercial, configuração de exigência de proposta e conversão idempotente em OS pertencem à DEV-031.

## Validação

- PHP 8.5.1, extensões e requisitos da plataforma Composer conferidos. Migration aplicada em MySQL 8.4 de desenvolvimento e teste.
- Suíte completa com PDF/Redis: 237 testes, 2910 asserções aprovadas. Após ajuste visual da seleção técnico-comercial, suíte direcionada final: 4 testes, 67 asserções aprovadas (preços, arredondamento, CT-03, FKs compostas, reenvio, atualização concorrente, acesso e fluxos Filament).
- Pint nos arquivos da DEV-029, build Vite e `git diff --check` executados com sucesso.
- Chrome/Herd: criação técnica via interface, seleção de cliente, instalação e serviço, exibição das responsabilidades, preço sugerido, negociação, total calculado, edição, confirmação de descarte e Escape preservando os dados. Consulta em desktop e celular sem rolagem horizontal. Ações de interface sem diálogo nativo inesperado.

A próxima etapa aguarda a aprovação da homologação DEV-029.
