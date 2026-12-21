# Planejamento de desenvolvimento — Gestão de Serviços de Inspeção e Certificados

**Versão:** 0.1 | **Data:** 17/12/2026 | **Status:** plano proposto para execução incremental
**Piloto:** SEND Metrologia e Engenharia

## 1. Objetivo e referências

Entregar o MVP web responsivo multiempresa, com prioridade na jornada cliente → OS → execução → certificado → QR público e download privado. Este plano organiza o trabalho, não altera requisitos aprovados nem autoriza uso oficial antes da homologação.

Fontes normativas do projeto (preservar versões originais): `PRD_1.md` (RF/CA), `BRD_2.md` (RN/CT/PV), `Modelagem_Banco_Dados_MVP.md`, `Arquitetura_Laravel_MVP.md` (ADR), `Mapa_Telas_Navegacao_MVP.md` (UX/telas) e `AGENTS.md`. Em conflito, registrar a divergência e solicitar decisão antes de implementar a regra afetada. Não interpretar ordem de implementação como exclusão de requisito.

## 2. Estratégia

**21/12/2026 · Complemento de DEV-004, DEV-006 e DEV-040.** [Equipe e permissões](SEND-PRD-Equipe-e-Permissoes-v1.0.md) implementado localmente em três etapas. O aceite e a identificação de titulares precedem a gestão de perfis e a atuação restrita. Antes da implantação, revisar pendências por empresa, validar o transporte de e-mail e coordenar versão web e workers. Ver [critérios, evidências e reversão](evidencias/Equipe-e-perfis/README.md).

- Monólito modular; fatias verticais com banco, domínio, interface, autorização e testes na mesma entrega. Usar convenções Laravel e código existente; sem abstrações artificiais.
- Um ticket ativo por vez. Cada ticket deve ser pequeno, testável, revisável e referenciar regras/documentos. Subdividir quando necessário, mantendo dependências.
- Entregar primeiro uma jornada integrada em ambiente de testes, usando OS direta e certificado nativo de manômetro não acreditado com dados fictícios. A escolha do modelo inicial reduz risco de uso indevido de marca de acreditação, não constitui homologação de layout.
- Não criar todas as migrations antecipadamente. Criar o subconjunto necessário por fatia, respeitando a modelagem. Implementar invariantes de segurança e integridade desde a primeira escrita relevante.
- Fluxos incompletos ficam indisponíveis em produção. Primeiro certificado demonstrável não equivale a MVP homologado. Não liberar publicação real sem validação técnica, autorização, PDF íntegro e critérios de segurança.
- Nenhuma estimativa de prazo ou custo foi aprovada. Estimar após inventário do ambiente, capacidade de trabalho e teste de PDF. Fases não têm esforço equivalente.

## 3. Roadmap e marcos

| Fase | Entrega | Dependência principal | Marco de aceite |
|---|---|---|---|
| F01 | Fundação segura e shell | Inventário e decisões técnicas | Duas empresas fictícias isoladas; acesso por perfil |
| F02 | Cadastros essenciais | F01 | Cliente, ativo tipado e serviço cadastrados pela interface |
| F03 | OS direta e execução básica | F02, critérios de autorização | Registrar atendimento em campo e laboratório |
| F04 | Primeiro certificado de ponta a ponta | F03, prova PDF, fluxo de aprovação | PDF de demonstração publicado, QR válido e download privado |
| F05 | Flexibilidade e conciliação | F03/F04 | Planejamento e fatos separados; liberação parcial segura |
| F06 | Comercial | F02/F03 e, para DEV-029A, homologação até DEV-028 | Atendimento registra necessidade em texto livre sem acesso a preços. Proposta direta ou originada de solicitação pode ser revisada, aprovada e convertida em OS. |
| F07 | Complementação documental | F04/F05, homologação de formatos | Dois modelos nativos, importação, revisão e cancelamento |
| F08 | Finalização | F05–F07 | Portal completo, prazos, auditoria, configurações e UX |
| F09 | Homologação e implantação | F01–F08 | Testes, validações técnicas e operacionais, aceite do piloto |

Segurança, auditoria, desempenho e testes são transversais. A fase F05 amplia os fluxos de divergência; desde F03 nenhum caminho implementado pode apagar fatos ou liberar documento com pendência impeditiva. Enquanto a conciliação completa não existir, cenários divergentes não podem publicar por atalhos.

## 4. Backlog executável

Os tickets iniciaram como **pendentes de verificação**. DEV-001 aprovada em 17/12/2026. DEV-002 aprovada pelo desenvolvedor. DEV-003 aprovada. DEV-004 aprovada. DEV-005 aprovada técnica e visualmente em 17/12/2026. DEV-006 implementada localmente, em avaliação pelo desenvolvedor. As verificações de ambiente e da fundação estão registradas nas seções 2.2, 6.1 e 7.1 da arquitetura; a primeira execução da CI está pendente. A inspeção do repositório pode demonstrar trabalho existente; nesse caso testar/reaproveitar, não recriar. IDs estáveis; dependências incluem os gates da seção 6. Critérios abaixo complementam o BRD, sem substituí-lo.

### F01 — Fundação

| ID | Tarefa | Depende de | Aceite verificável / referência |
|---|---|---|---|
| DEV-001 | Inventariar repositório, stack, lockfiles, migrations, testes, ambientes e documentação | — | Relatório de versões reais, conflitos, baseline e proposta de próxima tarefa; nenhuma alteração destrutiva |
| DEV-002 | Preparar ambiente dev/teste e CI mínima | 001 | PHP 8.5.x (ADR-08), instalação reproduzível com requisitos de plataforma do Composer ativos, extensões verificadas, banco MySQL descartável de testes, build, lint e suíte base. Segredos fora do Git |
| DEV-003 | Identidade, tenants, membership e contexto | 002, G01 | Contexto deriva do usuário autorizado; tenant desativado e acesso direto cruzado bloqueados; FKs compostas conforme modelagem; RN-TEN, CT-01 |
| DEV-004 | RBAC e autorizações técnicas iniciais | 003, G01 | Uma fonte de permissões; papéis por tenant acumuláveis; teste de signatário sem autorização; RN-ACL, CT-12/24 |
| DEV-005 | Shell e componentes visuais | 003/004 | Layout responsivo, menu por perfil, formulários sob demanda, estados loading/vazio/erro; UX-15/16 |
| DEV-006 | Administração SaaS e configuração da empresa | 004/005 | Criar/ativar/desativar tenant, perfil e identidade; mecanismo seguro de provisionamento inicial e recuperação do administrador empresarial, sem credenciais fixas ou escalonamento; administrador SaaS sem acesso operacional indiscriminado; RF-01 |
| DEV-007 | Auditoria inicial e armazenamento privado | 003/004 | Eventos críticos append-only, anexos validados, arquivos sem URL pública; testes de acesso cruzado; RN-AUD |
| DEV-008 | Prova técnica de PDF e QR (sem emissão oficial) | 002/007 | Renderizar PDF fictício, validar fontes/paginação/QR e medir tempo; resolver dependências e falhas de storage; ADR-06 |

### F02 — Cadastros essenciais

| ID | Tarefa | Depende de | Aceite verificável / referência |
|---|---|---|---|
| DEV-009 | Cadastro de clientes, contatos e endereços | 005/007 | CLI-01–03; PF/PJ, um endereço principal com opção de adicionar; unidades gerenciadas dentro do cliente, sem menu próprio; tenant isolado; RF-02 |
| DEV-010 | Tipos e schemas técnicos versionados | 009 | CFG-01; campos tipados, chave estável, validação server-side, versão histórica; RF-03 |
| DEV-011 | Equipamentos e instrumentos | 010 | ATV-01–03; base permanente, cadastro básico sem especificações, seção técnica independente com valores informados validados e schema histórico; ativo pertence ao cliente e local corretos; RN-ATV, CA-13 |
| DEV-012 | Catálogo de serviços | 010 | CFG-02; categorias, compatibilidade, preço sugestivo, padrão de documento e classificação; RN-SRV |
| DEV-013 | Numeração transacional e configuração | 003/007, G02 | Séries por tenant/período/tipo, reserva única sob concorrência MySQL, sem reutilização cancelada; CT-22, RF-14 |

### F03 — Operação básica

| ID | Tarefa | Depende de | Aceite verificável / referência |
|---|---|---|---|
| DEV-014 | OS direta, revisão inicial e liberação | 009/011/012/013, G03 | OS sem proposta só com política permissiva, permissão, motivo e autorização aplicável; admitir rascunho apto a vínculo de recebimento futuro; itens genéricos permitidos; planejamento formalizado imutável; CT-04 |
| DEV-015 | Central da OS e visita técnica | 014 | OS-02/EXE-01; múltiplas visitas, indicadores de planejamento e execução; atendimento em campo não exige recebimento; CT-08 |
| DEV-016 | Itens reais, identificação, registros e anexos | 015/007, G03 | EXE-02; registrar datas real/de lançamento, selecionar/cadastrar ativo, complementar especificações permanentes por técnico autorizado, guardar resultados metrológicos manuais na execução e evidência; preservar planejamento, sinalizar desvios; CT-06/07/09 |
| DEV-017 | Custódia condicional e destinação | 016 | REC-01; receber e devolver por equipamento na solicitação antes do aceite e continuar pela OS sem duplicação. Preservar o legado e o modo direto. Selecionar/cadastrar equipamento diretamente, sem exigir execução já existente; custódia em campo opcional; CA-05, CT-08 |
| DEV-018 | Registro estruturado de próxima intervenção | 016 | Prazo opcional por ativo + serviço; origem, histórico; não presumir 12 meses nem sobrescrever com registro antigo; CT-20/21 |

### F04 — Primeira jornada completa (demonstração)

| ID | Tarefa | Depende de | Aceite verificável / referência |
|---|---|---|---|
| DEV-019 | Identidade documental, versões e editor manual | 008/013/016/018, G04 | Rascunho de manômetro não acreditado; snapshot, dados técnicos e padrões manuais; layout Blade versionado; nenhuma fórmula metrológica; RF-09 |
| DEV-020 | Conferência e aprovação | 019/004, G03/G04 | Enviar, conferir completude das informações técnicas aplicáveis, devolver, aprovar por signatário com escopo; aprovação ligada ao conteúdo exato, alteração invalida aprovação; CT-12/13/26 |
| DEV-021 | Geração e publicação segura | 020/007/008/013 | Job idempotente, PDF final privado, hash SHA-256, numeração/token, publicação só após arquivo íntegro e pendências aplicáveis resolvidas; falha não publica; CT-15/16 |
| DEV-022 | Página pública por QR | 021, G05 | Token opaco por revisão, metadados mínimos, sem download, rate limit; rascunho não aparece como válido; autenticidade separada de prazo; CT-19/20 |
| DEV-023 | Portal: conta, lista básica e PDF individual | 009/021/022 | Uma conta ativa por cliente; download autorizado no servidor; cliente B não acessa A, inclusive URL direta; CA-02/09 |
| DEV-024 | Jornada integrada e revisão de UX | 014–023 | Demonstrar fluxo de ponta a ponta com dados sintéticos; validar teclado, desktop/celular, loading, mensagens de erro e consultas; nenhum documento real emitido |

### F05 — Flexibilidade operacional

| ID | Tarefa | Depende de | Aceite verificável / referência |
|---|---|---|---|
| DEV-025 | Comparação planejado × executado | 016, G03 | Diferenciar item genérico, saldo, adicional, substituído, não localizado e serviço alterado; sem falta prematura; CT-06/07 |
| DEV-026 | Conciliação e evidências | 025 | Motivo, impacto, autorização, responsável, estado; pendência aplicável impede publicação; registro não concede autorização; RN-DIV |
| DEV-027 | Revisão da OS e histórico | 026/014 | Revisão 00 intacta, 01 aprovada, execução não reescrita; CT-10 |
| DEV-028 | Liberação parcial e encerramento | 021/026/027, G03 | A apto publica enquanto B bloqueado não; encerramento somente com destinações e pendências tratadas; CT-11/25 |

#### DEV-026 — Critérios de conciliação

Na aba **Comparativo**, um usuário com permissão de conciliação avalia cada divergência da DEV-025. O impacto indica o que mudou. A necessidade de revisar a OS depende de haver mudança no planejamento liberado. A necessidade de novo aceite depende de haver mudança nas condições acordadas com o cliente. Essas decisões são independentes.

| Situação | Tratamento comercial | Tratamento da OS |
|---|---|---|
| Identificação de um instrumento já coberto pela quantidade, tipo e serviço previstos | Manter o aceite | Vincular à previsão sem gerar adicional nem revisão |
| Substituição de equipamento específico dentro das condições contratadas | Registrar por que o acordo cobre a troca | Avaliar se é possível aceitar com autorização ou se a substituição exige revisão |
| Alteração apenas de preço, sem mudar o serviço | Registrar o novo aceite comercial e sua evidência quando a condição acordada mudar | Preservar a revisão liberada. Uma negociação isolada fica no comercial, sem criar divergência fictícia de execução |
| Manutenção adicional cobrada além da calibração contratada | Obter autorização para o adicional antes de executá-lo e registrar a evidência | Encaminhar a alteração de escopo para revisão da mesma OS. Manter o item afetado em avaliação |
| Mudança técnica que altera o planejamento sem mudar as condições comerciais | Preservar o aceite comercial | Encaminhar para revisão da OS e registrar o motivo |

**Decisão e histórico.** Usar as opções de impacto comercial, técnico ou ambos. Registrar motivo, autor, data, abrangência, decisão e referência ou evidência da autorização aplicável. Manter os preços restritos ao comercial. Preservar a revisão original, os fatos de execução e os eventos anteriores, inclusive ao reabrir. Registrar um fato, encaminhar uma revisão ou receber ciência do cliente não concede autorização para executar um adicional.

**Limite desta entrega.** Usar o registro de autorização e as evidências da conciliação para documentar decisões externas. Quando faltar aceite necessário, manter em avaliação. Se o planejamento precisar mudar, encaminhar para a DEV-027 e manter a pendência até a liberação da revisão correspondente. A DEV-026 não emite propostas, não altera valores nem cria revisões automaticamente. O procedimento de autorização em campo continua sujeito à PV-01.

**Cenários de aceite**

- Com A regular e B aguardando decisão, permitir a publicação de A se estiver apto e impedir a de B. Aplicar o impedimento à OS inteira somente com abrangência explícita e justificativa.
- Sem autorização válida, rejeitar a tentativa de aceitar um adicional. Recusa ou mera ciência não equivalem a aceite. Se a disposição for não publicar, manter o bloqueio mesmo após a resolução.
- Ao encaminhar para revisão, manter a revisão liberada e o histórico intactos. Ao reabrir, exigir motivo, preservar a decisão anterior e voltar a impedir a publicação afetada enquanto a avaliação estiver pendente.
- Impedir decisão sem permissão, vínculo com item de outra OS e acesso a evidência de outro cliente ou empresa. Revalidar as pendências aplicáveis antes de efetivar a publicação.

**Integração com o comercial (DEV-029A e DEV-029 a DEV-031).** A solicitação do cliente é opcional e pode ser registrada sem acesso a preços. A análise crítica permanece externa. A empresa configura se exige proposta aprovada para criar e liberar a OS. Para a SEND, iniciar com a exigência ativa, sem criação direta ou novo vínculo manual. Registrar a custódia antecipada na solicitação salva. Ao registrar o primeiro aceite válido, gerar uma única OS com os dados operacionais aprovados ou aproveitar o rascunho já vinculado ao atendimento, respeitando permissões e validações. Repetir o registro não pode duplicar a OS. Permitir várias visitas. Se houver novo aceite para o mesmo atendimento, vincular a revisão comercial exata e revisar a mesma OS apenas se o planejamento mudar. Preservar os números próprios de proposta, OS e certificados e os vínculos históricos. Não implementar rateio entre várias OS no MVP.

Referências do BRD: RN-DIV-001 a 010, RN-OS-002 e 006 a 008, RN-PRO-005 a 009, RN-NUM-001 a 008, CT-06, CT-07, CT-10 e CT-11.

### F06 — Gestão comercial

| ID | Tarefa | Depende de | Aceite verificável / referência |
|---|---|---|---|
| DEV-029A | Solicitação do Cliente | Etapas até DEV-028 concluídas e homologadas | **Implementada localmente, em homologação.** Atendimento e recebimento sem preços, fila comercial e conversão única em proposta. CA-01/03, CT-01/03 e cenários abaixo. |
| DEV-029A.1 | Instruções técnicas por item | 029A/029/030/031 | **Implementada localmente, em homologação.** [Roteiro e evidências](evidencias/DEV-029A.1/README.md) do pedido à execução, incluindo revisões e sigilo comercial. |
| DEV-029A.2 | Campos do equipamento na solicitação | 010/011/029A/029A.1 | **Implementada localmente, em homologação.** [Roteiro e evidências](evidencias/DEV-029A.2/README.md) da configuração por tipo, histórico por item e conversão. |
| DEV-029 | Proposta e itens | 009/012/013 | Formulário único, PDF comercial ou técnico-comercial automático, quantidades genéricas, preços decimais, descontos, validade e escopo; CT-03 |
| DEV-030 | PDFs comerciais e revisões | 029/008 | PDF por modelo, snapshot, preços originais e histórico preservados; CT-05 |
| DEV-031 | Aprovação e conversão em OS | 030/014, G06 | Aprovação manual com evidência ou referência e revisão exata, uma OS no primeiro aceite, reaproveitamento de vínculo legado e continuidade da custódia, histórico de aceites e revisões, configuração por empresa (CA-03, CT-03/05) |

#### DEV-029A — Solicitação do Cliente

**Implementada localmente em 19/12/2026, aguardando homologação do desenvolvedor.** A autorização expressa de início da DEV-029A permitiu integrar as entregas existentes da DEV-029, DEV-030 e DEV-031. A ordem do backlog representa a jornada do atendimento. As evidências e decisões de homologação anteriores permanecem inalteradas. Ver [roteiro e evidências da DEV-029A](evidencias/DEV-029A/README.md).

O atendimento registra o que o cliente precisa, mesmo quando ainda não sabe qual serviço oferecer. **Cliente, quantidade 1 e o relato “O aparelho de medir pressão está com defeito” bastam para encaminhar a solicitação ao comercial.** O serviço, o tipo de equipamento e a TAG podem ser identificados depois.

**Navegação e cadastro**

Em **Comercial**, exibir **Solicitações** antes de **Propostas**, conforme os módulos implementados e as permissões do usuário. Abrir na listagem com pesquisa, filtros por situação, cliente, responsável e período e destaque para solicitações aguardando proposta. Usar páginas dedicadas para cadastro, edição e consulta.

| Identificação | Preenchimento |
|---|---|
| Cliente | Obrigatório |
| Solicitante e unidade/instalação | Opcionais, vinculados ao cliente selecionado |
| Data da solicitação e responsável pelo atendimento | Automáticos, definidos pelo servidor na criação a partir da data e do usuário autenticado na empresa ativa |
| Prazo desejado pelo cliente e observações gerais | Opcionais |

Permitir vários itens na mesma solicitação, com serviços e equipamentos distintos. Validar cada linha do repetidor de forma independente.

| Campo do item | Preenchimento |
|---|---|
| Serviço solicitado | Quando conhecido |
| Equipamento do cliente ou tipo de equipamento | Quando conhecido, mesmo sem selecionar um serviço |
| Quantidade | Obrigatória e positiva |
| Descrição da necessidade | Texto livre obrigatório quando não houver serviço identificado. Opcional nos demais casos. |
| Faixa de medição, identificação/TAG, pontos de calibração, local de execução e observações | Opcionais |

Permitir anexar fotos, documentos e solicitações recebidas do cliente. Reutilizar a validação de evidências privadas para JPEG, PNG e PDF de até 10 MiB por arquivo. Verificar a autorização e o vínculo com a empresa, o cliente e a solicitação em cada acesso.

**Situações e ações**

| Situação | Regra |
|---|---|
| Rascunho | O atendimento pode salvar e editar. Para encaminhar ao comercial, exigir cliente e pelo menos um item, com todos os itens válidos. |
| Aguardando proposta | Disponível na fila do comercial para consulta e para a ação **Gerar proposta** por usuário autorizado. |
| Vinculada à proposta | Solicitação de recebimento iniciada na proposta direta. Preservar a revisão e impedir conversão. |
| Convertida em proposta | Preservar a solicitação original, os anexos, o histórico e o vínculo com a proposta. Impedir edição e nova conversão. |
| Cancelada | Permitir cancelar um rascunho ou uma solicitação aguardando proposta com justificativa obrigatória. Preservar o registro para consulta, sem edição ou conversão. |

**Conversão e limites**

1. Ao acionar **Gerar proposta**, verificar no servidor o acesso à solicitação e a permissão para criar propostas. Abrir o formulário comercial existente com cliente, solicitante, instalação, prazo desejado, observações e itens preenchidos. Manter relatos, detalhes técnicos e anexos disponíveis por meio do vínculo com a origem, sem exigir redigitação.
2. Permitir ao comercial identificar serviços pendentes, complementar e corrigir a cópia antes da formalização. Carregar preços sugeridos do catálogo somente no ambiente comercial autorizado. Aplicar as validações de `ResolveProposalDraft` ao salvar a proposta, mantendo o relato livre válido na solicitação.
3. Na gravação do rascunho com `SaveProposalDraft`, revalidar a situação sob bloqueio, salvar a proposta, vincular a origem e registrar a conversão na mesma transação. Garantir unicidade por empresa e solicitação no banco. A solicitação permanece em **Aguardando proposta** até a gravação bem-sucedida, inclusive em caso de abandono do formulário ou falha de validação.

A criação direta de propostas continua independente. [Recebimento na solicitação](SEND-recebimento-na-solicitacao.txt) atualiza DEV-017/029A/031. Validar entregas parciais, devolução antes ou depois do aceite, cancelamento, recusa, vencimento, simultaneidade, sigilo e encerramento com equipamento fora do escopo. A análise crítica permanece externa. A solicitação não autoriza execução, não gera OS e não reserva numeração oficial de propostas, OS ou certificados. Preservar o texto opcional `work_orders.customer_request` e os registros existentes, sem migração automática.

**Diretrizes da implementação**

- Modelar `CustomerRequest` e `CustomerRequestItem` com isolamento por empresa e vínculos compostos que preservem o cliente. Usar o RBAC existente e Policies específicas para solicitações, com autorização no servidor em cada ação. Manter o fluxo interno, fora do portal.
- Reaproveitar os seletores, repetidores e cadastros rápidos autorizados da OS por meio de `RegistrationActions` quando compatíveis. Permitir selecionar equipamento ou tipo sem serviço. Usar `PrivateFiles` para anexos e `ActivityRecorder` para registrar alterações, transições, responsáveis, datas e justificativas.
- Usar somente os campos necessários nas consultas e respostas da solicitação. Excluir preços, descontos, totais e condições financeiras também de pesquisas, seletores, cadastros rápidos e estado do Livewire. O cadastro rápido atual de serviço inclui preço sugerido e não deve ser exposto nesse fluxo. A definição geral das permissões de preços continua pendente.

**Cenários de aceite e homologação**

- Encaminhar o relato do aparelho com defeito sem serviço nem equipamento. Aceitar serviço conhecido sem ativo identificado. Testar vários itens e anexos, rejeitar quantidade inválida e apontar na linha correspondente a ausência simultânea de serviço e descrição.
- Confirmar a consulta de pendências pelo comercial e a ausência de valores comerciais na interface, no HTML e nas respostas do backend e do Livewire, inclusive para quem também gerencia propostas.
- Bloquear acesso indevido, IDs manipulados, vínculos entre clientes ou empresas, downloads não autorizados e arquivos inválidos. Verificar cancelamento com justificativa, histórico e transições proibidas.
- Simular abandono, falha e conversões simultâneas em MySQL. Confirmar proposta única, origem preservada, criação direta independente e ausência de OS, autorização operacional ou reserva de números ao registrar ou converter a solicitação.
- Executar testes automatizados, Pint e build. Homologar em desktop e celular com teclado, carregamento visível, validação por campo e descarte de alterações sem aviso duplicado, inclusive com navegação lenta (UX-16).

Referências aplicáveis à solicitação e à integração comercial incluem RN-TEN-002/003, RN-ACL-001/006, RN-CLI-001–004, RN-SRV-002/004/006, RN-PRO-001–005, RN-NUM-006, RN-AUD-001–005, CA-01/03 e CT-01/03.

#### DEV-029A.1 — Preservação das instruções técnicas por item

**Implementada em 19/12/2026, aguardando homologação do desenvolvedor.** O comercial confere e pode corrigir no rascunho a faixa, TAG, pontos, local informado e observações técnicas copiadas da solicitação. O mesmo campo está disponível em propostas diretas. A formalização preserva os dois textos destinados ao cliente, com identificação separada no PDF.

O aceite transfere as instruções para o planejamento. Mudanças técnicas seguem o processo de revisão e liberação da OS. Valores, descontos, pagamento, faturamento e observações comerciais ficam fora da execução. O técnico consulta a instrução da linha liberada. A observação operacional manual é independente. Se não for possível identificar seu destino com segurança, a aplicação do aceite aguarda conferência.

Ver [cenário MAN-001 e testes](evidencias/DEV-029A.1/README.md). Aplicam-se RN-TEN-002/003, RN-ACL-001/006, RN-PRO-005/009, RN-OS-007, RN-EXE-002 e UX-16. A decisão sobre permissões financeiras globais continua pendente.

#### DEV-029A.2 — Campos do equipamento na solicitação

**Implementada localmente em 19/12/2026, em homologação.** Cada laboratório escolhe os atributos básicos e técnicos opcionais do primeiro contato por tipo. O pedido preserva valores e versão por item. O comercial consulta a linha original ao elaborar ou revisar a proposta. A capacidade informada permanece separada da faixa de serviço pedida. Ver [testes e evidências](evidencias/DEV-029A.2/README.md).

Aplicam-se RN-TEN-002/003, RN-ACL-001/006, RN-ATV-001–005/007, RN-PRO-002/005/009, RN-OS-007, RN-EXE-002, CA-01/03/13, CT-01/03/26 e UX-16.

### F07 — Complementação documental

| ID | Tarefa | Depende de | Aceite verificável / referência |
|---|---|---|---|
| DEV-032 | Modelo nativo acreditado e não acreditado | 019/020/050 | Desenvolver com os modelos de referência do Google Drive da SEND (inclusive planilhas de calibração); G04 para uso oficial após validação e homologação; CT-14 |
| DEV-033 | Importação de PDFs externos | 021, G04 | Preparar identidade e disponibilizar o download do QR em PNG da revisão para inserção externa antes da assinatura final; validar arquivo e correspondência, preservar original e assinatura existente; CT-14, UX-09 |
| DEV-034 | Revisão e substituição de certificados | 021/032/033 | Nova versão preserva vigente até publicação atômica; QR de versão antiga indica substituição; CT-17 |
| DEV-035 | Cancelamento documental | 034 | Motivo, permissão, auditoria; arquivo original preservado; não reativar revisão anterior; CT-18 |

### F08 — Finalização do MVP

| ID | Tarefa | Depende de | Aceite verificável / referência |
|---|---|---|---|
| DEV-036 | Portal completo | 023/034/035, G05 | Equipamentos, histórico, filtros TAG/série/OS/endereço/prazo; política de histórico aplicada; RF-13 |
| DEV-037 | Download em lote | 036/007 | ZIP privado; revalidar autorização e situação no momento da entrega; arquivos mistos/cancelados não vazam; CT-02/23 |
| DEV-038 | Consulta de vencimentos | 018/034/035, G05 | Prazos independentes por serviço; registro tardio e cancelamento tratados; sem dashboard avançado ou notificações; CA-11 |
| DEV-039 | Visão geral e auditoria administrativa | 028/031/035 | Indicadores acionáveis por perfil, acesso restrito ao histórico; sem registros privados em logs; RF-15/16 |
| DEV-040 | Revisão funcional e visual transversal | 036–039 | Conferir inventário de telas, regras RF/RN, estados de interface, paginação, N+1, responsividade e acessibilidade; UX-01–17 |

### F09 — Homologação e implantação

| ID | Tarefa | Depende de | Aceite verificável / referência |
|---|---|---|---|
| DEV-041 | Regressão de segurança e integridade | 040 | Executar CA-01–13 e CT-01–26, testar IDs, downloads, jobs, concorrência e restrições em MySQL; registrar resultados reais |
| DEV-042 | Performance e operação de staging | 040 | Medir listas com dados representativos fictícios; corrigir consultas, configurar workers/TLS/logs; backup externo e restauração íntegra comprovada |
| DEV-043 | Homologação técnica e funcional SEND | 041/042, G03–G07 | Responsável técnico e usuários-chave validam modelos, assinatura, autorização, campos, QR, acesso e processos; registrar aceite e pendências |
| DEV-044 | Preparação de implantação | 043, G07 | Confirmar domínio, licenciamento, contadores iniciais, dados a importar, plano de rollback e suporte; ambiente de produção autorizado e validado para PHP 8.5.x em CLI/FPM/workers, extensões, Composer e dependências do renderizador PDF |
| DEV-045 | Implantação piloto e verificação pós-release | 044 | Backup pré-migration, release com lockfiles/build, workers reiniciados, smoke tests autorizados e monitoramento; sem testes destrutivos em produção |

### Evolução incremental — instalações, setores e localização (19/12/2026)

| ID | Tarefa | Depende de | Aceite verificável / referência |
|---|---|---|---|
| DEV-046 | Tipos de instalação e embarcações | 009 | RN-INS, CT-INS-01–03 |
| DEV-047 | Catálogo de setores e equipamentos | 046/011 | RN-SET, CT-SET-01–03, CT-SEC-01 |
| DEV-048 | Histórico e movimentações | 047 | RN-MOV, CT-MOV-01–04 |
| DEV-049 | Locais de execução da OS | 046/027 | RN-LOC-001/002, CT-LOC-01/02 |
| DEV-050 | Snapshots e localização documental | 047/048/049/021 | RN-LOC-003/004, CT-CER-01–04, CT-LEG-01, CT-POR-01 |

A sequência DEV-046–050 está autorizada sobre a base local, preservando DEV-026/027 e evoluções existentes. Portal multiusuário permanece no backlog futuro. Modelos de referência já disponibilizados no Google Drive da SEND, inclusive nas planilhas de calibração. O desenvolvimento dos modelos nativos acreditado e não acreditado pode utilizar essas referências enquanto PV-04/G04 aguardam exclusivamente validação e homologação para uso oficial.

## 5. Definição de pronto (DoD)

Um ticket só pode ser marcado concluído quando:

1. Critério de aceite verificável atendido e regra de negócio referenciada.
2. Migrations revisadas, restrições e índices coerentes; sem apagar dados ou reescrever históricos.
3. Policies e isolamento tenant/cliente implementados no servidor; testes positivos e negativos relevantes, inclusive manipulação de IDs. Jobs e downloads usam contexto explícito.
4. UI segue mapa de telas: listas limpas, formulários sob demanda, endereços dentro de cliente, ações contextualizadas, feedback real e responsividade. Não esconder lentidão com loader; medir e corrigir causa. Verificar [saída de formulários e diálogos do navegador](Mapa_Telas_Navegacao_MVP.md#padronização-global-de-alertas-e-feedback-visual) em cada tela nova ou alterada, inclusive Cancelar com e sem alterações e descarte sem aviso duplicado.
5. Testes relevantes executados, Pint/lint e build quando aplicável. Registrar comandos, resultado e limitações; MySQL para FKs/concorrência, não só SQLite.
6. Auditoria quando aplicável, documentação atualizada e alterações revisadas. Sem dependência adicional não justificada ou segredo no Git.
7. Pendências de homologação explicitadas; não marcar uma funcionalidade técnica como validada pela SEND apenas porque passou testes.
8. Para módulos e funcionalidades empresariais novos ou alterados, concluir a verificação de permissões abaixo.

### Verificação de permissões antes da entrega

- [ ] Identificar as ações protegidas e registrar as permissões reutilizadas ou criadas conforme a [arquitetura, seção 7.2](Arquitetura_Laravel_MVP.md#72-permissões-de-novos-módulos-e-funcionalidades).
- [ ] Para cada chave nova, conferir o cadastro em `PermissionKey`, a atualização do catálogo com `PermissionSeeder`, o rótulo e a descrição em português. Conferir a categoria em `PermissionGroups` e na criação e edição de perfis.
- [ ] Verificar no servidor o acesso do proprietário em modo total, o modo restrito, o funcionário autorizado, a negativa sem permissão e o isolamento entre empresas. Preservar habilitações exigidas, perfis personalizados e atribuições existentes.
- [ ] Registrar na entrega as categorias afetadas, a documentação atualizada e os resultados de `PermissionGroupsTest` e dos testes relevantes da funcionalidade.

## 6. Gates de decisão e riscos

| Gate | Momento | Resolver / referência |
|---|---|---|
| G01 | Antes de alterações estruturais | Inventário; ADR-02 (RBAC próprio ratificado em 17/12/2026), compatibilidade da stack e extensões no ambiente de desenvolvimento PHP 8.5.x (ADR-08), sem ignorar requisitos de plataforma; ADR-01 ratificado para a fundação; cardinalidade de laudo multiativo permanece pendente até a etapa documental, antes das respectivas migrations (não presumir alteração de escopo). |
| G02 | Antes de usar numeração real | PV-09: prefixos, reinício, contadores, reserva e reclassificação; números fictícios separados. |
| G03 | Antes de fluxo técnico definitivo/publicação | PV-01/02/03: autorização de campo, pendências impeditivas, encerramento, competência e aprovação. Em dev usar regras conservadoras e fixtures, sem habilitar uso real. |
| G04 | Antes de publicação oficial/importação assinada | PV-04/05: referências disponibilizadas no Google Drive da SEND. Desenvolvimento permitido; validar e homologar ambos os layouts, unidades, marcas, QR, assinatura, PDFs externos antes do uso oficial. Se PDF já assinado não admite QR sem invalidar assinatura, manter intacto e encaminhar para tratamento homologado; não prometer QR embutido sem solução. |
| G05 | Antes de exposição pública/portal real | PV-06/07/08: metadados mínimos, tenant desativado, histórico e prazo ambíguo. Padrão conservador até aceite. |
| G06 | Antes de automação comercial definitiva | PV-10: aprovação tardia, múltiplas OS e saldo. Não automatizar regras não confirmadas. |
| G07 | Antes de produção | PV-11/12: retenção, migração, validação do laboratório, direitos do SaaS, identidade/domínio, backup e operação. Validar PHP 8.5.x, extensões e dependências no destino real; produção será definida na etapa de implantação. |

Riscos prioritários: vazamento entre tenants/clientes; publicação indevida; divergência de campo tratada como autorização automática; documentos assinados alterados; duplicação de números; perda de documentos no storage; cadastro visual fragmentado; escopo excessivo. Mitigação distribuída nas fases, com bloqueio de release nos riscos de segurança/integridade. Caso um gate não esteja resolvido, avançar apenas em tarefas independentes e ambientes fictícios; não contornar a regra.

## 7. Matriz de cobertura resumida

| Requisitos / critérios | Fases | Testes de referência |
|---|---|---|
| RF-01/15, CA-01/02 | F01/F04/F08/F09 | CT-01/02/12/24 |
| RF-02/03/04, CA-13 | F02/F03/F04 | RN-CLI/ATV/SRV, validação de schemas, CT-26 |
| DEV-029A — Solicitação do Cliente, CA-01/03 | F06 | Cenários da DEV-029A, CT-01/03 e UX-16. Texto livre, isolamento, ausência de preços e conversão única. |
| RF-05/06, CA-03 | F03/F06 | CT-03/04/05 |
| RF-07/08, CA-04/05/06 | F03/F05 | CT-06–11/25 |
| RF-09/10/11, CA-06/07/08/10 | F04/F05/F07 | CT-11–19 |
| RF-12, CA-11 | F03/F08 | CT-20/21 |
| RF-13, CA-02/09 | F04/F08 | CT-02/23 |
| RF-14, CA-12 | F02/F04/F06 | CT-22 |
| RF-15/16 e UX-01–17 | Todas, consolidação F08/F09 | RN-AUD, testes de UX e restauração |

## 8. Ciclo de trabalho com Codex

1. Selecionar um ticket, ler AGENTS e documentos relevantes, inspecionar implementação existente.
2. Explicar alterações propostas e possíveis conflitos. Não expandir escopo por conveniência.
3. Implementar somente o ticket (ou subtarefa explicitamente escolhida). Testes e UI fazem parte da entrega.
4. Executar verificações, apresentar diffs/resumo e resultados. Atualizar status somente com evidência. Não iniciar o próximo ticket automaticamente.

Estados sugeridos: `pendente`, `em execução`, `bloqueado`, `em revisão`, `concluído`. Separar aceite técnico de homologação de negócio. Manter commits pequenos; não alterar produção, fazer push/deploy ou operações destrutivas sem autorização correspondente. O fluxo de Git deve respeitar o repositório existente.

## 9. Primeira tarefa para o Codex (DEV-001)

**Objetivo:** inventário sem alterar código. Não iniciar instalação nem migrations.

```text
Inicie exclusivamente a tarefa DEV-001 do Planejamento_Desenvolvimento_MVP.md.
Leia AGENTS.md e os documentos do projeto disponíveis, incluindo Mapa_Telas_Navegacao_MVP.md.
Inspecione o repositório atual: estrutura, composer.json/lock, package.json/lock,
versões disponíveis de PHP/Composer/Node/npm, migrations, autenticação,
multitenancy, RBAC, interfaces, testes e configuração de ambientes, sem imprimir segredos.
Não assuma que o projeto está vazio nem substitua a stack existente.
Identifique código existente reaproveitável, divergências com os documentos,
pendências de decisão e a viabilidade do ambiente de testes MySQL.
Execute apenas verificações não destrutivas e seguras; não rode migrations,
instale dependências, altere arquivos, inicie serviços ou acesse produção.
Entregue um relatório objetivo com evidências, comandos/resultados reais,
impedimentos, recomendação para DEV-002 (ou subtarefa necessária) e aguarde aprovação.
```

Aceite de DEV-001: informar o que existe ou não foi possível inspecionar, versões efetivas quando disponíveis, conflitos, riscos e próxima tarefa. Caso não haja repositório, relatar e propor bootstrap separado. Esta etapa não exige decisão sobre todo o sistema para começar.

## 10. Fora do escopo e situação atual

Continuam fora: cálculos metrológicos, gestão centralizada dos padrões, editor visual, modelos nativos além dos dois de manômetro, múltiplos usuários por cliente, acesso por unidade, offline, dashboard avançado de vencimentos, notificações, gestão fiscal, cobrança SaaS, etiquetas automatizadas e migração em massa não aprovada.

Decisões propostas neste planejamento: ordem das fases, granularidade dos tickets, demonstração primeiro com manômetro não acreditado, processo de acompanhamento e gates. Na elaboração original, nenhum repositório Laravel havia sido inspecionado. Na DEV-001, confirmou-se que o repositório continha somente a documentação e arquivos Git. Após a aprovação do diagnóstico, a DEV-002 foi autorizada com a stack aprovada. Prazo, orçamento e homologação seguem pendentes.

### Registro de dependências identificado na DEV-001

A dependência de autorizações técnicas (DEV-004) foi resolvida com a identidade de serviço e FK composta; a DEV-012 completará o catálogo. A DEV-007 acrescentará o campo opcional de evidência e a FK correspondente juntos, além da auditoria das Actions. Antes das migrations das demais fatias, considerar a ordem de criação das FKs: configurações da empresa (DEV-006) acrescentarão o campo de logo e a FK composta junto à tabela de arquivos na DEV-007; a base de auditoria administrativa já existe e será expandida na DEV-007; arquivos (DEV-007) podem referenciar clientes (DEV-009); registros de prazo (DEV-018) podem referenciar revisões documentais (DEV-019). A geração do PDF candidato aprovado deve anteceder a aprovação (DEV-020), conforme ADR-05. Esses pontos serão decididos nas tarefas correspondentes, sem antecipar migrations ou modificar regras de negócio.

**Atualização DEV-007 (17/12/2026):** DEV-006 aprovada tecnicamente, com homologação visual sujeita à revisão das interfaces reais. DEV-007 implementada localmente e em revisão técnica. A DEV-009 deverá substituir a constraint temporária de cliente nulo pela FK composta correspondente antes de habilitar arquivos de cliente. Relatório em `docs/evidencias/DEV-007.md`.

**Atualização DEV-008 (17/12/2026):** DEV-007 aprovada tecnicamente. DEV-008 implementada localmente, com prova de renderização Chromium, leitura de QR, armazenamento privado e fila Redis, em avaliação visual e técnica. Evidências e resultados em `docs/evidencias/DEV-008.md` e `output/pdf/`. PV-04/05/06 continuam sujeitos à homologação. DEV-009 depende de autorização específica.

**Atualização DEV-009 (17/12/2026):** DEV-008 aprovada técnica e visualmente. DEV-009 implementada localmente, em revisão técnica e visual. CLI-01–03 entregues com endereço principal de fonte única, cadastro contextual, auditoria e FKs compostas, incluindo a dependência de arquivos da DEV-007. Evidências em `docs/evidencias/DEV-009/`. DEV-010 aguarda autorização específica.

**Atualização DEV-010 (17/12/2026):** DEV-010 autorizada e implementada localmente. CFG-01 disponibiliza configuração de tipos e schemas versionados, prévia, validação centralizada, auditoria e isolamento por tenant. Evidências e validação em `docs/evidencias/DEV-010/`. A DEV-011 aguarda homologação e autorização específica.

**Atualização DEV-011 (17/12/2026):** DEV-011 autorizada e implementada localmente, aguardando homologação técnica e visual. ATV-01–03 e RN-ATV-001–007 entregues com identificação transacional, versão explícita de schema, alerta de duplicidade, auditoria, vínculos validados e FKs compostas. Evidências e validação em [DEV-011](evidencias/DEV-011/README.md). DEV-012 aguarda homologação e autorização específica.

**Ajuste de homologação DEV-011 (17/12/2026):** aprovados cadastro básico independente, complementação técnica opcional e menu organizado em Comercial, Operacional, Cadastros e Configurações, com somente módulos implementados e autorizados. Os critérios de DEV-014, DEV-016, DEV-017 e DEV-020 foram atualizados conforme o fluxo futuro de recebimento, execução e completude técnica. Ajuste implementado localmente em DEV-011. Ver [relatório e evidências](evidencias/DEV-011-Ajustes/README.md). DEV-012 aguarda autorização específica.


**Atualização DEV-012 (17/12/2026):** DEV-012 autorizada e implementada localmente, em revisão técnica e visual. CFG-02, RF-04 e RN-SRV-001–006 entregues com catálogo multiempresa, categorias contextuais, código automático, preço decimal sugestivo, compatibilidade explícita e configuração documental por classificação. Identidades e autorizações técnicas anteriores preservadas. Evidências e validação em [DEV-012](evidencias/DEV-012/README.md). DEV-013 aguarda homologação e autorização específica.


**Atualização DEV-013 (17/12/2026):** DEV-013 autorizada e implementada localmente, em revisão técnica e visual. CFG-05, RF-14, ADR-04, RN-NUM-001–008 e CT-22 cobertos pelo núcleo de reserva, configuração de séries, idempotência persistente, controle de colisões, reinício civil e verificação concorrente em MySQL. A integração das identidades documentais e a definição da numeração real da SEND permanecem nas etapas correspondentes e em PV-09/G02. Evidências e validação em [DEV-013](evidencias/DEV-013/README.md). DEV-014 aguarda autorização específica.

**Ajuste da DEV-013.** CFG-05 apresenta três tipos de documento com formatos prontos, editáveis e com chaves automáticas. A criação livre de sequências foi removida. O ajuste de contador fica no menu do documento. Certificados permitem numeração única ou separada por classificação confirmada. A seleção automática foi validada no núcleo de reservas, inclusive no primeiro uso concorrente. A emissão efetiva e a homologação da numeração real permanecem pendentes. Ver [evidências do ajuste](evidencias/DEV-013/README.md#sequências-prontas-para-uso).

**DEV-014 — aprovada pelo desenvolvedor.** RF-06, OS-01 e OS-03 cobrem a OS direta, revisão 00, itens genéricos e equipamentos existentes, autorização e liberação transacional com numeração da DEV-013. Os testes incluem CT-04, concorrência real, isolamento e falha após atribuição do número. [Relatório e evidências](evidencias/DEV-014/README.md). G02 e G03 continuam pendentes. A implementação da DEV-015 foi autorizada.


**DEV-015 — fluxo operacional aprovado para evolução por equipamento.** OS-02 e EXE-01 disponibilizam a central da OS liberada e múltiplas visitas de campo e laboratório. O técnico pode consultar OS liberadas do tenant e registrar seus atendimentos. O término real da visita é independente do encerramento da OS. RF-07, RN-OS-007/009/011/012, RN-EXE-001/005/007, CA-05 e a parte de campo de CT-08. G02 e G03 continuam pendentes. Ver [relatório e evidências da DEV-015](evidencias/DEV-015/README.md). A DEV-016 foi autorizada, priorizando a execução individual de equipamento e serviço.


**DEV-016 — homologação aprovada em 18/12/2026.** EXE-01/02 disponibilizam os itens planejados e os serviços efetivamente registrados por equipamento, com acesso direto a partir da OS. Em homologação foi aprovada a retirada do registro separado de atendimento. A execução individual apresenta todos os dados operacionais e o contexto interno é criado automaticamente. Cadastro rápido de equipamento, identificação de previsão genérica, adicionais, substituições, não execução e repetição preservam a revisão da OS. Registros técnicos manuais são versionados e anexos armazenados privadamente. CT-06/07/09, RN-ATV-006 e RN-EXE-001–007/009/011. Ver [relatório e evidências](evidencias/DEV-016/README.md). G02/G03 permanecem pendentes. DEV-017 autorizada em 18/12/2026.

**DEV-017 — homologação aprovada em 18/12/2026.** REC-01 disponibiliza recebimento por OS e equipamento, seleção múltipla, cadastro rápido, conferência, liberação para devolução e devolução. A OS pode estar em rascunho, sem proposta e sem execução. A execução de campo independe de custódia. A situação da custódia individual fica disponível na execução de laboratório. RN-ATV-006, RN-OS-002, RN-EXE-005, CA-05 e CT-08. Ver [relatório e evidências](evidencias/DEV-017/README.md). G02/G03 permanecem pendentes. DEV-018 autorizada em 18/12/2026.

**DEV-018 — homologação aprovada em 18/12/2026.** RF-12, CA-11, RN-VEN-001–008 e parcelas operacionais de CT-20/21. EXE-02 registra previsão de próxima intervenção opcional por equipamento e serviço, com origem, periodicidade e justificativa. ATV-02 consulta as previsões individuais, suas ocorrências e versões técnicas, com filtros de prazo. A projeção usa data real e sinaliza ausência ou ambiguidade sem resgatar prazo antigo. A fonte confirmada de prazo permanece vinculada à futura publicação da revisão ou aprovação da versão técnica aplicável, conforme a seção 12 da modelagem. Ver [relatório e evidências](evidencias/DEV-018/README.md). PV-08/G05 e demais gates permanecem pendentes. DEV-019 autorizada em 18/12/2026.

**Ajuste de homologação DEV-018.** ATV-02 apresenta as previsões por serviço em listagem compacta responsiva. O histórico de ocorrências utiliza painel lateral acionado por serviço, mantendo o filtro de prazo na tela de origem. Ver [evidências do ajuste](evidencias/DEV-018-Ajustes/README.md). Ajuste visual aprovado em 18/12/2026.

**DEV-019 — homologação aprovada em 18/12/2026.** CER-01/02 disponibilizam elaboração de certificado individual de manômetro não acreditado, com seleção de execução realizada, identidade documental, revisão 00 em rascunho, snapshots e hash de conteúdo canônico. O editor em abas permite preencher manualmente procedimento, condições, padrões, medições e datas, e gerar prévia PDF privada de demonstração. A configuração do modelo nativo reutiliza o documento esperado no catálogo de serviços. RN-CER-001/002/004/005/006/007/014/015 e RF-09. O número e o token serão atribuídos nas etapas de emissão, aprovação e publicação conforme o planejamento. A homologação do modelo real (PV-04/G04) e a definição da cardinalidade dos laudos permanecem pendentes. Ver [relatório e evidências](evidencias/DEV-019/README.md). DEV-020 autorizada em 18/12/2026.

**DEV-020 — homologação aprovada em 18/12/2026.** CER-01/03 disponibilizam envio para conferência, registro de conferência, devolução, correções e aprovação. O candidato PDF de demonstração é persistido privadamente antes da conferência e da aprovação, com vínculo à revisão, hash do conteúdo e SHA-256 dos bytes. A autorização técnica vigente é verificada no serviço e classificação exatos na aprovação. A completude operacional utiliza o schema técnico vinculado e os critérios mínimos provisórios do modelo de demonstração. A reabertura de certificado aprovado invalida o aceite anterior, preservando eventos e candidatos. RN-CER-008/009/016, RN-ACL-002/003, CT-12/13/26. Ver [relatório e evidências](evidencias/DEV-020/README.md). PV-03/04 e G02/G03/G04 continuam pendentes para uso real. DEV-021 autorizada em 18/12/2026.

**DEV-021 — homologação aprovada em 18/12/2026.** A emissão de demonstração reserva a numeração e o token antes da geração do candidato numerado, vinculado ao modelo versão 2 e ao hash do conteúdo. A publicação individual, assíncrona, persiste o PDF final privado com os bytes exatos conferidos e aprovados, registra SHA-256, histórico, responsável, prazo confirmado por equipamento e serviço e estado da solicitação. A fila verifica autorização vigente, aprovação e pendências aplicáveis; falhas preservam o estado aprovado e permitem nova tentativa. O candidato legado sem número/QR exige nova conferência e aprovação. RN-CER-008/009/010/011/012/014/016, RF-10/11/12, CT-11/15/16. Ver [relatório e evidências](evidencias/DEV-021/README.md). DEV-022 autorizada em 18/12/2026.

**Ajuste aprovado do escopo DEV-033 (18/12/2026).** Para PDF elaborado externamente, preparar a identidade documental e o token da revisão antes da importação; disponibilizar a ação Baixar QR Code em PNG para o técnico autorizado inseri-lo no documento. O arquivo final será importado, conferido e aprovado conforme o procedimento de emissão e assinatura homologado. A autorização, a correspondência com a revisão e a estabilidade do token permanecem obrigatórias. Aplicável RN-CER-013, RN-QR-001/006. PV-05/G04 continua pendente para o procedimento real de assinatura e arquivos históricos.

**DEV-022 — homologação aprovada em 18/12/2026.** PUB-01 consulta o token UUIDv4 da revisão publicada vigente pela URL congelada na DEV-021. Exibe emissor do snapshot, número, revisão, emissão e situação em demonstração. Tokens desconhecidos, reservados, em aprovação, indisponíveis ou de empresas inativas recebem resposta uniforme. Sem acesso ao PDF, dados do cliente, equipamento, prazo ou resultados técnicos; limite de 30 consultas por minuto por IP, sem cache, cookies ou indexação. RN-QR-001–006, CA-08, CT-19/20. Estados de substituição e cancelamento serão integrados nas DEV-034/035. PV-06/G05 continua pendente para exposição real. Ver [relatório e evidências](evidencias/DEV-022/README.md). DEV-023 autorizada em 18/12/2026.

**DEV-023 — homologação aprovada em 18/12/2026.** CLI-02 disponibiliza Acesso ao portal dentro do cadastro. A criação de convite gera link individual, de uso único, válido por 30 minutos e copiado para compartilhamento manual pelo operador autorizado. O destinatário define a senha da nova identidade ou confirma a senha existente; a conta fica vinculada a um cliente, com restrição de uma conta ativa por cliente. POR-01/02/03 no fluxo inicial apresentam login em guard próprio, seleção explícita de cliente quando a identidade possui múltiplos vínculos, lista de certificados vigentes e download individual com verificação de autorização e integridade. A desativação do vínculo invalida as sessões que o utilizam. RN-ACL-004/005, RN-POR-001/002/004/006/007, CA-02/09, CT-02 (download individual). Ver [relatório e evidências](evidencias/DEV-023/README.md). G05 permanece pendente para uso real, e a recuperação da senha global depende da entrega segura de e-mail. A lista completa de equipamentos, filtros, histórico e ZIP seguem DEV-036/037. DEV-024 autorizada em 18/12/2026.

**DEV-024 — homologação aprovada em 19/12/2026.** A OS direta DEMO-OS-00306, equipamento fictício JORN-601, foi criada pela interface. Recebimento em rascunho, liberação com autorização, execução em celular, complementação técnica, rascunho, conferência, aprovação, publicação Redis, verificação por QR, download no portal e devolução física foram executados pelas telas. A OS conserva a situação Em execução até a futura conciliação/encerramento (DEV-025–028). A revisão de UX acrescentou acesso contextual ao certificado e sua situação na aba Execuções, retirou a ação duplicada de registro nessa aba e distinguiu a modalidade laboratório do endereço do cliente na apresentação do planejamento. Confirmados teclado, descarte de dados não salvos, validação de data, loading, estados de pendência, busca e responsividade. RN-OS-002, RN-EXE-005/006, RN-CER-008–012, RN-QR-001/006, RN-POR-002/004, CT-04/08/12/15/19, UX-04/08/11/15/16. Ver [relatório e evidências](evidencias/DEV-024/README.md). Os procedimentos e a exposição real continuam sujeitos aos gates aplicáveis. DEV-025 autorizada em 19/12/2026.

**DEV-025 — homologação aprovada em 19/12/2026.** A aba Comparativo da OS apresenta previsão, identificação, quantidade executada correspondente, saldo em aberto, disponibilidade para vincular, repetições e excedentes. A comparação e a escolha da origem da execução reutilizam o mesmo cálculo decimal de cobertura, preservando o planejamento liberado. A ausência explícita é distinguida da não realização por outros motivos; identificação de previsão genérica e repetição correspondente não geram adicional automaticamente. O saldo permanece aberto até a conciliação. As diferenças são exibidas com previsão, ocorrência real, motivo, data e responsável. RN-DIV-001/002/004/005, RN-EXE-003/004/011, CT-06/07. Ver [relatório e evidências](evidencias/DEV-025/README.md). G03 segue pendente para operação real; DEV-026 autorizada em 19/12/2026.

**DEV-026 — conciliação entregue, evolução autorizada em 19/12/2026.** Aplicados os critérios do commit `8c9c848` da especificação aprovada, inclusive decisões independentes sobre novo aceite comercial e revisão da OS. Na aba Comparativo, usuário com `work_orders.reconcile` pode avaliar, registrar autorizações externas e evidências, encaminhar revisão, aceitar diferença autorizada ou determinar não publicação. A decisão, alcance, impacto e fatos permanecem no histórico, inclusive após reabertura. A publicação revalida a abrangência por ocorrência ou OS, incluindo o impedimento após disposição de não publicar. A autorização prévia de adicional realizado deve ser demonstrada na homologação; registros posteriores conservam suas datas e podem permanecer em avaliação. As propostas e a política configurável para exigir proposta aprovada seguem DEV-029–031. Revisão da OS e destinação final dos itens seguem DEV-027/028. RN-DIV-003–010, RN-EXE-008, RN-CER-011, CA-06 e CT-11. Ver [relatório e evidências](evidencias/DEV-026/README.md). G03/PV-01 seguem pendentes para uso real. DEV-027 autorizada em 19/12/2026 conforme especificação detalhada do desenvolvedor.

**DEV-027 — homologação aprovada em 19/12/2026.** A OS liberada pode receber revisão subsequente com justificativa, número sequencial por OS, cópia editável, linhagem de itens, divergências relacionadas, conferência das alterações, aprovação na confirmação de liberação e histórico de abandono. A revisão vigente muda atomicamente e mantém o número da OS e seu estado operacional. Vínculos por revisão aproveitam ocorrências históricas compatíveis sem alterar sua origem. Divergências relacionadas e efetivamente atendidas recebem resolução vinculada à revisão somente com autorização aplicável; as demais mantêm o impedimento. RN-OS-001–012, RN-DIV-001–010, RN-NUM-004/008, CA-04 e CT-10. Ver [relatório e evidências](evidencias/DEV-027/README.md). G03/PV-01 seguem pendentes para uso real. DEV-028 autorizada em 19/12/2026.

**DEV-028 — homologação aprovada em 19/12/2026.** A aba Encerramento apresenta os saldos da revisão vigente, documentos obrigatórios e impedimentos. Destinações excepcionais de saldo ou documento exigem autorização registrada, responsável e justificativa, com histórico de reversões. A publicação permanece individual e revalida bloqueios aplicáveis. A conclusão exige cobertura do planejamento, tratamento de divergências, execuções finalizadas, documentos publicados ou formalmente destinados e devolução da custódia efetivamente registrada. A OS concluída fica disponível para consulta e registra autor, data e motivo. RN-OS-011–013, RN-DIV-006–010, RN-CER-011, CT-11/25. Ver [relatório e evidências](evidencias/DEV-028/README.md). G03/PV-01/02 aguardam validação para uso real. DEV-029 autorizada em 19/12/2026.


**DEV-046–050 — implementadas localmente, em homologação.** Tipos de instalação e catálogo setorial por tenant, vínculo de setor com equipamento, movimentação e auditoria, origem explícita dos locais da OS, conciliação de diferenças de local real e snapshots documentais. Modelos de demonstração v3/v4 com localização, mantendo v1/v2 e seus checksums. Migrações incrementais aplicadas ao send_dev. Ver [relatório de validação](evidencias/DEV-046-050/README.md). A validação oficial dos modelos permanece em PV-04/G04 e o portal multiusuário permanece futuro.

**DEV-029A — implementada localmente em 19/12/2026, em homologação.** Comercial → Solicitações permite registrar necessidades em texto livre, itens e anexos privados, encaminhar ao comercial, cancelar com justificativa e gerar uma proposta pelo formulário existente. A solicitação fica preservada após a conversão. A aprovação comercial continua responsável pela geração de OS. A decisão sobre permissões financeiras globais permanece pendente. [Roteiro e evidências](evidencias/DEV-029A/README.md).

**DEV-029 — homologação aprovada em 19/12/2026.** O menu Comercial → Propostas disponibiliza criação, consulta e edição de rascunho da revisão 00, com modelo comercial ou técnico-comercial, cliente, contato, instalação, validade, escopo, responsabilidades, prazos e condições. Cada item admite quantidade genérica por tipo, equipamento identificado ou serviço sem equipamento quando o catálogo permite, modalidade planejada e preços negociados. O cálculo decimal arredonda o bruto de cada linha a duas casas e aplica desconto monetário por item; o total é recalculado no servidor. Autorização `proposals.manage`, isolamento por tenant e cliente, auditoria, chave idempotente de criação e verificação de versão de edição. RN-PRO-001–004, RN-SRV-004, RN-NUM-006, CT-03. Ver [relatório e evidências](evidencias/DEV-029/README.md). DEV-030 autorizada em 19/12/2026.

**DEV-030 — homologação aprovada em 19/12/2026.** A proposta possui prévia sem reserva de número e formalização com validação dos dados exigidos, reserva idempotente na sequência comercial e geração do PDF pelo modelo escolhido. A revisão formalizada fica em Aguardando aprovação, com snapshot do conteúdo, hash, arquivo privado, autor e data. Nova revisão copia condições e preços para rascunho, com justificativa, mantendo o número da proposta e a revisão corrente até a nova formalização. O PDF histórico é lido do arquivo original com verificação de integridade. RN-PRO-005/008, RN-NUM-001–006, RN-TEN-005, CT-05. Ver [relatório e evidências](evidencias/DEV-030/README.md). G06/PV-10 permanecem aplicáveis ao aceite e conversão. DEV-031 autorizada em 19/12/2026.

**DEV-031 — aprovação e conversão em OS implementadas localmente, em homologação.** Decisão manual por revisão formalizada vigente, registro de evidência ou referência, autor e data real; aceite válido gera rascunho de OS ou reaproveita o rascunho vinculado, inclusive com recebimentos prévios. Preços permanecem no comercial. Aceites posteriores vinculam a mesma OS e geram revisão operacional em elaboração quando o planejamento muda e a autorização permite, ou aguardam aplicação pelo responsável. Liberação da OS exige confirmação operacional e conformidade do planejamento; a exigência de proposta aprovada é configurável por empresa e inicializada para SEND. PV-10: em homologação, aceite e registro devem ocorrer dentro da validade da revisão. RN-PRO-006–009, RN-OS-002–008, CT-03/05, CA-03. Ver [relatório e evidências](evidencias/DEV-031/README.md).

**Execução contínua autorizada em 19/12/2026.** O desenvolvimento local prossegue das DEV-032 a DEV-042 com validação técnica incremental e registro dos resultados, sem solicitação de homologação visual a cada tarefa. A homologação funcional e visual consolidada será preparada na DEV-043. As decisões PV e os marcos G03–G07 permanecem aplicáveis ao uso oficial e à implantação.

**DEV-032 — modelos nativos implementados e validados tecnicamente em 19/12/2026.** Referências SEND de certificado e planilha PL-LAB-001 Rev05 consultadas. Modelos de manômetro por classificação, versões 5/6 não acreditadas e 1/2 acreditadas, com dados manuais, rastreabilidade, SI, ciclos e características metrológicas, fluxo de autorização técnica por classificação e renderers históricos preservados. Regressão completa aprovada; homologação consolidada pendente. [Relatório e evidências](evidencias/DEV-032/README.md).

**DEV-033 — importação de PDFs implementada e validada tecnicamente em 19/12/2026.** Preparação prévia de identidade e QR privado em PNG, importação do original e confirmação manual de correspondência, preservação de bytes, bloqueio de arquivos incompatíveis ou assinados pendentes de tratamento, conferência/aprovação e publicação pelo fluxo existente. Laudo individual usa sequência própria. Regressão completa aprovada; PV-05/G04 e homologação consolidada permanecem pendentes. [Relatório e evidências](evidencias/DEV-033/README.md).

**DEV-034 — revisão e substituição de certificados implementadas e validadas tecnicamente em 19/12/2026.** Nova revisão autorizada por motivo, mesmo número, novo token, snapshots e PDF histórico preservados; a revisão anterior permanece vigente até a publicação atômica da nova. QR e consulta interna por revisão exata, prazo confirmado pela vigente. RN-REV-001–003/005, CT-17. Regressão completa aprovada. [Relatório e evidências](evidencias/DEV-034/README.md).

**DEV-035 — cancelamento documental implementado e validado tecnicamente em 19/12/2026.** Permissão específica, motivo, evento histórico e retirada transacional do ponteiro vigente; QR indica cancelamento, PDF e número permanecem preservados, prazo vigente deixa de estar confirmado e nenhuma revisão anterior é reativada. RN-REV-004/005, CT-18. Regressão completa aprovada. [Relatório e evidências](evidencias/DEV-035/README.md).

**DEV-036 — portal completo implementado e conferido em 19/12/2026.** Lista de documentos vigentes, histórico, detalhes, filtros e equipamentos com prazos por serviço, preservando o isolamento por vínculo. Correção de regressão da cronologia validada na etapa seguinte. [Relatório e evidências](evidencias/DEV-036/README.md).

**DEV-037 — download em lote implementado e validado tecnicamente em 19/12/2026.** ZIP privado de curta retenção, seleção explícita, manifesto e revalidação de cada arquivo no preparo/entrega, com impedimento integral em caso de mudança ou revogação. Auditoria e limpeza agendada. Regressão completa aprovada (251 testes, 3306 asserções). [Relatório e evidências](evidencias/DEV-037/README.md).

**DEV-038 — consulta de vencimentos implementada e conferida em 19/12/2026.** Filtros por serviço, data e estado na consulta de equipamentos, com cronologia baseada na ocorrência real, confirmação documental e tratamento de cancelamento. [Relatório e evidências](evidencias/DEV-038/README.md).

**DEV-039 — visão geral e auditoria implementadas e conferidas em 19/12/2026.** Indicadores e atalhos por autorização e consulta administrativa escopada, com projeção de metadados e alterações de estado em leitura. [Relatório e evidências](evidencias/DEV-039/README.md).

**DEV-039.1 — ajustes da Visão geral e filas de trabalho implementados localmente em 19/12/2026.** APP-01 agrupa Solicitações, Propostas e Ordens de serviço em um cartão por módulo, com acesso direto a cada segmento autorizado. As OS com divergências são parte do total de ordens liberadas ou em execução (RN-OS-013 e RN-DIV-003). Dois cartões completam a linha de cinco no desktop. Certificados não publicados reúne seis situações por item executado, com devolvidos em primeiro lugar, motivo e reabertura explícita. Certificados publicados mostra o total vigente e o recorte de 30 dias. A fila específica de elaboração permanece disponível. A conferência, aprovação e publicação mantêm o fluxo vigente. RF-05/09/16, CA-01/03/06/07/10. [Cenários e evidências](evidencias/DEV-039.1/README.md).

**DEV-040 — revisão transversal e correções implementadas em 19/12/2026.** Inventário, fluxos principais e navegação desktop/mobile conferidos. CFG-04 recebeu interface administrativa de equipe, papéis, convites locais e autorizações técnicas por meio de RBAC existente. ACC-01 e POR-07 passaram a permitir alteração de senha com confirmação da atual. [Relatório e evidências](evidencias/DEV-040/README.md).

**DEV-041 — regressão de segurança e integridade local concluída em 19/12/2026.** Matriz CA-01–13 e CT-01–26 rastreada, com isolamento, numeração concorrente, jobs Redis, ZIP misto/cancelado, revisão, aprovação e arquivos privados. Resultado integrado final de **259 testes, 3470 asserções, aprovados** (PHP 8.5.1, MySQL 8.4, Redis e Chromium). [Relatório](evidencias/DEV-041/README.md).

**DEV-042 — desempenho e verificação operacional local concluídos em 19/12/2026.** Fixture de 1202 equipamentos, 601 ocorrências e 1500 eventos adicionais de auditoria. Consultas por página de equipamentos reduzidas de 616 para 10 em 50 registros; filtro sem N+1 por registro. Backup lógico e restauração isolada local validados em 70 tabelas, 244 FKs e 35 arquivos privados. Staging externo, TLS válido, workers/scheduler supervisionados, backup externo e restauração no destino aguardam infraestrutura e autorização G07. [Relatório](evidencias/DEV-042/README.md).

**DEV-043 — homologação consolidada preparada em 19/12/2026.** Roteiro, contas de demonstração para administrador empresarial, conferência/aprovação e cliente, cenários pré-carregados e evidências reunidas. A homologação de usuários-chave e responsável técnico, decisões PV/G03–G07 e liberação oficial permanecem pendentes. DEV-044/045 aguardam os insumos e autorizações previstos. [Roteiro de homologação](evidencias/DEV-043/README.md).

**Proposta única e responsabilidades na OS — decisão aprovada em 19/12/2026, em homologação local.** A [especificação](SEND-proposta-unica.txt) atualiza DEV-029 a DEV-031. Consultar o [roteiro de homologação e as verificações](evidencias/Proposta-unica/README.md). Validar o preenchimento direto e por solicitação, os dois títulos automáticos, a conferência dos rascunhos anteriores e a consulta da versão aceita e aplicada na OS. Comparar alteração e remoção de texto com mudança apenas de preço. Verificar o sigilo financeiro com perfil técnico, inclusive no Livewire. RF-05/06, RN-PRO-001/004/005/009, RN-OS-006/007, CA-01/03, CT-05 e UX-16.

**Localização do equipamento na proposta — 19/12/2026, em homologação local.** [Decisão e cinco cenários de aceite](SEND-localizacao-na-proposta.txt) para DEV-029 a DEV-031 e DEV-048/049. Validar cadastro rápido, conversão, painel de movimentação, rascunhos divergentes, persistência na OS e mudança exclusiva da unidade em revisão. RF-05/06, RN-PRO-002/005/009, RN-MOV, RN-LOC-001, CA-01/03 e CT-05. [Verificações locais](evidencias/Localizacao-na-proposta/README.md).

### DEV-INT-01 · Configurações → Integrações (20/12/2026)

Implementação local do PRD de integrações v1.0, RF-INT-01 a 06, RN-INT-01 a 07 e CA-INT-01 a 14. Inclui persistência criptografada, auditoria, habilitação por empresa e testes manuais com confirmação. A homologação externa requer ambiente autorizado, administrador fictício e webhook dedicado em modo Teste. O envio manual de propostas segue a DEV-INT-02. Ver [roteiro e evidências](evidencias/DEV-INT-01/README.md).

### DEV-INT-02 · Envio manual de propostas por e-mail e WhatsApp

Implementação local do [PRD DEV-INT-02](SEND-PRD-DEV-INT-02-Envio-de-Propostas.md), dependente de DEV-030/031 e DEV-INT-01. RF-COM-01 a 09 e RN-COM-01 a 03 abrangem painel, modelos, permissões, link, fila, auditoria e histórico. [Resultados por critério e operação](evidencias/DEV-INT-02/README.md). A homologação externa com contas controladas, incluindo CA-COM-23, e a liberação produtiva seguem pendentes.
