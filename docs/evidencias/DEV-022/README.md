# DEV-022 — Página pública de verificação

Homologação local aprovada em 18/12/2026. PUB-01, RF-11, CA-08, RN-QR-001–006, CT-19/20.

## Roteiro de homologação

A consulta funciona sem login, pelo endereço codificado no QR do PDF de demonstração já publicado na DEV-021.

- [Certificado DEMO-CN-00045/2026 — publicado](http://send.test/certificate-verification/ab4a725d-56bb-4dcb-aa1d-549b674fb3e6). Exibe o registro vigente da revisão 00, emissora e emissão, com marcação de demonstração.
- [Token reservado de certificado ainda aprovado](http://send.test/certificate-verification/543adf8d-7ab3-4dd4-99fd-bf3a2d931065). Enquanto a revisão não estiver publicada, a página informa que não foi localizado um certificado.
- [Token desconhecido](http://send.test/certificate-verification/1d66ee89-d0c3-4623-ab93-47038b29b4a2). Mesma resposta de indisponibilidade, sem dados documentais.

O certificado autenticado permite visualização do [PDF publicado](../DEV-021/pdf-publicado.pdf) de demonstração, preservado na DEV-021. Escanear o QR do arquivo abre a primeira consulta, sem necessidade de regeneração do documento.

## Evidências visuais

Chrome local, desktop (1440 × 1000) e celular (390 × 844).

| Consulta | Desktop | Celular |
|---|---|---|
| Registro vigente | [Vigente](desktop-vigente.png) | [Vigente](mobile-vigente.png) |
| Registro indisponível | [Não localizado](desktop-nao-localizado.png) | [Não localizado](mobile-nao-localizado.png) |

Verificados layout responsivo, consulta sem sessão ou cookies, ausência de rolagem horizontal, alertas nativos ou erros JavaScript. O documento publicado retornou 200. Os endereços reservado e desconhecido retornaram 404 com a mesma mensagem. A página pública não contém URL de download, hash, cliente, TAG, número de série, prazo ou resultados técnicos.

## Validações

- PHP 8.5.1, extensões, Composer e requisitos do lockfile verificados.
- Reutilizada a migration 000029 e o MySQL 8.4.13 local.
- Projeção do snapshot publicado, token reservado/aprovado/pendente ou desconhecido, restrição de ambiente/tenant e tenant inativo, autenticidade após decurso do prazo, acesso privado autenticado e rate limit de 30 consultas por minuto por IP.
- Cabeçalhos de cache, indexação e referência em todas as respostas da consulta, inclusive 429. A rota é de leitura pública sem sessão.
- Corrigido o redirecionamento do acesso anônimo a arquivos privados, que agora encaminha para a autenticação empresarial.
- Regressão completa em PHP 8.5, MySQL, Chrome e Redis: 213 testes e 2.424 asserções aprovadas.
- O QR foi novamente decodificado do PDF preservado da DEV-021; o SHA-256 permaneceu `85de1c930e8464dc83a40308ff8ef104369e98610a8f8dd3bc715b81d067bf24`.
- Pint, build Vite e verificação de whitespace aprovados.

## Escopo aprovado e próximas etapas

G05/PV-06 permanece pendente para exposição real e tratamento definitivo de empresa desativada. A consulta da demonstração exige empresa ativa. Os estados substituído e cancelado serão integrados nas DEV-034/035. A DEV-033 contemplará Baixar QR Code (PNG) da revisão, para inserir antes da assinatura final de documento externo, conforme aprovação do usuário e procedimento técnico a homologar. A DEV-023 foi autorizada em 18/12/2026.
