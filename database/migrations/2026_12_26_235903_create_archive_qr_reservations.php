<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('archive_qr_reservations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('membership_id');
            $table->uuid('public_token')->unique();
            $table->string('verification_url', 512);
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('certificate_revision_id')->nullable()->unique();
            $table->timestamps();

            $table->foreign(['tenant_id', 'membership_id'], 'archive_qr_member_fk')
                ->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_id', 'certificate_revision_id'], 'archive_qr_revision_fk')
                ->references(['tenant_id', 'customer_id', 'id'])->on('certificate_revisions')->restrictOnDelete();
            $table->index(['tenant_id', 'certificate_revision_id', 'created_at'], 'archive_qr_pending_idx');
        });

        DB::statement('ALTER TABLE archive_qr_reservations ADD CONSTRAINT archive_qr_link_check
            CHECK ((customer_id IS NULL) = (certificate_revision_id IS NULL))');
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve os links das revisões do acervo.');
    }
};
