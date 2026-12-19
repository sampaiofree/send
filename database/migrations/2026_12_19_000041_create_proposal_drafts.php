<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function identity(Blueprint $t): void
    {
        $t->id();
        $t->foreignId('tenant_id')->constrained()->restrictOnDelete();
        $t->foreignId('customer_id');
        $t->timestamps(6);
        $t->unique(['tenant_id', 'id']);
        $t->unique(['tenant_id', 'customer_id', 'id']);
        $t->foreign(['tenant_id', 'customer_id'], $t->getTable().'_customer_fk')->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
    }

    private function link(Blueprint $t, string $column, string $table, bool $customer = false): void
    {
        $prefix = $customer ? ['tenant_id', 'customer_id'] : ['tenant_id'];
        $t->foreign([...$prefix, $column], $t->getTable().'_'.$column.'_fk')->references([...$prefix, 'id'])->on($table)->restrictOnDelete();
    }

    public function up(): void
    {
        Schema::create('proposals', function (Blueprint $t) {
            $this->identity($t);
            $t->string('document_type', 32)->default('proposal');
            $t->foreignId('document_number_id')->nullable();
            $t->foreignId('current_revision_id')->nullable();
            $t->foreignId('created_by_membership_id');
            $t->uuid('registration_key');
            $t->dateTime('archived_at', 6)->nullable();
            $t->unique(['tenant_id', 'registration_key']);
            $t->unique(['tenant_id', 'document_number_id']);
            $t->foreign(['tenant_id', 'document_number_id', 'document_type'], 'proposal_number_fk')->references(['tenant_id', 'id', 'document_type'])->on('document_numbers')->restrictOnDelete();
            $this->link($t, 'created_by_membership_id', 'tenant_user');
        });

        Schema::create('proposal_revisions', function (Blueprint $t) {
            $this->identity($t);
            $t->foreignId('proposal_id');
            $t->unsignedInteger('revision_no')->default(0);
            $t->string('status', 32)->default('draft');
            $t->string('model_type', 32);
            $t->foreignId('customer_contact_id')->nullable();
            $t->foreignId('customer_location_id')->nullable();
            $t->date('issue_date')->nullable();
            $t->date('valid_until')->nullable();
            $t->string('purchase_order_reference', 120)->nullable();
            foreach (['payment_terms', 'delivery_terms', 'freight_terms', 'billing_instructions', 'technical_scope', 'supplier_responsibilities', 'customer_responsibilities', 'commercial_conditions', 'notes'] as $field) {
                $t->text($field)->nullable();
            }
            foreach (['subtotal', 'discount_total', 'grand_total'] as $field) {
                $t->decimal($field, 14, 2)->default(0);
            }
            $t->json('snapshot')->nullable();
            $t->foreignId('pdf_file_id')->nullable();
            $t->foreignId('created_by_membership_id');
            $t->text('change_reason')->nullable();
            $t->dateTime('formalized_at', 6)->nullable();
            $t->unique(['tenant_id', 'proposal_id', 'revision_no'], 'pr_revision_uq');
            $t->unique(['tenant_id', 'proposal_id', 'id'], 'pr_proposal_uq');
            $t->index(['tenant_id', 'customer_id', 'status', 'valid_until'], 'pr_customer_status_idx');
            $this->link($t, 'proposal_id', 'proposals', true);
            $this->link($t, 'customer_contact_id', 'customer_contacts', true);
            $this->link($t, 'customer_location_id', 'customer_locations', true);
            $this->link($t, 'pdf_file_id', 'stored_files', true);
            $this->link($t, 'created_by_membership_id', 'tenant_user');
        });
        Schema::table('proposals', fn (Blueprint $t) => $t->foreign(['tenant_id', 'id', 'current_revision_id'], 'proposal_revision_fk')->references(['tenant_id', 'proposal_id', 'id'])->on('proposal_revisions')->restrictOnDelete());

        Schema::create('proposal_items', function (Blueprint $t) {
            $this->identity($t);
            $t->foreignId('proposal_revision_id');
            $t->unsignedInteger('line_no');
            $t->foreignId('service_id');
            $t->foreignId('asset_type_id')->nullable();
            $t->foreignId('asset_id')->nullable();
            $t->foreignId('customer_location_id')->nullable();
            $t->string('planned_mode', 16);
            $t->text('description');
            $t->decimal('quantity', 12, 3);
            foreach (['unit_price', 'discount', 'line_total'] as $field) {
                $t->decimal($field, 14, 2);
            }
            $t->string('classification_hint', 32)->nullable();
            $t->text('notes')->nullable();
            $t->json('service_snapshot')->nullable();
            $t->unique(['tenant_id', 'proposal_revision_id', 'line_no'], 'pi_line_uq');
            $this->link($t, 'proposal_revision_id', 'proposal_revisions', true);
            $this->link($t, 'service_id', 'services');
            $this->link($t, 'asset_type_id', 'asset_types');
            $this->link($t, 'asset_id', 'assets', true);
            $this->link($t, 'customer_location_id', 'customer_locations', true);
        });

        DB::statement("ALTER TABLE proposals ADD CONSTRAINT proposal_draft_check CHECK (document_type='proposal' AND document_number_id IS NULL AND current_revision_id IS NULL AND archived_at IS NULL)");
        DB::statement("ALTER TABLE proposal_revisions ADD CONSTRAINT pr_draft_check CHECK (revision_no=0 AND status='draft' AND model_type IN ('commercial','technical') AND formalized_at IS NULL AND pdf_file_id IS NULL AND snapshot IS NULL AND change_reason IS NULL AND (issue_date IS NULL OR valid_until IS NULL OR valid_until>=issue_date))");
        DB::statement('ALTER TABLE proposal_revisions ADD CONSTRAINT pr_totals_check CHECK (subtotal>=0 AND discount_total>=0 AND grand_total>=0 AND grand_total=subtotal-discount_total)');
        DB::statement("ALTER TABLE proposal_items ADD CONSTRAINT pi_draft_check CHECK (line_no>0 AND quantity>0 AND CHAR_LENGTH(TRIM(description))>0 AND unit_price>=0 AND discount>=0 AND line_total>=0 AND line_total=ROUND(quantity*unit_price,2)-discount AND (asset_id IS NULL OR (asset_type_id IS NOT NULL AND quantity=1)) AND (asset_type_id IS NULL OR quantity=FLOOR(quantity)) AND planned_mode IN ('field','laboratory') AND service_snapshot IS NULL)");
    }

    public function down(): void
    {
        if (DB::table('proposals')->exists()) {
            throw new RuntimeException('Preserve o histórico das propostas registradas.');
        }
        Schema::dropIfExists('proposal_items');
        Schema::table('proposals', fn (Blueprint $t) => $t->dropForeign('proposal_revision_fk'));
        Schema::dropIfExists('proposal_revisions');
        Schema::dropIfExists('proposals');
    }
};
