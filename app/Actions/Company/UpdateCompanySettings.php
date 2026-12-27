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
            $profile = TenantProfile::validate($data, current: $tenant);
            $settings = Validator::make($data, [
                'accreditation_profile' => ['nullable', 'array:organization,identifier,reference,approved_text,responsible_name,responsible_registration'],
                'accreditation_profile.organization' => ['nullable', 'string', 'max:160'],
                'accreditation_profile.identifier' => ['nullable', 'string', 'max:100'],
                'accreditation_profile.reference' => ['nullable', 'string', 'max:500'],
                'accreditation_profile.approved_text' => ['nullable', 'string', 'max:3000'],
                'accreditation_profile.responsible_name' => ['nullable', 'string', 'max:160'],
                'accreditation_profile.responsible_registration' => ['nullable', 'string', 'max:100'],
                'document_defaults' => ['sometimes', 'array:footer'],
                'allow_message_customization' => ['sometimes', 'boolean'],
                'document_defaults.footer' => ['nullable', 'string', 'max:3000'],
            ])->validate();

            $tenant->fill($profile);
            $changed = array_keys($tenant->getDirty());
            $tenant->save();

            [$configuration, $changedSettings] = $this->saveSettings($actor, $settings);
            $changed = [...$changed, ...$changedSettings];
            $this->audit->internal($actor, $tenant, $this->context->membership(), 'company.settings_updated',
                'tenant_settings', $configuration->id, context: ['changed_fields' => $changed]);

            return $configuration;
        });
    }

    public function setMessageCustomization(User $actor, bool $enabled): void
    {
        $this->transaction->run(function () use ($actor, $enabled) {
            Gate::forUser($actor)->authorize(PermissionKey::CompanyManage->value);
            $this->saveSettings($actor, ['allow_message_customization' => $enabled]);
        });
    }

    private function saveSettings(User $actor, array $settings): array
    {
        $configuration = TenantSetting::query()->firstOrNew([]);
        $allowedBefore = (bool) $configuration->allow_message_customization;
        if (isset($settings['document_defaults'])) {
            $settings['document_defaults'] = array_replace($configuration->document_defaults ?? [], $settings['document_defaults']);
        }
        $configuration->fill($settings);
        $changed = array_keys($configuration->getDirty());
        $configuration->save();

        if ($allowedBefore !== (bool) $configuration->allow_message_customization) {
            $this->audit->current($actor, 'company.message_customization_changed', 'tenant_settings', $configuration->id,
                ['enabled' => $allowedBefore], ['enabled' => (bool) $configuration->allow_message_customization]);
        }

        return [$configuration, $changed];
    }
}
