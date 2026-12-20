<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_request_items', function (Blueprint $table) {
            $table->foreignId('asset_type_version_id')->nullable();
            $table->json('equipment_data')->nullable();
            $table->text('equipment_label')->nullable();
            $table->unique(['tenant_id', 'customer_id', 'id'], 'cri_customer_identity');
            // Identified assets keep asset_type_id null under cri_valid.
            $table->foreign(['tenant_id', 'asset_type_version_id'], 'cri_version_fk')
                ->references(['tenant_id', 'id'])->on('asset_type_versions')->restrictOnDelete();
            $table->foreign(['tenant_id', 'asset_type_id', 'asset_type_version_id'], 'cri_type_version_fk')
                ->references(['tenant_id', 'asset_type_id', 'id'])->on('asset_type_versions')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE customer_request_items ADD CONSTRAINT cri_equipment_check CHECK (
            (asset_type_version_id IS NULL AND equipment_data IS NULL)
            OR (asset_type_version_id IS NOT NULL AND (asset_id IS NOT NULL OR asset_type_id IS NOT NULL)))');
        Schema::table('proposal_items', function (Blueprint $table) {
            $table->foreignId('source_request_item_id')->nullable();
            $table->foreign(['tenant_id', 'customer_id', 'source_request_item_id'], 'proposal_request_item_fk')
                ->references(['tenant_id', 'customer_id', 'id'])->on('customer_request_items')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw_if(DB::table('customer_request_items')->whereNotNull('asset_type_version_id')->exists()
            || DB::table('proposal_items')->whereNotNull('source_request_item_id')->exists(),
            RuntimeException::class, 'Preserve o histórico das solicitações.');
        Schema::table('proposal_items', function (Blueprint $table) {
            $table->dropForeign('proposal_request_item_fk');
            $table->dropColumn('source_request_item_id');
        });
        DB::statement('ALTER TABLE customer_request_items DROP CHECK cri_equipment_check');
        Schema::table('customer_request_items', function (Blueprint $table) {
            $table->dropForeign('cri_version_fk');
            $table->dropForeign('cri_type_version_fk');
            $table->dropUnique('cri_customer_identity');
            $table->dropColumn(['asset_type_version_id', 'equipment_data', 'equipment_label']);
        });
    }
};
