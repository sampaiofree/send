<?php

namespace App\Enums;

enum FilePurpose: string
{
    case CompanyLogo = 'company_logo';
    case DemoPdf = 'demo_pdf';
    case TechnicalEvidence = 'technical_evidence';
    case ExecutionAttachment = 'execution_attachment';
    case CustodyEvidence = 'custody_evidence';
    case CustodyReceiptPdf = 'custody_receipt_pdf';
    case CertificateSource = 'certificate_source';
    case CertificateCandidate = 'certificate_candidate';
    case CertificateFinal = 'certificate_final';
    case DiscrepancyEvidence = 'discrepancy_evidence';
    case CustomerRequestAttachment = 'customer_request_attachment';
    case WorkOrderPdf = 'work_order_pdf';
    case ProposalPdf = 'proposal_pdf';
    case ProposalDecisionEvidence = 'proposal_decision_evidence';

    public function permission(): PermissionKey
    {
        return match ($this) {
            self::DemoPdf => throw new \LogicException('Finalidade de arquivo descontinuada.'),
            self::CompanyLogo => PermissionKey::CompanyManage,
            self::TechnicalEvidence => PermissionKey::TechnicalAuthorizationsManage,
            self::ExecutionAttachment => PermissionKey::ExecutionsRecord,
            self::CustodyEvidence, self::CustodyReceiptPdf => PermissionKey::CustodyRecord,
            self::CertificateSource, self::CertificateCandidate => PermissionKey::CertificatesDraft,
            self::CertificateFinal => PermissionKey::CertificatesPublish,
            self::DiscrepancyEvidence => PermissionKey::WorkOrdersReconcile,
            self::CustomerRequestAttachment => PermissionKey::CustomerRequestsManage,
            self::WorkOrderPdf => PermissionKey::WorkOrdersRelease,
            self::ProposalPdf => PermissionKey::ProposalsManage,
            self::ProposalDecisionEvidence => PermissionKey::ProposalsRecordDecision,
        };
    }
}
