# Faixa numérica em campos técnicos

27/12/2026 · RF-03 · RN-ATV-002/004/005/007 · DEV-010, DEV-011 e DEV-029A.2. Validação local com registros fictícios. A homologação com a SEND permanece pendente.

## Como usar

1. No tipo de equipamento, selecionar **Adicionar campo**. Informar **Faixa de medição**, escolher **Faixa numérica** e preencher **°C** em **Unidade de medida**. O cadastro rápido oferece a mesma configuração. Manter mínimo e máximo em branco se a empresa não precisar restringir os valores aceitos.
2. No equipamento, informar **-50** em **De** e **300** em **Até**. O detalhe exibe **-50 a 300 °C**. Cada equipamento pode ter uma faixa diferente. A solicitação recebe o valor compatível como sugestão e permite que o atendente o ajuste somente para aquele pedido.
3. Deixar ambos em branco é permitido no cadastro e no pedido. Se houver qualquer extremo, o par precisa estar completo, em ordem crescente ou com valores iguais. A conferência exige a faixa quando a versão a define como obrigatória.
4. A especificação do equipamento, a instrução de calibração do pedido e a faixa calibrada no certificado são independentes. A apresentação de um rascunho usa os dados da revisão. Não há migração de valores históricos nem alteração dos modelos versionados.

## Verificação no Chrome

O exemplo do editor usa mínimo de -100 e máximo de 400 para ilustrar a diferença entre os limites opcionais de validação e os valores informados no equipamento.

| Tela | Computador | Tablet | Celular |
| --- | --- | --- | --- |
| Configuração do campo | [1366 px](editar-1366.png) | [820 px](editar-820.png) | [390 px](editar-390.png) |
| Prévia do formulário | [1366 px](previa-1366.png) | [820 px](previa-820.png) | [390 px](previa-390.png) |
| Cadastro no Atendimento | [1366 px](faixa-1366.png) | [820 px](faixa-820.png) | [390 px](faixa-390.png) |
| Sugestão na solicitação | [1366 px](pedido-1366.png) | [820 px](pedido-820.png) | [390 px](pedido-390.png) |

## Acesso

As permissões de Cadastros continuam sendo `asset_types.manage` para definir o campo e `assets.manage` para editar o equipamento. O cadastro no Atendimento exige também acesso à etapa correspondente. A edição do rascunho usa `customer_requests.manage` em Solicitações. A prévia continua sujeita ao acesso ao certificado. Nenhuma permissão nova.

## Validação local

- PHPUnit em PHP 8.5.1 e MySQL de testes. A seleção de AssetTypeTest, AssetTest, RequestEquipmentTest e cenários de CertificateDraftTest e CommercialIntegrationTest passou com 58 testes e 888 asserções. Após reforçar a verificação da tela de detalhes, do editor e do erro no item, 8 testes da seleção foram repetidos com 219 asserções e passaram.
- Chrome com Livewire e dados fictícios. O cenário de cadastro no atendimento e sugestão no pedido passou com 84 asserções. O roteiro local de edição e prévia passou com 11 asserções, incluindo Tab entre extremos, Escape para fechar a prévia e exibição do erro nos limites de configuração.
- A verificação de certificado cobriu a formatação do HTML utilizado no PDF e a preservação do snapshot. A homologação documental segue pendente.
- Passaram `vendor/bin/pint --test` nos arquivos envolvidos, `npm run build`, `node --check tests/Browser/service-cases.cjs` e `git diff --check`.
