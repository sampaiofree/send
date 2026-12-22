# O que está implementado no SEND

O [catálogo de status](../produto/Catalogo_de_Status.md) reúne os códigos, rótulos e significados da solicitação, da proposta, da OS, das revisões da OS e dos certificados.

## Atendimento centralizado · 22/12/2026

**Recebimentos e devoluções** concentra as movimentações na ficha nas empresas ativadas. **Certificados** mostra os serviços da OS, permite iniciar ou continuar o trabalho autorizado e mantém o acesso ao PDF vigente durante uma revisão. A central global de certificados permanece disponível. [Verificação local](../evidencias/DEV-ATD/README.md#custódia-e-certificados-na-ficha)

**Fluxo** fica entre Atendimento e Itens. A ficha apresenta marcos conectados, etapa atual, indicadores, custódia, documentação e pendências por acesso. Usa as permissões e os registros existentes. [Cenários e capturas locais](../evidencias/DEV-ATD/README.md#fluxo-do-atendimento)

O atendimento possui status próprio, filtro e encerramento manual. As permissões de conclusão e de cancelamento após proposta ficam em **Atendimentos**. O cancelamento da OS fica em **Ordens de serviço** e preserva as devoluções. [Status global](../evidencias/DEV-ATD/README.md#status-global)

A ficha em **Aguardando proposta** permite ajustes de dados e itens pelo gestor da solicitação, preservando o cliente e os equipamentos de cada cliente. As alterações documentais exigem confirmação antes da primeira gravação e quando passam a afetar a OS. Acompanhamento interno e planejamento impresso são independentes. [Edição e revisões](../evidencias/DEV-ATD/README.md#edição-e-revisões)

**Itens** abre a tabela da ficha com uma linha por equipamento e serviço. Quantidade e valor admitem edição direta quando permitida. O painel lateral reúne os demais campos. Salvar uma linha preserva as mudanças pendentes nas outras. [Tabela e painel lateral](../evidencias/DEV-ATD/README.md#tabela-da-aba-itens)

**Atendimento** reúne os anexos privados da solicitação e permite encaminhar ao comercial e cancelar no próprio bloco do cliente. Os blocos autorizados começam abertos e podem ser recolhidos. Na abertura por solicitação, a seleção do cliente revela os campos de **Dados do cliente** e **Informações do atendimento**. A data desejada fica disponível na edição do pedido salvo. O [solicitante obrigatório](../evidencias/DEV-ATD/README.md#solicitante-na-abertura) é selecionado automaticamente quando há só um contato ativo. [Salvar e ir para Itens](../evidencias/DEV-ATD/README.md#novo-atendimento) abre a ficha com o pedido em rascunho e a lista de itens vazia. [Verificação local](../evidencias/DEV-ATD/README.md#pedido-e-anexos-na-ficha)

**Editar** aparece nos blocos autorizados de Atendimento e Itens e nas folhas editáveis de Proposta e Ordem de serviço. Salvar ou cancelar a edição retorna à aba de origem. A ficha mostra o solicitante e o local em elaboração sem alterar a revisão emitida. [Evidências de edição](../evidencias/DEV-ATD/README.md#edição-por-bloco-e-por-aba)

**Itens** fica logo abaixo de **Fluxo** na lateral e reúne os equipamentos e serviços. Os dados do cliente e do solicitante continuam na aba inicial. A consulta respeita as permissões já existentes. [Verificação local](../evidencias/DEV-ATD/README.md#itens-na-lateral-do-atendimento)

Na demonstração local da Atlas com exigência de aprovação, **Atendimentos** exclui as OS diretas da consulta do painel. A conferência local passou de 30 para 12 fichas, preservando os registros e a numeração. [Verificação](../evidencias/DEV-ATD/README.md#os-diretas-na-demonstração-atlas)

**Ordem de serviço** fica abaixo de **Proposta** para os perfis autorizados. Mostra a folha durante a espera pelo aceite, permite confirmar a liberação inicial do rascunho apto e identifica a revisão vigente. O PDF oficial mantém o modelo atual. [Campos e verificação local](../evidencias/DEV-ATD/README.md#folha-da-ordem-de-serviço-no-atendimento)

**Proposta → Informações** e **Itens** compartilham o card e o painel de **Equipamentos e serviços**. Na proposta, **Aplicar** atualiza os totais e a gravação ocorre com o formulário. Em **Itens**, a gravação continua por linha. **Visualizar** mantém o título e as abas alinhados à ficha e mostra a folha salva centralizada, com **Gerar proposta**. O acesso pelo botão **Preparar proposta** permanece na ficha. [Campos, testes e capturas](../evidencias/DEV-ATD/README.md#folha-da-proposta-no-atendimento)

A ficha e os editores vinculados substituem o menu geral pelas áreas autorizadas do atendimento. O retorno recupera a lista com o estado anterior. O ajuste reutiliza as permissões e as rotas atuais, sem migração. [Verificação local e capturas](../evidencias/DEV-ATD/README.md#menu-lateral-do-atendimento)

A lista de Atendimentos reúne a abertura de solicitações e propostas em **Novo atendimento**. O formulário de destino depende das permissões existentes. A alteração é de navegação e dispensa migração.

A edição de itens usa linhas compactas e painel lateral. Na criação da solicitação, a lista de modalidades indica se o serviço ocorre dentro ou fora da SEND. A modalidade padrão é herdada pelos itens flexíveis, respeitando exceções manuais e as restrições do catálogo. A migração aditiva 000063 guarda o padrão e as escolhas individuais sem alterar emissões anteriores. A migração foi aplicada em `send_dev` e `send_test`. A conferência visual interativa no Herd segue pendente.

Implementação local condicionada à conciliação de cada empresa. Inclui identidade persistente, fila e ficha por acesso, alterações comerciais e de planejamento, preparo de revisões, links para operações especializadas e PDF privado de demonstração para novas liberações. Os testes usam a base isolada `send_test`.

[Especificação DEV-ATD](../SEND-PRD-Atendimento-Centralizado-v1.0.md) · [Evidências e limites](../evidencias/DEV-ATD/README.md)

[Índice](../README.md) · [Pendências para análise](pendencias.md) · [Planejamento e DoD](Planejamento_Desenvolvimento_MVP.md) · [Evidências](../evidencias/README.md)

**Revisão de 21/12/2026** · Repositório local com base em `276db8f` e alterações de trabalho. A análise cobre o código, as rotas registradas, o esquema local e as evidências disponíveis. Não houve inspeção do ambiente produtivo.

**Há fluxos locais do atendimento até a consulta do certificado.** O renderizador identifica os PDFs de proposta e de certificado como demonstração ou rascunho. A implantação do piloto ainda depende das decisões da SEND, da preparação dos fluxos externos e da validação da infraestrutura. “Local” significa que há implementação identificável. “Demonstração” indica que também há uma restrição de ambiente no caminho de uso. Cada linha descreve a parte encontrada, sem presumir aprovação de todos os critérios do requisito.

## Cobertura por requisito

| Requisito e entregas | Situação observada | Como conferir |
|---|---|---|
| RF-01 · DEV-001–007, 040 e equipe | **Local.** Empresas e vínculos isolados, painel SaaS, convite do proprietário, resolução de legado, atuação por perfil, papéis cumulativos, autorização técnica, configurações e logotipo privado. | [Equipe e perfis](../evidencias/Equipe-e-perfis/README.md) · [Autorização](../../tests/Feature/Authorization) |
| RF-02 · DEV-009, 046–047 | **Local.** Clientes, contatos, endereços, instalações, embarcações e catálogo de setores. O [cadastro rápido](../evidencias/DEV-009/README.md#cliente-e-contato-em-painéis-separados) separa o cliente e seus telefones da pessoa cadastrada em **Solicitante**. Convites de portal têm restrição própria. | [Clientes](../evidencias/DEV-009/README.md) · [Instalações](../evidencias/DEV-046-050/README.md) |
| RF-03 · DEV-010–011, 047–050 | **Local.** Tipos versionados, cadastro básico, complementação técnica, histórico de movimentos, localização e cópias documentais. | [Equipamentos](../evidencias/DEV-011-Ajustes/README.md) · [Localização](../../tests/Feature/Assets) |
| RF-04 · DEV-012 | **Local.** Serviços, categorias, preços sugeridos, compatibilidade e padrões de documentação. | [Catálogo](../evidencias/DEV-012/README.md) |
| RF-05 · DEV-029A, 029A.1, 029A.2, 029–031 | **Demonstração.** Solicitação opcional, anexos, instruções, campos por tipo, preços por acesso e conversão. Proposta direta ou originada do pedido, emissão, revisão, decisão manual e histórico. | [Solicitações](../../tests/Feature/CustomerRequests) · [Propostas](../../tests/Feature/Proposals) |
| RF-05 · DEV-INT-01/02 | **Local, com envio comercial restrito.** Configuração de SMTP e Chait, testes de canal, modelos, prévia, link revogável, confirmação por destinatário, fila e histórico. Entrega externa ainda precisa de prova. | [Integrações](../evidencias/DEV-INT-01/README.md) · [Compartilhamento](../evidencias/DEV-INT-02/README.md) |
| RF-06 · DEV-014–015, 027, 031, 049 | **Demonstração.** Criação direta condicionada à política comercial, rascunho no primeiro aceite, liberação, revisão, responsáveis, visitas e locais. | [Política comercial](../../app/Services/WorkOrders/CommercialPolicy.php) · [Integração](../../tests/Feature/Proposals/CommercialIntegrationTest.php) |
| RF-07 · DEV-015–017, 049–050 | **Demonstração.** Custódia por equipamento na solicitação salva, continuidade na OS, devolução, execução por item, anexos e registros técnicos. | [Custódia](../evidencias/Recebimento-na-solicitacao/README.md) · [Execução](../../tests/Feature/Executions) |
| RF-08 · DEV-025–028 | **Demonstração.** Comparativo, divergências, conciliação, evidências, revisões do planejamento, bloqueios por item e encerramento. | [Conciliação](../evidencias/DEV-026/README.md) · [Encerramento](../evidencias/DEV-028/README.md) |
| RF-09 · DEV-008, 019, 032–033, 050 | **Demonstração.** Dois modelos nativos para manômetro, acreditado e não acreditado. PDF externo com identidade e QR preparados previamente. O original incompatível permanece pendente. | [Modelos](../evidencias/DEV-032/README.md) · [PDF externo](../evidencias/DEV-033/README.md) |
| RF-10 · DEV-020–021, 024, 028 | **Demonstração.** Conferência, devolução, aprovação com habilitação, revalidação do conteúdo e publicação individual em fila. | [Publicação](../../app/Actions/Certificates/PublishCertificateRevision.php) · [Testes](../../tests/Feature/Certificates) |
| RF-11 · DEV-022, 034–035 | **Demonstração.** QR por revisão, consulta pública mínima, substituição, cancelamento e preservação do histórico. | [Verificação](../../app/Services/Certificates/PublicCertificateVerification.php) · [Cancelamento](../evidencias/DEV-035/README.md) |
| RF-12 · DEV-018, 038 | **Local.** Próxima intervenção por equipamento e serviço, histórico, cronologia e filtros. O consumo no portal é de demonstração. | [Intervenções](../../app/Services/Interventions) · [Filtros](../evidencias/DEV-038/README.md) |
| RF-13 · DEV-023, 036–037 | **Demonstração.** Convite por link, login, seleção de cliente, equipamentos, histórico, arquivos vigentes, ZIP privado e troca de senha autenticada. | [Portal](../evidencias/DEV-036/README.md) · [Lotes](../evidencias/DEV-037/README.md) |
| RF-14 · DEV-013 | **Local.** Séries, contadores, bloqueio transacional, separação por classificação e ajustes com motivo. | [Numeração](../../app/Services/Numbering) · [Testes](../../tests/Feature/Numbering) |
| RF-15 · DEV-004, 007, 039–041 | **Local.** Eventos administrativos e operacionais, consulta autorizada e autoria real durante atuação por perfil. | [Auditoria](../../app/Services/Audit/ActivityRecorder.php) · [Regressão](../evidencias/DEV-041/README.md) |
| RF-16 · DEV-005, 024, 039, 039.1, 040 e UX | **Local.** Painéis responsivos com [temas claro, escuro e do sistema](../evidencias/Temas/README.md), visão geral por perfil, formulários sob demanda, descarte protegido e exibição progressiva. Itens editáveis da UX 2.3 em Solicitações. | [Mapa](../ux/Mapa_Telas_Navegacao_MVP.md) · [Padrões e evidências](../ux/README.md) |

## Pontos em que o produto evoluiu

- **Perfis.** A titularidade pertence ao vínculo e independe do nome de qualquer perfil. O primeiro aceite cria Administrativo, Comercial e Técnico. As empresas existentes conservam os perfis anteriores. O seletor do titular não altera as atribuições. O painel apresenta somente as permissões delegáveis, agrupadas em nove categorias, com contadores, seleção em grupo e confirmação de impacto na exclusão. [Regras de equipe](../modulos/administracao/SEND-PRD-Equipe-e-Permissoes-v1.0.md)
- **Atendimento e comercial.** O atendimento sem acesso comercial preserva o sigilo dos valores. Quem pode criar propostas tem controles comerciais. Um pedido encaminhado pode ser precificado sem reescrever o atendimento. Salvar e gerar proposta exige as permissões correspondentes. [Testes de preços](../../tests/Feature/CustomerRequests/CustomerRequestTest.php) · [Conversão](../../tests/Feature/CustomerRequests/SaveAndGenerateProposalTest.php)
- **Proposta e OS.** Um formulário de proposta atende aos modelos de saída. O primeiro aceite válido cria a OS em rascunho quando necessário. A custódia pode preceder o aceite. A liberação e o registro da execução são decisões distintas. [Proposta única](../modulos/comercial/SEND-proposta-unica.txt) · [Recebimento](../modulos/operacao/SEND-recebimento-na-solicitacao.txt)
- **Documentos e filas.** O portal prepara o ZIP sob demanda e o agendador prevê a expiração dos lotes. Os jobs existentes tratam publicação, entrega de propostas e PDF de demonstração. Os nomes de jobs do desenho inicial estão no [histórico](../historico/arquitetura.md).
- **Fila de trabalho.** A central da OS reúne visitas e comparação. A consulta do QR usa `/certificate-verification/{token}`. O link da proposta usa `/p/{token}` e tem outra finalidade. [Rotas](../../routes/web.php)

## Operação e homologação

| Etapa | Último estado demonstrável no repositório |
|---|---|
| DEV-041 | [Regressão local e matriz de cenários](../evidencias/DEV-041/README.md). |
| DEV-042 | [Medições, backup e restauração locais](../evidencias/DEV-042/README.md). A cópia histórica é anterior às últimas migrations. |
| DEV-043 | [Roteiro preparado](../evidencias/DEV-043/README.md). Falta consolidar a decisão do responsável técnico e dos usuários-chave. |
| DEV-044–045 | Preparação produtiva, implantação piloto e verificação pós-release sem comprovação de conclusão. |

## Verificação local

A revisão considerou [rotas e telas](../ux/Mapa_Telas_Navegacao_MVP.md), Policies, Actions, Jobs e testes. Após a migração 000063, o [MySQL local](../engenharia/schema.md) tem 85 tabelas e 68 migrations aplicadas. A consulta `php artisan schedule:list` mostra `portal:expire-downloads` a cada dez minutos. A recuperação de envios tem [comando próprio](../../app/Console/Commands/RecoverProposalDeliveries.php).

Para conferir a regressão, use o banco isolado `send_test`, PHP 8.5, o build local e o Chrome indicado por `PDF_CHROME_PATH` e `PUPPETEER_EXECUTABLE_PATH`. A execução com Redis dedicado usa `PDF_TEST_REDIS=true` e `PDF_TEST_REDIS_PORT=6380`. O processo de testes de PDF pode exigir memória acima do limite padrão.

```sh
php artisan route:list
php artisan migrate:status
php artisan schedule:list
php -d memory_limit=768M vendor/bin/phpunit
```

**Regressão de 21/12/2026.** Na execução integral, 400 testes e 6.460 asserções, houve duas falhas no navegador durante a navegação lenta, em `FeedbackTest` e `ProposalSharingTest`. A repetição filtrada incluiu também `IntegrationSettingsTest` e passou com 3 testes e 59 asserções. A suíte completa não foi repetida.

A configuração de produção, o envio externo e o aceite da SEND não foram verificados nessa revisão.
