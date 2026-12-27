# Manômetro e acesso pela fila · 24/12/2026

Verificação local de RF-09, RN-CER-006/007 e CA01/CA09 da elaboração. PV-03 e PV-04 continuam abertos.

## Da fila para a ficha

No Firefox, o [certificado 12 da Atlas](https://send.test/app/ui-preview-atlas/certificates/12?origem=certificados&lista=queue) abriu no atendimento DEMO-OS-00313, ficha 27. A página dedicada conserva a URL do certificado e o retorno à fila. **Prévia PDF** abriu a revisão 00 em uma página com identificação de rascunho.

O filtro de OS diretas na demonstração Atlas passou da consulta geral do recurso para a tabela de Atendimentos. Assim, o vínculo continua disponível pela execução para quem pode consultar a OS e a ficha. As 18 OS diretas encontradas tinham 37 itens de execução e seis certificados vinculados, incluindo histórico de publicação. Nenhum registro foi excluído. A elaboração reutiliza `certificates.draft` na categoria **Certificados** e a consulta continua sujeita às políticas existentes.

## Comparação visual

O PDF SME 4890 fornecido orientou o formato A4, as posições, a tipografia, as oito seções, a tabela de medições e o rodapé. As prévias usam dados de ensaio fictícios e o mesmo layout. Os dados metrológicos são informados, sem recálculo.

- [Rascunho acreditado](../../../output/pdf/certificado-acreditado-previa.pdf)
- [Rascunho não acreditado](../../../output/pdf/certificado-nao-acreditado-previa.pdf)

As duas amostras de cinco medições têm uma página A4. A prova com 100 medições e três padrões ocupou três páginas com repetição dos títulos da tabela e preservou a última leitura. A conferência visual usou páginas renderizadas pelo Poppler. Os subconjuntos de Cambria do original têm cobertura parcial. Caracteres ausentes usam fontes alternativas e a extração com `pdftotext` separa alguns acentos das letras seguintes com espaços.

O selo e a assinatura do exemplo foram omitidos. A classificação, a revisão e o aviso de ausência de validade técnica ficam explícitos. Os textos de incerteza e acreditação aguardam validação do responsável técnico. Confirmar a marca oficial com o cliente antes de liberar seu uso.

## Versões e verificações

Em desenvolvimento local, a migration incremental `2026_12_24_000011_add_pressure_gauge_reference_v4_templates` inseriu os pares 7/8 (acreditado) e 11/12 (não acreditado). Rascunhos de referência compatíveis sem número usam v4 na prévia e na identificação. Versões numeradas e originais importados permanecem preservados. O PDF publicado continua associado aos bytes aprovados.

- PHP 8.5.1, extensões conferidas com `php -m`, `composer validate` e `composer check-platform-reqs --lock` concluídos.
- Na primeira rodada, sete testes falharam após o registro dos modelos no banco de testes antes da conclusão do Blade. A correção sincronizou o checksum somente nas quatro versões novas sem uso em `send_test`. Nenhuma revisão foi modificada.
- PHPUnit com MySQL e Chrome local passou em 10 testes e 211 asserções de CertificateDraftTest, CommercialIntegrationTest, ProposalIssuanceTest e PermissionGroupsTest. A seleção cobriu navegação, prévia privada, paginação, logotipo congelado, versão, autorização técnica e preservação do PDF aprovado.
- Outros três testes de CertificateDraftTest passaram com 71 asserções sobre permissões, separação de empresas e elegibilidade da fila.
- Pint nos arquivos PHP alterados na entrega, `git diff --check` e `npm run build` passaram. A verificação local não homologa a emissão oficial.
