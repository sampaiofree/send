<?php

namespace App\Actions\Registrations;

use App\Models\User;

interface RegistrationContext
{
    /**
     * Authorize the host form under the tenant lock. Throw on denial.
     * The registration itself is authorized separately by its own action.
     *
     * @param  class-string  $model
     */
    public function authorize(User $actor, string $model, ?int $customerId = null, ?int $serviceId = null): void;
}
