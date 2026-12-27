<?php

namespace App\Filament\Support;

use App\Enums\PermissionKey as Key;

final class PermissionGroups
{
    private const GROUPS = [
        'Solicitações' => ['inbox', [
            Key::CustomerRequestsView, Key::CustomerRequestsManage, Key::CustomerRequestsCancel, Key::CustomerRequestsConvert,
        ]],
        'Propostas comerciais' => ['document-text', [
            Key::ProposalsManage, Key::ProposalsShare, Key::ProposalsDeliveryHistory, Key::ProposalsRecordDecision,
        ]],
        'Ordens de serviço' => ['clipboard-document-list', [
            Key::WorkOrdersManage, Key::WorkOrdersRelease, Key::WorkOrdersRevise,
            Key::WorkOrdersReconcile, Key::WorkOrdersClose, Key::WorkOrdersCancel, Key::WorkOrdersAssign,
        ]],
        'Recebimento e execução' => ['cube', [Key::CustodyRecord, Key::ExecutionsRecord]],
        'Certificados' => ['document-check', [
            Key::CertificatesImportExisting, Key::CertificatesDraft, Key::CertificatesAssign, Key::CertificatesReview, Key::CertificatesApprove,
            Key::CertificatesPublish, Key::CertificatesPrintLabel, Key::CertificatesRevise, Key::CertificatesCancel,
        ]],
        'Cadastros' => ['folder-open', [
            Key::CustomersManage, Key::CustomersViewRetention, Key::AssetsManage, Key::AssetsViewMovement, Key::AssetTypesManage,
            Key::ServicesManage,
        ]],
        'Administração e equipe' => ['users', [
            Key::UsersManage, Key::RolesManage, Key::RolesAssign, Key::TechnicalAuthorizationsManage, Key::AuditView,
        ]],
        'Configurações da empresa' => ['adjustments-horizontal', [
            Key::CompanyManage, Key::MessageTemplatesManage, Key::NumberingManage,
        ]],
    ];

    /** Group only the options already authorized for the Filament field. */
    public static function forOptions(array $options): array
    {
        $groups = [];
        foreach (self::GROUPS as $label => [$icon, $permissions]) {
            $keys = array_values(array_intersect(array_column($permissions, 'value'), array_keys($options)));
            if ($keys) {
                $groups[$label] = ['icon' => 'heroicon-o-'.$icon, 'keys' => $keys];
            }
        }

        return $groups;
    }
}
