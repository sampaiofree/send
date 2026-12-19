# DEV-037 — Download em lote

RN-POR-004/005, RN-AUD-005/008, CT-02/23, UX-11/12.

Seleção explícita na página atual (15 documentos), limite de 20 MiB de PDFs, preparação síncrona com feedback e entrega autenticada independente. A migration 000048 registra lote temporário, escopo, versão de acesso, manifesto arquivo/revisão/hash, integridade e expiração. O ZIP é privado por dez minutos. `portal:expire-downloads` remove exclusivamente os arquivos temporários expirados, com agendamento a cada dez minutos. Preparação e entrega revalidam o vínculo e todos os arquivos, incluindo vigência exata sob lock do tenant. Um item inválido impede a entrega do lote completo. Auditoria registra preparação e entrega com IDs, sem bytes ou caminhos. Histórico não participa da seleção.

- [Seleção de dois documentos](01-selecao.png)
- [ZIP preparado](02-pronto.png)
- [Mobile](03-mobile.png)

Chrome/Herd baixou um ZIP de 268.712 bytes contendo os dois PDFs vigentes. Testes integrados verificaram bytes originais, seleção inválida, acesso por outro cliente, revogação, cancelamento entre preparação e entrega e limpeza privada. Migration aplicada no MySQL local, build/Pint aprovados. A operação do scheduler no destino será conferida na DEV-042.

Regressão completa em PHP 8.5/MySQL/Redis/Chrome: **251 testes, 3306 asserções, aprovada**. Recuperação da regressão da DEV-036 incluída. Homologação visual consolidada pendente.
