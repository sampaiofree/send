<?php

namespace App\Services\Company;

use App\Enums\ServiceCompatibility;
use App\Models\Service;
use App\Models\Tenant;
use App\Services\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

final readonly class CompanyReadiness
{
    private const COMPANY_FIELDS = [
        'legal_name' => 'razão social', 'tax_id' => 'CNPJ', 'email' => 'e-mail', 'phone' => 'telefone', 'timezone' => 'fuso horário',
        'address.street' => 'logradouro', 'address.number' => 'número', 'address.district' => 'bairro', 'address.city' => 'cidade',
        'address.state' => 'estado', 'address.postal_code' => 'CEP', 'address.country' => 'país',
    ];

    public function __construct(private TenantContext $context, private CompanyStorageCheck $storage) {}

    public function required(): bool
    {
        return $this->context->tenant()->setup_required_since !== null;
    }

    /** @return array{company: bool, numbering: bool, services: bool, equipment: bool, storage: bool} */
    public function steps(): array
    {
        return $this->assessment()['steps'];
    }

    /** @return list<string> */
    public function pendingCompanyFields(): array
    {
        return $this->assessment()['missing'];
    }

    private function assessment(): array
    {
        $attributes = request()->attributes;
        $scope = [$this->context->tenantId(), $this->context->membership()->id, $this->context->actingRoleId()];
        $cached = $attributes->get(self::class);
        if (($cached['scope'] ?? null) === $scope) {
            return $cached;
        }

        $result = $this->evaluate(Tenant::query()->findOrFail($this->context->tenantId()));
        $attributes->set(self::class, $result + compact('scope'));

        return $result;
    }

    public function forget(): void
    {
        request()->attributes->remove(self::class);
    }

    public function canStart(): bool
    {
        return ! $this->required() || ! in_array(false, $this->steps(), true);
    }

    /** AuthorizationTransaction refreshes and locks the tenant before these writes. */
    public function assertCanStart(): void
    {
        if ($this->required() && in_array(false, $this->evaluate($this->context->tenant())['steps'], true)) {
            throw ValidationException::withMessages([
                'setup' => 'Antes de iniciar um atendimento, confira as pendências da empresa em Visão geral. Se precisar, peça ajuda ao responsável pela configuração.',
            ]);
        }
    }

    private function evaluate(Tenant $tenant): array
    {
        [$services, $equipment] = $this->catalog();

        $missing = $this->pendingFields($tenant);
        $steps = [
            'company' => $missing === [],
            'numbering' => $tenant->numbering_confirmed_at !== null && $tenant->service_case_format !== null,
            'services' => $services,
            'equipment' => $equipment,
            'storage' => $this->storage->ready(),
        ];

        return compact('steps', 'missing');
    }

    private function pendingFields(Tenant $tenant): array
    {
        $data = [];
        $invalid = [];
        foreach (array_keys(self::COMPANY_FIELDS) as $field) {
            $value = data_get($tenant, $field);
            data_set($data, $field, $value);
            if (! is_string($value) || mb_trim($value) === '') {
                $invalid[$field] = true;
            }
        }
        try {
            // Check required values as new input, without legacy exceptions for unchanged values.
            TenantProfile::validate($data, current: new Tenant);
        } catch (ValidationException $failure) {
            $invalid += $failure->errors();
        }

        return array_values(array_intersect_key(self::COMPANY_FIELDS, $invalid));
    }

    /** @return array{bool, bool} At least one active service and a usable route for it. */
    private function catalog(): array
    {
        $services = Service::query()->where('active', true)
            ->whereHas('category', fn (Builder $category) => $category->where('active', true));
        $modes = (clone $services)->distinct()->pluck('compatibility_mode');
        if ($modes->isEmpty() || $modes->containsStrict(ServiceCompatibility::All)) {
            return [$modes->isNotEmpty(), true];
        }

        $equipment = $services->whereHas('assetTypeLinks.assetType', fn (Builder $type) => $type->where('active', true))->exists();

        return [true, $equipment];
    }
}
