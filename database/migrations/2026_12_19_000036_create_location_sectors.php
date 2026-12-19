<?php

use App\Services\Locations\LocationCatalogDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('permissions')->insertOrIgnore(['key' => 'sectors.create']);
        Schema::create('sector_catalog', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_location_type_id');
            $table->string('name', 160)->collation('utf8mb4_0900_ai_ci');
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'customer_location_type_id', 'id'], 'sector_catalog_context_uq');
            $table->unique(['tenant_id', 'customer_location_type_id', 'name'], 'sector_catalog_name_uq');
            $table->foreign(['tenant_id', 'customer_location_type_id'], 'sector_type_fk')->references(['tenant_id', 'id'])->on('customer_location_types')->restrictOnDelete();
        });
        Schema::create('customer_location_sectors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id');
            $table->foreignId('customer_id');
            $table->foreignId('customer_location_id');
            $table->foreignId('customer_location_type_id');
            $table->foreignId('sector_catalog_id');
            $table->timestamps();
            $table->unique(['tenant_id', 'customer_location_id', 'sector_catalog_id'], 'location_sector_uq');
            $table->unique(['tenant_id', 'customer_id', 'customer_location_id', 'id'], 'location_sector_context_uq');
            $table->foreign(['tenant_id', 'customer_id', 'customer_location_id', 'customer_location_type_id'], 'location_sector_location_fk')->references(['tenant_id', 'customer_id', 'id', 'customer_location_type_id'])->on('customer_locations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_location_type_id', 'sector_catalog_id'], 'location_sector_catalog_fk')->references(['tenant_id', 'customer_location_type_id', 'id'])->on('sector_catalog')->restrictOnDelete();
        });
        Schema::table('assets', function (Blueprint $table) {
            $table->foreignId('customer_location_sector_id')->nullable();
            $table->foreign(['tenant_id', 'customer_id', 'customer_location_id', 'customer_location_sector_id'], 'asset_location_sector_fk')->references(['tenant_id', 'customer_id', 'customer_location_id', 'id'])->on('customer_location_sectors')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE assets ADD CONSTRAINT asset_sector_location_check CHECK (customer_location_sector_id IS NULL OR customer_location_id IS NOT NULL)');
        DB::table('tenants')->select('id')->orderBy('id')->chunkById(100, function ($tenants) {
            foreach ($tenants as $tenant) {
                LocationCatalogDefaults::provisionSectors($tenant->id);
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Os setores integram o histórico cadastral.');
    }
};
