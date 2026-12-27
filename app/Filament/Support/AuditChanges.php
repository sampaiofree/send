<?php

namespace App\Filament\Support;

use App\Enums\AssetStatus;
use App\Enums\CertificateStatus;
use App\Enums\CustomerRequestStatus;
use App\Enums\DeliveryStatus;
use App\Enums\ExecutionItemStatus;
use App\Enums\ServiceClassification;
use App\Enums\ServiceExecutionStatus;
use App\Enums\WorkOrderRevisionStatus;
use App\Enums\WorkOrderStatus;
use App\Models\ActivityLog;
use App\Models\ExecutionDiscrepancy;

final class AuditChanges
{
    private const FIELDS = [
        'status' => 'Situação', 'operational_status' => 'Situação operacional',
        'classification' => 'Classificação', 'revision_no' => 'Revisão', 'active' => 'Ativo',
        'blocking_status' => 'Impedimento', 'impact' => 'Impacto', 'enabled' => 'Habilitado',
    ];

    public static function result(ActivityLog $event): ?string
    {
        return match ($event->action) {
            'proposal.delivery_result' => self::display('communication_delivery', 'status', $event->context['status'] ?? null),
            'integration.test_completed' => match ($event->context['result'] ?? null) {
                'success' => 'Teste bem-sucedido',
                'failure' => 'Falha no teste',
                default => null,
            },
            default => null,
        };
    }

    /** Show only known fields. Missing data on one side does not imply deletion. */
    public static function forEvent(ActivityLog $event): array
    {
        $before = $event->before_data ?? [];
        $after = $event->after_data ?? [];
        if ($event->action === 'proposal.decision_recorded' && in_array($after['decision'] ?? null, ['approved', 'rejected'], true)) {
            $after['status'] = $after['decision'];
        }

        $changes = [];
        foreach (self::FIELDS as $key => $label) {
            $from = self::display($event->subject_type, $key, $before[$key] ?? null);
            $to = self::display($event->subject_type, $key, $after[$key] ?? null);
            if ($from !== $to) {
                $changes[$label] = [$from, $to];
            }
        }

        return $changes;
    }

    private static function display(string $subject, string $field, mixed $value): ?string
    {
        if ($field === 'active' || $field === 'enabled') {
            return match ($value) {
                true, 1, '1' => 'Sim',
                false, 0, '0' => 'Não',
                default => null,
            };
        }
        if ($field === 'revision_no') {
            return is_int($value) || (is_string($value) && ctype_digit($value)) ? (string) $value : null;
        }
        if (! is_string($value)) {
            return null;
        }

        return match ($field) {
            'operational_status' => WorkOrderStatus::tryFrom($value)?->getLabel(),
            'classification' => ServiceClassification::tryFrom($value)?->getLabel(),
            'impact' => (ExecutionDiscrepancy::impactOptions() + ['unclassified' => 'Não classificado'])[$value] ?? null,
            'blocking_status' => ['blocking' => 'Publicação impedida', 'non_blocking' => 'Sem impedimento', 'unassessed' => 'Aguardando avaliação'][$value] ?? null,
            'status' => self::status($subject, $value),
            default => null,
        };
    }

    private static function status(string $subject, string $value): ?string
    {
        return match ($subject) {
            'work_order' => WorkOrderStatus::tryFrom($value)?->getLabel(),
            'work_order_revision' => WorkOrderRevisionStatus::tryFrom($value)?->getLabel(),
            'service_execution' => ServiceExecutionStatus::tryFrom($value)?->getLabel(),
            'service_execution_item' => ExecutionItemStatus::tryFrom($value)?->getLabel(),
            'asset' => AssetStatus::tryFrom($value)?->getLabel(),
            'customer_request' => CustomerRequestStatus::tryFrom($value)?->getLabel(),
            'certificate', 'certificate_revision', 'certificate_review_event' => CertificateStatus::tryFrom($value)?->label(),
            'communication_delivery' => DeliveryStatus::tryFrom($value)?->label(),
            'proposal' => [
                'draft' => 'Rascunho', 'awaiting_approval' => 'Aguardando aprovação',
                'approved' => 'Aceita', 'rejected' => 'Recusada', 'cancelled' => 'Cancelada',
                'expired' => 'Expirada', 'superseded' => 'Substituída',
            ][$value] ?? null,
            'execution_discrepancy' => ['pending' => 'Pendente de avaliação', 'in_review' => 'Em avaliação', 'resolved' => 'Resolvida'][$value] ?? null,
            'tenant' => ['active' => 'Ativa', 'inactive' => 'Inativa'][$value] ?? null,
            default => ['active' => 'Ativo', 'inactive' => 'Inativo'][$value] ?? null,
        };
    }
}
