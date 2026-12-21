<?php

namespace App\Actions\Proposals;

use App\Actions\Registrations\RegistrationContext;
use App\Models\Asset;
use App\Models\Customer;
use App\Models\Proposal;
use App\Models\ServiceCase;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class ProposalRegistration implements RegistrationContext
{
    public function __construct(private ?Proposal $proposal) {}

    public function authorize(User $actor, string $model, ?int $customerId = null, ?int $serviceId = null): void
    {
        $gate = Gate::forUser($actor);
        if ($this->proposal) {
            $proposal = Proposal::query()->lockForUpdate()->findOrFail($this->proposal->id);
            $gate->authorize(ServiceCase::navigation() && ! $proposal->draftRevision()->exists() ? 'revise' : 'update', $proposal);
            if ($model === Customer::class || ($customerId !== null && $customerId !== $proposal->customer_id)) {
                throw ValidationException::withMessages(['customer_id' => 'O cliente da proposta é permanente.']);
            }
        } else {
            $gate->authorize('create', Proposal::class);
        }
        if ($model === Asset::class && ! $serviceId) {
            throw ValidationException::withMessages(['asset_type_id' => 'Selecione o serviço antes de cadastrar o equipamento.']);
        }
    }
}
