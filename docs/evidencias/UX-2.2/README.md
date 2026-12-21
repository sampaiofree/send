# SEND · Exibição progressiva nos cadastros

[Galeria interativa](../UX-2.1/comparar.html) · [Relatório da UX 2.1](../UX-2.1/README.md) · [PRD complementar](../../ux/SEND-PRD-UX-2.2-Exibicao-Progressiva.md) · [Arquivos de código e testes das duas etapas](../UX-2.1/arquivos.txt)

Na galeria, escolha uma tela e uma largura. O primeiro grupo de opções mostra como o cadastro avança. O segundo compara a base `9c427ad` com a etapa de simplificação visual. Abra as imagens para ver as capturas em tamanho natural.

## Resultado integrado

**Nova solicitação** mantém a largura útil, os campos e as ações da UX 2.1. Na abertura, o usuário pode buscar ou cadastrar um cliente e tem acesso a Salvar rascunho e Cancelar. A seleção revela os itens. O relato ou o serviço revela as instruções daquela linha. O equipamento pode ser informado antes do serviço. A quantidade inicial continua sendo 1.

| Janela | Abertura | Cliente definido | Relato | Serviço sem relato | Atalho de cliente | Três equipamentos |
| --- | --- | --- | --- | --- | --- | --- |
| 1.366 × 768 | [Início](request-1366.png) | [Itens](cliente-1366.png) | [Instruções](relato-1366.png) | [Outra linha](servico-1366.png) | [Retorno](retorno-1366.png) | [Lote](lote-1366.png) |
| 390 × 844 | [Início](request-390.png) | [Itens](cliente-390.png) | [Instruções](relato-390.png) | [Outra linha](servico-390.png) | [Retorno](retorno-390.png) | [Lote](lote-390.png) |
| 820 × 1.040 | [Início](request-820.png) | [Itens](cliente-820.png) | [Instruções](relato-820.png) | [Outra linha](servico-820.png) | — | [Lote](lote-820.png) |

A comparação pixel a pixel com a UX 2.1 encontrou zero diferenças no título e no conteúdo inicial de Atendimento, incluindo o seletor e o atalho de cliente. A verificação cobriu a largura útil de y = 88 a 347 px em desktop e tablet e de y = 88 a 319 px no celular. O restante da página muda intencionalmente com a exibição progressiva. Ações antes abaixo da dobra passaram a aparecer em y = 385 px no desktop de 1.366 px e y = 357 px no celular. Na proposta, com o cliente selecionado, o resumo aparece em y = 413 px e os rótulos de serviço e modalidade em y = 605 px no desktop de 1.366 px.

### Conferência de criação e edição

| Comportamento verificado | Desktop | Celular |
| --- | --- | --- |
| O equipamento pode ser localizado pela TAG sem escolher serviço. | [Seleção](ativo-sem-servico-1366.png) | [Seleção](ativo-sem-servico-390.png) |
| Ao escolher Embarcação, tipo de embarcação e IMO ficam disponíveis imediatamente. O nome revela os complementos. | [Instalação](embarcacao-1366.png) | [Instalação](embarcacao-390.png) |
| A edição de equipamento abre com código e situação antes de cliente e tipo, na ordem da UX 2.1. Os dados do registro continuam acessíveis. | [Edição](edicao-equipamento-1366.png) | [Edição](edicao-equipamento-390.png) |
| O segundo recebimento do mesmo equipamento mostra o motivo junto ao seletor e devolve o foco ao campo. A seleção e a observação são preservadas, sem nova movimentação. | [Entrada em aberto](recebimento-duplicado-1366.png) | [Entrada em aberto](recebimento-duplicado-390.png) |

## Critérios de aceite

| ID | Resultado observado |
| --- | --- |
| UX22-01 | A busca parcial por “fict” e a navegação sem confirmar o cliente mantiveram os itens ocultos. As ações ficaram disponíveis. |
| UX22-02 | O relato colado na primeira linha e apenas o serviço na segunda revelaram as respectivas instruções. Testes de integração cobrem o salvamento e a conversão. |
| UX22-03 | Foi possível [escolher o tipo](equipamento-antes-1366.png) e buscar o equipamento pela TAG MAN-A antes de informar serviço. A seleção manteve a quantidade individual e o campo de serviço disponível. Os testes de integração verificam a compatibilidade com o cliente. |
| UX22-04 | Espaços sozinhos mantiveram as instruções ocultas. A colagem de texto útil preservou o foco e a quantidade, sem requisição adicional. Apagar o texto manteve a seção disponível. |
| UX22-05 | [PJ na abertura](customer-390.png), alternância para PF e cadastro sem documento. O telefone inválido exibiu [erro junto ao campo](erro-telefone-390.png). |
| UX22-06 | Cancelar o cadastro rápido manteve a solicitação sem itens visíveis. Salvar e selecionar retornou com cliente definido e primeiro item disponível. |
| UX22-07 | [Tipo e identificação](identificacao-1366.png) apareceram conforme as escolhas. O atalho do recebimento trouxe o cliente. O atalho da proposta com [um único tipo compatível](tipo-unico-1366.png) trouxe os campos de identificação sem exigir nova escolha. A coincidência foi verificada por integração. |
| UX22-08 | Após excluir a segunda de três linhas, a primeira e a última conservaram suas chaves e valores. A edição da última atingiu [somente essa linha](linhas-1366.png). |
| UX22-09 | [Troca de cliente](troca-390.png) com espaço de trabalho preservado. [Escolha da origem](origem-1366.png) e [seleção de equipamentos](origem-definida-1366.png) em recebimento pela lista. |
| UX22-10 | [Envio antecipado](cedo-390.png) revelou os erros de cliente e descrição com foco no cliente. A suíte cobre aceitação de rascunho por texto e rejeição de entradas inválidas. |
| UX22-11 | [Edição de rascunho](edit-1366.png) e [proposta originada de solicitação](source-1366.png) abriram com os dados recuperados. A camada visual consulta os valores originais sem reescrever zeros ou opções negativas. |
| UX22-12 | A partir da solicitação, seleção de MAN-A e MAN-B, cadastro individual de MAN-C pelo atalho, retorno com os três códigos e [registro do recebimento](recebido-390.png) no Chrome. O teste MySQL verifica a observação e o histórico por equipamento. |
| UX22-13 | [Proposta após cliente](proposta-cliente-1366.png), [valores após serviço](proposta-servico-1366.png) e [OS direta autorizada](os-direta-1366.png). Conversão, aceite, OS derivada e restrições financeiras têm cobertura de integração. |
| UX22-14 | [Execução adicional](execucao-adicional-1366.png) e [motivo obrigatório](motivo-obrigatorio-390.png) verificados. O seletor de certificado já é um campo único. O editor mantém os impedimentos e as revisões da UX 2.1. |
| UX22-15 | Testes de foco após validação, Escape, continuar editando, cancelamento e descarte em janela de desktop e celular. A abertura de um grupo usa estado local. |
| UX22-16 | O teste de navegação lenta cobre a confirmação de descarte. Com 420 ms de atraso por POST, o retorno do cadastro rápido e a validação funcionaram em desktop e celular. O duplo clique em Salvar cliente disparou uma chamada de gravação e uma consulta de notificações. O MySQL confirmou um único cliente. Reabrir o formulário iniciou um cadastro vazio. |

Os cadastros de [serviço](novo-servico-1366.png) e [tipo de equipamento](tipo-tecnico-1366.png) mostram a configuração após a identificação. Tipo, nome e campos específicos de embarcação continuam disponíveis pelas condições existentes. As demais informações de locais e contatos acompanham o respectivo nome.

### Correção de um erro com a seção recolhida

| Janela | Envio com contato em branco | Campo corrigido | Retorno à lista |
| --- | --- | --- | --- |
| 1.366 × 768 | [Seção aberta e campo em foco](erro-revelado-1366.png) | [Nome preenchido](corrigido-1366.png) | [Após salvar](salvo-1366.png) |
| 390 × 844 | [Seção aberta e campo em foco](erro-revelado-390.png) | [Nome preenchido](corrigido-390.png) | [Após salvar](salvo-390.png) |

## Implementação e limites

`Progressive` marca os componentes Filament com os caminhos já existentes no formulário. A diretiva Alpine observa o estado local do Livewire. Cada linha usa o próprio caminho. Os componentes permanecem montados, inclusive durante a edição de outras linhas. A validação nativa e a de servidor podem revelar os grupos necessários. Edições com registro, revisões e contextos já preenchidos dispensam nova escolha.

Os testes de navegação usam Chrome headless. A prova de descarte usa uma página estática e simula localmente o retorno da seleção. As capturas das interações com formulários usaram a aplicação Laravel de testes com requisições Livewire, dados fictícios e MySQL dedicado. Foram verificados caminhos, dados salvos e validações por integração. Não foi feita comparação byte a byte de todas as requisições entre as versões.

Permanecem para homologação em aparelho físico o teclado virtual, leitor de tela, zoom nativo e perda real de conectividade. A indicação de divergências da OS permanece limitada ao conjunto autorizado carregado na página, conforme a [explicação da UX 2.1](../UX-2.1/README.md). Não houve implantação, envio a repositório remoto ou mudança de dependências.

## Verificações executadas

- PHP 8.5.1, módulos do CLI e FPM verificados. `composer validate` e `composer check-platform-reqs --lock` concluídos com êxito.
- `npm run build`, `vendor/bin/pint --test` e `git diff --check` concluídos com êxito.
- `php -d memory_limit=512M vendor/bin/phpunit` com MySQL de testes, Redis e Chrome. A suíte completa passou em uma única rodada com **360 testes, 5.792 asserções e nenhum teste ignorado**. O teste de descarte da execução abre um item planejado válido. A regressão do equipamento confere a ordem dos campos na criação e na edição.
- Após a suíte completa, o ensaio de uma segunda entrada para o mesmo equipamento mostrou que o painel não associava a rejeição ao seletor. A interface passou a usar o formulário ativo e o evento nativo de validação do Filament. Depois do ajuste, `php -d memory_limit=512M vendor/bin/phpunit tests/Feature/Custody` passou com **9 testes e 130 asserções**. No Chrome, a repetição em desktop e celular confirmou o foco e a preservação dos dados. O MySQL manteve somente as duas entradas válidas, uma por equipamento.
- No Chrome, os testes de formulário usaram 1.366 × 768 e 390 × 844 px. A verificação em 820 × 1.040 px incluiu a solicitação e o recebimento em lote. A simulação de rede lenta incluiu envio antecipado, retorno do cadastro rápido, correção de contato e reabertura do painel sem dados ou progresso herdado.
- A galeria abriu os 131 pares de imagens no Chrome, com dimensões e links conferidos. São 72 pares da UX 2.1 e 59 da UX 2.2.
