<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', fn (Blueprint $table) => $table->unsignedBigInteger('next_asset_number')->default(1));
        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('customer_location_id')->nullable();
            $table->unsignedBigInteger('asset_type_id');
            $table->unsignedBigInteger('asset_type_version_id');
            $table->string('internal_code', 80);
            $table->string('name')->nullable();
            $table->string('tag', 120)->nullable();
            $table->string('serial_number', 120)->nullable();
            $table->string('manufacturer', 160)->nullable();
            $table->string('model', 160)->nullable();
            $table->string('location_detail')->nullable();
            $table->json('specifications');
            $table->string('status', 32)->collation('utf8mb4_0900_as_cs')->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'customer_id', 'id'], 'assets_customer_identity_uq');
            $table->unique(['tenant_id', 'internal_code']);
            $table->index(['tenant_id', 'customer_id', 'tag']);
            $table->index(['tenant_id', 'customer_id', 'serial_number']);
            $table->index(['tenant_id', 'customer_id', 'customer_location_id'], 'assets_location_idx');
            $table->index(['tenant_id', 'asset_type_id', 'status']);
            $table->foreign(['tenant_id', 'customer_id'], 'assets_customer_fk')->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_id', 'customer_location_id'], 'assets_location_fk')->references(['tenant_id', 'customer_id', 'id'])->on('customer_locations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'asset_type_id'], 'assets_type_fk')->references(['tenant_id', 'id'])->on('asset_types')->restrictOnDelete();
            $table->foreign(['tenant_id', 'asset_type_id', 'asset_type_version_id'], 'assets_version_fk')->references(['tenant_id', 'asset_type_id', 'id'])->on('asset_type_versions')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE assets ADD CONSTRAINT assets_status_check CHECK (status IN ('active','inactive','out_of_service'))");
    }

    public function down(): void
    {
        throw_if(DB::table('assets')->exists(), RuntimeException::class, 'O cadastro de equipamentos possui histórico.');
        Schema::dropIfExists('assets');
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('next_asset_number'));
    }
};
