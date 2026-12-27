# Planejamento de desenvolvimento — Gestão de Serviços de Inspeção e Certificados

**Operação empresarial · 24/12/2026.** Conferir o [primeiro deploy](../operacao/primeiro-deploy.md) em empresa comum. A operação depende do vínculo, das permissões e das configurações da empresa. Verificar entrega externa e aceites técnicos separadamente.

**Base v0.1 de 17/12/2026** · Revisão documental de 27/12/2026 · Fases, requisitos de entrega e critérios de conclusão.

[Índice](../README.md) · [Pauta da SEND](../planejamento/perguntas.md) · [Módulos](../modulos/README.md) · [Implementação local](../planejamento/estado-atual.md) · [Pendências e decisões](../planejamento/pendencias.md) · [Roteiro por área](homologacao.md)

[Marcos](#3-roadmap-e-marcos) · [Backlog](#4-backlog-executável) · [Definição de pronto](#5-definição-de-pronto-dod) · [Permissões](#verificação-de-permissões-antes-da-entrega) · [Decisões](#6-gates-de-decisão-e-riscos)

**Piloto:** SEND Metrologia e Engenharia

## Execução, elaboração e acervo

**RF-06 a RF-12 · 24/12/2026.** As quatro etapas e a matriz CA01–CA10 estão em [Execução e Certificados e laudos no Atendimento](../modulos/atendimento/SEND-PRD-Atendimento-Execucao-Certificados-v1.0.md). [Evidências locais](../evidencias/Atendimento-documentos/README.md).

**RF-09 · Acervo anterior · 24/12/2026.** Implementação local do [PRD de importação individual](../modulos/certificados/SEND-PRD-Importacao-de-Certificados-v1.0.md), AC01–AC27, incluindo [unidade e contato no próprio painel](../evidencias/Importacao-de-certificados/cadastros/README.md), [PDFs modernos no acervo](../evidencias/Importacao-de-certificados/pdf-moderno/README.md), [contatos, WhatsApp e diagnóstico do PDF](../evidencias/Importacao-de-certificados/contatos/README.md), [prazo, equipamento e avisos](../evidencias/Importacao-de-certificados/prazo-envio/README.md) e o [QR opcional da revisão](../evidencias/Importacao-de-certificados/qr/README.md) de 26/12/2026. Conferir [testes e limites](../evidencias/Importacao-de-certificados/README.md) antes de homologar. DEV-033 permanece separado.

## Atendimento centralizado · 21/12/2026

As etapas DEV-ATD-00 a 05 têm implementação e evidências locais. A DEV-ATD complementa a DEV-029A e as entregas DEV-029 a DEV-031. Antes de ativar o piloto, validar CA-ATD-01 a CA-ATD-20 com a SEND. Manter a navegação anterior nas empresas sem conciliação e registrar exceções e comparações de arquivos por empresa. A [situação por empresa](estado-atual.md#o-que-muda-conforme-a-empresa) e as [decisões prioritárias](pendencias.md#decisões-prioritárias) orientam a próxima revisão do piloto.

| Frente | O que conferir antes de considerar a entrega homologada |
|---|---|
| DEV-ATD-00/01 · RF-14 | Simular associação por empresa, identificar colisões e reservas, preservar históricos, conferir a prévia única em Numeração e validar a série de produção em PV-09. |
| DEV-ATD-02/03 · RF-04/05/16 | Conferir navegação, consulta, edição, cancelamento e sigilo por perfil. Fazer a jornada com itens incompletos e repetir após complementação. Testar mudanças de classificação e preço conforme CA-PRC-01 a 18. |
| DEV-ATD · RF-05 · RN-PRO-010 | [Retomar e cancelar uma negociação](../evidencias/DEV-ATD/README.md#cancelamento-da-proposta). Conferir o rascunho da nova revisão, o bloqueio após aceite, o histórico, as filas e a devolução. |
| DEV-ATD-04/05 · RF-06 a RF-11 | Percorrer o [exemplo 14757](../modulos/atendimento/SEND-PRD-Atendimento-Centralizado-v1.0.md#roteiro-prioritário-para-o-responsável-pelo-produto), imprimir a OS liberada com PDF pendente, repetir a geração sem alterar a revisão e conferir histórico, custódia, execução e certificados. |
| DEV-042 a 045 · Operação | Repetir backup e restauração com o esquema atualizado e registrar aceite da SEND, ambiente de destino, implantação e verificações posteriores. |

[Especificação DEV-ATD](../modulos/atendimento/SEND-PRD-Atendimento-Centralizado-v1.0.md) · [Evidências e limites](../evidencias/DEV-ATD/README.md)

## 1. Objetivo e referências

Entregar o MVP web responsivo multiempresa, com prioridade na jornada cliente → proposta aprovada → OS → execução → certificado → QR público e download privado. Este plano organiza o trabalho, não altera requisitos aprovados nem autoriza uso oficial antes da homologação.

Fontes normativas do projeto (preservar versões originais): [PRD_1.md](../produto/PRD_1.md) (RF/CA), [BRD_2.md](../produto/BRD_2.md) (RN/CT/PV), [Modelagem_Banco_Dados_MVP.md](../engenharia/Modelagem_Banco_Dados_MVP.md), [Arquitetura_Laravel_MVP.md](../engenharia/Arquitetura_Laravel_MVP.md) (ADR), [Mapa_Telas_Navegacao_MVP.md](../ux/Mapa_Telas_Navegacao_MVP.md) (UX/telas) e `AGENTS.md`. Em conflito, registrar a divergência e solicitar decisão antes de implementar a regra afetada. Não interpretar ordem de implementação como exclusão de requisito.

## 2. Estratégia

**26/12/2026 · CFG-04 e RF-01.** Cadastro direto de funcionários com perfil inicial e senha temporária. Reaproveita gestão de usuários e atribuição de perfis em Administração e equipe. [Critérios CA-15 e CA-16](../modulos/administracao/SEND-PRD-Equipe-e-Permissoes-v1.0.md#7-critérios-de-aceite) · [Verificações locais](../evidencias/Equipe-e-perfis/README.md#cadastro-direto-de-funcionários).

**21/12/2026 · Complemento de DEV-004, DEV-006 e DEV-040.** [Equipe e permissões](../modulos/administracao/SEND-PRD-Equipe-e-Permissoes-v1.0.md) implementado localmente em três etapas. O aceite e a identificação de titulares precedem a gestão de perfis e a atuação restrita. Antes da implantação, revisar pendências por empresa, validar o transporte de e-mail e coordenar versão web e workers. Ver [critérios, evidências e reversão](../evidencias/Equipe-e-perfis/README.md).

- Monólito modular; fatias verticais com banco, domínio, interface, autorização e testes na mesma entrega. Usar convenções Laravel e código existente; sem abstrações artificiais.
- Um ticket ativo por vez. Cada ticket deve ser pequeno, testável, revisável e referenciar regras/documentos. Subdividir quando necessário, mantendo dependências.
- Entregar primeiro uma jornada integrada em ambiente de testes, usando OS de proposta aprovada e certificado nativo de manômetro não acreditado com dados fictícios. A escolha do modelo inicial reduz risco de uso indevido de marca de acreditação, não constitui homologação de layout.
- Não criar todas as migrations antecipadamente. Criar o subconjunto necessário por fatia, respeitando a modelagem. Implementar invariantes de segurança e integridade desde a primeira escrita relevante.
- Fluxos incompletos ficam indisponíveis em produção. Primeiro certificado demonstrável não equivale a MVP homologado. Não liberar publicação real sem validação técnica, autorização, PDF íntegro e critérios de segurança.
- Nenhuma estimativa de prazo ou custo foi aprovada. Estimar após inventário do ambiente, capacidade de trabalho e teste de PDF. Fases não têm esforço equivalente.

## 3. Roadmap e marcos

| Fase | Entrega | Dependência principal | Marco de aceite |
|---|---|---|---|
| F01 | Fundação segura e shell | Inventário e decisões técnicas | Duas empresas fictícias isoladas; acesso por perfil |
| F02 | Cadastros essenciais | F01 | Cliente, ativo tipado e serviço cadastrados pela interface |
| F03 | OS e execução básica | F02, critérios de autorização | Registrar atendimento em campo e laboratório |
| F04 | Primeiro certificado de ponta a ponta | F03, prova PDF, fluxo de aprovação | PDF de demonstração publicado, QR válido e download privado |
| F05 | Flexibilidade e conciliação | F03/F04 | Planejamento e fatos separados; liberação parcial segura |
| F06 | Comercial | F02/F03 e, para DEV-029A, homologação até DEV-028 | Atendimento registra necessidade em texto livre sem acesso a preços. Proposta direta ou originada de solicitação pode ser revisada, aprovada e convertida em OS. |
| F07 | Complementação documental | F04/F05, homologação de formatos | Dois modelos nativos, importação, revisão e cancelamento |
| F08 | Finalização | F05–F07 | Portal completo, prazos, auditoria, configurações e UX |
| F09 | Homologação e implantação | F01–F08 | Testes, validações técnicas e operacionais, aceite do piloto |

Segurança, auditoria, desempenho e testes são transversais. A fase F05 amplia os fluxos de divergência; desde F03 nenhum caminho implementado pode apagar fatos ou liberar documento com pendência impeditiva. Enquanto a conciliação completa não existir, cenários divergentes não podem publicar por atalhos.

## 4. Backlog executável

A tabela mantém os identificadores, dependências e critérios originais para rastreabilidade. Consulte o [estado por frente](estado-atual.md), as [pendências para decisão](pendencias.md) e o [histórico datado](../historico/entregas.md). DEV-042 tem validação local e DEV-043 tem roteiro preparado. DEV-044 e DEV-045 aguardam liberação.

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
| DEV-009 · CEP | [Consulta de endereço pelo CEP](../evidencias/Cadastros/cep.md) em Clientes, instalações e Empresa | 006/009 | RF-01/02, RN-TEN-003 e RN-INS-008 · Isolar endereços, preservar edições e permitir preenchimento manual sem o ViaCEP. |
| DEV-009A | [Menu lateral da ficha do cliente](../modulos/cadastros/menu-do-cliente.md) · [local](../evidencias/DEV-009A/README.md) | DEV-009 | CLI-02 · Navegação contextual, acesso por seção, links antigos e retorno à lista filtrada. Verificar cenários 01 a 08. |
| DEV-009B | [Retenção de clientes](../evidencias/Cadastros/retencao/README.md) | DEV-009, 016, 031 | CLI-04 · Comparar faixas exclusivas pelo último serviço, consultar a lista de cada indicador e demonstrar com dados temporários em acesso total. RF-02/16, CA-01 e UX-15. |
| DEV-010 | Tipos e schemas técnicos versionados, incluindo [Faixa numérica](../evidencias/DEV-010/faixa-numerica/README.md) | 009 | CFG-01; campos tipados, chave estável, validação server-side, versão histórica; RF-03 |
| DEV-011 | Equipamentos e instrumentos | 010 | ATV-01–03; base permanente, cadastro em atendimento salvo com identificação imediata ou no acervo (RN-ATV-008, AC18), [especificações opcionais na criação pelo Atendimento](../evidencias/DEV-011/cadastro-tecnico/README.md), [edição e remoção do atendimento](../evidencias/DEV-011/edicao-atendimento/README.md) com valores informados validados e schema histórico; ativo pertence ao cliente e local corretos; RN-ATV, CA-13 |
| DEV-011 · ATV-04 | [Movimentação de equipamentos](../evidencias/DEV-011/movimentacao/README.md) | DEV-011, 016, 017, 034 | RF-03/07/10, CA-01/05. Conferir recebimentos, permanência e motivo por ativo, devoluções, serviços simultâneos, filtros e demonstração sem gravação. |
| DEV-012 | Catálogo de serviços | 010 | CFG-02; categorias, compatibilidade, preços sugeridos por classificação, padrão de documento e classificação; RN-SRV |
| DEV-013 | Numeração transacional e configuração | 003/007, G02 | Séries por tenant/período/tipo, reserva única sob concorrência MySQL, sem reutilização cancelada; CT-22, RF-14 |

### F03 — Operação básica

| ID | Tarefa | Depende de | Aceite verificável / referência |
|---|---|---|---|
| DEV-014 | Planejamento da OS e liberação inicial | 009/011/012/013, G03 | Primeiro aceite coloca a OS na fila de abertura. Exigir abertura explícita antes do planejamento e da liberação. Verificar a habilitação do coordenador no planejamento e nas revisões (RN-OS-005/006). Bloquear criação direta e vínculo manual. Permitir itens genéricos e preservar o plano liberado (CT-04). |
| DEV-015 | Central da OS e visita técnica | 014 | OS-02/EXE-01; múltiplas visitas, indicadores de planejamento e execução; atendimento em campo não exige recebimento; CT-08 |
| DEV-016 | Itens reais, identificação, registros e anexos | 015/007, G03 | EXE-02; registrar datas real/de lançamento, selecionar/cadastrar ativo, complementar especificações permanentes por técnico autorizado, guardar resultados metrológicos manuais na execução e evidência; preservar planejamento, sinalizar desvios; CT-06/07/09 |
| DEV-017 | Custódia condicional e destinação | 016 | REC-01; receber e devolver por equipamento na solicitação antes do aceite e continuar pela OS sem duplicação. Preservar a custódia e as devoluções das OS legadas. Selecionar/cadastrar equipamento diretamente, sem exigir execução já existente; bloquear novas entradas de equipamentos com modalidade Externo e manter devoluções pendentes; CA-05, CT-08 |
| DEV-018 | Registro estruturado de próxima intervenção | 016 | Conferir herança opcional do serviço, cálculo pela data real, ajuste manual, retirada e histórico. Testar confirmação no item sem documento e na publicação quando exigida. Preservar CT-20/21 e CA-11. |

### F04 — Primeira jornada completa (demonstração)

| ID | Tarefa | Depende de | Aceite verificável / referência |
|---|---|---|---|
| DEV-019 | Identidade documental, versões e editor manual | 008/013/016/018, G04 | Rascunho de manômetro não acreditado; snapshot, dados técnicos e padrões manuais; layout Blade versionado; nenhuma fórmula metrológica; RF-09 |
| DEV-020 | Conferência e aprovação | 019/004, G03/G04 | Enviar, conferir completude das informações técnicas aplicáveis, devolver, aprovar conforme o critério da empresa por perfil ou por serviço, aprovação ligada ao conteúdo exato, alteração invalida aprovação; CT-12/13/26 |
| DEV-021 | Geração e publicação segura | 020/007/008/013 | Job idempotente, PDF final privado, hash SHA-256, numeração/token, publicação só após arquivo íntegro e pendências aplicáveis resolvidas; falha não publica; CT-15/16 |
| DEV-022 | Página pública por QR | 021, G05 | Token opaco por revisão, metadados mínimos, sem download, rate limit; rascunho não aparece como válido; autenticidade separada de prazo; CT-19/20 |
| DEV-023 | Portal: conta, lista básica e PDF individual | 009/021/022 | Uma conta ativa por contato; download autorizado no servidor; cliente B não acessa A, inclusive URL direta; CA-02/09 |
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

**Integração com o comercial (DEV-029A e DEV-029 a DEV-031).** A proposta direta pode começar sem solicitação nas empresas habilitadas para Atendimento. Na empresa sem conciliação, a criação exige uma solicitação. O atendimento pode registrar o pedido sem acesso a preços. Na proposta, “Analisado criticamente por” é uma identificação opcional editável, preenchida inicialmente com o nome de quem iniciou o rascunho. Todas as empresas exigem proposta aprovada para criar e liberar a OS. Bloquear criação direta e novo vínculo manual. Registrar a custódia antecipada na solicitação salva. Ao registrar o primeiro aceite válido, gerar uma única OS com os dados operacionais aprovados ou aproveitar o rascunho já vinculado ao atendimento, respeitando permissões e validações. Repetir o registro não pode duplicar a OS. Confirmar a abertura com `work_orders.manage` e registrar autoria e horário antes da liberação. Permitir várias visitas. Se houver novo aceite para o mesmo atendimento, vincular a revisão comercial exata e revisar a mesma OS apenas se o planejamento mudar. Nos novos atendimentos das empresas conciliadas, usar o número comum e manter registros tipados distintos na emissão da proposta e na liberação da OS. Preservar números e vínculos históricos e séries próprias de certificados e laudos. Não implementar rateio entre várias OS no MVP.

Referências do BRD: RN-DIV-001 a 010, RN-OS-002 e 006 a 008, RN-PRO-005 a 009, RN-NUM-001 a 008, CT-06, CT-07, CT-10 e CT-11.

### F06 — Gestão comercial

| ID | Tarefa | Depende de | Aceite verificável / referência |
|---|---|---|---|
| DEV-029A | Solicitação do Cliente | Etapas até DEV-028 concluídas e homologadas | **Implementada localmente, em homologação.** Atendimento sem preços, precificação por perfil autorizado, fila comercial e conversão única em proposta. CA-01/03, CT-01/03 e cenários abaixo. |
| DEV-029A.1 | Instruções técnicas por item | 029A/029/030/031 | **Implementada localmente, em homologação.** [Roteiro e evidências](../evidencias/DEV-029A.1/README.md) do pedido à execução, incluindo revisões e sigilo comercial. |
| DEV-029A.2 | Campos do equipamento na solicitação | 010/011/029A/029A.1 | **Implementada localmente, em homologação.** [Roteiro e evidências](../evidencias/DEV-029A.2/README.md) da configuração por tipo, histórico por item e conversão. |
| DEV-029 | Proposta e itens | 009/012/013 | Formulário único, folha de proposta FM-COM-001 com revisão comercial dinâmica para novas emissões, compatibilidade com versões comercial e técnico-comercial anteriores, quantidades genéricas, preços decimais, descontos, validade e escopo; CT-03 |
| DEV-030 | PDFs comerciais e revisões | 029/008 | PDF por modelo, snapshot, preços originais e histórico preservados; CT-05 |
| DEV-031 | Aprovação e conversão em OS | 030/014, G06 | Aprovação manual com evidência ou referência e revisão exata, uma OS no primeiro aceite, reaproveitamento de vínculo legado e continuidade da custódia, histórico de aceites e revisões, regra única para todas as empresas (CA-03, CT-03/04/05) |

#### Preços por classificação · RF-04 e RF-05

**Implementado localmente, em homologação.** Conferir CA-PRC-01 a 18 do [PRD complementar](../modulos/comercial/SEND-PRD-Precos-por-Classificacao-v1.0.md). Cobrir catálogo e cadastro rápido, conversão, negociação, emissão, folha A4, revisão e efeito no plano da mesma OS. Reutilizar as permissões vigentes de Cadastros, Solicitações e Propostas comerciais. [Verificações](../evidencias/Precos-por-classificacao/README.md).

#### DEV-029A — Atendimento e precificação comercial

O atendimento pode registrar e encaminhar texto livre sem acesso a valores. A permissão para criar propostas permite consultar e negociar preços dos itens. Nos dois fluxos, testar cancelamento do rascunho com consulta e `customer_requests.cancel` na categoria **Solicitações**. Negar com apenas consulta ou gestão e após encaminhamento. Na ficha centralizada, conferir também a devolução antes do cancelamento e a imutabilidade após o encaminhamento. A precificação seguinte pertence à proposta. Validar o status por etapa com acesso total e restrito (ATD-06). A geração exige também autorização de conversão. Validar **Iniciar proposta** sem edição prévia, com repetição do clique, dados incompletos, ausência de número documental da proposta antes da emissão, referência do Atendimento já atribuída e preservação do pedido.

Conferir o sigilo da observação interna nas duas formas de conversão, nos rascunhos antigos e nas revisões. Validar o texto comercial na folha e no PDF com os perfis de **Solicitações** e **Propostas comerciais**. [Observações do atendimento e da proposta](../evidencias/DEV-ATD/README.md#observações-do-atendimento-e-da-proposta)

Ver [escopo inicial](../historico/solicitacao-inicial.md), [cenários de atendimento](../../tests/Feature/CustomerRequests/CustomerRequestTest.php) e [salvar e gerar proposta](../../tests/Feature/CustomerRequests/SaveAndGenerateProposalTest.php).

#### DEV-029A.1 — Preservação das instruções técnicas por item

**Implementada em 19/12/2026, aguardando homologação do desenvolvedor.** O comercial confere e pode corrigir no rascunho a faixa, os pontos e as observações técnicas copiadas da solicitação. Desde 27/12/2026, a TAG é consultada no equipamento e deixou de ser copiada do item para as instruções. Desde 22/12/2026, a unidade do serviço é um vínculo separado, conforme [regra de localização por item](../produto/BRD_2.md#5-propostas-comerciais-e-técnicas-rf-05). O mesmo campo está disponível em propostas diretas. A formalização preserva os dois textos destinados ao cliente, com identificação separada no PDF.

O aceite transfere as instruções para o planejamento. Mudanças técnicas seguem o processo de revisão e liberação da OS. Valores, descontos, pagamento, faturamento e observações comerciais ficam fora da execução. O técnico consulta a instrução da linha liberada. A observação operacional manual é independente. Se não for possível identificar seu destino com segurança, a aplicação do aceite aguarda conferência.

Ver [cenário MAN-001 e testes](../evidencias/DEV-029A.1/README.md). Aplicam-se RN-TEN-002/003, RN-ACL-001/006, RN-PRO-005/009, RN-OS-007, RN-EXE-002 e UX-16. A decisão sobre permissões financeiras globais continua pendente.

#### DEV-029A.2 — Campos do equipamento na solicitação

**Implementada localmente em 19/12/2026, em homologação.** Desde 27/12/2026, [Fabricante e Modelo](../evidencias/DEV-029A.2/dados-basicos/README.md) são opcionais em todos os tipos. A solicitação mostra [todos os campos técnicos do tipo](../evidencias/DEV-029A.2/campos-agrupados/README.md) com preenchimento opcional, inclusive os criados no [cadastro rápido](../evidencias/DEV-029A.2/cadastro-rapido/README.md). O pedido preserva valores e versão por item. O comercial consulta a linha original ao elaborar ou revisar a proposta. A capacidade informada permanece separada da faixa de serviço pedida. Ver [testes e evidências](../evidencias/DEV-029A.2/README.md).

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
| DEV-036 | Portal multiusuário | 023/034/035, G05 | Acesso por contato, correção de e-mail com preservação de escopo, bloqueio manual, envio do acesso por canal, retenção, filtros, recuperação, avisos e ZIP privado. RF-13 e AC01–28 |
| DEV-037 | Download em lote | 036/007 | ZIP privado; revalidar autorização e situação no momento da entrega; arquivos mistos/cancelados não vazam; CT-02/23 |
| DEV-038 | Consulta de vencimentos | 018/034/035, G05 | Prazos independentes por serviço; registro tardio e cancelamento tratados; sem dashboard avançado ou notificações; CA-11 |
| DEV-039 | Visão geral e auditoria administrativa | 028/031/035 | Indicadores acionáveis por perfil, acesso restrito ao histórico; sem registros privados em logs; RF-15/16 |
| DEV-040 | Revisão funcional e visual transversal | 036–039 | Conferir inventário de telas, regras RF/RN, estados de interface, paginação, N+1, responsividade e acessibilidade; UX-01–17 |

### F09 — Homologação e implantação

**DEV-006 e DEV-044 · 26/12/2026.** [Primeira empresa](../operacao/primeiro-deploy.md) com [titular direto e senha temporária](../evidencias/Primeiro-acesso/README.md), [checklist e modelos opcionais](../evidencias/Configuracao-inicial/README.md). Permanecem pendentes a verificação da infraestrutura do piloto e o ensaio em base vazia.

| ID | Tarefa | Depende de | Aceite verificável / referência |
|---|---|---|---|
| DEV-041 | Regressão de segurança e integridade | 040 | Executar CA-01–13 e CT-01–26, testar IDs, downloads, jobs, concorrência e restrições em MySQL; registrar resultados reais |
| DEV-042 | Performance e operação de staging | 040 | Medir listas com dados representativos fictícios; corrigir consultas, configurar workers/TLS/logs; backup externo e restauração íntegra comprovada |
| DEV-043 | Homologação técnica e funcional SEND | 041/042, G03–G07 | Responsável técnico e usuários-chave validam modelos, assinatura, autorização, campos, QR, acesso e processos; registrar aceite e pendências |
| DEV-044 | Preparação de implantação | 043, G07 | Confirmar domínio, licenciamento, contadores iniciais, dados a importar, plano de rollback e suporte; ambiente de produção autorizado e validado para PHP 8.5.x em CLI/FPM/workers, extensões, Composer e dependências do renderizador PDF |
| DEV-045 | Implantação piloto e verificação pós-release | 044 | Backup pré-migration, release com lockfiles/build, workers reiniciados, smoke tests autorizados e monitoramento; sem testes destrutivos em produção |

### Instalações e localização · revisão de 26/12/2026

| ID | Tarefa | Depende de | Aceite verificável / referência |
|---|---|---|---|
| DEV-046 | Tipo livre, nome e endereço opcional | 009 | RN-INS, CT-INS-01–03 |
| DEV-047 | Complemento pesquisável e preservação de setores antigos | 046/011 | RN-SET, CT-SET-01–03, CT-SEC-01 |
| DEV-048 | Histórico e movimentações | 047 | RN-MOV, CT-MOV-01–04 |
| DEV-049 | Locais de execução da OS | 046/027 | RN-LOC-001/002, CT-LOC-01/02 |
| DEV-050 | Snapshots e localização documental | 047/048/049/021 | RN-LOC-003/004, CT-CER-01–04, CT-LEG-01, CT-POR-01 |

A sequência [DEV-046–050](../evidencias/DEV-046-050/README.md) foi implementada localmente, preservando DEV-026/027 e as evoluções existentes. O [portal multiusuário](../modulos/portal/SEND-PRD-Portal-do-Cliente-Multiusuario-v1.0.md) substitui o escopo anterior da DEV-036. Modelos de referência já disponibilizados no Google Drive da SEND, inclusive nas planilhas de calibração. O desenvolvimento dos modelos nativos acreditado e não acreditado pode utilizar essas referências enquanto PV-04/G04 aguardam exclusivamente validação e homologação para uso oficial.

## 5. Definição de pronto (DoD)

Um ticket só pode ser marcado concluído quando:

1. Critério de aceite verificável atendido e regra de negócio referenciada.
2. Migrations revisadas, restrições e índices coerentes; sem apagar dados ou reescrever históricos.
3. Policies e isolamento tenant/cliente implementados no servidor; testes positivos e negativos relevantes, inclusive manipulação de IDs. Jobs e downloads usam contexto explícito.
4. UI segue mapa de telas: listas limpas, formulários sob demanda, endereços dentro de cliente, ações contextualizadas, feedback real e responsividade. Não esconder lentidão com loader; medir e corrigir causa. Verificar [saída de formulários e diálogos do navegador](../ux/Mapa_Telas_Navegacao_MVP.md#padronização-global-de-alertas-e-feedback-visual) em cada tela nova ou alterada, inclusive Cancelar com e sem alterações e descarte sem aviso duplicado.
5. Testes relevantes executados, Pint/lint e build quando aplicável. Registrar comandos, resultado e limitações; MySQL para FKs/concorrência, não só SQLite.
6. Auditoria quando aplicável, documentação atualizada e alterações revisadas. Sem dependência adicional não justificada ou segredo no Git.
7. Pendências de homologação explicitadas; não marcar uma funcionalidade técnica como validada pela SEND apenas porque passou testes.
8. Atualizar o [estado atual](estado-atual.md), as [pendências](pendencias.md) e as evidências afetadas. Manter rastreáveis os critérios ainda não atendidos, as verificações anteriores e os limites do ambiente.
9. Para módulos e funcionalidades empresariais novos ou alterados, concluir a verificação de permissões abaixo.

### Verificação de permissões antes da entrega

- [ ] Identificar as ações protegidas e registrar as permissões reutilizadas ou criadas conforme a [arquitetura, seção 7.2](../engenharia/Arquitetura_Laravel_MVP.md#72-permissões-de-novos-módulos-e-funcionalidades).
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
| DEV-029A — Solicitação do Cliente, CA-01/03 | F06 | CT-01/03 e UX-16. Atendimento sem preços, precificação comercial autorizada, isolamento e conversão única. |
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

## 9. Limites do escopo

A [impressão individual de etiqueta de calibração](../modulos/certificados/etiqueta-de-calibracao.md) está disponível para prova de bancada nos dois modelos nativos de manômetro. O uso oficial depende de homologação.

Continuam fora: cálculos metrológicos, gestão centralizada dos padrões, editor visual, modelos nativos além dos dois de manômetro, acesso por unidade, offline, dashboard avançado de vencimentos, notificações automáticas de vencimento, gestão fiscal, cobrança SaaS, etiquetas automatizadas e migração em massa não aprovada.
