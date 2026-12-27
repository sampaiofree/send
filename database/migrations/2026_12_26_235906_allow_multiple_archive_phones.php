<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // A NULL in a MySQL unique index would allow duplicate e-mails.
        DB::statement("ALTER TABLE portal_certificate_deliveries
            DROP INDEX portal_delivery_once,
            ADD UNIQUE KEY portal_delivery_once (
                tenant_id, operation_uuid, certificate_revision_id, customer_contact_id, channel,
                (CASE WHEN initial_import = 1 AND channel = 'chait' THEN phone_key ELSE '' END)
            )");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE portal_certificate_deliveries
            DROP INDEX portal_delivery_once,
            ADD UNIQUE KEY portal_delivery_once (tenant_id, operation_uuid, certificate_revision_id, customer_contact_id, channel)');
    }
};
