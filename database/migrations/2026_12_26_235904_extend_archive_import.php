<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // A transcribed date is independent of the operational due date and its source.
        DB::statement("ALTER TABLE certificate_revisions
            ADD archive_next_due_date DATE NULL,
            ADD CONSTRAINT cert_archive_due_date_check CHECK (archive_next_due_date IS NULL OR origin = 'archive')");

        DB::statement("ALTER TABLE portal_certificate_deliveries
            DROP CHECK portal_delivery_channel,
            ADD CONSTRAINT portal_delivery_channel CHECK (
                (channel='email' AND phone_key IS NULL AND integration_version IS NULL AND event_uuid IS NULL)
                OR (channel='chait' AND phone_key IS NOT NULL AND integration_version IS NOT NULL AND event_uuid IS NOT NULL)
            )");
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve as datas do acervo e o histórico de entregas.');
    }
};
