<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL commits DDL separately. Each step can resume after interruption.
        if (Schema::hasTable('customer_location_types')) {
            DB::statement('RENAME TABLE customer_location_types TO legacy_customer_location_types,
                sector_catalog TO legacy_sector_catalog, customer_location_sectors TO legacy_customer_location_sectors');
        }

        if (! Schema::hasColumn('customer_locations', 'type_name')) {
            DB::statement('ALTER TABLE customer_locations
                ADD type_name VARCHAR(160) NULL AFTER type,
                DROP FOREIGN KEY location_catalog_type_fk,
                ADD CONSTRAINT legacy_location_type_fk FOREIGN KEY (tenant_id, customer_location_type_id)
                    REFERENCES legacy_customer_location_types (tenant_id, id) ON DELETE RESTRICT');
        }
        if (Schema::hasColumn('customer_locations', 'customer_location_type_id')) {
            DB::statement('ALTER TABLE customer_locations
                CHANGE customer_location_type_id legacy_customer_location_type_id BIGINT UNSIGNED NULL');
        }

        DB::statement('UPDATE customer_locations l JOIN legacy_customer_location_types t
            ON t.tenant_id = l.tenant_id AND t.id = l.legacy_customer_location_type_id
            SET l.type_name = t.name WHERE l.type_name IS NULL');
        DB::statement('ALTER TABLE customer_locations MODIFY type_name VARCHAR(160) NOT NULL');

        // Keep the original sector link scoped to its owner, independent of future moves.
        if (! Schema::hasIndex('legacy_customer_location_sectors', 'legacy_sector_owner_uq')) {
            DB::statement('ALTER TABLE legacy_customer_location_sectors
                ADD UNIQUE KEY legacy_sector_owner_uq (tenant_id, customer_id, id)');
        }
        if (! Schema::hasColumn('assets', 'legacy_location_detail')) {
            DB::statement('ALTER TABLE assets
                DROP CHECK asset_sector_location_check,
                DROP FOREIGN KEY asset_location_sector_fk,
                ADD CONSTRAINT legacy_asset_sector_fk FOREIGN KEY (tenant_id, customer_id, customer_location_sector_id)
                    REFERENCES legacy_customer_location_sectors (tenant_id, customer_id, id) ON DELETE RESTRICT,
                RENAME COLUMN location_detail TO legacy_location_detail');
        }
        if (! Schema::hasColumn('assets', 'location_detail')) {
            DB::statement('ALTER TABLE assets
                RENAME COLUMN customer_location_sector_id TO legacy_customer_location_sector_id,
                ADD location_detail VARCHAR(512) NULL AFTER legacy_location_detail');
        }

        $this->copyDetails();
    }

    public function copyDetails(): void
    {
        DB::statement(<<<'SQL'
            UPDATE assets a
            LEFT JOIN legacy_customer_location_sectors s ON s.tenant_id = a.tenant_id
                AND s.customer_id = a.customer_id AND s.id = a.legacy_customer_location_sector_id
            LEFT JOIN legacy_sector_catalog c ON c.tenant_id = s.tenant_id
                AND c.customer_location_type_id = s.customer_location_type_id AND c.id = s.sector_catalog_id
            SET a.location_detail = CASE WHEN c.id IS NULL THEN a.legacy_location_detail
                ELSE CONCAT_WS(' – ', c.name, NULLIF(a.legacy_location_detail, '')) END
            WHERE a.location_detail IS NULL AND (a.legacy_location_detail IS NOT NULL OR c.id IS NOT NULL)
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Tipos livres e complementos não podem ser revertidos sem perda de dados.');
    }
};
