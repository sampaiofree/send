# SEND • PRD UX 2.1
## Aplicação do padrão de Nova solicitação às demais páginas

**20 de dezembro de 2026 · Especificação para o Codex · Escopo exclusivo de interface**

| Decisão | Orientação |
| --- | --- |
| Referência principal | A página **Nova solicitação** já implementada no ambiente de Bruno. Mantê-la intacta. |
| Entrega esperada | Uma implementação integrada do painel da empresa e do portal do cliente, com evidências visuais por fluxo. |
| Ponto de partida | Revisão consultada `9c427ad` do SEND. Usar a versão atual do projeto, inclusive ajustes locais posteriores. Nunca reaplicar o patch UX 2.0 sobre a versão atual. |
| Restrição | Mesmos dados, regras, rotas, autorizações, validações, valores iniciais, ações e efeitos persistidos. |
| Critério de conclusão | Verificação visual e funcional no navegador. Compilação e testes automatizados sozinhos são insuficientes. |

### Instrução para iniciar no Codex

> Implemente o PRD UX 2.1 inteiro no projeto SEND. Leia o AGENTS.md e as referências anexas. Comece registrando como a Nova solicitação funciona hoje em desktop e celular. Use-a como referência e preserve-a. Faça as demais telas em uma entrega integrada, restrita à apresentação. Não altere backend, regras de negócio ou cadastros individuais. Compare as telas reais antes e depois com dados de demonstração e corrija diferenças antes de encerrar. Informe o que foi validado, o que ficou pendente e qualquer limite técnico. Não publique nem faça deploy sem autorização.

## 1. Resultado que a equipe deve perceber

O atendente identifica o cliente, vê o que precisa preencher e encontra a ação principal sem procurar entre blocos de configuração. O técnico reconhece o equipamento pelo código individual, vê a situação do serviço e entende o que impede o próximo passo. O cliente encontra o documento, sua situação e o download permitido.

**Teste de leitura.** Ao abrir cada tela, uma pessoa deve conseguir responder a três perguntas sem expandir detalhes. Em qual registro estou? O que precisa da minha atenção? Qual ação posso realizar agora?

A apresentação deve seguir o mesmo padrão em todos os módulos. Uma seção pode começar recolhida quando está vazia e é opcional. Informações indispensáveis para decidir, erros, alertas e impedimentos permanecem à vista.

## 2. Referências visuais e precedência

O pacote contém três imagens conceituais. Abra as imagens em tamanho real e confronte-as com a aplicação. A versão instalada da Nova solicitação prevalece quando a imagem divergir. Para todas as páginas, os dados, permissões e fluxos atuais prevalecem sobre qualquer representação visual.

| Arquivo incluído no ZIP | Aplicação |
| --- | --- |
| [01-nova-solicitacao.png](referencias/01-nova-solicitacao.png) | Hierarquia, alinhamento, proporção dos campos e acesso aos dados opcionais. Essa tela já existe e está fora da reformulação. |
| [02-visao-geral.png](referencias/02-visao-geral.png) | Pendências em linguagem direta, orientação de ação, números e navegação. Os exemplos e contadores são ilustrativos. |
| [03-novo-cliente.png](referencias/03-novo-cliente.png) | Cadastro lateral, escolha de pessoa física ou jurídica, dados adicionais e rodapé de ações. Preservar múltiplos telefones e as exigências reais. |

**Antes de editar.** Conferir o estado do Git e a rota de criação de solicitação na empresa de demonstração. Registrar largura da área de trabalho, margens, tamanho dos títulos, altura dos campos e posição das ações. Documentar quais componentes podem ser reutilizados. Se a tela local tiver evoluído, tomar a versão mais recente como base e preservar as alterações em andamento.

### Problemas verificados que orientam a revisão

Na sessão anterior, em uma área de 1.702 × 824 px, o e-mail do cliente usava 1.366 px e o botão de salvar começava em 921 px. Em Nova proposta, o resumo financeiro começava em 1.251 px e o botão de salvar em 1.973 px. A empresa aparecia no topo e na lateral. A busca de OS cortava parte do texto de orientação. Esses dados servem para comparar a nova entrega com a anterior, sem pressupor que a versão atual ainda tenha todas essas medidas.

## 3. Limites funcionais obrigatórios

1. **Apresentação apenas.** CSS, Blade, componentes de interface e configuração visual dos recursos Filament são elegíveis. Preservar Actions de domínio, consultas, Models, migrations, serviços, políticas, Gates, rotas, APIs, filas, integrações, numeração, tabelas, PDFs, QR e assinatura. Não criar opções persistentes de “modo simples”.
2. **Mesmo formulário.** Manter nomes e caminhos de estado, dados enviados, condições de exibição, valores padrão, máscaras, cálculos, campos dependentes, obrigatoriedade e carregamento. Recolher visualmente não pode excluir, desativar, limpar, preencher ou deixar de enviar um campo.
3. **Mesma segurança.** Respeitar empresa, cliente, perfis e autorização técnica. Nunca renderizar preço, documento, ação ou total sem permissão e depois esconder por CSS. Manter as restrições atuais nas respostas Livewire.
4. **Mesma operação.** Nenhum novo aceite, conversão, encaminhamento, liberação, envio ou publicação automática. Conservar rascunho, versões, aprovações e confirmação de ações críticas. Automatizar somente aspectos visuais, como revelar um erro.
5. **Centi.** Cada equipamento físico tem cadastro próprio e identificação interna individual. Um lote pode agrupar a movimentação dos registros selecionados. Nunca substituir esses registros por uma quantidade, gerar equipamentos fictícios, criar um código único para o lote ou pular identificação. Preservar a possibilidade comercial de cotar por tipo e quantidade nos casos já previstos.
6. **Fronteira técnica.** Se a apresentação desejada depender de mudança de negócio, manter o fluxo existente e documentar o ponto. Seguir com as telas independentes. O painel SaaS, a verificação pública por QR, as telas de demonstração e os modelos documentais ficam fora desta entrega.

## 4. Padrão compartilhado

### 4.1 Navegação e identidade

- Manter o azul-marinho do SEND, fundo claro, superfície branca, linha discreta e tipografia atual. Usar a paleta existente. Preservar a identidade e o logotipo existentes.
- Mostrar empresa ativa uma vez no desktop quando for possível manter o seletor acessível. Em múltiplas empresas, preservar a troca e o nome da empresa ativa. No celular, contextos e troca devem permanecer alcançáveis com o menu fechado ou aberto.
- Ordem da navegação empresarial — Visão geral, Comercial, Operações, Cadastros e Configurações. Manter atalhos e destinos. Ocultar grupos sem permissões. Configurações no fim do menu, com acesso visível e área rolável em telas baixas. Homologação continua restrita aos contextos existentes.
- Preferir “Recebimentos” e “Equipamentos” no menu estreito, mantendo os títulos completos nas páginas. Preservar a identificação acessível e as permissões. Evitar cabeçalhos como “Equipamentos E Instrumentos”.
- Um título de página claro, acompanhado pela ação principal que o perfil pode realizar. Eliminar repetições como “Clientes › Listar” acima de “Clientes” quando não contribuírem para o retorno. Conservar navegação de volta em detalhes e edições.

### 4.2 Medidas de referência para as demais telas

| Elemento | Diretriz |
| --- | --- |
| Formulário em página | Começar com 920–1.080 px úteis, centralizado. Ampliar quando houver comparação, tabelas técnicas ou itens complexos. Listagens aproveitam a área de trabalho. |
| Painel lateral | Cerca de 600–680 px em desktop, ocupando a largura disponível no celular. Cabeçalho e rodapé estáveis, rolagem interna no corpo. |
| Tipografia | Título de 26–32 px, seções de 17–20 px, textos de 14–16 px. Usar hierarquia de peso e contraste. Ajustar às medidas reais da referência. |
| Ritmo | 16–24 px entre grupos e 8–12 px entre elementos relacionados. Evitar bordas e títulos repetidos dentro de outros cartões. |
| Campos | Quantidade curta, datas e valores com largura adequada, nomes e descrições com espaço maior. Limitar campos curtos mesmo em monitores ultralargos. |
| Ações | Uma ação primária por contexto. Cancelar secundário, ações destrutivas isoladas. Em formulários longos, rodapé persistente sem cobrir campos, mensagens, sugestões ou teclado. |
| Celular | Uma coluna quando necessário, campos legíveis, áreas de toque de pelo menos 44 × 44 px e foco visível. Rolagem horizontal somente dentro de tabelas que realmente precisem dela. |

São referências de composição, sem obrigação de alterar dimensões da Nova solicitação. Respeitar zoom, textos longos, mensagens de erro e preferências de acessibilidade.

### 4.3 Listagens, formulários e ajuda

- **Busca.** Posicionar a pesquisa de forma previsível e dar espaço para a orientação inteira. Começar com 320–420 px em desktop e ocupar o espaço livre no celular. Filtros próximos da busca. Evidenciar filtros ativos e oferecer a limpeza existente. Não mudar quais dados são pesquisados.
- **Tabelas.** Dar peso ao identificador ou nome. Usar segunda linha para metadados curtos. Exibir situação por texto e cor. Preservar paginação, seleção, ordenação e filtros. Colunas de baixa frequência podem ficar no seletor nativo se a informação continuar acessível. Evitar remover colunas essenciais no celular sem oferecer o mesmo conteúdo na linha ou no detalhe.
- **Dados adicionais.** Mostrar título específico, ícone e indicador de expansão. Abrir ao editar dados preenchidos, inclusive zero e falso explícito quando significativo. Se houver erro, abrir os antecessores necessários, levar o foco ao primeiro erro e preservar o restante do formulário. Recolher e expandir não pode mudar valores.
- **Itens repetidos.** Exibir nome ou número do item, situação e resumo curto quando recolhido. Separar o comando de remover do comando de expandir. Manter a identificação do item correto ao incluir ou excluir linhas.
- **Ajuda.** Explicar somente o que pode gerar dúvida. Exemplo para TAG — “Identificação usada pelo cliente, como MAN-025.” Para série — “Número gravado pelo fabricante.” A ajuda precisa funcionar com toque, foco e teclado. Advertências sobre preços, publicação, perda de dados e efeitos em lote ficam em texto visível.
- **Feedback.** Reutilizar os avisos e confirmações já homologados. Manter carregamento, bloqueio de duplo envio e validação junto ao campo. No descarte, uma única confirmação. Continuar editando e Escape preservam os valores conforme o comportamento atual.
- **Fluxos curtos.** Usar o painel lateral existente ou a apresentação nativa equivalente. Reaproveitar a ação de gravação e validação já autorizada. Não substituir a gravação de domínio pelo salvamento genérico do Filament. Não implementar um segundo cadastro independente. Conservar as URLs atuais para acessos diretos.

## 5. Especificação por área

### 5.1 Visão geral

**Primeira leitura.** Título e atalho de Nova solicitação para quem já tem acesso. Em seguida, Pendências, Resumo da operação e publicações recentes. Usar apenas as filas atuais e sua prioridade existente.

| Quando houver | Exemplo de texto | Destino |
| --- | --- | --- |
| Devoluções | 2 certificados devolvidos para correção | Corrigir → fila de devolvidos |
| Divergências | 1 OS com divergência pendente | Analisar → lista filtrada |
| Solicitações conversíveis | 9 solicitações aguardando proposta | Ver solicitações → fila correspondente |
| Aprovações técnicas | 3 documentos para aprovar | Conferir fila → documentos já autorizados para o usuário |

Usar singular e plural corretos, contagem junto ao texto e ação legível à direita. A linha abre a lista existente, sem executar uma operação. Mostrar até três destaques e oferecer todas as filas autorizadas. Distinguir ausência de destaque de ausência de trabalho. Dar destaque aos totais sem somar subconjuntos de OS novamente. Preservar separadamente o total publicado e o período recente. Não exibir cartões vazios artificiais para completar a grade.

### 5.2 Comercial · Solicitações

**Nova solicitação fica protegida.** A lista, a consulta e a edição devem acompanhar o padrão existente de criação. Conferir alterações indiretas causadas por CSS compartilhado.

- Na lista, manter abas, contagens e filtros existentes. Destacar cliente, número, situação e data desejada. Exibir responsável e quantidade de itens com peso secundário.
- Na consulta, priorizar cliente, situação, itens e ações permitidas. Agrupar anexos, histórico, contato e localização. Evidenciar vínculos com proposta e recebimentos quando presentes.
- Na edição, manter a identificação de cada item, equipamento e dados já informados. Conservar descrição livre, serviço opcional conforme a regra atual, quantidade, anexos após rascunho e conversão única. Não introduzir preços.

### 5.3 Comercial · Propostas

- **Lista.** Dar prioridade a número ou rascunho, cliente, validade, valor autorizado e situação. Mostrar revisão vigente sem ambiguidade. Modelo e metadados secundários podem ser apresentados em segunda linha ou seletor de colunas.
- **Criação e edição.** Página dedicada. Na primeira faixa, cliente, data e validade. Solicitante e local ficam em uma linha expansível se vazios e opcionais. Em 1.366 × 768 px, com um item vazio, serviço e modalidade precisam aparecer antes da primeira rolagem.
- **Itens.** Mostrar serviço, modalidade, opção de equipamento aplicável e descrição obrigatória. Dar uma linha proporcional a quantidade, preço, desconto e total. Manter preço sugerido, moeda, casas decimais e cálculo existentes. Informações comerciais e técnicas permanecem distintas, com aviso do que aparece no PDF ou segue para a OS.
- **Resumo.** Subtotal e descontos secundários, total em destaque. Conservar o resumo acessível durante edição longa, sem fazer cálculos paralelos. Encapsular escopo, condições, responsabilidades e demais campos opcionais quando vazios. Preservar alertas, título do modelo e requisitos de emissão.
- **Detalhe e compartilhamento.** Priorizar cliente, situação, revisão, valor e próxima ação permitida. Se houver uma OS vinculada, manter seu acesso. Histórico, revisões e comprovantes sob demanda. Preservar canais, destinatários, mensagens, limites e confirmações atuais. Não criar mecanismos de envio.

### 5.4 Operações · Ordens de serviço e execução

- **Lista.** Número, cliente, entrega e situação em destaque. Local e coordenador em posição secundária. Busca suficientemente larga para “Número, cliente ou pedido”. Preservar filtros de divergência e de OS ativas.
- **Formulário e revisão.** Priorizar cliente, coordenador, origem e itens. Planejamento pode iniciar recolhido apenas se vazio, sem bloqueio e sem requisito ativo. Indicar o que falta para liberar a OS mesmo que o rascunho possa ser salvo. Manter motivos e confirmações obrigatórios à vista.
- **Central.** Situar cliente, número, situação, revisão e pendências no topo. Preservar Resumo, Planejamento e Execuções. Comparativo, Revisões, Encerramento e Histórico autorizado permanecem em Mais opções. Se uma divergência exigir análise, exibir o aviso e acesso ao comparativo mesmo com o menu fechado.
- **Execução.** Em celular, apresentar equipamento, serviço, local e situação antes de registros complementares. Indicar claramente o que foi planejado e o que foi executado. Manter motivos condicionais, evidências, próxima intervenção por serviço, especificações e registro técnico acessíveis.
- **Conciliação.** Comparar previsto e realizado lado a lado em desktop e em sequência no celular. Identificar o alcance do impedimento. Diferenciar execução registrada de execução autorizada e manter a revisão vigente identificável durante nova edição.

### 5.5 Operações · Recebimentos

**Exemplo de aceite da Centi.** Um cliente entrega três manômetros. Dois já existem e o terceiro é cadastrado pelo atalho individual. Na seleção são apresentados três registros distintos com seus códigos. A confirmação atual continua registrando o recebimento para os três. Cada um permanece consultável pelo próprio histórico.

- Destacar o código interno e o nome do equipamento. Mostrar TAG e série identificadas na segunda linha. Em colunas próprias, cliente, origem permitida, situação e data da última movimentação.
- No painel lateral, mostrar origem, seleção individual pesquisável, quantidade de registros selecionados, data e pessoa de contato. Manter a identificação de cada item visível. O contador apenas resume a seleção.
- Exibir perto da observação e do anexo que são comuns aos selecionados. Se forem diferentes, orientar o registro separado pelo fluxo atual. Manter conferência, liberação e devolução como ações distintas. Preservar requisitos de evidência, limites e permissões.

### 5.6 Operações · Certificados e laudos

- **Listas e filas.** Destacar número, cliente, equipamento e situação. Agrupar OS e revisão junto ao número, sem perder classificação e data. Diferenciar visualmente “Certificados a elaborar” de “Elaborar certificado”. Conservar os destinos e as filas já implementados.
- **Editor.** Identificar documento, revisão, cliente, equipamento e serviço no topo. Exibir a primeira pendência impeditiva com texto de correção, quantidade restante e acesso a todas. Se houver um erro de envio, abrir a seção do campo. Manter alertas de demonstração e modelo externo.
- **Conferência e publicação.** Exibir estado, ação permitida e evidência correspondente. Distinguir em elaboração, devolvido, aprovado, processando, falha, publicado e cancelado apenas onde esses estados já existirem. Destacar revisão vigente versus revisão em consulta. Recolher históricos longos. Não esconder cancelamento, falha ou motivo de devolução.
- As permissões por documento e autorização técnica continuam determinantes. O PDF publicado, QR, conteúdo aprovado, assinatura e regras de revisão permanecem intactos.

### 5.7 Cadastros · Clientes

- **Lista.** Busca por nome, documento e contato conforme disponibilidade atual. Priorizar nome, cidade, contato e situação. Documento e nome fantasia com destaque secundário. Criar ou editar pela apresentação curta adequada, com lista preservada atrás.
- **Novo cliente.** Usar o painel lateral da referência ao iniciar pela lista. Escolha PF/PJ com duas opções legíveis. Rótulos e máscaras atuais para nome e documento. E-mail e telefones no bloco principal, preservando múltiplos números, DDI e validação. “Cancelar” e “Salvar cliente” sempre alcançáveis.
- **Dados adicionais.** Quatro linhas próximas entre si, com ícones e expansão independente — endereço principal, pessoas de contato, unidades e instalações, nome fantasia e observações. Evitar quatro grandes cartões separados. Exibir um resumo curto quando houver dados.
- **Detalhe e edição.** Situação e identificação primeiro, relações no contexto do cliente. Em embarcações, respeitar os campos de nome, tipo, IMO e setor aplicáveis. Manter os atalhos de cadastro rápido nos formulários de origem, com “Salvar e selecionar” e o aviso de que o cadastro será preservado mesmo se a origem for descartada.

### 5.8 Cadastros · Equipamentos e instrumentos

- Lista com código interno em destaque, TAG e série secundárias, nome, cliente, localização e situação. Apresentar prazos por serviço quando aplicáveis, sem criar vencimento global.
- Abrir o cadastro básico em lateral quando iniciado pela lista. Mostrar cliente, tipo, identificação, situação e campos essenciais. Explicar “Código interno gerado ao salvar” somente quando essa for a regra existente. Fabricante, modelo, localização e observações podem ficar recolhidos quando vazios.
- Preservar a confirmação de possíveis duplicidades por TAG ou série, a confirmação de troca de tipo e a movimentação entre locais. Manter especificações técnicas no detalhe, com edição própria por versão. Acesso direto com cliente pré-selecionado deve continuar funcionando.

### 5.9 Configurações e conta da empresa

| Tela | Tratamento visual |
| --- | --- |
| Empresa | Identidade e contato primeiro. Agrupar endereço, acreditação, dados documentais e comunicação. Expor as opções comerciais críticas e seus efeitos antes da edição. |
| Tipos de equipamentos | Lista e campos técnicos organizados por tipo. No editor, priorizar nome, tipo, unidade e obrigatoriedade. Mostrar limites e opções conforme aplicabilidade. Conservar prévia, ordem e versões. |
| Serviços e categorias | Nome, categoria, modalidade e unidade de cobrança em destaque. Preço somente se autorizado. Agrupar descrição, compatibilidade e documentação, mantendo visíveis classificações e requisitos ativos. |
| Instalações e setores | Apresentar tipo, situação e ações existentes. Manter alertas sobre vínculos e inativação. |
| Numeração | Nome do documento e sequência atual em primeiro plano. Ajustes avançados sob demanda, com riscos e exemplos já disponíveis. |
| Equipe e autorizações | Pessoa, perfil e situação em destaque. Evidenciar escopo e vigência das autorizações técnicas. Não deduzir autorização pelo cargo. |
| Integrações e mensagens | Mostrar estado da configuração e ações existentes. Separar edição de credenciais, modelos de mensagem e exemplos. Nunca revelar segredos para facilitar a interface. |
| Auditoria e perfil | Filtros e resumo do evento na lista, detalhes sob demanda. Separar dados pessoais de credenciais. Preservar confirmações e proteção de saída. |

### 5.10 Portal do cliente

Usar a mesma linguagem visual com navegação própria. Manter identidade da empresa e cliente em contexto. Nenhum controle interno ou comercial deve migrar para o portal.

- Login, ativação, escolha de cliente e conta com ação principal clara, ajuda curta e mensagens atuais de acesso.
- Certificados com Vigentes e Histórico, busca principal, filtros adicionais, seleção e download permitido. Detalhe com situação, revisão, equipamento e acesso ao arquivo autorizado. Explicitar os estados de preparação, expiração ou falha do ZIP já disponíveis.
- Equipamentos com busca, identificação, unidade e intervenções por serviço. Filtros ativos e com erro abertos. Em tela estreita, organizar cada registro em linhas legíveis.
- Preservar seleção, troca de cliente, paginação, downloads e escopo de visibilidade. Não introduzir painel analítico ou novos indicadores.

## 6. Orientação técnica para implementação

**Base atual.** Laravel, Filament, Livewire e Tailwind do projeto. Usar os padrões documentados em AGENTS.md, RF-16 e UX-16. Inspecionar a versão instalada antes de escolher APIs e classes CSS.

| Ponto do projeto | O que conferir |
| --- | --- |
| CustomerRequestResource e CreateCustomerRequest | Referência de leitura. Registrar o estado anterior e detectar regressões indiretas. |
| AppPanelProvider, PanelAppearance, tema do painel, active-context e active-user | Estilos compartilhados, seletor de empresa, navegação e permissões. Isolar ao painel empresarial para não alterar o SaaS. |
| Overview e operation-overview | Reutilizar indicadores autorizados, contagens e links filtrados. Evitar consultas extras para produzir rótulos. |
| OptionalSection, RegistrationActions, DrawerDiscard, FormErrors e PhoneFields | Reusar padrões dos campos, expansão, telefones, validação, cadastro rápido e descarte. Diferenciar ação de criar na lista de ação de salvar e selecionar na origem. |
| CustomerResource, AssetResource, ServiceResource e respectivos recursos de lista | Conferir formulários completos, atalhos, URLs diretas e ações da listagem. Não duplicar definição de campos nem regras de persistência. |
| ProposalResource, WorkOrderResource, ServiceExecutionItemPage, AssetCustodyEventResource e CertificateResource | Conferir repetidores, resumos, estados condicionais e preservação de vínculos. Não misturar formulários de edição com templates de PDF. |
| Views do portal e tema público | Restringir seletores ao portal. Não afetar consulta pública, PDFs ou páginas de outros painéis. |

**Cuidados que evitam regressões**

- Um agrupamento novo no Filament pode afetar os caminhos relativos de campos dependentes. Testar seleção e troca de cliente, serviço, tipo, equipamento e local nas linhas de repetidor. Não alterar as reações atuais.
- Um cadastro lateral pode ter caminhos de erro diferentes de uma página. Verificar erros em contatos e instalações aninhados, o comportamento de Escape, o botão fechar, o cancelamento e a confirmação única. Preservar a gravação atual e a lista filtrada após o sucesso. Se for necessário um novo manipulador de negócio, manter a página original e sinalizar a exceção.
- Evitar CSS global que esconda ações, seletores do tipo “terceiro filho”, manipulação direta do estado Livewire ou cópia extensa das views do fornecedor. Validar no navegador se a regra CSS aplicada realmente altera o elemento esperado.
- Preferir o conjunto nativo de ícones, ajuda e notificações já homologado. Nenhuma biblioteca nova de interface ou mudança de stack.
- Um registro existente com campos adicionais preenchidos precisa exibi-los ao editar. Erros após envio devem revelar o campo correto inclusive dentro de itens recolhidos. Evitar roubar foco a cada atualização reativa.

## 7. Aceite e homologação

Usar somente dados fictícios no ambiente autorizado. Guardar evidências de estado inicial, resultado final e pelo menos um caso de erro por padrão de formulário. Não usar informações reais de clientes em capturas.

| ID | Cenário | Resultado esperado |
| --- | --- | --- |
| UX21-01 | Nova solicitação antes e depois | Mesma apresentação aprovada e mesmas opções, validações, atalhos e gravação. Sem alteração intencional nesta tela. |
| UX21-02 | Painel da empresa, perfil amplo e restrito | Pendências e totais levam às listas corretas. Sem contagens indevidas de subconjuntos nem atalhos sem autorização. |
| UX21-03 | Abrir Novo cliente pela lista com busca ativa | Painel lateral com PF/PJ, campos básicos e Salvar visíveis em desktop. Após fechar, a busca e o filtro continuam. |
| UX21-04 | Formulário com telefone e endereço incompletos | Erro no campo correto, seção aberta, dados preservados. Cancelar e continuar editando pede uma única confirmação. |
| UX21-05 | Cadastrar equipamento individual e testar coincidência | Um código por cadastro. Aviso e confirmação de duplicidade continuam funcionando. Especificações separadas. |
| UX21-06 | Receber três equipamentos juntos | Três registros individuais, códigos e históricos preservados. Observação e anexo comuns explicados antes da confirmação. |
| UX21-07 | Abrir proposta nova e outra originada de solicitação | Cliente, serviço e modalidade localizáveis no início. Conferir vínculos, opções, cálculos, desconto, total, revisão e autorização financeira como antes. |
| UX21-08 | Alternar duas linhas de proposta ou OS com locais diferentes | Dados e ações de cada item permanecem na linha correta. Nenhuma mistura de equipamento, localização ou quantidade. |
| UX21-09 | OS com pendência, revisão e divergência | Bloqueios, revisão em elaboração e vigente identificáveis. Comparativo e encerramento alcançáveis. Ausência de preços para perfis sem autorização. |
| UX21-10 | Execução em celular com motivo obrigatório | Campo e mensagem visíveis. Registrar o fato mantém o significado atual, sem conceder autorização ou alterar o planejamento. |
| UX21-11 | Certificado devolvido e outro publicado | Correções e bloqueios visíveis. Revisão consultada identificada. PDF e histórico preservados, sem mudança de autenticidade ou acesso. |
| UX21-12 | Filtros, paginação, ausência de resultados e falha de envio | Busca legível, refinamentos ativos visíveis, estado vazio orientado e erro recuperável. Sem envio duplicado. |
| UX21-13 | Configurações e troca de empresa | Restrições preservadas, contexto ativo claro, credenciais protegidas e nenhuma alteração de parâmetros ao abrir ou recolher seções. |
| UX21-14 | Portal com dois clientes autorizados e um sem acesso | Isolamento mantido. Buscar, abrir, trocar cliente e baixar apenas documentos permitidos. Filtros e estados de lote coerentes. |
| UX21-15 | Teclado, toque, zoom e textos extensos | Foco previsível, ajuda acessível, sem conteúdo cortado e sem campo ou ação cobertos pelo rodapé. |

### Evidências que o Codex deve entregar

1. Relacionar as telas implementadas, exceções e arquivos alterados. Verificar o diff para confirmar que não houve mudança de domínio, banco, permissões, integrações ou documentos emitidos.
2. Comparar no navegador as larguras de 1.366 × 768, 1.702 × 824 e 390 × 844 px. Testar também largura de tablet em pelo menos uma tabela e um formulário. Registrar antes e depois de Visão geral, Clientes, Equipamentos, Proposta, OS, Recebimento, Certificado e Portal. Incluir Nova solicitação como controle de regressão. Capturas podem ser agrupadas em uma folha de comparação.
3. Registrar resultados dos cenários UX21, incluindo navegação lenta, campos condicionais, duplicidades, descarte e validação em conteúdo recolhido. Testar ação curta e documento longo. Não considerar uma imagem conceitual como evidência da implementação.
4. Executar build, Pint, testes de interface e suíte relevante de integração usando o MySQL de testes exclusivo do projeto. Respeitar a proteção contra uso de banco incorreto. Não recorrer a comandos destrutivos. Se faltar acesso, informar quais verificações ficaram pendentes.
5. Entregar uma revisão integrada para homologação. Preservar trabalho local existente. Não publicar branch, criar PR, fazer push ou deploy sem solicitação explícita.

**Definição de pronto.** A equipe consegue concluir os fluxos existentes com as mesmas informações, decisões e garantias. A comparação visual evidencia que a prioridade das informações, o acesso aos detalhes e o uso do espaço mudaram nas demais telas, enquanto a Nova solicitação foi preservada. Itens sem verificação prática ficam registrados como pendências de homologação.
