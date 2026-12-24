# Especificações por módulo

[Índice](../README.md) · [Estado atual](../planejamento/estado-atual.md) · [Pendências](../planejamento/pendencias.md)

As especificações complementam os requisitos e as regras. Os arquivos de solicitação mantêm o texto e os critérios recebidos. As instruções antigas de execução registram o contexto da entrega.

**Ordem de leitura em 23/12/2026.** Primeiro identifique o [fluxo habilitado na empresa](../planejamento/estado-atual.md#o-que-muda-conforme-a-empresa). Para novos pedidos conciliados, a DEV-ATD define a ficha, o número herdado e a edição após o encaminhamento. O PRD de preços define a classificação editável no rascunho comercial. A [RN-OS-002](../produto/BRD_2.md#6-ordem-de-serviço-e-planejamento-rf-06-rf-08) substitui a antiga opção por empresa. Toda nova OS exige proposta aprovada. As instruções originais em texto continuam disponíveis para consultar os requisitos e os cenários de aceite anteriores.

| Área | Especificação ou regra | Onde conferir |
|---|---|---|
| Administração e equipe | [Proprietário, perfis e atuação](administracao/SEND-PRD-Equipe-e-Permissoes-v1.0.md) · [Permissões de novos módulos](../engenharia/Arquitetura_Laravel_MVP.md#72-permissões-de-novos-módulos-e-funcionalidades) | [Equipe e perfis](../evidencias/Equipe-e-perfis/README.md) |
| Cadastros | [Busca e duplicidade](../evidencias/Cadastros/README.md) · [BRD, seções 3 e 4 e regras de instalações](../produto/BRD_2.md) | [Instalações, setores e movimentos](../evidencias/DEV-046-050/README.md) |
| Atendimento centralizado | [Ficha e ciclo documental](../SEND-PRD-Atendimento-Centralizado-v1.0.md) | [Transição por empresa](../evidencias/DEV-ATD/README.md) |
| Serviços e propostas | [Preços por classificação do serviço · PRD v1.0](comercial/SEND-PRD-Precos-por-Classificacao-v1.0.md) | [Verificação local](../evidencias/Precos-por-classificacao/README.md) |
| Solicitações | [Campos por tipo](comercial/SEND-DEV-029A.2-campos-na-solicitacao.txt) · [Atendimento e precificação](../planejamento/Planejamento_Desenvolvimento_MVP.md) | [Atendimento](../evidencias/DEV-029A/README.md) · [Instruções técnicas](../evidencias/DEV-029A.1/README.md) · [Campos](../evidencias/DEV-029A.2/README.md) |
| Propostas | [Proposta única](comercial/SEND-proposta-unica.txt) · [Localização por item vigente](../produto/BRD_2.md#5-propostas-comerciais-e-técnicas-rf-05) · [Regra anterior de 19/12](comercial/SEND-localizacao-na-proposta.txt) | [Formulário](../evidencias/Proposta-unica/README.md) · [Localização](../evidencias/Localizacao-na-proposta/README.md) |
| Custódia e OS | [Recebimento na solicitação](operacao/SEND-recebimento-na-solicitacao.txt) · [BRD, seções 6 a 8](../produto/BRD_2.md) | [Custódia](../evidencias/Recebimento-na-solicitacao/README.md) · [Aceite](../evidencias/DEV-031/README.md) · [Encerramento](../evidencias/DEV-028/README.md) |
| Integrações | [SMTP e Chait](integracoes/DEV-INT-01-integracoes.md) · [Envio de propostas](integracoes/DEV-INT-02-envio-de-propostas.md) | [Teste de canal](../evidencias/DEV-INT-01/README.md) · [Entrega e revalidação](../evidencias/DEV-INT-02/README.md) |
| Certificados e numeração | [BRD, seções 9, 10 e 13](../produto/BRD_2.md) | [Modelos](../evidencias/DEV-032/README.md) · [Importação](../evidencias/DEV-033/README.md) · [Numeração](../evidencias/DEV-013/README.md) |
| Portal e prazos | [BRD, seções 11 e 12](../produto/BRD_2.md) | [Portal](../evidencias/DEV-036/README.md) · [ZIP](../evidencias/DEV-037/README.md) · [Intervenções](../evidencias/DEV-038/README.md) |
