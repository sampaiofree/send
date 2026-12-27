# SEND | Importação de certificados já emitidos

[Módulos](../README.md) · [Estado atual](../../planejamento/estado-atual.md) · [Evidências locais](../../evidencias/Importacao-de-certificados/README.md) · [Pendências](../../planejamento/pendencias.md)

**PRD v1.0 · Atualização de 26/12/2026 · QR opcional no acervo**  
**Base consultada** — [sampaiofree/send · main · ed2bfbd](https://github.com/sampaiofree/send/tree/ed2bfbdc2b493e59a7e2086c922f76835e073495)

> **Objetivo.** Permitir que a equipe selecione o cliente, anexe um certificado oficial do sistema anterior, informe os dados impressos e escolha quem poderá acessá-lo. O PDF original chega ao mesmo portal dos certificados emitidos pelo SEND.

## 1. Escopo e premissas

A empresa migrará definitivamente para o SEND. A partir da virada, as novas emissões seguem o fluxo normal do SEND. A equipe poderá importar o acervo anterior aos poucos, mesmo depois de iniciar as novas emissões.

**Um único fluxo de importação.** Sem atendimento, proposta, OS, execução, recebimento, cadastro obrigatório de equipamento, conferência ou nova aprovação técnica. O operador registra um documento já emitido. Preservar emissão, numeração, assinatura e selo. A equipe pode obter o QR de consulta antes de anexar o PDF. O SEND mantém o arquivo recebido intacto.

**Escolhas operacionais propostas para o MVP.** Equipamento opcional, uma ação restrita à equipe autorizada e um PDF por vez. Sem novo perfil de usuário, assistente de migração, OCR, importação em massa ou fila de aprovação. Não criar painel separado para o cliente.

Este PRD complementa os PRDs de Execução de Serviços e Portal do Cliente Multiusuário. A importação de um PDF durante uma execução atual continua obedecendo às validações e à aprovação técnica existentes. Identificar cada fluxo pela origem do documento.

## 2. Tela e ação principal

Em **Certificados → Importar certificado existente**, abrir um painel lateral com formulário curto. Exibir a prévia privada do arquivo no mesmo contexto para facilitar a conferência dos dados digitados.

| Campo | Comportamento |
|---|---|
| Cliente | Obrigatório. Buscar cliente da prestadora atual e permitir cadastro rápido conforme permissão existente. |
| Unidade ou instalação | Opcional. Após o cliente, listar apenas as unidades ativas dele. **Cadastrar unidade ou instalação** salva e seleciona no painel. A primeira importação fixa a unidade do certificado e preserva nome e tipo em **Ver acervo**. As revisões herdam a identificação. A seleção não movimenta o equipamento. |
| QR Code de verificação | Opcional. Oferecer **Baixar QR Code** em PNG e **Copiar link** antes do anexo. |
| PDF original | Obrigatório. Um arquivo completo por revisão. Exibir nome, prévia quando compatível e opção de substituir antes de confirmar. |
| Número original | Obrigatório. Texto conforme o documento, com prefixo, ano, barras e zeros. Manter separado da revisão. |
| Revisão original | Obrigatória. Aceitar a primeira importação em qualquer revisão numérica, inclusive 00, 02 ou 15. Preservar a apresentação original. Não preencher 00 silenciosamente. |
| Data de emissão | Obrigatória. Usar a data impressa no PDF. Registrar separadamente data e hora da importação. |
| Próxima calibração | Opcional. Transcrever a data da revisão, mesmo que já tenha passado. Consultar em **Ver acervo**. Não calcular validade, gerar intervenção, alterar o prazo operacional de equipamento e serviço nem expor o campo no QR ou no portal. |
| Classificação | Acreditado ou não acreditado, conforme o original. Sugerir a série correspondente quando a configuração permitir. Não aplicar selo ao arquivo. |
| Equipamento | Opcional. Permitir selecionar um equipamento do cliente ou vinculá-lo posteriormente. Com `assets.manage`, oferecer cadastro básico no mesmo fluxo com o cliente selecionado. Salvar e selecionar mantém os demais campos e o QR. Não exigir criação de equipamento nem de serviço. |
| Portal do cliente | Reutilizar o bloco de disponibilização, contatos e envio descrito na seção 5. |

Antes de confirmar, mostrar cliente, número, revisão e destino no portal junto ao botão. Exemplo de resumo para um certificado disponível para três pessoas.

> Mar Azul · Certificado 004587/2025 · Revisão 02  
> Disponível para 3 usuários · Nenhum aviso será enviado.

Ações **Cancelar** e **Importar certificado**. Não acrescentar confirmação intermediária no caso comum. Se houver conflito, informar o motivo ao lado do campo e preservar o preenchimento. Permitir desistir antes da gravação sem reservar o número.

Na listagem interna existente, identificar a origem **Acervo importado** e permitir filtrar por origem. Mostrar número, revisão, cliente, data de emissão e disponibilidade. Exibir quem importou e quando no detalhe. Não mostrar links para OS inexistentes. Um equipamento vinculado depois não altera o PDF nem gera revisão.

### QR de verificação da revisão

Ao abrir o painel, reservar uma URL opaca exclusiva desta tentativa, sem criar certificado ou reservar número. Se desejar incluir o QR, baixar o PNG, inseri-lo no arquivo de origem antes da assinatura, gerar o PDF final e importá-lo no mesmo painel. Preservar documentos já assinados. É permitido importar sem inserir a imagem. O SEND não confere automaticamente se o PDF contém o QR correto.

A reserva pendente dura até 24 horas. Manter o painel e a sessão ativos. Corrigir dados inválidos ou repetir o download conserva o endereço. Cancelar ou descartar encerra a tentativa. Uma nova abertura gera outra URL. Em caso de falha na preparação, avisar e permitir a importação sem QR. Se a URL já apresentada ficou indisponível, impedir a vinculação em vez de substituir o link silenciosamente.

Após a gravação, **Ver acervo** permite baixar novamente o PNG de cada revisão com reserva vinculada. A consulta pública identifica o acervo, a empresa que o registrou, número, revisão original, data de emissão e situação. Uma revisão substituída conserva seu endereço. Nenhum PDF, cliente, ativo ou resultado integra a consulta. O registro no acervo não atesta a assinatura ou a validade técnica. Importações antigas permanecem intactas.

## 3. Virada da numeração

### 3.1 Regra de implantação

Antes da primeira emissão interna, identificar o maior contador utilizado **ou reservado** no sistema anterior por série e período aplicável. Configurar o próximo número do SEND acima desse limite. Registrar a referência de virada uma única vez, usando a configuração de numeração existente. Se a empresa informar o próximo contador, calcular o limite histórico como o contador inicial menos um, sem pedir o mesmo dado duas vezes.

**Exemplo.** A última reserva antiga foi 5000. O SEND começa em 5001. Mesmo que apenas 20 PDFs tenham sido importados, as emissões internas não podem ocupar as lacunas anteriores. A referência histórica continua 5000 quando o SEND já estiver emitindo 5300.

| Operação na mesma sequência e período | Resultado |
|---|---|
| Importar 3500, ainda livre | Preservar 3500. Não alterar o próximo número interno. |
| Importar 5000, ainda livre | Aceitar como último número histórico possível. |
| Importar 5001 ou superior, ainda livre | Interromper a importação comum e orientar a revisão da configuração pela pessoa autorizada. Não avançar o contador automaticamente. |
| Importar número interno já reservado, emitido, cancelado ou abandonado | Recusar. Não transformar o arquivo em revisão de um certificado do SEND. |
| Importar número histórico já cadastrado | Aplicar as regras de revisão da seção 4. |

### 3.2 Regras de integridade

- Usar o mesmo cadastro de números para certificados internos e históricos, conforme RN-NUM-005. Preservar o texto exibido e comparar pela identificação normalizada. Usar também o contador na série e no período quando o formato for reconhecido. Não reduzir um código como CAL-0001/2025 aos dígitos isolados.
- A identificação completa do certificado é única por prestadora e tipo documental, inclusive entre clientes. Não liberar duplicidade mudando o cliente. Séries e períodos distinguem contadores conforme a configuração, sem permitir duas identificações completas iguais no mesmo escopo.
- Quando a série for inequívoca, resolvê-la sem perguntar. Se houver ambiguidade real, pedir apenas a série aplicável. Para código antigo fora do formato atual, preservar o identificador externo na série histórica correta após verificar unicidade e ausência de colisão com a faixa interna. Não inferir um contador novo por aproximação.
- Havendo reinício anual, considerar o período original da série, sem deslocar o contador do ano atual. Se o sistema anterior repetia exatamente o mesmo identificador em anos distintos sem diferenciador impresso, sinalizar a colisão para tratamento antes de importar esses casos. Não inventar sufixos.
- Se o SEND já tiver emitido certificados, preservar reservas e contadores atuais. Nunca reduzir o próximo número para acomodar o acervo. Divergência no limite histórico deve ser corrigida na configuração, com permissão e auditoria, sem etapa de aprovação em cada importação.

## 4. Revisões sem duplicidade

O número identifica o certificado. Cada revisão tem seu PDF próprio. A primeira revisão importada pode ser 02 mesmo que 00 e 01 não estejam disponíveis. Exibir “Importe primeiro a revisão vigente” ao lado do campo de revisão. Não criar revisões fictícias. Comparar a ordem numericamente, tratando 2 e 02 como a mesma revisão.

| Situação | Comportamento |
|---|---|
| Número novo e revisão 02 | Registrar 02 como vigente. O operador deve escolher o PDF vigente do acervo para começar. |
| Número e revisão já existentes | Impedir duplicação ou substituição, inclusive se o arquivo for diferente. Oferecer abrir o registro existente quando autorizado. |
| Mesma origem histórica, mesmo cliente e revisão superior | Mostrar a revisão atual e a nova. Usar **Importar revisão 03 e substituir a 02** como confirmação. Manter o número e o PDF anterior. |
| Revisão inferior à vigente | Oferecer **Adicionar ao histórico**. Não alterar o vigente, os acessos ou a sequência. Não enviar avisos. |
| Número vinculado a outro cliente, documento cancelado ou origem interna | Bloquear sem revelar dados de outro cliente e sem reativar o certificado. |

A substituição só ocorre quando o novo PDF estiver armazenado e validado. Se falhar, a revisão anterior continua vigente. Preservar apenas uma revisão vigente. Importar uma revisão posterior reaproveita a identificação reservada, sem chamar novamente o alocador de números.

Uma nova medição ou serviço feito após a migração segue o fluxo de execução do SEND. Este recurso serve exclusivamente para documentos já emitidos. Não permitir editar o PDF oficial nem produzir uma revisão técnica por esse atalho.

## 5. Portal e entrega

Reutilizar o comportamento do PRD do Portal do Cliente Multiusuário, inclusive no acesso por link direto, PDF e ZIP.

- **Cadastrar contato** em **Contatos autorizados** pede nome e e-mail individual. WhatsApp é opcional. Ao salvar, acrescentar a pessoa à seleção sem remover as anteriores. Atualizar os destinatários e confirmar novamente o consentimento se houver mudança. A autorização individual fica efetiva apenas na conclusão da importação. Descartar a importação mantém os cadastros salvos sem criar concessão ou disparar aviso.
- **Disponibilizar no portal** vem marcado na primeira importação vigente. **Enviar notificação por e-mail** e **Enviar notificação por WhatsApp** começam desmarcados. Escolher uma vez em **Contatos autorizados**. Ao habilitar um canal, usar os dados cadastrados dos selecionados. Incluir pessoas com acesso total apenas se escolhidas, sem alterar o acesso delas. Mostrar a prévia e as contagens por canal. Reter bloqueia todos os acessos externos, inclusive os totais, e desabilita o envio.
- WhatsApp exige Chait verificado, telefone válido e confirmação do consentimento nos números escolhidos e do modo Ativo. A equipe pode ter obtido a autorização fora do SEND. O acesso ainda não ativado não impede o aviso. Enviar o convite de ativação somente se solicitado por e-mail. Revalidar na fila e respeitar bloqueios explícitos. Uma correção de e-mail preserva as autorizações, invalida os envios da versão anterior e permite solicitar novo envio no cadastro atualizado.
- Mostrar o número único automaticamente. Se houver vários, marcar o primeiro válido e permitir escolher um ou mais números do mesmo contato. Recusar destinos repetidos ou alterados após a conferência. Indicar quem ficou sem WhatsApp e por quê.
- O modelo **Certificado disponível no portal** em **Configurações → Comunicações → Modelos de mensagens** fornece o texto comum aos dois canais. Usar a versão solicitada e o link para login, sem anexar o PDF.
- Como não há atendimento, não sugerir automaticamente um solicitante. Listar contatos do cliente para seleção e destacar separadamente quem já tem acesso total. Não conceder acesso por ser o contato principal.
- Contatos restritos veem apenas os certificados autorizados. Se não houver contato selecionado nem usuário com acesso total, permitir importar e mostrar que ninguém possui acesso no momento.
- Permitir **Gerenciar acessos**, **Reter**, **Disponibilizar** e **Enviar para o cliente** depois da importação. Convite de primeiro acesso ou aviso ao contato autorizado somente por solicitação explícita, após sucesso. Falha de envio não desfaz a importação.
- Uma revisão superior herda as restrições e a disponibilidade vigentes. Não restaurar acessos revogados. Não notificar ao acrescentar revisões. A revisão anterior deixa de aparecer e de ser baixada, inclusive em ZIP preparado antes da troca.
- Se o portal multiusuário ainda estiver em implementação, manter a importação disponível internamente e os arquivos retidos até que o controle individual esteja integrado. Nunca expor um documento a todo o cliente como solução temporária.

## 6. Orientação técnica para o Codex

Conferir a revisão local, `AGENTS.md` e as entregas em andamento. Os pontos abaixo foram verificados na referência indicada no início do PRD.

| Componente atual | Ajuste esperado |
|---|---|
| `CertificateDraftEligibility` e `SaveCertificateDraft` | O fluxo atual exige item executado e inicia em revisão zero. Criar uma ação específica de registro do acervo, sem flexibilizar essa exigência nas novas emissões. |
| `certificates` e `certificate_revisions` | Hoje exigem `execution_item_id`. Diferenciar explicitamente a origem histórica. Adaptar relações e restrições para permitir ausência de execução e primeira revisão histórica acima de zero somente nessa origem. Preservar as invariantes internas e não criar eventos técnicos fictícios. |
| `DocumentNumberAllocator::import` e `NumberConflicts` | Já existe reserva externa com controle de duplicidade. O método pode avançar o contador. Validar a faixa antes de qualquer efeito e garantir que importar o acervo não avance o próximo número interno. Manter restrições de unicidade e transação. |
| `ImportCertificatePdf` e `PdfValidator` | O caminho atual rejeita PDFs assinados para tratamento. Implementar validação específica para arquivamento sem alteração, mantendo controles de arquivo e sem afrouxar o fluxo técnico atual. |
| `PortalCertificates` e `PortalDownloadBatches` | Incluir os registros históricos vigentes na mesma consulta autorizada. Tratar dados ausentes de OS, serviço e equipamento. Reutilizar autorização por contato, disponibilidade e validação de cada PDF. |

**Arquivo original.** Guardar em armazenamento privado, com hash SHA-256, nome original, tamanho e autoria da importação. Se o mesmo PDF já estiver cadastrado para outro cliente da prestadora, interromper a operação e orientar a conferência do arquivo sem revelar o outro cliente. Validar tipo, estrutura, limites, legibilidade e segurança do arquivo. Preservar os bytes, inclusive de documentos assinados digitalmente. Não remover assinatura, reimprimir, converter, aplicar QR ou declarar que o SEND validou a assinatura. Se um arquivo não puder ser tratado com segurança, recusar junto ao campo PDF original, sem publicar ou consumir número. Aceitar índices e objetos comprimidos compatíveis, inclusive híbridos, por meio de cópia temporária para leitura. Conferir os recursos do original e da cópia. Distinguir falha de formato, fim de arquivo, limite de páginas, criptografia, estrutura inválida, indisponibilidade do leitor ou recurso bloqueado. O limite do arquivo original é 10 MiB, com até 100 páginas. O limite da cópia expandida é 20 MiB. Indicar a página quando conhecida e orientar a obter o original compatível sem alterar assinatura.

**Permissão.** Adotar uma única permissão interna, `certificates.import_existing`, com rótulo **Importar certificados já emitidos**, na categoria de certificados. Sem criar perfil adicional. Permitir o registro completo do acervo e a escolha da disponibilização inicial por quem recebeu essa permissão e tem acesso ao cliente. Criar contatos ou unidades exige também `customers.manage` em Cadastros. Quem só importa pode selecionar os existentes e solicitar o convite restrito na primeira entrega. Reutilizar as permissões vigentes para alteração da numeração e ações posteriores de entrega. Não conceder automaticamente a todo técnico nem ao portal.

**Integridade.** Validar empresa, cliente, equipamento e contatos no servidor. Confirmar número, revisão, estado vigente e acesso numa operação consistente após armazenamento privado válido. Evitar duplicidade por duplo clique ou concorrência. Em caso de falha, remover arquivos temporários órfãos e impedir seu acesso externo. Registrar autor, data, origem e alterações em auditoria. Não movimentar KPIs de serviço, estoque, custódia, faturamento, prazos ou produtividade.

## 7. Critérios de aceite

| ID | Cenário | Resultado obrigatório |
|---|---|---|
| AC01 | Importar certificado de cliente sem equipamento, atendimento ou OS | Sucesso em um formulário. Nenhum registro operacional artificial. |
| AC02 | Associar equipamento depois e tentar vincular equipamento de outro cliente | Vínculo válido sem nova revisão. Vínculo indevido recusado. |
| AC03 | Iniciar SEND em 5001 e importar 3500 e 5000 | A emissão seguinte permanece 5001. A importação posterior não reduz a sequência. |
| AC04 | Importar acima do limite, número reservado, cancelado ou pertencente a outro cliente | Bloqueio sem alteração da sequência, divulgação de dados ou sobreposição. |
| AC05 | Testar prefixos, zeros, ano anterior e duas séries configuradas | Identificação original preservada e nenhum deslocamento indevido do contador. |
| AC06 | Importar 02 primeiro, depois 01, 03 e repetir 03 | 01 apenas no histórico, 03 vigente, sem 00 fictícia, sem duplicação ou segunda reserva. |
| AC07 | Importar duas vezes em paralelo ou disputar o número com emissão interna | Uma identidade válida por número, uma revisão por versão e uma única vigente. |
| AC08 | Baixar pelo portal um PDF original assinado compatível | Mesmos bytes e hash do original. O SEND não aplica QR ou selo ao arquivo e preserva a assinatura. |
| AC09 | Falhar ao armazenar a revisão superior ou anexar PDF inválido | Sem publicação parcial, nova concessão ou aviso. Vigente anterior intacta. |
| AC10 | Testar contato restrito, usuário total e certificado retido | Acesso correto na lista, detalhe, link direto e ZIP. Retido invisível para ambos. |
| AC11 | Disponibilizar sem notificar e enviar depois | Importação silenciosa. Convite ou aviso somente após ação autorizada. |
| AC12 | Trocar revisão após retirar acesso e preparar ZIP anterior | Acesso não restaurado, revisão anterior indisponível e lote antigo recusado. |
| AC13 | Usuário sem permissão tentar importar ou usar a ação para substituir emissão interna | Recusa no servidor. Emissões atuais mantêm conferência, aprovação e numeração originais. |
| AC14 | Abrir o painel, baixar duas vezes, copiar e consultar antes de importar | PNG e link levam à mesma URL. Consulta indistinguível de token desconhecido. Nenhum número consumido. |
| AC15 | Corrigir erro, cancelar, expirar ou disputar uma reserva | A correção mantém o link. Cancelamento e expiração impedem vínculo. Uma única tentativa autorizada consegue gravar. |
| AC16 | Importar PDF com ou sem a imagem, baixar QR no detalhe e depois substituir a revisão | Mesmos bytes do PDF. Cada link identifica sua revisão e situação, sem download público. |
| AC17 | Importar revisões com e sem próxima calibração | Preservar cada data separadamente e rejeitar data inválida. Prazo operacional e autenticidade inalterados. |
| AC18 | Cadastrar equipamento sem sair da importação | Exigir autorização, vincular ao cliente escolhido e preservar PDF, QR e data. |
| AC19 | Escolher e-mail, WhatsApp, ambos ou nenhum | Confirmar apenas contatos autorizados. Reter bloqueia envio. Mudanças de autorização ou telefone impedem a entrega. |
| AC20 | Editar o aviso enquanto há entrega pendente | Usar o modelo da empresa e a versão solicitada em ambos os canais. Manter o convite de ativação separado. |
| AC21 | Selecionar uma pessoa sem conta ativa, confirmar o consentimento e marcar dois números | Um aviso por número. Nenhuma ativação, concessão extra ou duplicidade. Somente e-mail solicitado gera convite. |
| AC22 | Substituir um PDF recusado por um arquivo compatível | Informar a falha detectada no campo e manter dados e QR para nova tentativa. |
| AC23 | Importar PDF com índice e objetos comprimidos ou híbridos | Inspecionar o conteúdo expandido e conservar os bytes e o hash do original. A validação de documentos em execução permanece distinta. |
| AC24 | Testar leitor indisponível, criptografia, índice inválido, conteúdo proibido comprimido e limite de expansão | Recusar sem alterar revisão vigente, reserva do QR, número ou arquivos anteriores. Permitir nova tentativa. |
| AC25 | Cadastrar contato na importação com pessoas já selecionadas | Preservar a seleção, PDF, QR e canais. Impedir duplicidade, renovar consentimento e restringir o acesso ao certificado importado. |
| AC26 | Escolher ou cadastrar uma unidade do cliente | Manter unidade na importação e em revisões. Limpar ao trocar de cliente. Impedir vínculo com unidade inativa, de outro cliente ou de outra empresa. |
| AC27 | Aceitar convite restrito da primeira entrega por perfil exclusivo de importação | Exigir entrega correspondente, permissão vigente, documento disponível e autorização individual. Manter restrições de reenvio e acesso total. |

**Homologação.** Usar banco de testes isolado, envios simulados de e-mail e WhatsApp e amostras autorizadas representativas do acervo. Conferir pelo menos um PDF assinado se a empresa os utilizar, uma revisão superior a zero e as séries existentes. Executar testes de regressão do portal, emissão técnica, permissões, numeração e concorrência. Registrar evidências e pontos não validados. Não alterar a base real nem importar documentos de clientes durante o desenvolvimento.

**Única informação operacional necessária para a virada.** Registrar o último número utilizado ou reservado de cada série e período ainda em uso. Essa informação será preenchida na implantação e não impede o desenvolvimento.
