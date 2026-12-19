# DEV-020 — Conferência e aprovação técnica

Homologação local aprovada em 18/12/2026. CER-01/03, RN-ACL-002/003, RN-CER-008/009/016 e CT-12/13/26.

## Roteiro de homologação

Na empresa fictícia Atlas, abrir [Certificados](http://send.test/app/ui-preview-atlas/certificates). O filtro Situação permite localizar documentos em elaboração, para conferir, para aprovar, devolvidos e aprovados.

1. Abrir [CERT-502 — Para conferir](http://send.test/app/ui-preview-atlas/certificates/2/revisions/0/edit). Consultar PDF para conferência e os dados em leitura. Registrar conferência, confirmando o conteúdo exato. A situação passa a Para aprovar.
2. Aprovar a versão conferida. A conta da demonstração recebeu autorização técnica fictícia vigente para o serviço de calibração de pressão não acreditada, concedida por outro vínculo fictício. A interface registra quem conferiu e quem aprovou.
3. Abrir [CERT-501 — Aprovado](http://send.test/app/ui-preview-atlas/certificates/1/revisions/0/edit). Consultar o PDF candidato e o Histórico no menu Mais ações. O arquivo é o mesmo candidato associado ao evento de aprovação.
4. Se for necessária correção após a aprovação, usar Reabrir para correções e informar o motivo. O aceite anterior fica invalidado, com o histórico e candidato preservados. A nova submissão exige outra conferência e aprovação.
5. Abrir [CERT-503 — Devolvido](http://send.test/app/ui-preview-atlas/certificates/3/revisions/0/edit). Conferir o motivo da devolução, iniciar correções, editar e reenviar.
6. Se faltarem campos técnicos obrigatórios, consultar Pendências do certificado salvo. Para especificações permanentes da versão vinculada, complementar o cadastro do equipamento e usar Atualizar especificações no menu Mais ações do rascunho.

O candidato de demonstração do CERT-501 está preservado em [PDF candidato](pdf-candidato.pdf). O download autenticado retornou os bytes exatos associados à aprovação, com SHA-256 `3df49f676535fc6714e80173a9a1fd5c398ad2d165503ed91daec45db7375ac1`. O PDF foi renderizado e conferido em A4.

## Conferência visual

Capturas do Chrome local em desktop (1440 × 1000) e celular (390 × 844).

| Tela | Desktop | Celular |
|---|---|---|
| Fila por situação | [Lista](desktop-listagem.png) | [Lista](mobile-listagem.png) |
| Para conferir | [Conferência](desktop-conferencia.png) | [Conferência](mobile-conferencia.png) |
| Confirmação de conferência | [Confirmação](desktop-confirmar-conferencia.png) | [Confirmação](mobile-confirmar-conferencia.png) |
| Certificado aprovado | [Aprovado](desktop-aprovado.png) | [Aprovado](mobile-aprovado.png) |
| Eventos em painel lateral | [Histórico](desktop-historico.png) | [Histórico](mobile-historico.png) |
| Motivo da devolução | [Devolvido](desktop-devolvido.png) | [Devolvido](mobile-devolvido.png) |

Verificados o fluxo de consulta, a abertura da confirmação nativa do Filament, fechamento por Escape, histórico e devolução, ausência de rolagem horizontal e de alertas nativos duplicados. A conta temporária de validação e o vínculo concessor fictício foram desativados. A conta Atlas de demonstração permanece habilitada para homologação.

## Validações

- PHP 8.5.1, extensões, Composer e requisitos de plataforma do lockfile verificados.
- Migration incremental 000028 aplicada às bases locais de desenvolvimento e testes MySQL 8.4.13.
- Testes de completude das especificações obrigatórias, atualização controlada do rascunho, escopo técnico vigente, autorização revogada, vencida e de classificação diferente, isolamento, conferência e aprovação com candidato íntegro, devolução, invalidação e preservação dos arquivos.
- Regressão completa no PHP 8.5, MySQL, Chrome e Redis — 207 testes, 2.285 asserções aprovadas. Após o ajuste final de alertas e da cor da reabertura, os testes específicos passaram novamente com 8 testes e 124 asserções.
- Pint, build Vite e verificação de whitespace aprovados.

## Limites

Os critérios de completude do modelo e a conferência explícita são provisórios para a homologação. As autorizações técnicas da Atlas são fictícias e específicas para a demonstração local. PV-03/PV-04 e G02/G03/G04 continuam pendentes para uso real. A publicação, numeração definitiva, token e QR pertencem à DEV-021 e os processos de aprovação e assinatura devem vincular-se ao candidato que efetivamente será publicado. Toda alteração material dos dados ou bytes exige novo aceite conforme ADR-05. A DEV-021 foi autorizada em 18/12/2026. Os exemplos CERT-501 e CERT-502 foram reaproveitados, conferidos e aprovados com candidatos numerados na etapa seguinte. As capturas e o PDF desta etapa documentam a situação anterior. Ver [DEV-021](../DEV-021/README.md).
