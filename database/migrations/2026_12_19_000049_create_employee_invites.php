<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('requested_by_membership_id');
            $table->foreignId('recipient_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('recipient_name');
            $table->string('recipient_email');
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedBigInteger('claimed_membership_id')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'recipient_email', 'expires_at']);
            $table->foreign(['tenant_id', 'requested_by_membership_id'], 'employee_invite_issuer_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
            $table->foreign(['tenant_id', 'claimed_membership_id'], 'employee_invite_claim_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('A reversão exige preservação dos convites e vínculos internos.');
    }
};
