# DEV-033 — Importação de PDFs externos

Referências RN-CER-001/003/007–013, RN-QR-001/006, CT-14, UX-09 e PV-05/G04.

## Demonstração local

- [Certificado importado DEMO-CN-00049/2026](http://send.test/app/ui-preview-atlas/certificates/8/revisions/0/edit), vinculado ao equipamento fictício DEV033-PDF e [OS](http://send.test/app/ui-preview-atlas/work-orders/32).
- [QR Code da revisão em PNG](qr-demo.png), obtido no endpoint privado após preparo da identificação.
- [PDF original externo fictício](original-externo.pdf), elaborado com o QR preparado antes da importação. Os bytes obtidos no download do original foram comparados com o arquivo externo e coincidiram.

| Etapa | Evidência |
|---|---|
| Rascunho importado | [Tela](01-rascunho-importacao.png) |
| Confirmação de preparo | [Modal](02-confirmacao-identidade.png) |
| Número e QR disponíveis | [Tela](03-identidade-preparada.png) |
| Importação e confirmação de correspondência | [Formulário](04-importacao.png) |
| Original preservado | [Tela](05-original-preservado.png) |
| Consulta móvel | [Tela](06-mobile.png) |

## Implementação

- O documento esperado do serviço e a classificação efetiva selecionam geração nativa ou importada. Documentos importados não possuem versão de renderer; o hash canônico incorpora a identidade, a referência do PDF original e seus metadados. O número de laudos individuais utiliza sequência própria. Laudos sem equipamento não criam prazo de equipamento.
- A identidade e o token opaco podem ser preparados antes de existir PDF. A ação privada Baixar QR Code disponibiliza PNG da revisão exata. A consulta pública não considera o token vigente enquanto a revisão estiver em preparação.
- `ImportCertificatePdf` valida tipo, tamanho (10 MB) e estrutura PDF. Persiste os bytes originais privadamente, com SHA-256 e vínculo composto à revisão. Quando o arquivo é estático e o responsável confirma a correspondência do número, revisão, dados e QR, ele fica disponível para a conferência. Arquivos assinados ou incompatíveis com o procedimento estático, quando estruturalmente legíveis, são preservados em pendência de tratamento. A assinatura e o QR do original nunca são modificados. A confirmação da correspondência é manual, sem análise automatizada da validade de assinatura ou leitura automatizada do QR.
- O encaminhamento cria o candidato com os mesmos bytes, mantém o histórico de importações e reutiliza a conferência, aprovação e publicação existentes. Alterações de metadados após a importação exigem nova confirmação do arquivo na revisão. O candidato e o PDF final devem corresponder ao hash exato do original.
- O procedimento oficial de PDFs assinados, históricos, arquivos incompatíveis e sem QR permanece sujeito a PV-05/G04. Os exemplos são fictícios e a execução local continua restrita às empresas de demonstração. O laudo individual utiliza a classificação técnica declarada na execução e a autorização vigente compatível; laudos agregados permanecem pendentes de definição.

## Validação

Migration incremental 000045 aplicada no MySQL. Testes direcionados verificaram preparo, QR privado, preservação de original com marcador de assinatura, bloqueio de arquivo pendente, metadados alterados, idempotência, importação, conferência, aprovação, publicação com bytes idênticos, isolamento, laudo individual sem equipamento e ações do editor. Chrome/Herd confirmou todas as interações do roteiro e a largura móvel. Regressão completa com PDF e Redis aprovada, 249 testes e 3144 asserções. Pint, build Vite e git diff --check aprovados.
