<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE portal_certificate_deliveries
            ADD channel VARCHAR(12) NOT NULL DEFAULT 'email',
            ADD phone_key CHAR(64) NULL,
            ADD integration_version INT UNSIGNED NULL,
            ADD event_uuid CHAR(36) NULL UNIQUE,
            DROP INDEX portal_delivery_once,
            ADD UNIQUE KEY portal_delivery_once (tenant_id, operation_uuid, certificate_revision_id, customer_contact_id, channel),
            ADD CONSTRAINT portal_delivery_channel CHECK (
                (channel='email' AND phone_key IS NULL AND integration_version IS NULL AND event_uuid IS NULL)
                OR (channel='chait' AND initial_import=0 AND phone_key IS NOT NULL AND integration_version IS NOT NULL AND event_uuid IS NOT NULL)
            )");
    }

    public function down(): void
    {
        throw_if(DB::table('portal_certificate_deliveries')->where('channel', 'chait')->exists(), RuntimeException::class, 'Preserve o histórico de WhatsApp.');
        DB::statement('ALTER TABLE portal_certificate_deliveries DROP CHECK portal_delivery_channel, DROP INDEX portal_delivery_once,
            ADD UNIQUE KEY portal_delivery_once (tenant_id, operation_uuid, certificate_revision_id, customer_contact_id),
            DROP COLUMN channel, DROP COLUMN phone_key, DROP COLUMN integration_version, DROP COLUMN event_uuid');
    }
};
