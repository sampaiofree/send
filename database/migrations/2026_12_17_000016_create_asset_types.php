<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('code', 80);
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'code']);
        });
        Schema::create('asset_type_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('asset_type_id');
            $table->unsignedInteger('version_no');
            $table->json('schema');
            $table->unsignedBigInteger('created_by_membership_id');
            $table->text('change_reason')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'asset_type_id', 'id'], 'asset_type_version_identity_uq');
            $table->unique(['tenant_id', 'asset_type_id', 'version_no'], 'asset_type_version_number_uq');
            $table->foreign(['tenant_id', 'asset_type_id'], 'asset_type_version_type_fk')->references(['tenant_id', 'id'])->on('asset_types')->restrictOnDelete();
            $table->foreign(['tenant_id', 'created_by_membership_id'], 'asset_type_version_author_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
        });
        Schema::table('asset_types', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'id', 'current_version_id'], 'asset_type_current_version_fk')->references(['tenant_id', 'asset_type_id', 'id'])->on('asset_type_versions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw_if(DB::table('asset_types')->exists(), RuntimeException::class, 'Os tipos possuem histórico.');
        Schema::table('asset_types', fn (Blueprint $table) => $table->dropForeign('asset_type_current_version_fk'));
        Schema::dropIfExists('asset_type_versions');
        Schema::dropIfExists('asset_types');
    }
};
