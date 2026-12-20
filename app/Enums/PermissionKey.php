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
            self::CompanyManage => 'Gerenciar empresa',
            self::UsersManage => 'Gerenciar usuários',
            self::RolesManage => 'Gerenciar papéis',
            self::RolesAssign => 'Atribuir papéis',
            self::TechnicalAuthorizationsManage => 'Gerenciar autorizações técnicas',
            self::AssetTypesManage => 'Gerenciar tipos de equipamento',
            self::ServicesManage => 'Gerenciar serviços',
            self::TemplatesManage => 'Gerenciar modelos',
            self::NumberingManage => 'Gerenciar numeração',
            self::AuditView => 'Consultar auditoria',
            self::CustomersManage => 'Gerenciar clientes',
            self::AssetsManage => 'Gerenciar equipamentos',
            self::LocationCatalogManage => 'Gerenciar instalações e setores',
            self::SectorCreate => 'Cadastrar setor',
            self::CustomerRequestsView => 'Consultar solicitações',
            self::CustomerRequestsManage => 'Registrar, encaminhar e cancelar solicitações',
            self::CustomerRequestsConvert => 'Converter solicitações em propostas',
            self::MessageTemplatesManage => 'Gerenciar modelos de mensagens',
            self::ProposalsShare => 'Compartilhar propostas e gerenciar links',
            self::ProposalsDeliveryHistory => 'Consultar histórico de envios de propostas',
            self::ProposalsManage => 'Gerenciar propostas',
            self::ProposalsRecordDecision => 'Registrar decisão comercial',
            self::WorkOrdersManage => 'Gerenciar OS',
            self::WorkOrdersRelease => 'Liberar OS',
            self::WorkOrdersRevise => 'Revisar OS',
            self::WorkOrdersReconcile => 'Conciliar divergências',
            self::WorkOrdersClose => 'Encerrar OS',
            self::WorkOrdersAssign => 'Distribuir OS',
            self::CustodyRecord => 'Registrar recebimento e devolução',
            self::ExecutionsRecord => 'Registrar execução',
            self::CertificatesDraft => 'Elaborar certificados',
            self::CertificatesReview => 'Conferir certificados',
            self::CertificatesApprove => 'Aprovar certificados',
            self::CertificatesPublish => 'Publicar certificados',
            self::CertificatesRevise => 'Revisar certificados',
            self::CertificatesCancel => 'Cancelar certificados',
        };
    }
}
