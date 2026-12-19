<?php

namespace App\Actions\WorkOrders;

use App\Actions\Registrations\RegistrationContext;
use App\Models\Asset;
use App\Models\Customer;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class WorkOrderRegistration implements RegistrationContext
{
    public function __construct(private ?WorkOrder $order, private bool $revision = false) {}

    public function authorize(User $actor, string $model, ?int $customerId = null, ?int $serviceId = null): void
    {
        $gate = Gate::forUser($actor);
        if ($this->order) {
            $draft = WorkOrder::query()->lockForUpdate()->findOrFail($this->order->id);
            $gate->authorize($this->revision ? 'revise' : 'update', $draft);
            if ($this->revision && ! $draft->draftRevision()->where('revision_no', '>', 0)->exists()) {
                throw ValidationException::withMessages(['customer_id' => 'A revisão em elaboração não está mais disponível.']);
            }
            if ($model === Customer::class || ($customerId !== null && $customerId !== $draft->customer_id)) {
                throw ValidationException::withMessages(['customer_id' => 'O cliente da OS é permanente.']);
            }
        } else {
            $gate->authorize('create', WorkOrder::class);
        }

        if ($model === Asset::class && ! $serviceId) {
            throw ValidationException::withMessages(['asset_type_id' => 'Selecione o serviço do item antes de cadastrar.']);
        }
    }
}
