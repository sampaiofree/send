<?php

namespace App\Filament\Support;

use Illuminate\Support\Str;

final class AuditCatalog
{
    /** @var array<string, array{string, string}> Title and historical meaning of each action. */
    public const EVENTS = [
        'tenant.created' => ['Empresa cadastrada', 'A empresa passou a ter um cadastro próprio na plataforma.'],
        'tenant.updated' => ['Cadastro da empresa atualizado', 'A administração da plataforma salvou os dados da empresa.'],
        'tenant.status_changed' => ['Situação da empresa alterada', 'A administração alterou a disponibilidade de acesso à empresa.'],
        'tenant.owner_defined' => ['Proprietário definido', 'Um integrante da equipe foi identificado como titular da empresa.'],
        'tenant.initial_password_reissued' => ['Senha temporária reemitida', 'Uma nova senha substituiu a anterior para o primeiro acesso.'],
        'tenant.first_access_completed' => ['Primeiro acesso concluído', 'O proprietário definiu a senha da conta.'],
        'administrator_invite.issued' => ['Convite de administração criado', 'A plataforma gerou um convite para administrar a empresa.'],
        'administrator_invite.claimed' => ['Convite de administração aceito', 'A pessoa convidada concluiu a ativação do acesso administrativo.'],
        'administrator_invite.revoked' => ['Convite de administração revogado', 'O convite perdeu a validade para ativar o acesso.'],
        'administrator_invite.delivery_failed' => ['Falha no envio do convite administrativo', 'Não foi possível enviar o convite de administração da empresa.'],
        'company.settings_updated' => ['Configurações da empresa salvas', 'A equipe salvou o cadastro ou as preferências da empresa.'],
        'company.logo_updated' => ['Logotipo atualizado', 'A empresa definiu a imagem para identificação e novos documentos.'],
        'company.proposal_defaults_updated' => ['Padrões da proposta atualizados', 'A equipe salvou os textos sugeridos na preparação de propostas.'],
        'company.message_customization_changed' => ['Edição de mensagens reconfigurada', 'A empresa alterou a permissão para adaptar mensagens antes do envio.'],
        'acting_mode.changed' => ['Modo de atuação alterado', 'O proprietário mudou as permissões usadas durante a sessão.'],
        'employee.created' => ['Usuário cadastrado', 'A empresa cadastrou um funcionário com perfil inicial e acesso por senha temporária.'],
        'employee.initial_password_reissued' => ['Senha temporária do funcionário substituída', 'A senha temporária anterior perdeu a validade.'],
        'employee.first_access_completed' => ['Primeiro acesso do funcionário concluído', 'O funcionário definiu sua senha pessoal.'],
        'employee.status_changed' => ['Acesso do colaborador alterado', 'A situação do vínculo com a empresa mudou.'],
        'employee_invite.issued' => ['Convite para a equipe criado', 'A empresa gerou um convite para ativar o acesso de um colaborador.'],
        'employee_invite.claimed' => ['Convite para a equipe aceito', 'O colaborador concluiu a ativação do vínculo com a empresa.'],
        'employee_invite.revoked' => ['Convite para a equipe revogado', 'O convite deixou de permitir a ativação do acesso.'],
        'employee_invite.delivery_failed' => ['Falha no envio do convite à equipe', 'Não foi possível enviar o convite ao colaborador.'],
        'role.created' => ['Perfil criado', 'A empresa definiu um conjunto de permissões para a equipe.'],
        'role.updated' => ['Perfil atualizado', 'A empresa salvou mudanças na configuração de um perfil de acesso.'],
        'role.deleted' => ['Perfil excluído', 'O perfil deixou de estar disponível para a equipe.'],
        'role.assigned' => ['Perfil atribuído', 'Um colaborador recebeu as permissões desse perfil.'],
        'role.revoked' => ['Perfil removido do colaborador', 'O colaborador deixou de receber permissões por esse perfil.'],
        'role.communications_provisioned' => ['Permissões de comunicação configuradas', 'O perfil recebeu permissões para as funções de comunicação.'],
        'technical_authorization.granted' => ['Autorização técnica concedida', 'A empresa registrou o serviço, a classificação e a vigência da autorização.'],
        'technical_authorization.revoked' => ['Autorização técnica revogada', 'A autorização deixou de valer para novas aprovações técnicas.'],
        'certificate.approval_mode_changed' => ['Critério de aprovação alterado', 'O proprietário alterou o critério de aprovação dos certificados e laudos da empresa.'],

        'customer.created' => ['Cliente cadastrado', 'A equipe criou a ficha do cliente na empresa.'],
        'customer.updated' => ['Cliente atualizado', 'A equipe salvou alterações nos dados cadastrais do cliente.'],
        'customer.activated' => ['Cliente reativado', 'O cliente voltou a ficar disponível para novos atendimentos.'],
        'customer.deactivated' => ['Cliente desativado', 'O cadastro ficou inativo e o histórico foi mantido.'],
        'customer_contact.created' => ['Contato cadastrado', 'A equipe adicionou uma pessoa à lista de contatos do cliente.'],
        'customer_contact.updated' => ['Contato atualizado', 'A equipe alterou os dados de um contato do cliente.'],
        'customer_contact.activated' => ['Contato reativado', 'O contato voltou a ficar disponível no cadastro do cliente.'],
        'customer_contact.deactivated' => ['Contato desativado', 'O contato saiu da lista de contatos ativos do cliente.'],
        'customer_location.created' => ['Local cadastrado', 'A equipe adicionou um endereço ou uma unidade ao cadastro do cliente.'],
        'customer_location.updated' => ['Local atualizado', 'A equipe alterou os dados de um local do cliente.'],
        'customer_location.activated' => ['Local reativado', 'O local voltou a ficar disponível para seleção.'],
        'customer_location.deactivated' => ['Local desativado', 'O local saiu da lista de locais ativos do cliente.'],
        'location_type.saved' => ['Tipo de instalação salvo', 'A empresa configurou uma opção para classificar os locais dos clientes.'],
        'sector_catalog.saved' => ['Setor salvo', 'A equipe registrou a configuração do setor no catálogo da empresa.'],
        'asset_type.created' => ['Tipo de equipamento criado', 'A empresa cadastrou uma categoria para identificar equipamentos.'],
        'asset_type.updated' => ['Tipo de equipamento atualizado', 'A configuração desse tipo de equipamento foi alterada.'],
        'asset.created' => ['Equipamento cadastrado', 'O equipamento passou a integrar o cadastro do cliente.'],
        'asset.updated' => ['Equipamento atualizado', 'A equipe salvou os dados cadastrais do equipamento.'],
        'asset.status_changed' => ['Situação do equipamento alterada', 'A equipe atualizou a situação do equipamento no cadastro.'],
        'asset.location_moved' => ['Localização do equipamento alterada', 'A equipe alterou a instalação ou o complemento da localização.'],
        'asset.specifications_updated' => ['Especificações técnicas atualizadas', 'A equipe salvou as características técnicas do equipamento.'],
        'service.created' => ['Serviço cadastrado', 'A empresa incluiu um serviço no catálogo.'],
        'service.updated' => ['Serviço atualizado', 'A equipe alterou o cadastro ou a disponibilidade do serviço.'],
        'service_category.created' => ['Categoria de serviço criada', 'A empresa cadastrou uma opção para agrupar serviços.'],
        'service_category.updated' => ['Categoria de serviço atualizada', 'A equipe alterou a configuração da categoria no catálogo.'],

        'service_case.numbering_confirmed' => ['Numeração de atendimentos confirmada', 'A empresa confirmou o formato e o número inicial antes do primeiro atendimento.'],
        'service_case.configured' => ['Atendimentos configurados', 'A empresa definiu como numerar os atendimentos.'],
        'service_case.created' => ['Atendimento criado', 'Uma nova ficha passou a reunir os registros do pedido.'],
        'service_case.linked' => ['Vínculo do atendimento registrado', 'A equipe associou registros à mesma ficha de atendimento.'],
        'service_case.follow_up' => ['Acompanhamento atualizado', 'A equipe salvou informações internas sobre o andamento do atendimento.'],
        'service_case.equipment_identified' => ['Equipamento identificado', 'Um equipamento do cliente foi identificado na ficha do atendimento.'],
        'service_case.equipment_removed' => ['Equipamento removido do atendimento', 'A equipe retirou o equipamento da ficha e preservou seu cadastro no cliente.'],
        'service_case.commercial' => ['Condições comerciais atualizadas', 'A equipe salvou alterações na proposta do atendimento.'],
        'service_case.planning' => ['Planejamento do atendimento atualizado', 'A equipe salvou ajustes no planejamento da OS.'],
        'service_case.proposal_prepared' => ['Proposta preparada', 'A equipe preparou a versão de trabalho da proposta na ficha.'],
        'service_case.order_prepared' => ['Planejamento preparado', 'A equipe preparou a versão de trabalho da OS na ficha.'],
        'service_case.completed' => ['Atendimento concluído', 'A equipe registrou o encerramento do atendimento.'],
        'service_case.cancelled' => ['Atendimento cancelado', 'A equipe interrompeu o andamento da ficha.'],
        'customer_request.created' => ['Solicitação criada', 'A equipe registrou o pedido do cliente.'],
        'customer_request.updated' => ['Solicitação atualizada', 'A equipe salvou alterações no pedido do cliente.'],
        'customer_request.items_reordered' => ['Serviços da solicitação reordenados', 'A equipe alterou a sequência dos serviços no pedido do cliente.'],
        'customer_request.submitted' => ['Solicitação encaminhada', 'O pedido ficou disponível para a preparação da proposta.'],
        'customer_request.cancelled' => ['Solicitação cancelada', 'O pedido foi encerrado antes da conversão em proposta.'],
        'customer_request.converted' => ['Solicitação convertida em proposta', 'Os dados do pedido deram origem ao rascunho comercial.'],
        'customer_request.attached' => ['Anexo incluído na solicitação', 'A equipe vinculou um arquivo ao pedido do cliente.'],
        'customer_request.linked' => ['Solicitação vinculada à proposta', 'O vínculo permitiu registrar o recebimento dos equipamentos.'],
        'proposal.draft_created' => ['Rascunho de proposta criado', 'A equipe iniciou a preparação das condições comerciais.'],
        'proposal.draft_updated' => ['Rascunho de proposta atualizado', 'A equipe salvou alterações na proposta em elaboração.'],
        'proposal.items_reordered' => ['Serviços da proposta reordenados', 'A equipe alterou a sequência dos serviços no rascunho da proposta.'],
        'proposal.revision_created' => ['Revisão de proposta criada', 'Uma nova versão foi aberta para edição, preservando a anterior.'],
        'proposal.revision_formalized' => ['Proposta emitida', 'A versão emitida recebeu identificação e PDF próprios.'],
        'proposal.cancelled' => ['Proposta cancelada', 'A equipe encerrou a negociação com justificativa e preservou as revisões da proposta.'],
        'proposal.decision_recorded' => ['Decisão sobre a proposta registrada', 'A equipe registrou a resposta do cliente à versão emitida.'],
        'proposal.link_created' => ['Link da proposta criado', 'A equipe gerou um link para compartilhar a versão emitida.'],
        'proposal.link_accessed' => ['Link da proposta consultado', 'A equipe obteve o link para compartilhar a proposta.'],
        'proposal.link_revoked' => ['Link da proposta revogado', 'O link deixou de permitir a consulta da proposta.'],
        'proposal.send_requested' => ['Envio da proposta solicitado', 'A proposta entrou na fila de envio pelos canais escolhidos.'],
        'proposal.resent' => ['Reenvio da proposta solicitado', 'A equipe solicitou outra tentativa de envio da proposta.'],
        'proposal.delivery_result' => ['Resultado do envio registrado', 'O resultado indica o retorno do canal de envio, sem confirmar a leitura pelo cliente.'],
        'proposal.work_order_linked' => ['Proposta vinculada à OS', 'Foi registrada a associação comercial com uma ordem de serviço.'],

        'work_order.created_from_proposal' => ['OS criada a partir da proposta', 'O aceite da proposta gerou uma ordem de serviço.'],
        'work_order.commercial_accepted' => ['Aceite registrado na OS', 'A OS recebeu a referência da proposta aceita pelo cliente.'],
        'work_order.commercial_linked' => ['Aceite vinculado ao planejamento', 'A equipe associou a versão aceita da proposta à revisão da OS.'],
        'work_order.commercial_planning_pending' => ['Planejamento com ajuste pendente', 'As condições aceitas ainda precisavam ser aplicadas ao planejamento.'],
        'work_order.commercial_planning_applied' => ['Aceite aplicado ao planejamento', 'O planejamento incorporou as condições comerciais aceitas.'],
        'work_order.draft_created' => ['Rascunho de OS criado', 'A equipe registrou a primeira versão do planejamento.'],
        'work_order.draft_updated' => ['Planejamento da OS atualizado', 'A equipe salvou alterações na ordem de serviço em preparação.'],
        'work_order.planning_started' => ['OS aberta para planejamento', 'Quem abriu a OS assumiu a coordenação inicial.'],
        'work_order.opened' => ['Ordem de serviço liberada', 'A OS recebeu sua numeração e a autorização para execução.'],
        'work_order.execution_started' => ['Execução da OS iniciada', 'A ordem de serviço passou da liberação para a execução.'],
        'work_order.completed' => ['Ordem de serviço concluída', 'A equipe encerrou a etapa operacional da OS.'],
        'work_order.cancelled' => ['Ordem de serviço cancelada', 'A equipe encerrou a OS por cancelamento.'],
        'work_order.disposition_recorded' => ['Destinação registrada na OS', 'A equipe definiu como encerrar um item ou documento pendente.'],
        'work_order.disposition_reversed' => ['Destinação da OS revertida', 'A decisão anterior sobre o item ou documento perdeu o efeito.'],
        'work_order_revision.created' => ['Revisão de OS criada', 'Uma nova versão do planejamento foi aberta para edição.'],
        'work_order_revision.draft_updated' => ['Revisão de OS atualizada', 'A equipe salvou mudanças no planejamento em revisão.'],
        'work_order_revision.released' => ['Revisão de OS liberada', 'Esta versão passou a orientar a execução dos serviços.'],
        'work_order_revision.abandoned' => ['Revisão de OS descartada', 'A versão em elaboração foi encerrada sem substituir a versão liberada.'],
        'operational_authorization.recorded' => ['Autorização operacional registrada', 'A equipe registrou a autorização para o escopo definido na OS.'],
        'asset_custody_event.recorded' => ['Movimentação de equipamento registrada', 'A equipe acrescentou um evento ao histórico de custódia.'],
        'custody_receipt.issued' => ['Recibo de entrega emitido', 'O sistema gerou o comprovante dos equipamentos entregues.'],
        'service_execution.recorded' => ['Visita registrada', 'A equipe registrou uma atividade de execução da OS.'],
        'service_execution.status_changed' => ['Situação da visita alterada', 'A equipe atualizou o andamento da visita.'],
        'service_execution_item.recorded' => ['Item de execução registrado', 'A equipe registrou um serviço na execução da OS.'],
        'service_execution_item.updated' => ['Item de execução atualizado', 'A equipe salvou alterações no serviço em execução.'],
        'service_execution_item.claim' => ['Execução assumida', 'Um integrante da equipe assumiu a responsabilidade pelo serviço.'],
        'service_execution_item.release' => ['Execução devolvida à fila', 'O responsável disponibilizou o serviço para outro integrante.'],
        'service_execution_item.reclaim' => ['Execução recolocada na fila', 'A equipe retirou o serviço da atribuição anterior para redistribuí-lo.'],
        'service_execution_item.cancel' => ['Item de execução cancelado', 'A equipe cancelou um item lançado indevidamente.'],
        'service_execution_item.change_asset' => ['Equipamento da execução alterado', 'A equipe trocou o equipamento vinculado ao serviço.'],
        'service_execution_item.confirmed' => ['Registro da execução confirmado', 'A equipe confirmou a repetição do serviço ou os conflitos apontados.'],
        'service_execution_item.correction_started' => ['Correção da execução iniciada', 'O item foi reaberto para ajustar os dados do serviço.'],
        'execution.correction_requested' => ['Correção técnica solicitada', 'A elaboração do certificado apontou dados da execução a corrigir.'],
        'technical_record.saved' => ['Registro técnico salvo', 'A equipe registrou informações técnicas do serviço executado.'],
        'execution_attachment.recorded' => ['Anexo incluído na execução', 'Um arquivo foi associado ao serviço executado.'],
        'execution_discrepancy.detected' => ['Divergência identificada', 'A equipe registrou uma diferença entre o planejamento e a execução.'],
        'execution_discrepancy.assessment' => ['Divergência em avaliação', 'A equipe registrou a análise da diferença e de seu impacto.'],
        'execution_discrepancy.resolution' => ['Divergência resolvida', 'Uma decisão definiu o tratamento da diferença encontrada.'],
        'execution_discrepancy.reopened' => ['Divergência reaberta', 'A diferença voltou para avaliação após uma decisão anterior.'],

        'certificate.draft_created' => ['Rascunho de certificado criado', 'A equipe iniciou a elaboração do documento a partir da execução.'],
        'certificate.draft_saved' => ['Rascunho de certificado salvo', 'O conteúdo em elaboração foi atualizado antes da publicação.'],
        'certificate.draft_claim' => ['Elaboração assumida', 'Um integrante da equipe assumiu a preparação do certificado.'],
        'certificate.draft_release' => ['Elaboração devolvida à fila', 'O rascunho ficou disponível para outro elaborador.'],
        'certificate.draft_transfer' => ['Elaboração transferida', 'Outro integrante da equipe ficou responsável pelo rascunho.'],
        'certificate.revision_created' => ['Revisão de certificado criada', 'A equipe abriu uma nova versão, preservando a publicação anterior.'],
        'certificate.identification_prepared' => ['Identificação do certificado preparada', 'A equipe preparou os dados de identificação da revisão.'],
        'certificate.source_imported' => ['PDF de origem importado', 'A equipe anexou à revisão um documento elaborado externamente.'],
        'certificate.archive_imported' => ['Certificado incluído no acervo', 'A equipe importou um certificado emitido anteriormente.'],
        'certificate.archive_asset_linked' => ['Equipamento vinculado ao acervo', 'A equipe associou o certificado importado ao equipamento do cliente.'],
        'certificate.technical_record_updated' => ['Registro técnico do certificado atualizado', 'O rascunho passou a usar a versão atualizada dos dados de execução.'],
        'certificate.specifications_refreshed' => ['Especificações do certificado atualizadas', 'O rascunho incorporou os dados técnicos do equipamento.'],
        'certificate.location_corrected' => ['Local do certificado corrigido', 'A equipe corrigiu o local informado na revisão.'],
        'certificate.submitted' => ['Certificado enviado para conferência', 'O conteúdo e o PDF da revisão ficaram disponíveis para análise.'],
        'certificate.checked' => ['Certificado conferido', 'A conferência foi concluída e a revisão seguiu para aprovação.'],
        'certificate.approved' => ['Certificado aprovado', 'O responsável técnico aprovou o conteúdo e o PDF desta revisão.'],
        'certificate.returned' => ['Certificado devolvido para ajustes', 'A análise apontou correções necessárias antes da publicação.'],
        'certificate.approval_invalidated' => ['Aprovação invalidada', 'A revisão passou a exigir nova aprovação técnica.'],
        'certificate.correction_started' => ['Correção do certificado iniciada', 'A revisão voltou à etapa de elaboração.'],
        'certificate.publication_requested' => ['Publicação de certificado solicitada', 'A revisão aprovada entrou na fila de publicação.'],
        'certificate.publication_failed' => ['Falha na publicação do certificado', 'Esta tentativa terminou sem publicar a revisão.'],
        'certificate.published' => ['Certificado publicado', 'O sistema registrou o PDF definitivo da revisão aprovada.'],
        'certificate.label_generated' => ['Prova de etiqueta gerada', 'A equipe gerou o PDF da etiqueta de calibração. O registro não confirma a impressão física.'],
        'certificate.superseded' => ['Revisão do certificado substituída', 'Uma nova publicação passou a ser a versão vigente.'],
        'certificate.cancelled' => ['Certificado cancelado', 'O cancelamento não reativou revisões anteriores.'],
        'certificate.portal_access_changed' => ['Acesso ao certificado alterado', 'A equipe atualizou quem pode consultar o certificado no portal.'],
        'certificate.portal_intent_expired' => ['Configuração de acesso não aplicada', 'Os dados de acesso ao portal mudaram antes da publicação.'],
        'certificate.delivery_requested' => ['Envio do certificado solicitado', 'O sistema registrou o pedido de envio ao contato selecionado.'],
        'certificate.delivery_suppressed' => ['Envio do certificado interrompido', 'O envio previsto na publicação não pôde prosseguir.'],

        'customer_portal_invite.issued' => ['Convite para o portal criado', 'A equipe gerou um convite de acesso para um contato do cliente.'],
        'customer_portal_invite.sent' => ['Convite para o portal enviado', 'A empresa enviou o convite ao contato do cliente.'],
        'customer_portal_invite.claimed' => ['Convite para o portal aceito', 'O contato ativou o acesso ao portal do cliente.'],
        'customer_portal_invite.revoked' => ['Convite para o portal revogado', 'O convite deixou de permitir a ativação do acesso ao portal.'],
        'customer_portal.scope_changed' => ['Permissões do portal alteradas', 'A equipe ajustou o que o contato pode consultar no portal.'],
        'customer_portal.email_changed' => ['E-mail do contato alterado', 'A equipe alterou o e-mail e manteve as permissões do contato. Convites anteriores perderam a validade.'],
        'customer_portal.access_requested' => ['Envio do acesso solicitado', 'A equipe pediu o envio do acesso ao portal para o contato.'],
        'customer_portal.access_result' => ['Resultado do envio de acesso', 'O sistema registrou o resultado do envio pelo canal escolhido.'],
        'customer_portal_user.disabled' => ['Acesso ao portal desativado', 'O acesso ao portal ficou bloqueado para este contato.'],
        'portal.password_changed' => ['Senha do portal alterada', 'A pessoa conectada ao portal trocou a senha da conta.'],
        'portal.password_reset' => ['Senha do portal redefinida', 'A recuperação da conta foi concluída com uma nova senha.'],
        'portal.certificate_downloaded' => ['Download de certificado pelo portal', 'Um usuário do portal solicitou o download do PDF.'],
        'portal.zip_prepared' => ['Pacote de certificados preparado', 'O sistema reuniu os documentos selecionados em um arquivo ZIP.'],
        'portal.zip_downloaded' => ['Download de pacote pelo portal', 'Um usuário do portal solicitou o download do arquivo ZIP.'],

        'document_sequence.created' => ['Sequência de numeração criada', 'Uma nova série foi configurada para numerar documentos.'],
        'document_sequence.updated' => ['Sequência de numeração atualizada', 'A configuração da série mudou para as próximas emissões.'],
        'document_sequence.issuance_changed' => ['Numeração de emissão alterada', 'A equipe alterou as regras de numeração para novas emissões.'],
        'document_sequence.counter_adjusted' => ['Contador de documentos ajustado', 'A equipe ajustou a sequência usada para os próximos números.'],
        'document_sequence.legacy_counter_advanced' => ['Contador avançado após importação', 'O sistema avançou a sequência para preservar números anteriores.'],
        'document_number.imported' => ['Número anterior importado', 'O sistema preservou a numeração de um documento já emitido.'],
        'document_number.reserved' => ['Número reservado', 'O sistema separou um número para uso no documento.'],
        'document_number.assigned' => ['Número atribuído', 'O número passou a identificar o documento.'],
        'document_number.abandoned' => ['Reserva de número encerrada', 'O número reservado ficou indisponível para reutilização.'],
        'file.generated' => ['Arquivo gerado', 'O sistema gravou um novo arquivo no armazenamento privado.'],
        'file.uploaded' => ['Arquivo adicionado', 'A empresa recebeu um arquivo no armazenamento privado.'],
        'file.downloaded' => ['Download de arquivo', 'O sistema autorizou a transferência de um arquivo privado.'],
        'message_template.sample_requested' => ['Teste de modelo solicitado', 'O operador solicitou uma amostra de e-mail com dados fictícios para a própria conta.'],
        'message_template.saved' => ['Modelo de mensagem salvo', 'A equipe salvou o texto usado nas comunicações da empresa.'],
        'integration.created' => ['Integração configurada', 'A equipe cadastrou a conexão com um canal de comunicação.'],
        'integration.updated' => ['Integração atualizada', 'Os dados da conexão mudaram e exigem nova verificação.'],
        'integration.enabled' => ['Integração ativada', 'A conexão ficou habilitada para teste.'],
        'integration.disabled' => ['Integração desativada', 'O canal deixou de estar disponível para novos envios.'],
        'integration.test_started' => ['Teste de integração iniciado', 'O sistema iniciou a verificação do canal configurado.'],
        'integration.test_completed' => ['Teste de integração concluído', 'O sistema registrou o resultado da verificação do canal.'],
        'integration.test_discarded' => ['Resultado de teste descartado', 'A configuração mudou durante o teste da conexão.'],
    ];

    public const SUBJECTS = [
        'service_case' => 'Atendimento', 'message_template' => 'Modelo de mensagem',
        'proposal_share_link' => 'Link da proposta', 'communication_batch' => 'Lote de envios',
        'communication_delivery' => 'Envio de mensagem', 'tenant' => 'Empresa',
        'tenant_settings' => 'Configurações da empresa', 'tenant_integration' => 'Integração',
        'administrator_invite' => 'Convite de administração', 'user' => 'Conta de usuário',
        'role' => 'Perfil de acesso', 'tenant_user' => 'Colaborador',
        'technical_authorization' => 'Autorização técnica', 'stored_file' => 'Arquivo privado',
        'customer' => 'Cliente', 'customer_contact' => 'Contato do cliente',
        'customer_location' => 'Local do cliente', 'customer_location_type' => 'Tipo de instalação',
        'sector_catalog' => 'Setor', 'asset_location_movement' => 'Movimentação de equipamento',
        'asset_type' => 'Tipo de equipamento', 'asset' => 'Equipamento',
        'service' => 'Serviço', 'service_category' => 'Categoria de serviço',
        'document_sequence' => 'Sequência de numeração', 'document_number' => 'Número de documento',
        'customer_request' => 'Solicitação do cliente', 'proposal' => 'Proposta',
        'work_order' => 'Ordem de serviço', 'work_order_revision' => 'Revisão da OS',
        'operational_authorization' => 'Autorização operacional', 'service_execution' => 'Visita',
        'service_execution_item' => 'Item de execução', 'technical_record' => 'Registro técnico',
        'execution_attachment' => 'Anexo de execução', 'execution_discrepancy' => 'Divergência',
        'asset_custody_event' => 'Movimentação de custódia', 'custody_receipt' => 'Recibo de entrega',
        'certificate' => 'Certificado', 'certificate_revision' => 'Revisão de certificado',
        'certificate_review_event' => 'Análise de certificado', 'certificate_publication_request' => 'Pedido de publicação',
        'service_due_record' => 'Próxima intervenção', 'customer_portal_user' => 'Acesso ao portal',
        'customer_portal_invite' => 'Convite para o portal', 'portal_download_batch' => 'Pacote de certificados',
        'employee_invite' => 'Convite para a equipe',
    ];

    public static function title(string $action): string
    {
        return self::EVENTS[$action][0] ?? $action;
    }

    public static function description(string $action): ?string
    {
        return self::EVENTS[$action][1] ?? null;
    }

    public static function subject(string $type): string
    {
        return self::SUBJECTS[$type] ?? $type;
    }

    public static function color(string $action): string
    {
        return match (true) {
            Str::endsWith($action, ['_failed', '.cancelled', '.cancel', '.revoked', '_revoked', '.deleted', '.approval_invalidated']) => 'danger',
            Str::endsWith($action, ['.disabled', '.deactivated', '.abandoned', '.returned', '_expired', '_suppressed', '_discarded', '_pending']) => 'warning',
            default => 'gray',
        };
    }

    /** @return array{string, string} Category and icon. */
    public static function category(string $action): array
    {
        return match (Str::before($action, '.')) {
            'company', 'tenant', 'administrator_invite' => ['Empresa', 'building-office-2'],
            'employee', 'employee_invite', 'role', 'technical_authorization', 'acting_mode' => ['Equipe e permissões', 'users'],
            'customer', 'customer_contact', 'customer_location' => ['Clientes', 'user-group'],
            'asset', 'asset_type', 'location_type', 'sector_catalog' => ['Equipamentos e instalações', 'cube'],
            'service', 'service_category' => ['Catálogo de serviços', 'tag'],
            'service_case', 'customer_request' => ['Atendimentos', 'inbox'],
            'proposal' => ['Propostas', 'document-text'],
            'work_order', 'work_order_revision', 'operational_authorization' => ['Ordens de serviço', 'clipboard-document-list'],
            'asset_custody_event', 'custody_receipt' => ['Recebimentos e devoluções', 'arrows-right-left'],
            'execution', 'technical_record', 'service_execution', 'service_execution_item', 'execution_attachment', 'execution_discrepancy' => ['Execução', 'wrench-screwdriver'],
            'certificate' => ['Certificados', 'document-check'],
            'customer_portal', 'customer_portal_user', 'customer_portal_invite', 'portal' => ['Portal do cliente', 'globe-alt'],
            'document_sequence', 'document_number' => ['Numeração', 'hashtag'],
            'file' => ['Arquivos', 'paper-clip'],
            'message_template', 'integration' => ['Comunicações', 'envelope'],
            default => ['Auditoria', 'clock'],
        };
    }

    public static function icon(string $action): string
    {
        return 'heroicon-o-'.match (self::color($action)) {
            'danger' => Str::endsWith($action, ['.revoked', '_revoked']) ? 'no-symbol' : 'x-circle',
            'warning' => 'exclamation-triangle',
            default => self::category($action)[1],
        };
    }

    public static function matchingCodes(string $search, bool $subjects = false): array
    {
        $needle = Str::lower(Str::ascii($search));
        if ($needle === '') {
            return [];
        }

        $matches = [];
        foreach ($subjects ? self::SUBJECTS : self::EVENTS as $code => $label) {
            $text = $subjects ? $label : implode(' ', $label).' '.self::category($code)[0];
            if (str_contains(Str::lower(Str::ascii($text)), $needle)) {
                $matches[] = $code;
            }
        }

        return $matches;
    }
}
