<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_classification_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('service_id');
            $table->string('classification', 32);
            $table->decimal('suggested_price', 14, 2);
            $table->timestamps(6);
            $table->unique(['tenant_id', 'service_id', 'classification'], 'service_classification_price_uq');
            $table->foreign(['tenant_id', 'service_id'], 'service_classification_price_service_fk')
                ->references(['tenant_id', 'id'])->on('services')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE service_classification_prices ADD CONSTRAINT service_classification_price_check CHECK (
            CAST(classification AS BINARY) IN ('accredited', 'non_accredited', 'not_applicable') AND suggested_price >= 0
        )");

        Schema::table('services', function (Blueprint $table) {
            // Null until processed. Changing the default or clearing prices must never reapply the legacy value.
            $table->boolean('legacy_price_pending')->nullable();
        });

        $this->backfill();
    }

    /** @return array<int, array{mapped: int, pending: int}> */
    public function backfill(bool $dryRun = false): array
    {
        $candidates = DB::table('services')->whereNotNull('suggested_price');
        if (Schema::hasColumn('services', 'legacy_price_pending')) {
            $candidates->whereNull('legacy_price_pending');
        }
        $counts = [];
        foreach ((clone $candidates)->distinct()->pluck('tenant_id') as $tenantId) {
            $services = (clone $candidates)->where('tenant_id', $tenantId);
            $counts[$tenantId] = DB::transaction(function () use ($services, $dryRun) {
                $mapped = (clone $services)->whereRaw("CAST(default_classification AS BINARY) IN ('accredited', 'non_accredited', 'not_applicable')");
                $count = $mapped->count();
                $pending = $services->count() - $count;
                if (! $dryRun) {
                    DB::table('service_classification_prices')->insertUsing(
                        ['tenant_id', 'service_id', 'classification', 'suggested_price', 'created_at', 'updated_at'],
                        (clone $mapped)->select('tenant_id', 'id', 'default_classification', 'suggested_price')->selectRaw('CURRENT_TIMESTAMP(6), CURRENT_TIMESTAMP(6)')
                    );
                    $mapped->update(['legacy_price_pending' => false]);
                    $services->update(['legacy_price_pending' => true]);
                }

                return ['mapped' => $count, 'pending' => $pending];
            });
        }

        return $counts;
    }

    public function down(): void
    {
        throw_if(DB::table('service_classification_prices')->exists() || DB::table('services')->whereNotNull('legacy_price_pending')->exists(),
            RuntimeException::class, 'Existem preços cadastrados ou processados no catálogo.');
        Schema::dropIfExists('service_classification_prices');
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn('legacy_price_pending'));
    }
};
