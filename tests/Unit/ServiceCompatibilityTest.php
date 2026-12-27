<?php

namespace Tests\Unit;

use App\Actions\ServiceCases\ItemEquipment;
use App\Enums\ExecutionItemStatus;
use App\Enums\ServiceCompatibility;
use App\Models\AssetTypeService;
use App\Models\Service;
use App\Models\ServiceExecutionItem;
use App\Models\ServiceItemAsset;
use App\Models\WorkOrderRevisionItem;
use App\Services\Executions\PlannedItemProgress;
use Illuminate\Foundation\Testing\TestCase;

class ServiceCompatibilityTest extends TestCase
{
    public function test_compatibility_is_independent_of_required_identification(): void
    {
        $this->assertSame(['all', 'specific'], array_column(ServiceCompatibility::cases(), 'value'));

        foreach ([false, true] as $required) {
            $service = new Service(['compatibility_mode' => 'all', 'requires_asset' => $required]);
            $this->assertTrue($service->acceptsAssetType(87));
            $this->assertNull($service->soleAssetTypeId());

            $service->compatibility_mode = 'specific';
            $service->setRelation('assetTypeLinks', collect([new AssetTypeService(['asset_type_id' => 42])]));
            $this->assertTrue($service->acceptsAssetType(42));
            $this->assertFalse($service->acceptsAssetType(87));
            $this->assertSame($required ? 42 : null, $service->soleAssetTypeId());
        }
    }

    public function test_optional_equipment_can_be_linked_only_to_whole_quantities(): void
    {
        $line = new WorkOrderRevisionItem(['service_id' => 1, 'quantity' => '1.5']);
        $line->planning_snapshot = ['service' => ['requires_asset' => false]];
        $progress = new PlannedItemProgress;
        $this->assertFalse(ItemEquipment::allowsEquipment($line));
        $this->assertTrue($progress->matches($line, 1, null, null));
        $this->assertFalse($progress->matches($line, 1, 2, 3));

        $line->quantity = '2.000';
        $this->assertTrue(ItemEquipment::allowsEquipment($line));
        $this->assertTrue($progress->matches($line, 1, 2, 3));
        $line->asset_type_id = 3;
        $this->assertTrue($line->requiresEquipment());
        $this->assertFalse($progress->matches($line, 1, null, null));
        $this->assertFalse($progress->matches($line, 1, 2, 4));
        $line->asset_id = 2;
        $this->assertFalse(ItemEquipment::allowsEquipment($line));
        $this->assertFalse($progress->matches($line, 1, 4, 3));
    }

    public function test_later_links_preserve_prior_progress_and_released_identification_requirements(): void
    {
        $line = new WorkOrderRevisionItem(['service_id' => 1, 'quantity' => '2']);
        $line->exists = true;
        $line->setRelation('equipmentLinks', collect());
        $line->planning_snapshot = ['service' => ['requires_asset' => true]];
        $progress = new PlannedItemProgress;
        $this->assertTrue($line->requiresEquipment());
        $this->assertFalse($progress->matches($line, 1, null, null));

        $line->planning_snapshot = ['service' => ['requires_asset' => false]];
        $this->assertFalse($line->requiresEquipment());
        $data = ['service_id' => 1, 'quantity' => '1.000', 'status' => ExecutionItemStatus::Performed];
        $items = collect([new ServiceExecutionItem($data)]);
        $this->assertSame('1.000', $progress->calculate($line, $items)['available']);
        $line->setRelation('activeDestinations', collect());
        $line->setRelation('executionItems', $items);
        $line->setRelation('carriedExecutions', collect());
        $this->assertSame(1, ItemEquipment::capacity($line));
        $link = new ServiceItemAsset;
        $link->asset_id = 2;
        $line->setRelation('equipmentLinks', collect([$link]));
        $this->assertTrue($line->requiresEquipment());
        $items->push(new ServiceExecutionItem(['asset_id' => 2, 'asset_snapshot' => ['asset_type_id' => 3]] + $data));
        $result = $progress->calculate($line, $items);
        $this->assertSame('2.000', $result['executed']);
        $this->assertSame(1, $result['identified']);
        $this->assertSame('0.000', $result['available']);
        $this->assertSame(1, ItemEquipment::capacity($line));
    }
}
