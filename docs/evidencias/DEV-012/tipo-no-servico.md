# Primeiro tipo de equipamento no cadastro de serviço

26/12/2026 · Verificação local com dados fictícios · RF-04, RN-SRV-002/003, RN-ATV-003/006 · Aceite da SEND pendente

Em **Catálogo de serviços → Novo serviço**, preencher o nome e abrir **Equipamentos compatíveis**. **Todos os tipos** inclui tipos futuros e permite salvar sem cadastrar nenhum. Para restringir o serviço, usar **Cadastrar tipo de equipamento → Salvar e selecionar**. O painel informa a mudança para **Tipos específicos**. É possível incluir mais tipos, reutilizar um registro ativo ou voltar a **Todos os tipos**. O tipo salvo permanece na empresa mesmo se o serviço for descartado.

| Etapa | Computador | Celular |
|---|---|---|
| Atalho com o catálogo vazio | [1440 px](tipo-no-servico/atalho-1440.png) | [390 px](tipo-no-servico/atalho-390.png) |
| Primeiro tipo selecionado | [1440 px](tipo-no-servico/selecionado-1440.png) | [390 px](tipo-no-servico/selecionado-390.png) |

Na solicitação e na proposta, **Sem equipamento** continua a filtrar os serviços existentes. Ao criar um serviço, o usuário pode mudar a sugestão **Não se aplica**. Se o novo serviço exigir equipamento, o item sem tipo nem ativo passa para **A identificar ou por tipo** ao salvar o serviço. Se houver apenas um tipo compatível, ele já vem selecionado. A gravação do item é separada.

## Verificação

- PHP Herd 8.5.1, MySQL 8.4 em `send_test`, Chrome local e Puppeteer. `composer validate`, `composer check-platform-reqs --lock`, `vendor/bin/pint --test` nos arquivos alterados, `node --check tests/Browser/service-type.cjs` e `npm run build` passaram.
- PHPUnit passou em 50 testes selecionados de catálogo, cadastros rápidos, permissões, solicitação, proposta e OS. Incluídos [catálogo vazio, duplicidade, vínculos e acesso entre empresas](../../../tests/Feature/Services/ServiceCatalogTest.php), [tipo e versão na solicitação](../../../tests/Feature/CustomerRequests/CustomerRequestTest.php) e [filtro de serviços e mudança na proposta](../../../tests/Feature/Proposals/CommercialIntegrationTest.php).
- Após ampliar a cobertura de descarte, `vendor/bin/phpunit tests/Feature/Services/ServiceTypeBrowserTest.php` passou nas duas larguras, com 47 asserções. O [teste no Chrome](../../../tests/Browser/service-type.cjs) cria categoria e tipo por teclado e confere o serviço salvo. No computador, também verifica Escape, **Continuar editando** e **Descartar cadastro**.
- **Cadastros** mantém `services.manage` para o serviço e `asset_types.manage` para criar tipos. Sem a segunda permissão, o atalho fica oculto e o servidor recusa a criação de tipo. As permissões da tela de origem continuam necessárias. Nenhuma nova permissão ou alteração de banco.
