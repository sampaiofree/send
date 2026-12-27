# Revisão visual por perfil · 23/12/2026

O objetivo foi verificar se uma pessoa consegue identificar onde está, o que pode fazer e o que acontece ao acionar um botão. A execução e a revisão de experiência ocorreram em duas rodadas, com uma conferência final dos percursos e das evidências. Os ajustes desta entrega se limitam a 15 views Blade e três folhas de estilo em `resources`.

## Três percursos

| Perfil simulado | O que conferir | Capturas |
| --- | --- | --- |
| Atendimento | Identificar a solicitação em rascunho, escolher o equipamento e saber o que muda ao encaminhar ao Comercial. | [Computador](atendimento-pedido-fluxo-1366.png) · [Tablet em tema escuro](atendimento-pedido-fluxo-820.png) · [Celular](atendimento-pedido-fluxo-390.png) |
| Comercial | Distinguir a proposta em elaboração da emitida. Identificar o que fazer quando o cliente recusa a proposta. | [Fluxo](comercial-rascunho-fluxo-1366.png) · [Itens](comercial-rascunho-itens-390.png) · [Recusa](etapa-recusada-390.png) |
| Laboratório | Reconhecer uma OS liberada, localizar o plano, ler a quantidade e iniciar o registro do serviço realizado. | [Visão geral](laboratorio-inicio-1366.png) · [OS no celular](laboratorio-liberada-os-390.png) · [Execução](laboratorio-liberada-execucao-1366.png) |

No item da ficha, **Por tipo** revela **Tipo de equipamento** antes do serviço. A orientação aparece na [inclusão](inicial-390.png). Na edição de proposta vinculada, **Aplicar** retorna ao formulário e **Salvar alterações** grava a proposta. Veja o [seletor](equipamentos-type-390.png) e as [instruções e observações](proposta-observacoes-390.png).

![Plano liberado no perfil Laboratório](laboratorio-liberada-execucao-1366.png)

## Ajustes e verificações

- **Orientação.** A Visão geral identifica as pendências e as filas correspondentes. A ficha distingue a etapa atual, a conclusão e o que o perfil pode consultar. As ações de documentos indicam o que será aberto. [Atendimento concluído](etapa-concluida-390.png).
- **Leitura.** O plano liberado separa os serviços, as instruções e a quantidade. As datas usam dia, mês e ano. A execução reforça que registrar uma diferença não autoriza o serviço extra.
- **Celular e teclado.** Fundo opaco nas ações fixas, foco visível, áreas de toque maiores e quebras de texto. As [abas de conferência](tecnico-conferencia-390.png) ficam em duas colunas. Em 320 e 390 px foram testadas as quatro abas, a navegação por seta e a indicação de rolagem em [Equipe](gestao-users-390.png) e [Auditoria](gestao-audit-390.png).
- **Certificados e portal.** A importação orienta sobre número, QR Code e PDF. No [portal do cliente](portal-documentos-390.png), links, seleção do lote, serviço, emissão e próxima intervenção têm identificação visual própria.

## Cobertura da revisão

O inventário inicial reuniu 121 views Blade, sendo 90 do Filament, 14 do portal, quatro de acesso, erro, consulta pública e boas-vindas, duas de e-mail e 11 de PDF. Os modelos documentais e de e-mail foram inspecionados sem edição. Duas parciais de proposta em PDF surgiram em trabalho paralelo e tiveram apenas leitura de código.

| Contexto | Cenários | Exemplos de estados ou telas |
| --- | ---: | --- |
| Atendimento | 16 | Fila, cliente, equipamento, especificações, pedido, itens, custódia, histórico e encaminhamento |
| Comercial | 23 | Recebimento da demanda, proposta nova, rascunho, prévia, emissão, aceite e OS |
| Laboratório | 16 | OS liberada, recebimento, execução, documentos e filas de certificados |
| Decisão e andamento da OS | 15 | Resposta, vencimento, recusa, revisão, planejamento, comparação, encerramento e conclusão |
| Gestão | 13 | Cadastros, empresa, equipe, perfis, convites, autorizações, integrações e auditoria |
| Responsabilidades técnicas adicionais | 6 | Elaboração, conferência, aprovação e publicação |
| Portal e consulta pública | 11 | Acesso, conta, equipamentos, documentos, lote, histórico e consulta de revisão |
| Acesso e administração da plataforma | 6 | Entradas, ativação, empresas e histórico |
| Navegação anterior, outros cadastros e demonstração | 21 | Solicitações, propostas, OS, formulários, listagens e estados da interface |
| **Total** | **127** | **254 renderizações em 390 e 1366 px** |

Os cenários incluem abas, perfis e estados diferentes da mesma página. As respostas HTML foram geradas por testes Laravel com dados fictícios no MySQL de testes e renderizadas no Chrome com os recursos locais. A simulação reutilizou respostas Livewire para tabelas e ações, sem notificações novas ou anexos. Foram verificadas a largura da página e as falhas de JavaScript nas duas larguras, com inspeção visual de amostras. Não houve rolagem horizontal da página nem exceções de JavaScript nas 254 renderizações finais. Tabelas podem ter rolagem própria. Cinco cenários também foram renderizados a 820 px em tema escuro.

O Comercial reproduz as permissões do perfil padrão. Laboratório corresponde ao perfil Técnico. Atendimento é uma composição de teste com consulta e gestão de solicitações, clientes, equipamentos e registro de custódia. Conferência, aprovação e publicação foram simuladas à parte, com as autorizações aplicáveis. Não houve criação de perfis de produção, mudança de permissões, categorias, regras de negócio ou documentos por esta revisão.

Referências de escopo no [BRD](../../produto/BRD_2.md) e na [DEV-ATD](../../modulos/atendimento/SEND-PRD-Atendimento-Centralizado-v1.0.md) incluem RN-ACL-001/003, RN-PRO-002/005, RN-CER-007 a 009, RN-POR-002/004, CA-ATD-02/03/12/17 e UX-16. As capturas não comprovam isoladamente todas as combinações de permissões, transições ou critérios de aceitação.

## Verificações locais

- `npm run build` e nova compilação Vite em pasta temporária concluídos. A compilação Blade seguida de análise de sintaxe com `token_get_all` cobriu as 123 views disponíveis ao final. `git diff --check` passou nos arquivos revisados.
- Em PHP 8.5.1 e MySQL 8.4 de testes, o recorte de 49 testes PHPUnit abrangeu Filament, Comercial, Execução, Certificados, Portal e Administração. 47 passaram na primeira execução com 512 MB. Dois foram interrompidos por alteração de tabelas durante a transação. A repetição dos dois passou com 59 asserções.
- Passaram também a troca de tema nos dois painéis, o descarte em navegação lenta e a inclusão de item sem equipamento. Na rodada de interações com Chrome, três testes de itens e proposta passaram com 153 asserções. A inclusão foi repetida após o ajuste de texto e passou com 39 asserções.
- A primeira tentativa conjunta atingiu o limite de memória de 128 MB. Durante as repetições houve mudanças paralelas na classificação e no preço dos itens e erros transitórios na montagem de formulários e na revisão da proposta. Os testes afetados foram reexecutados. Os resultados são de execuções separadas, sem homologação da alteração comercial paralela nem execução integral de toda a suíte do projeto.

## Validação com a SEND

Sem indicar o botão, pedir a uma pessoa do Atendimento que inclua um serviço por tipo, a uma do Comercial que aplique e grave uma alteração e a uma do Laboratório que encontre o próximo serviço liberado. Observar se cada pessoa identifica a etapa, o responsável seguinte e o momento em que os dados ficam gravados. Registrar dúvidas e cliques em falso. Essa avaliação humana continua pendente.

O seletor **Item previsto na OS** e o aviso de encerramento ainda podem mostrar **20.000** para vinte unidades. Os textos vêm prontos do servidor. A [pendência](../../planejamento/pendencias.md) indica onde tratar essa apresentação.
