# DEV-019 — Elaboração de certificado de manômetro

Homologação aprovada em 18/12/2026. RF-09 e RN-CER-001/002/004/005/006/007/014/015.

Os exemplos CERT-501 e CERT-502 foram utilizados posteriormente na demonstração da DEV-020. Consulte o [roteiro atualizado de conferência e aprovação](../DEV-020/README.md).

## Roteiro de homologação

1. Abrir [Certificados](http://send.test/app/ui-preview-atlas/certificates) no Atlas fictício. A fila contém o rascunho do equipamento CERT-501.
2. Abrir [Rascunho #1](http://send.test/app/ui-preview-atlas/certificates/1/revisions/0/edit), revisão 00. Conferir os dados de identificação provenientes de sua execução e as quatro abas de edição.
3. Em Padrões e rastreabilidade, editar ou adicionar referências manualmente. Em Resultados de calibração, editar ou acrescentar pontos de medição. As entradas decimais são preservadas como texto.
4. Em Observações e datas, conferir a data prevista de emissão e a próxima intervenção opcional. Salvar rascunho e abrir Prévia PDF, que renderiza os dados gravados.
5. Para homologar a criação de outro rascunho, abrir [a execução de CERT-502](http://send.test/app/ui-preview-atlas/work-orders/16/itens-execucao/7), selecionar Elaborar certificado e confirmar o item preenchido automaticamente. Esta execução fictícia foi preparada sem certificado, para permitir o teste.
6. O serviço Calibração de pressão (Demo) tem o modelo nativo de manômetro não acreditado configurado no catálogo. A classificação é confirmada na execução.

A prévia de CERT-501 encontra-se em [PDF de demonstração](previa-rascunho.pdf). Ela foi gerada no endpoint autenticado do aplicativo, delineada em A4 e revisada visualmente. O documento apresenta identificação permanente interna do rascunho na aplicação, revisão 00 e marcação de rascunho sem validade técnica. Nenhum número oficial ou token público é atribuído nesta etapa.

## Conferência visual

Capturas do Chrome local em desktop (1440 × 1000) e celular (390 × 844).

| Tela | Desktop | Celular |
|---|---|---|
| Fila de certificados | [Lista](desktop-listagem.png) | [Lista](mobile-listagem.png) |
| Atalho na execução | [Execução](desktop-execucao.png) | [Execução](mobile-execucao.png) |
| Elaboração e procedimento | [Editor](desktop-editor.png) | [Editor](mobile-editor.png) |
| Padrões manuais | [Padrões](desktop-padroes.png) | [Padrões](mobile-padroes.png) |
| Pontos de medição | [Resultados](desktop-resultados.png) | [Resultados](mobile-resultados.png) |
| Observações e datas | [Datas](desktop-datas.png) | [Datas](mobile-datas.png) |
| Criação contextual de CERT-502 | [Seleção](desktop-criacao.png) | — |

Verificados no navegador o fluxo de abertura pela execução, as abas de edição, a prévia autenticada, a largura em desktop e celular, Escape para continuar editando e descarte por confirmação única. A conta temporária de homologação foi desativada ao término.

## Validações

- PHP 8.5.1, extensões, Composer e requisitos de plataforma do lockfile verificados.
- Migration incremental 000027 aplicada às bases locais de desenvolvimento e testes MySQL 8.4.13.
- A primeira prévia via navegador apontou ausência de Chrome headless configurado no ambiente local. O caminho do Google Chrome instalado foi configurado em `PDF_CHROME_PATH` no .env local, e a geração pelo Herd foi novamente verificada com sucesso.
- Testes de identidade idempotente, hash e ordem das linhas, snapshots, validação manual, classificação, imutabilidade do catálogo, isolamento, permissões, editor e PDF autenticado.
- Regressão completa no PHP 8.5, MySQL, Chrome e Redis — 203 testes, 2.211 asserções aprovadas. Após o ajuste da mensagem de concorrência, os testes específicos passaram com 4 testes e 51 asserções.
- Pint, build Vite e verificação de whitespace aprovados.

## Limites

O modelo Blade v1 é ilustrativo e depende de homologação do layout e campos reais (PV-04/G04). A DEV-019 trata o certificado individual de manômetro não acreditado. A cardinalidade dos laudos agregados continua pendente. A aprovação do conteúdo exato, arquivo candidato, numeração definitiva, QR, assinatura, publicação e prazo confirmado seguem as respectivas etapas. G02/G03 continuam pendentes. DEV-020 autorizada em 18/12/2026.
