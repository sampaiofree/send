<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps(6);
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('key', 120)->collation('utf8mb4_0900_as_cs')->unique();
            $table->text('description')->nullable();
            $table->timestamps(6);
        });

        Schema::create('role_permission', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('role_id');
            $table->foreignId('permission_id')->constrained('permissions')->restrictOnDelete();
            $table->timestamps(6);
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'role_id', 'permission_id']);
            $table->foreign(['tenant_id', 'role_id'])->references(['tenant_id', 'id'])->on('roles')->restrictOnDelete();
        });

        Schema::create('tenant_user_role', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('tenant_user_id');
            $table->unsignedBigInteger('role_id');
            $table->timestamps(6);
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'tenant_user_id', 'role_id']);
            $table->index(['tenant_id', 'role_id']);
            $table->foreign(['tenant_id', 'tenant_user_id'])->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
            $table->foreign(['tenant_id', 'role_id'])->references(['tenant_id', 'id'])->on('roles')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_user_role');
        Schema::dropIfExists('role_permission');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }
};
