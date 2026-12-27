# SEND | Envio manual de propostas por e-mail e WhatsApp

[Módulos](../README.md) · [Estado atual](../../planejamento/estado-atual.md) · [Evidências locais](../../evidencias/DEV-INT-02/README.md) · [Pendências](../../planejamento/pendencias.md)

**PRD v1.0 · DEV-INT-02 · 20/12/2026 · Implementado localmente**

**Situação em 23/12/2026.** A [política de proposta](../../../app/Policies/ProposalPolicy.php) separa compartilhamento e histórico. A [validação de canais](../../../app/Services/Proposals/ProposalChannels.php) mantém o WhatsApp comercial condicionado à habilitação do Chait. O [PDF compartilhado](../../../app/Services/Proposals/SharedProposalPdf.php) exige token válido, empresa ativa, revisão vigente e arquivo íntegro. A [evidência local](../../evidencias/DEV-INT-02/README.md) não comprova entrega externa. CA-COM-23 continua pendente de homologação.

**Entrega.** A equipe comercial abre uma proposta emitida, escolhe os destinatários e compartilha o PDF original por e-mail, WhatsApp ou ambos. Também pode copiar o link para compartilhar por conta própria. O administrador define os textos da empresa e decide se a equipe pode personalizá-los em cada envio.

**Regra central.** Somente a ação explícita da equipe inicia um envio. Emitir uma proposta, registrar um aceite, receber equipamentos ou gerar uma OS continua sem enviar mensagens. O cliente usa o link para visualizar ou baixar o PDF sem login. A aprovação continua manual em **Registrar resposta do cliente**.

## 1. Escopo e decisões

| Decisão acordada | Comportamento esperado |
| --- | --- |
| Origem | **Comercial → Atendimentos → Proposta → Enviar ao cliente**. Empresas sem a ficha centralizada continuam em **Comercial → Propostas → Detalhes → Enviar ao cliente**. |
| Canais | SMTP da empresa e webhook do Chait da mesma empresa. Seleção independente. O documento segue por link, sem anexo. |
| Destinatários | Listar dados do cliente e dos contatos ativos. Permitir seleção múltipla, endereços em cópia e inclusão manual sem atualizar o cadastro. |
| Mensagens | Um modelo por empresa e evento, com corpo comum aos dois canais. O SEND monta o texto final. A personalização por envio começa bloqueada. |
| Acesso | PDF da revisão exata, disponível até o fim da validade comercial. A emissão de outra revisão invalida o link anterior. |
| Controle | Permissões por papel, histórico na proposta, resultado individual por canal e destinatário, reenvio seletivo e auditoria. |

**Decisões de implementação propostas para a v1.** São padrões adotados para eliminar ambiguidades e devem ser conferidos na homologação.

- Permitir novos envios e cópias somente enquanto a revisão emitida vigente aguarda aprovação e está válida. Após aceite ou recusa, conservar a consulta por links já distribuídos até o vencimento, a substituição ou a revogação. O responsável ainda pode revogar o acesso.
- Manter no máximo um link ativo por revisão e compartilhá-lo entre os canais. Revogá-lo corta o acesso de todos que receberam aquela URL. A tela deve explicar esse efeito antes de confirmar.
- Usar um destinatário principal por mensagem SMTP. Seleções múltiplas geram entregas individuais privadas. Restringir a cópia visível a um único principal para evitar exposição e duplicação.
- Usar fila para processar o envio solicitado e impedir repetições involuntárias. O comercial decide sobre reenvios. Um erro no WhatsApp não desfaz um e-mail já aceito.

**Fora da entrega.** Aceite público, assinatura eletrônica, lembretes, agendamento, disparos automáticos, rastreamento de leitura, envio de certificados, central geral de notificações, alteração de cadastros, regras de OS, preços, numeração, novos modelos de PDF ou mudanças nos repositórios do Chait e do EduFlow. Exibir somente o evento implementado, sem menus futuros desabilitados.

## 2. Jornada na proposta

### RF-COM-01 · Abrir o envio

Na [ficha centralizada](../../evidencias/DEV-ATD/README.md#envio-da-proposta-na-ficha), **Enviar ao cliente** abre uma página própria após a emissão. A barra de avanço sugere o envio a quem tem permissão e passa a sugerir o registro da resposta a quem pode decidir após o primeiro lote da revisão. A decisão continua disponível de forma independente no submenu.

- **Proposta emitida** identifica a revisão vigente, a situação, a data de emissão, a validade, o valor e o PDF original. O cabeçalho identifica o cliente. Sinalizar alterações em elaboração.
- **Enviar ao cliente** separa a cópia e a revogação do link da escolha dos canais. Os cartões com caixas independentes permitem selecionar um ou ambos os canais disponíveis. **Conferir envio** abre uma confirmação com o conteúdo por destinatário. Voltar para editar preserva o preenchimento.
- **Histórico de envios** segue RF-COM-09. Agrupar os destinatários por lote, mostrar os filtros sob demanda e concentrar as ações no menu de cada envio. Permitir a consulta independente da autorização para enviar. **Reenviar** prepara uma tentativa individual na mesma página com a revisão vigente e exige nova conferência.

Na navegação anterior, manter o painel lateral Filament no detalhe da revisão elegível. Abrir a página, conferir a prévia ou cancelar não cria link nem lote. Em ambas as interfaces, seguir estas etapas.

1. **Documento.** Oferecer **Visualizar PDF**, **Copiar link público** e, se aplicável, **Revogar link** no menu secundário. A cópia funciona mesmo sem integração habilitada.
2. **Canais e destinatários.** Caixas independentes de e-mail e WhatsApp, inicialmente desmarcadas. Mostrar os campos apenas do canal selecionado. Informar o motivo de uma indisponibilidade sem revelar credenciais.
3. **Mensagem.** Mostrar assunto e texto de e-mail, texto de WhatsApp e prévia por destinatário. Respeitar a configuração de edição da empresa. A prévia usa uma indicação visual do link, sem criar acesso público.
4. **Conferência.** Resumir quantidades, nomes, endereços e números, destacar destinos manuais e cópias visíveis. Confirmar em **Enviar ao cliente**. Impedir clique duplo. **Cancelar** respeita o descarte de alterações.

Após registrar o lote, informar “Solicitação de envio registrada”. Manter a página de envio na ficha ou fechar o painel na navegação anterior. Preservar a revisão aberta e atualizar o histórico autorizado enquanto houver pendências. Não anunciar entrega antes do processamento. Apresentar erros junto ao campo, preservar os dados corrigíveis e seguir o padrão de notificações e descarte único do SEND em desktop, celular e teclado.

**Cancelamento da negociação · RN-PRO-010.** O cancelamento revoga todos os links da proposta e cancela as entregas ainda pendentes. Uma transmissão já iniciada pode ser concluída pelo provedor. O histórico permanece disponível com `proposals.delivery_history`. Bloquear envio, reenvio e novas cópias do link. A recusa de uma revisão por si só mantém a política de validade anterior.

### RF-COM-02 · Verificar se o envio é permitido

O servidor deve validar antes de confirmar e novamente no processamento.

- Empresa e vínculo ativos, permissão de visualizar a proposta e permissão de compartilhar. O acesso independe do ambiente.
- Proposta e revisão pertencem ao mesmo cliente e empresa. A revisão selecionada é `current_revision_id`, tem estado `awaiting_approval`, continua no prazo e possui PDF oficial íntegro. Uma revisão em rascunho nunca pode ser enviada.
- Cada canal escolhido pertence à empresa ativa, está habilitado e tem teste bem-sucedido da configuração vigente. No Chait, o administrador precisa ter colocado o webhook em modo **Ativo** após o teste. A DEV-INT-01 comprova apenas a captura de teste. Mostrar essa orientação, sem afirmar que o SEND consultou o modo remoto.
- Se um canal escolhido estiver inválido na confirmação, não criar lote parcial silenciosamente. Permitir corrigir ou desmarcar o canal. Após gravar o lote, cada entrega tem resultado próprio.
- Se a versão da proposta, integração, modelo, política de edição ou dados dos destinatários selecionados mudar durante a conferência, recarregar a prévia e pedir confirmação novamente. Nunca enviar uma revisão ou um endereço diferente do confirmado.

### RF-COM-03 · Escolher destinatários

| Origem | Regra |
| --- | --- |
| Solicitante da proposta | Priorizar o contato vinculado se ainda ativo. Pré-selecionar o e-mail válido. Se houver apenas um telefone, sugeri-lo e pedir confirmação de que recebe WhatsApp. Com vários, exigir escolha. |
| Cliente e demais contatos | Em cada canal, listar e pesquisar nome, função quando disponível, origem e endereço ou número. Incluir e-mail e telefones da própria empresa cliente e dos contatos ativos do mesmo cliente. |
| Destino manual | Permitir adicionar nome opcional e e-mail ou telefone com DDI. Marcar “Informado manualmente”. Mostrar **Tipo** com **Para** e **Cópia visível** apenas em novos envios por e-mail. No WhatsApp e no reenvio individual, usar **Para** automaticamente. Exigir conferência explícita do destino. Nunca criar contato nem atualizar o cadastro ou a revisão. |
| Cópia de e-mail | Permitir CC com um único endereço principal. Avisar que todos verão os endereços em cópia. Se houver mais de um principal, orientar o usuário a enviar individualmente ou remover as cópias. |

O SEND guarda telefones sem indicação de WhatsApp. Não presumir que o primeiro número é móvel. Reusar `PhoneNumbers`, normalizar DDI e número e fornecer ao Chait somente dígitos. Validar endereços individualmente e rejeitar injeção de cabeçalhos. Eliminar duplicatas por canal dentro do lote, inclusive entre destinatário principal e CC. Com nomes diferentes para o mesmo destino, pedir escolha do nome antes de enviar.

Usar os dados atuais do cadastro para oferecer destinos e os dados congelados da revisão para compor o documento. Se um contato mudou desde a emissão, destacar a diferença para confirmação. Sem solicitante, listar opções sem selecionar um contato de outra origem automaticamente. Nunca usar telefone ou e-mail antigo de contato inativo como sugestão. Cada canal marcado exige ao menos um destino principal válido.

**Exemplo de aceite.** Ana recebe e-mail e WhatsApp. Carlos recebe somente e-mail. A confirmação cria um lote com três entregas, cada uma com texto e histórico próprios. Se falhar apenas o WhatsApp de Ana, o reenvio não volta a contatar Carlos.

## 3. Administração e modelos

### RF-COM-04 · Configurações → Comunicações → Edição antes do envio

Em **Modelos de mensagens**, usar **Edição antes do envio → Alterar** para permitir ou bloquear a personalização mediante confirmação. Se o administrador tiver apenas `company.manage`, a preferência fica em **Integrações**. Padrão desligado para empresas novas e existentes. A chave controla a edição pontual de propostas. Os avisos do portal usam o modelo salvo. O administrador autorizado altera a chave e a operação é auditada.

| Chave | Comportamento no envio |
| --- | --- |
| Desligada | Exibir somente a prévia. O servidor usa o modelo vigente e recusa substituições enviadas pelo navegador, inclusive via Livewire. |
| Ligada | Permitir ao usuário autorizado editar assunto e corpo do e-mail e corpo do WhatsApp para esse lote. Oferecer **Restaurar texto do modelo**. Não modificar o original. |

A chave rege a personalização pontual, inclusive quando o remetente é administrador. A manutenção dos modelos permanentes tem permissão própria. Se a chave for desligada antes de processar um envio personalizado pendente, interromper essa entrega e pedir nova confirmação. Não trocar silenciosamente o conteúdo pelo padrão.

### RF-COM-05 · Configurações → Comunicações → Modelos de mensagens

Listar **Envio de proposta** e **Certificado disponível no portal**. Cada evento usa o mesmo corpo para e-mail e WhatsApp, com até 4.000 caracteres após expansão. Se as versões antigas de proposta divergirem, manter os textos em uso até a equipe comparar ambos e salvar o texto comum ou restaurar o padrão. Mostrar evento, origem do texto (padrão ou personalizado), versão e última alteração. Abrir edição em painel lateral com assunto apenas para e-mail, corpo, atalhos para inserir variáveis, prévia fictícia e **Restaurar padrão** no menu do evento, mediante confirmação. Salvar ou restaurar cria nova versão quando o conteúdo muda. Nenhuma dessas ações envia mensagem.

A edição por envio trabalha sobre uma cópia do texto com variáveis antes da substituição. O servidor expande os campos separadamente para cada destino. A prévia deve permitir trocar de destinatário, sem precisar redigitar o texto. Para CC, manter a mesma mensagem dirigida ao principal.

| Variável | Origem e apresentação |
| --- | --- |
| `{nome}` | Nome do destinatário confirmado. Quando ausente, usar o nome do cliente. |
| `{cliente}` | Nome fantasia ou razão social do cliente na revisão emitida. |
| `{empresa}` | Nome fantasia ou razão social do emissor no documento. |
| `{numero_proposta}` | Número oficial exibido, com série e formatação preservadas. |
| `{revisao}` | Revisão conforme exibição oficial, inclusive zeros à esquerda. |
| `{validade}` | Validade comercial no formato DD/MM/AAAA. |
| `{valor_total}` | Total congelado na proposta em reais, sem recalcular valores. Variável opcional, ausente do texto padrão. |
| `{link_proposta}` | Link HTTPS da revisão. Obrigatório no corpo de cada canal, vedado no assunto. |

Validar em salvamento, personalização e confirmação. Aceitar somente texto simples e as variáveis da lista. Proibir códigos executáveis, campos desconhecidos, variáveis incompletas, corpo vazio e assunto ausente no e-mail. Sugerem-se limites de 255 caracteres no assunto, 10.000 no corpo de e-mail e 4.000 no WhatsApp, conferidos após expansão, sem truncar a URL. Usar interpolação única, sem interpretar novamente campos vindos do cadastro. Escapar a prévia e qualquer HTML gerado pelo sistema. Omitir valores comerciais dos registros técnicos.

**Apresentação institucional · 27/12/2026.** O modelo editável continua em texto simples. O e-mail exibe a identidade da empresa, o resumo com número, revisão e validade e o botão **Visualizar proposta**. O valor só entra quando solicitado no texto. O sistema usa os dados e a marca da revisão emitida. Novas emissões guardam também o site. Revisões anteriores sem esse campo omitem o site. O HTML é gerado pela aplicação e o WhatsApp mantém o texto.

A edição mostra a prévia com dados fictícios e a marca da empresa em **Computador** ou **Celular**. Em **Prévia e teste**, conferir o modelo salvo e escolher **Enviar teste para mim**. A ação exige `message_templates.manage` e SMTP verificado. Destino único obtido da conta do operador. O teste desativa o botão do documento e não cria link, lote, convite ou versão. O limite é compartilhado com o teste SMTP da empresa, uma tentativa por vez e até três por minuto. A amostra não altera a verificação da integração. Auditar a solicitação sem mensagem, destinatário ou credenciais.

**Modelo inicial de proposta para e-mail e WhatsApp**

```text
Assunto: Proposta comercial {numero_proposta} · {empresa}

Olá, {nome}!

Segue a proposta comercial {numero_proposta}, revisão {revisao}, para sua análise.

Visualize ou baixe o PDF até {validade} pelo link abaixo.
{link_proposta}

Estamos à disposição para esclarecer dúvidas.

Atenciosamente,
{empresa}
```

O [aviso de certificado](../portal/SEND-PRD-Portal-do-Cliente-Multiusuario-v1.0.md#42-ações-após-publicação) usa variáveis próprias e direciona ao login do portal. Os eventos não compartilham conteúdo.

## 4. Link público do PDF

### RF-COM-06 · Ciclo de vida do acesso

**Copiar link público** e a primeira confirmação de envio são os únicos pontos de criação. Se existir um link ativo para a revisão, reutilizá-lo. Na cópia, confirmar o sucesso da área de transferência ou oferecer seleção manual da URL ao operador autorizado. Registrar a emissão ou disponibilização do link separadamente de um envio. Não inventar um destinatário nem uma entrega por WhatsApp.

| Situação | Novo envio ou cópia | URL já distribuída |
| --- | --- | --- |
| Proposta em rascunho, sem emissão | Bloqueado | Inexistente |
| Revisão emitida, aguardando resposta e dentro do prazo | Permitido | Abre o PDF exato |
| Nova revisão em elaboração ou alteração comercial anterior pendente, antes da primeira OS | Bloquear envio, reenvio e cópia. A fila cancela entregas ainda pendentes ao revalidar. | Continua válida para o documento anterior até substituição, vencimento ou revogação |
| Nova revisão apenas em elaboração, com OS existente | Só para a revisão vigente elegível | Continua válida para o documento anterior |
| Nova revisão efetivamente emitida | Só para a nova revisão | URL antiga inválida, sem redirecionar ao novo documento |
| Aprovação ou recusa dentro do prazo | Bloqueado na v1 | Mantém consulta até o limite de validade, salvo revogação ou substituição |
| Prazo encerrado, empresa inativa, arquivo ausente ou inconsistente | Bloqueado | Indisponível |
| Revogação manual | Exigir geração explícita de novo link se ainda elegível | URL revogada nunca volta a funcionar |

**Prazo único.** A cada abertura, comparar a data local da empresa com `valid_until`. O acesso vale até o último instante do dia indicado e termina à meia-noite seguinte. Não criar prazo extra, campo editável ou tarefa agendada para vencimento. `ProposalRevision::displayStatus()` só transforma em vencida uma revisão que aguarda aprovação. A rota pública deve conferir a data diretamente, inclusive em revisões já aprovadas ou recusadas.

**Revogar link.** Pedir confirmação com o aviso “Todos os destinatários perderão o acesso por este link. Arquivos já baixados continuarão com quem os recebeu.” Auditar ator, data, revisão e motivo. Bloquear as entregas pendentes vinculadas ao link antigo. Não substituir a URL automaticamente em uma tarefa já confirmada. Se necessário, o comercial cria outra URL e confirma um novo envio.

### RN-COM-01 · Fronteira pública

- Propor `GET /p/{token}`, em origem HTTPS confiável da aplicação, sem login. Usar um token aleatório opaco de pelo menos 32 bytes gerado pelo servidor e codificado para URL. Armazenar digest único para busca e, para viabilizar a cópia posterior, uma cópia criptografada separada somente enquanto necessária. Eliminar o valor recuperável ao revogar. Impedir mais de um link ativo por revisão, inclusive sob concorrência.
- Resolver o acesso a partir do token por uma consulta pública dedicada, limitada à projeção mínima. Verificar empresa ativa, cliente, proposta, revisão vigente, emissão, validade, ausência de revogação e vínculo exato do arquivo. Restringir aos contextos disponibilizados pelo projeto. Não aceitar identificadores de empresa, cliente, revisão ou caminho fornecidos pelo visitante.
- Exigir `FilePurpose::ProposalPdf`, arquivo pronto, MIME PDF, titularidade, `content_hash` e integridade de tamanho e SHA-256. Conferir a referência fixa do arquivo no compartilhamento. Reutilizar `ProposalSnapshot::hash` e `PrivateFileContents` após autorização. Servir os bytes emitidos, sem prévia, renderização nova ou redirecionamento para o armazenamento.
- Responder com `application/pdf`, `Content-Disposition: inline` e nome seguro, permitindo download pelo navegador. Usar `Cache-Control: private, no-store`, `Referrer-Policy: no-referrer`, `X-Robots-Tag: noindex, nofollow, noarchive` e `X-Content-Type-Options: nosniff`. Uniformizar resposta 404 “Este link está indisponível” para acessos inválidos, expirados, revogados ou inconsistentes. Aplicar limitação de requisições e proteger também HEAD e eventuais requisições parciais.
- Configurar os logs de aplicação, proxy, monitoramento e filas para omitir URL completa, token ou texto bruto. Não publicar o diretório de arquivos. Manter separados os downloads internos, o portal e o QR de certificados. A exceção pública abrange exclusivamente o PDF da proposta compartilhada pelo comercial.
- Informar na interface que qualquer pessoa com a URL pode acessar o PDF enquanto válida. Links podem ser encaminhados. Solicitações de prévia de um aplicativo não significam leitura, aceite ou autorização. Jamais alterar estado comercial ao abrir o documento.

## 5. Permissões e privacidade

### RN-COM-02 · Papéis da empresa

Reutilizar **Configurações → Equipe e permissões → Papéis**, os Gates e as Policies do projeto. A matriz abaixo define os padrões para novos papéis provisionados. Manter a configuração de cada empresa e os papéis personalizados existentes.

| Capacidade | Permissão | Administrador | Comercial | Técnico |
| --- | --- | --- | --- | --- |
| Integrações e chave de personalização | `company.manage`, existente | Sim | Não | Não |
| Gerenciar modelos permanentes e enviar amostra à própria conta | `message_templates.manage` | Sim | Não | Não |
| Enviar, reenviar, copiar e revogar links | `proposals.share` + consulta autorizada da proposta | Sim | Sim | Não |
| Consultar histórico da proposta | `proposals.delivery_history` + consulta autorizada | Sim | Sim | Não |

A edição pontual exige `proposals.share` e a chave empresarial ligada. Reenviar pelo histórico também exige acesso ao histórico. Consultar histórico não concede cópia do link, gestão de propostas ou decisão comercial. Gerenciar modelos não implica acesso a preços reais. A prévia de configuração usa dados fictícios.

Adicionar as novas chaves ao `PermissionKey` e ao catálogo, com rótulos em português. Atualizar o provisionamento e as fixtures de teste. Como `TenantRoleSeeder` preserva papéis existentes e a delegação depende das permissões de quem delega, prever atualização idempotente dos administradores empresariais legitimamente identificados. Usar mapa explícito e auditável para os casos sem identificação estável. Não conceder acesso em massa por nome de papel. Preservar as permissões de outros grupos e documentar o caminho de concessão para empresas já criadas.

O servidor verifica vínculo ativo, escopo e permissões na página, visualização, Livewire, ações, reenvio, revogação e processamento assíncrono. Nenhum operador sem acesso comercial pode obter dados do PDF ou destinatários por manipulação de IDs. O administrador da plataforma não ganha acesso operacional automático.

## 6. Transporte das mensagens

### RF-COM-07 · E-mail empresarial

Usar a última configuração verificada da mesma empresa, na versão confirmada. Compor remetente cadastrado, assunto e corpo final com link direto. Enviar HTML institucional e alternativa legível em texto simples com a mesma URL, sem PDF anexo. Reutilizar as proteções de `AuthenticatedSmtp`, `PublicDestination` e o limite de execução do transporte. Manter `SmtpTest` e o SMTP administrativo independentes. Falha do canal nunca provoca envio pelo e-mail global da plataforma.

Para vários principais, criar e-mails separados, sem listar os demais endereços. Com um principal e CC, mostrar previamente a lista visível. Usar a mesma mensagem e cabeçalhos Para/CC para o grupo e um envelope SMTP isolado por destino. Cada endereço recebe uma única cópia. Em reenvio individual, direcionar exclusivamente ao endereço confirmado, sem recriar o grupo. Registrar o aceite pelo SMTP separadamente da entrega em caixa postal.

### RF-COM-08 · WhatsApp por webhook externo do Chait

Usar a URL criptografada vigente da empresa com `POST` HTTPS e JSON. Reaproveitar as restrições de `CHAIT_ALLOWED_HOSTS`, resolução segura de destino, TLS, limites e ausência de redirecionamento da DEV-INT-01. Criar adaptador de envio comercial próprio. O teste e o envio usam os mesmos quatro campos de texto, com valores fictícios no teste.

**Contrato do evento de envio.** Gerar um objeto por telefone. A amostra é fictícia para documentação e mapeamento. A URL de exemplo não concede acesso.

```json
{
  "event_id": "1b439a9c-2d8a-4a25-b28e-8807c0842ae7",
  "whatsapp": "telefone-ficticio",
  "nome": "Ana",
  "mensagem": "Olá, Ana! Consulte a proposta 00235/26, revisão 01, até 31/12/2026.\nhttps://send.example.com/p/token-de-exemplo"
}
```

| Campo | Regra |
| --- | --- |
| `event_id` | UUID único da entrega lógica. Preservar em repetição técnica do mesmo conteúdo. Nova ação deliberada de reenvio recebe outro UUID. |
| `nome` | Nome confirmado ou nome do cliente na ausência de contato identificado. |
| `whatsapp` | No uso real, número internacional normalizado, sem “+”, espaços ou pontuação. |
| `mensagem` | Texto completo, já personalizado pelo SEND, com a URL oficial. O Chait não precisa reconstruir os placeholders. |

**Configuração no Chait.** Capturar a amostra de **Integrações → Enviar teste** em modo Teste. A mesma estrutura está disponível em **Ver exemplo de teste**. Mapear `whatsapp` para o telefone e `nome` para o contato, evitando sobrescrever nomes existentes no CRM. Configurar no webhook dedicado um fluxo publicado e imediato, sem condição por evento. Encaminhar `mensagem` intacta, inclusive links e valores incluídos no texto. O Chait usa `event_id` para detectar repetições. Antes de ativar o webhook, remover filtros antigos por `evento` e conferir os mapeamentos.

**Interpretação do retorno observado no código local.**

| Retorno | Registro no SEND |
| --- | --- |
| HTTP 200, `processed`, sem advertência relevante | **Processado pelo Chait**. Guardar `receipt_id` quando disponível. O webhook pode ter atualizado apenas o contato. |
| `duplicate: true` | Vincular ao resultado da mesma entrega e guardar `original_receipt_id` quando disponível. Não contar novo envio. |
| `received` | **Requer atenção**. O webhook capturou uma amostra em modo Teste. Orientar o administrador a ativá-lo. |
| `ignored`, advertências de mapeamento, conflito de evento ou processamento em andamento | **Requer atenção** com orientação específica. Não concluir entrega nem repetir às cegas. |
| Erro definitivo de configuração ou rejeição comprovada | **Falhou** com motivo seguro. |
| Timeout após transmissão, resposta ilegível ou resultado remoto incerto | **Sem confirmação**. Solicitar conferência antes de reenviar. |

**Ponto de homologação do WhatsApp.** O controlador do Chait hoje omite `flow_result` na resposta pública. O código também pode substituir um fluxo ativo do mesmo contato e atualizar campos personalizados compartilhados. Um `event_id` impede a repetição técnica do mesmo evento, mas dois envios diferentes podem disputar o mesmo texto.

Serializar no SEND as chamadas por empresa e número normalizado, sem manter transação de banco durante a rede. Confirmar com dois PDFs distintos enviados ao mesmo número que os dois textos e links permanecem corretos. A trava de rede, sozinha, não garante a execução assíncrona no Chait. Se o teste falhar, manter WhatsApp comercial indisponível para aquela implantação e registrar a necessidade de preservar a mensagem por execução no Chait. Manter e-mail e cópia do link independentes. Não alterar o outro repositório nesta entrega.

## 7. Histórico e processamento

### RF-COM-09 · Histórico de envios da proposta

Exibir **Histórico de envios** abaixo do documento, sem criar um menu global. Listar da tentativa mais recente para a mais antiga, com paginação e filtros por revisão, canal e situação. Manter revisões anteriores consultáveis para quem tem permissão. Cada linha corresponde a um destino de um canal.

| Data e hora | Responsável | Canal | Destino | Rev. | Situação |
| --- | --- | --- | --- | --- | --- |
| 20/12/2026 10h32 | Comercial A | WhatsApp | Ana | 01 | Sem confirmação |
| 20/12/2026 10h31 | Comercial A | E-mail | Carlos | 01 | Falhou |
| 20/12/2026 10h30 | Comercial A | E-mail | Ana | 01 | Aceito pelo SMTP |

No detalhe lateral, mostrar cliente, destino efetivo e origem, CC quando aplicável, versão do documento, operador, horários locais, assunto, mensagem efetivamente preparada para aquele destino, identificação de edição manual, tentativas e motivo de falha sanitizado. Substituir a URL por **[link da proposta protegido]** na consulta. A URL válida só pode ser obtida pela ação autorizada de cópia. Não expor links antigos, credenciais nem respostas brutas.

Distinguir **Pendente**, **Em processamento**, **Aceito pelo SMTP**, **Processado pelo Chait**, **Requer atenção**, **Sem confirmação**, **Falhou** e **Cancelado**. Não usar “Entregue”, “Lido” ou “Aprovado” com base em resposta de transporte. No resumo do lote, mostrar quantidades por resultado. Um sucesso parcial não deve esconder os destinos pendentes.

**Reenviar** abre o painel preenchido com um único destino e canal. Não envia imediatamente. Revalidar elegibilidade, destino, texto, permissão, link e credenciais. Se o destinatário mudou, exigir escolha atualizada. Carregar o modelo vigente, indicando se a tentativa anterior foi personalizada. Em caso de envio anterior aceito ou incerto, alertar sobre possível duplicidade antes de confirmar. Criar novo registro vinculado ao anterior e preservar o histórico original. Proibir edição e exclusão de tentativas anteriores pela interface.

### RN-COM-03 · Garantias de processamento

1. **Confirmar uma única vez.** Criar chave de operação para cada composição. Validar autorização, destinatários, modelos, versões e estado dentro de transação curta. Bloquear o registro de proposta na mesma ordem de travas das ações existentes. Criar ou recuperar o vínculo público, gravar lote, entregas e auditoria atomicamente. Repetir a mesma requisição devolve o mesmo lote. Uma chave reapresentada com conteúdo diferente exige nova conferência.
2. **Persistir antes de despachar.** Enfileirar uma tarefa por destino após o commit, usando IDs e contexto mínimo. O banco mantém as pendências recuperáveis se Redis estiver indisponível. Prever recuperação controlada das pendências ainda não assumidas por nenhum worker, sem criar outro lote. Isso não inicia um novo envio de negócio.
3. **Assumir o trabalho.** Reutilizar `WithTenantContext` com empresa e ator originais, incluindo limpeza no final. Adquirir a entrega por transição atômica de pendente para em processamento, registrar tentativa e impedir que outro worker execute o mesmo destino. Falha de contexto, acesso revogado ou empresa inativa deve conduzir a resultado terminal seguro mesmo quando o middleware interrompe a execução.
4. **Revalidar antes da rede.** Conferir revisão vigente, validade, link ativo, integridade do PDF, cliente, autorização, condição de edição e versão verificada do canal. Alteração ou desativação de credencial invalida aquela entrega pendente. Usar a mensagem confirmada no lote, sem remontá-la a partir de um modelo editado posteriormente. Não substituir o link por URL nova. Mudança impeditiva cancela a entrega e registra o motivo.
5. **Executar e concluir.** Liberar as travas de banco antes de acessar a rede. Usar limites de tempo finitos e coordenação entre timeout do transporte, prazo do job e visibilidade da fila. Gravar o resultado e o identificador do provedor em nova transação curta. Se a rede já foi acionada, não prometer cancelamento retroativo. Revogar o link ainda impede aberturas futuras.
6. **Tratar interrupções.** Não repetir automaticamente chamadas externas com resultado desconhecido. Tarefa interrompida após o início da transmissão deve ser reconciliada como “Sem confirmação”. Uma segunda execução do job não pode redisparar uma entrega finalizada ou potencialmente enviada. Garantir recuperação de registros travados e alerta operacional sem criar novas autorizações de envio.

## 8. Dados e integração técnica

### Estrutura proposta

Adotar migrações incrementais, sem editar registros comerciais congelados. Nomes internos em inglês. Campos técnicos equivalentes podem ser adaptados às convenções vigentes, mantendo invariantes e testes.

| Estrutura | Conteúdo mínimo e restrição |
| --- | --- |
| `tenant_settings` | `allow_message_customization` booleano, padrão falso. Preservar os demais campos ao salvar. |
| `message_templates` | Empresa, evento, canal, versão, assunto opcional, corpo, versão padrão de origem, autor e datas. Novas versões usam `shared`. Preservar versões anteriores por canal e a unicidade por empresa, evento, canal e versão. Usar padrão versionado da aplicação quando não existir personalização. |
| `proposal_share_links` | Empresa, cliente, proposta, revisão, arquivo e hash do PDF, digest único do token, token cifrado, criador e data, revogação, responsável e motivo. Reusar a validade da revisão. Impedir concorrência de links vigentes com índice único condicional equivalente no MySQL e transação. |
| `communication_batches` | Empresa, cliente, evento, chave idempotente, identidade protegida da solicitação, operador e instante da confirmação. Unicidade por empresa e chave. |
| `proposal_communications` | Vínculo 1 para 1 entre lote e proposta, revisão, link e arquivo exatos. Preservar as relações comerciais no banco sem introduzir dependências com outros módulos futuros. |
| `communication_deliveries` | Lote, empresa, canal, UUID do evento, destinatário, origem e tipo Para/CC, versão da integração e modelo, personalização, conteúdo confirmado protegido, estado e vínculo de reenvio. Unicidade do evento e deduplicação por lote, canal e destino normalizado. |
| `communication_attempts` | Entrega, sequência, início, fim, resultado, código controlado, protocolo remoto e referência de duplicação. Uma sequência única por entrega. Não sobrescrever tentativas encerradas. |

**Integridade.** Usar `BelongsToTenant`, FK composta por empresa e proprietário e restrições compatíveis com MySQL 8.4. Conferir, entre outras, as chaves `(tenant_id, customer_id, id)` de propostas e `(tenant_id, proposal_id, id)` de revisões. Proteger o vínculo entre lote, revisão e link contra troca dentro da mesma empresa. Referenciar o vínculo do funcionário em `tenant_user`. Indexar consultas de histórico e pendências. Impedir rollback que descarte registros reais. Preservar propostas emitidas e seus PDFs anteriores.

**Conteúdo e auditoria.** Criptografar em repouso destinatários e conteúdo individual. Manter o texto final com marcador protegido no lugar do token e a referência imutável ao link usado. Na chamada externa, resolver somente aquele token e substituir o marcador. Para deduplicar destinos cifrados, usar índice derivado com chave protegida e escopo por empresa. Não registrar dados sensíveis na fila, em exceções ou nos logs de transporte.

Incluir no `ActivityRecorder` os novos tipos de entidade necessários. Registrar mudança da política, versão de modelos, geração, disponibilização e revogação de link, lote, reenvio e resultados. Guardar somente IDs, canal, ator, data, versão, contagens e códigos de situação na auditoria geral. Restringir o conteúdo detalhado ao histórico comercial. Não incluir tokens, senhas, URL do webhook, mensagem ou endereço integral na auditoria administrativa.

### Invariantes e falhas de gravação

- Se a confirmação falhar antes do commit, reverter lote, entregas e eventual link criado naquela transação. Um link já existente permanece intacto. Não despachar jobs na reversão.
- Salvar a configuração de comunicação sem redefinir outros campos de empresa. A edição de modelos usa versão esperada e recusa substituição concorrente. Preservar a última versão válida se a gravação falhar.
- Se o usuário acessa a mesma tela em duas empresas, uma ação de um contexto jamais pode escolher o SMTP, o webhook, o modelo ou o PDF do outro. O conteúdo de fila não carrega senhas, tokens ou o corpo completo.
- Preservar o texto do lote mesmo ao reenviar. Cada reenvio recebe nova confirmação e um novo registro. Histórico e trilha de auditoria são somente leitura para os usuários.

### Pontos de integração conferidos no código local

| Área | Referências e cuidados |
| --- | --- |
| Painel | `ViewProposal`, `resources/views/filament/proposals/view.blade.php`, `ProposalPolicy`, `CompanySettings`, `UpdateCompanySettings`, `AppPanelProvider`, `TeamSettings`, `DrawerDiscard` e `FormErrors`. Registrar a nova página na navegação explícita. |
| Documento | `IssueProposalRevision`, `ProposalSnapshot`, `ProposalRevision`, `ProposalDocumentController` e `PrivateFileContents`. Não afrouxar a rota autenticada. Preservar `RecordProposalDecision` e `CreateWorkOrderFromProposal`. |
| Empresa e papéis | `TenantContext`, `AuthorizationTransaction`, `PermissionResolver`, `PermissionKey`, `PermissionSeeder`, `TenantRoleSeeder` e `PrepareUiPreview`. Respeitar a impossibilidade de delegar permissões que o operador não possui. |
| Integrações | `TenantIntegration`, `ManageIntegrations`, `IntegrationConfiguration`, `PublicDestination`, `AuthenticatedSmtp`, `ProbeProcess` e `ChaitTest`. Compartilhar transporte e validação sem confundir teste e envio comercial. |
| Chait | `ExternalWebhookController::receive`, `WebhookEvents`, `WebhookProcessor` e `WebhookFlowStarter`. Usar como referência de comportamento externo e de homologação. |

**Compatibilidade com DEV-INT-01.** Manter o teste SMTP com um destinatário informado pelo operador em cada tentativa e o teste Chait com dados fictícios. Preservar os limites exclusivos de teste. Os envios comerciais usam autorização, destino, limites e histórico próprios. Manter `GuardsBusinessFlows` e ampliar a regressão para verificar ausência de lotes, jobs e chamadas comerciais em emissão, aceite, recebimento e publicação. Nenhuma transição anterior passa a acionar envio.

**Documentação de segurança.** Aplicar ao novo acesso os princípios de [isolamento entre empresas](https://cheatsheetseries.owasp.org/cheatsheets/Multi_Tenant_Security_Cheat_Sheet.html), [proteção da URL contra vazamentos por referência](https://cheatsheetseries.owasp.org/cheatsheets/Forgot_Password_Cheat_Sheet.html#url-tokens) e [exclusão de dados sensíveis dos logs](https://cheatsheetseries.owasp.org/cheatsheets/Logging_Cheat_Sheet.html#data-to-exclude) da OWASP. O link da proposta permite consultas repetidas enquanto vigente.

## 9. Critérios de aceite

Usar dados fictícios em duas empresas. Para o cenário principal, criar uma proposta com duas revisões, um solicitante com mais de um telefone, outro contato ativo, um inativo e um endereço manual. Simular DNS, relógio, Redis e transportes conforme o cenário. Usar MySQL isolado para vínculos, transações e concorrência. Bloquear tráfego externo imprevisto na suíte.

| ID | Verificação | Resultado esperado |
| --- | --- | --- |
| CA-COM-01 | Salvar, emitir, aprovar ou recusar proposta, receber equipamento e publicar certificado | Nenhum envio automático, lote, link ou job comercial. Aceite e geração da OS continuam funcionando. |
| CA-COM-02 | Abrir e cancelar o envio na página ou no painel, com e sem canais verificados | Sem efeitos externos. Canais indisponíveis têm orientação. Copiar link independe das integrações. |
| CA-COM-03 | Pesquisar cliente, solicitante e contatos com vários telefones | Listas corretas por empresa e cliente. Sem inativos ou escolha arbitrária de WhatsApp. |
| CA-COM-04 | Adicionar manualmente, duplicar, adulterar IDs e combinar CC com vários principais | Validar e deduplicar por canal. Impedir CC ambíguo. Não alterar os cadastros nem a revisão. |
| CA-COM-05 | Enviar e-mail a dois principais e WhatsApp a um deles | Um lote, três entregas, destinos privados, nome correto em cada texto, mesmo PDF e nenhuma exposição entre principais. |
| CA-COM-06 | Enviar a um principal com duas cópias visíveis | Três entregas, uma mensagem por endereço, saudação ao principal e cabeçalhos coerentes. Reenviar só uma cópia não repete o grupo. |
| CA-COM-07 | Ligar e desligar a personalização, inclusive com alteração direta do Livewire | Padrão bloqueado. Somente a combinação de permissão e chave ativa admite edição. O modelo original permanece intacto. |
| CA-COM-08 | Editar e restaurar modelos em empresas diferentes | Versões isoladas, prévia fictícia, substituição em português, rejeição de campo desconhecido, link ausente e quebra de linha no assunto. |
| CA-COM-09 | Alterar modelo, telefone ou canal entre prévia e confirmação | Exigir nova conferência. Depois da confirmação, alterações do modelo não reescrevem o histórico. |
| CA-COM-10 | Acessar menu, ações, histórico e reenvio com permissões combinadas, perfil técnico e usuário de outra empresa | Servidor aplica todas as restrições. Sem vazamento de preços, destinos, conteúdo ou link por HTML, consultas ou respostas Livewire. |
| CA-COM-11 | Gerar e copiar em duas abas ao mesmo tempo | Um único link ativo por revisão. A abertura anônima exibe exatamente o arquivo oficial. Nenhum envio registrado pela simples cópia. |
| CA-COM-12 | Abrir rascunho seguinte e depois emiti-lo | Rascunho preserva o acesso anterior. Emissão invalida a URL antiga imediatamente, sem apontá-la para a nova revisão. |
| CA-COM-13 | Testar último minuto da validade e meia-noite seguinte, com aceite e recusa | Aplicar o fuso da empresa inclusive após decisão. Não permitir novo envio após decisão. |
| CA-COM-14 | Revogar link com entregas pendentes e gerar outro explicitamente | Bloquear a URL original e os envios pendentes daquele link. Nova URL diferente. Nenhuma reativação retroativa. |
| CA-COM-15 | Token inexistente, empresa desativada, revisão divergente, arquivo trocado ou corrompido | Resposta pública uniforme sem PDF. Testar headers, ausência de cache, limites e sigilo dos logs. |
| CA-COM-16 | Testar SMTP e proposta no mesmo processo com duas empresas | Credenciais e remetentes corretos. Nenhum anexo de PDF, fallback global ou alteração de convites administrativos. |
| CA-COM-17 | Inspecionar JSON do WhatsApp e simular retornos do Chait | As mesmas quatro chaves do teste, mensagem completa com link e identificação única. Distinguir captura, processamento, duplicação, falha e resultado sem confirmação. |
| CA-COM-18 | Repetir confirmação, duplicar job e interromper worker após transmitir | Nenhuma repetição silenciosa. Resultado incerto requer conferência. A pendência anterior ao início é recuperável. |
| CA-COM-19 | Desativar integração, revogar permissão, trocar revisão ou vencer o prazo antes da execução | Bloquear a entrega afetada, registrar motivo e limpar o contexto empresarial antes do próximo job. |
| CA-COM-20 | Simular sucesso parcial e reenviar só a falha | Preservar o sucesso. Novo ID para o reenvio explícito, vinculado à tentativa original. Nenhuma outra mensagem é repetida. |
| CA-COM-21 | Conferir histórico, auditoria e logs após alterar o modelo e revogar o link | Conteúdo histórico preservado com link protegido. Sem segredos em logs, fila, notificações e auditoria. |
| CA-COM-22 | Homologar interface em 1440 e 390 px e por teclado | Painel utilizável, foco correto, validação local, ausência de duplo clique e confirmação única de descarte, inclusive com rede lenta. |
| CA-COM-23 | Homologar duas propostas em sequência para um mesmo número de teste | Conferir as duas mensagens efetivas e os dois PDFs corretos. Um HTTP 200 ou a simulação do adaptador não substitui essa evidência externa. |

### Roteiro mínimo de homologação funcional

1. Em **Comunicações → Modelos de mensagens**, deixar a edição bloqueada. Configurar o modelo com variáveis e abrir uma proposta emitida. Confirmar prévia sem edição. Liberar a chave, personalizar um envio e confirmar que o próximo continua com o modelo original.
2. Selecionar os três destinos do exemplo e simular falha somente no WhatsApp. Verificar o histórico e reenviar apenas essa entrega. Copiar o link em janela anônima e comparar o PDF com o original.
3. Criar uma revisão em rascunho, testar o link anterior e emitir a revisão. Verificar que o link anterior parou de funcionar. Repetir com revogação e com relógio controlado no vencimento.
4. Separar os testes simulados dos externos. Para o teste externo, usar ambiente autorizado, caixa controlada, workspace Chait dedicado e número de homologação. Verificar modo Ativo, campos e fluxo, inclusive o CA-COM-23. Não usar dados ou contatos reais de clientes.

## 10. Instruções de implementação para o Codex

> Implemente a **DEV-INT-02** no repositório SEND conforme este PRD. Leia o `AGENTS.md`, os seis documentos oficiais indicados nele, o PRD e as evidências da DEV-INT-01. Inspecione o estado atual antes de editar e preserve as mudanças em andamento. Entregue apenas o compartilhamento manual de propostas. Mantenha aprovação, numeração, OS, certificados, credenciais administrativas e demais fluxos independentes.

**Sequência técnica sugerida para a mesma entrega**

1. **Base e administração.** Migrações, regras de acesso e atualização de papéis, modelos compartilhados por evento, chave empresarial, validação e testes.
2. **Documento.** Resolver elegibilidade, implementar emissão e revogação de links, consulta do PDF e testes de validade, privacidade e concorrência.
3. **Envio.** Painel, destinatários, prévias, confirmação idempotente, gravação do lote, fila, transportes, histórico e reenvio seletivo.
4. **Verificação.** Revisar regressões de segurança e interface. Atualizar PRD, BRD, arquitetura, banco, mapa de telas e planejamento nas partes afetadas. Registrar as evidências em `docs/evidencias/DEV-INT-02/` sem segredos.

A autorização de compartilhamento é exclusiva das propostas e deste fluxo. Ao reconciliar a documentação, explicitar a exceção de consulta por token para o PDF de proposta. Preservar a proibição de PDF público de certificados, a confidencialidade dos arquivos privados e as restrições de homologação. Não liberar o painel produtivo nessa tarefa.

**Conclusão exigida.** Executar os testes específicos, regressão do SEND em `send_test`, verificações de concorrência, navegador, Laravel Pint, build e `git diff --check` conforme o projeto. Documentar a fila e sua recuperação, origem pública HTTPS, tratamento dos logs, concessão de permissões existentes e mapeamento do Chait. Nenhuma ação contra serviços reais sem autorização. Não executar deploy, push, limpeza de banco ou alterações em outros repositórios.

Entregar um resumo das alterações, migrações, comandos realmente executados e resultados por critério. Identificar o que foi simulado e o que ainda depende de homologação externa. A conclusão do código local não equivale à liberação dos envios em produção.
