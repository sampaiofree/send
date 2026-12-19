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
        if (! Schema::hasTable('customer_location_types')) {
            Schema::create('customer_location_types', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
                $table->string('code', 80);
                $table->string('name', 160)->collation('utf8mb4_0900_ai_ci');
                $table->string('type', 32)->collation('utf8mb4_0900_as_cs');
                $table->boolean('active')->default(true);
                $table->timestamps();
                $table->unique(['tenant_id', 'id']);
                $table->unique(['tenant_id', 'id', 'type'], 'location_type_classification_uq');
                $table->unique(['tenant_id', 'code']);
                $table->unique(['tenant_id', 'name']);
            });
            DB::statement("ALTER TABLE customer_location_types ADD CONSTRAINT location_type_check CHECK (type IN ('site','vessel','facility','other'))");
        }
        if (! Schema::hasColumn('customer_locations', 'customer_location_type_id')) {
            Schema::table('customer_locations', function (Blueprint $table) {
                $table->foreignId('customer_location_type_id')->nullable();
                foreach (['external_code', 'vessel_type', 'imo_number', 'responsible_name', 'phone', 'email'] as $field) {
                    $table->string($field, $field === 'email' ? 255 : 160)->nullable();
                }
            });
        }
        DB::table('tenants')->select('id')->orderBy('id')->chunkById(100, function ($tenants) {
            foreach ($tenants as $tenant) {
                LocationCatalogDefaults::provisionTypes($tenant->id);
            }
        });
        DB::statement('UPDATE customer_locations l JOIN customer_location_types t ON t.tenant_id=l.tenant_id AND t.code COLLATE utf8mb4_0900_as_cs=l.type SET l.customer_location_type_id=t.id');
        Schema::table('customer_locations', function (Blueprint $table) {
            $table->foreignId('customer_location_type_id')->nullable(false)->change();
            $table->foreign(['tenant_id', 'customer_location_type_id', 'type'], 'location_catalog_type_fk')->references(['tenant_id', 'id', 'type'])->on('customer_location_types')->restrictOnDelete();
            $table->unique(['tenant_id', 'customer_id', 'id', 'customer_location_type_id'], 'location_catalog_context_uq');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Os tipos de instalação integram o histórico cadastral.');
    }
};
