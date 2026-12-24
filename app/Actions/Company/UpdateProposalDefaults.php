<?php

namespace App\Actions\Company;

use App\Enums\PermissionKey;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

final readonly class UpdateProposalDefaults
{
    public function __construct(private AuthorizationTransaction $transaction, private ActivityRecorder $audit) {}

    public function execute(User $actor, array $input): void
    {
        $this->transaction->run(function () use ($actor, $input) {
            Gate::forUser($actor)->authorize(PermissionKey::CompanyManage->value);
            $data = Validator::make($input, [
                'technical_scope' => ['present', 'nullable', 'string', 'max:10000'],
                'general_conditions' => ['present', 'nullable', 'string', 'max:10000'],
            ])->validate();

            $settings = TenantSetting::query()->firstOrNew([]);
            $settings->document_defaults = array_replace($settings->document_defaults ?? [], [
                'technical_scope' => $data['technical_scope'],
                'conditions' => $data['general_conditions'],
            ]);
            $settings->save();
            $this->audit->current($actor, 'company.proposal_defaults_updated', 'tenant_settings', $settings->id);
        });
    }
}
