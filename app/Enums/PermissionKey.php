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
    case ProposalsManage = 'proposals.manage';
    case ProposalsRecordDecision = 'proposals.record_decision';
    case WorkOrdersManage = 'work_orders.manage';
    case WorkOrdersRelease = 'work_orders.release';
    case WorkOrdersRevise = 'work_orders.revise';
    case WorkOrdersReconcile = 'work_orders.reconcile';
    case WorkOrdersAssign = 'work_orders.assign';
    case CustodyRecord = 'asset_custody.record';
    case ExecutionsRecord = 'executions.record';
    case CertificatesDraft = 'certificates.draft';
    case CertificatesReview = 'certificates.review';
    case CertificatesApprove = 'certificates.approve';
    case CertificatesPublish = 'certificates.publish';
    case CertificatesRevise = 'certificates.revise';
    case CertificatesCancel = 'certificates.cancel';
}
