# DEV-024 — Jornada integrada e revisão de UX

Implementação local em homologação da jornada de OS direta e certificado nativo não acreditado, com dados sintéticos. RF-06/07/09/10/11/12/13, CA-03/05/06/08/09, UX-04/08/11/15/16. Os procedimentos técnicos e a exposição real permanecem sujeitos aos gates do MVP.

## Roteiro de homologação

A empresa fictícia Atlas possui uma nova jornada demonstrativa registrada no navegador.

1. [OS DEMO-OS-00306](http://send.test/app/ui-preview-atlas/work-orders/18?tab=planning). Criada na tela Nova ordem de serviço para um equipamento fictício. O recebimento foi registrado enquanto a OS ainda estava em rascunho. Uma tentativa de liberar com data futura retornou erro no campo; a autorização válida gerou a revisão 00.
2. [Execução JORN-601](http://send.test/app/ui-preview-atlas/work-orders/18/itens-execucao/9). Registro efetuado no celular, com classificação não acreditada, modalidade laboratório, data em 18/12/2026 e previsão de próxima intervenção em 18/06/2027.
3. [Equipamento JORN-601](http://send.test/app/ui-preview-atlas/assets/58). O certificado inicialmente incompleto foi impedido de avançar. As especificações foram complementadas pela tela dedicada e atualizadas no rascunho, preservando o vínculo à versão do tipo. Os valores de procedimento, condições, padrão e resultado foram preenchidos manualmente.
4. [Certificado DEMO-CN-00047/2026](http://send.test/app/ui-preview-atlas/certificates/4/revisions/0/edit). O candidato numerado foi conferido, aprovado e publicado pela fila Redis real. O prazo de intervenção passou a confirmado no equipamento.
5. [Central de execuções da OS](http://send.test/app/ui-preview-atlas/work-orders/18?tab=executions). Mostra o atalho e a situação do certificado publicado junto à ocorrência real. A situação da OS segue Em execução até a futura conciliação e o encerramento nas DEV-025–028.
6. [Verificação pública por QR](http://send.test/certificate-verification/10517a79-343e-43e3-95b8-96bdfa8f4e6c). Antes da publicação, o mesmo token retornou indisponibilidade. Após publicação, a revisão de demonstração apareceu vigente.
7. [Portal do cliente](http://send.test/portal/ui-preview-atlas/login). A conta fictícia `portal.atlas@send.test` permite consultar os certificados vigentes da Atlas. O novo certificado somente surgiu após a publicação; o documento DEMO-CN-00046/2026, ainda aprovado, continua fora da listagem. Foi comprovado o download do arquivo final exato.
8. [Recebimento e devolução](http://send.test/app/ui-preview-atlas/equipment-receipts?filters%5Bwork_order_id%5D%5Bvalue%5D=18). Após o serviço, a interface registrou condição conferida, liberação para devolução e devolução ao representante fictício. Os quatro eventos estão preservados no histórico.

## Integridade da jornada

O mesmo SHA-256 foi conferido no candidato aprovado, arquivo final e download autenticado pelo cliente:

`b4ad581c09fba68d75049b49c2ab8d50fa101ef57c820e01d575ba54078aa20a`

[PDF publicado](pdf-publicado.pdf) de demonstração, A4, uma página, rasterizado e conferido visualmente. O QR foi decodificado a partir do próprio PDF. O certificado vincula a revisão documental 00 à ocorrência real 9, equipamento 58 e OS 18, com próxima intervenção confirmada em 18/06/2027. A consulta ao banco confirmou uma execução, zero divergências, quatro eventos de custódia, uma solicitação de publicação concluída e o registro auditável de download do portal. A conta interna temporária de homologação foi desativada, com histórico preservado. A conta do cliente fictício permanece ativa.

## Evidências de interface

Chrome em desktop (1440 × 1000) e celular (390 × 844).

| Etapa | Evidência |
|---|---|
| Criação da OS | [Formulário](desktop-os-formulario.png), [rascunho](desktop-os-rascunho.png) |
| Recebimento | [Formulário](desktop-recebimento-formulario.png), [recebido](desktop-recebido.png) |
| Liberação | [Validação](desktop-liberacao-validacao.png), [processamento](desktop-liberacao-processando.png), [liberada](desktop-os-liberada.png) |
| Execução pelo celular | [Formulário](mobile-execucao-formulario.png), [executado](mobile-executado.png) |
| Completude técnica | [Pendências](desktop-certificado-pendencias.png), [especificações](desktop-especificacoes.png), [resultados](desktop-resultados-manual.png), [datas](desktop-certificado-datas.png) |
| Conferência/aprovação | [Conferência](desktop-certificado-conferencia.png), [aprovado](desktop-certificado-aprovado.png) |
| Publicação | [Processando](desktop-publicacao-processando.png), [publicado](desktop-certificado-publicado.png) |
| Central da OS | [Desktop](desktop-os-certificado-publicado.png), [celular](mobile-os-certificado-publicado.png), [consulta](desktop-os-consulta.png) |
| Planejamento revisado | [Desktop](desktop-planejamento-laboratorio.png), [celular](mobile-planejamento-laboratorio.png) |
| Próxima intervenção | [Desktop](desktop-prazo-confirmado.png), [celular](mobile-prazo-confirmado.png) |
| Portal | [Antes](desktop-portal-antes-publicacao.png), [desktop](desktop-portal-certificados.png), [celular](mobile-portal-certificados.png) |
| Verificação pública | [QR em celular](mobile-qr-publico.png) |
| Devolução | [Situação](desktop-custodia-devolvido.png), [histórico](desktop-custodia-historico.png) |

As capturas da criação e liberação documentam a interface antes do ajuste visual do planejamento; as capturas da aba Planejamento demonstram o estado final. Foi conferida a navegação por teclado na liberação, rejeição de data futura com preservação dos demais campos, botão desabilitado durante o processamento com latência de rede simulada, cancelamento do modal de descarte por Escape com dados da execução preservados, listagem vazia antes do recebimento, busca pela OS, ausência de rolagem horizontal e de diálogos nativos. O fluxo completo registrou a publicação via interface com feedback de processamento e atualização assíncrona da situação.

## Alterações de UX

- Certificado vinculado à execução aparece na própria central da OS, com número, situação e atalho, respeitando as permissões documentais. A aba Execuções concentra o registro por item e o registro adicional.
- Modalidade laboratório aparece no item planejado de forma autônoma; endereço/instalação cadastral no cabeçalho e local efetivo no registro de execução.
- Testes de link autorizado e ocultação para perfil operacional sem permissões de certificado, além de visibilidade da ação de registro por aba.

## Validações

- PHP 8.5.1, extensões, Composer e requisitos de plataforma verificados; MySQL 8.4.13 e Redis local. Nenhuma migration nova.
- Regressão inicial antes dos ajustes de UX: 215 testes e 2.484 asserções aprovadas.
- Regressão final após os ajustes de UX: 215 testes e 2.492 asserções aprovadas, com PHP 8.5, MySQL, Chrome e Redis.
- Pint, build Vite e verificação de whitespace aprovados.
- A interface do portal continua restrita à demonstração; a entrega de convite é manual enquanto o canal seguro de e-mail aguarda configuração. A eventual recuperação de senha global e o portal completo seguem o planejamento.

Homologação aprovada em 19/12/2026. DEV-025 autorizada na mesma data.
