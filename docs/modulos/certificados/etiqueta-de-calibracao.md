# Impressão de etiqueta de calibração

**Prova individual · 27/12/2026**  
[Referência Metroex de 24/12](../../evidencias/Etiqueta-de-calibracao/README.md) · [Verificação local](../../evidencias/Etiqueta-de-calibracao/2026-12-27/README.md) · [Regras de certificados, QR e prazos](../../produto/BRD_2.md) · [Pendências](../../planejamento/pendencias.md)

A equipe pode gerar uma prova de etiqueta após a publicação de um certificado. A impressão é opcional e independente da publicação, da disponibilização no portal e do encerramento do Atendimento. O adesivo segue a proporção aproximada de 1,83 para 1 observada no modelo de referência. Em 27/12 foi definido o tamanho inicial de **55 × 30 mm** para a prova. **Nº do Instrumento permanece em branco** até confirmação com o cliente. Não usar TAG, código interno ou série como substituto.

## Como usar

1. Em **Certificados → Todos os certificados** ou **Certificados publicados**, localizar o equipamento e abrir **Ações (⋯) → Imprimir etiqueta**. Se a revisão 01 estiver em elaboração, a lista geral mostra **Imprimir etiqueta da revisão 00** enquanto a 00 permanecer publicada e vigente.
2. Conferir a prévia somente para leitura, o número do certificado, a revisão, a emissora e o tamanho do papel. Se houver dado técnico incorreto, seguir o procedimento de revisão do certificado. O link de retorno preserva a lista, a busca, a página e os filtros.
3. Selecionar **Baixar PDF da etiqueta** e imprimir em **Tamanho real / 100%**, com papel compatível e sem ajuste à página. A prova exibe **PROVA • SEM VALIDADE**. Repetir a ação para obter outra via. A geração não reserva número, cria revisão ou altera o PDF oficial.
4. Se a publicação ou a prévia mudar, conferir novamente antes de baixar. Uma ocorrência mais recente ou ambígua impede a impressão pela anterior. O vencimento do prazo por si só não cancela o certificado.

## Dados e limites

| Elemento | Origem e apresentação |
|---|---|
| Nº do Instrumento | Caixa vazia, inclusive quando há TAG. O vínculo do equipamento com a execução continua obrigatório. |
| Nº do Certificado | Número completo de `certificate.number.display_number`, inclusive prefixos, zeros e ano. Recusar dados que não caibam sem corte. |
| Data da Calibração | Data real do serviço em `performed_on`, em DD/MM/AAAA. |
| Próxima Calibração | `next_due_date` da revisão, conferida contra o histórico do equipamento e serviço. Para data ausente, mostrar **Não definida**. Nenhum intervalo presumido. |
| QR e revisão | URL preservada em `verification_url` da revisão publicada exata e número da revisão. O [gerador do SEND](../../../app/Services/Documents/QrCode.php) codifica apenas a URL. A consulta pública continua mínima, sem PDF, cliente, TAG ou resultados. |
| Emissora | Logotipo preservado ou nome da emissora da revisão. Sem arte ou declaração de acreditação na prova. A classificação aparece na tela de conferência. |

O escopo cobre os dois modelos nativos numerados de manômetro, acreditado e não acreditado. Não inclui laudos, PDFs externos ou acervo importado. O QR de um arquivo de acervo continua acessível no detalhe quando existente. Impressão em lote e integração direta com impressora ficam fora desta entrega.

## Acesso e geração

- Executar `php artisan db:seed --class=PermissionSeeder` para atualizar o catálogo. Em **Equipe e permissões → Perfis → Certificados**, **Imprimir etiquetas de calibração** (`certificates.print_label`) requer também acesso aos certificados internos. A chave isolada não concede consulta, publicação ou gestão de portal. Preservar o acesso total do proprietário e respeitar o perfil na atuação restrita.
- A [Policy](../../../app/Policies/CertificatePolicy.php) verifica permissão, empresa, cliente, documento e revisão. A [Action](../../../app/Actions/Certificates/PrintCalibrationLabel.php) resolve novamente a publicação, verifica a integridade do conteúdo, o QR e a cronologia do ativo e serviço. Compara a prévia com a geração e revalida a autorização e a vigência após a renderização.
- A [página autenticada](../../../app/Filament/Resources/CertificateResource/Pages/PrintCertificateLabel.php) entrega o PDF pelo Livewire. O [modelo v1](../../../resources/views/pdf/calibration-label-proof-v1.blade.php) usa fonte local, ativos incorporados e uma página em paisagem. Requer GD com FreeType e o [renderizador PDF](../../planejamento/deploy-pdf.md). Para provas em outra mídia, configurar `CALIBRATION_LABEL_WIDTH_MM` e `CALIBRATION_LABEL_HEIGHT_MM`. Nenhuma configuração de medida libera o uso oficial.
- O evento `certificate.label_generated` registra empresa, cliente, operador, revisão, instante, versão e medidas. Não registra o token nem comprova a impressão física. Não há nova tabela de etiquetas.

## Aceite e homologação

Conferir publicação, reimpressão e cadastro alterado depois da emissão. Testar troca de vigência durante a prévia, cancelamento, perfil restrito, acesso cruzado, ausência de TAG ou prazo, ocorrência anterior ou ambígua e campos longos. Validar os dois modelos em bancada, medir o adesivo, conferir arte e contraste e ler o QR em celulares depois de colar no instrumento, inclusive em superfície curva. Verificar a última linha e as margens. Homologar a URL HTTPS pública e a arte de acreditação aplicável antes de uso oficial.

Aplicam-se RN-CER-001/006/010/012, RN-REV-001 a 005, RN-QR-001 a 006 e RN-VEN-001 a 008. Permanecem pendentes PV-04, PV-06 e PV-08.
