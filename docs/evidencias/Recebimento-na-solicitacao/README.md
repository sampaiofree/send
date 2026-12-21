# Recebimento na solicitação e criação da OS após o aceite

A [decisão aprovada](../../modulos/operacao/SEND-recebimento-na-solicitacao.txt) atualiza RN-OS-002, RN-EXE-005, CA-03/05, CT-04/08 e DEV-017/029A/031. As evidências anteriores descrevem o fluxo vigente na data de cada homologação.

## Como conferir

1. Em Configurações → Empresa, confirme **Exigir proposta aprovada para criar uma OS**. Em Comercial → Solicitações, salve o rascunho. No detalhe, escolha **Registrar recebimento** e selecione dois instrumentos do cliente. Anexe uma foto fictícia. Verifique a situação de cada equipamento em Operacional → Recebimento de equipamentos.
2. Encaminhe a solicitação, gere a proposta e emita. Confira que ainda não há OS nem número de OS. O perfil com consulta de solicitações e registro de custódia continua podendo receber uma entrega parcial sem visualizar preços.
3. Registre o aceite vigente. Confira uma única OS em rascunho e os mesmos eventos e anexo na lista filtrada pela OS. O planejamento contém somente o escopo aprovado. A primeira liberação atribui o número da OS.
4. Devolva um equipamento por vez e confira a situação na solicitação e na OS. Depois de destinar os serviços e documentos, o fechamento deve continuar bloqueado se houver devolução pendente.
5. Para uma proposta direta ainda sem aceite, use **Iniciar solicitação de recebimento**. A solicitação aparece como **Vinculada à proposta**. O comercial cria esse vínculo uma única vez. A equipe de recebimento pode registrar as entregas sem editar a proposta.
6. Confira separadamente o cancelamento da solicitação, a recusa e o vencimento da proposta. Em cada caso, localize o equipamento e devolva-o sem OS. Uma devolução já registrada deve continuar visível caso haja aceite posterior.

## Integridade e legado

A [migração 000054](../../../database/migrations/2026_12_19_000054_receive_equipment_on_customer_requests.php) preserva as configurações e as entradas anteriores. Cada evento possui uma única origem. A visão MySQL usa somente os vínculos explícitos entre solicitação, proposta e OS aceita. O usuário da migração precisa poder criar a visão. A reversão é protegida quando já há registros que dependem da nova estrutura.

Rascunhos antigos sem vínculo continuam consultáveis e admitem devolução. Rascunhos já vinculados permanecem na mesma OS ao registrar o aceite. Empresas que permitem criação direta mantêm as permissões e justificativas existentes.

## Testes automatizados

- [Custódia](../../../tests/Feature/Custody/AssetCustodyTest.php) cobre cadastro rápido, entrega parcial, remoção de linha, cancelamento, nova entrada, autorização e integridade de origem e evidências.
- [Integração comercial](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) cobre criação bloqueada, legado, vínculo de proposta direta, recusa, vencimento, devolução anterior ao aceite, liberação e encerramento.
- [Concorrência](../../../tests/Feature/CustomerRequests/RequestConversionConcurrencyTest.php) usa pares de processos PHP com conexões MySQL independentes para receber, converter e registrar o mesmo aceite. O resultado esperado é uma entrada, uma proposta, uma decisão e uma OS.

## Verificação local em 20/12/2026

A suíte no PHP 8.5.1 com MySQL 8.4 em `send_test`, Redis em 6380 e Chrome local passou em 311 testes e 5.011 asserções. O limite de memória do processo de teste foi de 512 MB. Após o ajuste do texto do painel móvel e a ampliação do cenário com dois serviços no mesmo instrumento, passaram os 12 testes de custódia e política de recebimento, com 166 asserções. Pint, build, validação do Composer e requisitos do lock passaram.

O Chrome abriu as páginas autenticadas de teste em 1440 e 390 px, com requisições Livewire processadas pelo Laravel de testes. Conferidos o [painel da solicitação](solicitacao-desktop.png), o [histórico por teclado](historico-celular.png), a [listagem](listagem-celular.png) e a [escolha da origem](recebimento-celular.png). Escape abriu a confirmação de descarte na solicitação e um segundo Escape preservou a observação. Gravações, aceite e devoluções foram validados nos testes de integração. As capturas usam dados fictícios.
