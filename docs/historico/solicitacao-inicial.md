# DEV-029A · Escopo inicial do atendimento

> Registro das etapas anteriores. As datas, resultados e limites referem-se à época de cada entrega. Consulte o [estado atual](../planejamento/estado-atual.md) antes de planejar trabalho.

#### DEV-029A — Solicitação do Cliente

**Implementada localmente em 19/12/2026, aguardando homologação do desenvolvedor.** A autorização expressa de início da DEV-029A permitiu integrar as entregas existentes da DEV-029, DEV-030 e DEV-031. A ordem do backlog representa a jornada do atendimento. As evidências e decisões de homologação anteriores permanecem inalteradas. Ver [roteiro e evidências da DEV-029A](../evidencias/DEV-029A/README.md).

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

A criação direta de propostas continua independente. [Recebimento na solicitação](../modulos/operacao/SEND-recebimento-na-solicitacao.txt) atualiza DEV-017/029A/031. Validar entregas parciais, devolução antes ou depois do aceite, cancelamento, recusa, vencimento, simultaneidade, sigilo e encerramento com equipamento fora do escopo. A análise crítica permanece externa. A solicitação não autoriza execução, não gera OS e não reserva numeração oficial de propostas, OS ou certificados. Preservar o texto opcional `work_orders.customer_request` e os registros existentes, sem migração automática.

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
