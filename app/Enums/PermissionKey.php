<?php

namespace App\Enums;

enum PermissionKey: string
{
    public const RETIRED = ['templates.manage', 'service_cases.complete', 'service_cases.cancel', 'location_catalog.manage', 'sectors.create'];

    case CompanyManage = 'company.manage';
    case UsersManage = 'users.manage';
    case RolesManage = 'roles.manage';
    case RolesAssign = 'roles.assign';
    case TechnicalAuthorizationsManage = 'technical_authorizations.manage';
    case AssetTypesManage = 'asset_types.manage';
    case ServicesManage = 'services.manage';
    case NumberingManage = 'numbering.manage';
    case AuditView = 'audit.view';
    case CustomersManage = 'customers.manage';
    case CustomersViewRetention = 'customers.view_retention';
    case AssetsManage = 'assets.manage';
    case AssetsViewMovement = 'assets.view_movement';
    case CustomerRequestsView = 'customer_requests.view';
    case CustomerRequestsManage = 'customer_requests.manage';
    case CustomerRequestsCancel = 'customer_requests.cancel';
    case CustomerRequestsConvert = 'customer_requests.convert';
    case MessageTemplatesManage = 'message_templates.manage';
    case ProposalsShare = 'proposals.share';
    case ProposalsDeliveryHistory = 'proposals.delivery_history';
    case ProposalsManage = 'proposals.manage';
    case ProposalsRecordDecision = 'proposals.record_decision';
    case WorkOrdersManage = 'work_orders.manage';
    case WorkOrdersRelease = 'work_orders.release';
    case WorkOrdersRevise = 'work_orders.revise';
    case WorkOrdersReconcile = 'work_orders.reconcile';
    case WorkOrdersCancel = 'work_orders.cancel';
    case WorkOrdersClose = 'work_orders.close';
    case WorkOrdersAssign = 'work_orders.assign';
    case CustodyRecord = 'asset_custody.record';
    case ExecutionsRecord = 'executions.record';
    case CertificatesImportExisting = 'certificates.import_existing';
    case CertificatesDraft = 'certificates.draft';
    case CertificatesAssign = 'certificates.assign';
    case CertificatesReview = 'certificates.review';
    case CertificatesApprove = 'certificates.approve';
    case CertificatesPublish = 'certificates.publish';
    case CertificatesPrintLabel = 'certificates.print_label';
    case CertificatesRevise = 'certificates.revise';
    case CertificatesCancel = 'certificates.cancel';

    public function label(): string
    {
        return match ($this) {
            self::CompanyManage => 'Configurar a empresa',
            self::UsersManage => 'Gerenciar o acesso de usuários',
            self::RolesManage => 'Gerenciar perfis',
            self::RolesAssign => 'Atribuir e revogar perfis',
            self::TechnicalAuthorizationsManage => 'Gerenciar autorizações técnicas',
            self::AssetTypesManage => 'Gerenciar tipos de equipamento',
            self::ServicesManage => 'Gerenciar o catálogo de serviços',
            self::NumberingManage => 'Configurar a numeração de documentos',
            self::AuditView => 'Consultar o histórico de auditoria',
            self::CustomersManage => 'Gerenciar clientes',
            self::CustomersViewRetention => 'Consultar retenção de clientes',
            self::AssetsManage => 'Gerenciar equipamentos',
            self::AssetsViewMovement => 'Consultar movimentação de equipamentos',
            self::CustomerRequestsView => 'Consultar solicitações de clientes',
            self::CustomerRequestsManage => 'Gerenciar solicitações de clientes',
            self::CustomerRequestsCancel => 'Cancelar solicitações de clientes',
            self::CustomerRequestsConvert => 'Gerar propostas a partir de solicitações',
            self::MessageTemplatesManage => 'Gerenciar modelos de mensagens',
            self::ProposalsShare => 'Compartilhar propostas',
            self::ProposalsDeliveryHistory => 'Consultar envios de propostas',
            self::ProposalsManage => 'Elaborar, emitir e cancelar propostas',
            self::ProposalsRecordDecision => 'Registrar aceite ou recusa de propostas',
            self::WorkOrdersManage => 'Preparar ordens de serviço',
            self::WorkOrdersRelease => 'Liberar ordens de serviço',
            self::WorkOrdersRevise => 'Revisar ordens de serviço',
            self::WorkOrdersReconcile => 'Conciliar divergências na execução',
            self::WorkOrdersCancel => 'Cancelar ordens de serviço',
            self::WorkOrdersClose => 'Encerrar ordens de serviço',
            self::WorkOrdersAssign => 'Definir responsáveis pela OS e pela execução',
            self::CustodyRecord => 'Registrar recebimento e devolução de equipamentos',
            self::ExecutionsRecord => 'Registrar a execução dos serviços',
            self::CertificatesImportExisting => 'Importar certificados já emitidos',
            self::CertificatesDraft => 'Elaborar certificados e laudos',
            self::CertificatesAssign => 'Transferir elaboração de certificados e laudos',
            self::CertificatesReview => 'Conferir certificados',
            self::CertificatesApprove => 'Aprovar certificados',
            self::CertificatesPublish => 'Publicar certificados',
            self::CertificatesPrintLabel => 'Imprimir etiquetas de calibração',
            self::CertificatesRevise => 'Criar revisões de certificados',
            self::CertificatesCancel => 'Cancelar certificados',
        };
    }

    public function description(bool $profileApproval = false): string
    {
        return match ($this) {
            self::CompanyManage => 'Altera dados cadastrais, logotipo, configurações e integrações da empresa.',
            self::UsersManage => 'Gerencia convites e ativa ou desativa acessos. Com permissão para atribuir perfis, também cadastra usuários e gera senhas temporárias para o primeiro acesso.',
            self::RolesManage => 'Cria, edita, desativa e exclui perfis. Para excluir um perfil em uso, também é preciso poder revogá-lo.',
            self::RolesAssign => 'Adiciona ou remove perfis de outros usuários. Só pode delegar permissões que já possui.',
            self::TechnicalAuthorizationsManage => 'Consulta o critério de aprovação. No modo por serviço, concede e revoga autorizações de outros profissionais por serviço, classificação e período.',
            self::AssetTypesManage => 'Define os tipos de equipamento e os campos das especificações técnicas de cada tipo.',
            self::ServicesManage => 'Cadastra serviços e categorias, define preços sugeridos, modalidades e periodicidade dos serviços.',
            self::NumberingManage => 'Define as séries e sequências usadas para numerar documentos da empresa.',
            self::AuditView => 'Consulta quem realizou cada ação registrada, quando e o que mudou.',
            self::CustomersManage => 'Cadastra e atualiza clientes, contatos e unidades. Gerencia convites, revogações e acesso restrito ou total ao portal.',
            self::CustomersViewRetention => 'Exige Gerenciar clientes. Mostra indicadores e listas por espera de proposta, contratação, atendimento e data do último serviço. Não dá acesso aos documentos.',
            self::AssetsManage => 'Edita equipamentos, localização e especificações. Permite cadastrar em atendimento salvo ou na importação de certificados, com autorização para a operação.',
            self::AssetsViewMovement => 'Exige Gerenciar equipamentos. Mostra entradas, saídas e etapas de serviço e certificação por equipamento da empresa. Não permite registrar movimentos nem abrir documentos.',
            self::CustomerRequestsView => 'Consulta o pedido, os itens, os anexos e o andamento.',
            self::CustomerRequestsManage => 'Cria, edita e encaminha solicitações em rascunho. Exige acesso à consulta de solicitações.',
            self::CustomerRequestsCancel => 'Cancela solicitações em rascunho com justificativa, preservando o histórico. Exige acesso à consulta de solicitações.',
            self::CustomerRequestsConvert => 'Aproveita os itens do pedido para montar uma proposta. Exige consultar solicitações e elaborar propostas.',
            self::MessageTemplatesManage => 'Edita e restaura os modelos de propostas e avisos de certificados. Permite enviar uma amostra para o próprio e-mail.',
            self::ProposalsShare => 'Envia propostas ao cliente e cria ou revoga links de acesso. Exige acesso à proposta.',
            self::ProposalsDeliveryHistory => 'Consulta as tentativas de envio e a situação de cada entrega. Exige acesso à proposta.',
            self::ProposalsManage => 'Prepara valores e condições comerciais, emite propostas, cria novas versões e permite cancelar a negociação com justificativa antes do primeiro aceite. Permite vincular equipamentos a serviços com saldo enquanto a proposta aguarda aprovação.',
            self::ProposalsRecordDecision => 'Registra a resposta do cliente. O primeiro aceite válido coloca a OS na fila de abertura.',
            self::WorkOrdersManage => 'Permite abrir e planejar a OS e ser indicado como coordenador. A liberação exige outra permissão.',
            self::WorkOrdersRelease => 'Libera a OS ou uma revisão para execução após a conferência das pendências.',
            self::WorkOrdersRevise => 'Prepara uma nova versão do planejamento da OS e preserva as versões anteriores.',
            self::WorkOrdersReconcile => 'Recebe avisos de adicionais, compara a OS com o serviço realizado e registra como tratar cada diferença.',
            self::WorkOrdersCancel => 'Interrompe a operação com justificativa, preservando o histórico e as devoluções.',
            self::WorkOrdersClose => 'Confere as pendências e encerra a OS quando os requisitos de conclusão forem atendidos.',
            self::WorkOrdersAssign => 'Permite indicar outro coordenador habilitado e recolher serviços para a fila com justificativa. A edição exige assumir o serviço.',
            self::CustodyRecord => 'Registra a entrada, a conferência e a devolução de equipamentos. Permite vincular serviços antes da entrada em atendimentos autorizados. O recebimento não libera a OS.',
            self::ExecutionsRecord => 'Inicia, assume e devolve serviços à fila. Registra evidências, prazos, divergências e repetições. Somente o responsável edita e conclui a execução.',
            self::CertificatesImportExisting => 'Prepara o QR Code, importa certificados, seleciona unidade e equipamento e define o acesso e os avisos iniciais, incluindo o convite restrito.',
            self::CertificatesDraft => 'Cria, assume e devolve rascunhos à fila. Somente o elaborador responsável pode editar e encaminhar o documento.',
            self::CertificatesAssign => 'Transfere rascunhos de certificados e laudos para elaboradores habilitados da empresa. Não permite editar ou aprovar documentos.',
            self::CertificatesReview => 'Confere os dados e o PDF, encaminha para aprovação ou devolve para correção.',
            self::CertificatesApprove => $profileApproval
                ? 'Aprova certificados e laudos conferidos de todos os serviços, acreditados ou não acreditados.'
                : 'Aprova certificados e laudos conferidos. Exige autorização técnica vigente para o serviço e a classificação.',
            self::CertificatesPublish => 'Publica a revisão aprovada, libera ou retém certificados, gerencia acessos individuais e em lote e solicita envios aos contatos autorizados.',
            self::CertificatesPrintLabel => 'Gera a prova de etiqueta de uma calibração publicada vigente. Exige acesso à consulta de certificados internos e não autoriza publicação.',
            self::CertificatesRevise => 'Inicia uma nova versão para corrigir um certificado publicado, preservando o original.',
            self::CertificatesCancel => 'Cancela o certificado publicado com justificativa, sem reativar versões anteriores.',
        };
    }
}
