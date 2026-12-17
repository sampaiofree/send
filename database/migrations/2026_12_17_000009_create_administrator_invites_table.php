<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('administrator_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('requested_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('recipient_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('recipient_name');
            $table->string('recipient_email');
            $table->string('purpose', 32)->collation('utf8mb4_0900_as_cs');
            $table->char('token_hash', 64)->collation('utf8mb4_0900_as_cs')->unique();
            $table->text('reason');
            $table->dateTime('expires_at', 6);
            $table->dateTime('claimed_at', 6)->nullable();
            $table->unsignedBigInteger('claimed_membership_id')->nullable();
            $table->dateTime('revoked_at', 6)->nullable();
            $table->timestamps(6);

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'claimed_at', 'revoked_at', 'expires_at'], 'administrator_invites_state_idx');
            $table->foreign(['tenant_id', 'claimed_membership_id'], 'administrator_invite_membership_fk')
                ->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE administrator_invites ADD CONSTRAINT administrator_invite_purpose_check CHECK (purpose IN ('provision','recovery'))");
        DB::statement('ALTER TABLE administrator_invites ADD CONSTRAINT administrator_invite_claim_check CHECK ((claimed_at IS NULL) = (claimed_membership_id IS NULL))');
        DB::statement('ALTER TABLE administrator_invites ADD CONSTRAINT administrator_invite_final_state_check CHECK (claimed_at IS NULL OR revoked_at IS NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('administrator_invites');
    }
};
