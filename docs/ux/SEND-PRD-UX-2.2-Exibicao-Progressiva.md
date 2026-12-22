# SEND • PRD complementar UX 2.2
## Exibição progressiva nos cadastros

**20 de dezembro de 2026 · Diretriz aprovada · Implementação exclusiva de front-end**

| Decisão | Especificação |
| --- | --- |
| Objetivo | Mostrar primeiro o que o usuário precisa decidir agora. Revelar os blocos seguintes no mesmo formulário à medida que o contexto estiver disponível. |
| Abrangência | Cadastros novos, inclusive atalhos e formulários laterais com mais de um bloco. Edições e rascunhos retomados têm tratamento próprio. |
| Referência | PRD UX 2.1 e implementação corrente do SEND. Base consultada na main em 20/12/2026, revisão `9c427ad`. A implementação local da UX 2.1 pode estar mais adiantada. |
| Entrega | Mudança visual reaproveitável, com evidências de uso no navegador e testes de regressão. Nenhuma alteração de backend ou de regra de negócio. |

### Instrução para o Codex

> Aplique este complemento sobre o estado atual do SEND. Leia o AGENTS.md, o PRD UX 2.1 e as alterações locais em andamento. Preserve o trabalho existente. Use Nova solicitação como primeira referência de implementação e aplique o mesmo comportamento aos demais cadastros descritos. O usuário deve poder seguir qualquer caminho já permitido, inclusive atalhos, rascunhos e cadastro individual de equipamentos. Verifique no navegador os caminhos completos e os erros. Não publique, faça push ou deploy sem autorização.

### Como este documento complementa a UX 2.1

A UX 2.1 protegeu a página **Nova solicitação**. A UX 2.2 autoriza especificamente mudar **quando os blocos dessa página aparecem**. Preservar layout aprovado, componentes, textos úteis, rotas, campos, ações e comportamento de gravação. A comparação de regressão UX21-01 passa a considerar essa única diferença intencional. Na proposta, verificar a posição de serviço e modalidade prevista na UX 2.1 assim que o cliente estiver definido.

O restante da UX 2.1 continua válido. Não restaurar arquivos de versões antigas nem recomeçar a reformulação visual. Caso ambas as entregas estejam em andamento, integrar as alterações nos componentes atuais sem sobrescrever trabalho concorrente.

## 1. Experiência esperada em Nova solicitação

A tabela descreve **Nova solicitação** nas empresas com navegação anterior. No [Atendimento centralizado](../SEND-PRD-Atendimento-Centralizado-v1.0.md#atd-02--abertura-e-edição-da-ficha), a seleção do cliente revela os campos do cliente e do atendimento diretamente. O primeiro item é incluído na aba **Itens** após salvar o rascunho.

O atendente abre uma solicitação nova e vê o seletor de cliente e o atalho **Novo cliente**, quando autorizado. Após selecionar o cliente, já pode registrar o pedido. Não há botões de avançar, passos numerados ou troca de página.

| Momento | O que o atendente vê | Condição exata |
| --- | --- | --- |
| Abertura sem cliente | Título, cliente, busca, cadastro rápido permitido e ações existentes do formulário. Uma orientação curta pode dizer “Selecione o cliente para informar os itens.” | A busca digitada ainda não é uma seleção. O item vazio inicial e a quantidade padrão 1 não liberam blocos. |
| Cliente selecionado | Cliente continua acessível. Surgem o primeiro item, “O que o cliente pediu?”, quantidade e os acessos a Serviço e Equipamento. Contato, local, prazo e observações ficam recolhidos se vazios. | Cliente efetivamente selecionado, trazido por contexto válido ou retornado pelo cadastro rápido com “Salvar e selecionar”. |
| Pedido identificado | Os complementos do item, como Instruções do serviço, tornam-se visíveis de forma compacta. Manter acesso a “Adicionar item” e às ações de salvar e cancelar. | Descrição com conteúdo após ignorar espaços nas extremidades **ou** serviço selecionado. Se o usuário abrir Equipamento antes, revelar de imediato os controles aplicáveis ao equipamento. |
| Segundo item em diante | A nova linha começa no bloco de pedido, com o cliente já escolhido. Cada linha tem sua própria expansão e conserva seus valores. | Acionamento do comando atual de adicionar item. Não exigir o preenchimento da linha anterior se o sistema já permite adicionar outra. |
| Rascunho retomado | Exibir os itens e dados recuperados. Dar acesso direto a blocos em branco, avisos e pendências. | Nenhuma seleção ou digitação precisa ser repetida para liberar conteúdo. |

**Dois caminhos com o mesmo valor.** Quem já conhece o serviço pode selecioná-lo sem digitar descrição. Quem só conhece o relato do cliente pode informar o texto sem selecionar serviço. O equipamento pode ser escolhido antes da definição do serviço. Manter a validação condicional atual e a quantidade já determinada pelo sistema.

**Exemplo de uso.** O atendente seleciona “Oficina Central”. Informa “Calibrar três manômetros” e mantém a quantidade conforme o pedido. Pode salvar pelo fluxo atual sem abrir instruções opcionais. Em outro item, pode escolher um serviço diretamente. Digitar “três” no texto não preenche quantidade, não cadastra equipamentos e não registra recebimento.

## 2. Regras comuns de interação

### 2.1 Revelar sem interromper

- **Seletores.** Revelar o próximo bloco quando uma opção válida for efetivamente escolhida. Em pesquisa remota, aguardar a seleção confirmada. Cancelar uma pesquisa, digitar parte do nome ou realçar uma opção com as setas não equivale a escolher.
- **Texto livre.** Usar o primeiro conteúdo significativo, incluindo texto colado. Para evitar movimento durante a digitação, admitir uma pausa local de cerca de 300 ms, com exibição imediata ao sair do campo. Não esperar um mínimo arbitrário de caracteres, validar novamente ou requisitar o servidor por tecla. Ignorar espaços apenas para decidir a apresentação.
- **Clique ou toque.** Abrir diretamente um grupo opcional já permitido deve mostrar seus controles, sem exigir o preenchimento de outro opcional. Manter um caminho explícito para alternativas válidas que o produto já oferece.
- **Continuidade.** Inserir o conteúdo abaixo do campo de origem. Manter foco, cursor, texto em composição, teclado no celular e posição de leitura. Não rolar automaticamente, fechar o bloco anterior, abrir todos os opcionais ou deslocar o alvo de um clique.
- **Ações.** Manter disponíveis desde o início as ações que o fluxo atual oferece, inclusive salvar rascunho, cancelar e voltar. Não introduzir bloqueios de envio, confirmações ou gravações automáticas. O formulário continua usando as validações atuais.
- **Estado visual.** Uma vez revelado um bloco, não fazê-lo desaparecer ao apagar uma letra ou corrigir o dado anterior. O usuário pode recolher explicitamente os complementos. Se houver conteúdo, mostrar um resumo ou indicador discreto. Um bloco revelado não significa que foi validado ou concluído.

### 2.2 Quando iniciar com blocos visíveis

| Situação | Comportamento |
| --- | --- |
| Cadastro novo vazio | Mostrar o primeiro grupo útil. Se vários campos são alternativas de entrada, oferecê-los juntos. |
| Cliente, serviço, tipo ou origem válidos recebidos do fluxo anterior | Reconhecer o contexto na primeira renderização e abrir o próximo grupo aplicável. Exibir o contexto já escolhido mesmo se for somente leitura. |
| Valor padrão que resolve uma decisão | Se o sistema já selecionou pessoa jurídica ou o único tipo compatível, mostrar imediatamente os campos correspondentes. Não forçar novo clique. |
| Valores auxiliares automáticos | Data de hoje, quantidade 1, desconto zero, identificadores técnicos, linha vazia e opção inicial de origem não provam que o usuário escolheu o cliente, o serviço ou a OS. |
| Edição, revisão ou retomada | Não impor a sequência de criação. Mostrar os grupos aplicáveis e abrir os que contêm dados, erros ou decisões pendentes. Opcionais vazios continuam acessíveis e podem iniciar recolhidos. |
| Registro importado ou convertido | Preservar o conteúdo pré-carregado e indicações de origem. Não exigir nova confirmação visual de dados já vinculados. |
| Formulário curto com um único grupo útil | Exibir diretamente. Manter o fluxo enxuto e evitar uma etapa artificial. |

Em edição, zero e falso explícito podem ser informações relevantes. Distinguir ausência de valor de valor persistido. Em criação, considerar os campos que indicam uma decisão real, sem inferir progresso pela simples existência de qualquer dado.

### 2.3 Trocas, correções e validação

A aplicação atual define quais valores dependentes ficam disponíveis, são substituídos ou são limpos ao trocar cliente, origem, tipo ou serviço. Executar somente essas reações existentes. A camada visual nunca limpa valores, restaura vínculos antigos ou exibe opções incompatíveis. Se o contexto deixar de ser válido, preservar o espaço de trabalho já aberto e respeitar os estados de indisponibilidade que o sistema usa hoje.

**Ordem de prioridade da interface**

1. Aplicar permissões e regras de aplicabilidade já existentes. Nenhuma expansão libera um campo não autorizado.
2. Mostrar imediatamente alertas críticos, confirmações necessárias e erros nos campos aplicáveis, inclusive os retornados pelo servidor.
3. Expor dados recuperados e blocos previamente revelados que continuam aplicáveis.
4. Usar a sequência progressiva apenas para o conteúdo restante.

Ao enviar com erro, abrir todos os grupos ancestrais necessários, inclusive o item correto de um repetidor. Após a atualização visual, levar o foco ao primeiro campo inválido acessível. Se o erro não pertencer a um campo visível autorizado, usar o aviso geral existente. A pessoa precisa conseguir corrigir sem perder os demais dados. Um campo obrigatório que o navegador tente focar não pode permanecer invisível.

## 3. Aplicação por cadastro

As sequências abaixo organizam a leitura. Cada uma vale apenas para campos, ações e cenários já existentes no projeto. Não instituem requisitos de gravação.

| Cadastro | Primeiro grupo | Quando revelar os demais | Proteção específica |
| --- | --- | --- | --- |
| Cliente, inclusive cadastro rápido | Tipo de pessoa e identificação correspondente. Se PJ já vier marcado, mostrar Razão social e CNPJ na abertura. | Com nome ou razão social preenchidos, apresentar e-mail, telefones e acessos aos dados adicionais do formulário atual. | CPF/CNPJ, telefone e endereço opcionais não travam avanço. Preservar múltiplos telefones, máscaras e campos legados. |
| Contato ou unidade do cliente | Nome do contato ou tipo e nome do local. | Ao identificar a pessoa ou o local, oferecer complementos. Ao escolher embarcação, exibir imediatamente os dados específicos já previstos. | Manter tipo, nome da embarcação, IMO, setor e campos condicionais conforme as regras existentes. |
| Equipamento individual | Cliente ou contexto de cliente já definido. | Cliente selecionado revela tipo. Tipo escolhido ou resolvido pelo sistema revela identificação, situação, nome, TAG, série e complementos aplicáveis. | Mostrar geração de código, duplicidades e confirmações necessárias. Não obrigar nome, TAG ou série para acessar a gravação se hoje forem opcionais. Especificações permanecem separadas. |
| Solicitação | Cliente e atalho autorizado. | Conforme a seção 1. Identificar o pedido por texto **ou** serviço. | Equipamento e cadastro rápido disponíveis sem exigir serviço quando já permitido. Anexos seguem a regra atual. |
| Proposta | Cliente ou solicitação de origem preenchida. | Cliente definido revela datas, contato/local opcional, itens, serviço e modalidade. Serviço selecionado revela campos aplicáveis do item e valores autorizados. Exibir o resumo quando aplicável e os acessos às condições existentes. | Não exigir modalidade manual antes de mostrar valores se o serviço já a definiu. Preservar cotação por tipo, seleção individual e serviço sem equipamento. Não bloquear dados comerciais já acessíveis. |
| OS direta quando autorizada | Cliente, avisos e informações de origem exigidas. | Cliente definido revela responsável, origem, planejamento e itens. Serviço escolhido revela dados aplicáveis da linha. | OS originada de proposta ou revisão abre com todo o contexto atual. Não criar opção de OS direta. Alertas de liberação e divergências ficam visíveis. |
| Recebimento | Origem permitida e seleção da solicitação ou OS aplicável. | Origem concreta selecionada revela equipamentos e cadastro rápido. A primeira seleção individual revela os dados da movimentação, observação e evidência. | O seletor múltiplo permanece disponível. Se a origem vier definida, iniciar na seleção individual. Não transformar o recebimento em conferência ou liberação. |
| Execução técnica | Serviço planejado ou contexto real já disponível e as alternativas autorizadas. | Com o contexto definido, apresentar equipamento quando aplicável, local, responsável, datas e situação. Expor imediatamente motivos e campos que a situação tornar necessários. | Não exigir recebimento físico em campo ou equipamento onde o serviço não o exigir. Preservar caminhos de interrupção, não realização e divergência. |
| Certificados e laudos | Seleção atual de execução elegível, quando necessária. | Se já houver execução vinculada, mostrar o contexto. Criar o rascunho somente pela ação atual. No editor, oferecer grupos técnicos e documentais aplicáveis. | O seletor inicial já tem um único campo. Não adicionar etapa. Preservar fluxo de importação, revisão, conferência, aprovação, publicação e avisos. |
| Serviço, tipo de equipamento e campos técnicos | Nome e identificação básica. | Com o nome preenchido, mostrar categoria e configurações aplicáveis. Ao escolher compatibilidade ou tipo de campo, revelar opções, unidade e limites já previstos. | Padrões e parâmetros que afetam a operação precisam estar acessíveis antes de salvar. Não ocultar exigências técnicas ou comerciais ativas. |

**Cadastros laterais.** O painel filho mantém seu próprio estado visual. “Salvar e selecionar” deve revelar o bloco correspondente no formulário de origem quando a seleção retornar. Cancelar o painel não pode avançar o formulário pai. Preservar o aviso existente de que o registro criado permanece cadastrado mesmo com descarte posterior do documento de origem.

**Fora do escopo.** Listagens, filtros, painel inicial, consultas, portal, páginas de administração e segurança, auditoria, preferências da empresa, aprovação e publicação não recebem uma sequência de etapas. Formulários de cadastro em recursos compartilhados devem ser limitados ao contexto previsto acima. Não criar configuração por empresa ou por usuário.

## 4. Cenário obrigatório da Centi

Uma empresa entrega três manômetros. Dois já estão cadastrados e o terceiro precisa de identificação interna.

1. O atendente escolhe a solicitação ou OS permitida. Se chegou pelo registro de origem, a seleção de equipamentos já aparece.
2. Seleciona o primeiro manômetro. Os campos da movimentação aparecem abaixo, com o seletor ainda disponível para o segundo.
3. Abre o cadastro individual do terceiro no atalho existente, salva e retorna ao recebimento. O suporte à seleção atual e os dois itens anteriores são preservados.
4. Confere os três registros pelos respectivos códigos. A observação e o anexo em comum ficam explicados antes da confirmação.
5. Usa a ação atual de registrar recebimento. Cada equipamento preserva sua identificação e histórico.

**Critério obrigatório.** Três equipamentos físicos correspondem a três cadastros individuais, mesmo em um lote. Uma quantidade informada na solicitação ou na proposta não identifica equipamentos, não gera cadastros e não autoriza uma movimentação.

## 5. Orientação técnica para o Codex

### Fronteira de implementação

- Permitir apenas alterações de apresentação em Blade, CSS, componentes de UI, estado local de interação e definição visual dos formulários Filament. Manter as versões e dependências do projeto. Nenhum novo endpoint, consulta de negócio, migração, atributo persistido, evento de domínio ou campo no conteúdo enviado.
- Reutilizar os componentes existentes, especialmente OptionalSection, RegistrationActions, DrawerDiscard, FormErrors e o tratamento de alterações não salvas. Verificar os caminhos reais da versão local antes de editar.
- Preferir uma camada visual compartilhada e pequena. Se usar Alpine, limitar seu estado ao formulário e ao item atual. Evitar duplicar valores de negócio. Observar as mudanças que o formulário já produz, inclusive preenchimento programático. Para texto, preferir reação local. Não adicionar requisições Livewire por tecla.
- Preservar o componente e seus dados ao recolher. No Filament, condições como `hidden()`, `visible()` e `disabled()` podem afetar validação ou envio. Não substituir condições funcionais existentes por essas técnicas para obter apenas um efeito visual. Evitar desmontar campos, alterar `statePath`, `dehydrated`, regras, callbacks ou ordem de execução de ações.
- Manter os controles não revelados fora da navegação por teclado e da leitura assistiva. Usar expansão acessível com nome, `aria-expanded` e associação com o conteúdo quando houver controle manual. Não depender de hover. Se o comportamento progressivo falhar, disponibilizar os blocos que a interface original já autorizava.
- Em repetidores, usar identidade estável da linha e do formulário, sem depender apenas da posição. Não copiar o progresso de outra linha. Após atualização do Livewire, preservar blocos abertos, dados digitados e foco. Limpar somente o estado visual ao iniciar um cadastro realmente novo.
- Evitar flashes de todos os blocos durante a inicialização. Se houver animação, usar transição discreta de 120–180 ms e respeitar a preferência de movimento reduzido. Nenhuma animação deve atrasar interação, validação ou foco.

### Modelo de decisão visual

Para cada bloco permitido pelas condições atuais, considerar a união dos seguintes motivos para exibição. Primeiro grupo, contexto previamente definido, dado recuperado, erro ou aviso, edição, abertura manual ou condição de avanço já alcançada. Um motivo basta. A condição de avanço é específica do bloco e, em um repetidor, da linha. O usuário pode recolher detalhes opcionais sem apagar informações. Um erro posterior volta a revelá-los.

Se não houver uma dependência visual segura ou se um caminho existente se tornar inacessível, deixar os campos disponíveis como hoje e registrar a exceção. Não alterar o backend para viabilizar a animação.

## 6. Critérios de aceite e testes de regressão

| ID | Ação de teste | Resultado esperado |
| --- | --- | --- |
| UX22-01 | Abrir solicitação nova e digitar na busca sem selecionar. | Apenas o grupo de cliente e as ações atuais. A quantidade padrão não abre itens. |
| UX22-02 | Selecionar cliente e informar somente descrição. Repetir escolhendo somente serviço. | Os dois caminhos revelam os complementos sem impor a alternativa. Mesma validação e gravação de antes. |
| UX22-03 | Selecionar equipamento sem definir serviço, quando permitido. | O caminho continua acessível, inclusive os dados técnicos aplicáveis. |
| UX22-04 | Digitar espaços, colar texto, corrigir e apagar o conteúdo. | Espaços sozinhos não avançam. Texto útil revela o bloco uma vez. Correções não provocam oscilação nem perda de foco. |
| UX22-05 | Abrir cliente com PJ padrão, alternar PF/PJ e deixar documento opcional vazio. | Campos e máscaras acompanham o tipo atual. Contatos acessíveis sem exigir o documento. |
| UX22-06 | Abrir cadastro rápido, cancelar e depois repetir com “Salvar e selecionar”. | Cancelamento preserva o pai. Retorno com seleção revela a próxima área correta, sem duplicar registros. |
| UX22-07 | Abrir equipamento com cliente pré-selecionado e apenas um tipo já resolvido. | Acesso imediato à identificação, sem obrigar nova escolha. Alertas de duplicidade aparecem quando cabíveis. |
| UX22-08 | Informar vários itens, excluir uma linha intermediária e editar outra. | Progresso e valores permanecem associados às linhas corretas. |
| UX22-09 | Trocar cliente, origem ou serviço depois de preencher dados. | Apenas as reações do sistema original são executadas. Nenhum vínculo incompatível é recuperado. |
| UX22-10 | Salvar cedo com dados parciais, tanto em caso aceito quanto em caso rejeitado pela versão atual. | Mesmo resultado de gravação ou rejeição. Erros antes ocultos ficam visíveis e corrigíveis. |
| UX22-11 | Reabrir rascunho, conversão ou edição com dados parciais, desconto zero e opções negativas. | Dados e campos aplicáveis visíveis, sem repetição de escolhas ou perda de valores. |
| UX22-12 | Executar o recebimento de três equipamentos da seção 4. | Seleção múltipla preservada, três cadastros, três códigos e históricos individuais. |
| UX22-13 | Criar proposta e abrir OS derivada com perfis diferentes. | Mesmo cálculo, modalidades, vínculos e permissões. Sem preço em tela ou resposta Livewire para perfis restritos. |
| UX22-14 | Registrar situação com motivo obrigatório e abrir um certificado com pendências. | Motivo e bloqueios imediatamente acessíveis. Nenhuma transição automática. |
| UX22-15 | Usar teclado e celular, abrir ajuda, provocar erro, continuar editando e cancelar. | Foco previsível, sem salto ou teclado encobrindo campos. Confirmação única quando há alteração real. Expandir sozinho não marca o formulário como alterado. |
| UX22-16 | Repetir com rede lenta, retorno do painel, validação e novo cadastro após fechamento. | Sem envio duplicado, campos perdidos, blocos piscando ou progresso herdado. Nenhuma nova requisição por tecla para o efeito visual. |

### Evidência de conclusão

- Comparar a versão anterior e a nova com os mesmos dados fictícios. Conferir caminhos de estado, valores enviados, validação e efeitos persistidos. Ignorar diferenças exclusivamente transitórias como tokens e horários gerados. Usar o banco de testes dedicado do projeto.
- Registrar no navegador, em 1.366 × 768 e 390 × 844 px, os três momentos da solicitação, o retorno do cadastro rápido, o recebimento em lote e a correção de um erro em seção inicialmente fechada. Conferir teclado e ao menos uma largura de tablet.
- Executar os testes relevantes do projeto, testes de interação no navegador, Pint e build. Testes de servidor isolados não demonstram o que a pessoa vê ou se o foco foi preservado.
- Relatar telas implementadas, exceções, evidências e testes executados ou bloqueados. Conferir o diff final para comprovar que as regras de negócio foram preservadas.

**Definição de pronto.** A primeira tela apresenta uma decisão clara. A próxima área aparece sem cliques de avanço e sem interromper a digitação. Todos os caminhos que antes permitiam salvar, corrigir, retomar ou cancelar continuam disponíveis com os mesmos efeitos.
