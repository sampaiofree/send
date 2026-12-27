<?php

namespace App\Actions\Certificates;

use App\Actions\Executions\ExecutionDocument;
use App\Models\AssetTypeVersion;
use App\Models\Certificate;
use App\Models\CertificateRevision;
use App\Models\Customer;
use App\Models\CustomerLocation;
use App\Models\ServiceExecutionItem;
use App\Models\TechnicalRecord;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Certificates\CertificateContent;
use App\Services\Certificates\CertificateDraftEligibility;
use App\Services\Certificates\PressureGaugeTemplate;
use App\Services\Documents\DocumentLogo;
use App\Services\Interventions\NextIntervention;
use App\Services\Locations\AssetLocation;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class SaveCertificateDraft
{
    public function __construct(
        private AuthorizationTransaction $transaction,
        private TenantContext $context,
        private ActivityRecorder $audit,
        private NextIntervention $intervention,
    ) {}

    public function create(User $actor, int $itemId): Certificate
    {
        return $this->transaction->run(function () use ($actor, $itemId) {
            Gate::forUser($actor)->authorize('create', Certificate::class);
            $item = ServiceExecutionItem::query()->with(['service.assetTypeLinks', 'service.documentDefaults', 'execution.workOrder.number', 'currentTechnicalRecord', 'asset'])->lockForUpdate()->findOrFail($itemId);
            if ($existing = $item->certificates()->first()) {
                Gate::forUser($actor)->authorize('view', $existing);

                return $existing;
            }

            if ($reason = (new CertificateDraftEligibility)->blockingReason($item)) {
                throw ValidationException::withMessages(['execution_item_id' => $reason]);
            }

            $default = CertificateDraftEligibility::documentDefault($item);
            $certificate = $item->certificates()->create([
                'customer_id' => $item->customer_id, 'document_kind' => $default->document_kind,
                'created_by_membership_id' => $this->context->membership()->id,
            ]);
            $revision = $this->prepare($item, $certificate);
            $certificate->revisions()->save($revision);
            $this->audit->current($actor, 'certificate.draft_created', 'certificate', $certificate->id, after: [
                'execution_item_id' => $item->id, 'revision_id' => $revision->id, 'content_hash' => $revision->content_hash,
            ], customerId: $certificate->customer_id);

            return $certificate;
        });
    }

    public function prepare(ServiceExecutionItem $item, Certificate $certificate): CertificateRevision
    {
        $default = CertificateDraftEligibility::documentDefault($item);
        $native = $default->generation_mode === 'native';
        $template = $native ? PressureGaugeTemplate::version($item->classification) : null;
        if ($template) {
            PressureGaugeTemplate::assertRenderer($template);
        }
        $tenant = Tenant::query()->findOrFail($this->context->tenantId());
        $customer = Customer::query()->findOrFail($item->customer_id);
        $asset = $item->asset_snapshot ?? [];
        if ($item->asset && $item->asset->asset_type_version_id === ($asset['asset_type_version_id'] ?? null)) {
            $asset['specifications'] = $item->asset->specifications;
        }
        if ($item->asset_id) {
            $asset['specification_fields'] = AssetTypeVersion::query()->findOrFail($asset['asset_type_version_id'])->schema['fields'];
        }
        $source = $item->currentTechnicalRecord?->data ?? [];
        $technical = ExecutionDocument::inherited($item, $native);
        if ($native && isset($source['document'])) {
            $technical = PressureGaugeTemplate::validate($technical, $template);
        }
        $revision = $certificate->revisions()->make([
            'customer_id' => $item->customer_id, 'execution_item_id' => $item->id,
            'revision_no' => 0, 'status' => 'draft', 'drafter_membership_id' => $this->context->membership()->id, 'generation_mode' => $default->generation_mode, 'classification' => $item->classification,
            'template_version_id' => $template?->id, 'technical_record_id' => $item->current_technical_record_id,
            'issuer_snapshot' => $tenant->only('id', 'legal_name', 'trade_name', 'tax_id', 'state_registration', 'email', 'phone', 'address', 'timezone')
                + ($native ? ['website' => $tenant->website, 'logo' => DocumentLogo::reference(TenantSetting::query()->with('logo')->first()?->logo)] : []),
            'customer_snapshot' => $customer->only('id', 'internal_code', 'legal_name', 'trade_name', 'tax_id') + ['address' => $asset['customer_address'] ?? $customer->primaryLocation?->address, 'contact' => $item->execution->revision?->snapshot['contact']['name'] ?? null],
            'asset_snapshot' => $asset,
            'service_snapshot' => $item->service_snapshot + ['work_order_id' => $item->work_order_id, 'work_order_number' => $item->execution->workOrder->number->display_number, 'location' => $item->location_snapshot],
            'performed_on' => $item->performed_on,
            'technical_snapshot' => $technical,
            'issue_date' => $native ? ($source['document']['issue_date'] ?? null) : null,
            'created_by_membership_id' => $this->context->membership()->id,
        ]);
        $revision->fill($this->dueFields($revision, $item->asset_id ? NextIntervention::fields($source['next_intervention'] ?? []) : []));
        $revision->setRelation('template', $template);
        $revision->content_hash = CertificateContent::hash($revision);

        return $revision;
    }

    /** Called within the same transaction as a versioned amendment by the responsible technician. */
    public function synchronizeTechnicalRecord(User $actor, ServiceExecutionItem $item, ?TechnicalRecord $previous): void
    {
        Gate::forUser($actor)->authorize('record', $item);
        $certificate = $item->certificates()->lockForUpdate()->sole();
        $revision = $certificate->draft()->where('revision_no', 0)->lockForUpdate()->sole();
        if ($revision->technical_record_id !== $previous?->id) {
            throw ValidationException::withMessages(['change_reason' => 'Confira a versão técnica vinculada ao rascunho.']);
        }
        $before = $revision->only('technical_record_id', 'content_hash');
        $native = $revision->generation_mode === 'native';
        $old = ExecutionDocument::inherited((clone $item)->setRelation('currentTechnicalRecord', $previous), $native);
        // Only changed execution values replace the corresponding fields in a legacy draft.
        $technical = $revision->technical_snapshot;
        $new = ExecutionDocument::inherited($item, $native);
        foreach (array_keys($new + $old) as $field) {
            if (($new[$field] ?? null) === ($old[$field] ?? null)) {
                continue;
            }
            if (isset($new[$field])) {
                $technical[$field] = $new[$field];
            } else {
                unset($technical[$field]);
            }
        }
        $revision->technical_snapshot = $native ? PressureGaugeTemplate::validate($technical, $revision->template) : $this->importedMetadata($technical);
        $due = $item->currentTechnicalRecord->data['next_intervention'] ?? [];
        if ($due != ($previous?->data['next_intervention'] ?? [])) {
            $revision->fill($this->dueFields($revision, NextIntervention::fields($due)));
        }
        $revision->technical_record_id = $item->current_technical_record_id;
        $revision->content_hash = CertificateContent::hash($revision);
        $changed = $revision->newQuery()->whereKey($revision->id)
            ->where('technical_record_id', $previous?->id)->where('content_hash', $before['content_hash'])
            ->synchronizeExecution($revision->getDirty());
        if ($changed !== 1) {
            throw ValidationException::withMessages(['change_reason' => 'O documento mudou. Confira o rascunho atual antes de corrigir.']);
        }
        $this->audit->current($actor, 'certificate.technical_record_updated', 'certificate_revision', $revision->id,
            $before, $revision->only('technical_record_id', 'content_hash'), customerId: $certificate->customer_id);
    }

    public function save(User $actor, Certificate $record, string $fingerprint, array $input): CertificateRevision
    {
        return $this->transaction->run(function () use ($actor, $record, $fingerprint, $input) {
            $certificate = Certificate::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('update', $certificate);
            $revision = $certificate->draft()->with('template')->lockForUpdate()->firstOrFail();
            if (! hash_equals($revision->draftFingerprint(), $fingerprint)) {
                throw ValidationException::withMessages(['revision' => 'O rascunho mudou. Reabra o certificado para conferir a versão atual.']);
            }

            $data = Validator::make($input, [
                'issue_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$revision->performed_on->toDateString()],
                'technical' => 'present|array',
                'next_intervention' => 'nullable|array',
                'tenant_id' => 'missing', 'customer_id' => 'missing', 'execution_item_id' => 'missing',
                'classification' => 'missing', 'template_version_id' => 'missing', 'status' => 'missing',
            ])->validate();
            $previous = $revision->content_hash;
            $native = $revision->generation_mode === 'native';
            $technical = $native ? PressureGaugeTemplate::validate($data['technical'], $revision->template) : $this->importedMetadata($data['technical']);
            if ($revision->revision_no === 0) {
                // Preserve the displayed snapshot, including differences recorded before the split.
                $inherited = ExecutionDocument::inherited($certificate->item, $native);
                $technical = array_intersect_key($revision->technical_snapshot, $inherited) + $inherited + $technical;
                if (isset($certificate->item->currentTechnicalRecord?->data['next_intervention'])) {
                    unset($data['next_intervention']);
                }
            }
            $revision->fill(['technical_snapshot' => $technical, 'issue_date' => $data['issue_date'] ?? null]
                + (array_key_exists('next_intervention', $data) ? $this->dueFields($revision, $data['next_intervention'] ?? []) : []));
            $revision->content_hash = CertificateContent::hash($revision);
            if ($revision->content_hash !== $previous) {
                $revision->save();
                $this->audit->current($actor, 'certificate.draft_saved', 'certificate_revision', $revision->id,
                    ['content_hash' => $previous], ['content_hash' => $revision->content_hash], customerId: $certificate->customer_id);
            }

            return $revision;
        });
    }

    public function refreshSpecifications(User $actor, Certificate $record, string $fingerprint): CertificateRevision
    {
        return $this->transaction->run(function () use ($actor, $record, $fingerprint) {
            $certificate = Certificate::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('update', $certificate);
            $revision = $certificate->draft()->with('template')->lockForUpdate()->firstOrFail();
            if (! hash_equals($revision->draftFingerprint(), $fingerprint)) {
                throw ValidationException::withMessages(['revision' => 'O rascunho mudou. Reabra o certificado.']);
            }
            $asset = $certificate->item->asset;
            if (! $asset || $asset->asset_type_version_id !== ($revision->asset_snapshot['asset_type_version_id'] ?? null)) {
                throw ValidationException::withMessages(['revision' => 'A versão técnica do equipamento mudou. Confira as especificações vinculadas à ocorrência.']);
            }
            $before = $revision->content_hash;
            $snapshot = $revision->asset_snapshot;
            $snapshot['specifications'] = $asset->specifications;
            $revision->asset_snapshot = $snapshot;
            $revision->content_hash = CertificateContent::hash($revision);
            if ($before !== $revision->content_hash) {
                $revision->save();
                $this->audit->current($actor, 'certificate.specifications_refreshed', 'certificate_revision', $revision->id,
                    ['content_hash' => $before], ['content_hash' => $revision->content_hash], customerId: $certificate->customer_id);
            }

            return $revision;
        });
    }

    public function correctLocation(User $actor, Certificate $record, string $fingerprint, array $input): CertificateRevision
    {
        return $this->transaction->run(function () use ($actor, $record, $fingerprint, $input) {
            $certificate = Certificate::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('update', $certificate);
            $revision = $certificate->draft()->with('template')->lockForUpdate()->firstOrFail();
            if (! hash_equals($revision->draftFingerprint(), $fingerprint) || ! ($revision->generation_mode === 'imported' && filled($revision->asset_snapshot['id'] ?? null) || PressureGaugeTemplate::supportsLocation($revision->template))) {
                throw ValidationException::withMessages(['revision' => 'Reabra a versão atual do rascunho de localização.']);
            }
            $data = Validator::make($input, [
                'customer_location_id' => 'nullable|integer|min:1',
                'customer_location_sector_id' => 'prohibited',
                'location_detail' => 'nullable|string|max:512',
                'reason' => 'required|string|max:10000',
            ])->validate();
            $location = filled($data['customer_location_id'] ?? null)
                ? CustomerLocation::query()->where('customer_id', $certificate->customer_id)->find($data['customer_location_id']) : null;
            if (filled($data['customer_location_id'] ?? null) && ! $location) {
                throw ValidationException::withMessages(['customer_location_id' => 'Selecione uma instalação deste cliente.']);
            }
            $snapshot = $revision->asset_snapshot;
            $before = Arr::only($snapshot, ['installation', 'sector', 'location_detail']);
            $after = app(AssetLocation::class)->snapshotValues($location,
                filled($data['location_detail'] ?? null) ? trim($data['location_detail']) : null);
            // A legacy draft may still have a separate sector. Reopening it alone must not change its hash.
            if (($before['installation']['id'] ?? null) === ($after['installation']['id'] ?? null)) {
                if (AssetLocation::detail($before) === $after['location_detail']) {
                    return $revision;
                }
                $after['installation'] = $before['installation'] ?? null;
            }
            if ($before !== $after) {
                $revision->asset_snapshot = array_replace($snapshot, $after);
                $revision->content_hash = CertificateContent::hash($revision);
                $revision->save();
                $this->audit->current($actor, 'certificate.location_corrected', 'certificate_revision', $revision->id,
                    $before, $after, ['reason' => $data['reason']], $certificate->customer_id);
            }

            return $revision;
        });
    }

    private function importedMetadata(array $input): array
    {
        return array_filter(Validator::make(['technical' => $input], [
            'technical' => 'present|array:observations', 'technical.observations' => 'nullable|string|max:20000',
        ])->validate()['technical'], fn ($value) => filled($value));
    }

    private function dueFields(CertificateRevision $revision, array $input): array
    {
        if (empty($revision->asset_snapshot['id']) && collect($input)->contains(fn ($value) => filled($value))) {
            throw ValidationException::withMessages(['next_intervention' => 'A próxima intervenção exige um equipamento vinculado.']);
        }
        $due = $this->intervention->validateForDate($revision->performed_on, $input);

        return [
            'next_due_date' => $due['next_due_date'] ?? null, 'due_date_source' => $due['source'] ?? null,
            'recurrence_value' => $due['recurrence_value'] ?? null, 'recurrence_unit' => $due['recurrence_unit'] ?? null,
            'due_date_notes' => $due['notes'] ?? null,
        ];
    }
}
