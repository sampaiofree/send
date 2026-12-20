<?php

namespace App\Actions\Company;

use App\Enums\PermissionKey;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Company\TenantProfile;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

final class UpdateCompanySettings
{
    public function __construct(
        private TenantContext $context,
        private AuthorizationTransaction $transaction,
        private ActivityRecorder $audit,
    ) {}

    public function execute(User $actor, array $data): TenantSetting
    {
        return $this->transaction->run(function () use ($actor, $data) {
            Gate::forUser($actor)->authorize(PermissionKey::CompanyManage->value);

            $tenant = Tenant::query()->findOrFail($this->context->tenantId());
            $profile = TenantProfile::validate($data);
            $settings = Validator::make($data, [
                'accreditation_profile' => ['nullable', 'array:organization,identifier,reference,approved_text,responsible_name,responsible_registration'],
                'accreditation_profile.organization' => ['nullable', 'string', 'max:160'],
                'accreditation_profile.identifier' => ['nullable', 'string', 'max:100'],
                'accreditation_profile.reference' => ['nullable', 'string', 'max:500'],
                'accreditation_profile.approved_text' => ['nullable', 'string', 'max:3000'],
                'accreditation_profile.responsible_name' => ['nullable', 'string', 'max:160'],
                'accreditation_profile.responsible_registration' => ['nullable', 'string', 'max:100'],
                'document_defaults' => ['nullable', 'array:footer,conditions'],
                'allow_message_customization' => ['sometimes', 'boolean'],
                'requires_approved_proposal' => ['sometimes', 'boolean'],
                'document_defaults.footer' => ['nullable', 'string', 'max:3000'],
                'document_defaults.conditions' => ['nullable', 'string', 'max:3000'],
            ])->validate();

            $tenant->fill($profile);
            $changed = array_keys($tenant->getDirty());
            $tenant->save();

            $configuration = TenantSetting::query()->firstOrNew([]);
            $allowedBefore = (bool) $configuration->allow_message_customization;
            $configuration->fill($settings);
            $changed = [...$changed, ...array_keys($configuration->getDirty())];
            $configuration->save();

            if ($allowedBefore !== (bool) $configuration->allow_message_customization) {
                $this->audit->current($actor, 'company.message_customization_changed', 'tenant_settings', $configuration->id,
                    ['enabled' => $allowedBefore], ['enabled' => (bool) $configuration->allow_message_customization]);
            }
            $this->audit->internal($actor, $tenant, $this->context->membership(), 'company.settings_updated',
                'tenant_settings', $configuration->id, context: ['changed_fields' => $changed]);

            return $configuration;
        });
    }
}
