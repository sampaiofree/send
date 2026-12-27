# DEV-029A.2 — Campos do equipamento na solicitação do cliente

Verificação local em 19/12/2026 com dados fictícios. Homologação funcional pelo laboratório pendente. Aplicam-se RN-TEN-002/003, RN-ACL-001/006, RN-ATV-001–005/007, RN-PRO-002/005/009, RN-OS-007, RN-EXE-002, CA-01/03/13, CT-01/03/26 e UX-16.

**Atualização de 27/12/2026.** [Fabricante e Modelo](dados-basicos/README.md) já ficam disponíveis para todos os tipos. O [cadastro rápido](cadastro-rapido/README.md) permite configurar os campos técnicos na criação. Os [campos técnicos agrupados](campos-agrupados/README.md) aparecem automaticamente e são opcionais na solicitação. As capturas abaixo registram a etapa de 19/12.

## Como reproduzir na Atlas de demonstração

1. Em [Tipos de equipamento](http://send.test/app/ui-preview-atlas/settings/asset-types), configure dois tipos de demonstração com os campos abaixo. Em **Campos técnicos**, informe as unidades e a obrigatoriedade na conferência, quando aplicáveis. Confira a prévia. Salvar de novo sem mudanças deve manter a versão.
2. Em [Nova solicitação](http://send.test/app/ui-preview-atlas/customer-requests/create), selecione um cliente fictício. Deixe o serviço a identificar e descreva a necessidade em cada linha. Escolha o equipamento cadastrado na primeira e o tipo na segunda.
3. Corrija ou limpe uma sugestão do cadastro. Troque o tipo da segunda linha e pressione Escape. Confira os valores, salve e reabra pela [lista de solicitações](http://send.test/app/ui-preview-atlas/customer-requests). Uma resposta apagada deve continuar vazia.
4. Num rascunho de teste separado, exclua a primeira linha, salve e reabra. Confira o sensor da segunda linha. Renomeie o campo na configuração e confira a versão original no pedido salvo.
5. Encaminhe a solicitação com os dois itens. Em **Gerar proposta**, abra **Consultar item da solicitação** em cada linha. A instrução de calibração pertence ao primeiro item. A leitura do sensor e a capacidade informada ficam na origem.

| Item fictício | Campos de atendimento | Instrução de serviço |
|---|---|---|
| Manômetro MAN-04 | Fabricante Instrumentos Alfa, modelo M100, faixa de medição de 0 a 100 bar | Calibrar de 0 a 50 bar em 0, 25 e 50 bar. |
| Termômetro | Fabricante Sensores Beta, faixa de temperatura de −20 a 120 °C, sensor Pt100 | Sem instrução adicional |

Todos os campos do tipo aparecem no primeiro contato com preenchimento opcional. A obrigatoriedade de conferência e aprovação permanece independente. Uma faixa antiga preenchida conserva o campo **Faixa informada na solicitação original** e o envio anterior como **Faixa**.

## Evidências no Chrome

As capturas usam uma empresa temporária no MySQL de testes. Os números exibidos pertencem àquela base. A empresa de teste foi desativada ao final. Os links acima abrem a Atlas do ambiente local de desenvolvimento.

| Verificação | Desktop 1440 × 960 | Celular 390 × 844 |
|---|---|---|
| Configuração dos dois controles | [Campos técnicos](configuracao-desktop.png) | [Campos técnicos](configuracao-celular.png) e [prévia](previa-celular.png) |
| Solicitação com dois tipos | [Formulário](pedido-desktop.png) | [Formulário](pedido-celular.png) e [confirmação de troca](troca-celular.png) |
| Capacidade e faixa pedida | [Detalhe](detalhe-desktop.png) | [Detalhe](detalhe-celular.png) |
| Consulta da origem no comercial | [Proposta](proposta-desktop.png) | [Proposta](proposta-celular.png) |

- As páginas capturadas ficaram sem rolagem horizontal. A pesquisa por TAG funcionou pelo teclado. Escape preservou os valores na troca de tipo e de cliente. Confirmar a mudança de cliente limpou os dados coletados. No cadastro rápido, a confirmação apareceu após o fechamento do painel e o cancelamento manteve o texto digitado.
- A saída sem edição foi direta. Com alteração pendente, Escape e **Continuar editando** preservaram os dados. **Descartar e sair** concluiu uma navegação com atraso de 1,8 s sem novo aviso. Nenhum diálogo nativo apareceu.
- Após salvar e reabrir o rascunho, excluir a primeira linha e gravar, o termômetro manteve fabricante, faixa e sensor. No segundo pedido, cada link da proposta apontou para o item correspondente. Somente o primeiro texto de instruções recebeu a faixa solicitada.
- A conversão completa, a revisão comercial e a leitura pelo técnico foram verificadas nos testes de integração. O teste de integração usa um renderizador de proposta simulado. A etapa não acrescenta campos ao PDF, ao portal ou aos certificados.

## Integridade e validações

A migration 000052 foi aplicada em `send_dev` e `send_test`, sem preencher linhas antigas. A aplicação preserva a versão por item, o rótulo de identificação e as respostas estruturadas. O vínculo da linha de proposta fica fora dos campos enviados ao cliente e do conteúdo das instruções. A edição de dados de atendimento não grava especificações no equipamento.

- `RequestEquipmentTest` cobre visibilidade e obrigatoriedade independentes, seis tipos de dados, limites, zero, Não, branco, decimal com vírgula, combinação de versões, acesso indevido, campos ocultos, cancelamento, edição e exclusão no repetidor. O teste com equipamento cadastrado compara seus atributos antes e depois da conversão e verifica o pedido após uma mudança de cadastro.
- `CommercialIntegrationTest` verifica a linha de origem após retirar outra linha na conversão, a revisão e o texto exibido ao técnico sem preço ou dados alheios. A cobertura da DEV-029A.1 permanece para os detalhes legados.
- PHP 8.5.1 do Herd, extensões conferidas na CLI e no binário FPM 8.5. MySQL 8.4.13. `composer validate` e `composer check-platform-reqs --lock` passaram. Sem mudanças de dependências.

## Resultado da regressão

- Os 17 testes de solicitações e os 28 de propostas passaram, com 930 asserções no conjunto. Os oito casos de `RequestEquipmentTest` somam 103 asserções.
- A primeira regressão integral passou em 3 min 11 s com os 287 testes disponíveis naquele momento. Durante a implementação, o projeto recebeu outros ajustes de rótulos e propostas. As capturas da proposta registram a tela disponível no momento da verificação dos vínculos.
- Na rodada ampliada, outras suítes também usaram `send_test`. Houve conflitos de bloqueio MySQL 1213, inclusive na configuração de numeração. Com armazenamento temporário separado, a rodada de 291 casos registrou 23 erros de bloqueio. Foram repetidos os casos afetados e os grupos de solicitações e propostas, incluindo os testes acrescentados durante a execução. Os sete casos restantes de certificados passaram juntos em 19,8 s, com 111 asserções, após aguardar a outra execução.
- **Resultado consolidado de 300 testes e 4.696 asserções, todos aprovados por etapas.** A conferência comparou o último resultado JUnit por classe, método e conjunto de dados com a lista de `vendor/bin/phpunit --list-tests-xml`. Nenhum caso faltou ou foi contado duas vezes. Para reproduzir, usar a base exclusiva `send_test`, sem suítes concorrentes, o Chrome local em `PDF_CHROME_PATH` e `PUPPETEER_EXECUTABLE_PATH` e executar `PDF_TEST_REDIS=true php -d memory_limit=512M vendor/bin/phpunit`.
- `vendor/bin/pint --test`, `npm run build` e `git diff --check` aprovados. Sem push ou deploy.
