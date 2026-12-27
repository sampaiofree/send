# SEND • Revisão dos textos da interface

**19 de dezembro de 2026  ·  Revisão de código para decisão do produto**

A recomendação inicial é atualizar o cadastro de unidades e instalações. O campo obrigatório “Nome” identifica a instalação, mas aparece logo após o nome, o telefone e o e-mail do responsável. A nova ordem deve esclarecer o que preencher antes de o usuário começar a digitar.

**Atualização de 26/12/2026.** As propostas anteriores sobre unidades, setores e complementos abaixo foram substituídas pelo [formulário simplificado](Mapa_Telas_Navegacao_MVP.md#6-clientes-e-equipamentos).

## Primeira tela sugerida

| Seção | Campos na ordem de preenchimento |
|---|---|
| Identificação | Tipo de instalação \* · Nome da unidade ou instalação \* |
| Dados da embarcação | Tipo de embarcação · Número IMO da embarcação |
| Endereço da instalação (opcional) | CEP / código postal · País · Rua, avenida ou outro logradouro · Número · Complemento · Bairro · Cidade · Estado / UF |
| Contato no local (opcional) | Nome do responsável no local · Telefone de contato · E-mail de contato |
| Informações complementares | Código da instalação no cliente (opcional) · Observações sobre o local |

\* Campos obrigatórios. Para embarcações, usar “Nome da embarcação” e exibir os dados específicos. O endereço principal continua no cadastro do cliente. A seção complementar pode iniciar recolhida quando vazia. Ao editar um registro preenchido ou apresentar erro de validação, mostrar a seção correspondente.

**Exemplo de preenchimento.** A unidade se chama “Unidade de Ubu”. O cliente a identifica como “UBU-001”. O SEND gera o código “LOC-001” ao salvar, independentemente do código do cliente. São exemplos fictícios.

**Risco de escolha errada.** Em solicitações, propostas e OS, o seletor compartilhado usa apenas o nome. O cadastro permite duas unidades chamadas “Matriz” para o mesmo cliente. Se houver nomes repetidos, sugiro acrescentar cidade e UF nas opções e usar o código interno para diferenciá-las quando necessário. Exemplos de exibição — “Matriz · Vitória/ES · LOC-001” e “Matriz · Serra/ES · LOC-002”. Essa melhoria no seletor é uma proposta separada da alteração de rótulos. Manter intacto o nome que segue para os documentos.

## Recomendações por tela

As tabelas são propostas de redação. As duas decisões já discutidas são identificar claramente o nome da unidade logo após o tipo e posicionar o código do cliente em informações complementares. Os demais textos ficam para avaliação. Os termos entre parênteses e antes de um ponto médio na primeira coluna ajudam a localizar o campo.

### 01  ·  Endereços e instalações

O nome identifica o lugar. O responsável identifica uma pessoa. No formulário atual, o nome do lugar vem depois do telefone e do e-mail do responsável. Os dois primeiros campos devem ser o tipo e o nome.

| Texto atual ou contexto | Texto sugerido | Uso |
|---|---|---|
| Cadastro rápido · Cadastrar novo endereço | Cadastrar unidade ou instalação | O mesmo formulário atende a uma filial, uma fábrica e um navio. |
| Tipo | Tipo de instalação | Manter as opções configuradas pelo laboratório. |
| Nome | Nome da unidade ou instalação | Logo abaixo do tipo. Exemplo de preenchimento — Matriz, Filial Vitória ou Unidade de Ubu. |
| Nome · quando o tipo for embarcação | Nome da embarcação | Exemplo de preenchimento — Navio Esmeralda. Usar a classificação do tipo, sem comparar o texto digitado pelo cliente. |
| Código informado pelo cliente | Código da instalação no cliente (opcional) | Em Informações complementares. Ajuda — Informe o código que o cliente usa para identificar esta instalação, se houver. Exemplo — UBU-001. |
| Responsável | Nome do responsável no local | Agrupar com telefone e e-mail na seção Contato no local. |
| Telefone | Telefone de contato | Dentro do cadastro da instalação, para distingui-lo do telefone geral do cliente. |
| E-mail | E-mail de contato | Pode ser um e-mail compartilhado da unidade. |
| Número IMO | Número IMO da embarcação | Exibir apenas para embarcações. Manter separado do código interno do cliente. |
| Logradouro | Rua, avenida ou outro logradouro | Aplica-se também ao endereço principal, que usa o mesmo conjunto de campos. |
| Observações | Observações sobre o local | Exemplo — Acesso pela portaria 2. |
| Salvar localização | Salvar instalação | Usar “Salvar e selecionar” quando a ação também volta ao formulário de origem. |
| Localização salva | Instalação salva | No cadastro rápido, usar “Instalação cadastrada e selecionada”. |
| Listagem · Localização | Unidade ou instalação | Manter o endereço postal em coluna própria. |

**Referência no código** — CustomerResource::locationFields(), CustomerResource::addressFields(), LocationsRelationManager, RegistrationActions::location().

### 02  ·  Clientes, tipos e equipamentos

O termo “unidade” pode indicar uma instalação, uma unidade de medida ou uma unidade de cobrança. Usar o complemento que identifica o contexto.

| Texto atual ou contexto | Texto sugerido | Uso |
|---|---|---|
| Nome / razão social | Nome completo ou Razão social | Alternar conforme pessoa física ou jurídica, assim como já ocorre com CPF e CNPJ. |
| Contato · Nome | Nome do contato | Evita confusão com o nome do cliente ou da unidade. |
| Instalações e setores · Nome | Nome do tipo de instalação ou Nome do setor | Usar o rótulo correspondente ao cadastro aberto. |
| Tipo de equipamento · Nome | Nome do tipo de equipamento | Exemplo — Manômetro. |
| Campos técnicos · Rótulo | Nome do campo | Exemplo — Faixa de medição. |
| Identificação interna | Código do equipamento no SEND | Indicar que o sistema gera o código ao salvar. |
| TAG | TAG do equipamento | Ajuda — Identificação usada pelo cliente, como MAN-025. Manter o número de série separado. |
| Localização · Endereço ou instalação | Unidade ou instalação do equipamento | Identifica o local permanente no cadastro. |
| Detalhamento da localização | Local exato do equipamento | Exemplo — Painel 3, ao lado da bomba 2. Manter Setor separado. |
| Conferi as coincidências e desejo salvar este equipamento. | Verifiquei os possíveis duplicados e quero salvar o equipamento. | Manter o aviso e a confirmação exigidos pelo cadastro. |

**Referência no código** — CustomerResource, AssetResource, AssetTypeResource, LocationCatalog.

### 03  ·  Solicitações e propostas

Identificar a pessoa que registrou o pedido e o contato do cliente separadamente. As instruções técnicas acompanham o serviço. As informações comerciais têm outra finalidade.

| Texto atual ou contexto | Texto sugerido | Uso |
|---|---|---|
| Solicitações · Atendimento na coluna e Responsável no filtro | Registrado por | Os dois usam o usuário que cadastrou a solicitação. |
| Solicitada a partir de / Solicitada até | Registrada a partir de / Registrada até | O filtro consulta a data de criação no sistema. |
| Prazo desejado pelo cliente | Data desejada pelo cliente | O controle recebe uma data, sem quantidade de dias. |
| Identificação / TAG | TAG do equipamento | No item, mostrar a TAG dentro da identificação do equipamento selecionado, se cadastrada. Editar apenas no cadastro de equipamento. |
| Local de execução | Local solicitado para o serviço | No item da solicitação. O local efetivo só será conhecido na execução. |
| Faixa informada (legado) | Faixa informada na solicitação original | Evita apresentar linguagem de desenvolvimento ao atendente. Preservar o valor anterior. |
| Contato solicitante | Solicitante | Usar o mesmo nome na solicitação, proposta e OS quando o campo selecionar a mesma pessoa. |
| Modelo | Modelo da proposta | Distingue a proposta do modelo do instrumento. |
| Equipamentos · Por quantidade / Identificado | Por tipo e quantidade / Selecionar equipamento | A proposta aceita um equipamento identificado por item. A OS permite selecionar vários. |
| Instalação do cliente | Unidade ou instalação | No cabeçalho da proposta, corresponde ao mesmo cadastro usado na solicitação. |
| Local do item (opcional) | Unidade ou instalação deste item (opcional) | O campo seleciona uma instalação cadastrada. |
| Formalizar proposta | Emitir proposta | Explicar na confirmação que será gerado um PDF e alterações posteriores exigirão nova revisão. Não prometer envio automático. |
| Registrar decisão | Registrar resposta do cliente | O usuário informa o aceite ou a recusa já recebidos. |
| Quem autorizou ou respondeu | Nome de quem respondeu pelo cliente | Funciona tanto para aprovação quanto para recusa. |
| Data e hora reais | Data e hora da resposta | Manter o fuso horário ao lado. |
| Meio da decisão | Como o cliente respondeu? | Manter as opções atuais. |
| Referência | Referência da resposta | Ajuda — Informe a referência da resposta ou anexe o comprovante. |

**Referência no código** — CustomerRequestResource, ViewCustomerRequest, ProposalResource, ViewProposal e detalhes em Blade.

### 04  ·  OS, execução e recebimento

A instalação do equipamento, o local previsto na OS e o local onde ocorreu o atendimento podem ser diferentes. Os rótulos devem mostrar qual informação está sendo preenchida.

| Texto atual ou contexto | Texto sugerido | Uso |
|---|---|---|
| Responsável | Coordenador da OS | O campo aponta para o coordenador. A execução já tem Técnico responsável. |
| Local padrão da OS | Local previsto para os serviços | Ajuda — Será usado nos itens que não tiverem local próprio. |
| Local do item | Local previsto para este item | No planejamento da OS. |
| Herdar da OS | Usar o local da OS | Mesma regra, com a consequência explícita. |
| Pedido do cliente | Nº ou referência do pedido do cliente | O campo armazena a referência do pedido de compra. |
| Solicitação do cliente (opcional) | Descrição ou referência da solicitação (opcional) | O campo da OS recebe texto livre. Não sugere que o usuário está vinculando um registro. |
| Por quantidade | Por tipo e quantidade | Aproxima a opção da usada na proposta. |
| Serviço real | Serviço desta execução | O registro também aceita serviço interrompido ou não realizado. |
| Motivo de diferença ou adicional | Motivo da alteração ou do serviço adicional | Exemplo — O cliente pediu a inclusão de um manômetro no local. |
| Tipo de local efetivo | Onde ocorreu o atendimento? | O seletor oferece laboratório próprio, instalação do cliente ou outro local, conforme a modalidade. |
| Local efetivo | Nome do local de atendimento | Campo de texto que detalha o local. |
| Classificação efetiva | Acreditação do serviço | Manter as opções Acreditado e Não acreditado e as regras técnicas vigentes. |
| Data real do serviço | Data de execução do serviço | Distingue a data do atendimento da data de registro. |
| Alcance do impedimento | O que deve ficar bloqueado? | As opções atuais diferenciam as execuções afetadas e a OS inteira. |
| Custódia / Situação de custódia | Situação do recebimento e da devolução | Na coluna estreita, usar “Situação” se o título da tela identificar o processo. |
| Último evento | Data da última movimentação | A coluna mostra data e hora. O tipo da movimentação já aparece na situação. |

**Referência no código** — WorkOrderResource, ViewWorkOrder, ServiceExecutionItemPage, AssetCustodyEventResource e telas de execução.

### 05  ·  Certificados e configurações

Preservar as expressões técnicas quando elas indicam responsabilidades diferentes. “Conferir”, “aprovar” e “publicar” continuam sendo ações próprias.

| Texto atual ou contexto | Texto sugerido | Uso |
|---|---|---|
| Data real | Data de execução do serviço | No resumo do certificado. A data de emissão é outra informação. |
| Local da instalação | Setor e local do equipamento | Na tela de edição do certificado, esse valor combina setor e detalhe. O navio ou unidade já tem campo próprio. |
| Preparar identificação | Preparar número e QR Code | Usar no fluxo de importação, em que o usuário prepara a identificação do documento. |
| Devolver | Devolver para correção | Deixa claro o que acontece com o certificado. |
| Para aprovar no meu escopo | Certificados que posso aprovar | Ajuda — Exibe os documentos que sua autorização técnica permite aprovar. O filtro não atribui o documento exclusivamente a uma pessoa. |
| Rev. | Revisão | Em listas com espaço suficiente. |
| Contador inicial | Número inicial da sequência | Distingue o início da sequência do próximo número a ser usado. |
| Próximo contador do período | Próximo número do período | Manter a prévia do documento e o motivo do ajuste. |
| Reinício anual | Reiniciar a numeração a cada ano | Preservar os bloqueios após o primeiro uso. |
| Serviços · Descrição | Descrição comercial do serviço | O valor pode preencher a descrição comercial da proposta. |
| Exige documento | Exige certificado ou laudo | Manter separada a exigência de aprovação técnica. |
| Autorizações técnicas · Início / Até | Início da autorização / Fim da autorização | Quando não houver prazo final, manter “Sem data final”. |

**Referência no código** — EditCertificateDraft, CertificateResource, NumberingSettings, ServiceResource, TeamSettings e resumo do certificado em Blade.

## Como verificar a primeira alteração

1. Abrir a inclusão e a edição em Clientes. Confirmar que o primeiro nome solicitado é o da instalação e que a pessoa de contato está em uma seção própria.
2. Repetir pelo cadastro rápido de Solicitações, Propostas e OS. O usuário deve saber que o novo local ficará salvo no cliente mesmo se abandonar o formulário de origem. Manter a ação “Salvar e selecionar”.
3. Testar unidade comum e embarcação. Confirmar que endereço, contato e código externo continuam opcionais e que os campos específicos de embarcação aparecem quando aplicáveis.
4. Verificar uma instalação existente com código próprio. Reabrir e salvar com a seção recolhida não deve apagar dados. Conferir o tratamento de erros no celular e no computador.
5. Revisar também listagens, mensagens e testes de interface. Há verificações do texto “Cadastrar novo endereço” em WorkOrderTest. Atualizar a expectativa sem remover as verificações de permissão.

## Escopo da revisão

Leitura estática do código local do SEND, com base no commit 22defc8 e nas alterações em andamento no momento da consulta. Foram considerados formulários Filament, seletores, ações, filtros, telas Blade e regras de cadastro relacionadas. A redação deve ser conferida na interface antes da implantação, especialmente em solicitações, que estavam em edição. Os textos de documentos oficiais, os dados armazenados, as permissões e os estados do fluxo permanecem fora desta proposta. Nenhum arquivo do aplicativo foi modificado e nenhum teste funcional foi executado.
