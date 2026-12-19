# DEV-027 — Revisão da ordem de serviço e histórico

Implementação local em 19/12/2026, para homologação. Referências RN-OS-001–012, RN-DIV-001–010, RN-NUM-004/008, CA-04 e CT-10. A especificação detalhada autorizada foi aplicada preservando todo o trabalho local da DEV-026.

## Cenário obrigatório CT-10

[DEMO-OS-00312 — Comparativo com revisão 01 liberada](http://send.test/app/ui-preview-atlas/work-orders/24?tab=comparison) · [Histórico das revisões](http://send.test/app/ui-preview-atlas/work-orders/24?tab=revisions) · [Comparação 00 × 01](http://send.test/app/ui-preview-atlas/work-orders/24/revisoes/26?tab=comparison) · [Planejamento histórico 00](http://send.test/app/ui-preview-atlas/work-orders/24/revisoes/25)

A numeração fictícia permanente foi atribuída pela sequência de demonstração existente. O número `DEMO-OS-00312` representa o exemplo de OS 14710 da especificação, sem alteração de configuração numérica ou consumo de novo número na revisão.

| Item | Revisão 00 | Fato registrado | Revisão 01 | Resultado |
|---|---|---|---|---|
| REV027-F-A | Previsto | Realizado | Mantido | 1 executado, saldo 0 |
| REV027-F-B | Previsto | Não localizado | Substituído por C | Ausência preservada no histórico |
| REV027-F-C | Substituto | Realizado | Equipamento específico na mesma linhagem de B | 1 executado, saldo 0 |
| REV027-F-D | Adicional | Realizado | Equipamento específico incluído | 1 executado, saldo 0 |

A revisão 00 permaneceu vigente durante a elaboração da 01. A autorização de escopo para B, C e D foi registrada previamente à liberação da revisão, com data real fictícia pertinente a cada fato. As quatro ocorrências permanecem vinculadas à revisão original (ID 25), e as três resoluções referenciam a revisão 01 (ID 26). O hash SHA-256 do snapshot da revisão original, conferido antes e depois da liberação, é `74a7a8f197bbadb8c64e5d8569436bd34f575076521c1f134164f022eb0998a2`. Não houve nova numeração da OS nem alteração nas execuções. O teste de publicação independente demonstrou a integridade do PDF de A e ausência de bloqueio indevido.

## Cenário disponível para teste manual

[DEMO-OS-00311 — OS aberta, revisão 00 e divergências encaminhadas](http://send.test/app/ui-preview-atlas/work-orders/23?tab=comparison)

A conta local fictícia `revisoes.demo@send.test` possui permissões de revisão, liberação e conciliação e acesso à OS de demonstração Atlas. O login foi validado no navegador. A senha é entregue na mensagem de homologação; não é armazenada neste documento. A conta temporária utilizada nas capturas foi desativada.

1. Abra o Comparativo e escolha Criar revisão, inclusive a partir da divergência de substituição. Informe justificativa e associe as divergências de B, C e D.
2. Na página da revisão 01, mantenha REV027-M-A, retire REV027-M-B da seleção e selecione REV027-M-C. Adicione um item, escolha Calibração de pressão (Demo), modalidade Laboratório, Selecionar equipamentos e REV027-M-D. Atualize o escopo e salve para conferência.
3. Confira o comparativo anterior/novo e a indicação de que a revisão 00 ainda está vigente. A OS mantém seu número.
4. A liberação exige confirmação e autorização externa fictícia com motivo, data real, responsável, meio e referência. Use a data da autorização fictícia obtida, sem retrodatação. No cenário 00311, D está encaminhado mas ainda possui autorização de adicional pendente. Após liberar o planejamento, a divergência de D permanece impeditiva, mesmo com o instrumento previsto na revisão 01. Se for registrado posteriormente o comprovante de uma autorização prévia fictícia válida, uma avaliação autorizada pode fundamentar a resolução na revisão vigente.
5. Na aba Revisões, consulte a 00 e a 01 e compare. Para testar abandono, crie uma revisão subsequente, informe motivo e abandone. A próxima revisão usa o número seguinte.

A primeira jornada visual [DEMO-OS-00310](http://send.test/app/ui-preview-atlas/work-orders/22?tab=comparison) foi preservada: a automação incluiu D como previsão genérica em vez de equipamento identificado. O sistema conservou a revisão liberada e o impedimento da ausência de B, pois a previsão genérica ainda cobria B. O CT-10 específico foi então preparado para a 00312 com A, C e D individualizados, e a confirmação final foi realizada na interface. Essa distinção entre os exemplos é importante para interpretar as capturas e os estados de homologação.

## Implementação

- Migrations incrementais 000034 aplicadas no MySQL dedicado de desenvolvimento e testes. Slots gerados e UQs garantem um rascunho e uma revisão liberada por OS; registro UUID torna a criação idempotente e a numeração de revisão é obtida sob lock da OS/tenant. O predecessor e a linhagem dos itens, vínculos de divergência e cobertura histórica usam chaves compostas contextuais.
- `ManageWorkOrderRevisions`, `SavePlanningItems`, `ReleaseWorkOrderRevision` e `ResolveRevisionDiscrepancies` concentram os casos de uso críticos. A conferência utiliza snapshot persistido, comparação com cadastros novamente resolvidos e fingerprint de conteúdo e decisões relacionadas. A aprovação ocorre na confirmação explícita da liberação, com nova verificação e autorização de escopo. A troca de vigência e resolução aplicável são atômicas. O abandono preserva histórico e número de revisão. A revisão 00 não foi reescrita.
- `RevisionCoverage` transporta ocorrências compatíveis por linhagem e vínculos explícitos e, para equipamento identificado, por correspondência única de IDs. UQ evita duplicar ocorrência em uma revisão; `PlannedItemProgress` agrega as ocorrências diretas e transportadas, preservando tentativas e quantidades. As execuções novas referenciam a revisão liberada; repetição após revisão reaproveita a correspondência quando disponível.
- `work_orders.revise` cria/edita/abandona, `work_orders.release` libera, `work_orders.reconcile` associa/resoluciona divergências. Uma revisão em elaboração vinculada à divergência conserva seu impedimento. As diferenças não relacionadas, sem autorização aplicável ou com mudança insuficiente permanecem no histórico pendente. Certificados publicados, anexos e custódia são preservados.
- O detalhe da OS apresenta revisão vigente, rascunho quando existente, Criar revisão, Continuar revisão, Comparar revisões e histórico. A página dedicada reaproveita o formulário e validações de planejamento. A comparação usa snapshots e UUIDs de linhagem, identifica alterações com rótulos e cores. Revisões encerradas são somente leitura.

## Evidências visuais

Chrome desktop (1440 × 1000) e celular (390 × 844). Capturas da jornada preliminar de criação/edição e da jornada específica CT-10 (00312).

| Etapa | Evidência |
|---|---|
| Criação contextual, justificativa e cópia do planejamento | [Criar revisão](desktop-criar-revisao.png), [rascunho copiado](desktop-rascunho-copiado.png) |
| Revisão 00 ainda vigente no cenário específico | [Vigente 00](final-desktop-vigente-00.png) |
| Conferência 00 × 01 com substituição e D individualizado | [Comparação](final-desktop-comparacao-antes-liberacao.png) |
| Confirmação e nova vigência | [Confirmar liberação](final-desktop-confirmar-liberacao.png), [liberada](final-desktop-revisao-liberada.png) |
| 3 atendidos, saldo zero, divergências resolvidas | [Desktop](final-desktop-ct10-comparativo.png), [celular](final-mobile-ct10-comparativo.png) |
| Histórico, autoria e revisões anteriores | [Desktop](final-desktop-historico-revisoes.png), [celular](final-mobile-historico-revisoes.png), [comparação em celular](final-mobile-comparacao-revisao.png) |
| Cenário manual com pendências | [Celular](final-mobile-manual-pendencias.png) |

## Testes e validação

- PHP 8.5.1, extensões, Composer e requisitos de plataforma conferidos. MySQL 8.4 e Redis dedicados; migration incremental aplicada com contexto local validado. Nenhuma operação destrutiva no desenvolvimento.
- Testes direcionados verificaram CT-10, autorização insuficiente, autorização posterior à liberação da revisão, divergência não relacionada, edição e remoção, comparação de quantidades, linhagem, múltiplas revisões, abandono, permissão, manipulação de IDs, rollback por falha após mudança de estado, publicação independente e imutabilidade dos bytes do certificado. Concorrência em processos separados com conexões MySQL distintas confirmou uma criação entre requisições concorrentes, proteção contra sobrescrita de rascunho e liberação idempotente concorrente. O fluxo de UI também foi verificado em teste Livewire.
- Primeira regressão completa DEV-027: 227 testes e 2.729 asserções aprovadas (2 min 30 s), incluindo Chrome, MySQL e Redis. Após o ajuste final para preservar impedimento durante vínculo à revisão em elaboração, validação direcionada: 8 testes e 200 asserções aprovadas.
- Regressão final após todos os ajustes: **227 testes e 2.730 asserções aprovadas** (2 min 34 s). Comando `PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" PDF_TEST_REDIS=true php -d memory_limit=512M vendor/bin/phpunit`.
- Chrome: criação e edição da composição de demonstração, confirmação de liberação, comparação da revisão vigente, histórico e CT-10 específico; verificação de rolagem horizontal e ausência de erros JavaScript e diálogos nativos nos fluxos concluídos. Login da conta de homologação validado.
- Pint, build Vite e verificação de whitespace aprovados.

## Limites e pendências

O módulo comercial e seus valores não foram implementados. A DEV-028 tratará encerramento/destinação final dos saldos; correspondências ambíguas ou impactos globais que a revisão não consiga comprovar permanecem em avaliação, com decisão autorizada necessária. A autorização prévia de adicional realizado usa critérios conservadores de demonstração enquanto PV-01/G03 permanecem pendentes. O rollback automático da migration foi explicitamente protegido para preservar revisões e vínculos históricos; o rollback das transações de liberação foi exercitado em teste. Nenhum commit, push, merge ou deploy realizado.

Arquivos principais: Actions `ManageWorkOrderRevisions`, `SavePlanningItems`, `ReleaseWorkOrderRevision`, `ResolveRevisionDiscrepancies`; serviço `RevisionCoverage` e comparador `WorkOrderRevisionDiff`; modelos, builder e migration de revisões; `WorkOrderRevisionPage`, formulário e central da OS; integração com `RecordExecutionItem` e `ReconcileDiscrepancy`; testes de execução, concorrência, certificados e OS.

A DEV-028 aguarda homologação e autorização específica.
