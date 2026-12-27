<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE message_templates MODIFY channel ENUM('smtp','chait','shared') NOT NULL");
        DB::statement('ALTER TABLE portal_certificate_deliveries ADD template_version INT UNSIGNED NULL');
    }

    public function down(): void
    {
        if (DB::table('message_templates')->where('channel', 'shared')->exists()
            || DB::table('portal_certificate_deliveries')->whereNotNull('template_version')->exists()) {
            throw new RuntimeException('Preserve as versões dos modelos e avisos de certificados.');
        }

        DB::statement('ALTER TABLE portal_certificate_deliveries DROP COLUMN template_version');
        DB::statement("ALTER TABLE message_templates MODIFY channel ENUM('smtp','chait') NOT NULL");
    }
};
