# Mapa de telas e navegação — Gestão de Serviços de Inspeção e Certificados

**Versão:** 0.3 | **Data:** 17/12/2026 | **Situação:** padrão visual da DEV-005 homologado pelo desenvolvedor para o MVP em 17/12/2026.

## 1. Objetivo e referências

Definir a experiência do usuário do MVP antes da implementação das interfaces. Referências locais: `PRD_1.md`, `BRD_2.md`, `Modelagem_Banco_Dados_MVP.md`, `Arquitetura_Laravel_MVP.md`, `AGENTS.md`. Este documento não muda regras de negócio nem cria módulos adicionais. As rotas de módulos são contratos conceituais. O shell empresarial e as rotas exclusivas da demonstração foram implementados na DEV-005. IDs de telas são referências para tarefas, testes e revisão de UX.

A unidade de navegação é a tarefa do usuário, não a tabela. Prioridade: localizar, elaborar, aprovar, publicar e entregar certificados, mantendo a flexibilidade em campo. Interface em português; código em inglês. Aplicação responsiva, sem offline. Sem módulo de padrões, motor de cálculos, dashboard avançado de vencimentos ou editor de modelos.

## 2. Sistema visual e shell

- Proposta visual: corporativa, discreta, superfícies claras, azul petróleo como primária (`#203B56`), texto `#172B3A`, fundo `#F5F7FA`, bordas `#DDE4EC`; cores semânticas reservadas aos estados. Tokens são propostas, não identidade oficial da SEND. Verificar contraste WCAG AA nos componentes e estados reais, inclusive modo escuro se disponibilizado.
- Tipografia Inter Variable local, distribuída pelo próprio Filament 5; corpo 14–16 px, títulos 22–26 px, hierarquia consistente. Espaçamento em múltiplos de 4/8 px. Ícones acompanhados de texto quando a ação não for evidente. Sem gradientes e efeitos gratuitos.
- Desktop: sidebar recolhível (aprox. 240 px), topo com empresa/contexto ativo e perfil, breadcrumb nas páginas internas, conteúdo fluido. Troca de tenant somente se houver vínculo autorizado. Em celular, menu em drawer, cabeçalho compacto, formulários de coluna única e ações acessíveis.
- Páginas de lista: título, descrição opcional curta, ação primária no topo, busca, filtros, tabela e paginação. Formulário nunca aberto por padrão ao lado da tabela. Em listagens grandes, detalhes adicionais ficam na página do registro.
- Formulários curtos: painel lateral (largura de referência 480–640 px no desktop; tela cheia no celular). Formulários extensos, documentos, edição de linhas e fluxos técnicos: página dedicada. Evitar modais encadeados. Fechar ou salvar formulário retorna à lista com busca/filtros preservados.
- Campos com rótulos persistentes, indicação de obrigatoriedade, erro junto ao campo e resumo ao enviar quando útil. Marcar alterações não salvas; confirmar saída quando necessário; preservar entradas após erro. Não depender apenas de placeholder. Ordem de tabulação natural, foco visível, fechamento por teclado e devolução de foco ao acionador. Alvos de toque confortáveis (referência 44 px).
- Status com texto e cor: neutro para rascunho/não definido, azul para em andamento, âmbar para atenção/pendência, verde para aprovado/publicado, vermelho para cancelado/erro/impedimento. A cor não substitui o rótulo. Autenticidade e próxima intervenção são estados diferentes.
- Desempenho: paginação no servidor (25 linhas como default proposto), busca com debounce, consultas indexadas e eager loading; carregar abas pesadas sob demanda; não consultar contadores não necessários. Medir N+1 e latência. Loading local em filtros, botão em execução, skeleton na primeira carga de tabela e barra de navegação quando pertinente. Para operação longa como PDF/ZIP, exibir estado de preparação, sucesso/falha e possibilidade de tentar novamente; não inventar percentual. Evitar overlay global para cada clique; não usar loader para disfarçar lentidão. Proteger ações contra clique duplicado também no servidor. Meta preliminar a medir em ambiente representativo: feedback imediato e p95 de navegação de listas até 2 s, sem contar rede/geração longa; não é SLA contratado.
- Estados obrigatórios em cada tela: carregando, vazio inicial, nenhum resultado filtrado, erro recuperável, acesso negado, sucesso e validação de formulário. Vazio inicial orienta próximo passo permitido; nenhum resultado oferece limpar filtros. Erros não revelam IDs privados, SQL ou existência de registros de outro tenant.

### 2.1 Padrão implementado na DEV-005

- Painel Filament empresarial `app`, servido em `/app/{tenant:slug}`. A entrada do sistema encaminha ao painel, com login nativo, seletor de empresas exclusivamente autorizadas e menu de usuário. O painel administrativo global e o portal aguardam suas próprias tarefas.
- A cor primária provisória é `#203B56` (azul escuro), com escala 50–950 registrada no provider oficial do painel, cinzas Slate, superfícies `#F5F7FA` e brancas, e Inter Variable local. O tema Vite utiliza a folha oficial do Filament, com ajustes localizados de densidade e espaçamento. O modo claro é o padrão em homologação; o escuro está desabilitado nesta tarefa. Avatares de iniciais são gerados localmente, sem serviço externo.
- Sidebar de 240 px, recolhível no desktop e drawer em celular. Cabeçalho informa a empresa ativa, avatar/nome e conta; o seletor nativo troca apenas empresas autorizadas. Em telas menores, a identificação do usuário fica no menu de conta. Breadcrumbs nativos em páginas internas no desktop, título e navegação compacta no celular. O menu é reconstruído por contexto, com acesso ao backend protegido pelo middleware persistente do Livewire e Gates.
- Páginas usam título de aproximadamente 24 px, subtítulo de 14 px, ação primária à direita no desktop e abaixo do título no celular; tabelas nativas usam busca com debounce de 400 ms, filtros, paginação limitada a 10/25/50 e colunas responsivas. A amostra usa 10 linhas para homologação visual; 25 por página continua como referência para listas de negócio. O formulário curto abre lateralmente com largura de aproximadamente 576 px e ocupa a tela em celular. Formulários complexos usam página dedicada, seções, colunas responsivas e confirmação de descarte em modal do Filament. Modais de remoção exigem confirmação.
- Status sempre exibem rótulo e badge de cor. A demonstração inclui carregamento inicial, skeleton nativo durante busca, ausência de dados/resultados, erro, nova tentativa, sucesso e validação. Os componentes nativos mantêm rótulos, foco visível, diálogo/modal e navegação por teclado. Os pontos de toque das ações de linha em celular têm alvo de 44 px. A validação visual foi realizada em viewport desktop e celular emulado, sem overflow horizontal no celular; uma auditoria de acessibilidade completa fica para os fluxos reais.
- As páginas de homologação existem apenas se o ambiente for local ou de testes, a configuração `UI_PREVIEW_ENABLED` estiver habilitada, o tenant tiver prefixo reservado `ui-preview-` e o usuário tiver permissão correspondente. A listagem e os estados exigem `company.manage`, o formulário dedicado exige `users.manage`. As amostras são fictícias e ficam somente na instância Livewire, sem tabelas de demonstração nem gravação de registros operacionais. No menu real são registrados apenas destinos efetivamente implementados.

As capturas reais de homologação estão em [Evidências DEV-005](evidencias/DEV-005/README.md). O padrão visual foi homologado para o MVP em 17/12/2026.

### 2.2 Padrões obrigatórios de UX aprovados para todos os módulos

- A listagem é o estado padrão das telas de gerenciamento. Nunca manter formulários de cadastro ou edição permanentemente abertos junto à listagem.
- Cadastros e edições simples são apresentados em painéis laterais, acionados explicitamente.
- Formulários complexos utilizam páginas dedicadas.
- Modais centrais são reservados para confirmações e interações breves.
- Salvar um registro deve preservar os filtros e pesquisas da listagem. Fechar o painel lateral após a conclusão bem-sucedida.
- Confirmar o descarte de alterações não salvas dentro da interface, conforme [o padrão de feedback](#padronização-global-de-alertas-e-feedback-visual).
- Concentrar ações secundárias e destrutivas em menus de contexto, com confirmação de ações destrutivas.
- Não transformar cada tabela em item de navegação.
- Endereços, unidades e instalações permanecem no contexto do cadastro do cliente.
- Garantir feedback visual perceptível durante carregamentos e operações.

## 3. Superfícies e menus

### 3.1 Painel empresarial — `/app/{tenant}`

```text
Visão geral
Comercial
  Solicitações
  Propostas
Operacional
  Ordens de serviço
  Recebimento de equipamentos
  Certificados
Cadastros
  Clientes
  Equipamentos e Instrumentos
Configurações
  Empresa
  Integrações
  Modelos de mensagens
  Tipos de equipamentos
  Serviços
  Usuários e permissões
  Numeração
  Auditoria
Minha conta / Sair
```

Agrupamento homologado da navegação empresarial. Exibir somente módulos implementados e autorizados, omitindo grupos vazios. Na DEV-011, Visão geral, Cadastros (Clientes e Equipamentos e Instrumentos) e Configurações conforme permissões; Homologação visual permanece restrita aos ambientes e tenants fictícios previstos. Categorias de serviços ficam em Serviços; contatos, unidades e acesso ao portal ficam em Clientes. Recebimento de equipamentos terá entrada operacional própria e acesso contextual na OS; execuções e divergências permanecem na OS. Registros técnicos e resultados metrológicos ficam na execução, padrões manuais e revisões documentais no fluxo de certificado. Filtros/atalhos internos podem levar às mesmas telas com contexto selecionado.

### 3.2 Administração SaaS — `/admin`

Painel separado implementado na DEV-006, com login próprio em `/admin/login` e listagem em `/admin/empresas`. Cadastro e edição em painéis laterais; menu de contexto para convites, recuperação, histórico e alterações de situação. Confirmações de ativação, desativação e cancelamento de convite em modal central. A administração empresarial usa `/app/{tenant}/settings/company`, página dedicada com permissão `company.manage`. Sem assinatura, cobrança ou cadastro autônomo no MVP. Ver [capturas DEV-006](evidencias/DEV-006/README.md).

### 3.3 Portal — `/portal/{tenant}`

Início | Certificados | Equipamentos e instrumentos | Minha conta | Sair. Uma conta ativa por cliente, sem gestão por unidade. Interface independente da administração, com identidade da empresa. Não expor propostas, OS internas, andamento técnico, anexos internos ou auditoria.

### 3.4 Validação — `/validar/{token}`

Tela pública independente, sem navegação administrativa, sem PDF público, sem pesquisa por número sequencial. Token corresponde à revisão exata.

## 4. Inventário de telas internas

Rotas abaixo relativas a `/app/{tenant}`, exceto quando indicado; IDs são conceituais. `:id` não concede autorização. Acesso verificado no servidor em todos os fluxos (RN-TEN, RN-ACL). Ações visíveis dependem de permissão e estado.

| ID | Tela / rota conceitual | Objetivo | Requisito |
|---|---|---|---|
| AUT-01 | Login / seleção autorizada de empresa | Autenticar e resolver contexto; recuperar acesso conforme mecanismo de autenticação | RF-01,15 |
| ADM-01 | `/admin/empresas` | Empresas, status, Convidar proprietário, Aguardando aceite, Proprietário pendente, Definir proprietário, recuperação e histórico | RF-01 |
| APP-01 | `/` | Visão geral com filas de trabalho por perfil | RF-16 |
| CLI-01 | `/customers` | Listar clientes, buscar e abrir cadastro | RF-02 |
| CLI-02 | `/customers/:id` | Dados, contatos, endereços, equipamentos, histórico e acesso ao portal | RF-02,13 |
| CLI-03 | Cadastro/edição de cliente | Formulário sob demanda; endereços integrados | RF-02 |
| ATV-01 | `/assets` | Listar equipamentos e consultar prazos por serviço | RF-03,12 |
| ATV-02 | `/assets/:id` | Dados técnicos, serviços e certificados, histórico | RF-03,12 |
| ATV-03 | Cadastro/edição de equipamento | Identificação básica, com ação de edição técnica independente conforme versão do tipo; cadastro reutilizável no recebimento e na execução | RF-03 |
| CFG-01 | `/settings/asset-types` | Tipos e campos técnicos versionados; prévia do formulário | RF-03 |
| CFG-02 | `/settings/services` | Serviços, categorias e compatibilidade | RF-04 |
| PRO-01 | `/proposals` | Buscar, filtrar e acompanhar propostas | RF-05 |
| PRO-02 | `/proposals/create` e `/proposals/:id/revisions/:rev/edit` | Elaborar proposta e revisão | RF-05 |
| PRO-03 | `/proposals/:id` | Visualizar, PDF, histórico, aprovação e conversão em OS | RF-05,06 |
| OS-01 | `/work-orders` | Listar, filtrar, criar OS direta ou originada de proposta | RF-06 |
| OS-02 | `/work-orders/:id` | Central operacional da OS: planejamento, execução, divergências, certificados, histórico | RF-06–11 |
| OS-03 | `/work-orders/create` e editor de revisão | Editar planejamento em rascunho; liberar quando apto | RF-06,08 |
| REC-01 | Recebimento de equipamentos | Registrar custódia na solicitação salva ou na OS disponível e acompanhar devoluções. Permitir cadastrar/selecionar ativos diretamente | RF-06,07 |
| EXE-01 | `/work-orders/:id/executions/:execution` | Registrar execução, itens e fatos de campo/laboratório | RF-07 |
| EXE-02 | Item de execução (subpágina) | Identificar equipamento, serviço, resultado, registros técnicos, anexos, autorização | RF-07,08,12 |
| DIV-01 | Aba Divergências / detalhe contextual | Conciliar diferença, evidência, impacto e resolução | RF-08 |
| CER-01 | `/certificates` | Fila de emissão, conferência, aprovação e publicados | RF-09–12 |
| CER-02 | `/certificates/:id/revisions/:rev/edit` | Elaborar certificado nativo ou importar PDF | RF-09 |
| CER-03 | `/certificates/:id` | Revisão, prévia, aprovação, publicação e histórico | RF-10,11 |
| CFG-03 | `/settings/company` | Identidade, dados da empresa, acreditação e configurações | RF-01 |
| DEV-INT-02 | `/settings/message-templates` | Modelos de mensagens por canal e prévia fictícia | RF-COM-05 |
| DEV-INT-01 | `/settings/integrations` | Integrações por empresa e testes manuais de SMTP e Chait | RF-INT-01 a 06 |
| CFG-04 | `/app/{empresa}/settings/users` | Equipe e permissões, selo Proprietário, perfis, atribuições, convites e autorizações técnicas | RF-01,15 |
| CFG-05 | `/settings/numbering` | Sequência de numeração por documento, prévias e separação opcional por acreditação | RF-14 |
| AUD-01 | `/settings/audit` | Consulta restrita à trilha de eventos | RF-15 |
| ACC-01 | `/account` | Perfil e alteração de credenciais | RF-15 |

Não é necessário que cada ID corresponda a um Filament Resource: abas, páginas customizadas e ações contextuais são preferíveis quando reduzem navegação. Não duplicar telas para cada papel; usar mesma superfície com consultas e ações autorizadas.

## 5. Visão geral e prioridades por perfil

APP-01: poucos indicadores operacionais acionáveis, calculados somente sobre registros autorizados. Sugestão inicial: OS abertas/em execução, divergências pendentes (se autorizado), certificados a elaborar/conferir/aprovar (conforme permissão) e publicados recentes. Cada número abre a listagem filtrada; sem gráficos avançados ou previsão de receita. Estado vazio orienta a primeira atividade.

| Perfil | Atalho principal | Informação de apoio |
|---|---|---|
| Comercial | Nova proposta / clientes | Propostas aguardando retorno e divergências comerciais |
| Coordenador | Ordens de serviço | Andamento, itens pendentes e documentos |
| Técnico | Minhas OS | Visitas e itens a registrar; sem valores comerciais não autorizados |
| Conferente | Certificados para conferir | Pendências, devolvidos e evidências |
| Signatário | Certificados para aprovar | Conteúdo exato e pendências impeditivas |
| Administrador | Visão geral | Configurações e pendências de gestão |

Papéis acumuláveis; não presumir autorização técnica pelo nome do perfil. Contadores não podem revelar registros sem permissão. A lista filtrada é a fonte para entender a contagem.

## 6. Clientes e equipamentos

### CLI-01 / CLI-02 / CLI-03

Lista: busca por nome/razão social, documento e contato autorizado; filtros situação, tipo PF/PJ; colunas nome, CPF/CNPJ conforme permissão, contato, cidade, situação; ação “Novo cliente”. Ações de linha: abrir, editar, desativar se permitido. Não apagar históricos.

Cadastro integrado: identificação PF/PJ, documento, contato, endereço principal, observações. Contatos adicionais e outros endereços/unidades/embarcações entram em seções expansíveis acionadas por “Adicionar contato” e “Adicionar unidade ou instalação”. Não obrigar o usuário a sair do formulário para criar unidade. Um endereço principal, quando informado, deve manter vínculo estável com a localização correspondente; validação transacional, sem duplicar endereço entre tabelas indiscriminadamente. A modelagem permanece a mesma, mas a apresentação é unificada. Campos obrigatórios conforme BRD/modelagem, não obrigar TAG/série de ativos no cadastro de cliente.

O formulário de unidade ou instalação começa pelo tipo e pelo nome. A classificação de embarcação muda o rótulo para **Nome da embarcação** e exibe tipo de embarcação e número IMO. Endereço e contato no local são opcionais. **Informações complementares** reúne o código usado pelo cliente e as observações. O código interno é gerado separadamente. O mesmo formulário atende aos atalhos de Solicitações, Propostas e OS. **Salvar e selecionar** mantém a instalação no cadastro do cliente mesmo que o usuário descarte o formulário de origem (RN-CLI-001–004, RN-INS-001–008, UX-02).

Detalhe: cabeçalho cliente + status, editar; abas Resumo/Dados, Equipamentos, Propostas e OS, Certificados, Acesso ao portal. Contatos e endereços no resumo/dados, histórico sob demanda. Ações Novo equipamento/Nova proposta levam aos mesmos formulários com cliente preselecionado e validado. Acesso ao portal: criar/ativar/desativar conta única; enviar ou orientar definição segura de senha via mecanismo configurado, nunca exibir senha existente. Não compartilhar credenciais.

### ATV-01 / ATV-02 / ATV-03

Lista: busca TAG, série, identificador interno e nome; filtros cliente, tipo, endereço/instalação, situação e prazo por serviço. Mostrar cliente, identificação, tipo, local, situação. Se filtro por prazo, apresentar serviço e próxima intervenção correspondentes; sem único vencimento genérico quando houver vários. Detalhe: cadastro e especificações, intervenções por serviço, certificados e histórico. Exibir ausência de prazo como “Não definido”.

Cadastro inicial e edição básica: cliente, tipo, identificação interna, TAG, série, demais dados comuns, unidade do cliente e observações. A seção própria Especificações técnicas no detalhe abre inicialmente recolhida e possui ação de edição para usuário autorizado. Renderiza os campos tipados da versão vinculada ao equipamento; valida apenas valores informados, com indicação das informações aplicáveis à futura conferência/aprovação. Permitir cadastrar/selecionar diretamente no recebimento ou na execução em campo pelo mesmo fluxo básico, com cliente autorizado preselecionado. Alertar possíveis coincidências por TAG/série/identificação no cliente, respeitando casos de identificadores ausentes. Configuração de tipos em CFG-01 não altera registros históricos.

## 7. Propostas e ordens de serviço

### PRO-01 a PRO-03

Lista: número, cliente, data, valor (se autorizado), validade, revisão vigente, status, filtros e ação Nova proposta. O editor único reúne Dados da proposta, Itens e serviços, Resumo financeiro, Escopo e condições, Responsabilidades das partes e Condições adicionais. A apresentação do PDF é automática. Permitir item genérico (serviço + tipo + quantidade) sem cadastrar cada ativo. Validar decimais no servidor; preço sugerido não sobrescreve negociação. Ações salvar rascunho, prévia, gerar PDF, registrar envio/decisão de cliente. Não exigir aprovação pelo portal nem envio automático.

Detalhe: revisão vigente e histórico, PDF oficial, aprovação manual com evidência/autor/data, criar nova revisão, gerar OS quando elegível. Registros de aprovação pertencem à revisão exata; não reusar aprovação para conteúdo alterado. Aprovação tardia e múltiplas OS contra proposta seguem PV-10; não inventar saldo automático complexo.

### OS-01 / OS-03

Lista: número, cliente, local, responsável, previsão, andamento operacional, pendências e certificados publicados/previstos quando houver denominador confiável. Filtros cliente, período, técnico, situação e pendências autorizadas. Técnico pode usar filtro “Minhas OS”. Mostrar Nova OS apenas com criação direta permitida e autorizada. Com exigência ativa, o primeiro aceite gera a OS. Editor: cliente, contatos/local, modalidade planejada, responsáveis, prazos, itens específicos ou genéricos, autorização. Salvar rascunho e liberar são ações distintas. Revisão exige motivo; rascunho de revisão não substitui a vigente.

### OS-02 — central de trabalho

```text
Ordens de serviço / OS 14710
OS 14710 · Revisão vigente 01              [Registrar execução]
Cliente / responsável / local / previsão
Operacional: Em execução | Comercial: 1 divergência | Técnica: Parcial
Previstos 3 | Executados 2 | Documentos publicados 1/2 elegíveis*
[Resumo] [Planejamento] [Execuções] [Divergências] [Certificados] [Histórico]
---------------------------------------------------------------
Conteúdo da aba selecionada (paginação e ações contextuais)
```

* Exemplo fictício; distinguir denominador planejado, executado, documento exigido e elegível; se indefinido, exibir quantidade sem percentual. Não misturar serviços sem documento com certificados pendentes. Estados dimensionais não substituem status de cada item.

- Resumo: dados principais, próximas ações, contagem e pendências com link para a aba correspondente.
- Planejamento: revisão vigente, itens e quantidades, origem proposta, autorização. A DEV-027 permite criar revisão justificada em painel lateral, continuar a edição em página dedicada e conferir diferenças antes da liberação. O rascunho é identificado na central enquanto a anterior segue vigente.
- Recebimento: atalho para REC-01 e histórico dos eventos de custódia associados à OS.
- Execuções: itens de serviço por equipamento com modalidade de campo/laboratório, data real, técnico, local e situação. A ação Registrar execução abre o registro individual e o resumo acumulado facilita a comparação.
- Comparativo (DEV-025): previsão, identificação, quantidade executada correspondente, saldo aberto e divergências lado a lado com motivo, data, responsável e link para a execução. A DEV-026 permite Avaliar divergência e consultar seu Histórico por painel lateral. Impacto, necessidade de novo aceite comercial, necessidade de revisão da OS e alcance do impedimento são avaliados independentemente. Exibe a última decisão e a condição de publicação.
- Certificados: documentos por ocorrência, status, classificação, aprovação/pendência e publicação individual; atalhos para CER-02/CER-03. Um documento apto não aguarda toda a OS.
- Revisões: lista de versões, estados, responsáveis, datas, motivo, diferenças, divergências vinculadas e autorizações. Ações Visualizar e Comparar; versões fechadas em somente leitura. Em rascunho, ações Continuar revisão, Comparar revisões, Liberar revisão e Abandonar revisão conforme as permissões. Comparativo permite iniciar a revisão a partir de diferença encaminhada ou associá-la ao rascunho.
- Histórico: eventos auditáveis pertinentes conforme permissão.

Encerrar OS apenas conforme RN-OS-013 e regras aplicáveis; mostrar pendências concretas e distinguir ações que podem ser resolvidas. Cancelamento motivado sem apagar execuções ou invalidar certificados automaticamente. Retomada depende PV-02.

## 8. Execução em campo e conciliação

REC-01 lista a situação física por equipamento e atendimento. Antes do aceite, registrar a entrega na solicitação salva e permitir devolução sem OS. Permitir pesquisar/selecionar ou cadastrar o equipamento com dados básicos e registrar a identificação e integridade recebidas. O aceite associa a OS ao histórico original, sem liberar a execução. Em atendimento em campo, recebimento físico é opcional.

EXE-01: página otimizada para celular. Cabeçalho OS/cliente, modalidade, local, data real, técnico, referência à revisão liberada. Em campo não mostrar recebimento/devolução obrigatório; laboratório exibe controle físico quando aplicável. Lista de itens planejados e efetivamente registrados, com estado explícito e ação “Registrar item”. Ações: identificar ativo para item genérico, registrar serviço previsto, adicionar item, substituir equipamento, registrar não localizado/não executado. Cada alteração grava origem quando conhecida, motivo e evidências aplicáveis. Identificação de equipamento para previsão genérica não é automaticamente divergência; não classificar saldo parcial como redução definitiva antes do fechamento.

EXE-02: ativo/serviço, datas reais, modalidade, classificação efetiva, status, observações, registros técnicos, resultados metrológicos da execução e anexos (planilha externa/fotos). O técnico autorizado pode complementar as especificações permanentes do próprio equipamento durante o atendimento, preservando os dados formalizados. Se informação obrigatória ainda faltar, salvar rascunho quando permitido e identificar pendências. Registrar autorização com data verdadeira, forma, responsável e alcance. Não bloquear registro de fatos por falta de autorização; execução física permanece sujeita às normas e procedimentos. Interface diferencia “Registro salvo” de “Serviço autorizado”. Ações de refazer/corrigir preservam história. Botão Elaborar certificado somente para item/documento elegível ao rascunho; não exigir OS conciliada para começar. PDF importado segue mesma aprovação.

DIV-01: lista por tipo, itens afetados, impacto comercial/técnico, estado, motivo, responsável. Detalhe apresenta lado a lado planejamento e fato real, evidência e eventos. Decisões permitidas: vincular correspondência, solicitar autorização, resolver com justificativa/evidência, encaminhar revisão de OS, marcar impedimento conforme competência. Não oferecer botão genérico para ignorar pendência. Exibir se bloqueia determinado documento ou toda OS por impacto formal. Reprocessar não cria duplicatas. Validação PV-01 define quais atos exigem prévia autorização e quem pode resolver.

```mermaid
flowchart TD
 A[OS liberada] --> B[Registrar execução]
 B --> C[Registrar item real]
 C --> D{Há divergência?}
 D -->|Sim| E[Registrar motivo e evidência]
 D -->|Não| F[Elaborar certificado]
 E --> F
 E --> G[Conciliar e revisar OS se necessário]
 F --> H[Conferência e aprovação]
 H --> I{Documento apto?}
 G --> I
 I -->|Sim| J[Publicar individualmente]
 I -->|Não| K[Mostrar pendências aplicáveis]
 K --> H
```

O ramo de conciliação só condiciona publicação se aplicável ao documento; a representação não exige concluir todos os ramos da OS para publicar.

## 9. Certificados — principal módulo

CER-01: fila única com filtros/atalhos Rascunhos, Para conferir, Para aprovar, Devolvidos, Aprovados/Preparando publicação (estado de processamento quando aplicável, não novo enum sem decisão), Publicados, Histórico. Busca número, TAG, série, cliente, OS; filtros classificação, modelo, situação, período e próxima intervenção. Colunas número (ou rascunho sem número definitivo), cliente, equipamento, classificação, revisão, situação e data. Filtros e ações de acordo com permissões; não incluir rascunhos no portal. Nova emissão inicia com seleção de item real de execução autorizado, ou parte do próprio item; não criar documento órfão.

CER-02: editor dedicado, dividido em seções acessíveis por navegação interna, sem modais gigantes. Cabeçalho com OS/item, cliente, modelo, revisão e situação; ação Salvar rascunho. Seções:
1. Identificação: cliente/ativo/OS/datas e classificação efetiva, dados reaproveitados como snapshot do rascunho; alterações controladas, sem atualizar documento publicado.
2. Procedimento e condições ambientais: campos do modelo aprovado.
3. Padrões e rastreabilidade: linhas manuais estruturadas, sem cadastro central nem checagem automática de validade.
4. Resultados: tabela de entradas manuais conforme modelo, teclado acessível, unidades explícitas e formato local; validar formato e obrigatoriedade, não recalcular metrologia. Preservar precisão conforme modelo homologado; não presumir arredondamento.
5. Observações e próxima intervenção: data opcional, fonte/periodicidade quando aplicáveis, sem sugerir 12 meses por padrão.
6. Prévia: PDF e lista de pendências, encaminhar para conferência/aprovação.

Modo importação: metadados, classificação, arquivo PDF, estado de assinatura e QR conforme procedimento homologado; mesmos controles de revisão e publicação. PDF externo já assinado não pode ser alterado automaticamente. Quando fluxo não homologado, registrar impedimento explícito; não simular QR válido.

CER-03: visão do certificado/revisão com prévia de PDF, metadados, responsável e pendências. Ações distintas conforme autorização e situação: conferir, devolver com motivo, aprovar conteúdo exato, publicar, criar revisão, cancelar. Se conferência não for separada conforme procedimento, respeitar configuração e autorização; não impor dupla aprovação universal. Emissão/publicação assíncrona: estado visível, atualizar sem refresh total quando viável, mensagem de falha sem marcar como publicado. PDF final e hash preservados; mudança material exige nova aprovação. Publicação de nova revisão substitui anterior apenas após sucesso. Cancelamento não reativa automaticamente versão anterior. Em revisão publicada, botões de edição ausentes; nova revisão abre rascunho distinto. Histórico informa número, revisão, data, situação, justificativa e responsável; acesso restrito conforme policy. Conferir RN-CER/RN-REV/RN-QR.

## 10. Portal e validação pública

| ID | Rota relativa a `/portal/{tenant}` | Tela / função |
|---|---|---|
| POR-01 | `/login` | Acesso e recuperação segura |
| POR-02 | `/` | Certificados recentes e atalhos; sem dashboard avançado |
| POR-03 | `/certificates` | Busca, filtros, seleção e download individual/ZIP |
| POR-04 | `/certificates/:id` | Detalhe vigente, situação e histórico autorizado |
| POR-05 | `/assets` | Equipamentos, filtros e prazos por serviço |
| POR-06 | `/assets/:id` | Identificação, intervenções e documentos publicados |
| POR-07 | `/account` | Dados da conta e credenciais |
| PUB-01 | `/certificate-verification/{token}` (rota pública) | Consulta da situação da revisão exata |

POR-03: default publicados vigentes; colunas certificado, equipamento/TAG quando disponível, serviço, data, próxima intervenção e download. Filtros número, TAG, série, unidade/instalação, OS, prazo. Seleção em lote indica quantidade e escopo (página atual por padrão; se selecionar mais, tornar explícito). ZIP em preparação mostra estado e entrega autenticada temporária; autorizar cada arquivo na preparação e entrega; se estado/acesso mudar, não entregar lote inválido, orientar nova seleção. Não incluir históricos no ZIP padrão. No celular, cards ou linhas responsivas com os mesmos dados essenciais e botão de download acessível. Histórico mostra substituído/cancelado com destaque; download de versões antigas depende PV-07 (desabilitado por padrão).

POR-05/06: prazos por equipamento + serviço, com “Vence hoje”, “Vencido”, “A vencer”, “Não definido” ou pendência de confirmação conforme BRD. Não representar prazo vencido como certificado falso. Sem gráficos de vencimentos, lembretes, acompanhamento operacional ou aprovação comercial.

PUB-01: título “Verificação de certificado”, identidade emissora e metadados autorizados, número e revisão quando permitidos, situação (vigente/substituído/cancelado), data de emissão e próxima intervenção apenas se aprovada para divulgação. Token reservado/rascunho ou desconhecido: não confirmar autenticidade nem revelar dados privados. Não exibir resultados técnicos, cliente, TAG ou outros dados sensíveis por padrão (PV-06). Sem link de download; orientar acesso ao portal. A consulta confirma registro da revisão, não integridade de qualquer cópia em papel. QR e hash não equivalem a assinatura digital. URL estável, rate limit, projeção mínima; não indexar dados sensíveis. Tenant desativado segue política a homologar.

## 11. Configurações e administração

CFG-01: tipos de equipamento, código, situação, campos ordenados, tipo/unidade/obrigatório na conferência/aprovação e prévia. Alteração de schema cria versão conforme modelagem, não reinterpreta dados emitidos. CFG-02: listagem do catálogo com pesquisa e filtros; categorias acessíveis por ação contextual na rota `/settings/services/categories`. Cadastros e edições em painéis laterais, código interno automático, descrição, preço sugerido e unidade de cobrança, modalidade, compatibilidade geral ou por tipos específicos, exigência de ativo/documento/aprovação e classificação padrão. Ações contextuais de ativação/desativação com confirmação. Certificado importado como documento esperado inicial por classificação; modelos nativos após homologação. Classificação efetiva no item. CFG-03: dados de uma empresa por tenant, logo, endereço, contatos, informações de acreditação e responsáveis conforme escopo. Sem gestão de CNPJ faturador adicional. CFG-04: usuários/papéis/permissões e autorizações técnicas com validade/escopo; não confiar em ocultação de menu. CFG-05 apresenta uma linha para Propostas, uma para Ordens de Serviço e uma para Certificados, com prévias e ação Editar. O painel lateral permite ajustar o formato. Em Certificados, a opção Separar a numeração por acreditação oferece dois formatos editáveis, um para cada classificação. Mais opções de formato reúne dígitos e sufixo. A primeira configuração permite definir o contador inicial. Para sequências ativas já salvas, o menu ao lado de Editar permite ajustar o contador da finalidade escolhida, com motivo e confirmação central. A página não permite cadastrar, selecionar ou trocar sequências livremente. Chaves internas e reservas ficam fora da interface. AUD-01: filtros por período, ação, usuário e entidade autorizada; detalhe somente leitura, sem dados secretos. ADM-01: administração de tenants, contexto separado, não conceder acesso a dados de clientes por padrão.

**Integrações** aparece após Empresa para quem possui `company.manage`. Duas linhas no computador e cartões no celular mostram remetente ou presença do webhook, situação e último teste no fuso da empresa. O formulário lateral aceita configuração completa, inclusive desativada. A senha e a URL gravadas nunca são exibidas. Na edição, deixar a credencial em branco preserva o valor se a conexão não mudar. O descarte considera também a digitação isolada da credencial. A desativação e cada teste exigem confirmação. Na falha, **Ver orientação** mostra a correção recomendada. **Ver exemplo de teste** mostra o JSON fixo do Chait.

## 12. Critérios de aceite de UX e segurança

| ID | Cenário verificável |
|---|---|
| UX-01 | Listagem abre sem formulário de cadastro; criar/editar sob demanda preserva filtros ao voltar. |
| UX-02 | Criar cliente com endereço principal sem acessar cadastro de unidades; adicionar outra instalação no mesmo contexto. |
| UX-03 | Criar proposta para 20 instrumentos genéricos sem cadastrar 20 ativos. |
| UX-04 | Criar OS direta apenas com política comercial permissiva, permissão e justificativa/autorização aplicáveis. |
| UX-05 | Em celular, registrar equipamento adicional e não localizado em campo sem recebimento obrigatório ou nova OS. |
| UX-06 | Revisão de OS não altera fatos registrados; diferença e motivo permanecem visíveis. |
| UX-07 | Documento apto pode publicar com outra pendência independente; bloqueio aplicável explica o motivo. |
| UX-08 | Editor nativo reaproveita dados e permite inserir resultados/padrões manuais; não faz cálculo metrológico. |
| UX-09 | Importação de PDF assinado não o modifica automaticamente; fluxo pendente não simula publicação. |
| UX-10 | Revisão publicada abre somente leitura; revisão nova ainda não publicada não muda status vigente anterior. |
| UX-11 | Falha/latência em PDF ou ZIP mostra feedback, não duplica ação nem informa sucesso falso. |
| UX-12 | Portal filtra por TAG, série, OS, unidade e prazo; baixa PDFs vigentes autorizados; ZIP não vaza arquivos. |
| UX-13 | QR de revisão substituída/cancelada informa situação correta; consulta pública não fornece PDF. |
| UX-14 | Vencimento por serviço não é confundido com autenticidade; data ausente não vira vencida. |
| UX-15 | Perfis sem permissão não veem ações nem conseguem executá-las via URL/requisição direta, inclusive cruzando tenants/clientes. |
| UX-16 | Estados de loading, vazio, erro, sucesso, foco/teclado e responsividade verificados em fluxos principais. |
| UX-17 | Testar listas com volume representativo, medir consultas/latência e remover N+1 antes de mascarar com loader. |

## 13. Decisões propostas e limitações

- Paleta, sidebar, agrupamento de abas, 25 linhas e meta de latência permanecem conforme homologações aplicáveis. Os grupos e destinos de navegação da seção 3.1 foram aprovados no ajuste da DEV-011. Endereços integrados seguem a arquitetura existente; não remover `customer_locations` da modelagem.
- Os wireframes de módulos continuam sendo propostas conceituais. A DEV-005 entregou o shell e uma demonstração visual isolada. Validar fluxos de negócio com comercial, técnico e signatário nas etapas respectivas e preservar o padrão visual homologado.
- Pendências PV-01 a PV-12 do BRD continuam válidas, principalmente autorização em campo, encerramento de OS, modelos de manômetro, aprovação/assinatura, QR em PDF importado, metadados públicos e download histórico. Laudo multiativo permanece questão de modelagem a validar. Não ampliar escopo para resolver hipótese sem aprovação.
- A organização visual exige testes de performance, acessibilidade e segurança nos fluxos reais. A demonstração não homologa módulos de negócio.

## 14. Próxima etapa

Planejamento de desenvolvimento incremental por fatias verticais, com dependências, critérios de aceite e testes vinculados a RF/RN/UX. Priorizar infraestrutura segura e uma jornada completa de certificado publicado (cliente → ativo → OS → execução → certificado → portal/QR), sem construir todos os CRUDs antes de validar a experiência. Manter os documentos anteriores e manter este mapa como referência no `AGENTS.md` da raiz.

### Registro incremental DEV-009 — CLI-01/02/03

Menu Clientes no painel empresarial. CLI-01 ocupa a área de trabalho com tabela, filtros, busca, ordenação e paginação; clique no registro abre o detalhe. CLI-03 usa página dedicada para identificação, endereço principal e adição expansível de contatos/localizações. CLI-02 apresenta dados, situação, endereço principal e abas **Contatos** e **Unidades e instalações**, com tabelas e painéis laterais para adição/edição. Ações de ativar/desativar agrupadas em menu contextual com confirmação. Em celular, as descrições de linha mostram e-mail, telefone, tipo e endereço quando as colunas correspondentes estão ocultas. As demais abas previstas no mapa serão disponibilizadas apenas em suas tarefas autorizadas.

### Padronização global de alertas e feedback visual

Aplicável aos painéis SaaS e empresarial, incluindo CFG-01 e os módulos operacionais subsequentes (UX-11, UX-15 e UX-16). A identidade visual da SEND permanece na paleta nativa do Filament.

| Estado | Cor | Duração |
|---|---|---|
| Sucesso | Verde | 4 segundos |
| Erro | Vermelho | Persistente até fechar |
| Aviso | Amarelo/âmbar | Persistente quando exigir atenção |
| Informação | Azul | 4 segundos |

As notificações usam ícones semânticos, títulos objetivos, mensagens curtas e botão de fechar acessível por teclado. Alinhamento superior direito no desktop, largura disponível no celular. Pausa nativa de duração durante foco ou interação.

Confirmações usam modais centrais, título específico e consequências explícitas, com Cancelar neutro e confirmação na cor primária para ações não destrutivas ou vermelho para ações destrutivas/revogação. O processamento nativo impede acionamento repetido enquanto a solicitação estiver em curso. Erros de validação aparecem junto aos campos e preservam a edição; erros recuperáveis mantêm o formulário aberto. Credenciais e tokens preservam as regras de segurança de autenticação.

Erros de transporte e respostas inesperadas recebem feedback persistente no próprio painel, inclusive quando a conexão impede outra solicitação. Detalhes técnicos permanecem no servidor. Cada operação emite somente o feedback correspondente. Em caso de sessão expirada, manter o aviso no painel e orientar a recuperação.

#### Saída de formulários e diálogos do navegador (RF-16, RN-AUD-007, UX-16)

Em todos os módulos, inclusive os futuros, são proibidos `alert()`, `confirm()`, `prompt()` e `wire:confirm`, inclusive quando gerados por bibliotecas. Para confirmar uma ação, usar `requiresConfirmation()` ou modal do Filament. Se a ação exigir dados, usar campos validados no próprio formulário.

| Ação | Comportamento esperado |
|---|---|
| Cancelar ou navegar sem alterações, inclusive após salvar | Seguir diretamente para o destino. |
| Cancelar, usar o menu, seguir um link na mesma aba, trocar de empresa ou sair da conta com alterações pendentes | Abrir uma única confirmação **Descartar alterações?** no sistema. |
| **Continuar editando** ou Escape | Manter a página, os valores e os erros. Devolver o foco ao acionador. |
| **Descartar e sair** | Retomar a ação original uma vez, sem salvar e sem exibir outro aviso. |
| Abrir outra aba ou baixar um arquivo sem sair da página | Manter a edição sem pedir descarte. |

A única exceção é o aviso de `beforeunload` controlado pelo navegador quando o usuário fecha ou recarrega a aba ou usa os controles de navegação do próprio navegador com alterações pendentes. O botão **Cancelar** do sistema não se enquadra nessa exceção, mesmo quando usa o histórico para voltar.

Nas páginas dedicadas, o componente `filament.components.discard-changes` usa o estado salvo pelo Filament. Páginas personalizadas com `HasUnsavedDataChangesAlert` devem chamar `rememberData()` após preencher o formulário e após gravar com sucesso. Uma falha de validação mantém a proteção ativa. Testar o fluxo em **Homologação visual → Formulário completo** e em uma página de cadastro real com dados fictícios, no desktop e no celular. Verificar Tab, Enter, Escape e ausência de diálogos do navegador em toda ação interna.

O hook compartilhado `filament.components.unsaved-changes-setup` evita duplicar a proteção de saída do Filament nas páginas que possuem o modal de descarte. A confirmação permanece válida durante a navegação, inclusive se a saída demorar. Se o usuário voltar a interagir com a página ou restaurá-la pelo histórico, a proteção volta a funcionar. O teste de navegador deve incluir uma saída deliberadamente atrasada após a confirmação.

A página **Homologação visual → Estados da interface** (`/app/{tenant}/preview/estados`) apresenta os quatro estados de notificação, confirmações normal e destrutiva, validação de campos, recuperação e estados vazios. Verificar responsividade, foco, Tab, Enter, Escape e confirmação sem duplicação.

### Registro incremental DEV-011 — ATV-01/02/03

Menu Equipamentos e Instrumentos, com identificação interna visível, pesquisa por nome, código, TAG e série, filtros por cliente, tipo, localização e situação, ordenação e paginação. Em celular, os dados de identificação e relacionamento aparecem na descrição da linha junto à situação e às ações contextuais. Cadastro e edição em página dedicada reutilizável, com campos técnicos declarativos da versão associada, cliente preselecionado quando a entrada parte da aba Equipamentos e instrumentos de CLI-02, e alerta de coincidências com links para os equipamentos encontrados. O detalhe apresenta os dados comuns, a localização e as especificações da versão registrada. As ações de situação usam modais centrais com consequências explícitas. A entrada em um novo schema após mudança concorrente requer confirmação e preserva valores de campos cuja definição permanece idêntica. Ver [evidências DEV-011](evidencias/DEV-011/README.md).

### Ajuste de homologação DEV-011

Cadastros agrupa Clientes e Equipamentos e Instrumentos. O cadastro inicial e a edição básica de equipamentos são independentes da seção Especificações técnicas do detalhe, com edição própria e proteção do schema associado. Comercial e Operacional serão exibidos conforme os módulos previstos na seção 3.1 forem efetivamente implementados. Ver [relatório e evidências dos ajustes](evidencias/DEV-011-Ajustes/README.md).

### DEV-014 — Operacional → Ordens de serviço

O grupo Operacional aparece antes de Cadastros para o usuário autorizado. As rotas abaixo são relativas a `/app/{tenant:slug}`.

| Tela | Uso na homologação |
|---|---|
| OS-01 · `/work-orders` | Listagem paginada, pesquisa por número, cliente ou pedido, filtros por situação, cliente, responsável e previsão de entrega, opção Minhas OS. |
| OS-03 · `/work-orders/create` | Nova OS direta em página dedicada apenas quando a empresa permitir. Ao selecionar o cliente, o formulário sugere a primeira opção disponível de responsável, contato solicitante e endereço ou instalação. Os campos permanecem editáveis. Cliente e justificativa são necessários para salvar o primeiro rascunho. |
| OS-03 · `/work-orders/{record}/edit` | Editar rascunho, adicionar e remover itens. O cliente fica fixo após a criação. Serviços filtram tipos e equipamentos compatíveis. Cada item admite seu próprio local e modalidade. |
| Conferência · `/work-orders/{record}` | Revisar dados salvos e pendências. Liberar OS abre confirmação com nome do autorizador, meio, data e hora locais e referência fictícia. Após a confirmação, a página mostra a revisão 00 em consulta. |

Na criação da OS, **Cadastrar novo cliente** abre apenas a identificação básica. A seleção segue as mesmas regras de preenchimento automático da busca. Depois de salvar o primeiro rascunho, o cliente permanece fixo. Com um cliente ativo selecionado, **Cadastrar novo contato** e **Cadastrar unidade ou instalação** vinculam os dados diretamente ao cadastro desse cliente. Uma instalação criada em **Local previsto para este item** é selecionada apenas naquele item.

Em cada item, **Cadastrar novo serviço** usa o formulário do catálogo e cria um serviço ativo, com as mesmas regras de compatibilidade, modalidade, preço e documentação. Categorias e tipos de equipamento continuam em Configurações. Os atalhos exigem a permissão do cadastro de origem. **Salvar e selecionar** grava o cadastro permanentemente, mesmo se o usuário descartar a OS. Cancelar um painel alterado pede confirmação e mantém os demais dados da OS. Edição e inativação continuam nos módulos de origem.

Após escolher o serviço, a seção Itens e serviços apresenta **Por quantidade** como opção inicial para serviços que exigem equipamento. O usuário informa tipo e quantidade sem precisar identificar cada unidade. Em **Selecionar equipamentos**, a busca aceita código, nome, TAG ou série. A lista inclui apenas ativos compatíveis do cliente da OS. A seleção múltipla gera um item por equipamento ao salvar. Serviços que dispensam equipamentos preservam a opção **Sem equipamento**.

Em **Selecionar equipamentos**, quem pode cadastrar ativos encontra **Cadastrar novo equipamento**. O painel lateral reaproveita o cadastro básico, fixa o cliente da OS e sugere o tipo já indicado ou o único compatível. **Salvar e selecionar** grava o equipamento no cadastro permanente e o adiciona à seleção atual. O vínculo com a OS só é gravado ao salvar o rascunho. O recebimento físico continua independente.

A gravação do rascunho mantém a OS sem número e sem autorização de execução. A consulta da revisão 00 limita-se ao planejamento e à autorização registrada. A central operacional OS-02 permanece fora da DEV-014. Ver [evidências](evidencias/DEV-014/README.md).


### DEV-015 — Central da OS e visitas técnicas

Após a liberação, a consulta apresenta Resumo, Planejamento e Execuções. Histórico aparece para quem possui `audit.view`. O resumo mostra o andamento operacional, os totais de execuções por situação e as quantidades planejadas por serviço e unidade. O planejamento utiliza o snapshot liberado. A lista de execuções mostra modalidade, local, técnico, início, término e situação, com paginação e acesso ao atendimento correspondente.

A nomenclatura **Registrar execução** foi aprovada para ambos os atendimentos, em campo e em laboratório. Registrar execução abre EXE-01 em página dedicada, com cliente e revisão de referência, modalidade, responsável, instalação do cliente ou local efetivo informado, horários reais opcionais e observações. Um atendimento iniciado ou concluído coloca a OS em execução. Execuções abertas admitem início e execuções em andamento admitem conclusão, por ações com confirmação e validação de horário. O usuário pode lançar atendimentos passados, preservando o horário e autor do registro. O filtro Minhas OS considera a responsabilidade pela OS ou por uma das execuções.

A permissão `executions.record` permite consultar OS liberadas da empresa ativa e registrar execuções próprias. Atribuir outro responsável exige também `work_orders.assign`. O fluxo fica disponível nas demonstrações autorizadas. A tela aplica a confirmação compartilhada de descarte de alterações. Os itens reais e registros técnicos são disponibilizados na DEV-016 e a custódia na DEV-017. O registro separado de atendimento desta etapa foi posteriormente retirado da interface pela homologação da DEV-016. Ver [evidências](evidencias/DEV-015/README.md).


### DEV-016 — Execução individual por equipamento e serviço

A aba Execuções da central da OS abre os itens planejados, com identificação quando disponível, quantidade, situação e ação Registrar execução. Equipamentos já atendidos permitem abrir a ocorrência registrada diretamente. O técnico identifica os ativos de previsões genéricas e registra equipamentos ou serviços adicionais pela ação contextual. A lista das ocorrências mostra dados reais, técnico, modalidade, data e diferenças pendentes de avaliação. Modalidade, local e responsável são apresentados diretamente nos serviços registrados.

EXE-02 abre em página dedicada com serviço, equipamento, situação, datas reais, classificação e registro técnico manual. A opção Cadastrar novo equipamento reaproveita o painel lateral do cadastro básico, fixando o cliente da OS. As especificações permanentes têm edição própria autorizada. Fotos, planilhas e PDFs são anexados por ação contextual, com download privado. Cada alteração do registro técnico cria versão auditada quando o conteúdo muda. Repetir um serviço cria nova ocorrência. A divergência exige motivo e permanece sujeita à autorização aplicável.

A interface usa **Registrar execução** para o trabalho individual, inclusive serviços de laboratório ou sem equipamento. Na homologação, foi aprovada a retirada da ação separada de registro de atendimento. A execução individual contém modalidade, local, técnico e datas reais. A estrutura de contexto é preenchida automaticamente em cada registro, sem seleção de visita. Ver [evidências](evidencias/DEV-016/README.md).

### DEV-017 — Recebimento de equipamentos

No grupo Operacional, REC-01 lista a última situação de custódia de cada combinação de atendimento e equipamento. A pesquisa e os filtros permitem localizar cliente, solicitação, OS, equipamento e situação. O atalho Recebimento da OS abre a mesma lista filtrada. Registrar recebimento abre um painel lateral para selecionar solicitação ou OS e um ou mais equipamentos do cliente. No detalhe da solicitação salva, o painel fixa a origem. A seção de recebimento mostra o histórico individual e o atalho Consultar e devolver. O cadastro básico rápido permite adicionar equipamento ainda desconhecido. Data real, contato, observações de integridade e evidência privada ficam no evento. A confirmação de descarte protege o preenchimento pendente.

As ações contextuais apresentam conferência, liberação para devolução, devolução e histórico conforme a situação e as permissões. A execução individual de laboratório apresenta a situação de custódia e o atalho para REC-01. A permissão de registro é `asset_custody.record`. A custódia é opcional em campo. Ver [evidências](evidencias/DEV-017/README.md).

### DEV-018 — Próxima intervenção por equipamento e serviço

EXE-02 apresenta Próxima intervenção para o serviço executado com equipamento identificado. Os campos incluem data prevista opcional, origem, periodicidade opcional e observações ou justificativa. A alteração de uma definição já registrada utiliza o mesmo controle de versões do registro técnico, com motivo obrigatório. A seção de versões exibe o histórico das definições e das datas de referência.

No detalhe do equipamento, a seção Próximas intervenções apresenta uma linha por serviço, com última ocorrência por data real, próxima intervenção em destaque, situação relativa à data civil da empresa e ação Histórico. O filtro de prazo atua nos serviços do equipamento. O painel lateral Histórico apresenta as ocorrências do serviço selecionado, com data, condição, origem, periodicidade, observações e atalho autorizado para a execução. No celular, cada linha se adapta em um bloco com os mesmos dados essenciais. A indicação de confirmação técnica pendente aparece uma vez na seção. A ausência de data e as ocorrências ambíguas recebem indicação própria. A origem confirmada será integrada ao fluxo documental e de aprovação. Ver [evidências](evidencias/DEV-018/README.md) e [ajuste visual](evidencias/DEV-018-Ajustes/README.md).

### DEV-019 — Certificado de manômetro não acreditado

CER-01 apresenta os rascunhos na navegação Operacional > Certificados, com busca por cliente, equipamento e OS. Elaborar certificado abre a seleção breve de uma execução realizada com equipamento identificado, classificação não acreditada e modelo nativo definido no serviço. O atalho da execução individual abre a elaboração contextual ou o rascunho existente. O serviço de demonstração pode configurar o modelo nativo não acreditado no catálogo.

CER-02 abre a revisão 00 em página dedicada, com identificação da OS, cliente, equipamento, serviço e data real. O editor mantém abas Procedimento, Padrões e rastreabilidade, Resultados de calibração e Observações e datas. As linhas de resultados e padrões são manuais e os dados já registrados na execução e previsão de intervenção são aproveitados ao criar o rascunho. O botão Salvar rascunho grava o conteúdo versionado; Prévia PDF abre a versão salva em rota autenticada, identificada como rascunho de demonstração sem validade técnica. A conferência, assinatura, numeração final e publicação pertencem às próximas etapas. Ver [evidências](evidencias/DEV-019/README.md).

### DEV-020 — Conferência e aprovação

CER-01 apresenta as situações Rascunho, Para conferir, Para aprovar, Devolvido e Aprovado, com filtro de situação. Para conferir e Para aprovar são projeções do estado aguardando aprovação conforme o evento de conferência.

No editor, Enviar para conferência salva o conteúdo, verifica as pendências e registra o PDF candidato. A página mostra as ações disponíveis de acordo com a situação e as permissões efetivas. A conferência e a aprovação consultam o PDF candidato persistido e os dados em leitura. Devolver exige uma descrição das correções necessárias. A reabertura após aprovação pede motivo e registra a invalidação. Histórico abre painel lateral com eventos, autoria, data, motivo, autorização técnica e arquivos candidatos. O rascunho pode atualizar as especificações permanentes vinculadas quando complementadas no equipamento. Ao aprovar, a interface apresenta o responsável pela conferência e aprovação. Ver [evidências](evidencias/DEV-020/README.md).

### DEV-021 — Geração e publicação segura

CER-01 acrescenta a situação Publicado e apresenta a numeração atribuída ao certificado. CER-03 permite Publicar certificado após aprovação do candidato numerado. A confirmação nativa explica a publicação de demonstração; durante o processamento, a página atualiza o estado da solicitação. Falha apresenta a mensagem e permite tentar novamente. O certificado publicado permanece em leitura, com data de publicação, integridade registrada, Visualizar PDF, Baixar PDF e histórico. A próxima intervenção do equipamento passa a apresentar a confirmação proveniente do certificado vigente publicado. A página pública de consulta pelo QR pertence à DEV-022. Ver [evidências](evidencias/DEV-021/README.md).

### DEV-022 — Verificação de certificado

PUB-01 abre a URL do QR sem login. A página responsiva apresenta o resultado do registro, situação vigente, número, revisão, emissor e data de emissão do snapshot. A mensagem de demonstração sem validade técnica permanece visível. A resposta para token desconhecido, reservado ou indisponível informa que não foi localizada uma revisão publicada; limite excedido informa aguardar nova consulta. O prazo e os dados privados permanecem no acesso autorizado. Não há link para PDF na página pública. Ver [evidências](evidencias/DEV-022/README.md).

**Ajuste aprovado para DEV-033:** a modalidade PDF externo disponibilizará a ação Baixar QR Code (PNG) da revisão preparada, antes de importar o PDF final para conferência e aprovação. A inserção externa deve respeitar o procedimento de assinatura homologado.

### DEV-023 — Conta e portal inicial

CLI-02 apresenta a seção Acesso ao portal com situação, nome e e-mail do usuário vinculado, ou o convite pendente. Gerar convite abre painel lateral com nome e e-mail; após gerar, o link é apresentado uma vez para compartilhamento manual com o destinatário. O operador pode cancelar o convite pendente ou desativar o acesso em confirmação central. Um novo convite permite reativar ou substituir a conta vinculada, mantendo o histórico.

POR-01 abre `/portal/{tenant}/login`; `/portal/{tenant}/activate` recebe convite de uso único para definição/confirmação de senha. POR-02/03 na DEV-023 utilizam a página `/portal/{tenant}` com lista responsiva dos certificados publicados vigentes, número, revisão, equipamento, serviço, emissão e Baixar PDF. Quando a identidade possui mais de um vínculo no tenant, Selecionar cliente exige uma escolha explícita; Trocar cliente permite voltar à seleção. A ação Sair encerra o guard do portal. A página vazia informa que os certificados serão disponibilizados após publicação. O funcionário e o cliente têm autenticações e escopos próprios. Ver [evidências](evidencias/DEV-023/README.md).

### DEV-024 — Jornada integrada e revisão de UX

Na central da OS, cada execução registrada apresenta o número ou atalho do certificado associado e sua situação, quando o perfil possui autorização documental. A ação genérica Registrar execução permanece nas demais abas; na aba Execuções, usar o item planejado ou Adicionar equipamento ou serviço. No planejamento, os itens de laboratório exibem a modalidade; o endereço/instalação do cliente permanece no cabeçalho e o local efetivo na execução. Itens de campo apresentam o local planejado quando definido. O fluxo integrado demonstra recebimento, OS direta, execução, certificado, publicação, portal e devolução. Ver [evidências](evidencias/DEV-024/README.md).

### DEV-028 — Encerramento da OS

Na central da OS liberada, a aba Encerramento apresenta a situação geral e os impedimentos, seguida por Destinação dos itens planejados e Documentos obrigatórios. Cada saldo mostra quantidade prevista, executada, destinada e em aberto. O usuário autorizado pode registrar uma dispensa, não realização ou substituição conciliada em painel lateral, com dados da autorização efetivamente obtida. Documentos mostram publicação, impedimento, pendência ou destinação formal. A ação Reverter exige justificativa. Concluir OS fica disponível ao responsável com permissão quando todos os controles estão atendidos; a confirmação central exige o motivo da conclusão. A OS concluída exibe data, responsável e justificativa em leitura. Ver [evidências](evidencias/DEV-028/README.md).


### Evolução de instalações e setores (19/12/2026)

- Configurações → Instalações e setores: listagem de tipos com gestão contextual dos setores, quantidade de instalações vinculadas e ações de ativação/inativação e edição em painel lateral.
- CLI-02: instalações permanecem no cliente; tipo, nome, código externo e campos opcionais, inclusive dados de embarcação. Endereço principal permanece no cadastro do cliente.
- ATV-01/02: filtro de instalação e setor, seleção opcional dependente do cliente/instalação, cadastro rápido autorizado, histórico de movimentação no detalhe, ação em massa com seleção de equipamentos do mesmo cliente.
- OS e EXE-02: local padrão, herança ou substituição explícita no item, local efetivo e justificativa de divergências. Manter os fluxos de revisão e conciliação.
- CER-02: mostrar localização congelada da execução; ação de correção justificada no rascunho. Prévia de demonstração v3/v4 com Navio/Unidade, endereço e localização da instalação. Modelos reais serão desenvolvidos com as referências disponibilizadas no Google Drive da SEND e homologados antes do uso oficial.

### DEV-029A — Solicitação do Cliente

Em Comercial → Solicitações, a lista abre em Todas e indica quantas estão pendentes e em rascunho. A busca por cliente e os filtros de situação, cliente, responsável e período ajudam a localizar o atendimento. A página Nova solicitação mostra atendente e data automáticos, cliente, contato, unidade, prazo, observações e itens. Quando o serviço for desconhecido, basta descrever o pedido e indicar a quantidade. A seleção de equipamento ou tipo funciona mesmo sem serviço. Os demais detalhes ficam recolhidos até o usuário precisar deles.

Após salvar, o detalhe reúne itens, anexos e histórico. No rascunho, editar, anexar arquivos individualmente ou confirmar o encaminhamento ao comercial. O menu de contexto permite cancelar com justificativa enquanto a solicitação estiver em rascunho ou aguardando proposta. Gerar proposta abre PRO-02 com os dados recebidos e acesso à origem em nova aba. Só a gravação bem-sucedida da proposta encerra a conversão. Consultar os [cenários de homologação](evidencias/DEV-029A/README.md).

### DEV-029A.1 — Instruções técnicas por item

Em PRO-02, **Instruções técnicas** e **Observações comerciais** informam onde cada texto será publicado. Ambos aparecem no PDF do cliente. A OS recebe as instruções e mantém um espaço independente para a observação operacional. O detalhe da OS e o comparativo entre revisões identificam o novo campo.

Em **Registrar execução**, a seção **Instruções técnicas** aparece antes do formulário quando o item previsto contém orientações. Trocar o item atualiza o texto. Selecionar serviço adicional sem vínculo remove a seção. Execuções registradas preservam a referência original. Ver [telas em desktop e celular](evidencias/DEV-029A.1/README.md).

### DEV-029A.2 — Campos do equipamento na solicitação

Em CFG-01, **Campos técnicos** permite selecionar Fabricante e Modelo e definir **Exibir na solicitação** por campo. A prévia indica **Na solicitação** ao lado de cada dado habilitado. O controle de obrigatoriedade na conferência e aprovação funciona separadamente.

Em **Comercial → Solicitações**, cada item mostra **Dados do equipamento** apenas quando há campos configurados. O equipamento cadastrado identifica seu tipo e fornece sugestões. O atendente pode corrigi-las ou apagá-las só para esse pedido. A troca de seleção pede confirmação quando há informações a perder. O serviço pode continuar a identificar.

Em **Instruções do serviço**, registrar a faixa pedida junto aos pontos de calibração ou às observações. Rascunhos antigos com faixa preenchida conservam o campo original. Em PRO-02, **Consultar item da solicitação** abre diretamente a linha de origem para usuários autorizados. Ver [roteiro e capturas](evidencias/DEV-029A.2/README.md).

### DEV-029 — Propostas comerciais e técnico-comerciais

PRO-01 disponibiliza a lista de propostas no grupo Comercial, com cliente, modelo, validade, valor e situação Rascunho. PRO-02 usa página dedicada para seleção de cliente, modelo, itens, resumo financeiro e escopo/condições. Quantidade genérica, equipamento identificado e serviço sem equipamento seguem a compatibilidade do catálogo; os preços sugeridos podem ser negociados. Desconto por item é expresso em reais e os totais são atualizados à medida que os campos são preenchidos. Responsabilidades aparecem no modelo técnico-comercial e condições adicionais são expansíveis. PRO-03 consulta os dados salvos e permite editar rascunho. PDF, formalização e decisões serão disponibilizados nas próximas etapas. Ver [evidências](evidencias/DEV-029/README.md).

### PRO-02 e PRO-03 — localização do equipamento na proposta

Em campo, ao selecionar um equipamento, conferir unidade, setor e local exato em leitura. Se faltar unidade, a tela mostra **Localização não cadastrada** e mantém o detalhe disponível. **Cadastrar localização** ou **Editar localização do equipamento** abre o painel lateral para quem pode editar o cadastro. Salvar atualiza todas as linhas em campo do mesmo equipamento, inclusive quando a proposta ainda não foi salva. Descartar a proposta mantém a movimentação. Registrar orientações temporárias em **Instruções técnicas**.

Nos demais itens em campo, **Local de execução do serviço** é opcional. Sem escolha, o campo indica a unidade geral. Em laboratório, a localização do item fica oculta. A consulta indica os itens divergentes que precisam de conferência. Editar e salvar o rascunho para atualizar a prévia e habilitar a emissão.

### DEV-030 — PDFs e histórico de propostas

PRO-01 exibe número comercial, revisão em consulta, modelo, data, validade, valor e situação. PRO-03 permite Prévia PDF no rascunho e **Emitir proposta** por confirmação central. A revisão emitida apresenta Aguardando aprovação, Visualizar PDF, Baixar PDF e Nova revisão quando aplicável. A criação da revisão exige motivo e abre o editor de rascunho. O histórico permite consultar cada revisão e baixar seu PDF original, indicando a revisão corrente, anterior e em elaboração, com valor, autoria, data e motivo. O modelo comercial apresenta itens, escopo e condições; o técnico-comercial também apresenta as responsabilidades aplicáveis. Ver [evidências](evidencias/DEV-030/README.md).


### DEV-INT-02 · Compartilhamento no detalhe da proposta

Em PRO-03, abrir **Enviar ao cliente** para visualizar o PDF, copiar o link, escolher canais e destinos e conferir o texto por pessoa. O menu do link oferece revogação. Após decisão, a revogação permanece no detalhe. Abaixo do documento, **Histórico de envios** agrupa os resultados por lote, com filtros, detalhe protegido e reenvio individual. A rota HTTPS `/p/{token}` exibe somente o PDF compartilhado.

Em Configurações, **Empresa → Comunicação** controla a edição por envio. **Modelos de mensagens** permite editar por canal e restaurar o padrão mediante confirmação. **Integrações** distingue a amostra de teste da referência comercial do Chait.

### DEV-031 — Aceite da proposta e vínculo com a OS

Na proposta direta, Iniciar solicitação de recebimento cria o vínculo com o mesmo cliente. Uma solicitação já existente pode ser consultada. Vincular OS em rascunho só aparece quando a empresa permite criação direta. **Registrar resposta do cliente** abre um painel lateral para informar o aceite ou a recusa, quem respondeu, a data e a hora da resposta, o meio e a referência ou o comprovante. O histórico apresenta a situação, data, responsável, evidência e revisão comercial aprovada; o vínculo permite abrir a OS conforme autorização. A OS exibe o vínculo comercial e a situação do planejamento, com ação Aplicar planejamento comercial quando necessária. A liberação usa a confirmação operacional existente. Configurações → Empresa contém a opção **Exigir proposta aprovada para criar uma OS**. A solicitação do cliente é opcional no rascunho operacional. Ver [evidências](evidencias/DEV-031/README.md).

### Proposta única e responsabilidades na OS — decisão de 19/12/2026

Esta decisão atualiza PRO-02 e mantém o histórico das entregas DEV-029 a DEV-031. PRO-01 preserva o filtro e a identificação do modelo. PRO-02 mostra o título do PDF em leitura no cabeçalho de Responsabilidades das partes. A seção opcional inicia recolhida se vazia e abre com conteúdo, erro ou divergência de rascunho anterior. Recolher preserva os textos. O aviso orienta o comercial a excluir preços e condições comerciais desses campos. Condições adicionais inicia recolhida.

PRO-03 orienta a conferir e salvar rascunhos divergentes antes de disponibilizar Prévia PDF e Emitir proposta. Na OS, o resumo, o planejamento e o detalhe de cada revisão mostram as partes com conteúdo acordado, em leitura. Comparar revisões identifica mudanças por parte. Uma OS direta ou sem responsabilidades não exibe a seção.

### DEV-032 — Modelos nativos acreditado e não acreditado

O catálogo permite escolher separadamente o modelo de certificado para cada classificação. CER-01 identifica a classificação de cada documento. CER-02 seleciona automaticamente o modelo aplicável à execução realizada, mantém as abas existentes de edição, integra os campos manuais da referência SEND e permite prévia privada. A conferência e a aprovação seguem o fluxo já existente, com autorização técnica correspondente à classificação.

### DEV-033 — Importação de PDF externo

CER-01/02 também permitem elaborar a partir da execução cujo serviço espera PDF externo. A ação Preparar identificação reserva número e QR da revisão; Baixar QR Code entrega o PNG privado para inclusão no documento externo. Importar PDF abre painel lateral para anexação e confirmação da identidade. O detalhe apresenta o original preservado e a pendência de tratamento, quando aplicável. A conferência do PDF exato, aprovação e publicação seguem o fluxo documental; arquivos assinados incompatíveis aguardam tratamento homologado.

### DEV-034 — Revisão e histórico de certificados

CER-02/03 disponibilizam Nova revisão mediante permissão e justificativa, com detalhe da revisão e lista de versões. A revisão publicada continua indicada como Vigente durante a elaboração. Cada revisão pode ser consultada pelo caminho `/certificates/:id/revisions/:rev/edit` e tem PDF histórico autorizado. A consulta principal `/certificates/:id` abre a revisão mais recente. PUB-01 informa a situação substituída após a publicação da sucessora, preservando o QR anterior.

### DEV-035 — Cancelamento documental

CER-03 oferece Cancelar revisão somente no documento publicado vigente e para permissão específica, com motivo e confirmação central em cor de ação destrutiva. O detalhe permanece consultável com histórico, motivo e PDF preservado. PUB-01 informa Cancelado na consulta daquele QR; a revisão deixa a lista de documentos vigentes no portal.

DEV-036/037: POR-03/05/06 dispõem de abas vigentes/histórico, detalhes, filtros e prazos por serviço. A seleção do ZIP é por página atual, com contador, preparação e entrega autenticada temporária. Histórico não habilita download. A falha orienta nova seleção.

DEV-038/039: ATV-01 e POR-05 filtram os prazos atuais por serviço, situação e intervalo antes de paginar. APP-01 mostra as filas operacionais autorizadas com atalhos filtrados; AUD-01 apresenta eventos do tenant, filtros e detalhe somente leitura.

### DEV-039.1 — Filas da Visão geral

Em APP-01, cada cartão abre a fila correspondente ao total. O menu lateral dá acesso aos módulos autorizados, sem repetir esses links em uma seção de atalhos. As linhas abaixo do total são links diretos para os respectivos filtros. A Visão geral mostra apenas os segmentos autorizados para o usuário na empresa selecionada. Com acesso a todas as filas, os cinco cartões ficam na mesma linha a partir de 1280 px. Em telas menores, há duas colunas a partir de 640 px e uma abaixo dessa largura.

- **Solicitações** abre a aba **Pendentes**, que reúne **Aguardando proposta** e **Rascunhos**. Cada linha abre a aba específica.
- **Propostas** considera a última revisão. **Em elaboração** abre os rascunhos para o perfil de gestão. **Aguardando aceite** inclui propostas vigentes na data local da empresa e exige permissão de decisão. Com ambas as permissões, o total abre a lista combinada. Com uma só, o total abre o segmento permitido.
- **Ordens de serviço** conta uma vez cada OS **Liberada** ou **Em execução**. A linha **Com divergências pendentes** identifica, dentro desse total, as OS com pelo menos uma divergência em aberto. A linha exige permissão de conciliação e aplica os dois filtros na listagem. RN-OS-013 e RN-DIV-003.
- **Certificados não publicados** abre `/certificates/unpublished`. A lista reúne **Não iniciados**, **Em elaboração**, **Devolvidos para correção**, **Para conferir**, **Para aprovar** e **Para publicar**. Cada linha do cartão filtra uma situação. O segmento de aprovação respeita a autorização técnica vigente para o serviço e a classificação. O envio retira o item da elaboração. Quem também confere passa a vê-lo em **Para conferir**.
- **Certificados publicados** abre `/certificates/published` com as revisões publicadas vigentes de qualquer data. A linha **Nos últimos 30 dias** filtra esse total. Ao abrir uma linha, a página mostra a revisão publicada, inclusive quando uma sucessora está em elaboração. O cancelamento e a substituição retiram a revisão anterior da lista e preservam o histórico (RN-REV-001 a 004).

Em CER-01, **Certificados a elaborar** abre `/certificates/queue` para o elaborador. A pesquisa aceita cliente, OS, equipamento, TAG, série e serviço. Cada execução realizada com obrigação documental e sem destinação final ativa ocupa no máximo uma linha. Os devolvidos aparecem primeiro, destacados em vermelho. **Iniciar correções** mostra o motivo completo e exige confirmação. A reabertura move a linha para **Em elaboração**. O envio para conferência retira a linha da fila. **Elaborar** inicia um documento da execução selecionada e **Continuar** abre seu rascunho. Um impedimento fica visível na linha não iniciada e desabilita a criação. **Todos os certificados** retorna à consulta geral e ao histórico.

**CFG-04 e atuação.** Listas em abas com edição sob demanda. Ao criar ou editar um perfil, o painel lateral agrupa as permissões delegáveis em até oito categorias expansíveis. A busca por categoria, nome ou descrição mantém as seleções. Os contadores por categoria e o total incluem as permissões marcadas fora da busca. Na aba **Perfis**, o menu da linha permite excluir um perfil. Marcar um ou mais perfis habilita **Excluir selecionados**. Só é possível marcar perfis que o usuário pode excluir. Antes de confirmar, o modal mostra os nomes, o total de usuários afetados sem duplicação e quantos ficarão sem perfil ativo. Cancelar preserva os perfis e a seleção. Convites internos usam e-mail configurado ou link local restrito à demonstração. ACC-01 usa `/app/profile` e POR-07 exige autenticação atual para mudar a senha.

No topo do painel empresarial, o proprietário escolhe Acesso total ou um perfil ativo. Um aviso persistente identifica operações reais e oferece Voltar ao acesso total. Alterações pendentes exigem uma confirmação de descarte. A navegação conserva a página autorizada ou volta à visão geral. Portal, painel SaaS e funcionários não exibem o seletor.
