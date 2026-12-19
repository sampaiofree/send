# DEV-032 — Modelos nativos de certificados de manômetro

Referências RF-09, RN-CER-001–009, CT-14, CT-26 e PV-04/G04.

## Referências consultadas

- [Certificado modelo SEND](https://drive.google.com/file/d/176SSKDKyFwHXZszQHl6QCvU1Auzj-ol_/view)
- [PLANILHA_CALIBRACAO_MANOMETRO_17025.xlsm, PL-LAB-001 Rev05](https://docs.google.com/spreadsheets/d/1WR62s3GA-7Cp_3d-i0Tx8-4ZwnExkPCu/edit). Foram consultadas as versões de certificado acreditado e rastreado e os campos de entrada/resultados. A planilha é referência do conteúdo, e suas fórmulas e macros permanecem externas ao SEND.

O modelo versionado organiza identificação do cliente e instrumento, especificações congeladas, padrões, rastreabilidade, procedimento, temperatura e umidade com variações, resultados em unidades informadas e SI, ciclos de carga e descarga, incerteza, k, Veff e características metrológicas. Os campos adicionais registram valores manuais. Os critérios técnicos e textos finais continuam sujeitos à homologação oficial. Nenhuma informação técnica real das amostras foi incorporada aos dados de demonstração.

## Cenários locais

| Classificação | Tela | Prévia fictícia |
|---|---|---|
| Não acreditado | [Certificado 6](http://send.test/app/ui-preview-atlas/certificates/6/revisions/0/edit) | [PDF A4](non_accredited-previa.pdf) |
| Acreditado | [Certificado 7](http://send.test/app/ui-preview-atlas/certificates/7/revisions/0/edit) | [PDF A4](accredited-previa.pdf) |

Ambos provêm da OS [DEMO-OS-00317](http://send.test/app/ui-preview-atlas/work-orders/31), com equipamentos e dados fictícios. Os PDFs foram gerados localmente pelo renderer da aplicação, possuem duas páginas A4 com repetição dos cabeçalhos da tabela e exibição da classificação. A marcação de demonstração permanece explícita. A declaração, marca oficial e assinatura requerem homologação técnica.

## Validação técnica

- Plataforma PHP 8.5.1, Composer validate e check-platform-reqs --lock aprovados.
- Migration incremental 000044 aplicada no MySQL local; os renderers anteriores v1–v4 permanecem íntegros.
- Registros de modelo por classificação, schema e renderer checksum; a identificação troca apenas a variante de prévia pela numerada correspondente.
- Testes de certificados existentes aprovados (18 testes, 358 asserções). Teste adicional acreditado aprovado (1 teste, 20 asserções), verificando configuração, elegibilidade, seleção, valores manuais, candidato PDF, numeração, aprovação negada sem autorização da classificação e aceite com escopo correto.
- Regressão completa com PDF/Redis aprovada, 246 testes e 3091 asserções. Pint, build Vite e git diff --check aprovados.
- Chrome/Herd: [listagem por classificação](01-classificacoes.png), [editor de resultados](02-resultados.png), PDF privado HTTP 200 e [consulta móvel](03-mobile.png) sem rolagem horizontal.

A homologação visual e funcional ocorrerá de forma consolidada ao final da implementação local.
