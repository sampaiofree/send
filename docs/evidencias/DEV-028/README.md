# DEV-028 — Liberação parcial e encerramento da OS

Implementação local em demonstração, autorizada após homologação da DEV-027 em 19/12/2026. Critérios RN-OS-011–013, RN-DIV-006–010, RN-CER-011, CT-11 e CT-25.

## Cenários de homologação

Empresa fictícia Atlas Metrologia (Demo). Conta de homologação anteriormente utilizada na DEV-027, com a permissão específica `work_orders.close` concedida no contexto de demonstração.

| Cenário | OS | Resultado |
| --- | --- | --- |
| CT-11 | [DEMO-OS-00313](http://send.test/app/ui-preview-atlas/work-orders/25?tab=closure) | Em execução. Certificado DEMO-CN-00048/2026 publicado; adicional com divergência pendente e documento obrigatório impedido. |
| CT-25 | [DEMO-OS-00314](http://send.test/app/ui-preview-atlas/work-orders/26?tab=closure) | Pronta para conclusão após destinação formal do saldo. Reversão e nova destinação registradas pela interface. |
| Conclusão | [DEMO-OS-00315](http://send.test/app/ui-preview-atlas/work-orders/27?tab=closure) | Concluída na confirmação da interface, com data, autor e motivo. |

O certificado de demonstração publicado foi gerado, conferido e aprovado pelo fluxo existente. SHA-256 do candidato e do PDF final conferido.

## Evidências de interface

- [Publicação parcial e impedimentos](01-publicacao-parcial.png)
- [Tela móvel](02-mobile.png)
- [Pronta para conclusão](03-pronta.png)
- [Confirmação de conclusão](04-confirmacao.png)
- [OS concluída](05-concluida.png)
- [Destinação do documento](06-destinacao-documento.png)
- [Destinação do saldo e reversão registrada](07-destinacao-saldo.png)

## Implementação

- Migration incremental `2026_12_19_000035_enable_work_order_closure.php` aplicada no MySQL de desenvolvimento e testes. Adiciona as disposições append-only, a autoria de conclusão e as constraints de contexto.
- `WorkOrderClosureReadiness`, `CompleteWorkOrder` e `RecordFinalDisposition` centralizam as verificações operacionais. Usam cobertura realizada de `PlannedItemProgress`, saldo decimal, linhagem contínua de escopo compatível e autorização final registrada.
- `PublishCertificateRevision` mantém a abrangência por documento ou impedimento global e considera a destinação formal ativa no pedido e na efetivação.
- `work_orders.reconcile` controla as destinações e reversões; `work_orders.close` controla a conclusão. Histórico e consulta permanecem disponíveis. A conclusão revalida as pendências em transação e impede novas operações da OS.

## Validação

- PHP 8.5.1, MySQL 8.4, Composer validate e check-platform-reqs --lock aprovados.
- Testes direcionados de conclusão, cobertura de substituição, custódia, linhagem, autorização e publicação parcial, **3 testes e 48 asserções**.
- Suíte com Redis e renderização de PDF, **229 testes e 2771 asserções**, aprovada em segunda execução. A primeira coincidiu com mudanças paralelas no catálogo de instalações e apresentou falhas nessas fixtures e uma colisão de e-mail fictício.
- Pint nos arquivos da DEV-028, build Vite e `git diff --check` executados sem erros.
- Navegador Herd, desktop 1440×1000 e mobile 390×844, sem rolagem horizontal. Validados impedimento, estado pronto, confirmação e conclusão, painel lateral, Escape sem alteração, reversão e nova destinação.

## Critérios ainda sujeitos à homologação real

G03/PV-01/PV-02. As autorizações utilizadas são fictícias. A regra demonstrativa considera a devolução para custódia efetivamente registrada e não exige recebimento/devolução artificial para trabalho em campo. A retomada de OS concluída depende de procedimento aprovado. A política comercial e os módulos seguintes permanecem no planejamento.
