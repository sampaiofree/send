<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', fn (Blueprint $t) => $t->json('service_case_format')->nullable());
        Schema::create('service_case_counters', function (Blueprint $t) {
            $t->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('period_key');
            $t->unsignedBigInteger('last_allocated');
            $t->primary(['tenant_id', 'period_key']);
        });
        Schema::create('service_cases', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('owner_id');
            $t->string('display_number', 160);
            $t->string('normalized_number', 160);
            $t->string('origin_key', 100);
            $t->unsignedInteger('version')->default(1);
            $t->json('commercial_changes')->nullable();
            $t->json('planning_changes')->nullable();
            $t->timestamps(6);
            $t->unique(['tenant_id', 'id']);
            $t->unique(['tenant_id', 'normalized_number']);
            $t->unique(['tenant_id', 'origin_key']);
            $t->index(['tenant_id', 'updated_at']);
            $t->foreign(['tenant_id', 'owner_id'])->references(['tenant_id', 'id'])->on('tenant_user');
            $t->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers');
            foreach (['customer_request', 'proposal', 'work_order'] as $source) {
                $t->unsignedBigInteger($source.'_id')->nullable();
                $t->unique(['tenant_id', $source.'_id']);
                $t->foreign(['tenant_id', 'customer_id', $source.'_id'], 'case_'.$source.'_fk')->references(['tenant_id', 'customer_id', 'id'])->on($source.'s');
            }
        });
        DB::statement('ALTER TABLE service_cases ADD CONSTRAINT case_origin_check CHECK (customer_request_id IS NOT NULL OR proposal_id IS NOT NULL OR work_order_id IS NOT NULL)');
        DB::statement("ALTER TABLE document_numbers DROP CHECK document_numbers_reservation_check,
            ADD CONSTRAINT document_numbers_case_check CHECK (period_key <= 9999
            AND (counter_value IS NULL OR counter_value BETWEEN 1 AND 9223372036854775807)
            AND (source = 'imported' OR (source = 'generated' AND counter_value IS NOT NULL)
            OR (source = 'inherited' AND counter_value IS NULL AND document_type IN ('proposal','work_order')
                AND JSON_CONTAINS_PATH(format_snapshot, 'one', '$.service_case_id') = 1))
            AND state IN ('reserved','assigned','abandoned'))");
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve números e vínculos. Desative a navegação de Atendimentos.');
    }
};
