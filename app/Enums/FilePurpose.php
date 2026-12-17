<?php

namespace App\Enums;

enum FilePurpose: string
{
    case CompanyLogo = 'company_logo';
    case DemoPdf = 'demo_pdf';
    case TechnicalEvidence = 'technical_evidence';

    public function permission(): PermissionKey
    {
        return match ($this) {
            self::DemoPdf => PermissionKey::TemplatesManage,
            self::CompanyLogo => PermissionKey::CompanyManage,
            self::TechnicalEvidence => PermissionKey::TechnicalAuthorizationsManage,
        };
    }
}
