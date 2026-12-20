# DEV-039.1 — Visão geral e filas de trabalho

Implementação local de 19/12/2026, incluindo a devolução para correção. Referências APP-01, CER-01/02, RF-05/09/16, RN-TEN-002/003, RN-ACL-001/003/006, RN-PRO-005, RN-OS-013, RN-DIV-003, RN-EXE-002, RN-CER-001/003/007/008/015, RN-REV-001/002/004 e CA-01/03/06/07/10.

## Homologação local

Os links usam a empresa de demonstração Atlas. Os totais dependem do perfil e dos dados atuais. As capturas mostram um cenário separado e fictício na base de testes.

| Acesso | O que conferir |
|---|---|
| [Visão geral](http://send.test/app/ui-preview-atlas) | Ordem dos cartões, totais, subdivisões e acesso por perfil. [Desktop](26-cinco-cartoes.png) e [celular](27-cinco-cartoes-mobile.png). |
| [Solicitações](http://send.test/app/ui-preview-atlas/customer-requests?tab=pending) | Conferir as duas situações na mesma lista e nas abas específicas. O menu da linha oferece edição ou geração de proposta conforme a etapa e a permissão. [Desktop](03-solicitacoes.png) e [celular](04-solicitacoes-mobile.png). |
| [Propostas](http://send.test/app/ui-preview-atlas/proposals?filters%5Bstatus%5D%5Bvalue%5D=pending) | O total reúne os dois segmentos quando o perfil pode elaborar e registrar decisões. [Desktop](19-propostas-agrupadas.png) e [celular](20-propostas-agrupadas-mobile.png). |
| [Propostas em elaboração](http://send.test/app/ui-preview-atlas/proposals?filters%5Bstatus%5D%5Bvalue%5D=draft) | Somente a última revisão em rascunho. Abrir o menu da linha para editar. [Desktop](05-propostas.png) e [celular](06-propostas-mobile.png). |
| [Propostas aguardando aceite](http://send.test/app/ui-preview-atlas/proposals?filters%5Bstatus%5D%5Bvalue%5D=awaiting_approval) | A revisão mais recente precisa estar aguardando decisão, com validade até hoje ou data posterior no fuso da empresa. [Filtro aplicado](07-aceite.png). |
| [Ordens de serviço](http://send.test/app/ui-preview-atlas/work-orders?filters%5Bactive_orders%5D%5BisActive%5D=1) | O total e a primeira linha abrem as OS liberadas ou em execução. O atalho [Com divergências pendentes](http://send.test/app/ui-preview-atlas/work-orders?filters%5Bactive_orders%5D%5BisActive%5D=1&filters%5Bpending_discrepancies%5D%5BisActive%5D=1) restringe o resultado às ordens que precisam de conciliação. [Desktop](21-os-divergencias.png) e [celular](22-os-divergencias-mobile.png). |
| [Certificados não publicados](http://send.test/app/ui-preview-atlas/certificates/unpublished) | O total abre a fila paginada. Cada situação abre o filtro correspondente. [Desktop](28-nao-publicados.png) e [celular](29-nao-publicados-mobile.png). |
| [Certificados publicados](http://send.test/app/ui-preview-atlas/certificates/published) | Abrir a revisão vigente ou restringir aos [últimos 30 dias](http://send.test/app/ui-preview-atlas/certificates/published?filters%5Brecent_publications%5D%5BisActive%5D=1). [Desktop](30-publicados.png) e [celular](31-publicados-mobile.png). |
| [Certificados a elaborar](http://send.test/app/ui-preview-atlas/certificates/queue) | Conferir os devolvidos primeiro, o motivo e o bloqueio por classificação ausente. [Desktop](08-fila.png) e [celular](09-fila-mobile.png). A [consulta geral](http://send.test/app/ui-preview-atlas/certificates) conserva os documentos e o histórico. |
| [Devolvidos para correção](http://send.test/app/ui-preview-atlas/certificates/queue?filters%5Bstate%5D%5Bvalue%5D=returned) | [Filtro por situação](10-devolvidos.png). Abrir **Iniciar correções**, ler o motivo completo e pressionar Escape para sair sem reabrir. [Desktop](11-motivo.png) e [celular](12-motivo-mobile.png). |

## Resultados funcionais

Na validação dos cinco cartões, o perfil com todas as permissões viu 12 solicitações, 2 propostas, 2 ordens de serviço, 15 certificados não publicados e 1 publicado. O Chrome exibiu os cinco na mesma linha em 1280, 1366, 1440 e 1536 px, dois por linha em 768 e 1024 px e um por linha em 390 px. A página permaneceu sem a seção Atalhos e sem rolagem horizontal.

| Situação | Quantidade | Critério |
|---|---:|---|
| Não iniciados | 7 | Obrigação documental sem certificado vinculado |
| Em elaboração | 3 | Revisão de trabalho em rascunho |
| Devolvidos para correção | 2 | Revisão devolvida, destacada em vermelho no início da fila |
| Para conferir | 1 | Enviada, sem conferência registrada |
| Para aprovar | 1 | Conferida, dentro da autorização técnica vigente do usuário |
| Para publicar | 1 | Aprovada e ainda não publicada |

Os testes acompanharam a execução até a publicação. Ao avançar o relógio em 31 dias, o documento continuou no total vigente e saiu do filtro de 30 dias. A abertura de uma revisão criou uma pendência de elaboração e preservou o acesso à revisão publicada anterior. São revisões distintas do mesmo número. Após o cancelamento da anterior, a sucessora continuou em elaboração. As consultas de outra empresa retornaram zero registros.

As capturas usam páginas renderizadas pelo Laravel com dados fictícios em uma transação revertida em `send_test`. O Chrome carregou os recursos compilados localmente, com resposta vazia simulada para a consulta de notificações. O navegador abriu os cinco totais e os treze segmentos em 1440 e 390 px. As 36 navegações conferiram o destino e as linhas visíveis na primeira página, respeitando o limite de dez. No desktop, as ativações alternaram entre Enter e clique. Os testes Livewire exercitaram as ações e os filtros com MySQL.

### Validações anteriores

O histórico da grade inclui a [disposição em três colunas](17-visao-agrupada.png), a [versão em quatro](23-visao-quatro-colunas.png) e a remoção de Atalhos no [desktop](24-visao-sem-atalhos.png) e no [celular](25-visao-sem-atalhos-mobile.png), comparável à [versão anterior no celular](18-visao-agrupada-mobile.png). Na etapa de quatro cartões segmentados, o Chrome abriu os quatro totais e nove segmentos em 1440 e 390 px.

Nove solicitações aguardando proposta e três em rascunho deram 12 pendentes, mesmo com vários itens. Abrir e abandonar o formulário ou falhar na gravação manteve a contagem. A conversão concluída deixou 11 solicitações e acrescentou uma proposta em elaboração. O cancelamento, a conversão duplicada, a emissão, a validade, a criação direta e a nova revisão foram exercitados nos testes comerciais. Gestão e decisão comercial mantêm permissões distintas.

O teste de propostas combinou um rascunho com uma proposta aguardando aceite. A expiração retirou apenas a proposta vencida. A nova revisão em rascunho passou a contar uma vez, mesmo com a revisão emitida no histórico. O filtro combinado respeitou o perfil de decisão quando solicitado pela URL.

No teste de OS, duas ordens estavam ativas. Uma delas tinha várias divergências pendentes. O total e o primeiro link retornaram duas ordens. O segundo link retornou apenas a ordem com divergências. O recuo e a seta indicam que essa OS já faz parte do total. O perfil sem conciliação viu apenas a linha de ordens ativas.

A fila documental usa o serviço efetivamente executado como unidade. A obrigação registrada na execução independe da configuração atual do catálogo. Uma destinação final ativa retira o item da fila. A reversão restaura a obrigação aplicável. Uma sucessora em rascunho conta uma vez na elaboração. Um cancelamento sem nova revisão de trabalho não volta para **Não iniciados**.

A tabela acompanha apenas a fila de elaboração de um perfil elaborador. Para um perfil que também confere, o reenvio transfere o item para **Para conferir** e mantém o total de não publicados até a publicação.

| Momento | Não iniciados | Em elaboração | Devolvidos para correção | Total |
|---|---:|---:|---:|---:|
| [Abertura da fila](08-fila.png) | 7 | 3 | 2 | 12 |
| [Confirmação da reabertura](13-correcao-iniciada.png) | 7 | 4 | 1 | 12 |
| [Reenvio para conferência](14-reenviado.png) | 7 | 3 | 1 | 11 |
| [Pesquisa por TAG](15-pesquisa.png) e [criação pela linha](16-elaborar.png) | 6 | 4 | 1 | 11 |

Na primeira validação, o Chrome abriu os cartões antes do agrupamento em [1440 px](01-visao-geral.png) e [390 px](02-visao-geral-mobile.png). A confirmação de correção foi aberta pelo teclado e fechada com Escape nas duas larguras. **Continuar** abriu o rascunho existente. A confirmação na fila filtrada reabriu o documento e levou ao editor. O reenvio foi executado por `ReviewCertificate::submit` no cenário de testes, com conferência do resultado no navegador. A busca por MAN-107 permitiu criar o rascunho diretamente da linha. No cenário automatizado sem devolvidos, 7/3 passou para 6/4 com o mesmo total de 10 e caiu para 9 no envio.

## Integridade e desempenho

- `CertificateWorkQueue` faz a contagem e a paginação no MySQL por item, usando `workingRevision`. Os filtros são aplicados à consulta já restrita à empresa. A página reautoriza montagem e atualizações Livewire. O motivo vem da última devolução da revisão em trabalho.
- `CertificateDraftEligibility` explica os impedimentos e `SaveCertificateDraft` valida novamente sob bloqueio. O banco já exige data em um item realizado. A mensagem de data ausente foi testada em memória, preservando a constraint. Os testes cobrem modelos nativos, importação, sigilo comercial, perfis e acesso cruzado.
- Dois usuários em processos PHP distintos aguardaram a mesma transação MySQL. Ao iniciar a mesma execução, obtiveram um certificado, uma revisão e um único evento de criação. A reabertura usa a permissão e a impressão digital do estado da revisão verificadas por `ReviewCertificate::reopen`. O motivo, os arquivos e a auditoria ficam preservados.
- Antes da ampliação para seis situações, em medição local das atualizações Livewire com opções de 10, 25 e 50 por página, a fila de certificados manteve 24 consultas para 10 e 12 linhas. Solicitações manteve 14 consultas para 10 e 14 linhas. Os registros relacionados são carregados em lote. A busca do seletor da consulta geral limita os candidatos a 50 por pesquisa.
- Sem migrations, alterações de status persistidos, numeração, conferência, aprovação, publicação, encerramento de OS ou infraestrutura. Sem push ou deploy. A homologação funcional pelo usuário permanece pendente.

## Verificações

**Regressão final dos cinco cartões aprovada em 19/12/2026.** O PHPUnit concluiu 280 testes e 4.216 asserções em 3 min 7,260 s com pico de 165 MB, sem falhas, erros ou testes ignorados. Execução local com PHP 8.5.1, MySQL, Redis e Chrome. Pint, build e `git diff --check` passaram.

Na regressão dos cinco cartões, o gerador de testes sorteou um e-mail já presente na base isolada. A restrição de unicidade do banco interrompeu a criação dos dados fictícios. A fábrica de usuários passou a gerar endereços com UUID no domínio reservado `example.test`. Não houve alteração de contas existentes nem das regras de cadastro.

Após o ajuste da grade, o build e os sete testes direcionados passaram com 334 asserções. A preparação dos dados de navegador em paralelo com o PHPUnit provocou um bloqueio mútuo na base de teste na primeira tentativa. As execuções separadas passaram.

**Regressão do agrupamento aprovada em 19/12/2026, antes do ajuste para quatro colunas.** A suíte executou 279 testes e 4.032 asserções em 2 min 56,190 s, com pico de 165 MB, sem falhas, erros ou testes ignorados. A execução usou MySQL 8.4, Redis e Chrome locais.

PHP 8.5.1 do Herd em CLI e FPM, extensões verificadas com `-m`. `composer validate`, `composer check-platform-reqs --lock`, Pint nos arquivos PHP alterados e novos, `npm run build` e `git diff --check` aprovados. O Chrome instalado foi indicado explicitamente após o Puppeteer não localizar o navegador em cache.

Cada rodada no navegador usou servidor local temporário, empresa fictícia exclusiva em `send_test` e arquivos privados de teste. As duas empresas e os respectivos usuários foram desativados. A regressão revelou oito falhas de asserções que pressupunham tabelas de locais e arquivos vazias. Os testes passaram a verificar a variação sobre o saldo inicial, incluindo gravações indevidas em outras empresas. A verificação dirigida passou com 16 testes e 133 asserções. Nenhum registro foi apagado.

```sh
export PDF_CHROME_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
PDF_TEST_REDIS=true php -d memory_limit=512M vendor/bin/phpunit --log-junit /tmp/send039-1-final.xml
git ls-files --modified --others --exclude-standard | grep '\.php$' | grep -v 'blade.php' | xargs vendor/bin/pint --test
npm run build
git diff --check
```
