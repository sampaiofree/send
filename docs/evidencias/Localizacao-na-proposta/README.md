# Localização do equipamento na proposta

A [decisão de 19/12/2026](../../modulos/comercial/SEND-localizacao-na-proposta.txt) se aplica à proposta e à OS gerada pelo aceite. A conferência usa empresas, clientes e equipamentos fictícios. Não constitui homologação dos documentos da SEND.

## Comparação com unidade geral A

O [teste de integração](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) compara a consulta, o texto extraído da prévia e do PDF emitido, os itens após o aceite e a revisão liberada. A unidade A se chama “Local fictício” no teste.

| Item | Proposta e PDF | OS liberada |
| --- | --- | --- |
| Equipamento da unidade B em campo | Campo · Unidade B | B |
| Equipamento sem unidade em campo | Campo, sem unidade | Local a definir, sem herança |
| Lote por tipo sem escolha | Campo · Local fictício | A |
| Serviço sem equipamento com escolha explícita | Campo · Unidade C | C |
| Equipamento da unidade B em laboratório | Laboratório | Laboratório próprio |

O teste move o equipamento de B para C e inativa B após a emissão. A OS inicial conserva B. Trocar a ausência explícita por herança impede a liberação até reaplicar o aceite. Uma nova revisão comercial com a alteração da unidade gera revisão na mesma OS e preserva o planejamento liberado anteriormente. A interpretação dos snapshots antigos conserva a herança original.

## Conferência do painel e do rascunho

Os [testes de proposta](../../../tests/Feature/Proposals/ProposalDraftTest.php) cobrem cadastro rápido, conversão da solicitação com instrução temporária, troca de modalidade, edição e cancelamento. O painel usa a movimentação do cadastro de equipamentos e mantém TAG, série, fabricante, modelo e especificações. Conferir o histórico e o autor após alterar a localização. Salvar de novo sem mudanças mantém uma única movimentação.

Para repetir manualmente, abrir o mesmo equipamento em duas linhas de campo, preencher um texto de escopo e editar o local por uma delas. Conferir a atualização das duas linhas e a permanência do texto. Sair descartando a proposta e consultar o histórico do equipamento. Repetir com perfil exclusivamente comercial para verificar a leitura sem a ação de edição. Testar com dois usuários e conferir a mensagem de divergência antes da emissão.

## Ambiente e limites

PHP 8.5.1 do Herd em CLI e FPM, MySQL 8.4 local e banco isolado `send_test`. Migration incremental 000053 aplicada em `send_test` e `send_dev`. Chrome do Mac informado apenas no processo de teste por `PDF_CHROME_PATH` e `PUPPETEER_EXECUTABLE_PATH`. Modelos PDF v1 e v2 mantidos. A proposta imprime apenas a unidade planejada. Setor e local exato ficam no formulário do equipamento e na elaboração da proposta.

## Verificações de 19/12/2026

- A regressão com `PDF_TEST_REDIS=true php -d memory_limit=512M vendor/bin/phpunit` passou com 305 testes e 4.879 asserções na primeira execução completa.
- O Chrome abriu o painel com Enter, fechou com Escape e gravou a mudança de local com atualização das duas linhas. O texto de escopo permaneceu em edição e a proposta não foi gravada. Capturas do [desktop](painel-desktop.png) e do [celular](painel-celular.png) em 1440 e 390 px.
- Após mudanças paralelas no recebimento, os cinco testes novos de localização passaram com 172 asserções. A repetição de propostas, equipamentos e OS teve 63 aprovações e dois erros em recebimento. A criação da OS direta com proposta obrigatória foi recusada em `CommercialIntegrationTest` e o registro de custódia em `WorkOrderTest` tentou gravar na view `asset_custody_history`. Ao repetir esses dois testes, o de custódia passou e o de criação de OS direta continuou com erro de autorização. Esses fluxos pertencem à alteração paralela.
- Composer, build, `git diff --check` e Pint dos arquivos PHP desta etapa passaram. Na repetição global, o Pint apontou formatação em `ProposalPolicy.php` e `StoredFilePolicy.php`, alterados em paralelo.
