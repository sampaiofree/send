# Revisão visual e edição no resumo do atendimento

27/12/2026 · Verificação local · CA-ATD-03 · RN-CLI-001 · RN-LOC-001 · UX-16

O [inventário por tela](inventario.md) reúne 116 avaliações, incluindo 50 rotas dos painéis Filament. A revisão de código abrangeu também abas, componentes, portal e consulta pública. As verificações no navegador se concentraram nos fluxos modificados. Todos os exemplos nas capturas são fictícios.

## Edição no resumo

[Resumo em 1366 px](pedido-1366.png) · [Resumo em 390 px](pedido-390.png)

| Onde | Como editar |
|---|---|
| Informações do atendimento | **Editar** abre o painel pela direita. O cliente permanece fixo. A gravação usa o editor da etapa atual. |
| Observações gerais | **Editar** abre o mesmo painel com o cursor no texto. O atalho aparece até quando a solicitação em rascunho está sem observações. Após o encaminhamento, o texto registrado continua disponível para consulta. |
| Serviços | **Editar serviços** abre a aba Serviços. Na linha, escolher **Ações → Editar**. Se ainda não houver itens, usar **Gerenciar serviços → Adicionar serviço**. Em consulta, **Ver serviços** abre a lista. |

[Painel em 1366 px](informacoes-1366.png) · [820 px](informacoes-820.png) · [390 px](informacoes-390.png) · [Retorno à proposta](solicitante-390.png)

O rodapé mantém Cancelar e a ação de salvar. Com mudanças pendentes, Escape, fechar e Cancelar abrem a confirmação compartilhada de descarte. A chamada pela proposta mantém o retorno a **Proposta → Informações**. Em propostas emitidas, o editor mantém o aviso e a confirmação de revisão aplicável. O painel comercial só recebe os campos de solicitante, instalação e modalidade previstos no editor existente.

## Decisões visuais

| Tela | Antes | Resultado e motivo |
|---|---|---|
| Adicionar ou editar serviço | [Opções desencontradas](antes-inicial-390.png) | [Empilhadas no celular](inicial-390.png) e [três colunas no painel amplo](inicial-820.png). A mesma escolha usa o mesmo ícone na solicitação, proposta e OS. |
| Novo cliente | [Tipo de pessoa](antes-cliente-390.png) | [Duas áreas iguais](cliente-390.png) com ícones acima das legendas no celular. [Tema escuro](cliente-390-escuro.png). |
| Recebimento com escolha de origem | [Origem](antes-recebimento-390.png) | [Documento e prancheta](recebimento-390.png) diferenciam solicitação e OS. [Tema escuro](recebimento-390-escuro.png). |
| Resposta da proposta | Botões de larguras diferentes | [Aprovada e Recusada](resposta-390.png) ocupam espaço equivalente. Mantidas as cores de decisão e opções permitidas. |
| Equipe e permissões | [Convites isolado](antes-perfil-390.png) | [Abas em duas colunas](perfil-390.png) no celular, com destaque da seleção. |
| Comunicações | [Ação ao lado do título](antes-modelos-390.png) | [Editar abaixo do texto](modelos-390.png) quando o espaço é reduzido. |
| Atendimentos | Cliente e dados secundários com peso semelhante | Nome do cliente em destaque, números tabulares e menor ênfase na atualização. Mantido o alinhamento da quantidade com o cabeçalho. |
| Certificados | Duas ações com o mesmo sinal de adição | Ícone de envio para importação e sinal de adição para elaboração. Larguras iguais no celular quando ambas estão disponíveis. |

Mantivemos a escolha de preço como ação imediata. Um cartão selecionado sugeriria uma preferência persistente. Também foram preservados os cabeçalhos das tabelas operacionais. A tabela de serviços já alinha preços e quantidades, e a tabela de execução se adapta a linhas empilhadas em telas estreitas. As demais sugestões do inventário ficam registradas para avaliação futura. A rodada não modificou o portal, os modelos de documentos, a impressão ou as folhas de proposta e OS.

## Acesso e validação

Os controles reutilizam as autorizações da etapa e do perfil ativo. A solicitação depende de `customer_requests.view` e `customer_requests.manage` em **Solicitações**. A proposta usa `proposals.manage` em **Propostas comerciais**, com as políticas de edição e revisão. Para itens da OS, continua valendo a política de planejamento da ordem. O cadastro rápido mantém `customers.manage` em **Cadastros**. Os ajustes de aparência não criam permissões, campos de banco ou transições de etapa.

### Verificação local em 27/12/2026

- PHP 8.5.1 e MySQL de testes. Os testes selecionados do PHPUnit passaram após reexecuções. Os cenários incluem edição e consulta, restrições por perfil, observações vazias e preenchidas, retorno à proposta e confirmação antes de alterar uma proposta emitida. Duas execuções concorrentes disputaram um registro de permissão durante a preparação dos testes. A repetição isolada dos dois casos afetados passou com 72 asserções.
- Chrome com dados fictícios em 1366, 820 e 390 px. Foram verificados o foco nas observações, o cancelamento com e sem alterações, Escape, a continuação da edição, o descarte e o salvamento. A verificação de navegação lenta passou usando a descrição do serviço como campo editável, pois a TAG pertence ao equipamento. Os seletores de cliente e recebimento também foram conferidos no tema escuro.
- Passaram `composer validate`, `composer check-platform-reqs --lock`, `vendor/bin/pint --test` nos arquivos PHP revisados, `node --check` nos roteiros alterados, `git diff --check` nos caminhos revisados e `npm run build`.

A homologação com os perfis da SEND continua [pendente](../../planejamento/homologacao.md). A verificação usou registros de teste, sem consultar ou modificar o atendimento real de número 2.
