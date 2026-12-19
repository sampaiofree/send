<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_execution_items', fn (Blueprint $table) => $table->unique(['tenant_id', 'customer_id', 'work_order_id', 'asset_id', 'id'], 'custody_execution_context_uq'));

        Schema::create('asset_custody_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('work_order_id');
            $table->foreignId('customer_id');
            $table->foreignId('asset_id');
            $table->foreignId('execution_item_id')->nullable();
            $table->string('event_type', 32);
            $table->dateTime('occurred_at', 6);
            $table->foreignId('recorded_by_membership_id');
            $table->string('external_person_name')->nullable();
            $table->text('condition_notes')->nullable();
            $table->json('asset_snapshot');
            $table->foreignId('evidence_file_id')->nullable();
            $table->uuid('registration_key');
            $table->timestamp('created_at', 6);
            $table->unique(['tenant_id', 'registration_key', 'asset_id'], 'custody_request_asset_uq');
            $table->index(['tenant_id', 'work_order_id', 'occurred_at'], 'custody_order_time_idx');
            $table->index(['tenant_id', 'asset_id', 'occurred_at'], 'custody_asset_time_idx');
            $table->index(['tenant_id', 'work_order_id', 'asset_id', 'id'], 'custody_current_idx');
            $table->foreign(['tenant_id', 'customer_id', 'work_order_id'], 'custody_order_fk')->references(['tenant_id', 'customer_id', 'id'])->on('work_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_id', 'asset_id'], 'custody_asset_fk')->references(['tenant_id', 'customer_id', 'id'])->on('assets')->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_id', 'work_order_id', 'asset_id', 'execution_item_id'], 'custody_execution_fk')->references(['tenant_id', 'customer_id', 'work_order_id', 'asset_id', 'id'])->on('service_execution_items')->restrictOnDelete();
            $table->foreign(['tenant_id', 'recorded_by_membership_id'], 'custody_recorder_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_id', 'evidence_file_id'], 'custody_evidence_fk')->references(['tenant_id', 'customer_id', 'id'])->on('stored_files')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE asset_custody_events ADD CONSTRAINT custody_event_check CHECK (event_type IN ('received','condition_checked','released','returned') AND JSON_TYPE(asset_snapshot)='OBJECT')");
        DB::statement("ALTER TABLE stored_files DROP CHECK files_purpose_check, ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('company_logo','technical_evidence','demo_pdf','execution_attachment','custody_evidence'))");
        DB::statement("ALTER TABLE stored_files ADD CONSTRAINT files_custody_customer_check CHECK (purpose<>'custody_evidence' OR customer_id IS NOT NULL)");
        DB::table('permissions')->insertOrIgnore(['key' => 'asset_custody.record']);
    }

    public function down(): void
    {
        if (DB::table('asset_custody_events')->exists() || DB::table('stored_files')->where('purpose', 'custody_evidence')->exists()) {
            throw new RuntimeException('Preserve o histórico de custódia antes da reversão.');
        }
        DB::statement("ALTER TABLE stored_files DROP CHECK files_custody_customer_check, DROP CHECK files_purpose_check, ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('company_logo','technical_evidence','demo_pdf','execution_attachment'))");
        Schema::drop('asset_custody_events');
        // Keep the additive identity index and catalog permission to preserve FKs and configured roles.
    }
};
