# Inventário visual do SEND

**Diagnóstico prévio da rodada de 27/12/2026** · [Decisões, testes e capturas da rodada](README.md)

A revisão partiu dos botões **Externo** e **Laboratório**. O ícone identifica a opção, o texto explica onde o serviço ocorre e o contorno distingue a alternativa disponível. Essa combinação também pode ajudar na escolha de equipamentos e da origem de um recebimento. Em listas e históricos, a leitura depende mais do alinhamento de números, da disposição das ações e do espaço para nomes longos.

O levantamento abrangeu 50 rotas de tela dos painéis Filament, excluídos os dois redirecionamentos de entrada. As 116 avaliações abaixo incluem também abas, painéis laterais, componentes compartilhados, o portal e a consulta pública. A análise considerou as rotas, os componentes PHP, os modelos Blade e os estilos disponíveis no início da rodada. As capturas anteriores serviram apenas para comparar composições.

**Como ler o inventário**

- **Manter** identifica uma solução visual que vale preservar.
- **Candidato** indica um ajuste visual para avaliação. A classificação não implica aprovação, implementação ou homologação. O [registro da rodada](README.md) reúne as decisões e as verificações posteriores.

As propostas preservam textos, ações, valores, permissões e navegação. Arquivos, documentos, modelos de e-mail, folhas de impressão e PDFs ficam fora do escopo. As rotas relativas do painel empresarial partem de `/app/{tenant:slug}`. A última coluna aponta para a classe, o trecho de tela ou o seletor usado no diagnóstico.

## Seis candidatos para avaliar primeiro

| Onde | Oportunidade | Referência no código |
|---|---|---|
| Escolha de equipamentos | Repetir os ícones de lista, lupa e sinal de menos da ordem de serviço (OS) nas escolhas equivalentes do atendimento e da proposta. Usar botões da mesma altura, empilhados quando os três não couberem em uma linha. | Campo `kind` em `CaseItemFields::schema`, `ProposalResource` e `WorkOrderResource` |
| Recebimentos | Quando a origem puder ser escolhida, distinguir Solicitação e Ordem de serviço com ícones de documento e prancheta. Usar azul na seleção e contorno neutro na alternativa. | Campo `origin` em `ReceiveEquipment::make` |
| Certificados | As duas ações de cabeçalho usavam o sinal de mais. Reservá-lo para a elaboração e usar na importação a seta de envio do próprio painel. Igualar a largura dos botões no celular. | `ListCertificates::getHeaderActions` |
| Lista de atendimentos | Dar destaque ao cliente, alinhar quantidades à direita e usar algarismos de largura uniforme nos números e nas datas. No celular, manter o número perto da etapa. | `ServiceCaseResource`, `service-cases/mobile`, `.fi-ta-cell-display-number`, `.fi-ta-cell-quantity`, `.fi-ta-cell-last-activity` |
| Equipe e permissões | Distribuir as quatro abas em duas colunas no celular. Preservar rótulos inteiros e foco visível, sem deixar lacunas em perfis com menos abas. | Grupo `.fi-tabs` de `pages/team-settings` |
| Tabelas de serviços e execução | Uniformizar cabeçalhos, espaçamento vertical e alinhamento de quantidades e valores para facilitar a comparação entre linhas. | `components/editable-items`, `.case-items-table`, `.execution-table` |

## Acesso, identificação da empresa e início

| Tela ou área | Parecer | Observação visual | Referência |
|---|---|---|---|
| Acesso administrativo<br>`/admin/login` | Manter | Preservar a identificação própria da administração da plataforma. | Login do Filament |
| Empresas<br>`/admin/empresas` | Candidato | Destacar a empresa, alinhar os indicadores e usar algarismos de largura uniforme nas datas. | `ListTenants` |
| Criar e editar<br>`/admin/empresas` | Candidato | Distinguir os títulos Empresa e Proprietário com ícones, sem dividir o formulário em etapas. | `TenantResource` |
| Credenciais<br>`/admin/empresas` | Manter | Preservar a fonte monoespaçada e o agrupamento das ações de cópia. | `admin/owner-credentials` |
| Histórico da empresa<br>`/admin/empresas/{record}/historico` | Candidato | Destacar o evento, deixar o motivo em segundo plano e alinhar os horários. | `admin/tenant-history` |
| Acesso do administrador<br>`/administrator-access` | Candidato | Usar o mesmo contorno, indicador de foco e espaçamento interno dos demais acessos. | `auth/administrator-access` |
| Acesso e primeiro uso<br>`/app/login` | Manter | Preservar o formulário simples e o destaque discreto da ação de retorno. | `CompanyLogin` |
| Ativação do colaborador<br>`/employee/{tenant}/activate` | Manter | Preservar a distinção entre ativação concluída e convite incompleto. | `portal/activation` |
| Perfil<br>`/app/profile` | Manter | Conservar a separação por ícones entre dados pessoais e senha. | `AccountProfile` |
| Painel · contexto ativo | Candidato | Alinhar nome e seletor na barra superior, preservando a altura da marca e o destaque do perfil restrito. | `.send-active-context` |
| Painel · menus laterais | Candidato | Usar a mesma cor e o mesmo peso do menu de certificados para o item ativo, preservando sua posição. | `.case-areas`, `.customer-areas`, `.send-settings` |
| Visão geral<br>`/app/{tenant:slug}` | Candidato | Alinhar as setas à direita e os textos à esquerda, preservando os ícones de urgência e as contagens. | `[aria-labelledby="send-tasks"] > a` |
| Visão geral · configuração inicial | Manter | Preservar a barra de progresso e os ícones de conclusão de cada etapa. | `#company-setup progress` |
| Painel · avisos e confirmações | Manter | Preservar as cores de risco e a distinção visual das ações destrutivas. | `discard-changes`, `request-feedback` |
| Operação indisponível | Candidato | Usar a mesma largura de mensagem e posição do botão de retorno das telas de acesso. | `errors/operation` |

## Atendimentos

| Tela ou área | Parecer | Observação visual | Referência |
|---|---|---|---|
| Lista de atendimentos<br>`atendimentos` | Candidato | Destacar o cliente e alinhar as quantidades, sem afastar a etapa do número do atendimento. | `ServiceCaseResource`, `service-cases/mobile` |
| Novo atendimento<br>`customer-requests/create` | Manter | Preservar os botões Externo e Laboratório com ícones e descrições. | `ItemModes`, `.send-request-mode` |
| Cabeçalho<br>`atendimentos/{record}` | Candidato | Limitar o comprimento das linhas de orientação em monitores largos. Permitir que o selo ocupe outra linha quando necessário. | `.case-advance-bar` |
| Fluxo | Candidato | Avaliar texto de 13 a 14 px nas explicações das etapas, preservando as cores e a indicação de progresso. | `.flow-step` |
| Atendimento · Resumo | Candidato | Alinhar rótulos e valores pela base e usar entrelinha de 1,5 nas observações longas. | `[data-case-summary]` |
| Atendimento · Cliente | Candidato | Aumentar a separação entre telefone e e-mail quando houver vários canais de contato. | `.case-client-data` |
| Equipamentos e serviços · Serviços | Candidato | Alinhar quantidades, valores e contadores, mantendo o erro de validação junto ao item afetado. | `items-table`, `equipment-counter`, `item-errors` |
| Serviços · adicionar ou editar | Candidato | Usar os ícones da OS na escolha de equipamento e preservar a ordem de foco e o rodapé do painel. | `item-drawer`, `CaseItemFields` |
| Serviços · detalhes e ações | Candidato | Alinhar os botões de detalhes e ações, preservando a indicação de erro. | `[data-item-details]`, `[data-item-actions]` |
| Equipamentos e serviços · Equipamentos | Candidato | Destacar a identificação do equipamento e deixar os nomes de serviços e vínculos em peso regular. | `equipment-links`, `linked-equipment` |
| Equipamentos · Recibos | Candidato | Alinhar as caixas de seleção aos equipamentos e separar o total com uma borda fina. | `custody-receipts` |
| Proposta · Informações | Candidato | Aumentar o espaço entre os links de pendências no celular e conservar o destaque em âmbar. | `[data-proposal-pending]` |
| Proposta · Visualizar | Manter | Preservar a folha, a escala e os controles externos de visualização. | `proposal-sheet` |
| Proposta · Enviar ao cliente | Candidato | Alinhar os números das revisões e as datas e aproximar cada canal dos respectivos destinatários. | `[data-case-delivery]` |
| Proposta · Resposta do cliente | Manter | Conservar os ícones e as cores verde e vermelha que distinguem aprovação e recusa. | `proposal-response`, `ProposalDecisionFields` |
| OS · Informações | Candidato | Aplicar o padrão de prazos e responsáveis da ficha e preservar o contraste do local de execução. | `order-information`, `[data-item-place]` |
| OS · Visualizar | Manter | Preservar a barra de consulta, a marca e a paginação. | `work-order`, `sheet-layout` |
| Execução | Candidato | Igualar a altura dos controles, separar os filtros e alinhar as ações ao fim da linha. | `.execution-toolbar`, `[data-execution-filter]`, `.execution-actions` |
| Certificados e laudos | Candidato | Aumentar o espaço entre filtros e estados de revisão, preservando o destaque das correções técnicas. | `certificate-filters`, `certificate-status` |
| Documentos | Candidato | Alinhar ícones e datas do histórico e permitir a quebra de nomes extensos. | `documents`, `attachments` |
| Solicitação vinculada | Manter | Preservar o formato de consulta e o retorno aos documentos. | `customer-requests/details` |

## Solicitações e propostas

| Tela ou área | Parecer | Observação visual | Referência |
|---|---|---|---|
| Solicitações<br>`customer-requests` | Candidato | Alinhar os selos de ajuda em coluna e acomodar as explicações abaixo deles em telas estreitas. | `ListCustomerRequests`, `status-help` |
| Nova solicitação no fluxo anterior<br>`customer-requests/create` | Manter | Preservar os botões de modalidade no formulário que também contém a lista de itens. | `.send-request-mode` |
| Ficha da solicitação<br>`customer-requests/{record}` | Candidato | Alinhar quantidades com algarismos de largura uniforme e preservar o cabeçalho azul-claro. | `.send-request-summary` |
| Editar solicitação<br>`customer-requests/{record}/edit` | Candidato | Alinhar os preços à direita e conservar a distinção entre valores editáveis e calculados. | `CustomerRequestResource` |
| Propostas<br>`proposals` | Candidato | Destacar o número da proposta e deixar revisão e validade em segundo plano. | `proposals/mobile-description` |
| Criar proposta<br>`proposals/create` | Candidato | Usar os ícones da OS na escolha de equipamento e conservar o link discreto da solicitação. | `ProposalResource` |
| Editar proposta<br>`proposals/{record}/edit` | Candidato | Evitar que os rótulos se afastem dos valores no celular, preservando o destaque do total. | `.send-proposal-totals` |
| Revisar proposta no atendimento<br>`proposals/{record}/atendimento` | Candidato | Alinhar valores anteriores e novos na confirmação de revisão para facilitar a comparação. | `EditCaseProposal`, `revision-notice` |
| Ficha da proposta<br>`proposals/{record}` | Candidato | Alinhar os botões secundários quando ocuparem duas linhas e preservar o destaque da aprovação. | `proposals/view` |
| Proposta · compartilhamento e envio | Candidato | Limitar a largura de leitura das mensagens, permitir quebra dos e-mails e alinhar as datas do histórico. | `proposals/share-document`, `delivery`, `history` |
| Proposta · preço da nova classificação | Manter | Manter a aparência de ação pontual porque a seleção é limpa após a escolha. | `ProposalPricingFields::resolution` |

## Recebimentos, ordens de serviço e execução

| Tela ou área | Parecer | Observação visual | Referência |
|---|---|---|---|
| Recebimentos<br>`equipment-receipts` | Candidato | Destacar o equipamento e deixar a identificação e o número de série em segundo plano. Alinhar as referências da solicitação e da OS. | `custody/row-description` |
| Receber equipamento | Candidato | Distinguir Solicitação e Ordem de serviço com ícones quando a origem puder ser escolhida. | `ReceiveEquipment`, `origin` |
| Movimentação de custódia | Candidato | Alinhar datas do histórico e permitir a quebra de observações e nomes de anexos. | `custody/history` |
| Ordens de serviço<br>`work-orders` | Candidato | Preservar o destaque do identificador e usar algarismos de largura uniforme nos prazos. | `WorkOrderResource`, `work-orders/description` |
| Resumo e planejamento<br>`work-orders/{record}` | Candidato | Alinhar os nomes do responsável e do coordenador e usar peso regular para as funções. | `work-orders/responsibilities` |
| OS · execução e divergências | Candidato | Alinhar as colunas de planejamento e execução. No celular, manter cada par de valores próximo e preservar as cores do histórico. | `work-orders/comparison`, `discrepancy-history` |
| OS · revisão e conclusão | Manter | Preservar a distinção entre encerramento pendente, disponível e concluído. | `work-orders/revisions`, `closure` |
| Editar OS<br>`work-orders/{record}/edit` | Manter | Usar os ícones da escolha de equipamento como referência para as demais telas. | `WorkOrderResource`, `kind` |
| Comparar revisões<br>`work-orders/{record}/revisoes/{revision}` | Candidato | Alinhar os valores Anterior e Novo, destacando somente as diferenças já sinalizadas. | `revision-diff-fields` |
| Item de execução<br>`work-orders/{record}/itens-execucao/{item?}` | Candidato | Verificar se o rodapé encobre a última linha no celular. Nesse caso, reservar espaço de rolagem equivalente à altura do rodapé. | `work-orders/execution-item`, `.send-form-actions` |
| Execução · resumo técnico | Candidato | Uniformizar os recuos e alinhar os valores das medições com as respectivas unidades. | `work-orders/technical-summary` |

## Certificados

| Tela ou área | Parecer | Observação visual | Referência |
|---|---|---|---|
| Central de certificados<br>`certificates` | Candidato | Diferenciar os ícones de importação e elaboração. No celular, preservar o espaço da caixa de seleção e do menu da linha. | `ListCertificates`, `.send-certificate-list` |
| Certificados · acervo | Candidato | Alinhar os controles de consulta e o indicador de revisão fora da prévia, preservando o código QR e o documento. | `archive-detail`, `archive-preview` |
| Publicados<br>`certificates/published` | Manter | Preservar a proximidade entre identificação e revisão e as cores dos estados. | `ListPublishedCertificates` |
| Certificados a elaborar<br>`certificates/queue` | Candidato | Alinhar as referências de cliente, OS e equipamento e separar o estado do nome do serviço no celular. | `certificates/queue-description` |
| Certificados não publicados<br>`certificates/unpublished` | Manter | Manter o contraste dos avisos e a quebra dos motivos de bloqueio. | `ListCertificateQueue` |
| Ficha do certificado<br>`certificates/{record}` | Candidato | Usar o mesmo destaque das fichas para a seção ativa, preservando a indicação das pendências. | `[data-certificate-editor]` |
| Editar revisão<br>`certificates/{record}/revisions/{revision}/edit` | Candidato | Uniformizar o espaço antes dos títulos das seções e manter o foco do teclado visível. | `.send-certificate-form`, `[data-certificate-section]` |
| Revisão técnica | Candidato | Alinhar as datas do histórico e preservar o destaque do motivo da devolução. | `return-reason`, `review-history` |
| Prévia do certificado | Candidato | Igualar a altura e a área de toque dos controles externos de ampliação, sem alterar a escala do documento. | `[data-sheet-zoom]` |
| Etiqueta<br>`certificates/{record}/label/{revision}` | Manter | Preservar as dimensões, a disposição da prévia e as configurações de impressão. | `print-label` |

## Clientes e equipamentos

| Tela ou área | Parecer | Observação visual | Referência |
|---|---|---|---|
| Lista de clientes<br>`customers` | Candidato | Uniformizar o espaço entre telefone e e-mail quando empilhados. Preservar o destaque da razão social. | `ListCustomers` |
| Clientes · cadastrar e editar no painel | Manter | Conservar os botões de tipo de pessoa e os atalhos de contatos e unidades abaixo das listas. | `.send-registration`, `person_type`, `.customer-related-records` |
| Cadastrar cliente<br>`customers/create` | Manter | Preservar o seletor de tipo de pessoa com ícones na página de cadastro. | `CustomerResource` |
| Editar cliente<br>`customers/{record}/edit` | Manter | Preservar a disposição dos campos do painel e as ações próprias da página de edição direta. | `EditCustomer` |
| Ficha do cliente<br>`customers/{record}?aba=dados` | Candidato | Destacar a razão social em relação à identificação complementar e permitir a quebra de nomes longos na lateral. | `CustomerNavigation`, `customers/sidebar` |
| Clientes · Contatos | Candidato | Alinhar os ícones de telefone e WhatsApp e dar a ambos a mesma área de toque. | `customers/contact-description` |
| Clientes · Unidades | Candidato | Destacar o nome da unidade e acomodar o tipo e o endereço nas linhas seguintes, sem cortar o texto. | `customers/location-description` |
| Unidade · cadastro compartilhado | Manter | Conservar o botão de seta de 44 px, o destaque da opção selecionada nos dois temas e o endereço visível. | `customers/location-type`, `[role="listbox"][aria-label="Tipos de instalação"]` |
| Clientes · Equipamentos | Manter | Preservar o mesmo padrão de identificação da lista geral de equipamentos. | `AssetResource` |
| Clientes · Portal | Candidato | Alinhar a situação à primeira linha do nome e permitir que o e-mail quebre antes da área de ações. | `customers/portal-access` |
| Equipamentos<br>`assets` | Candidato | Destacar o código e a identificação do equipamento. No celular, separar a localização da identificação. | `assets/mobile-description` |
| Ficha do equipamento<br>`assets/{record}` | Candidato | Alinhar datas de movimentação e aplicar o mesmo peso de texto à origem e ao destino. | `assets/location-movements` |
| Equipamentos · próximas intervenções | Candidato | Alinhar filtros de prazo e serviço e facilitar a comparação das datas Prevista e Real com algarismos de largura uniforme. | `assets/next-interventions`, `intervention-definition` |
| Editar equipamento<br>`assets/{record}/edit` | Candidato | Uniformizar o espaço entre cada título de seção e o primeiro campo do grupo. | `AssetResource` |
| Especificações técnicas<br>`assets/{record}/specifications` | Candidato | Reservar largura uniforme para as unidades e alinhar os valores numéricos nos diferentes esquemas técnicos. | `EditAssetSpecifications` |

## Configurações

| Tela ou área | Parecer | Observação visual | Referência |
|---|---|---|---|
| Tipos de equipamento<br>`settings/asset-types` | Candidato | Destacar o nome do tipo e alinhar as contagens de campos técnicos. | `AssetTypeResource` |
| Criar tipo<br>`settings/asset-types/create` | Candidato | Delimitar cada campo técnico com uma borda discreta e alinhar os rótulos de unidade, opções e obrigatoriedade. | `AssetTypeResource` |
| Editar tipo<br>`settings/asset-types/{record}/edit` | Candidato | Repetir a apresentação do cadastro e distinguir a prévia com fundo neutro nos dois temas. | `EditAssetType` |
| Serviços<br>`settings/services` | Candidato | Destacar nome e preço, deixando a categoria em segundo plano e permitindo a quebra da lista de equipamentos compatíveis. | `services/mobile-description` |
| Serviços · cadastrar e editar | Candidato | Alinhar os valores sugeridos à direita e manter o símbolo de moeda na mesma posição nas três colunas. | `ServiceResource`, `prices.*` |
| Categorias de serviços<br>`settings/services/categories` | Candidato | Destacar o nome, alinhar contagens à direita e usar o mesmo tamanho de selo da lista de serviços. | `ServiceCategoryResource` |
| Empresa<br>`settings/company` | Manter | Preservar as proporções da marca e as máscaras dos dados de identificação e do CEP. | `company-logo` |
| Numeração<br>`settings/numbering` | Candidato | Alinhar pela base os controles de prefixo, dígitos, sufixo e ano, preservando a prévia e os avisos. | `numbering/overview` |
| Padrões de proposta<br>`settings/proposal-defaults` | Candidato | Igualar a altura inicial das áreas de escopo e condições e usar entrelinha de 1,5. | `ProposalDefaults`, `.send-form-actions` |
| Equipe<br>`settings/users` | Candidato | Distribuir as abas em duas colunas no celular quando as quatro estiverem disponíveis. Manter o destaque do proprietário. | `pages/team-settings`, `.fi-tabs` |
| Equipe · Perfis | Candidato | Alinhar cada caixa de seleção à primeira linha do rótulo quando a descrição for longa. Conservar as contagens por grupo. | `.send-permissions`, `.send-permission-count` |
| Perfis · remoção | Manter | Preservar o destaque do risco e a distinção visual da ação destrutiva. | `roles-to-delete` |
| Equipe · aprovação técnica | Candidato | Aproximar a descrição do seletor e separar visualmente o aviso sobre as consequências. | `#approval-mode`, `#approval-mode-description`, `approval-mode-impact` |
| Equipe · convites e primeiro acesso | Candidato | Permitir a quebra do e-mail sem deslocar o selo e alinhar as datas de validade. | `TeamSettings`, `first-access-credentials` |
| Integrações<br>`settings/integrations` | Candidato | Alinhar a situação de cada integração ao título e uniformizar o recuo dos dados secundários. | `integrations/overview` |
| Integrações · fila e amostra | Candidato | Alinhar as datas e as contagens de tentativas. Distinguir a amostra com um fundo neutro. | `integrations/queue`, `sample` |
| Modelos de mensagem<br>`settings/message-templates` | Candidato | No celular, dar às ações uma linha própria para deixar mais espaço ao título e à versão da mensagem. | `messages/index`, `[data-message-event]` |
| Mensagem · edição e prévia | Candidato | Usar a mesma largura para a prévia e a versão anterior, facilitando a comparação dos textos. | `messages/preview`, `[data-template-body]` |
| Auditoria<br>`settings/audit` | Manter | Preservar os rótulos da tabela no celular e o aviso de rolagem. | `.send-audit`, `.send-scroll-hint` |
| Auditoria · detalhe | Candidato | Alinhar rótulos e valores e permitir a quebra de identificadores longos sem cortar caracteres. | `pages/audit-event` |

## Portal e consulta pública

As rotas deste grupo partem de `/portal/{tenant}`, com exceção da verificação pública.

| Tela ou área | Parecer | Observação visual | Referência |
|---|---|---|---|
| Portal · estrutura | Candidato | Alinhar marca e ações no cabeçalho mesmo quando o nome da empresa for extenso. | `portal/layout`, `.send-portal` |
| Acesso do cliente<br>`/login` | Manter | Preservar a ação principal em destaque e o link discreto de recuperação de acesso. | `portal/login` |
| Seleção após login | Candidato | Uniformizar área de toque, borda e foco das opções, permitindo a quebra de nomes de clientes. | `portal/choose-customer` |
| Recuperar senha<br>`/forgot-password` | Manter | Conservar o destaque da ação de envio e o retorno em cor neutra. | `portal/recovery` |
| Redefinir senha<br>`/reset-password` | Candidato | Usar o mesmo espaço entre os campos de senha e confirmação da tela de ativação. | `portal/recovery` |
| Ativar conta<br>`/activate` | Manter | Preservar a identificação da empresa e a distinção entre os estados do convite. | `portal/activation` |
| Certificados<br>`/` e `/certificates` | Candidato | Alinhar filtros e botões pela base em telas largas e conservar o empilhamento no celular. | `.send-filters`, `.portal-documents` |
| Portal · linhas e páginas | Candidato | Alinhar as ações pela base e evitar que um nome longo desloque a caixa de seleção. | `portal/document-rows`, `document-pages`, `.actions` |
| Portal · lote | Candidato | Destacar a contagem de itens selecionados e manter os limites do lote em peso regular. | `portal/document-selection`, `.selection` |
| Download em lote<br>`/downloads` e `/downloads/{identifier}` | Manter | Manter o destaque da ação de baixar e a orientação de retorno quando ocorrer um erro. | `portal/batch` |
| Conta<br>`/account` | Candidato | Aumentar o espaço vertical entre os dados de consulta e os campos de troca de senha. | `portal/account` |
| Portal · indisponibilidade | Manter | Manter a mensagem breve e o retorno visível. | `portal/error` |
| Verificação pública<br>`/certificate-verification/{token}` | Manter | Preservar o número em destaque e a combinação de ícone, texto e cor que identifica cada situação. | `public/result` |

## Critérios para avaliar os candidatos

A referência de modalidade no início da revisão era `.send-request-mode`, com largura máxima de `38rem` e ícone acima do título em telas abaixo de 640 px. Para três alternativas, importa a largura disponível dentro do painel. Os ajustes sugeridos para abas, botões e tabelas se limitam às telas indicadas, evitando mudanças globais no tema.

Na avaliação visual, vale comparar telas de 390 px e 1366 px e pelo menos uma largura intermediária, além dos temas claro e escuro onde estiverem disponíveis. Convém conferir nomes extensos, mensagens de validação, perfis com menos ações, ampliação da tela e navegação por teclado. O foco precisa continuar visível perto do rodapé dos painéis e a seleção deve ser reconhecível também sem depender da cor.

## Referências anteriores à rodada

As capturas abaixo documentam a época em que foram produzidas. A análise prévia não incluiu testes de banco de dados ou navegação ao vivo. Para verificar o que ocorreu nesta rodada, consulte o [registro de decisões, testes e capturas](README.md).

- [Modalidade do atendimento](../DEV-ATD/modalidade-1366.png), [lista de atendimentos](../DEV-ATD/status-global/lista-390.png) e [visão geral](../UX-por-perfil/inicial-390.png).
- [Equipamentos](../UX-por-perfil/equipamentos-type-390.png), [botões do cadastro do cliente](../Cadastros/botoes-cliente-390.png) e [execução do serviço](../Execucao-de-servicos/listas/execucao-ficha-390.png).
- [Certificados no portal](../Portal-multiusuario/lista/certificados-390.png), [lista de certificados no contexto da etiqueta](../Etiqueta-de-calibracao/2026-12-27/lista-390.png), [auditoria](../Auditoria/lista-390.png) e [perfis](../Equipe-e-perfis/aprovacao/perfil-390.png).
