# Instalação e operação do piloto

[Índice](../README.md) · [Estado atual](../planejamento/estado-atual.md) · [Pendências](../planejamento/pendencias.md) · [Homologação](../planejamento/homologacao.md#infraestrutura-e-envios)

Os guias descrevem como preparar e verificar o ambiente. A implantação piloto e o aceite formal ainda aguardam registro.

| Etapa | Guia e verificação |
|---|---|
| 1. Preparar o servidor | [Primeiro deploy](primeiro-deploy.md#1-preparar-a-instalação). Conferir plataforma, credenciais, domínios, filas e agendador no destino. |
| 2. Preparar PDFs e arquivos | [Chrome, Puppeteer e qpdf](deploy-pdf.md). Conferir a leitura do acervo no PHP-FPM e a geração nos processos que renderizam PDFs. Se o destino usar [Cloudflare R2](cloudflare-r2.md), conferir a configuração privada por empresa. |
| 3. Criar a primeira empresa | [Cadastro e primeiro acesso](primeiro-deploy.md#3-cadastro-da-empresa-e-primeiro-acesso). Conferir o titular, os perfis, os dados da empresa e o primeiro número disponível. Preservar as séries anteriores. |
| 4. Conferir uma operação completa | [Empresas anteriores, integrações e filas](primeiro-deploy.md#4-operação-e-empresas-anteriores). Testar proposta, OS, execução, documentos, portal e canais com destinatários autorizados. |
| 5. Registrar a liberação | [Critérios de saída](primeiro-deploy.md#5-critérios-de-saída). Anexar a prova de restauração, os resultados do roteiro, o aceite da SEND e o procedimento de reversão. |

## Evidências disponíveis

[Primeiro acesso](../evidencias/Primeiro-acesso/README.md) · [Configuração inicial](../evidencias/Configuracao-inicial/README.md) · [Operação e PDFs](../evidencias/Operacao/README.md) · [R2 simulado](../evidencias/Operacao/r2.md) · [Ensaio anterior de restauração](../evidencias/DEV-042/README.md)

Em caso de falha, consultar o [diagnóstico de PDF](deploy-pdf.md#5-diagnóstico-e-retorno) ou o [diagnóstico de R2](cloudflare-r2.md#diagnóstico). O ensaio de restauração deve ser repetido com o esquema atual antes do piloto.
