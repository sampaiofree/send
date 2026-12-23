<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE service_due_records
            MODIFY certificate_revision_id BIGINT UNSIGNED NULL,
            ADD technical_record_id BIGINT UNSIGNED NULL,
            ADD CONSTRAINT due_technical_uq UNIQUE (tenant_id, technical_record_id),
            ADD CONSTRAINT due_technical_fk FOREIGN KEY (tenant_id, customer_id, execution_item_id, technical_record_id)
                REFERENCES technical_records (tenant_id, customer_id, execution_item_id, id) ON DELETE RESTRICT,
            ADD CONSTRAINT due_one_origin CHECK ((certificate_revision_id IS NULL) <> (technical_record_id IS NULL))');
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve o histórico de confirmações de prazo por execução.');
    }
};
