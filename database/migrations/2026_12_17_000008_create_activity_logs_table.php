<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Minimum audit foundation required by SaaS administration.
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('actor_membership_id')->nullable();
            $table->string('actor_type', 32)->collation('utf8mb4_0900_as_cs');
            $table->string('action', 120);
            $table->string('subject_type', 100);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('before_data')->nullable();
            $table->json('after_data')->nullable();
            $table->json('context')->nullable();
            $table->dateTime('occurred_at', 6);
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'subject_type', 'subject_id', 'occurred_at'], 'activity_subject_idx');
            $table->index(['tenant_id', 'actor_user_id', 'occurred_at'], 'activity_actor_idx');
            $table->index(['tenant_id', 'action', 'occurred_at'], 'activity_action_idx');
            $table->foreign(['tenant_id', 'actor_membership_id'], 'activity_membership_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
            // Portal and customer references are added with their FKs when those entities exist.
        });

        DB::statement("ALTER TABLE activity_logs ADD CONSTRAINT activity_actor_type_check CHECK (actor_type IN ('internal','platform','system','portal'))");
        DB::statement('ALTER TABLE activity_logs ADD CONSTRAINT activity_membership_tenant_check CHECK (actor_membership_id IS NULL OR tenant_id IS NOT NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
