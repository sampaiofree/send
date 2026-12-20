# SEND · PRD de simplificação visual

**Entrega de 20/12/2026** · Interface do painel da empresa e do portal do cliente  
**Base** `39914c901831780a49dcc4c57c1f02d6adc4c36d` · **Pacote** `SEND-UX-2.0.patch`

## Objetivo

Quem recebe um pedido deve conseguir começar pelo cliente, pela necessidade e pela quantidade. Quem retoma um registro deve encontrar os dados já preenchidos e os erros que exigem correção. O sistema mantém o mesmo caminho de atendimento e as mesmas regras para salvar, aprovar e emitir documentos.

**Regra da Centi** — O recebimento pode reunir vários equipamentos. Cada equipamento continua com cadastro próprio e código interno individual. A seleção usa os registros existentes e o cadastro rápido continua disponível conforme a permissão. A observação e o anexo do recebimento são comuns aos itens selecionados.

## Decisões de interface

| Área | O que fica em destaque | O que continua disponível |
| --- | --- | --- |
| Visão geral | Até três filas com pendências e atalho para nova solicitação quando permitido | Todas as filas autorizadas, resumo e links de publicações |
| Menu | Comercial, Operações e Cadastros | Configurações no fim do menu, inicialmente recolhidas. Homologação visual mantém as restrições atuais |
| Cliente | Pessoa jurídica ou física, identificação, documento e canais de contato | Nome fantasia, observações, endereço, contatos adicionais, unidades e instalações |
| Solicitação | Cliente, descrição e quantidade | Solicitante, local, prazo, serviço, equipamento, dados técnicos e instruções |
| Equipamento e recebimento | Identificação individual, TAG, série e seleção de cada registro | Fabricante, modelo, localização, observações e arquivo de evidência |
| Serviços e empresa | Seções identificadas por ícones e ajuda sobre os campos | Configurações, compatibilidades e condições existentes |
| Proposta | Cliente, itens, valores autorizados e escopo | Instruções por item, condições adicionais, mensagem e histórico |
| Central da OS | Resumo, Planejamento e Execuções | Comparativo, Revisões, Encerramento e Histórico autorizado em **Mais opções** |
| Execução e certificado | Dados do serviço, situação do documento e primeiro problema a corrigir | Informações complementares, outras pendências e revisões |
| Portal | Pesquisa, resultados e acesso à conta | Filtros adicionais, que aparecem abertos quando ativos ou com erros |

A ordem visual das pendências prioriza devoluções, divergências e aprovações pessoais. O destaque de solicitações aguardando proposta exige permissão para converter e criar proposta. O painel reutiliza os totais atuais. Uma divergência de uma OS ativa não aumenta o total de ordens.

## Limites da implementação

- Os formulários completos permanecem nas páginas atuais. Os atalhos de cadastro rápido preservam as laterais já existentes. Configurações permanece um grupo do menu.
- O Filament define parte da interface em PHP. As mudanças nesses arquivos dizem respeito a componentes, agrupamento, títulos, ícones, textos, navegação e visibilidade da apresentação.
- As seções opcionais vazias começam recolhidas. Valores preenchidos, inclusive zero, contam como conteúdo. A interface solicita a expansão da seção quando recebe um erro de validação do formulário.
- Nenhuma alteração de banco, rotas, serviços de domínio, políticas, cálculos, integrações, numeração, geração de PDF, envio ou transição de estado. Nenhuma automação nova de negócio.
- O painel administrativo SaaS está fora deste pacote. Nenhuma imagem adicional é necessária para aplicar o padrão.

## Aplicação local

O pacote foi produzido em uma cópia Git do SEND, na branch local `ux/simplificacao-visual`. O projeto servido pelo Herd permaneceu intacto por restrição de escrita da sessão.

Para aplicar com o projeto original no Mac, execute o bloco abaixo no Terminal. Se o arquivo temporário tiver sido removido, salve o patch e ajuste a variável `patch_send` para a cópia baixada. A verificação do Git interrompe a sequência se a alteração não for aplicável.

```zsh
patch_send="/tmp/SEND-UX-vguOP8/SEND-UX-2.0.patch"
export PATH="$HOME/Library/Application Support/Herd/config/nvm/versions/node/v22.21.1/bin:$PATH"
cd "$HOME/Herd/send" &&
  git apply --check "$patch_send" &&
  git apply "$patch_send" &&
  npm run build &&
  php artisan view:clear
```

O comando não faz commit nem publicação. Se o build falhar depois de aplicar o patch, corrija o ambiente e repita somente a compilação e a limpeza de views. Para desfazer uma aplicação sem alterações posteriores, use `git apply --reverse --check "$patch_send"` e, se passar, `git apply --reverse "$patch_send"`. Recompile os assets e limpe as views.

## Evidências e aceite

| Verificação | Resultado na entrega |
| --- | --- |
| Aplicabilidade no diretório original | `git apply --check` passou, sem escrever no original |
| Integridade do pacote | Aplicação em índice temporário reproduziu a árvore completa de 27 arquivos alterados. Verificação reversa passou |
| Código e templates | Pint, sintaxe PHP, compilação Blade e análise sintática das views compiladas passaram |
| Assets | `npm run build` passou |
| Testes unitários | 8 testes e 211 asserções passaram, incluindo 6 testes da interface |
| Integração | A sessão bloqueou a conexão com o MySQL dedicado `send_test`. Executar a suíte de integração no ambiente de testes do projeto |
| Navegador | Homologação visual e interação Livewire no navegador pendentes |

### Roteiro de homologação

Usar dados fictícios no ambiente de homologação. Conferir em desktop e celular, com teclado e toque.

- [ ] Abrir o painel com perfis comercial, técnico e administrativo. Conferir filas, links, permissões de preço, menu e troca de empresa.
- [ ] Criar cliente PF e PJ. Preencher um campo opcional, recolher, reabrir e conferir o valor. Corrigir um dado inválido em uma seção recolhida.
- [ ] Criar solicitação por descrição e outra por serviço. Conferir vínculos, dados técnicos, anexos e códigos ao editar.
- [ ] Receber dois equipamentos do mesmo cliente em um lote. Conferir dois cadastros, dois códigos e os respectivos históricos. Verificar também o cadastro rápido de um equipamento novo.
- [ ] Comparar totais e permissões da proposta. Na OS, acessar as três abas principais e conferir todas as opções secundárias permitidas.
- [ ] Abrir um certificado com várias pendências e verificar acesso à lista completa e às revisões. Conferir a preservação do documento.
- [ ] No portal, filtrar por TAG, série, unidade, serviço e datas. Conferir o estado aberto após a busca, a mensagem de erro e a ação Limpar.
