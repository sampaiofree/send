# SEND · Atendimento centralizado

**PRD funcional e técnico · v1.0 · 21/12/2026**  
**Destino** Equipe de desenvolvimento / Codex · **Entrega** DEV-ATD · **Situação** Conceito e organização visual aprovados. Implementação e homologação pendentes.

> O Atendimento é o único ambiente de gerenciamento das informações comerciais e operacionais de um pedido. A proposta comercial e a ordem de serviço são documentos gerados a partir dessas informações, compartilham o mesmo número de atendimento e preservam o histórico das respectivas emissões e revisões.

## 1. Orientação para o Codex

Implemente a mudança incrementalmente no projeto SEND. Comece pela DEV-ATD-00 da seção 10. Antes de editar, confira a versão local, as alterações ainda não publicadas, o `AGENTS.md` e os seis documentos oficiais. Preserve o trabalho em andamento e as restrições de homologação. Este PRD autoriza a mudança de produto descrita aqui. A execução segue o escopo da tarefa solicitada pelo responsável.

**O que muda.** Uma entrada no menu, uma lista, uma ficha por pedido e um número principal. A equipe edita o pedido no Atendimento. A partir dele, consulta documentos, prepara revisões, registra respostas do cliente, libera a OS e acompanha o trabalho. O usuário deixa de converter e reconciliar cadastros em telas diferentes.

**O que permanece.** As regras de aprovação, liberação, custódia, execução, controle de acesso, certificação, auditoria e compartilhamento continuam em vigor. Manter as entidades de proposta e OS e seus históricos. Os formulários existentes podem virar componentes da ficha. Remover um item da navegação não autoriza excluir tabelas, ações ou registros.

**Limites.** Não reconstruir o sistema, alterar os cálculos, trocar a stack, publicar em produção, fazer push, criar permissões amplas, redesenhar certificados ou implantar outro processo de aprovação. O recibo continua opcional. Não criar um fluxo obrigatório para emitir recibos, etiquetas ou novos documentos.

### 1.1 Decisões e critérios de projeto

| Natureza | Definição |
|---|---|
| Aprovado | Atendimento permanente, numeração compartilhada, áreas conforme acesso, seis blocos, edição central, documentos históricos preservados e alerta de impacto por documento. |
| Regra já existente | Com `requires_approved_proposal` ativo, o primeiro aceite válido cria a OS em rascunho. A liberação operacional é uma ação posterior. |
| Critérios propostos neste PRD | Atribuir o número no primeiro salvamento válido, preservar identificadores históricos e apresentar mudanças pendentes mesmo quando ainda não houver autorização para preparar a revisão da OS. |
| Escolha técnica sugerida | Criar uma identidade persistente de atendimento e uma camada de coordenação sobre os registros atuais. A equipe pode reaproveitar estrutura equivalente se comprovar os mesmos resultados. |

A unidade de trabalho é **um pedido**. Um cliente pode ter vários atendimentos simultâneos. O cadastro mestre de cliente, os ativos e o catálogo de serviços continuam independentes. Alterações de cadastro não reescrevem atendimentos anteriores.

### 1.2 Como conciliar com a documentação anterior

| Referência atual | Ajuste específico |
|---|---|
| `AGENTS.md`, mapa de telas e UX 2.1/2.2 | A ficha dedicada substitui os três destinos de navegação e de edição. Preservar campos, acessos, fluxos rápidos e exibição progressiva. Esta entrega inclui mudanças de backend. |
| DEV-029A · Solicitação | A entrada da demanda passa a abrir o atendimento. A solicitação original convertida ou vinculada mantém sua proteção histórica. |
| RF-05/06, DEV-029 a DEV-031 | Incorporar os formulários e ações comerciais e operacionais. Preservar as validações e a separação entre decisão comercial e liberação. |
| RN-NUM-001 a 008 | Alterar a origem do número de proposta e OS no novo fluxo. O número nasce no atendimento. Os vínculos documentais são formalizados na emissão e na liberação, respectivamente. Certificados e laudos seguem suas séries próprias. |
| RN-PRO-005 a 009, RN-OS-001 a 013, RN-EXE-005 | Preservar revisões, autorizações, execução referenciada, custódia e encerramento com suas condições. |
| DEV-INT-02 | Mover o acesso a envio, link e histórico para a proposta em Documentos. Preservar revisão exata, destinatários, validade, revogação e envio manual. |

Registrar essas substituições nos documentos do projeto durante a implementação. Em conflito adicional, descrever a regra afetada e o impacto. Não presumir aprovação de exceções às regras técnicas ou de qualidade.

## 2. Experiência esperada

### ATD-01 · Lista de atendimentos

Substituir **Solicitações**, **Propostas** e **Ordens de serviço** por **Atendimentos**. Tornar a entrada acessível ao comercial e ao operacional conforme suas atribuições. Concentrar as movimentações físicas na ficha. Preservar os acessos especializados de execução e a central global de certificados. A navegação de volta deve recuperar o atendimento, a aba e os filtros de origem.

- A lista é a tela inicial. Botão **Novo atendimento** para quem pode iniciar um pedido. Um atendimento aparece uma vez, mesmo com vários equipamentos ou revisões.
- Mostrar número, cliente, quantidade de equipamentos identificados ou quantidade solicitada claramente rotulada, situação, pendência principal, responsável e última atualização. Ação principal **Abrir**. Sem preços na lista geral.
- Buscar por número do atendimento, número histórico de proposta ou OS, cliente, TAG e série do equipamento conforme acesso. Aceitar filtros combináveis por período, responsável, situação comercial, situação operacional e pendências permitidas.
- Conservar consultas de trabalho como **Aguardando proposta**, **Aguardando aprovação**, **A liberar**, **Em execução** e **Com revisão pendente**. O laboratório chega diretamente ao trabalho autorizado. Não revelar a existência de propostas restritas por contagens ou filtros.
- Paginar no servidor, evitar duplicidade nas junções e preservar busca, filtros, ordenação e página ao retornar do detalhe. Mapear atalhos antigos, ações do painel e favoritos para o contexto correspondente.

### ATD-02 · Abertura e edição da ficha

1. Na abertura por solicitação, **Novo atendimento** mostra o seletor de cliente e o atalho autorizado para cadastro rápido. Selecionar ou cadastrar o cliente revela **Solicitante** e **Unidade ou instalação** em **Dados do cliente**. O segundo bloco, **Informações do atendimento**, mostra modalidade padrão e observações gerais do pedido. Para abrir o atendimento, exigir um solicitante ativo do cliente. Selecionar automaticamente o único contato ativo. Com vários, pedir a escolha. O painel **Cadastrar novo cliente** registra somente o cliente e seus próprios dados. Para incluir o solicitante, usar **Cadastrar novo contato** abaixo do seletor. Ao salvar a pessoa, selecioná-la no atendimento. Ao confirmar a troca de cliente, aplicar a regra ao novo cadastro (RN-CLI-001).
2. Permitir texto livre, itens, anexos privados e cadastro rápido de equipamento conforme a etapa. Preservar os mínimos de salvamento atuais. Uma cotação por tipo ou quantidade não exige TAG, preço, identificação física ou aprovação antecipada.
3. **Salvar e ir para Itens** cria um único atendimento numerado com a solicitação em rascunho e abre a aba **Itens** da ficha. A lista começa vazia. Usar **Adicionar item** para registrar o pedido por texto ou serviço. O encaminhamento ao comercial exige pelo menos um item. Manter a preparação da proposta na ficha conforme a etapa e as permissões.
4. Na reabertura, iniciar em consulta. **Editar** no bloco ou na aba abre o formulário autorizado. Salvar ou cancelar a edição devolve o usuário à aba de origem. **Salvar alterações** grava os dados em elaboração e recalcula o impacto. **Cancelar** descarta apenas alterações locais após a confirmação aplicável.
5. Preservar os caminhos de proposta direta e de OS direta já autorizados. Criar ou recuperar a identidade do atendimento sem obrigar o preenchimento artificial de uma solicitação. Na SEND, manter a exigência de aprovação comercial.

### ATD-03 · Referência de tela aprovada

**Ajuste visual de 22/12/2026.** Na consulta, a lateral do Filament substitui o menu da empresa por **Voltar aos atendimentos**, a identificação do atendimento e as áreas autorizadas. A área atual fica destacada. Nos editores de solicitação, proposta e OS vinculados, manter a navegação lateral e as ações de salvar e cancelar no formulário. A lista recupera o menu da empresa, a pesquisa, os filtros, a ordenação e a página de origem.

**Proposta na lateral · 22/12/2026.** **Preparar proposta** abre **Proposta → Informações** na ficha. Essa aba reúne o formulário comercial e sua tabela editável. Abre por padrão na conversão, no rascunho e na preparação de uma revisão. A primeira gravação converte a solicitação. A emissão exige uma ação própria. As alterações em propostas emitidas seguem a confirmação de impacto e preservam o original.

**Visualizar** abre por padrão após a emissão e para consulta sem edição. Exibe os dados salvos na folha FM-COM-001, rev. 07, centralizada e ajustada à largura disponível. O cabeçalho e as abas acompanham a largura da ficha em ambas as telas. A revisão do formulário é independente da revisão comercial. Ao trocar de aba com alterações, oferecer **Salvar e visualizar**, **Descartar alterações** e **Continuar editando**. Manter a edição em caso de falha. Antes do rascunho, **Gerar proposta** leva a **Informações**. Com rascunho apto, solicita confirmação e usa a emissão atual. Preservar o modelo do PDF e as revisões anteriores (RN-PRO-001/003/004/005). Ver [campos e evidências](evidencias/DEV-ATD/README.md#folha-da-proposta-no-atendimento).

**Ordem de serviço na lateral · 22/12/2026.** Apresentar a folha FM-COM-002, rev. 07, sem valores comerciais. Antes do aceite, a prévia usa apenas dados autorizados do pedido ou da proposta. Exibir aviso persistente e **Gerar OS** desabilitado para quem tem permissão de liberação. Consultar a folha não cria OS, reserva numeração ou autoriza o serviço. O primeiro aceite válido continua criando o rascunho. Para o rascunho apto, **Gerar OS** abre a confirmação atual de liberação para execução. Após liberar, consultar a revisão vigente na folha e manter as demais revisões em Documentos (RN-OS-002/005/007). Ver [campos e evidências](evidencias/DEV-ATD/README.md#folha-da-ordem-de-serviço-no-atendimento).

Manter o cabeçalho persistente no desktop e o número visível na ficha no celular. Em telas estreitas, abrir a lateral pelo botão de menu. Os avisos aparecem no início do conteúdo. Manter os blocos recolhíveis e as operações específicas de cada área junto aos dados correspondentes.

| Região | Conteúdo do exemplo 14757 |
|---|---|
| Navegação | SEND › Atendimentos › #14757 |
| Cabeçalho | Atendimento #14757 · OS liberada · JUNTU · data de abertura e responsável |
| Edição na consulta | **Editar** no cabeçalho de cada bloco autorizado ou junto às ações da folha |
| Áreas na lateral | **Atendimento** · Fluxo · Itens · Proposta · Ordem de serviço · Recebimentos e devoluções · Execução · Certificados · Documentos · Histórico |
| Corpo inicial | Todos os blocos disponíveis abertos, com recolhimento manual. Equipamentos e serviços na aba Itens. |
| Ações em edição | Cancelar · Salvar alterações |

O exemplo descreve a simulação aprovada. Os estados exibidos em produção são calculados pelos registros reais. Não usar nomes, contatos ou identificadores fiscais reais em testes, sementes ou capturas de homologação.

**Ações contextuais.** No bloco **Cliente e solicitante**, mostrar a data desejada pelo cliente e a justificativa de cancelamento quando informadas. Oferecer **Encaminhar ao comercial** no rascunho e **Preparar proposta** na solicitação encaminhada conforme permissão. Manter **Cancelar atendimento** no menu de contexto, com confirmação e justificativa obrigatória. A área **Proposta** substitui o atalho **Ver proposta**. Os documentos emitidos continuam acessíveis em **Documentos**. A área **Ordem de serviço** substitui o atalho **Ver OS**. A consulta operacional completa continua acessível no bloco de informações operacionais. Ao visualizar um documento, indicar de forma explícita a revisão e o estado. Na edição, evitar emitir ou liberar com dados locais ainda não salvos.

| Aba | Responsabilidade |
|---|---|
| Atendimento | Editar solicitante e local, condições comerciais e planejamento nos respectivos blocos conforme autorização. |
| Fluxo | Localizar a etapa atual, consultar marcos e pendências e abrir as áreas autorizadas. A conclusão manual reutiliza a confirmação da ficha. |
| Itens | Consultar e editar os equipamentos e serviços do atendimento, com quantidade, modalidade, instruções e valores conforme permissão. |
| Proposta | Mostrar a folha atual com os dados salvos. Permitir editar o rascunho, preparar alterações para revisão ou gerar a proposta conforme o estado e a permissão. |
| Ordem de serviço | Mostrar a prévia, o rascunho inicial ou a versão liberada conforme acesso. Oferecer edição do planejamento no rascunho inicial e liberação com confirmação. Preservar a folha liberada. |
| Recebimentos e devoluções | Registrar e consultar entradas, conferência, integridade, evidências, devoluções e custódia por ativo. Manter o comprovante opcional quando disponível. |
| Execução | Mostrar somente plano liberado como referência para trabalhar. Exibir itens, responsáveis, visitas, pendências e acesso às telas técnicas e certificados autorizados, com retorno ao mesmo contexto. |
| Certificados | Listar serviços executados com obrigação documental ou documento existente na OS visível. Iniciar o rascunho elegível ou abrir o documento na etapa autorizada. Manter acesso ao PDF vigente durante uma revisão. |
| Documentos | Agrupar proposta, OS e demais documentos existentes por tipo e revisão. Consultar, comparar, emitir, compartilhar, registrar decisão ou liberar, segundo estado e permissão. A edição volta ao bloco correspondente de Atendimento. |
| Histórico | Linha do tempo com evento, autor, data local, revisão, justificativa e referência aplicável. Filtrar detalhes de acordo com cada permissão. |

#### Fluxo do atendimento

**Atendimento** continua como área inicial. **Fluxo** calcula a situação na consulta. No primeiro salvamento aparece **Atendimento iniciado**. O pedido pode seguir ao comercial ou iniciar a elaboração da proposta. A entrada direta autorizada conserva a origem real. As setas orientam a leitura e os cartões futuros representam possibilidades, sem liberar operações.

- Registrar visualmente cada emissão e a decisão da revisão correspondente. Recusa e vencimento permitem avaliar nova proposta. Uma revisão em preparação pode coexistir com a versão emitida que aguarda decisão. Quando já existe OS visível, acompanhar a etapa operacional e indicar as revisões pendentes em paralelo.
- Separar geração, liberação e execução da OS. Usar o plano liberado e o progresso reconhecido para as quantidades. Identificar o saldo com destinação própria, inclusive dispensa. Uma OS cancelada conserva as devoluções e o atendimento aberto até o encerramento manual.
- Exibir o recebimento quando houver planejamento em laboratório ou movimentação física autorizada. Contar ativos distintos e consultar o último evento de cada um para as devoluções. Um novo recebimento do mesmo equipamento reabre a pendência.
- Acompanhar os documentos exigidos pelos serviços executados conforme acesso. Uma revisão em preparação preserva a publicação vigente. O encerramento da OS depende das verificações próprias. **Concluir atendimento** continua sujeito à autorização e às verificações de ATD-06.

[Critérios dos indicadores](produto/Catalogo_de_Status.md#etapa-atual-e-indicadores-do-fluxo) · [Verificação local](evidencias/DEV-ATD/README.md#fluxo-do-atendimento)

### ATD-04 · Blocos de Atendimento e Itens

Na ficha salva, abrir por padrão todos os blocos aplicáveis e permitir recolhê-los individualmente. Preservar a exibição progressiva de **Novo atendimento**. Inserir **Anexos** após **Cliente e solicitante** sempre que a solicitação vinculada estiver acessível. Mostrar os arquivos privados do pedido com download autorizado ou indicar que a lista está vazia. No rascunho editável, **Anexar arquivo** abre o painel lateral. Atualizar a ficha após anexar, encaminhar ou cancelar. Remover os atalhos para a consulta antiga em Atendimento e Documentos, preservando a página dos fluxos legados.

Na consulta, o bloco 2 fica em **Itens**, logo abaixo de **Fluxo** na lateral. Os demais blocos continuam na primeira aba. Os números abaixo identificam os blocos na especificação. A tela apresenta os títulos sem numeração. **Editar** nos demais blocos abre o formulário com foco na seção correspondente. Os editores de blocos mantêm os itens na aba lateral. A aba **Itens** e **Proposta → Informações** usam o mesmo card **Equipamentos e serviços**, com o mesmo resumo por linha e painel lateral. Em **Itens**, salvar grava só a linha. Na proposta, **Aplicar** atualiza o formulário e o resumo financeiro. Inclusões, edições e exclusões são gravadas com a proposta, respeitando as confirmações de revisão. Na etapa **Aguardando proposta**, quem pode gerenciar a solicitação pode editar o solicitante, o local, a data desejada e as observações enquanto a ficha não tiver proposta ou OS. O perfil com acesso apenas à conversão mantém o ajuste comercial dos itens. Mostrar os dados em elaboração ao retornar. Manter o painel de planejamento autorizado no bloco operacional para ajustes posteriores à liberação.

| Bloco | Campos e comportamento |
|---|---|
| 1. Cliente e solicitante | Cliente, contato, solicitante, unidade, instalação, embarcação e local aplicáveis. Preservar o cliente do pedido após a criação. A abertura de um cadastro mestre usa a permissão própria. |
| 2. Equipamentos e serviços | A aba **Itens** abre diretamente na tabela. Uma linha por item reúne identificação, equipamento, tipo e serviço em um resumo de leitura, usando a descrição do pedido quando faltar o serviço. Selecionar o resumo revela o texto completo. **Editar** na linha abre o painel lateral com os campos aplicáveis, incluindo modalidade, classificação e instruções. Valores e totais apenas para autorizados. |
| 3. Condições comerciais | Valores, descontos, total calculado no servidor, validade, pagamento, frete, prazo, observações comerciais e responsabilidades das partes. Reaproveitar seleção automática do modelo comercial ou técnico-comercial. |
| 4. Informações operacionais | Responsável, planejamento, local, previsão e notas internas. Distinguir **Instruções impressas na proposta e na OS** de **Observação interna do laboratório**. Indicar onde cada campo aparece. |
| 5. Análise crítica | Exibir o responsável e o registro disponível da análise vinculada à revisão. Identificar pendências existentes. Não presumir aprovação nem criar novo bloqueio de qualidade. |
| 6. Aprovação do cliente | Indicar número, revisão, situação e evidência autorizada. Registrar resposta sobre a versão emitida exata. Exibir o valor aprovado somente para quem pode consultá-lo, separado do valor em elaboração. |

**Gravação por item · 22/12/2026.** Quantidade e valor negociado ou unitário podem ser ajustados na linha conforme a etapa, o equipamento e a permissão. Na solicitação encaminhada e ainda sem proposta ou OS, permitir também incluir, alterar e retirar itens a quem possui `customer_requests.view` e `customer_requests.manage`. Manter ao menos um item e quantidade 1 por equipamento identificado. Habilitar o valor negociado após selecionar o serviço e verificar `proposals.manage`. Salvar preserva a etapa e registra as mudanças. O cliente, a propriedade dos equipamentos, o número e os vínculos de origem permanecem protegidos. Em caso de cliente incorreto, usar o cancelamento permitido e abrir outro atendimento. **Salvar item** na linha alterada ou no painel grava somente aquele item e atualiza os totais. Preservar as alterações locais das demais linhas. Adicionar pelo painel e excluir com confirmação quando disponíveis. Após emissão, manter as alterações comerciais em elaboração até a formalização da revisão. Conservar o fluxo de criação e os formulários das empresas fora do Atendimento centralizado.

**Comportamento visual.** Mostrar dados e erros existentes na retomada. Não impor um assistente sequencial. Recolher blocos preserva valores e validações. Ao falhar, abrir o bloco, manter os dados e focar o primeiro erro. Em telas estreitas, limitar a rolagem horizontal à tabela e manter as ações da linha visíveis. Não esconder ações essenciais nem exigir rolagem horizontal da página.

Usar os componentes e a paleta do SEND. Na edição, uma única proteção contra saída com alterações, incluindo troca de aba, links, troca de empresa e retorno à lista. **Continuar editando** e Escape preservam os dados. Indicar processamento e bloquear clique duplo. Um aviso de revisão pendente permanece visível após recarregar a ficha.

## 3. Identidade e numeração compartilhada

### ATD-05 · Um número por pedido

| Evento | Resultado esperado para um pedido novo |
|---|---|
| Abrir formulário, abandonar antes de salvar ou falhar na validação inicial | Nenhum atendimento gravado e nenhum número definitivo atribuído. |
| Primeiro salvamento válido | Atendimento nº 14757, sem criar OS ou presumir proposta emitida. |
| Emitir proposta inicial | Proposta nº 14757 · revisão 00. |
| Registrar o primeiro aceite válido | Uma OS em rascunho vinculada ao atendimento e à revisão aprovada. |
| Liberar a OS inicial | Ordem de serviço nº 14757 · revisão 00. |
| Revisar apenas o preço | Proposta nº 14757 · revisão 01 após emissão. OS nº 14757 · revisão 00. |
| Revisar depois o escopo e concluir os controles aplicáveis | Proposta nº 14757 · revisão 02. OS nº 14757 · revisão 01 após liberação. |

Os números de revisão avançam independentemente. Distinguir **revisão do documento** de **revisão do formulário**. Nos arquivos da SEND, `FM-COM-001` e `FM-COM-002` identificam modelos distintos. A indicação “Rev. 07” no cabeçalho do formulário não determina o contador de revisões do pedido.

- Usar uma sequência de atendimento por empresa, respeitando seu formato e período configurados. Unicidade pelo número visível normalizado dentro da empresa. Reinício anual somente se o resultado continuar inequívoco. O número permanece no mesmo pedido ao virar o ano.
- Usar transação, trava do contador, restrição única e chave de idempotência. Não calcular por `MAX+1`. Prévia, reenvio, nova revisão, repetição de clique ou falha de PDF não consomem outro número de atendimento. Um número já confirmado permanece reservado ao pedido, inclusive se houver recusa ou cancelamento.
- O número de atendimento não é uma reserva antecipada de OS. Preservar identidade e tipo documental próprios. Na emissão da proposta e na liberação da OS, associar o número herdado sem incrementar outro contador. Não compartilhar a mesma linha tipada de `document_numbers` entre tipos incompatíveis.
- Verificar colisões também contra números de propostas e OS legados antes da ativação. Não fixar 14757 ou 14758 como início da sequência. Definir o ponto de partida em homologação com base na série real e nas reservas existentes. Certificados, laudos e identificadores de equipamentos permanecem independentes.

## 4. Edição, divergências e revisões

### ATD-06 · Referências que a tela deve distinguir

| Referência | Uso |
|---|---|
| Atendimento salvo | Conteúdo atual em elaboração. Alimenta prévias e comparações, respeitando o acesso. |
| Última proposta emitida | Referência para saber se o conteúdo comercial mudou. Manter o PDF original, inclusive quando vencida ou recusada. |
| Proposta aprovada e aplicada | Acordo que efetivamente sustenta a OS. Pode ser anterior à última proposta emitida. |
| Última OS liberada | Referência operacional para a execução. Uma nova revisão em preparo não altera o trabalho autorizado. |
| Fatos registrados | Entradas físicas, medições, execução, locais efetivos, entregas e documentos publicados conservam seus próprios registros. |

O Atendimento pode ter simultaneamente uma proposta aguardando resposta, uma OS em execução e certificados já publicados. Exibir um resumo no cabeçalho e estados independentes nas áreas autorizadas. O status global complementa os estados do domínio. A lista oferece filtro próprio para ele.

#### Ciclo de vida do atendimento · 22/12/2026

| Ação | Permissão e condições | Efeito |
|---|---|---|
| Abrir | Primeiro salvamento válido | **Aberto**. Aprovação, recusa, vencimento, conclusão ou cancelamento da OS preservam o atendimento aberto. |
| Cancelar antes da proposta | Acesso à ficha, justificativa obrigatória e nenhuma devolução pendente | Cancela a solicitação sem proposta e o atendimento na mesma transação. |
| Cancelar após gerar a proposta | Acesso à ficha e `service_cases.cancel` desde o primeiro rascunho, justificativa e nenhuma devolução pendente | **Cancelado**. Preserva proposta, aceite, histórico e documentos. |
| Cancelar OS | Acesso à OS ativa e `work_orders.cancel`, com justificativa | Interrompe execução, novas entradas, alterações e liberação da OS. Conserva o atendimento aberto e permite devolver equipamentos. |
| Concluir atendimento | Ação manual com `service_cases.complete`, OS concluída, nenhuma devolução, aprovação ou revisão pendente | **Concluído**. Registra usuário e data de encerramento. |

O cancelamento do atendimento com OS exige OS **Cancelada**. Nunca cancelar os dois em cascata. Com a OS concluída, usar a conclusão manual do atendimento. Desabilitar a ação quando houver bloqueios, explicar a pendência e reconferir o estado na transação. Cada equipamento com entrada física precisa terminar em **Devolvido**. Não exigir recebimento para serviço em campo. Cancelar ou concluir preserva os dados para consulta e auditoria. A retomada de OS continua em PV-02.

Registros anteriores com solicitação cancelada sem proposta ou OS ficam cancelados e conservam a justificativa existente. Os demais começam abertos. A migração não presume quem cancelou nem atribui conclusão a partir da OS.

### ATD-07 · Regra de comparação

1. Ao salvar, validar permissões e versão do registro no servidor. Gravar apenas os campos permitidos. Comparar o conteúdo comercial resultante com a última emissão e o conteúdo operacional com a última liberação. Sem documento de referência, indicar preparação inicial ou rascunho existente, nunca “desatualizado”.
2. Comparar valores semânticos. Normalizar decimais, datas, espaços e opcionais conforme o domínio. Usar identidade estável por linha, incluindo itens semelhantes e linhas sem ativo. Identificar inclusões, exclusões e substituições. Não comparar PDFs, timestamps, IDs gerados novamente ou a posição visual de linhas sem significado para o documento.
3. Considerar apenas campos que alteram o conteúdo de cada documento ou o planejamento autorizado. Comparar dados congelados com a mesma regra de interpretação, inclusive em versões antigas. Alterações externas em cadastros não atualizam silenciosamente o pedido.
4. Calcular separadamente **conteúdo alterado**, **rascunho preparado**, **aguardando aceite**, **aceite pendente de aplicação** e **aguardando liberação**. Uma proposta nova já emitida pode coincidir com a ficha e continuar sem autorização. O mesmo vale para a OS preparada e ainda não liberada.
5. Recalcular ao abrir, salvar, emitir, decidir, aplicar, liberar, abandonar rascunho e reverter campos. Revalidar antes de qualquer ação crítica. Um indicador salvo em tela ou em cache jamais constitui autorização.

### Matriz de impacto

Considerar documentos já emitidos e OS liberada. Aplicar as linhas em conjunto quando uma edição modificar vários campos.

| Mudança | Proposta | OS | Comportamento |
|---|---|---|---|
| Preço, desconto, pagamento, validade ou texto exclusivamente comercial | Revisar | Preservar | A aprovação original continua restrita ao conteúdo original. Não criar nova revisão operacional por preço isolado. |
| Serviço, quantidade, inclusão ou retirada de item, classificação ou modalidade acordada | Revisar | Impactada | Exibir os dois impactos. Exigir novo aceite do escopo antes da aplicação à OS. |
| TAG, identificação ou faixa impressa em ambos | Revisar | Impactada | Comparar o que foi documentado. Identificar fisicamente um ativo de uma cotação genérica não muda automaticamente o acordo. |
| Instrução técnica compartilhada, responsabilidade impressa ou local acordado alterado | Revisar | Impactada | Conferir o escopo aceito e aplicar a revisão autorizada. |
| Responsável, previsões ou observação impressos na OS liberada | Preservar | Revisar | Exigir a autorização operacional aplicável. Prazo contratual é avaliado separadamente. |
| Responsável interno e previsão interna de entrega da ficha | Preservar | Preservar | Salvar em **Acompanhamento interno**. Registrar no histórico sem alterar a execução ou o planejamento impresso. |
| Anotação administrativa, anexo interno ou mudança de filtro sem reflexo documental | Preservar | Preservar | Registrar o evento pertinente, sem revisão artificial. |
| Recebimento, devolução, medição, resultado ou local efetivo divergente | Preservar | Preservar | Registrar o fato no fluxo próprio. Caso o plano precise ser corrigido, iniciar a revisão correspondente de forma explícita. |
| Retorno aos valores de referência antes da emissão | Recalcular | Recalcular | Retirar avisos sem diferença real. Preservar rascunhos existentes e indicar se precisam ser reconciliados ou descartados. |

Para valores que aparecem nos dois documentos com significados distintos, decidir pelo efeito efetivo. Por exemplo, “10 dias úteis” é um compromisso comercial e “01/01/2027” é uma previsão de operação. Alterar uma data não substitui a outra sem conferência.

### ATD-08 · Aviso persistente e comparação

Antes de gravar a primeira diferença em relação à proposta emitida ou ao planejamento liberado, mostrar os valores alterados e os documentos afetados. Pedir uma confirmação ao salvar. **Continuar editando** e Escape preservam a digitação. A confirmação vale apenas para os valores conferidos, a versão da ficha e as revisões de referência. Usar uma única confirmação para exclusão e impacto documental.

Acumular as edições posteriores na mesma pendência. Se o impacto comercial passar a alcançar a OS, solicitar nova confirmação. Reverter todos os campos aos valores de referência elimina a respectiva pendência de edição. A preparação da revisão continua explícita, com justificativa, sem emissão ou liberação automática.

Exibir o aviso abaixo do cabeçalho, inclusive ao retornar à ficha. Mostrar apenas os documentos e campos autorizados para aquele usuário.

> **A proposta precisa de revisão**  
> O valor do atendimento mudou. A proposta aprovada continua na revisão 00. A OS permanece liberada sem alteração.  
> **Ver alterações** · **Preparar revisão da proposta**

> **A mudança afeta a proposta e a OS**  
> O serviço foi alterado. A OS rev. 00 continua sendo a referência do escopo já liberado. O novo serviço aguarda aprovação do cliente.  
> **Ver alterações** · **Preparar revisão da proposta**

Em **Ver alterações**, agrupar por documento e item. Apresentar campo, valor de referência, valor salvo e ação necessária. Distinguir uma linha incluída de uma excluída. Mostrar o número da revisão comparada. Para o laboratório, omitir por completo dados financeiros e alterações exclusivamente comerciais.

| Ação | Efeito |
|---|---|
| Salvar alterações | Persiste o conteúdo em elaboração e calcula o impacto. Não emite, aprova, envia, libera ou substitui documentos. |
| Preparar revisão | Solicita a justificativa aplicável e reutiliza ou cria o rascunho elegível. Se já existe outro rascunho, mostrar diferenças e permitir retomar ou reconciliar. Nunca descartar trabalho automaticamente. |
| Preparar revisões | Quando a mudança exige aceite, iniciar pela proposta e sinalizar a OS pendente. Preparar somente o que estiver permitido naquele momento. Explicitar o que ficou pendente e por quê. |
| Emitir proposta | Formaliza a revisão conferida com PDF privado e dados congelados. A nova versão aguarda resposta própria. Mantém as anteriores consultáveis. |
| Registrar resposta do cliente | Confere revisão elegível, prazo, conteúdo, responsável, data e evidência. Recusa ou vencimento não autorizam novo serviço. |
| Aplicar aceite | Reutiliza a mesma OS. Compara o novo plano com o anteriormente aceito e prepara ou reaproveita a revisão operacional conforme as permissões e conflitos existentes. |
| Liberar OS ou revisão | Confere o plano, a autorização, a versão e os impedimentos atuais. A nova referência operacional entra em vigor somente após sucesso. |

**Proteção contra versão incorreta.** Se a ficha mudar depois de preparar uma revisão, identificar o rascunho divergente. Exigir conferência e atualização explícita antes de emitir ou liberar. Se a resposta do cliente se refere à proposta ainda vigente enquanto existe uma edição posterior em elaboração, mostrar o resumo exato do que está sendo aceito. Manter a elegibilidade atual do domínio e jamais estender o aceite aos dados novos.

### ATD-09 · Casos operacionais

- **Primeiro aceite.** Criar uma única OS em rascunho no fluxo SEND. Preservar a custódia e as evidências anteriores. Se o responsável ainda precisa completar o plano, apresentar a pendência no Atendimento.
- **Aceite posterior sem mudança de planejamento.** Vincular o aceite conforme a lógica existente. Manter a revisão operacional aplicável, sem duplicar OS.
- **Escopo diferente.** Se o aceite ainda não ocorreu, o item adicional não pode aparecer como executável. Após aceite, aproveitar as regras de preparação automática já autorizadas. Sem permissão ou com rascunho conflitante, indicar **Aplicação pendente** para o responsável. Não sobrescrever o rascunho.
- **Trabalho em curso.** Uma atividade já registrada conserva a referência da revisão usada. Aplicar as travas atuais diante de divergências reais. Não bloquear o restante da OS apenas porque existe uma edição comercial em elaboração.
- **Concluídos, cancelados e recusados.** Respeitar as restrições atuais. Uma edição não reabre OS encerrada, não reativa versão cancelada e não impede devolver ativo sob custódia. Preservar a decisão de reabertura pendente no PV-02.

## 5. Documentos, recebimento e execução

### ATD-10 · Documentos

Agrupar em **Em preparação**, **Emitidos ou liberados** e **Histórico de revisões**. Em cada registro exibir tipo, número, revisão, data, estado e ações permitidas. Identificar o que foi aprovado e o que está em uso na execução. Uma revisão aceita historicamente conserva essa informação mesmo quando outra está em negociação.

- **Proposta.** Manter a prévia identificada, a emissão manual, o PDF original, modelos, hash, validade, registros de resposta e envios. Os dados impressos pertencem à revisão. Um link anterior nunca passa a exibir uma revisão diferente. Preparar rascunho não revoga por si só o link válido.
- **OS.** Mostrar o planejamento congelado, autorizações, condições técnicas aplicadas, instrumentos, local, responsáveis e instruções, sem preços. Se já existir arquivo oficial, consultar os bytes originais. Se a versão encontrada registrar somente o planejamento congelado, implementar a saída privada de OS para novas liberações a partir da revisão exata e de modelo versionado. Não apresentar uma impressão reconstruída como original histórico. Identificar registros antigos sem arquivo como **Consulta da revisão**.
- **Arquivos e falhas.** Reusar o armazenamento privado e controles de integridade. Se a geração do arquivo falhar, indicar o estado real, conservar a última versão válida e permitir recuperação idempotente a partir da mesma entrada congelada. Não emitir outro número, repetir aceite, reenviar mensagem ou substituir arquivo íntegro. A disponibilidade do arquivo e a autorização operacional devem ser distinguíveis.
- **Modelos.** Os exemplos FM-COM-001 e FM-COM-002 orientam conteúdo e identificação. A reprodução gráfica integral dos formulários, assinaturas e marcas de acreditação depende da homologação documental. Não fixar dados da SEND, acreditações ou prazos para todas as empresas.
- **Outros documentos.** Expor comprovantes, certificados e laudos já disponíveis por vínculo e permissão. Manter os fluxos especializados e as identidades próprias. Não criar acesso público à OS nem ampliar o acesso público a certificados.

### ATD-11 · Custódia e execução

**Navegação aprovada em 22/12/2026.** Com a ficha ativa, receber, conferir, liberar e devolver exclusivamente em **Recebimentos e devoluções**. A origem vem do atendimento autorizado. A OS e a execução apontam para a mesma área. A lista independente de recebimentos permanece disponível apenas no fluxo anterior. O indicador de documentação em **Fluxo** leva a **Certificados** na própria ficha. A central global de certificados mantém pesquisa, filas e histórico de vários atendimentos.

Antes da aprovação, registrar o recebimento por ativo na solicitação salva ou pela origem de recebimento já permitida para proposta direta. Depois, consultar os mesmos eventos pela OS e pelo atendimento. Não duplicar eventos, arquivos ou itens com a troca de etapa. A colocação de um número compartilhado não libera movimentações.

Uma linha com quantidade dois pode representar dois instrumentos físicos. Cada entrada, devolução, execução e certificado deve preservar a identidade individual aplicável. Para trabalho em campo, respeitar a dispensa de recebimento físico. A troca de local planejado não movimenta o cadastro do equipamento.

Na aba Execução, preservar a autorização do técnico, as divergências, a destinação de cada item, o encerramento e a certificação individual. Uma pendência em um instrumento não impede automaticamente todo o atendimento.

## 6. Permissões, privacidade e histórico

A visibilidade da ficha decorre das ações e dos registros que o usuário já pode acessar. Um operador autorizado apenas para execução precisa encontrar sua OS sem receber acesso à negociação. Não exigir acesso comercial para abrir a área operacional. Não conceder acesso à ficha inteira pela simples presença de uma permissão.

| Responsabilidade | Verificações a reaproveitar |
|---|---|
| Consultar e registrar pedidos | `customer_requests.view`, `customer_requests.manage`, políticas do registro e etapa |
| Elaborar e emitir proposta | `customer_requests.convert` quando aplicável, `proposals.manage` e políticas de preço e emissão |
| Registrar decisão, enviar e consultar envios | `proposals.record_decision`, `proposals.share`, `proposals.delivery_history`, cada qual em sua ação |
| Planejar, atribuir, liberar, revisar, reconciliar e concluir OS | `work_orders.manage`, `work_orders.assign`, `work_orders.release`, `work_orders.revise`, `work_orders.reconcile`, `work_orders.close` |
| Custódia, execução e certificação | `asset_custody.record`, `executions.record`, ações `certificates.*` e autorizações técnicas específicas |

A tabela identifica pontos de verificação. Conferir as Policies, Gates, permissões complementares e regras efetivas da versão local. Preservar perfis personalizados, concessões e revogações existentes. Atualizar os rótulos de tela sem invalidar as chaves gravadas.

- Projetar no servidor só o conteúdo permitido. Sem acesso comercial, omitir preços sugeridos ou negociados, descontos, totais, diferenças financeiras, PDFs, históricos de envio e links comerciais, inclusive em HTML, estado Livewire, respostas de rede, busca e mensagens de erro.
- Uma edição operacional parcial preserva valores a que o usuário não tem acesso. Rejeitar campos forjados. Revalidar permissão em cada ação e download, inclusive após revogação durante uma sessão.
- Resolver empresa pelo contexto autenticado. Validar cliente, pedido, equipamento, documento, revisão e arquivo no servidor. Manter isolamento nas consultas, índices, relacionamentos, filas, armazenamento, cache e portal.
- Registrar autor, data, origem, ação, versão de referência e motivo quando aplicável. Usar projeção restrita no histórico comercial. Auditoria geral sem tokens, credenciais ou conteúdo financeiro indevido.

## 7. Estratégia de implementação em Laravel e Filament

### 7.1 Identidade e fonte dos dados

Análise de referência em [sampaiofree/send · 276db8f](https://github.com/sampaiofree/send/tree/276db8fc552f195843ef698326355d0af7e6946b). Conferir diferenças locais antes de implementar. A nomenclatura abaixo é sugestão técnica. As garantias funcionais e de integridade são critérios de aceite.

**Identidade.** Uma entidade como `ServiceCase` pode reunir empresa, cliente, número, responsável, origem, versão de edição e referências aos registros existentes. Manter uma identidade por pedido e uma associação inequívoca para cada solicitação, proposta e OS do fluxo novo. Uma proposta ou OS direta pode existir sem uma solicitação de origem. Não introduzir vínculos obrigatórios artificiais.

**Dados de trabalho.** Antes da conversão, aproveitar a solicitação editável. Depois, manter a solicitação convertida como registro de origem. Reutilizar os rascunhos válidos das áreas comercial e operacional. Quando a edição do atendimento ainda não puder constituir revisão documental, persistir os dados pendentes de forma estruturada e versionada, com referência à base e identidade estável de item. A edição deve sobreviver ao fechamento da tela. Definir explicitamente o dono de cada campo em cada fase.

| Informação | Fonte para edição ou consulta |
|---|---|
| Dados compartilhados do pedido | Uma única representação de trabalho por campo. Os formulários leem e gravam pelo mesmo serviço de aplicação. |
| Valores comerciais | Área comercial autorizada. O planejamento operacional recebe apenas os dados técnicos pertinentes. |
| Condições propostas e planejamento autorizado | Revisões comerciais emitidas, aceite aplicado e revisões operacionais liberadas. Permanecem independentes das alterações em elaboração. |
| Ativos, custódia, execução e certificação | Entidades de domínio existentes, consultadas pelo vínculo. Não duplicar fatos dentro da ficha. |

Evitar três cópias editáveis concorrentes e sincronização bidirecional por eventos de tela. Ao transformar dados de trabalho em rascunho formal, registrar a versão de origem. Uma alteração posterior exige reconferência. Uma etapa encerrada não pode ser reaberta removendo o bloqueio do modelo.

### 7.2 Pontos de integração verificados

| Componente existente | Diretriz |
|---|---|
| `CustomerRequest`, `ManageCustomerRequests` e `ConvertCustomerRequest` | Preservar o bloqueio de registros convertidos, vinculados e cancelados. Reutilizar registro de demanda, itens, preço autorizado e conversão sem criar uma segunda proposta. |
| `CustomerRequestResource`, `ProposalResource` e `WorkOrderResource` | Extrair campos e ações reutilizáveis para a ficha. Manter rotas de compatibilidade autorizadas. Remover a edição paralela após a transição. |
| `DocumentNumberAllocator`, `DocumentType` e `DocumentNumber` | Adaptar a alocação tipada e a configuração da empresa. Preservar a unicidade por tipo e as restrições de chaves estrangeiras. Revisar também todas as rotas alternativas de emissão. |
| `SaveProposalDraft`, `CreateProposalRevision`, `IssueProposalRevision` e `ProposalSnapshot` | Manter regras de cálculo, validação, prévia, conteúdo congelado, PDF e integridade. |
| `RecordProposalDecision` e `CreateWorkOrderFromProposal` | Manter a primeira criação idempotente e o tratamento dos aceites seguintes na mesma OS. |
| `ProposalOperationalPlan`, `ApplyCommercialAcceptance` e `CommercialReleaseGuard` | Reaproveitar os critérios de equivalência de plano, os controles de aplicação e de liberação. O comparador visual não substitui essas verificações. |
| `ManageWorkOrderRevisions`, `ReleaseWorkOrder` e `ReleaseWorkOrderRevision` | Manter referências, justificativa, conteúdo conferido, snapshot, histórico e autorizações. |
| `ShareProposal`, `SendProposal` e controle de arquivos privados | Preservar políticas, integridade do arquivo, validade e vínculo com a revisão correta. |

**Atenção à numeração.** Hoje `DocumentType` distingue proposta e OS, e `document_numbers` tem unicidade composta por empresa, tipo e número normalizado. Apenas trocar o texto da tela deixaria PDFs, consultas e validações inconsistentes. Uma alternativa é manter o identificador do atendimento em registro próprio e criar associações documentais tipadas com o número herdado, a origem e a referência ao atendimento. Verificar restrições de tipo, fonte, sequência, reserva e contador existentes antes da migration. Não relaxar garantias globais para acomodar o novo fluxo.

### 7.3 Concorrência e execução segura

- Escrever regras críticas nas Actions e serviços do domínio. Componentes Filament e Livewire coordenam a interação. Usar carregamento por aba e consultas paginadas sem N+1.
- Usar versão esperada do atendimento e das revisões envolvidas. Em conflito, preservar a edição local, exibir o que mudou e solicitar reconferência. Nunca permitir que o último salvamento apague silenciosamente o anterior.
- Garantir transações curtas, ordem consistente de travas e idempotência de criação, emissão, aceite, aplicação e liberação. Fazer o processamento pesado fora das travas e confirmar versão e autoridade no momento da gravação final. Disparar jobs após commit.
- Garantir unicidade de vínculos por empresa e registro de origem, FKs compostas por empresa e cliente quando aplicável, índices de consulta e trilha de auditoria. Não confiar em número digitado como chave de autorização.

## 8. Migração e compatibilidade

A migração é aditiva e reexecutável. Usar primeiro uma cópia autorizada ou dados fictícios representativos. Produzir relatório de simulação, sem alterar a base real. Registrar contagens por empresa, colisões, vínculos incompletos e exceções.

| Situação encontrada | Tratamento |
|---|---|
| Solicitação sem conversão | Criar a identidade do atendimento sem gerar proposta, OS ou resposta do cliente. |
| Solicitação convertida, proposta e OS relacionadas | Agrupar pelos vínculos atuais. Conservar identificadores, datas, responsáveis e todos os registros descendentes. |
| Proposta direta ou OS direta válida | Vincular a atendimento próprio ou ao encadeamento comprovado. Não fabricar aceite nem solicitação retroativa. |
| Números antigos iguais e sem conflito | Reaproveitar a referência compatível quando o vínculo já estiver comprovado. |
| Números antigos diferentes | Manter os dois números originais como referências pesquisáveis. Atribuir identidade de atendimento inequívoca. Revisões dos documentos antigos conservam seus números históricos. |
| Rascunhos sem número e reservas pendentes | Preservar o conteúdo e reconciliar a reserva pelo vínculo real antes da ativação. Não consumir um segundo número em repetição. |
| Colisão, vínculo cruzado ou ambíguo | Isolar a exceção, manter o acesso legado autorizado e apresentar para conferência. Não unir por coincidência de número, data, cliente ou TAG. |

**Sequência de transição**

1. Mapear os vínculos e as referências externas, incluindo notificações, filtros, favoritos e URLs de documentos. Registrar totais e integridade dos arquivos antes da mudança.
2. Adicionar a estrutura em separado e executar a associação em lotes idempotentes. Conferir proposta direta com recebimento, OS legada vinculada, registros cancelados e itens parcialmente executados.
3. Validar integridade e equivalência de acesso. Ativar a nova navegação em homologação após comprovar a cobertura dos caminhos anteriores. Manter rotas privadas de compatibilidade com o mesmo controle de acesso.
4. Para reversão, desativar a nova entrada e manter os dados adicionados. Se o caminho legado puder sobrescrever dados novos ou gerar números incompatíveis, deixá-lo em consulta para os registros afetados e corrigir o problema antes de reabrir a escrita. Não desfazer emissões ou apagar eventos.

**Critério de corte.** Nenhuma associação indevida, nenhum arquivo histórico alterado, nenhum documento órfão, nenhuma perda de autorização ou de acesso legítimo e nenhuma duplicação de pedido. Conflitos que afetem uma empresa impedem a ativação daquela empresa até a conciliação.

## 9. Homologação funcional

Usar dados fictícios em pelo menos duas empresas. Os exemplos abaixo reproduzem padrões dos pares documentais recebidos, sem depender de dados reais.

- **14757 · Ensaio RBLE.** Uma válvula, preço inicial de R$ 120,00, instrução específica ao laboratório. Cenário principal da tela aprovada.
- **14756 · Calibração RBC.** Um manômetro identificado. Verificar planejamento, serviço, classificação, informações impressas e ausência de valores na OS.
- **14744 · Rastreável.** Dois paquímetros em uma linha comercial a R$ 60,00 cada. Verificar total de R$ 120,00 e a individualização dos dois ativos no recebimento e na execução.

### Roteiro prioritário para o responsável pelo produto

| Passo | Ação | Resultado observável |
|---|---|---|
| 1 | Abrir o atendimento 14757 com proposta aprovada e OS liberada na revisão 00 | Uma ficha com as cinco áreas originais, Itens, Proposta e Ordem de serviço conforme acesso, com um único número. Consultar ambos os documentos. |
| 2 | Alterar o preço de R$ 120,00 para R$ 150,00 e salvar | Somente a proposta exige revisão. O aceite anterior continua em R$ 120,00. A OS rev. 00 permanece liberada. |
| 3 | Preparar, emitir e registrar o aceite da proposta rev. 01 | A proposta rev. 01 passa a valer por R$ 150,00. Continua existindo uma OS, ainda na revisão 00. |
| 4 | Acrescentar uma manutenção como item separado e salvar | A comparação mostra impacto nos dois documentos. O novo serviço não pode ser executado. A manutenção não herda automaticamente a acreditação do ensaio. |
| 5 | Emitir a proposta rev. 02 e registrar o aceite | O sistema mantém a mesma OS e prepara ou sinaliza a aplicação necessária. A OS liberada ainda é a 00. |
| 6 | Conferir e liberar a revisão operacional 01 | A execução passa a usar a OS rev. 01. Os registros anteriores continuam vinculados à OS rev. 00. |
| 7 | Consultar Documentos e Histórico com perfil comercial e depois com perfil de laboratório | O comercial autorizado vê a cadeia completa. O laboratório consulta o plano permitido sem documentos, preços ou detalhes financeiros restritos. |

### Critérios adicionais de aceite e regressão

| ID | Verificação | Resultado exigido |
|---|---|---|
| CA-ATD-01 | Duas criações simultâneas e repetição da mesma requisição | Pedidos distintos têm números distintos. Repetição retorna o mesmo atendimento. |
| CA-ATD-02 | Pedido somente em texto, cotação por tipo, cadastro rápido e proposta direta | Caminhos válidos continuam possíveis sem etapas artificiais. |
| CA-ATD-03 | Salvar, reabrir, recolher e corrigir erro dentro de bloco fechado | Valores mantidos, erro visível e uma única confirmação ao sair com edição pendente. |
| CA-ATD-04 | Tentar criar OS antes do aceite na SEND e testar empresa que admite OS direta | Primeira operação bloqueada. Segunda respeita autorização, justificativa e regras existentes. |
| CA-ATD-05 | Receber dois ativos antes do aceite e devolver um após recusa | Custódia individual, sem duplicação ou retenção indevida. Nenhuma execução autorizada pelo recebimento. |
| CA-ATD-06 | Alterar somente nota interna impressa na OS, depois somente texto administrativo sem reflexo | Primeiro caso afeta apenas a OS. Segundo não exige revisão. |
| CA-ATD-07 | Alterar e reverter antes de emitir, com e sem rascunho prévio | Aviso corresponde à diferença real. Rascunho alheio preservado. |
| CA-ATD-08 | Aceitar versão válida com uma edição mais recente ainda em preparo | Somente o conteúdo emitido recebe o aceite. O conteúdo em preparo continua pendente. |
| CA-ATD-09 | Repetir aceite, receber novo aceite com conflito e tentar liberar plano sem autorização | Uma OS por proposta. Conflito visível e liberação indevida bloqueada. |
| CA-ATD-10 | Modificar cadastro mestre, consultar PDF anterior e abrir link já enviado | Arquivo original íntegro. A regra de elegibilidade do link continua válida. Nenhum envio automático. |
| CA-ATD-11 | Editar o mesmo atendimento em duas sessões e revogar permissão durante a edição | Sem perda silenciosa de dados. Ação sem permissão recusada no servidor. |
| CA-ATD-12 | Consultar pelo perfil de laboratório em HTML, Livewire, filtros, histórico, links e downloads | Sem exposição de valores, proposta ou conteúdo comercial restrito. |
| CA-ATD-13 | Trocar IDs de empresa, cliente, equipamento, revisão e arquivo | Operação negada sem vazamento de dados, inclusive por rotas antigas. |
| CA-ATD-14 | Alterar o plano com serviços em curso e certificado publicado | Preservar execução e certificado anteriores. A alteração não publica, invalida ou cancela certificados. |
| CA-ATD-15 | Simular erro de geração de PDF e repetir a operação | Mesmo número e conteúdo autorizado, sem duplicidade e sem arquivo corrompido disponível. |
| CA-ATD-16 | Repetir migração, conferir números distintos, colisões, reservas e virada de ano | Mesmos vínculos, sem renumeração histórica ou reutilização. |
| CA-ATD-17 | Navegar por celular, tablet, desktop e teclado | Cabeçalho utilizável, abas acessíveis, tabela adaptada, foco e mensagens preservados. |
| CA-ATD-18 | Testar busca, paginação, filtros e retorno de telas técnicas | Um resultado por pedido, contexto recuperado e consultas sem crescimento por linha. |
| CA-ATD-19 | Ensaio RBLE, calibração RBC e rastreável | Cada item conserva classificação, modelo aplicável, local e observações. OS sem preços. |
| CA-ATD-20 | Alterar escopo de uma proposta ainda sem emissão ou de OS só em rascunho | Reaproveitar o rascunho cabível sem criar revisão fictícia ou alerta de documento emitido. |

## 10. Plano incremental para implementação

As etapas representam entregas verificáveis. Manter uma única experiência para o usuário final. Não disponibilizar duas superfícies concorrentes de edição durante a transição.

| Etapa | Entrega | Evidência para concluir |
|---|---|---|
| DEV-ATD-00 | Inventário do estado local, regras substituídas, rotas, perfis, formulários, arquivos, numeração, dados legados e testes de referência | Mapa de impacto, diferenças em relação a este PRD, simulação do vínculo e estratégia de retorno. Sem alteração de dados reais. |
| DEV-ATD-01 | Identidade, vínculos, configuração e número compartilhado com compatibilidade histórica | Testes MySQL de unicidade, concorrência, repetição, mudança de período e migração. |
| DEV-ATD-02 | Lista e ficha com navegação lateral e folhas de proposta e OS, consulta por perfil e acesso a revisões históricas | Comparativo de cobertura, autorização e navegação em homologação. |
| DEV-ATD-03 | Edição progressiva, tabela de itens, integração com rascunhos e comparação por documento | Casos de preço, serviço, nota interna, reversão e edição concorrente. |
| DEV-ATD-04 | Emissão, aceite, incorporação à OS, liberação, arquivos, links e histórico | Roteiro prioritário completo e comparação de conteúdo por revisão. |
| DEV-ATD-05 | Custódia, execução, certificados, atalhos, rotas antigas e transição do menu | Testes de compatibilidade, privacidade e regressão. Conferência visual final. |

### Definição de concluído

- Executar em ambiente isolado a suíte MySQL pertinente e a regressão do projeto, Laravel Pint e build do frontend. Respeitar o ambiente, os scripts e as versões locais prescritos. Não usar `migrate:fresh`, `db:wipe` ou base real para testes.
- Registrar em `docs/evidencias/DEV-ATD/` as etapas, migrations, impacto, inventário, testes, resultados reais, falhas conhecidas e capturas com dados fictícios. Incluir telas em 1366 × 768, 390 × 844 e uma largura de tablet, além dos comparativos antes e depois das revisões.
- Conferir as permissões do laboratório nas respostas de rede e o acesso do comercial aos documentos. Validar a integridade histórica por contagens, relações e hashes onde disponíveis.
- Atualizar `PRD_1.md`, `BRD_2.md`, `Modelagem_Banco_Dados_MVP.md`, `Arquitetura_Laravel_MVP.md`, `Mapa_Telas_Navegacao_MVP.md` e `Planejamento_Desenvolvimento_MVP.md`. Reconciliar a orientação de navegação no `AGENTS.md` mantendo as demais salvaguardas.
- Informar o que foi executado, o que ficou pendente, como reproduzir o teste prioritário e quais decisões ainda dependem da SEND. A entrega para homologação não equivale a autorização de implantação.

## 11. Referências de produto

- Aprovação do conceito de Atendimento, das cinco abas e dos seis blocos, seguida da aprovação da refatoração incremental em 21/12/2026. A seção 2 descreve a tela e os estados necessários sem depender do protótipo.
- Pares de proposta e OS enviados pela SEND em 21/12/2026, referências JUNTU 14757, TECNOCRYO 14756 e CPL 14744. Os três pares têm numeração comum. A condição geral de revisão por necessidade de manutenção fundamenta o teste de mudança de escopo.
- Diretrizes de UX 2.1 e 2.2, edição em tabela, envio manual de propostas DEV-INT-02 e requisitos do repositório indicados nas seções 1 e 7.

