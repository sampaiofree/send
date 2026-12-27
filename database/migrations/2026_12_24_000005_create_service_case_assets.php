<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_cases', function (Blueprint $table) {
            $table->unique(['tenant_id', 'customer_id', 'id'], 'service_case_customer_identity');
        });
        Schema::create('service_case_assets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('service_case_id');
            $table->unsignedBigInteger('asset_id');
            $table->unsignedBigInteger('recorded_by_membership_id');
            $table->timestamp('created_at', 6);
            $table->unique(['tenant_id', 'service_case_id', 'asset_id'], 'case_asset_once');
            $table->foreign(['tenant_id', 'customer_id', 'service_case_id'], 'case_asset_case_fk')
                ->references(['tenant_id', 'customer_id', 'id'])->on('service_cases');
            $table->foreign(['tenant_id', 'customer_id', 'asset_id'], 'case_asset_asset_fk')
                ->references(['tenant_id', 'customer_id', 'id'])->on('assets');
            $table->foreign(['tenant_id', 'recorded_by_membership_id'], 'case_asset_member_fk')
                ->references(['tenant_id', 'id'])->on('tenant_user');
        });
    }
};
