<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const FILE_TYPES = "'company_logo','technical_evidence','demo_pdf','execution_attachment','custody_evidence','certificate_candidate','certificate_final','discrepancy_evidence','proposal_pdf','proposal_decision_evidence','certificate_source'";

    private function link(Blueprint $t, string $field, string $target, bool $customer = false): void
    {
        $keys = $customer ? ['tenant_id', 'customer_id'] : ['tenant_id'];
        $t->foreign([...$keys, $field], $t->getTable().'_'.$field.'_fk')->references([...$keys, 'id'])->on($target)->restrictOnDelete();
    }

    public function up(): void
    {
        Schema::create('customer_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $t->foreignId('customer_id');
            $t->foreignId('customer_contact_id')->nullable();
            $t->foreignId('customer_location_id')->nullable();
            $t->foreignId('created_by_membership_id');
            $t->date('desired_date')->nullable();
            $t->text('notes')->nullable();
            $t->string('status', 24)->default('draft');
            $t->text('cancellation_reason')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps(6);
            $t->unique(['tenant_id', 'customer_id', 'id'], 'cr_customer_uq');
            $t->index(['tenant_id', 'status', 'created_at'], 'cr_queue_idx');
            $this->link($t, 'customer_id', 'customers');
            $this->link($t, 'customer_contact_id', 'customer_contacts', true);
            $this->link($t, 'customer_location_id', 'customer_locations', true);
            $this->link($t, 'created_by_membership_id', 'tenant_user');
        });
        DB::statement("ALTER TABLE customer_requests ADD CONSTRAINT cr_status_check CHECK (
            (status IN ('draft','awaiting_proposal','converted') AND cancellation_reason IS NULL)
            OR (status='cancelled' AND cancellation_reason IS NOT NULL AND CHAR_LENGTH(TRIM(cancellation_reason))>0))");
        Schema::create('customer_request_items', function (Blueprint $t) {
            $this->child($t);
            $t->foreignId('service_id')->nullable();
            $t->foreignId('asset_id')->nullable();
            $t->foreignId('asset_type_id')->nullable();
            $t->decimal('quantity', 12, 3);
            foreach (['measurement_range', 'tag', 'execution_location'] as $field) {
                $t->string($field)->nullable();
            }
            foreach (['calibration_points', 'description', 'notes'] as $field) {
                $t->text($field)->nullable();
            }
            $this->link($t, 'service_id', 'services');
            $this->link($t, 'asset_id', 'assets', true);
            $this->link($t, 'asset_type_id', 'asset_types');
        });
        DB::statement('ALTER TABLE customer_request_items ADD CONSTRAINT cri_valid CHECK (quantity>0 AND (asset_id IS NULL OR (asset_type_id IS NULL AND quantity=1)) AND (service_id IS NOT NULL OR (description IS NOT NULL AND CHAR_LENGTH(TRIM(description))>0)))');
        Schema::create('customer_request_files', function (Blueprint $t) {
            $this->child($t);
            $t->foreignId('stored_file_id');
            $t->unique(['tenant_id', 'stored_file_id'], 'cr_file_uq');
            $this->link($t, 'stored_file_id', 'stored_files', true);
        });
        Schema::create('customer_request_conversions', function (Blueprint $t) {
            $this->child($t);
            $t->foreignId('proposal_id');
            $t->unique(['tenant_id', 'customer_request_id'], 'cr_source_uq');
            $t->unique(['tenant_id', 'proposal_id'], 'cr_proposal_uq');
            $this->link($t, 'proposal_id', 'proposals', true);
        });
        DB::statement('ALTER TABLE stored_files DROP CHECK files_purpose_check, ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('.self::FILE_TYPES.",'customer_request_attachment')), ADD CONSTRAINT cr_file_check CHECK (purpose<>'customer_request_attachment' OR (customer_id IS NOT NULL AND mime_type IN ('application/pdf','image/png','image/jpeg') AND size_bytes BETWEEN 1 AND 10485760))");
        foreach (['customer_requests.view', 'customer_requests.manage', 'customer_requests.convert'] as $key) {
            DB::table('permissions')->insertOrIgnore(['key' => $key]);
        }
    }

    private function child(Blueprint $t): void
    {
        $t->id();
        $t->foreignId('tenant_id');
        $t->foreignId('customer_id');
        $t->foreignId('customer_request_id');
        $this->link($t, 'customer_request_id', 'customer_requests', true);
    }

    public function down(): void
    {
        if (DB::table('customer_requests')->exists() || DB::table('stored_files')->where('purpose', 'customer_request_attachment')->exists()) {
            throw new RuntimeException('Preserve o histórico das solicitações.');
        }
        DB::statement('ALTER TABLE stored_files DROP CHECK cr_file_check, DROP CHECK files_purpose_check, ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('.self::FILE_TYPES.'))');
        foreach (['customer_request_conversions', 'customer_request_files', 'customer_request_items', 'customer_requests'] as $table) {
            Schema::drop($table);
        }
    }
};
