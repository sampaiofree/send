<?php

namespace App\Actions\Portal;

use App\Enums\IntegrationChannel;
use App\Enums\MessageEvent;
use App\Jobs\DeliverCertificate;
use App\Models\Certificate;
use App\Models\CertificateRevision;
use App\Models\Customer;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Portal\CertificateWhatsApp;
use App\Services\Portal\PortalAccess;
use App\Services\Proposals\ProposalChannels;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class SendCertificate
{
    public function __construct(private TenantContext $context, private AuthorizationTransaction $transaction, private CertificateAccess $access, private ActivityRecorder $audit) {}

    public function initialImport(User $actor, CertificateRevision $revision, array $data): void
    {
        abort_unless(DB::transactionLevel() > 0, 403);
        $this->request($actor, $revision, [], (string) Str::uuid(), $data);
    }

    public function execute(User $actor, CertificateRevision $revision, array $contactIds, string $operationUuid): void
    {
        $this->request($actor, $revision, $contactIds, $operationUuid, null);
    }

    public function whatsApp(User $actor, CertificateRevision $revision, array $keys, string $operationUuid, bool $confirmed): void
    {
        $this->request($actor, $revision, [], $operationUuid, null, $keys, $confirmed);
    }

    private function request(User $actor, CertificateRevision $revision, array $contactIds, string $operationUuid, ?array $initial, ?array $phones = null, bool $confirmed = false): void
    {
        $this->transaction->run(function () use ($actor, $revision, $contactIds, $operationUuid, $initial, $phones, $confirmed) {
            $tenant = $this->context->tenant();
            $certificate = Certificate::query()->where('current_published_revision_id', $revision->id)
                ->whereHas('publishedRevision', fn ($query) => $query->where('status', 'published'))->lockForUpdate()->findOrFail($revision->certificate_id);
            $targets = [];
            $email = $chait = collect();
            if ($initial !== null) {
                ['email' => $email, 'chait' => $chait, 'phones' => $targets] = $this->access->initialRecipients($actor, $certificate, $initial);
            } elseif ($phones !== null) {
                $state = $this->access->state($actor, $certificate, true);
                $allowed = $state['full']->union($state['restricted']->only($state['granted']));
                $targets = CertificateWhatsApp::resolve($allowed, $phones, $confirmed);
                $chait = $this->access->recipients($actor, $certificate, array_keys($targets));
            } else {
                $email = $this->access->recipients($actor, $certificate, $contactIds);
            }
            if ($email->isEmpty() && $chait->isEmpty()) {
                return;
            }
            $customer = Customer::query()->whereKey($certificate->customer_id)->where('active', true)->first();
            if (! $customer || ! PortalAccess::available($tenant) || ! Str::isUuid($operationUuid)) {
                $field = $initial !== null ? 'authorized' : ($email->isEmpty() ? 'chait_to' : 'recipients');
                throw ValidationException::withMessages([$field => 'O envio pelo portal está indisponível.']);
            }
            $integration = null;
            if ($chait->isNotEmpty()) {
                try {
                    $integration = ProposalChannels::verified(IntegrationChannel::Chait);
                } catch (ValidationException $error) {
                    if ($initial === null) {
                        throw $error;
                    }
                    throw ValidationException::withMessages(['notify_whatsapp' => $error->errors()['chait']]);
                }
            }
            $templateVersion = MessageEvent::Certificate->current()['version'];
            $key = ['tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'certificate_id' => $certificate->id];
            $version = DB::table('portal_certificate_policies')->where($key)->value('version');
            $active = $customer->portalUsers()->where('status', 'active')->pluck('customer_contact_id');
            foreach ($this->destinations($email, $chait, $targets) as [$contact, $phoneKey]) {
                $channel = $phoneKey === null ? 'email' : 'chait';
                if ($channel === 'email' && $contact->portal_full_access && ! $active->contains($contact->id)) {
                    Gate::forUser($actor)->authorize('managePortal', $customer);
                }
                $identity = $key + ['channel' => $channel, 'certificate_revision_id' => $revision->id, 'operation_uuid' => $operationUuid, 'customer_contact_id' => $contact->id];
                // A new import always has a fresh operation UUID. Manual retries reuse it.
                if ($initial === null && DB::table('portal_certificate_deliveries')->where($identity)->exists()) {
                    continue;
                }
                $id = DB::table('portal_certificate_deliveries')->insertGetId($identity + [
                    'phone_key' => $phoneKey,
                    'integration_version' => $channel === 'chait' ? $integration->version : null,
                    'event_uuid' => $channel === 'chait' ? (string) Str::uuid() : null,
                    'template_version' => $templateVersion,
                    'initial_import' => $initial !== null, 'requested_by' => $actor->id, 'contact_version' => $contact->portal_version, 'policy_version' => $version,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $audit = ['channel' => $channel, 'delivery_id' => $id, 'contact_id' => $contact->id];
                if ($channel === 'chait') {
                    $audit['whatsapp_consent_confirmed'] = true;
                }
                $this->audit->current($actor, 'certificate.delivery_requested', 'certificate_revision', $revision->id, context: $audit, customerId: $customer->id);
                $job = new DeliverCertificate($tenant->id, $actor->id, $id, $this->context->actingRoleId());
                DB::afterCommit(fn () => $job->enqueue());
            }
        });
    }

    private function destinations(Collection $email, Collection $chait, array $targets): iterable
    {
        foreach ($email as $contact) {
            yield [$contact, null];
        }
        foreach ($chait as $contact) {
            foreach ((array) $targets[$contact->id] as $phoneKey) {
                yield [$contact, $phoneKey];
            }
        }
    }
}
