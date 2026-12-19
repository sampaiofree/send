# DEV-026 — Conciliação e evidências

Implementada em 19/12/2026, para homologação local. RF-08, RN-DIV-003–010, RN-EXE-008, RN-CER-011, CA-06 e CT-11. O complemento aprovado no GitHub ([commit 8c9c848](https://github.com/sampaiofree/send/commit/8c9c8483d70091af1e6d57ab397b80b205be8801)) foi incorporado ao planejamento local. A conciliação acontece na aba **Comparativo** da OS liberada.

## Homologação

[DEMO-OS-00308 — Comparativo](http://send.test/app/ui-preview-atlas/work-orders/20?tab=comparison)

| Divergência fictícia | Impacto | Novo aceite comercial | Revisão da OS | Situação |
|---|---|---|---|---|
| COMP-E — Serviço alterado | Técnico | Não | Sim | Em avaliação, publicação impedida |
| COMP-D — Adicional | Comercial e técnico | Sim | Sim | Em avaliação, publicação impedida |
| COMP-C — Substituição | Comercial | Não | Não | Resolução autorizada, sem impedimento por esta divergência |
| COMP-B — Não localizado | Técnico | Não | Não | Resolvida com disposição Não publicar |

As decisões foram registradas na interface, inclusive autorização externa fictícia com PDF privado, reabertura de COMP-C e nova resolução usando a mesma autorização registrada. O contexto de homologação conservou a revisão 00, cinco ocorrências e quatro divergências. A ocorrência regular COMP-A permaneceu independente das pendências. A prova automatizada com certificados aprovados verificou a publicação individual, o impedimento de B, a abrangência global explícita e a revalidação da fila.

[DEMO-OS-00309 — Excedente ainda disponível para avaliação](http://send.test/app/ui-preview-atlas/work-orders/21?tab=comparison).

## Fluxo e limites

- Avaliação de impacto comercial, técnico ou ambos; decisão independente de novo aceite comercial e revisão de planejamento. A revisão necessária mantém a pendência em avaliação até sua liberação na DEV-027. O novo aceite e a autorização de escopo são documentados externamente por enquanto.
- O reconciliador pode manter em avaliação, aceitar com autorização afirmativa válida ou determinar não publicação. Recusa e ciência não autorizam aceitação. A disposição de não publicar permanece impeditiva mesmo resolvida. Para adicional realizado, o fluxo de demonstração exige anterioridade demonstrável da autorização; se a data é posterior ou a sequência não é demonstrável, registrar o fato em avaliação, sem retrodatação. PV-01/G03 permanece pendente para o procedimento real.
- O alcance padrão contempla a ocorrência de origem; outras ocorrências da mesma OS podem ser selecionadas. O alcance global é explícito e justificado. O evento conserva a lista de ocorrências afetadas, vínculo histórico opcional ao item planejado, requisitos comerciais/operacionais, motivo, data, autor, autorização e evidência.
- Permissão `work_orders.reconcile` verificada no servidor sob lock transacional. A versão do último evento evita decisões concorrentes sobre avaliação desatualizada. Reabertura exige justificativa e volta a impedir a publicação afetada. A autorização prévia registrada pode ser reaproveitada se o último registro afirmativo cobrir o mesmo alcance e requisito comercial. Os arquivos privados são acessíveis somente a usuários autorizados a consultar a OS correspondente.
- A solicitação e a efetivação da publicação verificam o bloqueio direto, por outras ocorrências afetadas ou global. As revisões liberadas, registros de execução e documentos já publicados permanecem históricos. A revisão efetiva, saldos e encerramento seguem DEV-027/028. Propostas, preços, política configurável de proposta obrigatória e integração comercial seguem DEV-029–031, conforme a atualização da especificação.

## Evidências visuais

Chrome em desktop (1440 × 1000) e celular (390 × 844). Formulários contextuais em painéis laterais, validação junto ao campo, histórico e situação disponíveis na própria OS.

| Etapa | Evidência |
|---|---|
| Avaliação técnica, revisão da OS independente do aceite | [Desktop](desktop-avaliacao-tecnica.png) |
| Tentativa de aceitar adicional sem autorização | [Validação ao lado do campo](desktop-aceite-validacao.png) |
| Autorização externa e evidência | [Formulário](desktop-autorizacao.png), [histórico](desktop-historico.png) |
| Disposição Não publicar | [Celular](mobile-nao-publicar.png) |
| Reabertura | [Celular](mobile-reabertura.png) |
| Histórico da conciliação | [Celular](mobile-historico.png) |
| Comparativo com decisões | [Desktop](desktop-comparativo.png), [celular](mobile-comparativo.png) |

A conta temporária de homologação foi desativada após os testes. O papel exclusivo de homologação visual do Atlas recebeu a permissão de conciliação via `send:preview --work-orders`. Evidências e decisões fictícias permanecem registradas para consulta. Sem erros JavaScript, diálogos nativos ou excesso de largura nos cenários concluídos.

## Validações técnicas

- PHP 8.5.1, extensões, `composer validate` e `composer check-platform-reqs --lock` verificados. Migrations incrementais 000032 e 000033 aplicadas em `send_test` e `send_dev`, preservando as divergências anteriores. MySQL 8.4 e Redis dedicados.
- Testes direcionados da conciliação, histórico, permissão, acesso cruzado, prévia autorização, independência das revisões, evidências, bloqueio individual/global e revalidação da publicação: 3 testes, 61 asserções aprovadas.
- Regressão completa: **223 testes, 2.626 asserções aprovadas** (2 min 21 s), incluindo Chrome, MySQL e Redis. Comando `PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" PDF_TEST_REDIS=true php -d memory_limit=512M vendor/bin/phpunit`.
- Após compactar o formulário em grade responsiva, teste de interface direcionado: 1 teste e 14 asserções aprovadas. A jornada visual de desktop e celular foi concluída nessa composição final; uma reinicialização do navegador permitiu retomar a etapa móvel sem repetir decisões previamente salvas.
- Pint, build Vite e verificação de whitespace aprovados.

Arquivos principais: `ReconcileDiscrepancy`, `DiscrepancyEvent`, `DiscrepancyAffectedItem`, `ExecutionDiscrepancy`, `OperationalAuthorization`, `PrivateFiles`, `StoredFilePolicy`, `WorkOrderPolicy`, `PublishCertificateRevision`, `ViewWorkOrder`, views de comparação e histórico, migrations 000032/000033 e testes de execução/certificados.

Evolução para DEV-027 autorizada em 19/12/2026.
