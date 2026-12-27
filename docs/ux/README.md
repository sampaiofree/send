# Interface e navegação

[Índice](../README.md) · [Mapa de telas](Mapa_Telas_Navegacao_MVP.md) · [Pendências](../planejamento/pendencias.md) · [Roteiro de homologação](../planejamento/homologacao.md)

**Revisão de 27/12/2026.** Consulte os [menus](Mapa_Telas_Navegacao_MVP.md#3-superfícies-e-menus) para identificar o caminho disponível por empresa e perfil. O [inventário de rotas](Mapa_Telas_Navegacao_MVP.md#4-inventário-de-telas-internas) inclui os endereços anteriores à centralização. As telas e capturas refletem a data de cada entrega.

## Onde conferir cada tarefa

| Tarefa | Referência da interface | Verificação local |
|---|---|---|
| Entrar e configurar a empresa | [Primeiro acesso](Mapa_Telas_Navegacao_MVP.md#32-administração-saas--admin) · [Configuração inicial](Mapa_Telas_Navegacao_MVP.md#5-visão-geral-e-prioridades-por-perfil) | [Senha temporária](../evidencias/Primeiro-acesso/README.md) · [Etapas](../evidencias/Configuracao-inicial/README.md) · [Avisos](../evidencias/Avisos-configuracoes/README.md) |
| Consultar o trabalho da equipe | [Resumo da operação](Mapa_Telas_Navegacao_MVP.md#filas-da-visão-geral) · [Perfis e atuação](Mapa_Telas_Navegacao_MVP.md#cfg-04-e-atuação-por-perfil) | [Visão geral](../evidencias/DEV-039.1/resumo/README.md) · [Equipe](../evidencias/Equipe-e-perfis/README.md) · [Auditoria](../evidencias/Auditoria/README.md) |
| Cadastrar cliente, equipamento ou serviço | [Cadastros](Mapa_Telas_Navegacao_MVP.md#6-clientes-e-equipamentos) · [Atalhos de cadastro](../engenharia/Cadastros_Rapidos_Filament.md) | [Busca e duplicidade](../evidencias/Cadastros/README.md) · [Ficha do cliente](../evidencias/DEV-009A/README.md) · [Campos](../evidencias/UX-campos/README.md) |
| Acompanhar um atendimento | [Ficha](Mapa_Telas_Navegacao_MVP.md#atendimento-centralizado) · [Status e avanço](../produto/Catalogo_de_Status.md) | [Etapas por perfil](../evidencias/UX-por-perfil/README.md) · [Edição no resumo](../evidencias/Revisao-visual/README.md#edição-no-resumo) |
| Negociar e liberar a OS | [Proposta e OS](Mapa_Telas_Navegacao_MVP.md#proposta-e-ordem-de-serviço) · [Preços por classificação](../modulos/comercial/SEND-PRD-Precos-por-Classificacao-v1.0.md) | [Preços](../evidencias/Precos-por-classificacao/README.md) · [Envio e resposta](../evidencias/DEV-ATD/README.md#envio-e-resposta-da-proposta) · [Abertura da OS](../evidencias/DEV-031/abertura-os.md) |
| Executar e elaborar o documento | [Execução e certificados](Mapa_Telas_Navegacao_MVP.md#execução-e-documentos-no-atendimento) | [Tabela de serviços](../evidencias/Execucao-tabela/README.md) · [Fila e editor](../evidencias/Atendimento-documentos/README.md) · [Etiqueta](../evidencias/Etiqueta-de-calibracao/2026-12-27/README.md) |
| Compartilhar um certificado | [Portal e verificação pública](Mapa_Telas_Navegacao_MVP.md#10-portal-e-validação-pública) · [Comunicações](Mapa_Telas_Navegacao_MVP.md#11-configurações-e-administração) | [Ativação](../evidencias/Portal-multiusuario/ativacao.md) · [Meus certificados](../evidencias/Portal-multiusuario/lista/README.md) |

## Como revisar uma tela

1. Identificar a tarefa principal e consultar o [padrão visual SEND](../../AGENTS.md#padrão-visual-send-para-novas-telas-e-alterações-de-frontend), o [tema do painel](../../resources/css/filament/app/theme.css) e as regras de [alertas e descarte](Mapa_Telas_Navegacao_MVP.md#padronização-global-de-alertas-e-feedback-visual).
2. Conferir as telas reais no computador e no celular. Cobrir teclado, foco, tema escuro, textos longos, estados vazios, erros, operações em curso e saída com alterações pendentes.
3. Registrar o cenário e as limitações junto à entrega. O [inventário visual](../evidencias/Revisao-visual/inventario.md) é um diagnóstico inicial. Conferir as [mudanças verificadas](../evidencias/Revisao-visual/README.md) antes de tratar uma sugestão como pendência.

## Referências de desenho e revisões anteriores

| Referência | Aplicação | Evidência |
|---|---|---|
| Tema dos painéis | Seletor no menu do usuário, modo claro inicial e opção de acompanhar o sistema | [Desktop e celular](../evidencias/Temas/README.md) |
| [UX 2.0](SEND-UX-2.0.md) | Diretrizes iniciais de simplificação | [Revisão transversal](../evidencias/DEV-040/README.md) |
| [UX 2.1](SEND-PRD-UX-2.1/SEND-PRD-UX-2.1.md) | Linguagem visual e exemplos de solicitação, visão geral e cliente | [Comparações](../evidencias/UX-2.1/README.md) |
| [UX 2.2](SEND-PRD-UX-2.2-Exibicao-Progressiva.md) | Campos condicionais, foco, mensagens e navegação | [Verificação por cenário](../evidencias/UX-2.2/README.md) |
| UX 2.3 | Itens editáveis em Solicitações, Propostas e planejamento da OS. Conferir quando a alteração é gravada na [ficha](Mapa_Telas_Navegacao_MVP.md#proposta-e-ordem-de-serviço). | [Primeira entrega](../evidencias/UX-2.3/README.md) · [Itens na ficha](../evidencias/DEV-ATD/README.md) |
| [Revisão de rótulos](SEND-revisao-de-rotulos.md) | Sugestões de texto por tela, sujeitas a revisão funcional | [Mapa vigente](Mapa_Telas_Navegacao_MVP.md) |

O pacote UX 2.1 reúne o documento e as três imagens de referência na mesma pasta. Os exemplos originais usam dados fictícios.
