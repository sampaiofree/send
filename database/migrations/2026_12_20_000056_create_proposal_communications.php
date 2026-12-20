<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function base(Blueprint $t, bool $actor = false): void
    {
        $t->id();
        $t->foreignId('tenant_id')->constrained();
        $t->unique(['tenant_id', 'id']);
        $t->timestamps();
        if ($actor) {
            $t->foreignId('membership_id');
            $t->foreign(['tenant_id', 'membership_id'])->references(['tenant_id', 'id'])->on('tenant_user');
        }
    }

    public function up(): void
    {
        Schema::table('tenant_settings', fn (Blueprint $t) => $t->boolean('allow_message_customization')->default(false));
        Schema::table('proposal_revisions', fn (Blueprint $t) => $t->unique(['tenant_id', 'customer_id', 'proposal_id', 'id', 'pdf_file_id'], 'pr_document_identity'));
        Schema::create('message_templates', function (Blueprint $t) {
            $this->base($t, true);
            $t->string('event', 48);
            $t->enum('channel', ['smtp', 'chait']);
            $t->unsignedInteger('version');
            $t->unsignedInteger('default_version');
            $t->text('subject')->nullable();
            $t->mediumText('body');
            $t->unique(['tenant_id', 'event', 'channel', 'version'], 'message_version');
        });
        Schema::create('proposal_share_links', function (Blueprint $t) {
            $this->base($t, true);
            foreach (['customer_id', 'proposal_id', 'revision_id', 'pdf_file_id'] as $key) {
                $t->foreignId($key);
            }
            $t->char('sha256', 64);
            $t->char('content_hash', 64);
            $t->char('digest', 64)->unique();
            $t->text('token')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->foreignId('revoked_by')->nullable();
            $t->text('reason')->nullable();
            $t->unsignedTinyInteger('active_slot')->nullable()->storedAs('IF(revoked_at IS NULL,1,NULL)');
            $t->unique(['tenant_id', 'revision_id', 'active_slot'], 'single_share_link');
            $t->unique(['tenant_id', 'customer_id', 'proposal_id', 'revision_id', 'pdf_file_id', 'id'], 'share_identity');
            $t->foreign(['tenant_id', 'revoked_by'])->references(['tenant_id', 'id'])->on('tenant_user');
            $t->foreign(['tenant_id', 'customer_id', 'proposal_id'], 'share_owner')->references(['tenant_id', 'customer_id', 'id'])->on('proposals');
            $t->foreign(['tenant_id', 'customer_id', 'proposal_id', 'revision_id', 'pdf_file_id'], 'share_document')
                ->references(['tenant_id', 'customer_id', 'proposal_id', 'id', 'pdf_file_id'])->on('proposal_revisions');
            $t->foreign(['tenant_id', 'customer_id', 'pdf_file_id'], 'share_file')->references(['tenant_id', 'customer_id', 'id'])->on('stored_files');
        });
        DB::statement('ALTER TABLE proposal_share_links ADD CONSTRAINT link_revocation CHECK ((revoked_at IS NULL) = (token IS NOT NULL))');
        Schema::create('communication_batches', function (Blueprint $t) {
            $this->base($t, true);
            $t->foreignId('customer_id');
            $t->string('event', 48);
            $t->uuid('operation');
            $t->char('request_hash', 64);
            $t->unique(['tenant_id', 'operation']);
            $t->unique(['tenant_id', 'customer_id', 'id'], 'batch_owner');
            $t->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers');
        });
        Schema::create('proposal_communications', function (Blueprint $t) {
            $this->base($t);
            foreach (['customer_id', 'proposal_id', 'revision_id', 'pdf_file_id', 'link_id', 'batch_id'] as $key) {
                $t->foreignId($key);
            }
            $t->unique('batch_id');
            $t->index(['tenant_id', 'proposal_id', 'revision_id'], 'proposal_history');
            $t->foreign(['tenant_id', 'customer_id', 'batch_id'], 'proposal_batch')->references(['tenant_id', 'customer_id', 'id'])->on('communication_batches');
            $t->foreign(['tenant_id', 'customer_id', 'proposal_id', 'revision_id', 'pdf_file_id', 'link_id'], 'proposal_link')
                ->references(['tenant_id', 'customer_id', 'proposal_id', 'revision_id', 'pdf_file_id', 'id'])->on('proposal_share_links');
        });
        Schema::create('communication_deliveries', function (Blueprint $t) {
            $this->base($t);
            $t->foreignId('batch_id');
            $t->foreignId('resent_from')->nullable();
            $t->enum('channel', ['smtp', 'chait']);
            $t->uuid('event_id')->unique();
            $t->char('destination_hash', 64);
            $t->unsignedInteger('integration_version');
            $t->unsignedInteger('template_version');
            $t->boolean('customized');
            $t->mediumText('payload');
            $t->enum('status', ['pending', 'processing', 'smtp_accepted', 'chait_processed', 'attention', 'unknown', 'failed', 'cancelled'])->default('pending');
            $t->string('reason', 48)->nullable();
            $t->index(['status', 'updated_at']);
            $t->unique(['tenant_id', 'batch_id', 'channel', 'destination_hash'], 'batch_destination');
            $t->foreign(['tenant_id', 'batch_id'])->references(['tenant_id', 'id'])->on('communication_batches');
            $t->foreign(['tenant_id', 'resent_from'])->references(['tenant_id', 'id'])->on('communication_deliveries');
        });
        Schema::create('communication_attempts', function (Blueprint $t) {
            $this->base($t);
            $t->foreignId('delivery_id');
            $t->unsignedInteger('sequence');
            $t->timestamp('finished_at')->nullable();
            $t->string('result', 32)->nullable();
            $t->string('reason', 48)->nullable();
            $t->text('receipt')->nullable();
            $t->unique(['tenant_id', 'delivery_id', 'sequence'], 'attempt_sequence');
            $t->foreign(['tenant_id', 'delivery_id'])->references(['tenant_id', 'id'])->on('communication_deliveries');
        });
    }

    public function down(): void
    {
        $tables = ['communication_attempts', 'communication_deliveries', 'proposal_communications', 'communication_batches', 'proposal_share_links', 'message_templates'];
        if (DB::table('tenant_settings')->where('allow_message_customization', true)->exists() || collect($tables)->contains(fn ($name) => DB::table($name)->exists())) {
            throw new RuntimeException('Preserve o histórico de comunicação.');
        }
        foreach ($tables as $name) {
            Schema::drop($name);
        }
        Schema::table('proposal_revisions', fn (Blueprint $t) => $t->dropUnique('pr_document_identity'));
        Schema::table('tenant_settings', fn (Blueprint $t) => $t->dropColumn('allow_message_customization'));
    }
};
