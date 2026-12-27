<?php

namespace App\Actions\Portal;

use App\Models\Certificate;
use App\Models\CertificateRevision;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Portal\CertificateWhatsApp;
use App\Services\Portal\PortalAccess;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class CertificateAccess
{
    public function __construct(private AuthorizationTransaction $transaction, private ActivityRecorder $audit) {}

    private function key(Certificate $certificate): array
    {
        return ['tenant_id' => $certificate->tenant_id, 'customer_id' => $certificate->customer_id, 'certificate_id' => $certificate->id];
    }

    private function contacts(int $customerId, bool $lock): array
    {
        $contacts = CustomerContact::query()->where('customer_id', $customerId)->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
        $frequency = $contacts->countBy(fn ($contact) => strtolower(trim((string) $contact->email)));
        $eligible = $contacts->filter(fn ($contact) => $contact->active && ! $contact->portal_revoked_at && filter_var($contact->email, FILTER_VALIDATE_EMAIL) && $frequency[strtolower(trim($contact->email))] === 1)->toBase()->keyBy('id');
        $full = $eligible->where('portal_full_access', true);
        $restricted = $eligible->except($full->keys());

        return compact('eligible', 'full', 'restricted');
    }

    public function archiveContacts(User $actor, int $customerId, bool $lock = false): array
    {
        Gate::forUser($actor)->authorize('importExisting', Certificate::class);
        $customer = Customer::query()->findOrFail($customerId);
        $state = $this->contacts($customerId, $lock);
        $state += CertificateWhatsApp::destinations($state['eligible']);
        $state['phones'] = [];
        foreach ($state['options'] as $key => $option) {
            $state['phones'][$option['id']][$key] = $option['label'];
        }
        $state['snapshot'] = hash_hmac('sha256', json_encode([$customer->tenant_id, $customerId, $customer->active,
            $state['eligible']->map(fn ($contact) => [$contact->portal_version, $contact->portal_full_access, $contact->email, $contact->name]),
            $state['active'], $state['blocked'], $state['phones']], JSON_THROW_ON_ERROR), config('app.key'));

        return $state;
    }

    /** The drawer and the final locked read must agree on who can receive each channel. */
    public static function archiveSelection(array $state, array $authorized): array
    {
        $selected = $state['eligible']->only($authorized);
        $phones = array_intersect_key($state['phones'], $selected->all());
        $ambiguous = array_filter($phones, fn (array $options) => count($options) > 1);
        $unavailable = $selected->except(array_keys($phones));

        return compact('selected', 'phones', 'ambiguous', 'unavailable');
    }

    /** @return array{email: Collection, chait: Collection, phones: array<int, list<string>>} */
    public function initialRecipients(User $actor, Certificate $certificate, array $data): array
    {
        abort_unless(DB::transactionLevel() > 0 && $certificate->origin === 'archive' && $certificate->current_published_revision_id
            && ! DB::table('portal_certificate_policies')->where($this->key($certificate))->exists(), 403);
        Validator::make($data, [
            'available' => 'sometimes|boolean', 'authorized' => 'sometimes|array', 'authorized.*' => 'integer|distinct|min:1',
            'notify' => 'sometimes|boolean', 'notify_whatsapp' => 'sometimes|boolean', 'chait_confirm' => 'sometimes|boolean',
        ])->validate();
        $state = $this->archiveContacts($actor, $certificate->customer_id, true);
        $authorized = array_map('intval', $data['authorized'] ?? []);
        $selection = self::archiveSelection($state, $authorized);
        $notify = (bool) ($data['notify'] ?? false);
        $whatsApp = (bool) ($data['notify_whatsapp'] ?? false);
        if ($selection['selected']->count() !== count($authorized)
            || (($notify || $whatsApp || isset($data['snapshot'])) && ($data['snapshot'] ?? null) !== $state['snapshot'])) {
            $this->stale();
        }
        if (! empty($data['recipients']) || ! empty($data['chait_to']) || ! is_array($data['chait_choices'] ?? [])
            || (! $whatsApp && ! empty($data['chait_choices']))) {
            throw ValidationException::withMessages(['authorized' => 'Confirme os destinos usando apenas os contatos selecionados.']);
        }
        if (($notify || $whatsApp) && ! $authorized) {
            throw ValidationException::withMessages(['authorized' => 'Selecione ao menos um contato para enviar a notificação.']);
        }
        $available = PortalAccess::available(app(TenantContext::class)->tenant()) && (bool) ($data['available'] ?? true);
        if (($notify || $whatsApp) && ! $available) {
            throw ValidationException::withMessages([$notify ? 'notify' : 'notify_whatsapp' => 'Disponibilize o certificado no portal para enviar a notificação.']);
        }
        $email = $notify ? $selection['selected'] : collect();
        $phones = $whatsApp ? CertificateWhatsApp::resolveArchive($state['options'], $selection, $data['chait_choices'] ?? [], (bool) ($data['chait_confirm'] ?? false)) : [];
        $chait = $selection['selected']->only(array_keys($phones));
        $grants = $state['restricted']->only($authorized)->keys()->all();
        $this->save($actor, $certificate, ['version' => 0, 'available' => false], ['available' => $available, 'add' => $grants, 'remove' => []]);

        return compact('email', 'chait', 'phones');
    }

    public function deliveryRecipient(User $actor, Certificate $certificate, object $delivery): CustomerContact
    {
        if (! $delivery->initial_import) {
            return $this->recipients($actor, $certificate, [$delivery->customer_contact_id])->sole();
        }
        abort_unless($certificate->origin === 'archive', 403);
        Gate::forUser($actor)->authorize('importExisting', Certificate::class);
        $state = $this->contacts($certificate->customer_id, true);
        $key = $this->key($certificate);
        $available = DB::table('portal_certificate_policies')->where($key)->where('version', $delivery->policy_version)->where('available', true)->exists();
        $ids = DB::table('portal_certificate_grants')->where($key)->whereNull('revoked_at')->pluck('customer_contact_id')->all();

        return $this->checkRecipients($state, $available, $ids, [$delivery->customer_contact_id])->sole();
    }

    public function state(User $actor, Certificate $certificate, bool $lock = false): array
    {
        Gate::forUser($actor)->authorize('publish', $certificate);
        abort_unless($certificate->document_kind === 'certificate', 403);
        $key = $this->key($certificate);
        $policy = DB::table('portal_certificate_policies')->where($key)->first();
        $granted = DB::table('portal_certificate_grants')->where($key)->whereNull('revoked_at')->orderBy('customer_contact_id')->pluck('customer_contact_id')->all();
        ['eligible' => $eligible, 'full' => $full, 'restricted' => $restricted] = $this->contacts($certificate->customer_id, $lock);
        $available = $policy ? (bool) $policy->available : ! $certificate->current_published_revision_id && ! $certificate->revisions()->whereNotNull('published_at')->exists();
        $version = $policy?->version ?? 0;
        $snapshot = hash('sha256', json_encode([$key, $certificate->current_published_revision_id, $version, $granted, $eligible->map(fn ($c) => [$c->portal_version, $c->portal_full_access, $c->email])], JSON_THROW_ON_ERROR));

        return compact('available', 'version', 'granted', 'eligible', 'full', 'restricted', 'snapshot');
    }

    public function recipients(User $actor, Certificate $certificate, array $ids): Collection
    {
        $state = $this->state($actor, $certificate, true);

        return $this->checkRecipients($state, $state['available'] && $state['version'] > 0, $state['granted'], $ids);
    }

    private function checkRecipients(array $state, bool $available, array $authorized, array $ids): Collection
    {
        $allowed = $state['full']->union($state['restricted']->only($authorized))->only($ids);
        if (! $available || ! $ids || $allowed->count() !== count($ids)) {
            throw ValidationException::withMessages(['recipients' => 'Confira a disponibilidade e selecione apenas destinatários autorizados.']);
        }

        return $allowed;
    }

    public function intent(User $actor, Certificate $certificate, ?array $data): ?array
    {
        if ($certificate->document_kind !== 'certificate') {
            return null;
        }
        $state = $this->state($actor, $certificate, true);
        $current = $state['restricted']->only($state['granted'])->keys()->all();
        $data ??= ['snapshot' => $state['snapshot'], 'available' => $state['available'], 'authorized' => $current];
        Validator::make($data, ['snapshot' => 'required|string', 'available' => 'required|boolean', 'authorized' => 'sometimes|array', 'authorized.*' => 'integer|distinct', 'notify' => 'sometimes|boolean', 'recipients' => 'sometimes|array', 'recipients.*' => 'integer|distinct'])->validate();
        if ($data['snapshot'] !== $state['snapshot']) {
            $this->stale();
        }
        $ids = array_map('intval', $data['authorized'] ?? []);
        if (array_diff($ids, $state['restricted']->keys()->all())) {
            throw ValidationException::withMessages(['authorized' => 'Confira os contatos, seus e-mails e permissões.']);
        }
        $available = (bool) $data['available'];
        $recipients = array_map('intval', $data['recipients'] ?? []);
        if ($data['notify'] ?? false) {
            $contacts = $this->checkRecipients($state, $available, $ids, $recipients);
            $customer = Customer::query()->findOrFail($certificate->customer_id);
            if (! PortalAccess::available(app(TenantContext::class)->tenant()) || ! $customer->active) {
                throw ValidationException::withMessages(['recipients' => 'Portal indisponível para este cliente.']);
            }
            $full = $contacts->where('portal_full_access', true)->keys();
            if ($full->diff($customer->portalUsers()->where('status', 'active')->pluck('customer_contact_id'))->isNotEmpty()) {
                Gate::forUser($actor)->authorize('managePortal', $customer);
            }
        } elseif ($recipients) {
            throw ValidationException::withMessages(['recipients' => 'Confirme o envio por e-mail.']);
        }

        return ['snapshot' => $state['snapshot'], 'available' => $available, 'add' => array_values(array_diff($ids, $current)), 'remove' => array_values(array_diff($current, $ids)), 'recipients' => $recipients];
    }

    // Called after validating the final bytes, inside the publication transaction.
    public function published(User $actor, CertificateRevision $revision, ?array $intent, string $uuid, ?int $previousId): void
    {
        $certificate = Certificate::query()->lockForUpdate()->findOrFail($revision->certificate_id);
        if ($certificate->document_kind !== 'certificate') {
            return;
        }
        $certificate->current_published_revision_id = $previousId;
        $state = $this->state($actor, $certificate, true);
        if (($intent['snapshot'] ?? null) !== $state['snapshot']) {
            $this->audit->current($actor, 'certificate.portal_intent_expired', 'certificate', $certificate->id, after: ['revision_id' => $revision->id], customerId: $certificate->customer_id);
            if ($state['version']) {
                return;
            }
            $intent = ['available' => false, 'add' => [], 'remove' => [], 'recipients' => []];
        }
        $this->save($actor, $certificate, $state, $intent);
        if ($intent['recipients']) {
            try {
                app(SendCertificate::class)->execute($actor, $revision->fresh(), $intent['recipients'], $uuid);
            } catch (AuthorizationException|ValidationException|ModelNotFoundException) {
                $this->audit->current($actor, 'certificate.delivery_suppressed', 'certificate', $certificate->id, after: ['revision_id' => $revision->id], customerId: $certificate->customer_id);
            }
        }
    }

    public function change(User $actor, array $snapshots, string $action, array $ids = [], ?string $uuid = null, ?array $phones = null, bool $confirmed = false): void
    {
        $this->transaction->run(function () use ($actor, $snapshots, $action, $ids, $uuid, $phones, $confirmed) {
            $records = Certificate::query()->whereKey(array_keys($snapshots))->orderBy('id')->lockForUpdate()->get();
            if (! $records->count() || $records->count() !== count($snapshots) || $records->pluck('customer_id')->unique()->count() !== 1) {
                $this->stale();
            }
            foreach ($records as $certificate) {
                $state = $this->state($actor, $certificate, true);
                if ($state['snapshot'] !== $snapshots[$certificate->id] || $certificate->publishedRevision?->status !== 'published') {
                    $this->stale();
                }
                if ($action === 'send') {
                    $send = app(SendCertificate::class);
                    if ($ids || $phones === null) {
                        $send->execute($actor, $certificate->publishedRevision, $ids, $uuid);
                    }
                    if ($phones !== null) {
                        $send->whatsApp($actor, $certificate->publishedRevision, $phones, $uuid, $confirmed);
                    }

                    continue;
                }
                if (! in_array($action, ['release', 'hold', 'add', 'remove', 'replace'], true) || array_diff($ids, $state['restricted']->keys()->all()) || (! $ids && in_array($action, ['add', 'remove'], true))) {
                    $this->stale();
                }
                $current = $state['restricted']->only($state['granted'])->keys()->all();
                $this->save($actor, $certificate, $state, [
                    'available' => match ($action) {
                        'release' => true,'hold' => false,default => $state['available']
                    },
                    'add' => in_array($action, ['add', 'replace'], true) ? array_diff($ids, $current) : [],
                    'remove' => match ($action) {
                        'remove' => array_intersect($current, $ids),'replace' => array_diff($current, $ids),default => []
                    },
                ]);
            }
        });
    }

    private function save(User $actor, Certificate $certificate, array $state, array $intent): void
    {
        $key = $this->key($certificate);
        $now = now();
        $values = ['updated_by' => $actor->id, 'updated_at' => $now];
        $policy = DB::table('portal_certificate_policies')->where($key);
        if (! $state['version']) {
            DB::table('portal_certificate_policies')->insert($key + $values + ['created_at' => $now, 'version' => 1, 'available' => $intent['available']]);
        } elseif ($state['available'] !== $intent['available'] || $intent['add'] || $intent['remove']) {
            if (! $policy->where('version', $state['version'])->update($values + ['version' => $state['version'] + 1, 'available' => $intent['available']])) {
                $this->stale();
            }
        } else {
            return;
        }
        foreach (['add', 'remove'] as $mode) {
            foreach ($intent[$mode] as $id) {
                DB::table('portal_certificate_grants')->upsert([$key + $values + ['created_at' => $now, 'customer_contact_id' => $id, 'revoked_at' => $mode === 'remove' ? $now : null]], ['certificate_id', 'customer_contact_id'], ['updated_by', 'updated_at', 'revoked_at']);
            }
        }
        $this->audit->current($actor, 'certificate.portal_access_changed', 'certificate', $certificate->id, before: ['available' => $state['available']], after: ['available' => $intent['available'], 'added' => array_values($intent['add']), 'removed' => array_values($intent['remove'])], customerId: $certificate->customer_id);
    }

    private function stale(): never
    {
        throw ValidationException::withMessages(['authorized' => 'A seleção ou os acessos mudaram. Reabra a ação e confira o cliente e os contatos.']);
    }
}
