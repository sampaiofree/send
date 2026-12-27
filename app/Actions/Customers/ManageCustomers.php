<?php

namespace App\Actions\Customers;

use App\Actions\Portal\ManageCustomerPortal;
use App\Enums\CustomerLocationType;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\CustomerLocation;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Customers\CustomerData;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class ManageCustomers
{
    public function __construct(private AuthorizationTransaction $transaction, private ActivityRecorder $audit) {}

    public function save(User $actor, ?Customer $customer, array $data): Customer
    {
        return $this->transaction->run(function () use ($actor, $customer, $data) {
            $creating = $customer === null;
            if ($creating) {
                Gate::forUser($actor)->authorize('create', Customer::class);
                $customer = new Customer;
            } else {
                $customer = $this->authorizedCustomer($actor, $customer);
            }

            $location = $customer->primary_location_id && array_key_exists('primary_address', $data)
                ? $customer->primaryLocation()->first()
                : null;
            $validated = $this->preserveUncorrectedPhone($customer, CustomerData::profile($data, $customer, $location?->address));
            $customer->fill(Arr::except($validated, ['primary_address', 'new_contacts', 'new_locations']));
            if ($creating) {
                $customer->internal_code = $this->allocateCustomerCode();
            }
            $fields = array_keys($customer->getDirty());
            $customer->save();

            if (array_key_exists('primary_address', $validated)) {
                $address = CustomerData::normalizeAddress($validated['primary_address']);
                if ($location || $address !== null) {
                    if (! $location) {
                        $location = $customer->locations()->make([
                            'name' => 'Endereço principal',
                            'type' => CustomerLocationType::Site,
                            'type_name' => CustomerLocationType::Site->getLabel(),
                        ]);
                        $location->code = $this->allocateLocationCode($customer);
                    }
                    $location->address = $address;
                    $locationFields = array_keys($location->getDirty());
                    $newLocation = ! $location->exists;
                    $location->save();
                    if ($newLocation) {
                        $customer->primaryLocation()->associate($location);
                        $customer->save();
                        $fields[] = 'primary_location_id';
                    }
                    $this->auditChange($actor, $customer, $location, $newLocation, $locationFields);
                }
            }

            foreach ($validated['new_contacts'] ?? [] as $index => $contact) {
                try {
                    $this->persistContact($actor, $customer, null, $contact);
                } catch (ValidationException $failure) {
                    throw ValidationException::withMessages(collect($failure->errors())->mapWithKeys(fn ($messages, $field) => ["new_contacts.$index.$field" => $messages])->all());
                }
            }
            foreach ($validated['new_locations'] ?? [] as $index => $location) {
                try {
                    $this->persistLocation($actor, $customer, null, $location);
                } catch (ValidationException $failure) {
                    throw ValidationException::withMessages(collect($failure->errors())->mapWithKeys(fn ($messages, $field) => ["new_locations.$index.$field" => $messages])->all());
                }
            }

            $this->auditChange($actor, $customer, $customer, $creating, $fields);

            return $customer;
        });
    }

    public function saveContact(User $actor, Customer $customer, ?CustomerContact $contact, array $data): CustomerContact
    {
        return $this->transaction->run(fn () => $this->persistContact($actor, $this->authorizedCustomer($actor, $customer), $contact, $data));
    }

    public function saveLocation(User $actor, Customer $customer, ?CustomerLocation $location, array $data): CustomerLocation
    {
        return $this->transaction->run(fn () => $this->persistLocation($actor, $this->authorizedCustomer($actor, $customer), $location, $data));
    }

    public function changeStatus(User $actor, Customer $customer, bool $active, CustomerContact|CustomerLocation|null $child = null): void
    {
        $this->transaction->run(function () use ($actor, $customer, $active, $child) {
            $customer = $this->authorizedCustomer($actor, $customer);
            $record = match (true) {
                $child instanceof CustomerContact => $customer->contacts()->findOrFail($child->id),
                $child instanceof CustomerLocation => $customer->locations()->findOrFail($child->id),
                default => $customer,
            };
            if ($record instanceof CustomerLocation && $record->id === $customer->primary_location_id && ! $active) {
                throw ValidationException::withMessages(['active' => 'O endereço principal permanece vinculado ao cliente.']);
            }
            if ($record->active === $active) {
                return;
            }

            if (! $active && $record instanceof CustomerContact) {
                app(ManageCustomerPortal::class)->invalidate($actor, $customer, $record);
            }
            $before = $record->active;
            $record->active = $active;
            $record->save();
            $subject = $this->subject($record);
            $this->audit->current($actor, $subject.($active ? '.activated' : '.deactivated'), $subject, $record->id,
                ['active' => $before], ['active' => $active], customerId: $customer->id);
        });
    }

    private function authorizedCustomer(User $actor, Customer $customer): Customer
    {
        $customer = Customer::query()->findOrFail($customer->id);
        Gate::forUser($actor)->authorize('update', $customer);

        return $customer;
    }

    private function persistContact(User $actor, Customer $customer, ?CustomerContact $contact, array $data): CustomerContact
    {
        $contact = $contact ? $customer->contacts()->lockForUpdate()->findOrFail($contact->id) : $customer->contacts()->make();
        $creating = ! $contact->exists;
        $contact->fill($this->preserveUncorrectedPhone($contact, CustomerData::contact($data, $contact->email)));
        if (! $creating && mb_strtolower(trim((string) $contact->getOriginal('email'))) !== mb_strtolower(trim((string) $contact->email))) {
            app(ManageCustomerPortal::class)->emailChanged($actor, $customer, $contact);
        }
        $fields = array_keys($contact->getDirty());
        $contact->save();
        $this->auditChange($actor, $customer, $contact, $creating, $fields);

        return $contact;
    }

    private function persistLocation(User $actor, Customer $customer, ?CustomerLocation $location, array $data): CustomerLocation
    {
        $location = $location ? $customer->locations()->findOrFail($location->id) : $customer->locations()->make();
        if ($location->exists && $location->id === $customer->primary_location_id) {
            throw ValidationException::withMessages(['address' => 'Edite o endereço principal no cadastro do cliente.']);
        }
        $creating = ! $location->exists;
        $validated = CustomerData::location($data, $location);
        if ($validated['type'] !== CustomerLocationType::Vessel) {
            unset($validated['vessel_type'], $validated['imo_number']);
        }
        $location->fill($validated);
        if ($creating) {
            $location->code = $this->allocateLocationCode($customer);
        }
        $fields = array_keys($location->getDirty());
        $location->save();
        $this->auditChange($actor, $customer, $location, $creating, $fields);

        return $location;
    }

    private function preserveUncorrectedPhone(Customer|CustomerContact $record, array $data): array
    {
        if ($record->exists && $record->phones === null && filled($record->phone) && ($data['phones'] ?? null) === []) {
            // A blank new list must not silently hide an unresolved legacy number
            // when the user is editing unrelated registration fields.
            unset($data['phones']);
        }

        return $data;
    }

    private function allocateCustomerCode(): string
    {
        // AuthorizationTransaction already holds this tenant's row lock.
        $tenant = Tenant::query()->findOrFail(app(TenantContext::class)->tenantId());
        do {
            $code = sprintf('CLI-%03d', $tenant->next_customer_number);
            $tenant->next_customer_number++;
        } while (Customer::query()->where('internal_code', $code)->exists());

        $tenant->save();

        return $code;
    }

    private function allocateLocationCode(Customer $customer): string
    {
        // Called within AuthorizationTransaction, which serializes writes for the tenant.
        // Skip existing legacy codes, including inactive locations.
        do {
            $code = sprintf('LOC-%03d', $customer->next_location_number);
            $customer->next_location_number++;
        } while ($customer->locations()->where('code', $code)->exists());

        $customer->save();

        return $code;
    }

    private function auditChange(User $actor, Customer $customer, Customer|CustomerContact|CustomerLocation $record, bool $creating, array $fields): void
    {
        if ($creating || $fields !== []) {
            $subject = $this->subject($record);
            $this->audit->current($actor, $subject.($creating ? '.created' : '.updated'), $subject, $record->id,
                context: ['changed_fields' => $fields], customerId: $customer->id);
        }
    }

    private function subject(Customer|CustomerContact|CustomerLocation $record): string
    {
        return match (true) {
            $record instanceof CustomerContact => 'customer_contact',
            $record instanceof CustomerLocation => 'customer_location',
            default => 'customer',
        };
    }
}
