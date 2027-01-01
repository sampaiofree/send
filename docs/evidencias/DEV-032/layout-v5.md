# QR do certificado e PDF da OS · 01/01/2027

Verificação local de RF-06, RF-09 e RN-CER-006/007, com dados fictícios. PV-03 e PV-04 continuam abertos.

## Certificado de manômetro v5

Em empresa sem logotipo, o nome no cabeçalho empurrava o QR para baixo. O código cobria o final do número do certificado e do endereço do cliente. Na v5, o QR fica preso ao topo do cabeçalho, a mesma posição que já ocupava nas empresas com logotipo. Nenhum outro elemento da folha mudou.

| Antes (v4) | Depois (v5) |
|---|---|
| ![Número coberto pelo QR](v5-certificado-antes.png) | ![Número e endereço completos](v5-certificado-depois.png) |

A migration `2027_01_01_000001_add_pressure_gauge_reference_v5_templates` acrescenta os pares 9/10 (acreditado) e 13/14 (não acreditado). Rascunhos compatíveis sem número passam a usar a v5 na prévia e na identificação. Revisões já numeradas e PDFs publicados conservam o modelo e os bytes originais. Para corrigir um certificado publicado com o número coberto, criar nova revisão.

## PDF da OS

O modelo `pdf.work-order-v5` vale para novas liberações. A liberação aparece com data e hora no fuso da empresa, as datas previstas em `dd/mm/aaaa` e a quantidade sem zeros à direita (`1 unidade`, `2,5 unidade`). Os modelos v1 a v4 continuam disponíveis para as OS anteriores.

TAG e série permanecem como “—” quando o item da OS não fixa um equipamento. Os vínculos operacionais ficam fora da folha, conforme os [limites para PDFs](../../modulos/atendimento/SEND-PRD-Servicos-e-Equipamentos-v1.0.md#3-limites-para-pdfs-impressão-e-visualização).

## Operação

Aplicar a migration junto com a publicação do código, antes de elaborar novos certificados. Recarregar os workers da fila `certificates`. Nenhuma permissão foi criada ou alterada.
