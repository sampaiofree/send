<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_case_assets', function (Blueprint $table) {
            $table->timestamp('removed_at', 6)->nullable();
            $table->unsignedBigInteger('removed_by_membership_id')->nullable();
            $table->unsignedTinyInteger('active_slot')->nullable()->storedAs('IF(removed_at IS NULL,1,NULL)');
            $table->foreign(['tenant_id', 'removed_by_membership_id'], 'case_asset_removed_member_fk')
                ->references(['tenant_id', 'id'])->on('tenant_user');
            $table->unique(['tenant_id', 'service_case_id', 'asset_id', 'active_slot'], 'case_asset_active_once');
        });

        Schema::table('service_case_assets', function (Blueprint $table) {
            $table->dropUnique('case_asset_once');
        });
    }
};
