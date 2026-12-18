<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('document_type', 32);
            $table->string('series_key', 80);
            $table->string('prefix', 40)->nullable();
            $table->string('suffix', 40)->nullable();
            $table->string('year_format', 16);
            $table->boolean('reset_annually');
            $table->unsignedInteger('padding');
            $table->unsignedInteger('initial_counter');
            $table->boolean('active')->default(true);
            $table->timestamps(6);
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'id', 'document_type'], 'document_sequences_type_identity_uq');
            $table->unique(['tenant_id', 'document_type', 'series_key'], 'document_sequences_series_uq');
        });

        Schema::create('document_sequence_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('sequence_id');
            $table->unsignedInteger('period_key');
            $table->unsignedBigInteger('last_allocated');
            $table->timestamps(6);
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'sequence_id', 'period_key'], 'document_counters_period_uq');
            $table->foreign(['tenant_id', 'sequence_id'], 'document_counters_sequence_fk')->references(['tenant_id', 'id'])->on('document_sequences')->restrictOnDelete();
        });

        Schema::create('document_numbers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('sequence_id');
            $table->string('document_type', 32);
            $table->unsignedInteger('period_key');
            $table->unsignedBigInteger('counter_value')->nullable();
            $table->string('display_number', 160);
            $table->string('normalized_number', 160);
            $table->json('format_snapshot');
            $table->string('source', 16);
            $table->unsignedBigInteger('reserved_by_membership_id');
            $table->dateTime('reserved_at', 6);
            $table->string('state', 16);
            $table->string('request_key', 128)->collation('utf8mb4_bin');
            $table->timestamps(6);
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'id', 'document_type'], 'document_numbers_type_identity_uq');
            $table->unique(['tenant_id', 'sequence_id', 'period_key', 'counter_value'], 'document_numbers_counter_uq');
            $table->unique(['tenant_id', 'document_type', 'normalized_number'], 'document_numbers_display_uq');
            $table->unique(['tenant_id', 'request_key'], 'document_numbers_request_uq');
            $table->foreign(['tenant_id', 'sequence_id', 'document_type'], 'document_numbers_sequence_type_fk')->references(['tenant_id', 'id', 'document_type'])->on('document_sequences')->restrictOnDelete();
            $table->foreign(['tenant_id', 'reserved_by_membership_id'], 'document_numbers_membership_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE document_sequences ADD CONSTRAINT document_sequences_format_check CHECK (
            document_type IN ('proposal', 'work_order', 'certificate', 'report')
            AND year_format IN ('none', 'yy', 'yyyy')
            AND (reset_annually = 0 OR year_format <> 'none')
            AND padding BETWEEN 1 AND 19 AND initial_counter >= 1
        )");
        DB::statement('ALTER TABLE document_sequence_counters ADD CONSTRAINT document_counters_range_check CHECK (period_key <= 9999 AND last_allocated <= 9223372036854775807)');
        DB::statement("ALTER TABLE document_numbers ADD CONSTRAINT document_numbers_reservation_check CHECK (
            period_key <= 9999
            AND (counter_value IS NULL OR counter_value BETWEEN 1 AND 9223372036854775807)
            AND (source = 'imported' OR (source = 'generated' AND counter_value IS NOT NULL))
            AND state IN ('reserved', 'assigned', 'abandoned')
        )");
    }

    public function down(): void
    {
        throw_if(DB::table('document_numbers')->exists() || DB::table('document_sequence_counters')->exists() || DB::table('document_sequences')->exists(), RuntimeException::class, 'A numeração possui histórico.');
        Schema::dropIfExists('document_numbers');
        Schema::dropIfExists('document_sequence_counters');
        Schema::dropIfExists('document_sequences');
    }
};
