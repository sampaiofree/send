# Sete perguntas para a SEND

[Índice](../README.md) · [Pendências do projeto](pendencias.md) · [Regras de negócio](../produto/BRD_2.md) · [Roteiro de homologação](homologacao.md)

**Pauta de 27/12/2026.** As sete perguntas aguardam resposta do cliente. O comportamento atual serve de referência para a reunião. Registrar a decisão, a data e o responsável na regra correspondente antes de mudar o fluxo.

## Comercial e planejamento

### 1. Quando é obrigatório concluir a revisão da proposta?

Antes do primeiro aceite, uma proposta emitida com novo rascunho ou alteração comercial pendente fica bloqueada para aprovação. É preciso emitir a revisão e obter o aceite sobre ela para gerar a OS. Depois do aceite, abrir um rascunho preserva a versão aceita e o trabalho liberado. A mudança isolada de preço preserva o plano operacional. Uma mudança de escopo pode exigir nova revisão da OS.

**Decisão solicitada.** Confirmar a regra antes do primeiro aceite e definir, após ele, em quais casos uma nova revisão comercial exige novo aceite. Diferenciar a OS aguardando abertura, em planejamento, liberada e em execução. Confirmar como proceder se o comercial desistir da alteração.

[Trava de aprovação](../../app/Models/Proposal.php) · [Resposta do cliente](../../app/Actions/Proposals/RecordProposalDecision.php) · [Aplicação na OS](../../app/Actions/Proposals/CreateWorkOrderFromProposal.php) · [RN-PRO e PV-10](../produto/BRD_2.md#5-propostas-comerciais-e-técnicas-rf-05)

### 2. Como frete, juros e descontos devem afetar o preço?

O desconto em reais por item já reduz o total. Para um serviço de R$ 500 com R$ 20 de desconto, o total é R$ 480. Escrever “Frete de R$ 30” nas condições comerciais mantém esse total. O cálculo atual também não soma juros.

**Decisão solicitada.** O frete de R$ 30 deve elevar o total para R$ 510? A empresa quer aplicar juros ou desconto sobre toda a proposta? Se quiser, definir valor fixo ou percentual, base de cálculo e ordem de aplicação.

[Condições comerciais](../../app/Filament/Support/ProposalCondition.php) · [Cálculo dos totais](../../app/Services/Proposals/ProposalTotals.php)

## Laboratório e atendimento

### 3. Quais serviços geram certificado, laudo ou nenhum documento?

O sistema admite serviços com e sem obrigação documental. Quando o serviço exige documento, a conclusão técnica alimenta a fila de elaboração.

**Decisão solicitada.** Conferir a lista de serviços da SEND e indicar o documento de cada um. Separar a escolha do documento da classificação acreditada ou não acreditada. Para laudos, confirmar quando cabe **Não aplicável**.

[Catálogo de serviços](../produto/BRD_2.md#4-catálogo-de-serviços-rf-04) · [Classificações e preços](pendencias.md#preços-por-classificação-do-serviço--23122026)

### 4. Qual protocolo seguir no recebimento de equipamentos?

A equipe pode identificar o equipamento antes de recebê-lo. A entrada física registra a custódia e permite emitir recibo, inclusive parcial. O histórico acompanha a OS após o aceite. O recebimento por si só não autoriza a execução.

**Decisão solicitada.** Quais conferências e evidências são obrigatórias na entrada? Quem confere, quem recebe o comprovante e quando há assinatura? Como corrigir um recibo já emitido preservando o original?

[Identificação e recebimento](../modulos/atendimento/SEND-PRD-Servicos-e-Equipamentos-v1.0.md) · [Recibos de entrega](../evidencias/DEV-ATD/recibos-de-entrega.md)

## Certificados e etiquetas

### 5. Como apresentar o número e a revisão do certificado?

O modelo de manômetro apresenta o número e a revisão em campos distintos, com dois dígitos para a revisão. A revisão preserva a identificação principal do certificado.

**Decisão solicitada.** Para o exemplo da SEND, usar **Nº SME 4890/26 · Revisão 01** ou **Nº SME 4890/26 01**? Confirmar também como exibir a primeira emissão, revisão 00.

[Modelo v4](../../resources/views/pdf/pressure-gauge-reference-v4.blade.php) · [Numeração documental](../produto/BRD_2.md#13-numeração-documental-rf-14)

### 6. O que significa “Próxima calibração” para a SEND?

A data indica a próxima intervenção prevista para o equipamento e o serviço. O técnico pode ajustar a sugestão da periodicidade. A chegada dessa data não cancela o certificado nem muda sua autenticidade.

**Decisão solicitada.** Confirmar se a SEND usa “vencimento” para essa programação, qual texto imprimir quando faltar data e como tratar cancelamentos ou ocorrências empatadas.

[RN-VEN e PV-08](../produto/BRD_2.md#11-próximas-intervenções-rf-12) · [Prazos na execução](../evidencias/DEV-018/README.md#periodicidade-do-serviço-e-confirmação-na-execução)

### 7. Qual identificação do equipamento vai na etiqueta?

A prova atual mede 55 × 30 mm e deixa **Nº do Instrumento** em branco mesmo quando existe TAG. O QR identifica a revisão publicada.

**Decisão solicitada.** Obter o modelo da SEND e confirmar se o campo deve trazer a TAG, o número de série, um código interno ou espaço para preenchimento manual. Confirmar as dimensões e a arte autorizada antes da impressão oficial.

[Especificação da etiqueta](../modulos/certificados/etiqueta-de-calibracao.md) · [Prova local](../evidencias/Etiqueta-de-calibracao/2026-12-27/README.md)
