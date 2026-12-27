# Especificações por módulo

[Índice](../README.md) · [Estado atual](../planejamento/estado-atual.md) · [Pendências](../planejamento/pendencias.md) · [Homologação](../planejamento/homologacao.md)

[Administração e cadastros](#administração-e-cadastros) · [Atendimento e comercial](#atendimento-e-comercial) · [Operação, certificados e portal](#operação-certificados-e-portal) · [Perguntas para a SEND](../planejamento/perguntas.md)

## Regras que orientam a leitura

- **Atendimento e OS.** A [navegação depende da empresa](../planejamento/estado-atual.md#o-que-muda-conforme-a-empresa). Em todas elas, o primeiro aceite válido gera uma única OS em **Aguardando abertura**. **Abrir OS** inicia o planejamento e atribui a coordenação inicial. A liberação é manual. A [RN-OS-002](../produto/BRD_2.md#6-ordem-de-serviço-e-planejamento-rf-06-rf-08) substitui a antiga opção por empresa.
- **Execução e elaboração.** As [decisões D01 a D10](atendimento/SEND-PRD-Atendimento-Execucao-Certificados-v1.0.md#decisões-e-regras-de-negócio) substituem a parte das seções 9 e 10 e dos critérios AC25 a AC29 de Execução que previa envio combinado ou elaboração antecipada. O técnico conclui o serviço e um elaborador autorizado inicia o documento em outra etapa.
- **Importação.** O PDF externo de uma execução atual segue o fluxo da DEV-033. Para registrar certificados emitidos no sistema anterior, use o fluxo do acervo.
- Os arquivos de solicitação em texto preservam critérios e instruções de sua época. Consulte as regras vigentes e a situação local antes de retomar uma tarefa.

## Administração e cadastros

| Área | Especificação ou regra | Onde conferir |
|---|---|---|
| Primeiro acesso | [Cadastro da empresa e do proprietário](../operacao/primeiro-deploy.md#3-cadastro-da-empresa-e-primeiro-acesso) | [Configuração inicial](../evidencias/Configuracao-inicial/README.md) |
| Empresa | [Rodapé padrão, acreditação e responsabilidade técnica · campos ocultos e reativação](administracao/campos-ocultos-da-empresa.md) | [Formulário e preservação dos dados](../evidencias/Empresa/README.md#configurações-documentais) |
| Administração e equipe | [Proprietário, perfis e atuação](administracao/SEND-PRD-Equipe-e-Permissoes-v1.0.md) · [Permissões de novos módulos](../engenharia/Arquitetura_Laravel_MVP.md#72-permissões-de-novos-módulos-e-funcionalidades) | [Equipe e perfis](../evidencias/Equipe-e-perfis/README.md) |
| Cadastros | [Menu do cliente](cadastros/menu-do-cliente.md) · [Verificação do menu](../evidencias/DEV-009A/README.md) · [Busca e duplicidade](../evidencias/Cadastros/README.md) · [BRD, seções 3 e 4 e regras de instalações](../produto/BRD_2.md) | [Localização simplificada](../evidencias/Cadastros/localizacao.md) · [Registro anterior de instalações, setores e movimentos](../evidencias/DEV-046-050/README.md) |

## Atendimento e comercial

| Área | Especificação ou regra | Onde conferir |
|---|---|---|
| Atendimento centralizado | [Ficha e ciclo documental](atendimento/SEND-PRD-Atendimento-Centralizado-v1.0.md) | [Transição por empresa](../evidencias/DEV-ATD/README.md) |
| Serviços e equipamentos | [Quantidade, vínculos e recebimento](atendimento/SEND-PRD-Servicos-e-Equipamentos-v1.0.md) | [Listas e vínculos](../evidencias/Servicos-e-equipamentos/README.md) · [Edição por linha](../evidencias/Acoes-por-linha/README.md) · [Recibos](../evidencias/DEV-ATD/recibos-de-entrega.md) |
| Serviços e propostas | [Preços por classificação do serviço · PRD v1.0](comercial/SEND-PRD-Precos-por-Classificacao-v1.0.md) | [Verificação local](../evidencias/Precos-por-classificacao/README.md) |
| Solicitações | [Campos por tipo](comercial/SEND-DEV-029A.2-campos-na-solicitacao.txt) · [Atendimento e precificação](../planejamento/Planejamento_Desenvolvimento_MVP.md) | [Atendimento](../evidencias/DEV-029A/README.md) · [Instruções técnicas](../evidencias/DEV-029A.1/README.md) · [Campos](../evidencias/DEV-029A.2/README.md) |
| Revisão e cancelamento da proposta | [Respostas e impacto na OS](../planejamento/estado-atual.md#proposta-e-ordem-de-serviço) | [Revisão antes do aceite](../evidencias/DEV-ATD/README.md#revisão-antes-do-aceite) · [Cancelamento](../evidencias/DEV-ATD/README.md#cancelamento-da-proposta) |
| Propostas | [Proposta única](comercial/SEND-proposta-unica.txt) · [Localização por item vigente](../produto/BRD_2.md#5-propostas-comerciais-e-técnicas-rf-05) · [Regra anterior de 19/12](comercial/SEND-localizacao-na-proposta.txt) | [Formulário](../evidencias/Proposta-unica/README.md) · [Localização](../evidencias/Localizacao-na-proposta/README.md) |
| Integrações | [SMTP e Chait](integracoes/DEV-INT-01-integracoes.md) · [Envio de propostas](integracoes/DEV-INT-02-envio-de-propostas.md) | [Teste de canal](../evidencias/DEV-INT-01/README.md) · [Entrega e revalidação](../evidencias/DEV-INT-02/README.md) |

## Operação, certificados e portal

| Área | Especificação ou regra | Onde conferir |
|---|---|---|
| Custódia e OS | [Recebimento na solicitação](operacao/SEND-recebimento-na-solicitacao.txt) · [BRD, seções 6 a 8](../produto/BRD_2.md) | [Custódia](../evidencias/Recebimento-na-solicitacao/README.md) · [Aceite](../evidencias/DEV-031/README.md) · [Encerramento](../evidencias/DEV-028/README.md) |
| Abertura e coordenação | [Regras da OS](../produto/BRD_2.md#6-ordem-de-serviço-e-planejamento-rf-06-rf-08) | [Aceite obrigatório](../evidencias/DEV-031/aceite-obrigatorio.md) · [Abrir OS](../evidencias/DEV-031/abertura-os.md) · [Coordenador](../evidencias/DEV-014/coordenador.md) |
| Execução | [Serviços, atribuição e conclusão](operacao/SEND-PRD-Execucao-de-Servicos-v1.0.md) | [Cenários de execução](../evidencias/Execucao-de-servicos/README.md) · [Tabela de serviços](../evidencias/Execucao-tabela/README.md) |
| Certificados e laudos | [Da conclusão à elaboração no Atendimento](atendimento/SEND-PRD-Atendimento-Execucao-Certificados-v1.0.md) | [Fila e edição](../evidencias/Atendimento-documentos/README.md) · [Aprovação](../evidencias/DEV-020/README.md) · [Publicação](../evidencias/DEV-021/README.md) |
| Certificados e numeração | [BRD, seções 9, 10 e 13](../produto/BRD_2.md) | [Modelos](../evidencias/DEV-032/README.md) · [PDF da execução](../evidencias/DEV-033/README.md) · [Numeração](../evidencias/DEV-013/README.md) |
| Etiqueta de calibração | [Prova individual após publicação](certificados/etiqueta-de-calibracao.md) | [Lista e impressão](../evidencias/Etiqueta-de-calibracao/2026-12-27/README.md) · [Modelo de referência](../evidencias/Etiqueta-de-calibracao/README.md) |
| Acervo anterior | [Importação de certificados já emitidos](certificados/SEND-PRD-Importacao-de-Certificados-v1.0.md) | [Numeração, versões e acesso](../evidencias/Importacao-de-certificados/README.md) |
| Portal do cliente | [Contatos, convites e acesso aos documentos](portal/SEND-PRD-Portal-do-Cliente-Multiusuario-v1.0.md) | [Portal multiusuário](../evidencias/Portal-multiusuario/README.md) · [ZIP](../evidencias/DEV-037/README.md) |
| Vencimentos | [Próximas intervenções](../produto/BRD_2.md#11-próximas-intervenções-rf-12) | [Prazos do serviço](../evidencias/DEV-018/README.md#periodicidade-do-serviço-e-confirmação-na-execução) · [Filtros](../evidencias/DEV-038/README.md) |
