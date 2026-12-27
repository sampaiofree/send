<?php

namespace Tests\Feature\Customers;

use App\Actions\Assets\SaveAsset;
use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Customers\ManageCustomers;
use App\Enums\PermissionKey;
use App\Models\TenantMembership;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Authorization\AuthorizationTestCase;
use Tests\Fixtures\AssetFixture;

class LocationMigrationTest extends AuthorizationTestCase
{
    public function test_archived_relationships_preserve_full_text_and_do_not_block_edits_or_moves(): void
    {
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CustomersManage, PermissionKey::AssetsManage, PermissionKey::AssetTypesManage);
        $actor = $member->user;
        $manage = app(ManageCustomers::class);
        $customer = $manage->save($actor, null, ['person_type' => 'company', 'legal_name' => 'Cliente de migração']);
        $site = $manage->saveLocation($actor, $customer, null, ['name' => 'Base de teste', 'type_name' => 'Embarcação']);
        $type = app(SaveAssetType::class)->execute($actor, null, ['name' => 'Instrumento de teste', 'active' => true, 'fields' => []]);
        $company = ['tenant_id' => $member->tenant_id];
        $typeId = DB::table('legacy_customer_location_types')->insertGetId($company + [
            'code' => 'vessel', 'name' => 'Embarcação', 'type' => 'vessel',
        ]);
        DB::table('customer_locations')->where('id', $site->id)->update(['legacy_customer_location_type_id' => $typeId]);
        $sector = str_repeat('á', 160);
        $detail = str_repeat('ç', 255);
        $catalogId = DB::table('legacy_sector_catalog')->insertGetId($company + [
            'name' => $sector, 'customer_location_type_id' => $typeId,
        ]);
        $linkId = DB::table('legacy_customer_location_sectors')->insertGetId($company + [
            'customer_id' => $customer->id, 'customer_location_id' => $site->id,
            'customer_location_type_id' => $typeId, 'sector_catalog_id' => $catalogId,
        ]);
        $migration = require database_path('migrations/2026_12_26_235907_simplify_customer_locations.php');
        $assets = [];
        foreach ([[$linkId, $detail, $sector.' – '.$detail], [$linkId, null, $sector], [null, '0', '0'], [null, null, null]] as [$link, $original, $expected]) {
            $asset = AssetFixture::existing(['customer_id' => $customer->id, 'asset_type_id' => $type->id]);
            DB::table('assets')->where('id', $asset->id)->update([
                'legacy_customer_location_sector_id' => $link, 'legacy_location_detail' => $original,
                'customer_location_id' => $site->id,
            ]);
            $assets[] = [$asset, $expected];
        }
        $migration->copyDetails();
        $migration->copyDetails();
        foreach ($assets as [$asset, $expected]) {
            $this->assertSame($expected, $asset->refresh()->location_detail);
            $this->assertArrayNotHasKey('legacy_location_detail', $asset->toArray());
            $this->assertSame(0, $asset->locationMovements()->count());
        }

        $manage->saveLocation($actor, $customer, $site, ['type_name' => 'Base terrestre', 'name' => $site->name]);
        $asset = $assets[0][0];
        app(SaveAsset::class)->move($actor, [$asset->id], ['customer_location_id' => null, 'location_detail' => 'Novo local']);
        $this->assertNull($asset->refresh()->customer_location_id);
        $this->assertSame($linkId, $asset->legacy_customer_location_sector_id);
        $this->assertSame($detail, $asset->legacy_location_detail);
        $this->assertSame($sector.' – '.$detail, $asset->locationMovements()->sole()->previous_location['location_detail']);
    }
}
