<?php

namespace App\Enums;

enum FilePurpose: string
{
    case CompanyLogo = 'company_logo';
    case TechnicalEvidence = 'technical_evidence';

    public function permission(): PermissionKey
    {
        return match ($this) {
            self::CompanyLogo => PermissionKey::CompanyManage,
            self::TechnicalEvidence => PermissionKey::TechnicalAuthorizationsManage,
        };
    }
}
