<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_portal_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('customer_id');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('status', 16)->collation('utf8mb4_0900_as_cs');
            $table->dateTime('activated_at', 6);
            $table->dateTime('disabled_at', 6)->nullable();
            $table->unsignedBigInteger('access_version')->default(1);
            $table->unsignedBigInteger('active_customer_id')->nullable()->storedAs("CASE WHEN status='active' THEN customer_id ELSE NULL END");
            $table->timestamps(6);
            $table->unique(['tenant_id', 'customer_id', 'user_id'], 'portal_customer_user_uq');
            $table->unique(['tenant_id', 'active_customer_id'], 'portal_one_active_uq');
            $table->unique(['tenant_id', 'customer_id', 'id'], 'portal_customer_link_uq');
            $table->index(['user_id', 'tenant_id', 'status'], 'portal_login_idx');
            $table->foreign(['tenant_id', 'customer_id'], 'portal_customer_fk')->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE customer_portal_users ADD CONSTRAINT portal_status_check CHECK ((status='active' AND disabled_at IS NULL) OR (status='inactive' AND disabled_at IS NOT NULL))");

        Schema::create('customer_portal_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('requested_by_membership_id');
            $table->foreignId('recipient_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('recipient_name');
            $table->string('recipient_email');
            $table->char('token_hash', 64)->unique();
            $table->dateTime('expires_at', 6);
            $table->dateTime('claimed_at', 6)->nullable();
            $table->dateTime('revoked_at', 6)->nullable();
            $table->unsignedBigInteger('claimed_portal_link_id')->nullable();
            $table->timestamps(6);
            $table->index(['tenant_id', 'customer_id', 'claimed_at', 'revoked_at'], 'portal_invite_customer_idx');
            $table->foreign(['tenant_id', 'customer_id'], 'portal_invite_customer_fk')->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'requested_by_membership_id'], 'portal_invite_issuer_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_id', 'claimed_portal_link_id'], 'portal_invite_claim_fk')->references(['tenant_id', 'customer_id', 'id'])->on('customer_portal_users')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE customer_portal_invites ADD CONSTRAINT portal_invite_claim_check CHECK ((claimed_at IS NULL AND claimed_portal_link_id IS NULL) OR (claimed_at IS NOT NULL AND claimed_portal_link_id IS NOT NULL AND revoked_at IS NULL))');

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('actor_portal_link_id')->nullable();
            $table->foreign(['tenant_id', 'customer_id', 'actor_portal_link_id'], 'activity_portal_link_fk')->references(['tenant_id', 'customer_id', 'id'])->on('customer_portal_users')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE activity_logs ADD CONSTRAINT activity_portal_actor_check CHECK ((actor_type='portal' AND actor_portal_link_id IS NOT NULL AND tenant_id IS NOT NULL AND customer_id IS NOT NULL AND actor_user_id IS NOT NULL AND actor_membership_id IS NULL) OR (actor_type<>'portal' AND actor_portal_link_id IS NULL))");
    }

    public function down(): void
    {
        throw new RuntimeException('A reversão do acesso ao portal exige preservação explícita dos vínculos e da auditoria.');
    }
};
