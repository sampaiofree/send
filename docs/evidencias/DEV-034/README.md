# DEV-034 — Revisão e substituição de documentos

Referências RN-REV-001–003/005, RN-QR-001–006, RN-CER-009/010/012/015, CT-17.

## Cenário local

O certificado fictício DEMO-CN-00050/2026 foi publicado, revisado por justificativa e novamente conferido e aprovado. A identidade documental foi preservada; cada revisão recebeu seu próprio QR.

| Consulta | Acesso |
|---|---|
| Revisão 00 substituída | [Documento](http://send.test/app/ui-preview-atlas/certificates/6/revisions/0/edit), [QR](http://send.test/certificate-verification/18a3a315-bdb4-46dc-8fe2-8db4aedfbc5e), [PDF](revisao-00.pdf) |
| Revisão 01 vigente | [Documento](http://send.test/app/ui-preview-atlas/certificates/6/revisions/1/edit), [QR](http://send.test/certificate-verification/74ee6ea1-5a86-4587-bdc8-cb370ae58943), [PDF](revisao-01.pdf) |

| Estado | Evidência |
|---|---|
| Revisão 00 publicada | [Tela](01-publicado.png) |
| Criação com motivo | [Confirmação](02-criar-revisao.png) |
| Rascunho 01 e revisão 00 vigente | [Tela](03-rascunho-e-vigente.png) |
| QR original ainda vigente durante elaboração | [Consulta](04-qr-antes-da-substituicao.png) |
| QR anterior substituído | [Consulta](05-qr-substituido.png) |
| QR da nova versão vigente | [Consulta](06-qr-vigente.png) |
| Documento histórico | [Tela](07-original-preservado.png) |
| Nova revisão publicada | [Tela](08-nova-revisao.png) e [móvel](09-mobile.png) |

SHA-256 original `ab9d75c586874d1e3b72d6e420611975f77c09550bac1c8695ad1c65d87c85af`, revisão 01 `9036eea973406adea00b4c75a1117895f1e4d35d3b3a47cbf3f22720f3ad579f`. O hash e os bytes da revisão 00 permaneceram iguais após a substituição.

## Implementação

- Migration 000046 adiciona revisão-base, motivo, vínculo da revisão substituta e slot único de revisão em andamento. A revisão publicada vigente permanece única. Os estados terminais conservam metadados, PDF final, hash e autorizações.
- `CreateCertificateRevision` exige a permissão `certificates.revise` e motivo. Copia os snapshots da versão-base, sem reutilizar aprovação, PDF ou token; mantém o número e a data real do serviço, inicializando a nova data de emissão. Em importados, o novo PDF precisa ser preparado com o QR novo.
- `PublishCertificateRevision` valida a versão-base sob lock e substitui a revisão anterior, publica a nova e atualiza o ponteiro vigente em uma transação. A atualização é auditada por evento na revisão anterior. A falha de publicação mantém a versão anterior disponível.
- Consulta privada identifica a revisão exata e permite baixar o PDF histórico conforme autorização; QR público da versão anterior indica substituição, sem expor conteúdo privado. O portal vigente utiliza o ponteiro de publicação, e a confirmação de prazo acompanha a nova revisão após a publicação.

## Validação

- Teste integrado de substituição: 1 teste, 39 asserções. Inclui tentativa negada sem permissão, idempotência na criação, hash e token originais, confirmação de vigência, falha de publicação com versão anterior preservada, recuperação, novo token e prazo vigente. Teste de importação ampliado para verificar novo QR e ausência de reaproveitamento do arquivo.
- Regressão completa com PDF e Redis: 250 testes, 3190 asserções. Pint, build Vite e git diff --check aprovados.
- Chrome/Herd: publicação consultada, criação de revisão, consulta pública anterior durante elaboração, substituição e conferência dos dois QR, revisão histórica, nova revisão e consulta móvel sem rolagem horizontal. Os arquivos privados foram comparados com seus hashes na base local.

Homologação funcional e visual consolidada pendente.
