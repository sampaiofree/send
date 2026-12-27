<?php

namespace App\Services\Numbering;

use App\Enums\DocumentType;
use App\Enums\IssuanceScope;

final class NumberingDefaults
{
    public const SERVICE_CASE = [
        'initial_counter' => 1, 'prefix' => null, 'suffix' => null, 'padding' => 1,
        'year_format' => 'none', 'reset_annually' => false,
    ];

    public const TYPES = [
        'proposal' => 'Propostas',
        'work_order' => 'Ordens de Serviço',
        'certificate' => 'Certificados',
        'report' => 'Laudos',
    ];

    public static function format(DocumentType $type, IssuanceScope $scope = IssuanceScope::Shared): array
    {
        $prefix = match ($type) {
            DocumentType::Proposal => 'PROP-',
            DocumentType::WorkOrder => 'OS-',
            DocumentType::Certificate => match ($scope) {
                IssuanceScope::Shared => 'CERT-',
                IssuanceScope::Accredited => 'CERT-A-',
                IssuanceScope::NonAccredited => 'CERT-NA-',
            },
            DocumentType::Report => 'LAU-',
        };

        return [
            'prefix' => $prefix, 'suffix' => null, 'initial_counter' => 1,
            'padding' => 5, 'year_format' => 'yyyy', 'reset_annually' => true,
        ];
    }
}
