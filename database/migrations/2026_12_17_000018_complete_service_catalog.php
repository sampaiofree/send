<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name', 160);
            $table->string('code', 80);
            $table->text('description')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps(6);
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'code']);
        });

        Schema::table('services', function (Blueprint $table) {
            $table->unsignedBigInteger('service_category_id')->nullable();
            $table->text('commercial_description')->nullable();
            $table->decimal('suggested_price', 14, 2)->nullable();
            $table->string('billing_unit', 32)->default('unidade');
            $table->string('execution_modes', 16)->default('both');
            $table->string('compatibility_mode', 16)->default('specific');
            $table->string('default_classification', 32)->nullable();
            $table->boolean('requires_asset')->default(true);
            $table->boolean('requires_document')->default(true);
            $table->boolean('requires_technical_approval')->default(true);
            $table->boolean('active')->default(false);
        });

        // Preserve identities and technical authorizations. Legacy services
        // remain inactive until their catalog data and compatibility are reviewed.
        foreach (DB::table('services')->distinct()->pluck('tenant_id') as $tenantId) {
            $categoryId = DB::table('service_categories')->insertGetId([
                'tenant_id' => $tenantId,
                'name' => 'Serviços a revisar',
                'code' => 'LEGACY-DEV-004',
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('services')->where('tenant_id', $tenantId)->update(['service_category_id' => $categoryId]);
        }

        Schema::table('services', function (Blueprint $table) {
            $table->unsignedBigInteger('service_category_id')->nullable(false)->change();
            $table->index(['tenant_id', 'service_category_id', 'active'], 'services_category_active_idx');
            $table->foreign(['tenant_id', 'service_category_id'], 'services_category_fk')->references(['tenant_id', 'id'])->on('service_categories')->restrictOnDelete();
        });

        Schema::create('asset_type_service', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('asset_type_id');
            $table->unsignedBigInteger('service_id');
            $table->timestamps(6);
            $table->unique(['tenant_id', 'asset_type_id', 'service_id'], 'asset_type_service_uq');
            $table->foreign(['tenant_id', 'asset_type_id'], 'asset_type_service_type_fk')->references(['tenant_id', 'id'])->on('asset_types')->restrictOnDelete();
            $table->foreign(['tenant_id', 'service_id'], 'asset_type_service_service_fk')->references(['tenant_id', 'id'])->on('services')->restrictOnDelete();
        });

        Schema::create('service_document_defaults', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('service_id');
            $table->string('classification', 32);
            $table->string('template_key', 100)->nullable();
            $table->string('document_kind', 32);
            $table->string('generation_mode', 16);
            $table->timestamps(6);
            $table->unique(['tenant_id', 'service_id', 'classification'], 'service_document_classification_uq');
            $table->foreign(['tenant_id', 'service_id'], 'service_document_service_fk')->references(['tenant_id', 'id'])->on('services')->restrictOnDelete();
        });

        DB::table('services')->orderBy('id')->chunkById(500, function ($services) {
            foreach ($services as $service) {
                foreach (['accredited', 'non_accredited', 'not_applicable'] as $classification) {
                    DB::table('service_document_defaults')->insert([
                        'tenant_id' => $service->tenant_id,
                        'service_id' => $service->id,
                        'classification' => $classification,
                        'document_kind' => 'certificate',
                        'generation_mode' => 'imported',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        });

        DB::statement("ALTER TABLE services ADD CONSTRAINT services_catalog_check CHECK (
            (suggested_price IS NULL OR suggested_price >= 0)
            AND execution_modes IN ('field', 'laboratory', 'both')
            AND compatibility_mode IN ('all', 'specific')
            AND (default_classification IS NULL OR default_classification IN ('accredited', 'non_accredited', 'not_applicable'))
        )");
        DB::statement("ALTER TABLE service_document_defaults ADD CONSTRAINT service_document_defaults_check CHECK (
            classification IN ('accredited', 'non_accredited', 'not_applicable')
            AND document_kind IN ('certificate', 'report')
            AND ((generation_mode = 'imported' AND template_key IS NULL) OR (generation_mode = 'native' AND template_key IS NOT NULL))
        )");
    }

    public function down(): void
    {
        throw_if(DB::table('services')->exists() || DB::table('service_categories')->exists(), RuntimeException::class, 'O catálogo possui dados.');
        Schema::dropIfExists('service_document_defaults');
        Schema::dropIfExists('asset_type_service');
        DB::statement('ALTER TABLE services DROP CHECK services_catalog_check');
        Schema::table('services', function (Blueprint $table) {
            $table->dropForeign('services_category_fk');
            $table->dropIndex('services_category_active_idx');
            $table->dropColumn(['service_category_id', 'commercial_description', 'suggested_price', 'billing_unit', 'execution_modes', 'compatibility_mode', 'default_classification', 'requires_asset', 'requires_document', 'requires_technical_approval', 'active']);
        });
        Schema::dropIfExists('service_categories');
    }
};
