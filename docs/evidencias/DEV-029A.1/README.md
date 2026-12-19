# DEV-029A.1 — Instruções técnicas da solicitação à execução

Verificação local em 19/12/2026, com dados fictícios da Atlas Metrologia (Demo). Aguardando homologação do desenvolvedor. Aplicam-se RN-TEN-002/003, RN-ACL-001/006, RN-PRO-005/009, RN-OS-007, RN-EXE-002 e UX-16.

## Roteiro de homologação

Usar a empresa **Atlas Metrologia (Demo)** no SEND local. As políticas de Marina Costa permitem abrir as cinco etapas abaixo. A verificação do sigilo foi feita separadamente com um perfil que possuía somente `executions.record`.

| Etapa | Conferência |
| --- | --- |
| [Solicitação 6](http://send.test/app/ui-preview-atlas/customer-requests/6) | O manômetro MAN-001 mantém a faixa de 0 a 100 bar, os pontos 20, 40, 60, 80 e 100 bar, o local Embarcação X e a orientação “Realizar calibração antes de qualquer ajuste”. |
| [Proposta DEMO-P-0015/26](http://send.test/app/ui-preview-atlas/proposals/8) | A revisão 00 aprovada mantém as instruções e, separadamente, a observação comercial de teste. Conferir o preço unitário de R$ 350,00, o desconto de R$ 50,00 e o total de R$ 300,00. |
| [PDF da revisão 00](http://send.test/proposal-documents/ui-preview-atlas/8/12) | Os dois textos destinados ao cliente têm rótulos distintos. A observação operacional da OS fica fora do documento. |
| [OS DEMO-OS-00320](http://send.test/app/ui-preview-atlas/work-orders/34) | O aceite gerou a OS e houve liberação operacional. A observação manual “Conferir a identificação no recebimento.” permanece separada das instruções aprovadas. |
| [Registrar execução do item 53](http://send.test/app/ui-preview-atlas/work-orders/34/itens-execucao?planned=53) | Conferir as cinco instruções antes do formulário. Limpar a seleção do item previsto e selecioná-lo novamente. A seção deve desaparecer e reaparecer. Sair sem salvar para manter o cenário disponível. |

O serviço de demonstração contratado é de laboratório. “Embarcação X” registra o local solicitado em texto livre. O cadastro não altera automaticamente a modalidade do serviço ou o local efetivo da execução. A OS ficou liberada, sem execução registrada.

## Evidências no Chrome

| Tela | Desktop 1440 × 960 | Celular 390 × 844 |
| --- | --- | --- |
| [Nova proposta direta](http://send.test/app/ui-preview-atlas/proposals/create) | [Campos e orientações](rascunho-desktop.png) | [Campos e orientações](rascunho-mobile.png) |
| Proposta aprovada | [Detalhe comercial](proposta-desktop.png) | [Detalhe comercial](proposta-mobile.png) |
| Técnico com permissão exclusiva de execução | [Execução](execucao-desktop.png) | [Execução](execucao-mobile.png) |

- As seis capturas de página inteira ficaram sem rolagem horizontal. O teste de teclado e descarte no formulário de proposta cobriu saída sem alteração, Escape, continuar editando e descarte com navegação atrasada em 1,65 s. Os dois textos foram preservados até o descarte. Nenhum diálogo nativo apareceu.
- No perfil técnico, a OS e o formulário responderam com HTTP 200. O acesso à proposta retornou HTTP 403. A inspeção dos dois documentos HTML e de quatro respostas Livewire, incluindo troca de seleção, não encontrou os valores, campos financeiros, condições de pagamento, faturamento ou observação comercial do cenário. Os vínculos dos dois usuários temporários foram desativados após a verificação.
- A proposta foi emitida pelo fluxo da aplicação. O PDF de uma página foi renderizado e conferido visualmente. O SHA-256 do arquivo coincide com o registro privado.
- O isolamento é feito por campo. Os textos livres são revisados por quem elabora a proposta. Evitar valores e anotações internas no conteúdo destinado à equipe técnica ou ao cliente.

## Revisões e compatibilidade

- Preço, desconto, pagamento e observações comerciais preservam o planejamento. Uma alteração aprovada de faixa ou de pontos exige nova aplicação operacional. A revisão já liberada permanece vigente até a liberação da nova. Execuções existentes mantêm a linha histórica.
- Quando os itens se repetem, a numeração da linha de origem ajuda a conservar as anotações de cada um. Se houver anotação sem correspondência segura, o aceite permanece registrado e a liberação fica bloqueada. Conferir o planejamento, preservar a informação na linha correta ou nas observações gerais, salvar e usar **Aplicar aceite comercial**.
- A migration incremental 000051 foi aplicada nas bases locais de desenvolvimento e teste. Nenhuma observação antiga foi promovida a instrução. A conferência dos oito aceites e das nove revisões de proposta anteriores na Atlas encontrou zero divergências nos hashes de planejamento, conteúdo e checksums de template.
- O campo legado da OS, a numeração, a criação direta e as permissões financeiras globais foram preservados.

## Validações automatizadas

- PHP 8.5.1 e MySQL 8.4. `composer validate` e `composer check-platform-reqs --lock` aprovados.
- `PDF_TEST_REDIS=true php -d memory_limit=512M vendor/bin/phpunit` com o Chrome local configurado em `PDF_CHROME_PATH` e `PUPPETEER_EXECUTABLE_PATH`. Resultado de 271 testes e 3.665 asserções em 2 min 42 s.
- `CommercialIntegrationTest` cobre a conversão, a proposta direta, itens repetidos, tentativas de sobrescrita, separação de dados no Livewire, autorização, isolamento entre empresas, revisões e compatibilidade. `ProposalIssuanceTest` verifica os dois modelos de PDF e a preservação da revisão anterior. `CustomerRequestTest` verifica o destino dos campos convertidos.
- `vendor/bin/pint --test`, `npm run build` e `git diff --check` aprovados.
