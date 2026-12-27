# Documentação do SEND

Gestão de serviços de inspeção e certificados · Revisão de 27/12/2026

[Perguntas para a SEND](planejamento/perguntas.md) · [Estado atual](planejamento/estado-atual.md) · [Pendências e decisões](planejamento/pendencias.md) · [Módulos](modulos/README.md) · [Roteiro de homologação](planejamento/homologacao.md) · [Operação](operacao/README.md) · [Evidências](evidencias/README.md)

## Planejamento e produto

| Para | Consulte |
|---|---|
| Preparar a reunião com o cliente | [Sete perguntas com exemplos](planejamento/perguntas.md) · [Decisões prioritárias](planejamento/pendencias.md#decisões-prioritárias) |
| Planejar a próxima entrega | [Cobertura por requisito](planejamento/estado-atual.md#cobertura-por-requisito) · [Lacunas de implementação](planejamento/pendencias.md#1-lacunas-de-implementação) · [Fases, tarefas e critérios de conclusão](planejamento/Planejamento_Desenvolvimento_MVP.md) |
| Avaliar a segurança dos anexos | [Briefing antimalware · 14 propostas em aberto](planejamento/briefing-antimalware.md) |
| Preparar o piloto | [Cenários de aceite](planejamento/homologacao.md) · [Roteiro consolidado DEV-043](evidencias/DEV-043/README.md) · [Guias de operação](operacao/README.md) |

## Instalação e operação

| Para | Consulte |
|---|---|
| Instalar do zero e cadastrar a primeira empresa | [Primeiro deploy, Super Admin pelo terminal e primeiro acesso do proprietário](operacao/primeiro-deploy.md) |
| Configurar o Cloudflare R2 | [Configuração inicial](operacao/cloudflare-r2.md) · [Bucket de uma nova empresa](operacao/cloudflare-r2.md#nova-empresa) · [Diagnóstico](operacao/cloudflare-r2.md#diagnóstico) |
| Instalar e validar geração e importação de PDFs | [Chrome, Puppeteer, qpdf, filas, testes após o deploy e diagnóstico](operacao/deploy-pdf.md) |

## Regras e módulos

| Para | Consulte |
|---|---|
| Entender o produto e as regras | [Requisitos e critérios de aceite](produto/PRD_1.md) · [Regras de negócio e decisões em aberto](produto/BRD_2.md) · [Catálogo de status](produto/Catalogo_de_Status.md) |
| Acompanhar um atendimento | [Ficha e numeração](modulos/atendimento/SEND-PRD-Atendimento-Centralizado-v1.0.md) · [Serviços e equipamentos](modulos/atendimento/SEND-PRD-Servicos-e-Equipamentos-v1.0.md) · [Abertura da OS](evidencias/DEV-031/abertura-os.md) |
| Executar serviços e preparar documentos | [Execução por serviço](modulos/operacao/SEND-PRD-Execucao-de-Servicos-v1.0.md) · [Conclusão técnica e elaboração](modulos/atendimento/SEND-PRD-Atendimento-Execucao-Certificados-v1.0.md) |
| Consultar o acervo e o acesso do cliente | [Certificados já emitidos](modulos/certificados/SEND-PRD-Importacao-de-Certificados-v1.0.md) · [Portal multiusuário](modulos/portal/SEND-PRD-Portal-do-Cliente-Multiusuario-v1.0.md) |
| Imprimir uma prova de etiqueta | [Condições e medidas](modulos/certificados/etiqueta-de-calibracao.md) · [Identificação a confirmar](planejamento/perguntas.md#7-qual-identificação-do-equipamento-vai-na-etiqueta) |

## Desenvolvimento e evidências

| Para | Consulte |
|---|---|
| Desenvolver no projeto | [Instruções](../AGENTS.md) · [Ambiente local](../README.md) · [Arquitetura e decisões técnicas](engenharia/Arquitetura_Laravel_MVP.md) · [Modelo lógico](engenharia/Modelagem_Banco_Dados_MVP.md) · [Esquema físico](engenharia/schema.md) |
| Criar ou revisar uma tela | [Mapa de navegação](ux/Mapa_Telas_Navegacao_MVP.md) · [Padrões de interface](ux/README.md) · [Cadastros rápidos](engenharia/Cadastros_Rapidos_Filament.md) |
| Investigar uma entrega anterior | [Testes e capturas por área](evidencias/README.md) · [Registros históricos](historico/README.md) |

## Como interpretar os documentos

O PRD define os requisitos funcionais (RF) e critérios de aceite (CA). O BRD reúne regras de negócio (RN), cenários de teste (CT) e pontos de validação (PV). Os documentos dos módulos detalham as decisões de cada fluxo. O planejamento identifica as entregas (DEV) e os marcos de liberação do piloto. A arquitetura registra as decisões técnicas (ADR).

O estado atual descreve a implementação local. Os relatórios de testes valem para o cenário e o ambiente registrados. A homologação pela SEND e a implantação exigem registros próprios.

## Onde registrar mudanças

1. Guarde novas especificações em `modulos/<área>/` e inclua um link no [índice de módulos](modulos/README.md). Na raiz de `docs/`, mantenha este guia.
2. Atualize as regras, as telas e as referências técnicas afetadas. Confira [permissões e categorias](engenharia/Arquitetura_Laravel_MVP.md#72-permissões-de-novos-módulos-e-funcionalidades) e o [checklist de entrega](planejamento/Planejamento_Desenvolvimento_MVP.md#verificação-de-permissões-antes-da-entrega).
3. Guarde os guias de instalação e suporte em `operacao/`. Registre o comportamento entregue no estado atual, o trabalho restante nas pendências e os cenários de aceite no roteiro. Acrescente cada item à seção correspondente.
4. Guarde testes e capturas em `evidencias/<entrega>/`. Registre data, ambiente, responsável e resultado do aceite quando houver. Preserve os registros anteriores em seus caminhos e use `historico/` para material superado.
5. Ao mover um documento, confira os links e as âncoras de entrada e saída, inclusive no README do projeto e no AGENTS.md.
