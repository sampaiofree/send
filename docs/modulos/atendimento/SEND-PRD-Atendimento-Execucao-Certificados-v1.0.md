# SEND | Centralização do Atendimento, Execução e Certificados

[Módulos](../README.md) · [Estado atual](../../planejamento/estado-atual.md) · [Evidências locais](../../evidencias/Atendimento-documentos/README.md) · [Pendências](../../planejamento/pendencias.md)

**PRD v1.0 · 24/12/2026 · D01–D10 aprovadas pelo responsável do produto.** Esta decisão substitui o envio combinado e a elaboração antecipada previstos nas seções 9 e 10 e nos critérios AC25–AC29 de [Execução de serviços](../operacao/SEND-PRD-Execucao-de-Servicos-v1.0.md). Complementa [Atendimento centralizado](SEND-PRD-Atendimento-Centralizado-v1.0.md), RF-06 a RF-12 e RN-ACL-001/003. As decisões de homologação sobre modelos, assinaturas e cálculos permanecem abertas.

## Objetivo e jornada

O técnico conclui uma ocorrência da OS liberada. Cada serviço executado que exige documento passa a integrar a fila de seu atendimento e a central global, mesmo com outros trabalhos em andamento. Um elaborador autorizado inicia o documento explicitamente. A OS mantém os controles de encerramento por obrigação, divergência e custódia. A aprovação ou publicação de um documento independe dos outros quando não há impedimento aplicável.

Exemplo com três serviços na mesma OS. O técnico termina uma calibração e uma manutenção dispensada de documento. Uma segunda calibração continua aberta. A fila mostra uma ocorrência a elaborar. Ao iniciar a elaboração, o contador de pendentes diminui em um. O serviço continua concluído durante a elaboração, a conferência e uma eventual devolução.

## Navegação e telas

Manter empresa, atendimento e área selecionada nas páginas dedicadas abertas pela ficha. Preservar a central global para operações entre atendimentos e as entradas legadas onde a navegação centralizada não está habilitada. O editor tem a mesma identidade documental em todas as entradas. A URL de origem apenas orienta a navegação.

**Entrada pela central · CA01 e CA09.** Em A elaborar, Não publicados, Todos os certificados e Publicados, abrir o documento interno diretamente no editor de **Certificados e laudos** do Atendimento vinculado. O atalho de Publicados aponta para a revisão vigente. A empresa precisa ter a navegação centralizada ativa e a pessoa precisa poder consultar a OS e a ficha. Nos demais casos, manter a página independente com as permissões do documento. O acervo importado conserva sua consulta própria. Na demonstração Atlas, ocultar OS diretas na lista de atendimentos preserva o acesso à ficha pela fila. A resolução do vínculo usa a ocorrência da execução, inclusive nas fichas antigas.

**Retorno.** Quem entrou pela fila usa **Voltar à fila**. Quem entrou pelas demais listas volta à lista de origem. Preservar pesquisa, filtros e página, inclusive ao consultar revisões ou editar especificações. Se a página deixou de existir, mostrar a última disponível. Quem entrou pela ficha continua voltando à aba de origem.

```text
Atendimento #123
  Equipamentos e serviços → Equipamentos → Editar equipamento → Especificações técnicas
  Execução → Tabela de serviços → Ficha individual
  Certificados e laudos → Lista por situação → Editor → Revisões
  Documentos → Acervo e atalhos
  Histórico → Eventos
```

A [tabela de execução](../../evidencias/Execucao-tabela/README.md) mostra uma linha por unidade disponível ou ocorrência registrada. Serviço, equipamento, status, responsável e ação ficam visíveis sem expandir grupos. A elaboração continua em Certificados e laudos.

**Ficha de execução**

```text
Calibração · MAN-01                         Voltar ao atendimento
Informações | Visualizar
Data real · Responsável · Local · Classificação
Registro técnico · Medições · Evidências · Próxima intervenção
                                     Salvar rascunho   Concluir serviço
```

**Área documental**

```text
Certificados e laudos
Todos (3)   A elaborar (1)   Em elaboração (1)   Publicados (1)
Pesquisar equipamento, serviço ou número
MAN-01   Calibração   A elaborar                    Elaborar certificado
MAN-02   Calibração   Rascunho · Ana                Continuar edição   Visualizar
MAN-03   Calibração   Publicado · CERT-123          Visualizar certificado   Visualizar PDF
```

### Editor por serviço · CER-01 e CER-02

O botão principal da linha identifica a ação permitida para a pessoa e a revisão. A elaboração só começa por comando explícito. O responsável pode continuar a edição, os demais usuários autorizados podem consultar o documento ou executar a etapa permitida. Quando existe uma versão publicada e outra em elaboração, **PDF vigente** identifica a revisão publicada separadamente.

O menu lateral do editor identifica o atendimento autorizado, o serviço, o equipamento e a revisão. **Dados gerais** reúne identificação, pendências, observações e datas. Nos modelos nativos, **Procedimento**, **Padrões** e **Resultados** compartilham o mesmo formulário. Na importação, **PDF externo** reúne a identificação, as instruções e o original preservado. **Revisões e histórico** fica no mesmo menu.

Em rascunhos nativos, **Visualizar** mostra a revisão salva em HTML na própria página. A folha A4 se ajusta à largura disponível, com **Ampliar** e **Ajustar à largura**. Com alterações pendentes, o editor orienta a salvar antes de exibir a prévia. **Enviar para conferência** gera o PDF candidato. A conferência e a aprovação usam esse arquivo. **Prévia PDF** mostra o original importado apto e **Visualizar PDF** abre o arquivo preservado da revisão selecionada.

Alternar entre as seções do editor mantém as alterações. A saída para a ficha, para a fila ou para outro documento exige confirmação quando há dados pendentes. A lateral dá acesso à área de origem do atendimento, e o botão do formulário preserva o retorno à lista de origem. Ver [teste do editor](../../evidencias/Atendimento-documentos/editor-por-servico.md).

## Decisões e regras de negócio

| ID | Regra aprovada | Comportamento verificável |
|---|---|---|
| D01 | Separar o registro técnico do documento | Identificação, datas, técnico, localização, classificação, procedimentos, condições, padrões, medições, resultados, evidências e prazo pertencem ao trabalho realizado. Reutilizar os dados registrados e a versão técnica. Modelo, textos documentais, emissão, importação de PDF, prévia documental e envio ficam no editor. Visualizar na execução mostra o resumo técnico. |
| D02 | Permitir complemento controlado | Para concluir uma execução em curso exigir os dados operacionais aplicáveis, incluindo equipamento quando obrigatório, data efetiva, término e classificação para documento. Validar os valores preenchidos. Permitir lacunas técnicas que não impeçam registrar o serviço. Exigir completude aplicável para avançar na conferência. |
| D03 | Uma lista por atendimento | Uma ocorrência por linha, busca e contadores por situação da revisão em trabalho. Distinguir a elaborar, elaboração, devolução, conferência, aprovação, aprovado, publicado e cancelado. Manter PDF vigente acessível durante revisão. Pendências de configuração ficam visíveis, com motivo e elaboração bloqueada. |
| D04 | Criar sob demanda | Concluir nunca cria revisão, número, PDF, QR ou envio, mesmo com ambos os perfis. O comando Elaborar cria o rascunho inicial, sem reservar número. Impedir duplicidade por ocorrência. Respeitar a identificação formal da importação e a política vigente de reserva. |
| D05 | Responsabilidade individual | O elaborador inicial assume o rascunho. Pode devolver à fila. Outro habilitado pode assumir um rascunho livre. Supervisão transfere para membro habilitado da mesma empresa. Consultar ou abrir não altera autoria. Trocar responsável invalida edições antigas, inclusive após reassumir. |
| D06 | Corrigir sem perder autoria | O responsável documental corrige o rascunho ou pede correção técnica motivada. Sinalizar a pendência ao técnico. O executor autorizado registra nova versão justificada e preserva as anteriores. Atualizar o rascunho inicial em edição sem perder campos complementares. Bloquear o envio com pendência ou referência técnica desatualizada. Documento devolvido exige reabertura. Após publicação, aplicar revisão formal. Repetir trabalho físico gera outra ocorrência vinculada. |
| D07 | Certificados e laudos | Manter área própria imediatamente após Execução, sujeita a acesso à OS e aos documentos. Indicar quantos serviços aguardam início documental. Usar o tipo aplicável do catálogo. |
| D08 | Acervo | Documentos concentra consulta e atalhos para propostas, OS, arquivos e documentos técnicos disponíveis. Não duplicar cadastros nem criar nova fila no acervo. |
| D09 | Cadastro permanente | Os mesmos campos técnicos aparecem na edição unificada em Cadastros e Atendimento e na complementação específica para execução e documento. Retornar à origem autorizada após salvar ou cancelar. Validar empresa, cliente, equipamento e vínculo. Preservar dados históricos e atualizar cópias de rascunho apenas pelo fluxo autorizado. |
| D10 | Entregar em quatro etapas | Centralizar navegação, separar a conclusão, organizar o trabalho documental e consolidar testes, permissões e documentação. |

## Estados e limites

- Uma ocorrência em curso, na fila, cancelada, interrompida ou não realizada fica fora da fila documental. Uma ocorrência realizada sem obrigação não gera pendência. Destinação final encerra a obrigação e mantém o histórico documental.
- O rascunho pode ficar sem responsável. A devolução do rascunho à fila muda a atribuição. A devolução pela conferência registra o motivo e exige correção documental. São operações distintas.
- Uma falha ao concluir conserva o trabalho anterior. Falha posterior de geração, envio ou publicação é tratada no documento, sem repetir a conclusão. A revisão publicada anterior continua vigente até substituição válida, salvo cancelamento independente.
- A correção técnica após a conclusão conserva autor e horários do serviço. Não alterar PDF, QR, hash, número ou conteúdo de revisão publicada. Preservar acervo importado, restrições de assinatura e segregação técnica. Os cálculos continuam externos.

## Matriz de acesso

| Operação | Controle no servidor |
|---|---|
| Consultar ficha e serviços | Empresa ativa, acesso ao atendimento e à OS vinculada |
| Executar, concluir, complementar | `executions.record`, responsável e estado compatível |
| Editar especificações do cadastro | `assets.manage`, equipamento autorizado e origem contextual compatível |
| Elaborar, assumir, devolver, solicitar correção | `certificates.draft` e estado da revisão. Editar e submeter exigem atribuição |
| Transferir | Nova `certificates.assign`, categoria Certificados. Consulta documental e transferência sem conceder elaboração ou aprovação |
| Conferir, aprovar, publicar, revisar e cancelar | Permissões distintas já existentes. Aplicar o critério da empresa por perfil ou por serviço, preservando o conteúdo exato e cada etapa |

Resolver permissões novamente no servidor. Preservar perfis personalizados e atuação restrita. Não propagar automaticamente a permissão nova. Isolar por empresa e cliente em consultas, vínculos compostos, documentos e arquivos privados.

## Persistência e concorrência

A revisão guarda o membro responsável e a versão de atribuição. Preservar o criador original. Inicializar a atribuição dos documentos internos em trabalho na migração. Atribuições e solicitações de correção ficam no histórico auditável. Vincular o pedido de correção à versão técnica observada. A nova versão substitui apenas a referência do rascunho inicial elegível. Verificar o estado e a versão sob bloqueio transacional. Manter as proteções de integridade e de nova tentativa na publicação.

## Aceite e entrega

| Etapa | Critérios e testes |
|---|---|
| 1 · Centralização | CA01. Abrir e voltar por Equipamentos, Execução, Certificados e laudos, Documentos e central. CA02. Negar origem incompatível e preservar a edição do cadastro fora do atendimento. |
| 2 · Execução | CA03. Técnico com e sem elaboração conclui sem criar documento. CA04. Faltando término ou dado operacional obrigatório, rejeitar. CA05. Apenas itens executados e com obrigação entram na fila pendente, inclusive antes de concluir toda a OS. |
| 3 · Certificados | CA06. Filtrar, pesquisar e abrir nativo ou importado, com tipo e dados herdados. CA07. Devolver, assumir, transferir e rejeitar edição obsoleta, membro inativo, sem permissão ou de outra empresa. CA08. Solicitar correção, bloquear envio, salvar versão motivada e conferir dados herdados e complementares. |
| 4 · Consolidação | CA09. Testar devolução, aprovação, publicação, revisão, PDF vigente, central e acervo. CA10. Conferir teclado, descarte de alterações, telas de 390, 820 e 1366 px e operação com perfis restritos. Conferir registros legados e permissões em homologação antes da implantação. |

[Resultados locais e limites](../../evidencias/Atendimento-documentos/README.md)
