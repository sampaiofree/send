# SEND | Serviços e equipamentos no atendimento

[Módulos](../README.md) · [Estado atual](../../planejamento/estado-atual.md) · [Evidências locais](../../evidencias/Servicos-e-equipamentos/README.md) · [Pendências](../../planejamento/pendencias.md)

**PRD complementar · v1.0 · 24/12/2026**  
**Escopo** — Solicitação, proposta, OS, recebimento e execução.  
**Referência técnica** — Projeto local SEND, revisão `ed2bfbd`. O fluxo já tem implementação local. O aceite da SEND permanece pendente.

## 1. Resultado esperado

O comercial registra uma linha por serviço nas condições negociadas. A quantidade indica quantas unidades foram contratadas. Cada linha pode ter de zero a vários equipamentos vinculados. O laboratório identifica cada equipamento quando necessário e registra o trabalho feito nele.

**Exemplo de aceite.** Uma embarcação solicita a calibração de dez manômetros e manutenção em dois desses mesmos aparelhos.

| Serviço | Quantidade | Unitário | Total | Vínculos internos iniciais |
|---|---:|---:|---:|---:|
| Calibração de manômetro | 10 | R$ 150,00 | R$ 1.500,00 | 3/10 |
| Manutenção preventiva | 2 | R$ 100,00 | R$ 200,00 | 0/2 |

A proposta totaliza R$ 1.700,00. A proposta e a OS apresentam duas linhas, inclusive depois de todos os vínculos. Ao concluir o trabalho, o atendimento registra dez equipamentos distintos e doze serviços executados. Se todos os serviços exigirem documento, aplicar as regras documentais de cada execução. A coluna de vínculos do exemplo pertence à edição interna.

## 2. Decisões aprovadas

**Origem do equipamento · 26/12/2026 · RN-ATV-008.** Em atendimento salvo, confirmar o cadastro já identifica o equipamento na ficha para o cliente da origem, inclusive pelo item, recebimento ou execução. Se o vínculo falhar, desfazer a criação. Descartar o item ou cancelar o atendimento preserva a identificação confirmada. Manter a seleção de ativos anteriores, os orçamentos genéricos e o cadastro opcional no acervo (AC18).

| Decisão | Regra |
|---|---|
| 1 · B | Tipo de equipamento opcional na solicitação e proposta. Preencher automaticamente quando o serviço exigir identificação na execução e aceitar um único tipo específico. |
| 2 · A | Completar a identificação dentro do escopo aprovado dispensa nova revisão da proposta e da OS. Preservar o histórico e os documentos emitidos. |
| 3 · C | Recebimento físico independente. Permitir vincular serviços durante o recebimento, inclusive parcialmente, se já houver itens. |
| 4 · C | Decisão atualizada em 24/12/2026. Execução em [tabela única de serviços](../operacao/SEND-PRD-Execucao-de-Servicos-v1.0.md#41-tabela-de-serviços), com equipamento na linha. |
| 5 · A | Proposta e OS exibem os serviços agrupados por item comercial. Preservar os PDFs e as visualizações atuais. Sem anexo de equipamentos e sem opção adicional de emissão. |

## 3. Limites para PDFs, impressão e visualização

**Preservar o trabalho visual já realizado.** A implementação deve corrigir a forma de salvar e fornecer os itens aos documentos. A primeira opção é manter os modelos e estilos atuais intactos.

- Manter cabeçalho, logotipo, identificação, colunas, larguras, tipografia, espaçamento, paginação, condições, assinaturas e demais seções. Preservar a exibição atual de valores na proposta e a ausência de valores na OS.
- Cada linha comercial origina uma linha de serviço nas respectivas folhas. Vincular equipamentos não multiplica linhas. Não agrupar automaticamente linhas distintas pelo nome ou código do serviço.
- Não criar tabela de equipamentos, relação de TAGs, anexo, coluna de vínculos ou seletor de impressão. O detalhamento operacional continua disponível nas telas internas.
- Preservar o texto comercial e as instruções de escopo já informadas, inclusive referências explícitas a um equipamento. Não inserir automaticamente a primeira TAG de um grupo como se ela identificasse toda a linha. Usar o tipo informado ou o tratamento atual para campo vazio nos espaços já existentes.
- Manter a integridade dos PDFs, versões, dados congelados e links existentes. Um vínculo posterior não altera uma via emitida, inclusive em reimpressão. Isolar o comportamento de versões antigas quando necessário.
- Conferir separadamente a prévia e o PDF da proposta, a folha da OS no atendimento, a impressão e o PDF oficial da OS. Hoje esses caminhos não compartilham integralmente o mesmo código. Uma mudança excepcional em modelo deve ser mínima, justificada e comparada visualmente com a referência anterior.

## 4. Solicitação e proposta

### 4.1 Cadastro orientado pelo serviço

Usar a tabela para consultar os serviços salvos. Para alterar quantidade, valor e demais campos, abrir o painel lateral em **Ações → Editar**. Atualizar a linha após **Salvar item**. Na inclusão, apresentar primeiro **Adicionar serviço**. Após a escolha, mostrar classificação, quantidade, modalidade e local conforme as regras atuais, preço sugerido, valor negociado, total, observações e instruções conforme a etapa e as permissões. Manter a herança de modalidade e localização e a possibilidade de ajuste por item.

- Preservar a entrada inicial por relato quando o usuário ainda não souber qual serviço solicitar. A conversão mantém pendências até o comercial completar o item. Para emitir, exigir serviço, quantidade, classificação quando aplicável, preço e demais condições vigentes.
- Permitir emitir, aprovar, gerar e liberar a OS sem equipamento individual ou tipo informado. A ausência desses dados, por si só, não é uma pendência comercial.
- A compatibilidade limita os tipos aceitos quando se informa um equipamento. Selecionar um serviço independe de identificar o equipamento. Exigir quantidade inteira positiva para unidades físicas. Quando a identificação é opcional e não há tipo ou vínculo, preservar a unidade e a precisão comercial. Aceitar vínculos posteriores apenas em quantidades inteiras e com saldo disponível, descontando as execuções sem equipamento.
- Se um serviço específico exigir identificação e aceitar apenas um tipo, preenchê-lo automaticamente. Se aceitar vários ou todos, permitir deixar o tipo em aberto. Quando informado, o tipo limita os vínculos. Sem tipo definido, validar cada equipamento pelo catálogo e pelo escopo da linha. O primeiro vínculo não restringe automaticamente os demais.
- Preservar os preços por classificação, os descontos e o cálculo decimal atual. O total depende da quantidade comercial. Vincular, receber, identificar ou desvincular não recalcula preços nem altera quantidade.
- O comercial controla o agrupamento pela quantidade. Preservar separadas as linhas criadas individualmente, inclusive se o serviço se repetir com classificação, valor, modalidade, local ou instruções diferentes.

### 4.2 Ação “Vincular equipamentos”

Disponibilizar a ação no contexto do item. Exibir o contador de vinculados sobre contratados, por exemplo **2/3**, apenas nas telas internas pertinentes. Permitir buscar e selecionar equipamentos do cliente e usar o cadastro rápido existente. Não exigir um segundo cadastro da mesma informação.

Na solicitação salva, com saldo e permissão para cadastrar, exibir **Cadastrar novo equipamento** abaixo da busca em **Equipamentos do serviço**. O cadastro identifica o equipamento no atendimento e o acrescenta à seleção atual. Só **Salvar vínculos** confirma a associação ao serviço. Nenhuma dessas ações registra recebimento (RN-ATV-008).

1. Aceitar salvar com zero, parte ou todos os vínculos. Limitar a quantidade de equipamentos distintos ao total contratado da linha. Ao atingir o limite, desabilitar a inclusão e manter a consulta disponível.
2. Impedir equipamento duplicado na mesma linha. Permitir o mesmo equipamento em serviços diferentes. Preservar a regra existente sobre repetição do mesmo serviço na mesma OS. Uma nova tentativa técnica não consome outra unidade.
3. Validar empresa, cliente, compatibilidade, escopo e saldo no servidor. Ações concorrentes sobre a última vaga devem resultar em um único vínculo válido.
4. Bloquear a redução da quantidade abaixo do total vinculado e orientar a desvinculação permitida. Em rascunho, não apagar silenciosamente vínculos ao trocar tipo ou serviço. Informar quais conflitos precisam de ajuste.
5. Preservar vínculos na conversão da solicitação, na aprovação e na criação da OS, com referência ao item de origem. Não refazer o cadastro nem duplicar movimentos de recebimento.

## 5. Aprovação e mudanças posteriores

O escopo aprovado deve continuar consultável na revisão de origem. Vínculos operacionais posteriores pertencem ao atendimento e à OS, com rastreabilidade até a linha aceita. Antes da abertura ou liberação da OS, conservar os vínculos feitos no recebimento sem antecipar a autorização de execução.

| Ocorrência | Comportamento |
|---|---|
| Completar vagas com equipamentos compatíveis | Registrar vínculo operacional sem revisão ou alteração do aceite. |
| Completar características técnicas | Respeitar a permissão de cadastro e preservar dados já congelados. |
| Substituir equipamento especificamente indicado no escopo aprovado | Sinalizar divergência, registrar motivo e aplicar o tratamento vigente antes de considerar o item atendido. |
| Receber equipamento além do contratado | Registrar a entrada física. Impedir vínculo regular acima do saldo. Uma execução excedente segue o fluxo de divergência. |
| Alterar serviço, classificação contratada, modalidade ou condições aprovadas | Aplicar as regras de divergência e revisão correspondentes. Não transferir autorização ou alterar preço automaticamente. |
| Alterar preço aprovado | Exigir revisão comercial conforme as regras de aceite. |

Registrar autor, data, hora, origem, item e equipamento nas inclusões, remoções e substituições. Não excluir vínculos históricos utilizados em execução, registro técnico ou certificado. Preservar a distinção entre identificação posterior e indicação específica já aceita pelo cliente.

## 6. Recebimento e indicadores

O funcionário pode receber equipamentos em uma solicitação salva, mesmo sem proposta, preço ou serviço definido. Manter a custódia por ativo, o bloqueio de entrada duplicada e a devolução parcial. Quando houver itens compatíveis, oferecer o vínculo opcional e respeitar os vínculos existentes. Falta de saldo para vincular não impede a entrada física.

Receber não autoriza executar. Vincular não equivale a receber. Trabalho em campo continua dispensando recebimento físico. A aceitação da proposta preserva o histórico anterior.

| Indicador | Base de cálculo |
|---|---|
| Equipamentos recebidos e devolvidos | Equipamentos distintos e seus movimentos válidos, sem multiplicar por serviço. |
| Equipamentos vinculados ao atendimento | União dos identificadores físicos dos itens, sem repetição. |
| Vínculos por serviço | Equipamentos distintos vinculados àquela linha sobre a quantidade contratada. |
| Serviços executados | Cumprimento do plano por linha, respeitando repetições, divergências e revisões. |

**Tratamento recomendado para uma quantidade física desconhecida.** Se os dados não permitirem determinar quantos equipamentos distintos chegarão, mostrar apenas a contagem efetiva, por exemplo “3 recebidos”. Preservar o indicador atual com denominador somente quando houver uma previsão física confiável. Não somar quantidades de serviços nem inferir o total pelo maior item. Três calibrações e uma manutenção podem envolver três ou quatro aparelhos.

## 7. Execução técnica

**Navegação aprovada em 24/12/2026.** Em **Equipamentos e serviços**, manter **Serviços** como opção inicial e **Equipamentos** para a lista de ativos. Os vínculos podem ser feitos por qualquer uma dessas listas. O endereço anterior de vínculos abre Serviços.

- **Serviços.** Cada linha que exige equipamento mostra a quantidade vinculada sobre a contratada. Na edição, o contador é informativo e o menu **Ações** reúne a edição, os vínculos e a exclusão permitida. Em consulta, manter o acesso disponível junto ao contador. **Vincular equipamentos** permite selecionar vários ativos compatíveis. **Gerenciar vínculos** mostra os equipamentos, o saldo e as opções de edição permitidas. Preservar os vínculos aprovados e usados em execução. Quando só couber consulta, oferecer **Ver equipamentos**.
- **Equipamentos.** Exibir uma linha por ativo identificado, vinculado ou recebido. O contador mostra os serviços associados. O menu **Ações** reúne as operações autorizadas de vínculo, recebimento, especificações e movimentação do equipamento. **Vincular serviço** abre a escolha da linha compatível com saldo. **Adicionar equipamento → Apenas adicionar** identifica ativos do cliente, inclusive para uso em campo. **Adicionar e receber** registra a entrada física e pode incluir vínculos opcionais. Orientar o usuário sobre a diferença entre as opções, o saldo e o efeito da desvinculação.
- **Execução.** Mostrar cada serviço individualmente com equipamento, status, responsável e acesso à ficha técnica. Manter as quantidades comerciais no plano da OS.
- Se o plano exigir equipamento, indicar tipo ou ativo ou houver vínculo, exigir identificação ao iniciar o registro de execução efetiva. Preservar o fluxo de não realizado ou não localizado. Se o equipamento já está vinculado, usar a vaga existente. Se o vínculo for feito ao executar, criar e consumir a mesma vaga uma única vez.
- Se várias linhas forem compatíveis, exibir condições técnicas, local, classificação e saldo para escolha da origem correta, sem expor preços a usuários sem acesso comercial. Não selecionar uma linha ambígua silenciosamente.
- Preservar registros técnicos, responsáveis, medições, datas, documentos, prazos e certificados por ocorrência, conforme o serviço. Uma repetição não equivale a venda adicional. Não encerrar a OS por haver todos os vínculos preenchidos. Continuam valendo as condições de conclusão, resolução de divergências e devolução.

## 8. Orientação técnica para o Codex

Os pontos abaixo indicam onde verificar a implementação. A escolha da estrutura física deve seguir os padrões do repositório e preservar as regras acima.

| Área | Pontos de atenção na revisão analisada |
|---|---|
| Formulários e conversão | `CaseItemFields`, `CaseItemRows`, `ManageCustomerRequests`, `ConvertCustomerRequest` e `ResolveProposalDraft`. Desacoplar a seleção do serviço da existência de tipo ou ativo. Remover a equivalência entre quantidade comercial e número de ativos selecionados. |
| Planejamento | `WorkOrderResource/DraftForm::persist` hoje desdobra a seleção em linhas de quantidade 1. Preservar uma linha com vários vínculos. Revisar `ResolvePlanning`, `ProposalOperationalPlan`, aceite, liberação e comparação de revisões. |
| Identidade e histórico | Preferir uma relação persistente entre item e equipamentos, com unicidade por item e equipamento, contexto da empresa e cliente, origem e auditoria. Separar dados congelados dos vínculos posteriores. Manter a correspondência entre revisões sem usar nome ou posição de tela como identidade. |
| Execução | `RecordExecutionItem`, `PlannedItemProgress::matches`, `RevisionCoverage` e `WorkOrderClosureReadiness`. Atualmente uma linha sem tipo nem ativo pode deixar de reconhecer uma execução com equipamento. Validar o serviço e a aplicação para identificar corretamente a cobertura. |
| Custódia | `RecordAssetCustody` e `CaseFlowProgress::equipment`. Remover a soma de quantidades genéricas como estimativa de aparelhos distintos. Preservar a independência dos movimentos físicos. |
| Documentos | `CaseProposalSheet`, `CaseWorkOrderSheet`, `ProposalSnapshot`, `PdfRenderer` e `WorkOrderPrintController`. Manter a estrutura esperada pelas folhas atuais. Conferir proposta v8, página v7, PDF de OS v3 e impressão da OS. |

**Compatibilidade e integridade.** Garantir leitura de itens anteriores com um único equipamento e de itens genéricos. Não fundir retroativamente linhas, alterar documentos já emitidos ou sobrescrever o histórico. Usar alterações aditivas, transações, bloqueio do item para reservar saldo e validações de autorização no servidor. Reutilizar permissões existentes por etapa e manter o isolamento entre empresas. Não executar procedimentos destrutivos sobre bases locais ou de produção.

## 9. Critérios de aceite

| ID | Cenário | Resultado esperado |
|---|---|---|
| AC01 | Serviço compatível com vários tipos, sem tipo ou equipamento | Proposta emitida, aprovada e OS liberada. Uma execução posterior compatível abate o saldo correto. |
| AC02 | Serviço específico de tipo único | Sugerir o tipo se a identificação for obrigatória. Se for opcional, aceitar serviço sem equipamento ou com equipamento compatível. |
| AC03 | Três calibrações, dois vinculados | Salvar 2/3, aceitar o terceiro, rejeitar o quarto e impedir reduzir para dois enquanto houver três vínculos. |
| AC04 | Dez calibrações e duas manutenções sobre os mesmos dez aparelhos | Duas linhas, dez ativos distintos, doze serviços. O preço permanece R$ 1.700,00 no exemplo. |
| AC05 | Mesmo serviço em duas linhas com condições distintas | Preservar ambas e pedir escolha da origem quando ambígua. Não revelar valores ao laboratório sem permissão. |
| AC06 | Recebimento antes da proposta, sem vínculo, com posterior conversão | Uma entrada por ativo. Permitir vínculo posterior, sem gerar execução ou duplicar recebimento. |
| AC07 | Três calibrações e uma manutenção por tipo, com três aparelhos recebidos | Sem falsa pendência de um quarto aparelho. Apresentar quantidade física somente quando conhecida. |
| AC08 | Identificação após aprovação, dentro do escopo | Sem nova revisão, mudança de valor, alteração no PDF original ou duplicação de saldo. Histórico de autoria disponível. |
| AC09 | Substituição de ativo aprovado, serviço diferente ou excedente | Registrar divergência, preservar o aprovado e impedir que o excedente conte como item regular. |
| AC10 | Dois usuários disputam a última vaga, vínculo duplicado, tipo incompatível ou cliente incorreto | Uma única vaga consumida no caso concorrente. Demais operações inválidas rejeitadas no servidor. |
| AC11 | Filtrar a tabela, executar e repetir um serviço | Preservar ocorrências e saldos sem dupla baixa. Documentação preservada por execução. |
| AC12 | Cinquenta calibrações e vinte manutenções em cinquenta aparelhos | Duas linhas nas folhas da proposta e OS, sem anexo, nova coluna, primeira TAG indevida ou mudança de layout. |
| AC13 | Reabrir e reimprimir documentos anteriores à alteração | Mesma revisão, conteúdo, identificação e valores preservados. A OS continua sem preços. |

## 10. Verificação da entrega

Antes da implementação, registrar a referência visual das folhas atuais. Comparar com o resultado usando os mesmos dados e incluir um exemplo com vários vínculos e outro com várias páginas. Conferir a visualização em computador e celular, impressão e PDFs. Validar também quantidade, totais, textos, quebras, cabeçalhos e rodapés.

Executar testes de integração e concorrência em banco MySQL de testes isolado, testes de regressão de proposta, OS, custódia, execução e certificação, Pint e build quando aplicáveis. Atualizar a documentação vigente e registrar separadamente verificações executadas e pendências de homologação. A entrega não inclui redesenho dos documentos, novos modelos de certificado ou alterações no processo de aprovação.
