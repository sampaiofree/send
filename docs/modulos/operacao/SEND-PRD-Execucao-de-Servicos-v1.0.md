# SEND | Execução de serviços

[Módulos](../README.md) · [Estado atual](../../planejamento/estado-atual.md) · [Evidências locais](../../evidencias/Execucao-de-servicos/README.md) · [Pendências](../../planejamento/pendencias.md)

**PRD funcional e técnico · v1.0 · 24/12/2026**  
**Situação** — Disponível às empresas ativas conforme permissões e liberação da OS. O roteiro de homologação preserva os critérios ainda sem aceite.

**Base inspecionada** — [sampaiofree/send · main · ed2bfbd](https://github.com/sampaiofree/send/tree/ed2bfbdc2b493e59a7e2086c922f76835e073495)  
**Escopo** — Atendimento → Execução → ficha individual → conclusão. A elaboração segue [Execução e Certificados e laudos no Atendimento](../atendimento/SEND-PRD-Atendimento-Execucao-Certificados-v1.0.md).

> **Resultado esperado.** Com a OS liberada, o técnico identifica o serviço e o equipamento, assume o trabalho e preenche uma única ficha. Pode alternar entre Informações e Visualizar e encaminhar o resultado sem redigitar dados. Outros técnicos trabalham na mesma OS com responsabilidade exclusiva sobre suas próprias execuções.

## 1. Instrução de implementação

Implementar o fluxo no aplicativo existente. Antes de editar, conferir a revisão local, `AGENTS.md`, `docs/README.md`, o estado atual, as pendências e as especificações dos módulos envolvidos. Verificar o que já foi entregue desde a referência acima. Manter alterações locais do projeto e reutilizar os componentes existentes.

Este PRD complementa [Serviços e equipamentos](../atendimento/SEND-PRD-Servicos-e-Equipamentos-v1.0.md), especialmente as seções 4 a 7. Se os vínculos múltiplos ainda não existirem, implementar primeiro as dependências de identificação, origem da linha, saldo e vínculo descritas aqui, ou integrar a entrega correspondente. Evitar duas estruturas de vínculo e duas contagens concorrentes. A execução deve funcionar com registros antigos e novos.

| Área | Limite da entrega |
|---|---|
| Atendimento e OS | Evoluir a aba Execução e seus acessos. Preservar abertura, liberação, numeração, proposta, preços, documentos comerciais e custódia. |
| Ficha técnica | Integrar registro técnico, rascunho, prévia, transferência, repetição e conclusão por ocorrência. |
| Documentos | Reutilizar modelos, importação, conferência, aprovação, publicação, revisão, QR e portal atuais. Adaptar a entrada no fluxo e o tratamento de excedentes. |
| Pendente com o cliente | Quais modelos são oficiais, se a diferença entre acreditado e não acreditado se resume ao selo, se há laudos e se todo serviço exige documento. Manter as configurações vigentes até validação. |
| Fora da entrega | Novos modelos, aplicação de selos, redesenho dos PDFs da proposta e da OS, motor de cálculo metrológico, controle de ponto, novas regras de cobrança e canais externos de notificação. |

Considerar as regras de negócio RN-EXE, RN-DIV, RN-CER, RN-REV e RN-OS-013. Aplicar as decisões abaixo aos pontos de mudança explícitos, em especial a exclusividade, o preenchimento antecipado e o adicional comercial. Atualizar a documentação afetada. Preservar as demais regras existentes.

## 2. Decisões consolidadas

| ID | Decisão | Comportamento verificável |
|---|---|---|
| D01 | Autonomia | Qualquer técnico com acesso à OS liberada e permissão para executar pode iniciar sem designação prévia. O usuário logado assume por padrão. |
| D02 | Exclusividade e fila | Um único responsável ativo por ocorrência. O próprio responsável pode devolver à fila. O supervisor autorizado pode recolher. Outro técnico habilitado pode assumir. |
| D03 | Paralelismo | Um técnico pode manter vários serviços ativos, inclusive em OS diferentes. Técnicos diferentes podem atuar simultaneamente na mesma OS. |
| D04 | Mesmo equipamento | Mesmo serviço ativo no mesmo equipamento e OS impede segunda execução. Serviços diferentes nesse equipamento exigem alerta e confirmação para prosseguir. |
| D05 | Erro de seleção | Permitir corrigir o equipamento antes de haver conteúdo técnico. Depois, cancelar com justificativa e iniciar corretamente, mantendo o histórico. |
| D06 | Serviço adicional | Exigir motivo, registrar divergência e notificar o comercial. Permitir execução e publicação sem esperar acerto exclusivamente comercial. |
| D07 | Repetição | Qualquer técnico autorizado pode repetir uma ocorrência encerrada, com motivo, histórico e sem segunda baixa comercial. Impedir repetições paralelas da mesma origem. |
| D08 | Continuidade | Sem pausa. Fechar a tela, sair do sistema ou encerrar o expediente mantém o serviço em execução e com seu responsável. |
| D09 | Ficha | Informações e Visualizar dentro da mesma execução. Permitir preencher e visualizar durante o trabalho. |
| D10 | Correção após publicação | Erro de preenchimento gera revisão do mesmo documento. Novo trabalho físico gera outra ocorrência vinculada. |

**Decisões operacionais adotadas por delegação.** Usar início imediato após confirmação, salvar o rascunho ao trocar de aba, concluir o serviço e aguardar ação explícita para iniciar o documento e notificar o comercial dentro do SEND. A fila conserva a vaga contratada. A seção 10 detalha as exceções.

## 3. Unidade de trabalho e exemplo de homologação

- **Linha contratada** é o item da revisão aceita e liberada, com quantidade, escopo e condições próprias. Manter a relação com sua origem entre revisões. Linhas com o mesmo serviço podem ser distintas.
- **Vínculo** associa um equipamento do cliente a uma vaga dessa linha. Pode existir antes do início. Recebimento, vínculo e execução são fatos independentes.
- **Ocorrência** é a execução individual do serviço, identificada pelo item de execução (`ServiceExecutionItem`). Tem seu próprio responsável, histórico, dados técnicos e resultado documental. Um atendimento técnico ou visita pode reunir itens. A exclusividade pertence ao item.
- **Repetição** é outra ocorrência física com referência à anterior e à origem comum. **Revisão documental** corrige o conteúdo de um documento preservando a execução original e o número.
- **Responsável atual** é quem pode alterar a execução aberta. Preservar separadamente criador, participantes, autor de cada registro e responsável pela conclusão.

**Exemplo.** Uma OS inclui três calibrações de manômetro e duas de termômetro digital. João inicia M01, Pedro inicia M02 e T01. M03 já está vinculado, mas aguarda início. O segundo termômetro ainda precisa ser identificado.

| Serviço | Equipamento | Status | Responsável | Ação para João |
|---|---|---|---|---|
| Calibração de manômetro | M01 | Em execução | João | Continuar |
| Calibração de manômetro | M02 | Em execução | Pedro | Visualizar |
| Calibração de manômetro | M03 | A iniciar | — | Iniciar serviço |
| Calibração de termômetro digital | T01 | Em execução | Pedro | Visualizar |
| Calibração de termômetro digital | Vincular equipamento | A iniciar | — | Iniciar serviço |

M03 usa a vaga já vinculada. T02 pode ser selecionado ou cadastrado na hora. Se Pedro devolver M02 à fila, haverá um manômetro em execução, um na fila e um disponível para iniciar. Um quarto manômetro exige o fluxo de adicional. Se M01 também tiver manutenção contratada, o início dessa manutenção pede confirmação enquanto a calibração estiver ativa.

## 4. Acesso pela aba Execução

Os atalhos **Iniciar execução** e **Continuar execução** abrem a tabela da aba Execução. A escolha do serviço acontece na linha. Links existentes da OS e da fila documental continuam abrindo a ocorrência com seu contexto.

### 4.1 Tabela de serviços

**Ajuste aprovado em 24/12/2026.** Uma tabela com serviço, equipamento, status, responsável e ação substitui o agrupamento e a alternância de visões. [Telas e verificações](../../evidencias/Execucao-tabela/README.md).

- Cada unidade inteira disponível gera uma linha de leitura. Três calibrações ainda sem equipamento aparecem como três linhas **A iniciar**. Vínculos existentes ocupam as vagas primeiro. Um serviço com saldo fracionário mantém o valor decimal em uma linha. A consulta não cria registros de execução nem altera o plano.
- Cada ocorrência real ocupa uma linha. Subtrair as alocações e destinações conforme a revisão efetiva antes de mostrar vagas livres. Preservar o histórico de adicionais, repetições e cancelamentos. O total de linhas visíveis não é a quantidade contratada. Usar a identidade da ocorrência ou do item liberado, nunca a posição visual, para agir.
- No campo de equipamento, **Vincular equipamento** permite reservar um ativo compatível do cliente sem iniciar o trabalho. Em **Iniciar serviço**, selecionar o ativo se necessário. Equipamentos avulsos continuam em Equipamentos. Quem dispensa ativo vê **Sem equipamento**.
- Mostrar **Assumir** para a fila, **Continuar** para o responsável, **Corrigir execução** para a correção aplicável e **Visualizar** para consulta. A ficha mantém as ações secundárias. O menu da tabela reúne serviço adicional, registro posterior e acessos à OS.
- Pesquisar serviço, equipamento, TAG, série, código ou responsável. Filtrar por situação, **Minhas execuções** e responsável, inclusive os sem responsável. Preservar pesquisa, filtros e página na volta. Os contadores refletem a pesquisa e o responsável selecionado. **Minhas execuções** pode coincidir com outros filtros.
- Usar dez linhas por página. No celular, reorganizar as mesmas células para leitura vertical, sem exigir rolagem horizontal. Preservar foco de teclado no painel lateral.
- Exibir mensagens específicas quando a OS ainda não estiver liberada, estiver encerrada ou cancelada, ou quando faltar permissão. Preservar consulta autorizada ao histórico.

### 4.2 Painel lateral “Iniciar serviço”

1. Preencher o serviço da linha e o equipamento já vinculado. Cada linha usa a origem exata na revisão liberada mesmo quando a descrição coincidir com outra. O menu de serviço adicional abre um painel próprio para escolher o serviço e informar o motivo.
2. Para linha ainda sem vínculo, priorizar ativos recebidos e outros compatíveis do mesmo cliente. Excluir equipamentos já vinculados ao mesmo serviço. Permitir pesquisar por nome, TAG, série ou código e **Cadastrar novo equipamento** conforme permissão. Reutilizar o cadastro permanente e selecionar o registro após salvar.
3. Para serviço com equipamento, exigir identificação individual e quantidade 1 no início efetivo. Manter **Não realizado** e **Equipamento não localizado** sem inventar identificação. Para serviço que dispensa equipamento, ocultar a seleção e preservar quantidade, unidade e precisão do item.
4. Exibir o técnico logado, modalidade, local e instruções herdadas. Solicitar somente dados ausentes ou alterados. Usar horário real atual por padrão. Permitir corrigir ou registrar posteriormente com início, fim e data reais coerentes. Distinguir a data do trabalho da data de registro, respeitar o fuso da empresa e impedir horários futuros.
5. Validar alertas, divergências e justificativas antes de confirmar. **Iniciar serviço** cria ou inicia a ocorrência elegível, atribui o responsável, registra o início, marca **Em execução**, atualiza a OS conforme o fluxo vigente e abre **Informações**. Abrir o painel e desistir não consome saldo. Um equipamento já cadastrado permanece no cliente.

Não exigir abertura manual de visita como etapa adicional do caminho comum. Reutilizar o contexto de execução atual quando aplicável. Campo dispensa recebimento físico. No laboratório, respeitar os controles existentes de custódia, sem cadastrar uma entrada ou devolução pelo simples início do trabalho.

## 5. Exclusividade, fila e permissões

### 5.1 Transições

| Origem | Ação | Destino e efeito |
|---|---|---|
| Previsto ou vinculado sem início | Iniciar serviço | Em execução, responsável logado e uma única alocação. Reaproveitar item pendente compatível. |
| Em execução | Salvar ou sair | Mantém estado e responsável. Salvar persiste o rascunho. Avisar ao sair com alterações pendentes. |
| Em execução | Devolver à fila pelo responsável ou recolher pelo supervisor | Aguardando responsável, sem editor ativo. Manter início, dados, anexos, origem e vaga. |
| Aguardando responsável | Assumir | Mesma ocorrência em execução com novo responsável. Registrar a troca sem reiniciar o trabalho. |
| Em execução | Concluir | Executado. Registrar fim real e resultado documental conforme seção 10. |
| Aberta por engano | Cancelar execução | Encerrada por engano, motivo obrigatório, sem cumprimento ou emissão. Aplicar seção 7. |
| Pendente ou em execução | Não realizado ou interrupção definitiva | Preservar as regras atuais de motivo, divergência e destinação. Sem retomada como se fosse pausa. |
| Finalizada e elegível | Registrar repetição | Nova ocorrência vinculada à anterior. Preservar a original e sua documentação. |

A devolução não altera a data real de início nem equivale a entrada ou devolução física do equipamento. Não somar o tempo corrido das fichas simultâneas como horas efetivamente trabalhadas.

**Aguardando responsável** é uma condição de atribuição do trabalho iniciado. Pode ser representada por uma relação de atribuição ativa separada, sem criar status de pausa ou novo estado global da OS. Exibir somente em uma das colunas operacionais. Uma execução na fila impede o encerramento e a abertura de outra execução idêntica. Ao assumir, revalidar conflitos com outros serviços ativos no equipamento e solicitar confirmação quando aplicável.

### 5.2 Quem pode agir

| Ação | Requisito no servidor |
|---|---|
| Consultar | Acesso autorizado à OS, à ocorrência e aos respectivos dados. Consultar a OS não concede direito de executar. |
| Iniciar, assumir e repetir | Vínculo ativo na empresa, OS acessível, liberada e em estado operacional compatível, `executions.record` e habilitações aplicáveis. |
| Editar, anexar, corrigir identificação, devolver, cancelar por engano ou concluir | Permissão de execução e responsabilidade ativa sobre a ocorrência aberta. Verificar também permissões específicas de cadastro e documentos. |
| Recolher | Reutilizar `work_orders.assign` com acesso à OS e ao contexto de supervisão. A ação recolhe para a fila. Para editar depois, o supervisor precisa poder executar e assumir. |
| Cadastrar ou complementar equipamento | Policies vigentes de criação ou atualização. Quem só pode selecionar continua usando registros autorizados existentes. |
| Elaborar após a conclusão | Usar `certificates.draft` e conferir a responsabilidade pela revisão. |
| Conferir, aprovar, publicar, revisar ou cancelar documento | Exigir permissões próprias e o critério da empresa (RN-ACL-002). Preservar o vínculo ao conteúdo exato. |

- Eliminar a exceção que permite editar trabalho alheio apenas por ter `work_orders.assign`. Manter o acesso administrativo do proprietário e a atuação restrita. Mesmo um administrador deve recolher e assumir antes de lançar trabalho técnico em seu nome.
- Na devolução voluntária, salvar primeiro os dados válidos e solicitar confirmação. Em recolhimento, exigir motivo. Manter o último rascunho persistido, informar que alterações locais de outra sessão podem não ter sido salvas e mostrar autor e momento da última gravação.
- Permitir recolher quando o responsável saiu da empresa, perdeu acesso ou ficou indisponível. Não devolver automaticamente por inatividade, encerramento de sessão ou ausência de conexão.
- Invalidar a autorização anterior na própria transação. Revalidar também anexos, salvamento automático, URLs diretas, ações Livewire e editor documental. Uma aba antiga recebe **“O responsável mudou. Atualize a ficha para consultar a versão atual.”** Impedir sobrescrita inclusive se o mesmo técnico reassumir depois.
- Registrar autor da ação, responsável anterior, novo responsável, motivo quando exigido, empresa, OS, ocorrência, data e hora. Preservar a autoria de medições e anexos anteriores.

## 6. Conflitos, quantidades e cobertura da OS

### 6.1 Concorrência operacional

| Situação | Regra |
|---|---|
| Mesma OS, serviço e equipamento com execução ativa ou na fila | Bloquear nova ocorrência, inclusive por outra linha, repetição ou adicional. Indicar o responsável, quando permitido, e oferecer abrir ou assumir a existente. |
| Mesma combinação com ocorrência finalizada | Oferecer o fluxo de repetição quando cabível. Não usar “adicional” para contornar a duplicidade. Desconsiderar cancelamentos por erro ao validar nova tentativa correta. |
| Outro serviço ativo no mesmo equipamento | Exibir o alerta antes de iniciar. Permitir continuar somente após confirmação explícita, inclusive se o outro serviço for do mesmo técnico. Gravar autor, horário e ocorrências consideradas. |
| Serviço de outro tipo sem conflito | Prosseguir diretamente. Não bloquear a OS inteira ou impor limite de serviços por técnico. |
| Mesmo equipamento em outra OS ativa do cliente | Como proteção operacional, avisar sobre a concomitância sem expor informações de OS inacessíveis. Não fundir contratos nem lançar a baixa em outra OS. |
| Serviço sem equipamento | Usar a linha e a unidade ou quantidade reservada como referência. Não colidir todos os registros com equipamento nulo. Repetições usam a identidade da ocorrência de origem. |

**Exemplo de alerta.** “João está realizando manutenção no manômetro M01. Deseja iniciar a calibração neste equipamento?” Ações **Voltar** e **Iniciar mesmo assim**. Se houver vários serviços, listar os conflitos. Revalidar no servidor ao confirmar. Se o conjunto mudar, reapresentar o aviso. Cancelar o alerta não grava execução.

### 6.2 Contadores e invariantes

Calcular por linha e revisão efetiva, usando a origem preservada entre revisões. Contar cada unidade regular uma vez. Não usar o número de fichas, documentos ou movimentos físicos como quantidade executada.

| Indicador | Definição |
|---|---|
| Contratados | Quantidade da linha liberada. |
| Vinculados | Equipamentos distintos vinculados à linha. Inclui os já iniciados. Quando a identificação for opcional e não houver vínculo, exibir “Opcional”. |
| Vagas para novos vínculos | Quantidade física contratada menos vínculos regulares válidos, nunca abaixo de zero. Uma ocorrência regular com equipamento tem vínculo correspondente, inclusive quando criado no início. |
| Em execução e na fila | Unidades regulares ainda não cumpridas, separadas conforme tenham responsável ativo ou aguardem atribuição. |
| Executados | Unidades regulares concluídas com cobertura válida. A repetição de um trabalho já concluído não aumenta nem reduz o cumprimento anterior. |
| Disponíveis para iniciar | Contratados menos unidades distintas já alocadas, cumpridas ou com destinação final que dispense nova execução. Usar a união dessas unidades, sem somar duas vezes. Um vínculo sem início continua disponível para aquele equipamento. |
| Pendentes de cumprimento | Quantidade ainda sem cumprimento ou destinação final, incluindo serviços em andamento e na fila. |
| Adicionais e repetições | Exibir separadamente do saldo regular, inclusive quando em andamento. Não esconder um retrabalho aberto porque o contrato já foi cumprido. |

- Exemplo limite. Com três vagas todas vinculadas e nenhuma iniciada, há zero vagas para novos vínculos e três serviços disponíveis para iniciar com os equipamentos já vinculados.
- Uma linha sem tipo e sem equipamento específico pode cobrir equipamento identificado depois, desde que o serviço o aceite e o escopo seja compatível. Não marcar essa identificação como adicional. Não inferir o tipo de toda a linha a partir do primeiro equipamento.
- Preservar as linhas específicas, classificações, local e modalidade. Substituição de ativo expresso no aceite, mudança de serviço, modalidade ou classificação segue o fluxo de divergências correspondente. Não alterar automaticamente o que foi contratado.
- Manter quantidades decimais para serviços sem equipamento e inteiros positivos para unidades físicas. Não reduzir saldos abaixo de zero nem misturar quantidade comercial com número de equipamentos distintos do atendimento.

## 7. Seleção incorreta, cancelamento e repetição

### 7.1 Equipamento escolhido por engano

**Antes do primeiro conteúdo técnico**, permitir ao responsável trocar o equipamento na mesma ficha. Validar cliente, tipo, escopo, saldo, conflitos e custódia aplicável. Registrar de/para, autor e horário. Recalcular dados herdados, identificação da prévia e próxima intervenção. Se houver falha, preservar integralmente a seleção anterior.

Considerar conteúdo técnico a existência histórica de medições, resultados, procedimento, condições, padrões, observações técnicas, evidências, PDF importado ou dados técnicos preenchidos manualmente no rascunho. Um formulário vazio, o horário automático, dados cadastrais herdados e uma simples visualização não bloqueiam a troca. Apagar o texto de um registro já salvo não libera a troca. Tratar conteúdo local ainda não salvo antes de mudar o equipamento.

**Depois de haver conteúdo técnico**, bloquear a troca direta. Oferecer **Cancelar execução por engano**, com justificativa, confirmação e acesso à abertura de uma nova ficha. Preservar a ocorrência cancelada, seus dados e anexos em leitura. Não copiar resultados ou PDF para outro equipamento. Registrar uma referência entre a correção e a ocorrência cancelada quando iniciadas pelo mesmo fluxo.

- Liberar a alocação regular uma única vez. Remover somente o vínculo operacional criado por engano nessa ação, desde que não tenha outros usos. Conservar vínculos anteriores legítimos, custódia, histórico e escopo aceito. Cancelar uma repetição ou um adicional não gera saldo extra.
- Invalidar o rascunho da ocorrência cancelada para envio, sem excluí-lo. Retirar a ocorrência da fila de tarefas e obrigações ativas. Manter as divergências auditáveis e tratar seu impacto por retificação rastreada.
- Restringir o cancelamento simplificado ao lançamento errado antes da conclusão e do encaminhamento formal. Trabalho realmente realizado, ocorrência enviada, documento aprovado ou publicado exigem tratamento próprio. Impedir cancelamento da OS, exclusão de documento ou troca de cliente por essa ação.

### 7.2 Repetir trabalho físico

Oferecer **Registrar repetição** a qualquer técnico autorizado na OS apta, mesmo que outro tenha feito o trabalho anterior. Exigir motivo e vincular à última ocorrência elegível da cadeia. Manter equipamento, serviço e origem. Carregar somente contexto pertinente, deixando resultados, medições, evidências, datas reais e aprovações para o novo trabalho.

Permitir uma única tentativa ativa por origem e combinação de equipamento e serviço. Se a anterior foi concluída, manter uma única unidade atendida. Se nunca houve cumprimento, usar a vaga original ainda disponível, sem exceder o contrato. Se já tiver sido destinada ou ocupada por outra execução, exigir conciliação da origem antes de contar como regular. Preservar a natureza adicional de um trabalho excedente.

A repetição gera obrigação documental própria quando aplicável. Uma tentativa anterior com documento pendente deve receber encaminhamento ou destinação formal conforme as regras existentes. Não cancelar, substituir ou publicar automaticamente documentos anteriores. A correção puramente documental segue a seção 10.3.

## 8. Adicionais e comunicação com o comercial

Expor **Registrar serviço adicional** quando o trabalho estiver fora da quantidade ou do escopo contratado. Se não houver saldo, explicar o motivo e oferecer a ação. Não converter automaticamente uma disputa pela última vaga em adicional.

1. Mostrar serviço, equipamento quando exigido, linha de referência se houver e quantidade excedente. Solicitar justificativa. Validar empresa, cliente, acesso, condições técnicas e identificação. Preservar exigências de autorização prévia e evidências aplicáveis.
2. Criar a ocorrência e a divergência vinculada na mesma operação. Impedir que o mesmo excedente gere simultaneamente uma pendência por inclusão e outra por quantidade para o mesmo fato. Identificar o excesso de quantidade ou a inclusão de serviço como fato comercial quando o único desvio for comercial. Manter à parte substituições, incompatibilidades, restrições técnicas e autorizações pendentes.
3. **Uma pendência exclusivamente comercial de adicional não impede a emissão ou publicação.** Aplicar essa decisão automaticamente no servidor apenas ao adicional elegível. Registrar a regra aplicada, a origem e o motivo, sem atribuir ao técnico uma autorização comercial. Não permitir ao técnico retirar impedimentos técnicos. Se também houver impedimento técnico, documental, de autorização aplicável ou abrangente da OS, preservar o bloqueio correspondente.
4. Gerar uma pendência persistente para o comercial no atendimento, com aviso interno aos usuários ativos da mesma empresa autorizados a tratar o caso. Incluir referência da OS, serviço, equipamento se houver, quantidade, motivo, técnico, data e link autorizado. Sem preços na visão técnica. Se não houver destinatário ativo, manter a pendência visível à gestão autorizada. Não enviar WhatsApp ou e-mail automaticamente.
5. Registrar após a confirmação da transação, com entrega idempotente por divergência e destinatário. Falha de entrega do aviso admite reprocessamento e não bloqueia o serviço. Distinguir leitura do aviso de resolução da divergência.
6. Proteger o escopo aprovado. Não criar cobrança, mudar valor ou quantidade, revisar proposta, simular aceite ou consumir vaga regular. Em eventual conciliação posterior, vincular a mesma ocorrência à origem autorizada uma vez, sem duplicá-la.

**Publicação e encerramento têm critérios diferentes.** O comercial pode tratar o excedente depois da publicação. Preservar as exigências de conciliação para encerrar a OS. Um adicional publicado continua visível como pendência comercial até resolução autorizada.

## 9. Ficha individual e prévia

Seguir os submenus de proposta e OS com os mesmos rótulos **Informações** e **Visualizar**. Cabeçalho compacto com atendimento/OS, cliente, serviço, equipamento ou identificação alternativa, responsável, estado da execução e eventual pedido de correção técnica. Oferecer voltar à visão anterior. Reaproveitar o padrão visual da aplicação.

### 9.1 Informações

| Bloco | Comportamento |
|---|---|
| Identificação | Herdar empresa, cliente, equipamento, TAG, série, tipo e especificações disponíveis. Oferecer complementação autorizada. Preservar a identificação histórica da execução. |
| Serviço | Exibir instruções, local, modalidade, início, técnico e classificação prevista quando houver. Confirmar a classificação efetiva, local real e datas antes da conclusão. Registrar diferenças conforme aplicável. |
| Registro técnico | Usar procedimento, condições ambientais, padrões, rastreabilidade, medições, resultados, unidades e observações suportados pelo modelo. Manter os cálculos externos. |
| Evidências e prazo | Permitir anexos privados, observações e próxima intervenção segundo o fluxo atual, considerando serviço, equipamento e data real. Preservar sugestões, justificativas e histórico. |
| Medições | Registrar os campos técnicos aplicáveis e salvar versões. O editor documental herda os valores registrados. |

### 9.2 Visualizar

Exibir o resumo técnico salvo, com resultados e evidências disponíveis. A prévia do PDF, a importação, os textos complementares e o envio para conferência pertencem a Certificados e laudos. Preservar alterações pendentes na navegação.

## 10. Conclusão, conferência e correções

### 10.1 Ação principal

**Concluir serviço** confirma a realização individual com data efetiva, término, classificação e dados operacionais aplicáveis. Conferir responsável, empresa, OS e versão. Permitir complementação técnica versionada. Uma ocorrência realizada com obrigação documental aparece em Certificados e laudos. A dispensa de documento não cria pendência. Nenhum perfil cria documento ou encaminha à conferência por meio da conclusão.

### 10.2 Elaboração independente

O elaborador inicia o documento pela fila autorizada. Reutilizar os dados técnicos disponíveis e preservar autoria. Conferir a completude aplicável antes do envio. Bloquear o envio enquanto houver correção técnica pendente. Falha documental posterior à conclusão mantém o trabalho realizado. Repetir a etapa documental pertinente com revalidação das permissões, do conteúdo e da versão.

### 10.3 O que fazer quando houver erro

| Caso | Tratamento | Efeito no atendimento |
|---|---|---|
| Dados incorretos no rascunho | Corrigir o rascunho autorizado. Preservar versões técnicas que já tenham sido formalizadas. | Mesma execução. |
| Documento devolvido ou alterado antes da publicação | Registrar motivo e nova versão pertinente, gerar novo conteúdo para conferência e obter aprovações aplicáveis. | Sem nova baixa ou nova execução física. |
| Erro de digitação ou transcrição descoberto após publicação | Criar revisão do mesmo número, com justificativa e autoria. Quando atingir o dado técnico, versionar a correção e referenciar a evidência original. Submeter a nova revisão ao ciclo completo. | A anterior permanece vigente até publicação bem-sucedida da nova, salvo cancelamento formal independente. |
| Necessidade de medir, calibrar ou executar novamente | Registrar repetição vinculada. Gerar documento próprio se exigido. | Histórico físico adicional, sem nova unidade contratada. Não substituir o documento anterior automaticamente. |

Preservar PDF, hash, dados congelados, responsáveis, datas, QR e eventos de todas as versões. Apenas uma revisão publicada vigente por documento. Falha ao publicar nova revisão conserva a anterior. Não reabrir OS encerrada automaticamente. Correção documental segue o fluxo existente de revisão. Novo trabalho físico depende de OS apta pelo procedimento vigente.

## 11. Orientação técnica ao Codex

### 11.1 Pontos de alteração na referência analisada

| Arquivo ou classe | O que conferir e corrigir |
|---|---|
| `app/Filament/Resources/ServiceCaseResource/Pages/ShowsCaseAdvance.php`, `CaseNavigation` e `resources/views/filament/service-cases/view.blade.php` | Usar a tabela de `ExecutionBoard` e preservar filtros na volta. `LinkExecutionAsset` valida o vínculo individual sem criar execução. |
| `ServiceExecutionItemPage`, `resources/views/filament/work-orders/execution-item.blade.php`, `RegistrationActions` | O formulário parte de `Pending`. Usar painel curto de início e ficha individual. Reaproveitar seleção e cadastro do cliente, validar compatibilidade no servidor e manter os caminhos de exceção. |
| `WorkOrderPolicy`, `ServiceExecutionPolicy`, `ServiceExecutionItemPolicy` e `CertificatePolicy` | A permissão de atribuição hoje permite gravar em execução alheia. Aplicar responsabilidade por item em todos os acessos. Manter separadas as permissões documentais após conclusão. |
| `RecordExecutionItem`, `RecordServiceExecution`, `ExecutionRecordBuilder` e `ServiceExecutionBuilder` | Hoje há responsável na visita e no item e restrições de escrita. Controlar a responsabilidade ativa por item sem alterar os demais de uma visita. Usar operações específicas e auditadas. Ajustar a busca de duplicidade para reconhecer cancelamento por erro e repetição ativa. |
| `PlannedItemProgress::matches`, `RevisionCoverage`, `CaseFlowProgress` e `WorkOrderClosureReadiness` | Cobrir linha genérica sem tipo, diferenciar vínculo de alocação, impedir dupla contagem e incluir fila, cancelamento e repetição nas regras de encerramento. |
| `RecordExecutionItem::flag`, `ReconcileDiscrepancy`, `WorkOrderClosureReadiness::publicationBlocked` e `PublishCertificateRevision` | Atualizar todos os pontos que tratam divergências não avaliadas como impeditivas. Aplicar a exceção comercial estrita da seção 8 de forma consistente na tela, no comando e na publicação. |
| `CertificateDraftEligibility`, `SaveCertificateDraft`, `CertificateWorkQueue` e `CaseCertificates` | A criação formal hoje depende de `Performed`. Criar somente após a conclusão e ação explícita do elaborador. |
| `EditCertificateDraft`, `CertificateDraftPreviewController`, `CertificateReviewReadiness` e `ReviewCertificate` | Reutilizar campos, renderização e validações. Hoje a prévia consulta revisão salva. Garantir prévia atualizada no editor documental e validar a execução concluída no envio. |

### 11.2 Persistência e integridade

- **Atribuição.** Preferir registro de atribuição atual por item e eventos históricos de início, devolução, recolhimento e assunção. Preservar os responsáveis originais obrigatórios. Distinguir explicitamente item legado sem histórico e item devolvido sem editor. Não usar o responsável da visita como substituto automático na fila.
- **Rascunho.** Preferir persistir o conteúdo provisório por item e versão, usando os componentes e regras de formatação do certificado. A revisão formal exige `performed_on` na base atual. Criar o rascunho após conclusão explícita, vinculando a versão técnica correspondente. Reutilizar a versão existente, se houver. Não pedir justificativa a cada salvamento comum do rascunho. Manter a justificativa das mudanças em registros técnicos já formalizados.
- **Divergência comercial.** A restrição `discrepancy_state_check` associa pendências a `unassessed` e itens em análise a `blocking`. Preferir uma identificação persistente e auditável de adicional exclusivamente comercial com avaliação centralizada do impedimento documental. Respeitar restrições do banco e reavaliar a exceção diante de novo impedimento. Não simular resolução, nem liberar todas as divergências de quantidade ou todas as pendências não avaliadas.
- **Concorrência.** Usar transações curtas e ordem fixa de bloqueio no MySQL para contexto, OS, linha, equipamento, ocorrência e atribuição conforme a operação. Proteger a primeira inserção mesmo quando ainda não existir ocorrência. Serializar disputa pela última vaga, assunção, repetição e troca de equipamento. Revalidar após obter os bloqueios. Nas trocas, ordenar os IDs envolvidos. Usar chaves de idempotência e restrições de unicidade compatíveis com o histórico.
- **Versão.** Incluir a versão da atribuição e do rascunho na verificação de escrita. Conferir também alterações entre abas do mesmo usuário. Sob conflito, preservar a versão do servidor e orientar a atualização. Botões desabilitados são apenas apoio visual.
- **Isolamento.** Resolver empresa, cliente, usuário e item pelo contexto autenticado. Revalidar no backend os vínculos, a OS, o saldo, o acesso a arquivos e as permissões. Arquivos privados, jobs com contexto explícito e efeitos externos após confirmação. Não incluir valores comerciais nos dados enviados ao laboratório sem permissão.
- **Compatibilidade.** Migrar de forma aditiva, preservar restrições, dados congelados, relações legadas e autoria. Não reclassificar automaticamente divergências históricas nem fundir execuções antigas. Relatar conflitos encontrados. Reutilizar o controle de permissões existente e atualizar descrições e agrupamentos quando o alcance mudar. Não liberar acessos de produção hoje restritos a homologação.
- **Operação.** Paginar consultas, evitar uma consulta por linha e carregar histórico e PDF sob demanda. Atualizar indicadores após cada ação. Eventos de auditoria devem permitir reconstruir seleção, início, conflitos aceitos, troca de responsável, alterações, cancelamento, adicional, repetição, envio e falhas recuperáveis sem gravar conteúdo sensível em logs gerais.


## 12. Critérios de aceite

Executar os cenários com dados sintéticos em ambiente isolado. Usar ao menos dois técnicos, um supervisor, um usuário comercial, um conferente e usuários sem acesso. Testar permissões pelo servidor além da interface. Em cada caso conferir persistência, histórico e contadores após recarregar.

### 12.1 Início e identificação

| ID | Teste | Resultado esperado |
|---|---|---|
| AC01 | Abrir OS ainda não liberada, encerrada ou cancelada e tentar iniciar por URL direta | Consulta conforme acesso. Nenhuma execução ou alocação criada. |
| AC02 | Técnico com permissão inicia na OS liberada sem designação prévia | Entra na ficha em execução com responsável e horário corretos, sem formulário completo de abertura. |
| AC03 | Usuário com acesso somente de consulta tenta iniciar ou assumir | Ações ocultas e requisições recusadas pelo servidor. |
| AC04 | Reproduzir a seção 3 e filtrar por responsável | Cinco linhas, três em execução e duas a iniciar. M03 usa a vaga vinculada. É possível identificar T02. A pesquisa não cria execução. |
| AC05 | Selecionar ativo existente, criar um novo e testar perfil sem cadastro | Reutilizar o ID existente. Novo ativo selecionado e persistido no cliente. Perfil restrito apenas seleciona. |
| AC06 | Linha genérica sem tipo, outra com tipo específico e duas origens possíveis | Aceitar compatível sem divergência falsa, validar restrição específica e pedir origem em caso ambíguo. |
| AC07 | Tentar iniciar serviço que exige equipamento sem identificá-lo | Bloquear o início. Permitir registrar não localizado com motivo. Serviço sem ativo preserva quantidade decimal. |
| AC08 | Trabalho em campo, serviço em laboratório e lançamento posterior | Campo sem entrada obrigatória. Custódia preservada. Datas do fato e do registro distintas, sem data futura. |

### 12.2 Responsabilidade e concorrência

| ID | Teste | Resultado esperado |
|---|---|---|
| AC09 | Dois técnicos tentam abrir o mesmo serviço para o mesmo equipamento simultaneamente | Uma única ocorrência ativa. O segundo recebe orientação para consultar o trabalho existente. |
| AC10 | Duas fichas disputam a última vaga com equipamentos diferentes | Só uma baixa regular. A segunda tentativa exige escolha explícita de adicional ou correção. |
| AC11 | Técnico inicia cinco trabalhos, inclusive em outra OS, sai e volta | Trabalhos preservados com o mesmo responsável, sem limite e sem pausa automática. |
| AC12 | Iniciar serviço diferente em equipamento ocupado, desistir, confirmar e simular mudança no conflito | Desistência não grava. Confirmação registrada permite início. Conflito novo exige confirmação atualizada. |
| AC13 | Técnico tenta editar trabalho alheio e supervisor tenta editar sem recolher | Ambos impedidos, inclusive em anexo, rota direta e rascunho integrado. Supervisor pode recolher. |
| AC14 | Devolver à fila com rascunho e anexos. Dois técnicos tentam assumir juntos | Mesma ficha, início e vaga. Só um assume. Histórico e autoria anteriores preservados. |
| AC15 | Recolher de técnico indisponível, transferir e salvar por uma aba antiga | Nova atribuição efetiva imediatamente. A aba anterior não sobrescreve dados, inclusive após reassunção pelo primeiro técnico. |
| AC16 | Transferir um item de uma visita com dois trabalhos e simular edição em duas abas | O outro item conserva seu responsável. A gravação obsoleta é rejeitada. |

### 12.3 Exceções, comercial e histórico

| ID | Teste | Resultado esperado |
|---|---|---|
| AC17 | Trocar M01 por M02 antes de preencher dados, depois simular troca inválida | Mudança válida auditada na mesma ocorrência. Falha mantém vínculo e saldo anteriores. |
| AC18 | Anexar evidência ou registrar resultado, apagá-lo e tentar trocar de ativo | Troca bloqueada. Cancelamento motivado preserva evidência, libera uma única alocação e permite novo início correto. |
| AC19 | Cancelar por engano um adicional, uma repetição e uma execução com vínculo prévio | Nenhuma vaga artificial. Vínculo anterior e custódia preservados. A tentativa cancelada não exige publicação. |
| AC20 | Contratar três calibrações e executar a quarta como adicional | Motivo obrigatório, divergência e aviso comercial persistentes. Contrato e preço preservados. Após aprovações, publicação permitida com pendência só comercial. |
| AC21 | Reprocessar aviso, simular falha no envio e empresa sem destinatário elegível | Sem duplicação, reenvio possível e pendência acessível à gestão autorizada. |
| AC22 | Adicional com impedimento técnico e item independente apto | Bloquear somente o documento afetado, salvo impedimento comum. Técnico não remove a restrição. |
| AC23 | Outro técnico repete trabalho finalizado com justificativa e disputa o mesmo início em paralelo | Uma nova tentativa ativa, origem preservada, sem segunda baixa e sem cópia de resultados. |
| AC24 | Repetir após não realização, depois regularizar um adicional em nova revisão | A primeira execução efetiva cumpre no máximo uma vaga. O adicional conciliado conta uma vez, com origem rastreável. |

### 12.4 Documentos e regressão

| ID | Teste | Resultado esperado |
|---|---|---|
| AC25 | Digitar resultado e alternar Informações e Visualizar antes de concluir | Resumo técnico da versão salva, sem publicação, reserva de número por mera consulta ou redigitação. Em falha, manter os dados e sinalizar o erro. |
| AC26 | Usar modelo nativo, PDF importado e serviço sem obrigação documental | Usar o fluxo certo para cada configuração. Preservar PDF assinado e não inventar documento obrigatório. |
| AC27 | Concluir com ambas as permissões, repetir clique e recarregar | Uma conclusão, sem documento, reserva de número ou envio automático. Elaborar pela fila cria um rascunho. |
| AC28 | Técnico sem permissão documental conclui e outro perfil elabora | Documento pendente visível ao perfil correto, sem poder alterar o trabalho técnico original. |
| AC29 | Simular falha ao concluir e falha de PDF no editor | Preservar o trabalho em curso no primeiro caso e o concluído no segundo. Repetir a operação documental sem duplicação. |
| AC30 | Devolver pela conferência e alterar conteúdo antes da publicação | Correção rastreada, nova conferência ou aprovação aplicável e mesma ocorrência. Conteúdo antigo não autoriza o alterado. |
| AC31 | Corrigir erro de preenchimento após publicação e falhar ao publicar nova revisão | Mesmo número. Versão anterior vigente até sucesso da substituição. PDF, QR e histórico preservados. |
| AC32 | Refazer trabalho físico após publicação, em OS apta | Outra ocorrência com nova obrigação quando aplicável. Documento original preservado. Sem segunda unidade comercial. |
| AC33 | Tentar concluir OS com trabalho na fila, repetição ativa, divergência pendente, documento obrigatório ausente ou devolução exigida | Apontar impedimentos reais. Liberar o encerramento apenas após a destinação de cada pendência. |
| AC34 | Tentar trocar IDs de empresa, cliente, OS, equipamento, ocorrência, documento e arquivo | Servidor recusa acesso cruzado. Laboratório sem preços no HTML, respostas Livewire, prévias e arquivos. |
| AC35 | Reabrir dados anteriores à migração e comparar proposta, OS, impressões, PDFs, portal e revisão publicada | Origem, valores, versões, números, layout, arquivos e histórico anteriores intactos. |
| AC36 | Usar computador e celular com 50 calibrações e 20 manutenções sobre os mesmos 50 equipamentos | Cinquenta equipamentos distintos, setenta unidades previstas, duas linhas comerciais. Navegação, consultas e prévia utilizáveis sem duplicação. |

## 13. Sequência de implementação e entrega

| Etapa | Entrega mínima | Verificação |
|---|---|---|
| 1 · Diagnóstico e base | Mapear modelo atual de vínculos, restrições, políticas e revisões. Garantir compatibilidade com o PRD de serviços e equipamentos e preparar dados de teste isolados. | AC04–AC08, AC34–AC36 |
| 2 · Responsabilidade e início | Implementar ações de início, fila, recolhimento, assunção e controle concorrente. Integrar painel lateral, tabela e consultas. | AC01–AC16 |
| 3 · Tratamento de exceções | Corrigir identificação, cancelamento, repetição, adicional, comunicação interna e elegibilidade de publicação. | AC17–AC24 |
| 4 · Ficha e documentos | Integrar editor, prévia, envio, recuperação, retorno, revisão e preservação de evidências. | AC25–AC32 |
| 5 · Regressão e homologação | Revisar contadores, encerramento, migração, permissões, telas e documentação. Rodar toda a matriz. | AC01–AC36 |

**Verificação técnica.** Usar MySQL de testes isolado e conferir a conexão antes de aplicar migrações. Nunca recriar, limpar ou popular a base de desenvolvimento ou produção para os testes. Exercitar concorrência real com conexões independentes sobre a mesma base de teste. Verificar os efeitos persistidos além das respostas HTTP.

Ampliar as suítes de execução, concorrência da OS, rascunhos, publicação, divergências, custódia, portal e autorização. Incluir testes de interface com dois usuários e múltiplas abas. Rodar os testes aplicáveis do projeto, `vendor/bin/phpunit tests/Unit/PermissionGroupsTest.php` se mudar o catálogo ou os grupos, `vendor/bin/pint --test` e o build do front-end conforme o repositório.

**Entregar ao responsável pela homologação** um resumo das mudanças, migrações e compatibilidade, permissões reutilizadas ou alteradas, evidências visuais no computador e celular, resultados dos testes e roteiro curto com a OS da seção 3. Identificar separadamente verificações executadas, falhas, itens ainda não validados e a pendência dos modelos oficiais. Não declarar homologação do cliente com base apenas nos testes automatizados.
