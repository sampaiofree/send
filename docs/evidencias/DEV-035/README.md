# DEV-035 — Cancelamento documental

Referências RN-REV-004/005, RN-QR-002–005, RN-POR-002/004/005, CT-18 e CT-23.

**Cenário local:** o certificado acreditado de demonstração [DEMO-CA-00120/2026](http://send.test/app/ui-preview-atlas/certificates/7/revisions/0/edit) foi publicado e cancelado mediante justificativa pela conta autorizada. O [QR original](http://send.test/certificate-verification/dabe8d5c-961e-4369-87d1-326d9e8a4918) agora indica situação cancelada. O [PDF preservado](original-preservado.pdf) mantém SHA-256 `39c8dbadd8c5cf1b91b7a099631cfb68795780812fa2edb287780a7f888928d8`.

- [QR vigente antes da ação](01-qr-vigente.png)
- [Confirmação e justificativa](02-confirmacao.png)
- [Documento cancelado](03-cancelado.png)
- [QR cancelado](04-qr-cancelado.png)
- [Consulta móvel](05-mobile.png)

`CancelCertificateRevision` exige `certificates.cancel`, revisão vigente e justificativa. Em transação, registra evento append-only, altera situação e remove o ponteiro vigente. O arquivo final, hash, número, token, snapshots e aprovações permanecem associados à versão. O portal retira o documento da lista vigente e o prazo deixa de estar confirmado pelo documento cancelado. O PDF permanece disponível internamente conforme autorização. Uma revisão nova, inclusive quando já em elaboração no momento do cancelamento, deve passar novamente por conferência, aprovação e publicação para se tornar vigente. Nenhuma versão anterior é reativada.

Validação: migration 000047 aplicada no MySQL; testes integrados de cancelamento e substituição 2 testes, 75 asserções (permissões, motivo, idempotência, cancelamento com revisão em elaboração, QR, prazo, bytes, nova publicação e ausência de reativação). Regressão completa 251 testes, 3226 asserções, aprovada. Chrome/Herd confirmou modal, cancelamento, QR e responsividade. Pint e git diff --check aprovados. Homologação consolidada pendente.
