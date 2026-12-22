<?php

namespace App\Enums;

enum PermissionKey: string
{
    case CompanyManage = 'company.manage';
    case UsersManage = 'users.manage';
    case RolesManage = 'roles.manage';
    case RolesAssign = 'roles.assign';
    case TechnicalAuthorizationsManage = 'technical_authorizations.manage';
    case AssetTypesManage = 'asset_types.manage';
    case ServicesManage = 'services.manage';
    case TemplatesManage = 'templates.manage';
    case NumberingManage = 'numbering.manage';
    case AuditView = 'audit.view';
    case CustomersManage = 'customers.manage';
    case AssetsManage = 'assets.manage';
    case LocationCatalogManage = 'location_catalog.manage';
    case SectorCreate = 'sectors.create';
    case ServiceCasesComplete = 'service_cases.complete';
    case ServiceCasesCancel = 'service_cases.cancel';
    case CustomerRequestsView = 'customer_requests.view';
    case CustomerRequestsManage = 'customer_requests.manage';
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
    case CertificatesDraft = 'certificates.draft';
    case CertificatesReview = 'certificates.review';
    case CertificatesApprove = 'certificates.approve';
    case CertificatesPublish = 'certificates.publish';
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
            self::TemplatesManage => 'Testar modelos de PDF',
            self::NumberingManage => 'Configurar a numeração de documentos',
            self::AuditView => 'Consultar o histórico de auditoria',
            self::CustomersManage => 'Gerenciar clientes',
            self::AssetsManage => 'Gerenciar equipamentos',
            self::LocationCatalogManage => 'Gerenciar tipos de instalação e setores',
            self::SectorCreate => 'Cadastrar novos setores',
            self::ServiceCasesComplete => 'Concluir atendimentos',
            self::ServiceCasesCancel => 'Cancelar atendimentos com proposta gerada',
            self::CustomerRequestsView => 'Consultar solicitações de clientes',
            self::CustomerRequestsManage => 'Gerenciar solicitações de clientes',
            self::CustomerRequestsConvert => 'Gerar propostas a partir de solicitações',
            self::MessageTemplatesManage => 'Gerenciar modelos de mensagens',
            self::ProposalsShare => 'Compartilhar propostas',
            self::ProposalsDeliveryHistory => 'Consultar envios de propostas',
            self::ProposalsManage => 'Elaborar e emitir propostas',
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
            self::CertificatesDraft => 'Elaborar certificados',
            self::CertificatesReview => 'Conferir certificados',
            self::CertificatesApprove => 'Aprovar certificados',
            self::CertificatesPublish => 'Publicar certificados',
            self::CertificatesRevise => 'Criar revisões de certificados',
            self::CertificatesCancel => 'Cancelar certificados',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::CompanyManage => 'Altera dados cadastrais, logotipo, configurações e integrações da empresa.',
            self::UsersManage => 'Convida pessoas, revoga convites e ativa ou desativa o acesso à empresa.',
            self::RolesManage => 'Cria, edita, desativa e exclui perfis. Para excluir um perfil em uso, também é preciso poder revogá-lo.',
            self::RolesAssign => 'Adiciona ou remove perfis de outros usuários. Só pode delegar permissões que já possui.',
            self::TechnicalAuthorizationsManage => 'Concede e revoga autorizações de outros profissionais por serviço, classificação e período.',
            self::AssetTypesManage => 'Define os tipos de equipamento e os campos das especificações técnicas de cada tipo.',
            self::ServicesManage => 'Cadastra serviços e categorias, define preços sugeridos e modalidades de atendimento.',
            self::TemplatesManage => 'Gera e consulta PDFs de demonstração para conferir o modelo antes do uso.',
            self::NumberingManage => 'Define as séries e sequências usadas para numerar documentos da empresa.',
            self::AuditView => 'Consulta quem realizou cada ação registrada, quando e o que mudou.',
            self::CustomersManage => 'Cadastra e atualiza clientes, contatos e unidades. Também gerencia o acesso ao portal quando disponível.',
            self::AssetsManage => 'Cadastra equipamentos dos clientes e atualiza sua localização e especificações técnicas.',
            self::LocationCatalogManage => 'Cria e atualiza as opções de instalação e setor usadas nos cadastros dos clientes.',
            self::SectorCreate => 'Inclui setores durante o cadastro de locais, sem permitir a edição dos setores existentes.',
            self::CustomerRequestsView => 'Consulta o pedido, os itens, os anexos e o andamento. Na ficha centralizada, permite cancelar com justificativa antes da proposta.',
            self::ServiceCasesComplete => 'Permite concluir manualmente o atendimento após a conferência das pendências.',
            self::ServiceCasesCancel => 'Permite cancelar o atendimento após a geração da proposta, com justificativa e sem devoluções pendentes.',
            self::CustomerRequestsManage => 'Cria, edita, encaminha e cancela solicitações. Exige acesso à consulta de solicitações.',
            self::CustomerRequestsConvert => 'Aproveita os itens do pedido para montar uma proposta. Exige consultar solicitações e elaborar propostas.',
            self::MessageTemplatesManage => 'Cria e edita os textos usados para enviar propostas aos clientes.',
            self::ProposalsShare => 'Envia propostas ao cliente e cria ou revoga links de acesso. Exige acesso à proposta.',
            self::ProposalsDeliveryHistory => 'Consulta as tentativas de envio e a situação de cada entrega. Exige acesso à proposta.',
            self::ProposalsManage => 'Prepara valores e condições comerciais, emite propostas e cria novas versões.',
            self::ProposalsRecordDecision => 'Registra a resposta do cliente. O primeiro aceite válido gera a ordem de serviço em rascunho.',
            self::WorkOrdersManage => 'Planeja os itens e serviços da OS em rascunho. A liberação exige outra permissão.',
            self::WorkOrdersRelease => 'Libera a OS ou uma revisão para execução após a conferência das pendências.',
            self::WorkOrdersRevise => 'Prepara uma nova versão do planejamento da OS e preserva as versões anteriores.',
            self::WorkOrdersReconcile => 'Compara a OS com o serviço realizado e registra como tratar cada diferença.',
            self::WorkOrdersCancel => 'Interrompe a operação com justificativa, preservando o histórico, as devoluções e o atendimento aberto.',
            self::WorkOrdersClose => 'Confere as pendências e encerra a OS quando os requisitos de conclusão forem atendidos.',
            self::WorkOrdersAssign => 'Permite indicar outra pessoa como responsável ao preparar a OS ou registrar a execução.',
            self::CustodyRecord => 'Registra a entrada, a conferência e a devolução de equipamentos. O recebimento não libera a OS.',
            self::ExecutionsRecord => 'Registra o trabalho realizado, os equipamentos atendidos, as evidências e as divergências.',
            self::CertificatesDraft => 'Preenche o rascunho do certificado e envia o documento para conferência.',
            self::CertificatesReview => 'Confere os dados e o PDF, encaminha para aprovação ou devolve para correção.',
            self::CertificatesApprove => 'Aprova a versão conferida. Exige autorização técnica vigente para o serviço e a classificação.',
            self::CertificatesPublish => 'Publica a versão aprovada e disponibiliza o certificado ao cliente autorizado.',
            self::CertificatesRevise => 'Inicia uma nova versão para corrigir um certificado publicado, preservando o original.',
            self::CertificatesCancel => 'Cancela o certificado publicado com justificativa, sem reativar versões anteriores.',
        };
    }
}
