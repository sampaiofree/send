<?php

namespace App\Jobs;

use App\Actions\Portal\CertificateAccess;
use App\Actions\Portal\ManageCustomerPortal;
use App\Enums\DeliveryStatus;
use App\Enums\FilePurpose;
use App\Jobs\Middleware\WithTenantContext;
use App\Models\Certificate;
use App\Models\CertificateRevision;
use App\Models\Customer;
use App\Models\User;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Files\PrivateFileContents;
use App\Services\Integrations\TenantMailer;
use App\Services\Integrations\UnconfirmedSmtpDelivery;
use App\Services\Portal\CertificateMessage;
use App\Services\Portal\CertificateWhatsApp;
use App\Services\Portal\PortalAccess;
use App\Services\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

final class DeliverCertificate implements ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 1;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $tenantId, public readonly int $actorId, public readonly int $deliveryId, public readonly ?int $actingRoleId = null)
    {
        $this->onQueue('certificates');
    }

    public function middleware(): array
    {
        return [new WithTenantContext($this->tenantId, $this->actorId, $this->actingRoleId)];
    }

    public function enqueue(): void
    {
        try {
            Bus::dispatch($this);
        } catch (Throwable $failure) {
            $this->failed($failure);
        }
    }

    private function delivery(string $status = 'pending'): Builder
    {
        return DB::table('portal_certificate_deliveries')->where('tenant_id', $this->tenantId)->where('requested_by', $this->actorId)
            ->where('id', $this->deliveryId)->where('status', $status);
    }

    private function finish(string $from, string $status, ?string $reason = null): void
    {
        if ($this->delivery($from)->update(['status' => $status, 'reason' => $reason, 'updated_at' => now()]) && $reason) {
            Log::warning('portal.delivery_'.$status, ['tenant_id' => $this->tenantId, 'delivery_id' => $this->deliveryId, 'reason' => $reason]);
        }
    }

    public function failed(?Throwable $failure): void
    {
        $this->finish('pending', 'failed', 'Fila indisponível ou acesso interrompido.');
        $this->finish('processing', 'unknown', 'Envio interrompido. Confira antes de repetir.');
    }

    public function handle(TenantContext $context, AuthorizationTransaction $transaction, CertificateAccess $access, PortalAccess $portal, PrivateFileContents $contents, ManageCustomerPortal $manager): void
    {
        abort_unless($context->tenantId() === $this->tenantId && $context->actor()->id === $this->actorId && $context->actingRoleId() === $this->actingRoleId, 403);
        if (! $row = $this->delivery()->first()) {
            return;
        }
        try {
            $revision = CertificateRevision::query()->where('status', 'published')->findOrFail($row->certificate_revision_id);
            $file = $revision->finalPdf;
            abort_unless($file && $file->purpose === FilePurpose::CertificateFinal && $file->status === 'ready' && $file->customer_id === $row->customer_id && $file->sha256 === $revision->pdf_sha256, 404);
            $contents->read($this->tenantId, $file->identifier, $file->disk, $file->storage_key, $file->size_bytes, $file->sha256);

            $message = $transaction->run(function () use ($context, $access, $portal, $manager, $file) {
                if (! $row = $this->delivery()->lockForUpdate()->first()) {
                    return null;
                }
                $company = $context->tenant();
                abort_unless(PortalAccess::available($company), 403);
                $record = Customer::query()->where('active', true)->findOrFail($row->customer_id);
                $certificate = Certificate::query()->where('current_published_revision_id', $row->certificate_revision_id)->findOrFail($row->certificate_id);
                abort_unless($certificate->publishedRevision->status === 'published' && $certificate->publishedRevision->final_pdf_file_id === $file->id, 404);
                abort_unless(DB::table('portal_certificate_policies')->where('tenant_id', $company->id)->where('certificate_id', $certificate->id)->where('version', $row->policy_version)->exists(), 403);
                $contact = $access->deliveryRecipient($context->actor(), $certificate, $row);
                abort_unless($contact->portal_version === $row->contact_version, 403);
                $email = mb_strtolower(trim($contact->email));
                $link = $record->portalUsers()->where('customer_contact_id', $contact->id)->where('status', 'active')->first();
                $body = null;
                if ($link) {
                    abort_unless($portal->links(User::findOrFail($link->user_id), $company)->where('link.id', $link->id)->exists(), 403);
                }
                // A WhatsApp notice never creates a portal invitation or grants access.
                if ($link || $row->channel === 'chait') {
                    $url = rtrim(config('app.url'), '/').route('portal.login', ['tenant' => $company->slug], false);
                    $url = preg_replace('~^http://~', 'https://', $url);
                    $notice = CertificateMessage::forDelivery($row->template_version, $contact->name, $company->getFilamentName(), $url);
                    $body = $notice['body'];
                    if ($row->channel === 'chait') {
                        $target = CertificateWhatsApp::options(collect([$contact->id => $contact]))[$row->phone_key] ?? null;
                        abort_unless($target, 403);
                        $this->finish('pending', 'processing');

                        return ['chait', [$row, $contact->name, $target['address'], $body], null];
                    }
                    $type = 'certificate';
                    $subject = $notice['subject'];
                } else {
                    $url = $manager->issueForDelivery($context->actor(), $record, $contact, $row->id);
                    $type = 'invitation';
                    $subject = null;
                }
                $this->finish('pending', 'processing');

                return [$type, compact('company', 'record', 'email', 'url', 'body'), $subject];
            });
        } catch (Throwable) {
            $this->finish('pending', 'suppressed', 'Confira a autorização, o cadastro e a revisão vigente.');

            return;
        }
        if (! $message) {
            return;
        }
        [$type,$data,$subject] = $message;
        if ($type === 'chait') {
            try {
                $status = app(CertificateWhatsApp::class)->send(...$data);
            } catch (ValidationException) {
                $this->finish('processing', 'suppressed', 'Confira a configuração do Chait.');

                return;
            } catch (Throwable) {
                $status = DeliveryStatus::Unknown;
            }
            $this->finish('processing', $status->value, $status === DeliveryStatus::Processed ? null : $status->label());

            return;
        }
        try {
            $mailer = app(TenantMailer::class);
            if ($type === 'invitation') {
                $mailer->invite($data['company'], $data['record'], $data['email'], $data['url']);
            } else {
                $mailer->sendPortal($data['company'], $data['email'], $type, $subject, $data['body'], $data['url']);
            }
        } catch (UnconfirmedSmtpDelivery) {
            $this->finish('processing', 'unknown', 'Confira o recebimento antes de repetir o envio.');

            return;
        } catch (Throwable) {
            $this->finish('processing', 'failed', 'O serviço de e-mail não confirmou o envio.');

            return;
        }
        $this->finish('processing', 'accepted');
    }
}
