<?php

namespace App\Filament\Support;

use App\Enums\ServiceClassification;
use App\Models\CustomerRequestItem;
use App\Models\ProposalItem;
use App\Models\Service;
use App\Models\WorkOrderRevisionItem;
use App\Services\PlannedMode;

final class EquipmentServiceLabel
{
    public static function conditions(WorkOrderRevisionItem|CustomerRequestItem|ProposalItem $line): string
    {
        $location = $line->planning_snapshot['location']['name'] ?? PlannedMode::OPTIONS[$line->planned_mode] ?? null;

        return implode(' · ', array_filter([$line->description, ServiceClassification::tryFrom($line->classification_hint ?? '')?->getLabel(), $location, $line->technical_instructions ?? null]));
    }

    public static function option(int $number, Service $service, WorkOrderRevisionItem|CustomerRequestItem|ProposalItem $line, int $room, bool $showConditions = true): string
    {
        return implode(' · ', array_filter([$number, $service->name, $showConditions ? self::conditions($line) : null, "Saldo $room"]));
    }
}
