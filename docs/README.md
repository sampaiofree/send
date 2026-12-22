# Documentação do SEND

**22 de dezembro de 2026** · Gestão de serviços, inspeções e certificados · Cliente piloto SEND

[O que funciona hoje](planejamento/estado-atual.md) · [O que falta decidir ou entregar](planejamento/pendencias.md) · [Evidências](evidencias/README.md)

[Atendimento centralizado · PRD v1.0](SEND-PRD-Atendimento-Centralizado-v1.0.md) · [Implementação e verificação local](evidencias/DEV-ATD/README.md)

## Por onde começar

| Objetivo | Leitura recomendada |
|---|---|
| Entender o produto, o piloto e seus limites | [PRD e critérios de aceite](produto/PRD_1.md) · [BRD e regras de negócio](produto/BRD_2.md) |
| Consultar os códigos e os nomes exibidos em cada etapa | [Catálogo de status do atendimento e dos certificados](produto/Catalogo_de_Status.md) |
| Revisar um fluxo já entregue | [Estado por requisito](planejamento/estado-atual.md) · [Especificações por módulo](modulos/README.md) · [Roteiro da SEND](evidencias/DEV-043/README.md) |
| Priorizar o que falta | [Pendências e decisões](planejamento/pendencias.md) · [Fases, tickets e definição de pronto](planejamento/Planejamento_Desenvolvimento_MVP.md) |
| Desenvolver no projeto | [Instruções](../AGENTS.md) · [Ambiente local](../README.md) · [Arquitetura e ADRs](engenharia/Arquitetura_Laravel_MVP.md) |
| Conferir dados e relações | [Modelo lógico](engenharia/Modelagem_Banco_Dados_MVP.md) · [Tabelas físicas por domínio](engenharia/schema.md) |
| Criar ou revisar uma tela | [Mapa de navegação](ux/Mapa_Telas_Navegacao_MVP.md) · [Padrões de interface](ux/README.md) · [Cadastros rápidos](engenharia/Cadastros_Rapidos_Filament.md) |
| Localizar uma entrega antiga | [Índice das evidências](evidencias/README.md) · [Registros históricos](historico/README.md) |

## Como interpretar os documentos

O PRD identifica os requisitos funcionais (RF) e os critérios de aceite (CA). O BRD relaciona regras de negócio (RN), cenários de teste (CT) e pontos de validação (PV). Os tickets DEV registram o trabalho planejado. As decisões técnicas ficam na arquitetura (ADR). Os marcos G02 a G07 organizam a liberação do piloto.

A cobertura local descreve a versão examinada. Regras aprovadas continuam válidas mesmo quando há diferença no código. Divergências exigem análise da regra ou validação aplicável. Uma captura ou um teste local comprova apenas o cenário registrado.

## Manutenção

1. Ao alterar uma funcionalidade, atualizar a regra, o módulo, o mapa de telas e a referência técnica afetados. Evitar copiar o conteúdo integral entre documentos.
2. Rever [estado atual](planejamento/estado-atual.md) e [pendências](planejamento/pendencias.md). Registrar responsável, data, ambiente e evidência quando houver homologação.
3. Guardar capturas e relatórios por entrega em `evidencias/`. Manter os caminhos das evidências já referenciadas e apontar o índice para a entrega mais recente.
4. Guardar instruções superadas e registros datados em `historico/`. Ao mover arquivos, conferir links relativos, âncoras e caminhos do [AGENTS.md](../AGENTS.md).
