# DEV-014 — Ordem de serviço direta e revisão 00

Implementação local de RF-06, OS-01 e OS-03, com foco em RN-OS-001 a RN-OS-005, preservação prevista em RN-OS-006 a RN-OS-010, RN-NUM, RN-ACL, RN-AUD, CA-01, CA-03 e CT-04. Aguardando homologação.

## Conferência visual

Capturas reais do Chrome local com dados fictícios e conta temporária desativada após a sessão. As páginas mantiveram a largura do viewport em ambas as resoluções. Foram verificados o foco com Tab, o aviso de saída com alterações pendentes, a inclusão de item, a validação da data e a confirmação pelo celular.

| Etapa | Desktop 1440 × 1000 | Celular 390 × 844 |
|---|---|---|
| Ordens de serviço | [Lista](desktop-lista.png) | [Lista](mobile-lista.png) |
| Seleção do cliente | [Preenchimento automático](desktop-preenchimento.png) | [Preenchimento automático](mobile-preenchimento.png) |
| Cadastros na OS | [Atalhos](desktop-atalhos.png) | [Atalhos](mobile-atalhos.png) |
| Cliente básico | [Novo cliente](desktop-novo-cliente.png) | [Novo cliente](mobile-novo-cliente.png) |
| Solicitante | [Novo contato](desktop-novo-contato.png) | [Novo contato](mobile-novo-contato.png) |
| Endereço ou instalação | [Novo endereço](desktop-novo-endereco.png) | [Novo endereço](mobile-novo-endereco.png) |
| Catálogo | [Novo serviço](desktop-novo-servico.png) | [Novo serviço](mobile-novo-servico.png) |
| Serviço e local do item | [Seleção](desktop-atalhos-item.png) | [Seleção](mobile-atalhos-item.png) |
| Descarte do cadastro | [Confirmação](desktop-descartar-cadastro.png) | [Confirmação](mobile-descartar-cadastro.png) |
| Dados do rascunho | [Formulário](desktop-formulario.png) | [Formulário](mobile-formulario.png) |
| Planejamento por tipo | [Por quantidade](desktop-quantidade.png) | [Por quantidade](mobile-quantidade.png) |
| Equipamentos do cliente | [Seleção múltipla](desktop-selecao.png) | [Seleção múltipla](mobile-selecao.png) |
| Cadastro na OS | [Painel lateral](desktop-novo-equipamento.png) | [Painel lateral](mobile-novo-equipamento.png) |
| Conferência | [Rascunho](desktop-rascunho.png) | [Rascunho](mobile-rascunho.png) |
| Horário futuro recusado | [Erro no campo](desktop-validacao.png) | [Erro no campo](mobile-validacao.png) |
| Confirmação | [Autorização](desktop-liberacao.png) | [Autorização](mobile-liberacao.png) |
| Consulta da revisão 00 | [OS liberada](desktop-revisao.png) | [Dados](mobile-revisao.png) e [itens e autorização](mobile-autorizacao.png) |

O pedido fictício PED-DEMO-142 recebeu o número DEMO-OS-00300. O lote continha 20 manômetros planejados para laboratório e um instrumento identificado para inspeção em campo. O segundo exemplo PED-DEMO-143 ilustra o modal preenchido antes da confirmação.

### Ajuste de homologação — equipamentos na OS

A nova interface substitui o seletor anterior de planejamento, registrado nas [capturas iniciais de desktop](desktop-itens.png) e [celular](mobile-itens.png). No Chrome, foram mantidos 20 manômetros por quantidade e o MP-101 já selecionado. Foi cadastrado outro equipamento pelo painel e verificada sua inclusão na seleção. A busca por TAG, a gravação de três linhas independentes e a reabertura do rascunho também foram verificadas.

RN-OS-003/004 e RN-ATV-001–003. O cadastro requer acesso ao rascunho e permissão `assets.manage`. O cliente vem da OS, o serviço restringe os tipos e o fluxo reaproveita a verificação de coincidências e a auditoria de `SaveAsset`. O equipamento permanece no cadastro do cliente se o usuário abandonar a OS. O cadastro não registra recebimento ou liberação.

### Ajuste de homologação — cadastros na OS

RF-02, RF-04, RF-06, RN-CLI-001–004, RN-SRV-001–006 e RN-OS-003/004. Os atalhos reutilizam as ações de origem com suas permissões, validações e auditoria. A identificação básica do cliente, o contato e a instalação exigem `customers.manage`. O cadastro do serviço exige `services.manage`. O sistema revalida a permissão de criar ou editar a OS e a situação do rascunho antes de gravar. A nova instalação não substitui o endereço principal do cliente.

No Chrome local, o cadastro do Estaleiro Horizonte (Demo), do contato e da Unidade Santos preservou a justificativa já preenchida. A criação do serviço com um único tipo compatível preencheu Laboratório e Manômetro. A reabertura da OS confirmou Unidade Santos como local geral e Galpão de testes como local do item. O fechamento sem alterações foi direto. Com alterações, Cancelar, Escape e o botão de fechar solicitaram confirmação. Continuar editando preservou o conteúdo. Descartar o cadastro manteve o rascunho e o contato anterior.

### Reutilização em outros formulários

Os cinco atalhos usam o mesmo [componente compartilhado](../../../app/Filament/Support/RegistrationActions.php). O [guia para desenvolvedores](../../engenharia/Cadastros_Rapidos_Filament.md) explica como conectar cada campo e como autorizar o formulário de origem. Um formulário de teste sem acesso a OS verificou os cinco cadastros, com nomes de campo próprios, dois contatos selecionados e um equipamento sem serviço. A OS continua exigindo serviço para esse cadastro. Outro teste confirmou a recusa quando o ator podia criar o serviço, mas não tinha autorização no formulário de origem.

## Ajuda contextual no planejamento da OS

Em 24/12/2026, o teste de abertura e liberação da OS confirmou no Chrome os textos e o fechamento das dicas de **Pedido do cliente** e **Referência da solicitação**. O cenário passou com 170 asserções e verificou os ícones por mouse a 1.366 px, teclado a 820 px e toque a 390 px. Pint e build também passaram.

## Roteiro para homologação

1. No ambiente local de demonstração, entrar no Atlas e abrir Operacional → Ordens de serviço. O comando `php artisan send:preview --work-orders` habilita as permissões no papel de demonstração do Atlas já preparado.
2. Criar uma OS com cliente e justificativa fictícios. Conferir se responsável, contato solicitante e endereço recebem a primeira opção disponível em cada lista. Trocar o cliente e verificar se as seleções são atualizadas e os campos sem opções ficam vazios. As escolhas manuais devem permanecer ao reabrir o rascunho. Salvar sem itens e conferir a situação Rascunho, sem número. A tela informa as pendências e o rascunho não autoriza execução.
3. Editar, informar responsável e escopo, adicionar uma quantidade por tipo e um equipamento do cliente. Conferir modalidades e locais, remover um item e salvar. Serviço sem exigência de equipamento admite quantidade fracionária de até três casas.
4. Conferir o planejamento salvo. Na ação Liberar OS, registrar quem autorizou, meio, horário local e referência fictícia. Uma data futura deve ser recusada sem consumir número. A confirmação válida fixa o número e a revisão 00.
5. Reabrir a OS. Conferir o histórico preservado e a ausência de ações de edição e liberação. Pesquisar pelo número, cliente ou pedido e experimentar os filtros de período, responsável e situação.

## Validação executada

| Verificação | Resultado |
|---|---|
| Plataforma local | PHP CLI 8.5.1, extensões inspecionadas, `composer validate --strict` e `composer check-platform-reqs --lock` aprovados |
| Antes da DEV-014 | 155 testes e 1.507 asserções aprovados, incluindo a configuração simplificada da DEV-013 |
| MySQL 8.4 | Migrations incrementais 000022 e 000023 aplicadas em desenvolvimento e testes |
| Concorrência real | Quatro processos, quatro conexões, três OS distintas. Duas tentativas sobre a mesma OS retornaram o mesmo número. Três autorizações, três números atribuídos e três revisões liberadas |
| Falha após atribuição | A transação reverteu autorização, sequência, número, mudanças nos itens e auditoria. A OS continuou em rascunho |
| Segurança e integridade | Permissões independentes, URLs entre empresas, FK de cliente, incompatibilidade, responsável externo, data inválida, linha de outra OS, edição concorrente, chave abandonada e proteção do histórico |
| Suíte após a extração dos cadastros compartilhados | `PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" PDF_TEST_REDIS=true php artisan test` aprovou 179 testes e 1.927 asserções no ambiente local compartilhado |
| Testes de interface | Os sete testes Livewire da OS, os dois de reutilização e o teste de ações do catálogo rodam em processos separados. A execução final usou o limite padrão de 128 MB do PHP. |
| Estilo e frontend | `vendor/bin/pint --test` e `npm run build` aprovados |

O teste concorrente mantém os registros fictícios em um tenant desativado no banco isolado. Quatro asserções de clientes foram ajustadas para contar os registros da própria empresa, permitindo repetir a suíte com esses dados preservados.

## Limites

Somente testes e demonstração local autorizada. G02/PV-09 continuam pendentes para a numeração real da SEND. G03 permanece pendente para as regras operacionais e técnicas definitivas. A autorização registrada cobre o escopo da revisão inicial. Não concede competência técnica nem implementa execução. Propostas, recebimento, ordens originadas de propostas, revisões seguintes, encerramento, certificados e a central da DEV-015 permanecem fora desta entrega.
