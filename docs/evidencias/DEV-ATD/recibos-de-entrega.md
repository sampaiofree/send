# Recibos de entrega no atendimento

**24/12/2026 · ATD-11 · PHP Herd 8.5.1, MySQL 8.4 e Chrome local**

A ficha abre **Equipamentos e serviços → Equipamentos** na [lista unificada](../Servicos-e-equipamentos/README.md#lista-unificada-de-equipamentos). Em **Recibos de entrega**, a equipe pode emitir, visualizar e baixar a via privada. A emissão exige `asset_custody.record` em **Recebimento e execução**. A consulta segue a autorização da custódia da ficha.

## Verificação local

- [CustodyReceiptTest](../../../tests/Feature/Custody/CustodyReceiptTest.php) cobre seleção de 300 entradas entre páginas, pesquisa, desmarcação, chegada posterior de novo item, falha recuperável, arquivo original após mudança cadastral e acesso por perfil e empresa. A conferência complementar do proprietário passou com 2 testes e 51 asserções.
- [CommercialIntegrationTest](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) cobre as entradas da solicitação e da OS após o aceite, a seleção após devolução e a consulta por um perfil operacional sem permissão para emitir. [RequestConversionConcurrencyTest](../../../tests/Feature/CustomerRequests/RequestConversionConcurrencyTest.php) usa dois processos MySQL para verificar que só um deles consegue emitir com a mesma entrada.
- O PDF fictício exibiu 300 equipamentos em 12 páginas A4, com cabeçalho da tabela repetido, paginação e a data de emissão. A extração do texto conferiu as 300 TAGs, na ordem da seleção. Os horários de recebimento não aparecem no PDF.
- A verificação local incluiu Custódia, Arquivos privados e categorias de permissões. Passaram 19 testes com 260 asserções, além de 3 testes com 193 asserções de continuidade e concorrência. Composer, Pint nos PHP da entrega, `node --check tests/Browser/service-cases.cjs`, `npm run build` e `git diff --check` passaram.

## Navegação e capturas

O teste de navegador passou em 1366, 820 e 390 px, com 86 asserções no cenário de custódia. Conferiu seleção por teclado, saída sem alterações, preservação da seleção ao pressionar Escape ou continuar editando e descarte com navegação lenta sem um segundo aviso.

[Seleção em celular](recibos/emissao-390.png) · [Lista em desktop](recibos/lista-1366.png) · [Lista em celular](recibos/lista-390.png) · [Primeira página do PDF de 300 equipamentos](recibos/pdf-pagina-01.png)

A migração `2026_12_24_000005_create_custody_receipts` foi aplicada em `send_dev` e `send_test`. A correção de recibos emitidos segue pendente de decisão. A conferência com a SEND permanece na homologação.
