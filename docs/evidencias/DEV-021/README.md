# DEV-021 — Geração e publicação segura

Homologação local aprovada em 18/12/2026. CER-01/03, RF-10/11/12, RN-CER-010/011/012, CT-11/15/16.

## Roteiro de homologação

Na empresa fictícia Atlas, abrir [Certificados](http://send.test/app/ui-preview-atlas/certificates).

1. Abrir [CERT-501 — Publicado](http://send.test/app/ui-preview-atlas/certificates/1/revisions/0/edit), número DEMO-CN-00045/2026, revisão 00. Consultar Visualizar PDF, Baixar PDF e Histórico. O candidato numerado e aprovado foi publicado pela fila Redis, com a data e o responsável preservados.
2. Abrir [CERT-502 — Aprovado](http://send.test/app/ui-preview-atlas/certificates/2/revisions/0/edit), número DEMO-CN-00046/2026. Consultar o PDF para conferência, selecionar Publicar certificado e confirmar. A página exibe a solicitação e atualiza o estado da revisão; após a conclusão, disponibiliza o PDF final. Se o processamento falhar ou ficar sem confirmação após o intervalo de recuperação da fila, a ação de nova tentativa fica disponível.
3. Consultar [Equipamento CERT-501](http://send.test/app/ui-preview-atlas/assets/55). A próxima intervenção em 17/06/2027 consta como confirmada pelo certificado publicado, com histórico da ocorrência e origem do prazo preservados.
4. Consultar [CERT-503 — Devolvido](http://send.test/app/ui-preview-atlas/certificates/3/revisions/0/edit) para experimentar correções. A nova submissão atribui a identidade documental antes de gerar o PDF candidato.

Os candidatos anteriores à DEV-021 foram preservados. CERT-501 e CERT-502 passaram por nova conferência e aprovação do PDF numerado, registrando a invalidação do aceite anterior quando aplicável. A numeração usa as séries fictícias configuradas na DEV-013.

## Integridade do PDF

[PDF publicado de demonstração](pdf-publicado.pdf), conferido visualmente em A4, uma página. SHA-256 do candidato aprovado, arquivo final privado e download autenticado:

`85de1c930e8464dc83a40308ff8ef104369e98610a8f8dd3bc715b81d067bf24`

A leitura do QR no PDF rasterizado confirmou o endereço de verificação registrado na revisão. Na DEV-021, a rota reservada retornava HTTP 404. A DEV-022 passou a disponibilizar a verificação pública de demonstração do certificado publicado. O modelo contém a identificação de demonstração sem validade técnica.

## Conferência visual

Chrome local, desktop 1440 × 1000 e celular 390 × 844.

| Tela | Desktop | Celular |
|---|---|---|
| Certificados por situação | [Lista](desktop-listagem.png) | [Lista](mobile-listagem.png) |
| Certificado apto para publicar | [Aprovado](desktop-aprovado.png) | [Aprovado](mobile-aprovado.png) |
| Confirmação nativa | [Publicar](desktop-confirmar-publicacao.png) | [Publicar](mobile-confirmar-publicacao.png) |
| Certificado publicado | [Publicado](desktop-publicado.png) | [Publicado](mobile-publicado.png) |
| Prazo confirmado no equipamento | [Equipamento](desktop-proxima-intervencao.png) | [Equipamento](mobile-proxima-intervencao.png) |

Verificados abertura da confirmação e fechamento por Escape, consulta e download autenticado, ausência de alertas nativos, erros JavaScript e rolagem horizontal. O vínculo temporário de validação foi desativado após a captura. A fila real dedicada `certificates` no Redis local (6380) processou o CERT-501 com sucesso. O worker foi iniciado localmente para a homologação com limite de execução de uma hora.

## Validações

- PHP 8.5.1, extensões, Composer e requisitos de plataforma do lockfile verificados.
- Migration incremental 000029 aplicada nas bases locais MySQL 8.4.13 de desenvolvimento e testes.
- Verificados o candidato numerado, hash, publicação individual, igualdade dos bytes, atualização do prazo, isolamento, rejeição de divergência impeditiva aplicável, autorização revogada e candidato corrompido, e novas tentativas sem duplicidade de emissão.
- Regressão completa com PHP 8.5, MySQL, Chrome e Redis — 211 testes e 2.346 asserções aprovadas (incluindo repetição durante o processamento e retomada de solicitação interrompida).
- Pint, build Vite e verificação de whitespace aprovados.

## Limites da homologação

O modelo e o fluxo de aceite desta etapa utilizam dados e autorizações fictícios. PV-03/PV-04 e G02/G03/G04 continuam pendentes para uso real. A verificação pública por QR pertence à DEV-022; revisão subsequente, cancelamento e portal seguem o planejamento do MVP. A DEV-022 foi autorizada em 18/12/2026. Ver [DEV-022](../DEV-022/README.md).
