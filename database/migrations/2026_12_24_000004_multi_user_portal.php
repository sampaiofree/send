<?php

use App\Services\Portal\TransitionPortalAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_contacts', function (Blueprint $table) {
            $table->boolean('portal_full_access')->default(false);
            $table->timestamp('portal_revoked_at')->nullable();
            $table->unsignedBigInteger('portal_version')->default(1);
        });
        foreach (['users', 'invites'] as $type) {
            Schema::table('customer_portal_'.$type, function (Blueprint $table) use ($type) {
                $table->unsignedBigInteger('customer_contact_id')->nullable();
                $this->contact($table, $type);
                if ($type === 'users') {
                    $table->unsignedBigInteger('active_contact_id')->nullable()->storedAs("CASE WHEN status='active' THEN customer_contact_id ELSE NULL END");
                    $table->unique(['tenant_id', 'active_contact_id'], 'portal_active_contact_uq');
                }
            });
        }
        Schema::table('certificates', fn (Blueprint $table) => $table->unique(['tenant_id', 'customer_id', 'id'], 'portal_cert_identity'));
        Schema::table('certificate_publication_requests', fn (Blueprint $table) => $table->json('portal_options')->nullable());
        Schema::create('portal_transition_reports', function (Blueprint $table) {
            $table->foreignId('tenant_id')->primary()->constrained();
            $table->boolean('blocked');
            $table->json('summary');
            $table->timestamps();
        });
        foreach (['policies', 'grants', 'deliveries'] as $type) {
            Schema::create('portal_certificate_'.$type, function (Blueprint $table) use ($type) {
                $table->id();
                $identity = ['tenant_id', 'customer_id', 'certificate_id'];
                foreach ($identity as $field) {
                    $table->unsignedBigInteger($field);
                }
                $table->foreign($identity, 'portal_'.$type.'_cert_fk')->references(['tenant_id', 'customer_id', 'id'])->on('certificates');
                $table->timestamps(6);
                if ($type !== 'policies') {
                    $table->unsignedBigInteger('customer_contact_id');
                    $this->contact($table, $type);
                }
                if ($type === 'deliveries') {
                    $table->unsignedBigInteger('certificate_revision_id');
                    $table->foreign([...$identity, 'certificate_revision_id'], 'portal_delivery_revision_fk')->references([...$identity, 'id'])->on('certificate_revisions');
                    $table->uuid('operation_uuid');
                    $table->foreignId('requested_by')->constrained('users');
                    $table->unsignedBigInteger('policy_version');
                    $table->unsignedBigInteger('contact_version');
                    $table->string('status', 16)->default('pending');
                    $table->string('reason')->nullable();
                    $table->unique(['tenant_id', 'operation_uuid', 'certificate_revision_id', 'customer_contact_id'], 'portal_delivery_once');

                    return;
                }
                $table->foreignId('updated_by')->nullable()->constrained('users');
                if ($type === 'policies') {
                    $table->boolean('available')->default(false);
                    $table->unsignedBigInteger('version')->default(1);
                    $table->unique($identity, 'portal_policy_uq');
                } else {
                    $table->dateTime('revoked_at', 6)->nullable();
                    $table->unique([...$identity, 'customer_contact_id'], 'portal_grant_uq');
                }
            });
        }

        (new TransitionPortalAccess)->run();
        Schema::table('customer_portal_users', fn (Blueprint $table) => $table->dropUnique('portal_one_active_uq'));
    }

    private function contact(Blueprint $table, string $type): void
    {
        $table->foreign(['tenant_id', 'customer_id', 'customer_contact_id'], 'portal_'.$type.'_contact_fk')
            ->references(['tenant_id', 'customer_id', 'id'])->on('customer_contacts');
    }

    public function down(): void
    {
        throw new RuntimeException('Mantenha os vínculos e desative a prévia até aplicar uma versão compatível com múltiplos usuários.');
    }
};
