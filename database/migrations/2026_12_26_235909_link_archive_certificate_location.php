<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE certificates
            ADD COLUMN customer_location_id BIGINT UNSIGNED NULL,
            ADD CONSTRAINT cert_archive_location_check CHECK (customer_location_id IS NULL OR origin = 'archive'),
            ADD CONSTRAINT cert_archive_location_fk FOREIGN KEY (tenant_id, customer_id, customer_location_id)
                REFERENCES customer_locations (tenant_id, customer_id, id) ON DELETE RESTRICT");
    }

    public function down(): void
    {
        throw_if(DB::table('certificates')->whereNotNull('customer_location_id')->exists(),
            RuntimeException::class, 'Preserve as unidades vinculadas ao acervo.');
        DB::statement('ALTER TABLE certificates DROP FOREIGN KEY cert_archive_location_fk,
            DROP CHECK cert_archive_location_check, DROP COLUMN customer_location_id');
    }
};
