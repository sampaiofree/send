<?php

namespace App\Actions\Certificates;

use App\Actions\Customers\ManageCustomers;
use App\Actions\Portal\CertificateAccess;
use App\Models\Certificate;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\User;
use App\Services\Authorization\AuthorizationTransaction;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class RegisterArchiveContact
{
    public function __construct(
        private AuthorizationTransaction $transaction,
        private ManageCustomers $customers,
        private CertificateAccess $access,
    ) {}

    /** @return array{contact: CustomerContact, snapshot: string} */
    public function execute(User $actor, int $customerId, string $snapshot, array $data): array
    {
        return $this->transaction->run(function () use ($actor, $customerId, $snapshot, $data) {
            Gate::forUser($actor)->authorize('importExisting', Certificate::class);
            $customer = Customer::query()->where('active', true)->lockForUpdate()->find($customerId);
            if (! $customer) {
                throw ValidationException::withMessages(['customer_id' => 'Selecione um cliente ativo para cadastrar o contato.']);
            }
            Gate::forUser($actor)->authorize('update', $customer);
            $before = $this->access->archiveContacts($actor, $customer->id, true);
            if (! hash_equals($before['snapshot'], $snapshot)) {
                throw ValidationException::withMessages(['snapshot' => 'Os contatos mudaram. Confira a seleção e os telefones antes de cadastrar.']);
            }
            $email = is_string($data['email'] ?? null) ? mb_strtolower(trim($data['email'])) : '';
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['email' => 'Informe um e-mail individual válido.']);
            }
            if ($customer->contacts()->whereRaw('LOWER(TRIM(email)) = ?', [$email])->exists()) {
                throw ValidationException::withMessages(['email' => 'Este e-mail já está cadastrado para o cliente. Selecione o contato existente ou informe outro e-mail.']);
            }

            $contact = $this->customers->saveContact($actor, $customer, null, ['email' => $email] + Arr::only($data, ['name', 'phones']));
            $after = $this->access->archiveContacts($actor, $customer->id, true);

            return ['contact' => $after['restricted']->only([$contact->id])->sole(), 'snapshot' => $after['snapshot']];
        });
    }
}
