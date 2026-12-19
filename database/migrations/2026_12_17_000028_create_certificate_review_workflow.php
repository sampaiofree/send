<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE stored_files DROP CHECK files_purpose_check, ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('company_logo','technical_evidence','demo_pdf','execution_attachment','custody_evidence','certificate_candidate'))");
        DB::statement("ALTER TABLE stored_files ADD CONSTRAINT files_candidate_customer_check CHECK (purpose<>'certificate_candidate' OR customer_id IS NOT NULL)");

        Schema::create('certificate_revision_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id');
            $table->foreignId('certificate_revision_id');
            $table->foreignId('stored_file_id');
            $table->string('purpose', 32);
            $table->timestamp('created_at', 6);
            $table->unique(['tenant_id', 'stored_file_id'], 'cert_file_unique_uq');
            $table->unique(['tenant_id', 'customer_id', 'certificate_revision_id', 'stored_file_id'], 'cert_file_revision_uq');
            $table->foreign(['tenant_id', 'customer_id', 'certificate_revision_id'], 'cert_file_revision_fk')->references(['tenant_id', 'customer_id', 'id'])->on('certificate_revisions')->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_id', 'stored_file_id'], 'cert_file_stored_fk')->references(['tenant_id', 'customer_id', 'id'])->on('stored_files')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE certificate_revision_files ADD CONSTRAINT cert_file_candidate_check CHECK (purpose='candidate_pdf')");
        Schema::table('technical_authorizations', fn (Blueprint $table) => $table->unique(['tenant_id', 'tenant_user_id', 'id'], 'tech_auth_holder_uq'));

        Schema::create('certificate_review_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id');
            $table->foreignId('certificate_revision_id');
            $table->foreignId('candidate_file_id');
            $table->foreignId('actor_membership_id');
            $table->foreignId('technical_authorization_id')->nullable();
            $table->string('event_type', 32);
            $table->char('content_hash', 64);
            $table->char('pdf_sha256', 64);
            $table->json('content_snapshot')->nullable();
            $table->json('authorization_snapshot')->nullable();
            $table->text('reason')->nullable();
            $table->dateTime('occurred_at', 6);
            $table->unique(['tenant_id', 'customer_id', 'certificate_revision_id', 'candidate_file_id', 'id'], 'cert_review_candidate_uq');
            $table->index(['tenant_id', 'certificate_revision_id', 'id'], 'cert_review_history_idx');
            $table->foreign(['tenant_id', 'customer_id', 'certificate_revision_id', 'candidate_file_id'], 'cert_review_candidate_fk')->references(['tenant_id', 'customer_id', 'certificate_revision_id', 'stored_file_id'])->on('certificate_revision_files')->restrictOnDelete();
            $table->foreign(['tenant_id', 'actor_membership_id'], 'cert_review_actor_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
            $table->foreign(['tenant_id', 'actor_membership_id', 'technical_authorization_id'], 'cert_review_auth_fk')->references(['tenant_id', 'tenant_user_id', 'id'])->on('technical_authorizations')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE certificate_review_events ADD CONSTRAINT cert_review_event_check CHECK (
            event_type IN ('submitted','checked','returned','approved','approval_invalidated')
            AND ((event_type='approved' AND technical_authorization_id IS NOT NULL AND authorization_snapshot IS NOT NULL) OR (event_type<>'approved' AND technical_authorization_id IS NULL AND authorization_snapshot IS NULL))
            AND ((event_type='submitted' AND content_snapshot IS NOT NULL) OR (event_type<>'submitted' AND content_snapshot IS NULL))
            AND (event_type NOT IN ('returned','approval_invalidated') OR (reason IS NOT NULL AND CHAR_LENGTH(TRIM(reason))>0))
        )");

        Schema::table('certificate_revisions', function (Blueprint $table) {
            $table->foreignId('candidate_file_id')->nullable();
            $table->foreignId('checked_event_id')->nullable();
            $table->foreignId('approved_event_id')->nullable();
            $table->foreign(['tenant_id', 'customer_id', 'id', 'candidate_file_id'], 'cert_rev_candidate_fk')->references(['tenant_id', 'customer_id', 'certificate_revision_id', 'stored_file_id'])->on('certificate_revision_files')->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_id', 'id', 'candidate_file_id', 'checked_event_id'], 'cert_rev_checked_fk')->references(['tenant_id', 'customer_id', 'certificate_revision_id', 'candidate_file_id', 'id'])->on('certificate_review_events')->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_id', 'id', 'candidate_file_id', 'approved_event_id'], 'cert_rev_approved_fk')->references(['tenant_id', 'customer_id', 'certificate_revision_id', 'candidate_file_id', 'id'])->on('certificate_review_events')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE certificate_revisions DROP CHECK cert_revision_draft_check, ADD CONSTRAINT cert_revision_review_check CHECK (
            revision_no=0 AND generation_mode='native' AND classification='non_accredited'
            AND ((status='draft' AND candidate_file_id IS NULL AND checked_event_id IS NULL AND approved_event_id IS NULL)
                OR (status IN ('awaiting_approval','returned') AND candidate_file_id IS NOT NULL AND approved_event_id IS NULL)
                OR (status='approved' AND candidate_file_id IS NOT NULL AND checked_event_id IS NOT NULL AND approved_event_id IS NOT NULL))
        )");
    }

    public function down(): void
    {
        throw_if(DB::table('certificate_review_events')->exists() || DB::table('certificate_revision_files')->exists() || DB::table('stored_files')->where('purpose', 'certificate_candidate')->exists(), RuntimeException::class, 'Preserve o histórico de conferência e aprovação antes da reversão.');
        DB::statement("ALTER TABLE certificate_revisions DROP CHECK cert_revision_review_check, ADD CONSTRAINT cert_revision_draft_check CHECK (status='draft' AND revision_no=0 AND generation_mode='native' AND classification='non_accredited')");
        Schema::table('certificate_revisions', function (Blueprint $table) {
            $table->dropForeign('cert_rev_approved_fk');
            $table->dropForeign('cert_rev_checked_fk');
            $table->dropForeign('cert_rev_candidate_fk');
            $table->dropColumn(['candidate_file_id', 'checked_event_id', 'approved_event_id']);
        });
        Schema::drop('certificate_review_events');
        Schema::drop('certificate_revision_files');
        DB::statement("ALTER TABLE stored_files DROP CHECK files_candidate_customer_check, DROP CHECK files_purpose_check, ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('company_logo','technical_evidence','demo_pdf','execution_attachment','custody_evidence'))");
    }
};
