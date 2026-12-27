<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE portal_certificate_deliveries
            ADD UNIQUE KEY portal_delivery_recipient (tenant_id, customer_id, customer_contact_id, id)');
        DB::statement('ALTER TABLE customer_portal_invites
            ADD COLUMN archive_delivery_id BIGINT UNSIGNED NULL,
            ADD CONSTRAINT portal_archive_invite_contact CHECK (archive_delivery_id IS NULL OR customer_contact_id IS NOT NULL),
            ADD CONSTRAINT portal_archive_invite_delivery FOREIGN KEY (tenant_id, customer_id, customer_contact_id, archive_delivery_id)
                REFERENCES portal_certificate_deliveries (tenant_id, customer_id, customer_contact_id, id) ON DELETE RESTRICT');
    }

    public function down(): void
    {
        throw_if(DB::table('customer_portal_invites')->whereNotNull('archive_delivery_id')->exists(),
            RuntimeException::class, 'Preserve a origem dos convites de importação do acervo.');
        DB::statement('ALTER TABLE customer_portal_invites
            DROP FOREIGN KEY portal_archive_invite_delivery, DROP CHECK portal_archive_invite_contact, DROP COLUMN archive_delivery_id');
        DB::statement('ALTER TABLE portal_certificate_deliveries DROP INDEX portal_delivery_recipient');
    }
};
