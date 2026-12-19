<?php

namespace App\Actions\Services;

use App\Enums\ServiceClassification;
use App\Enums\ServiceCompatibility;
use App\Enums\ServiceExecutionMode;
use App\Models\AssetType;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Certificates\PressureGaugeTemplate;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class SaveService
{
    public function __construct(private AuthorizationTransaction $transaction, private ActivityRecorder $audit) {}

    public function execute(User $actor, ?Service $record, array $data): Service
    {
        return $this->transaction->run(function () use ($actor, $record, $data) {
            $service = $record === null ? new Service : Service::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize($record === null ? 'create' : 'update', $record === null ? Service::class : $service);
            $before = $record === null ? [] : self::formData($service) + ['code' => $service->code];
            if (is_string($data['suggested_price'] ?? null)) {
                $price = str_replace(',', '.', trim($data['suggested_price']));
                $data['suggested_price'] = $price === '' ? null : $price;
            }
            if (is_float($data['suggested_price'] ?? null)) {
                throw ValidationException::withMessages(['suggested_price' => 'Informe o valor decimal com até duas casas.']);
            }
            foreach (['compatibility_mode', 'execution_modes', 'default_classification'] as $field) {
                if (($data[$field] ?? null) instanceof \BackedEnum) {
                    $data[$field] = $data[$field]->value;
                }
            }
            $validated = Validator::make($data, [
                'name' => ['required', 'string', 'max:200', 'not_regex:/[<>]/'],
                'service_category_id' => ['required', 'integer'],
                'commercial_description' => ['nullable', 'string', 'max:10000', 'not_regex:/[<>]/'],
                'suggested_price' => ['nullable', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/D'],
                'billing_unit' => ['required', 'string', 'max:32', 'not_regex:/[<>]/'],
                'execution_modes' => ['required', Rule::enum(ServiceExecutionMode::class)],
                'compatibility_mode' => ['required', Rule::enum(ServiceCompatibility::class)],
                'asset_type_ids' => ['present', 'array', 'required_if:compatibility_mode,specific'],
                'asset_type_ids.*' => ['required', 'integer', 'distinct'],
                'default_classification' => ['nullable', Rule::enum(ServiceClassification::class)],
                'requires_asset' => ['required', 'boolean'],
                'requires_document' => ['required', 'boolean'],
                'requires_technical_approval' => ['required', 'boolean'],
                'active' => ['required', 'boolean'],
                'document_kinds' => ['required_if:requires_document,1', 'array:accredited,non_accredited,not_applicable'],
                'native_template' => ['nullable', Rule::in([PressureGaugeTemplate::KEY])],
                'native_accredited_template' => ['nullable', Rule::in([PressureGaugeTemplate::ACCREDITED_KEY])],
            ])->validate();

            $category = ServiceCategory::query()->find($validated['service_category_id']);
            if (! $category || (! $category->active && $category->id !== $service->service_category_id)) {
                throw ValidationException::withMessages(['service_category_id' => 'Selecione uma categoria ativa desta empresa.']);
            }
            $ids = array_map('intval', $validated['asset_type_ids']);
            if ($validated['compatibility_mode'] === 'all' && $ids !== []) {
                throw ValidationException::withMessages(['asset_type_ids' => 'Remova os tipos específicos ao escolher compatibilidade geral.']);
            }
            $existingIds = $before['asset_type_ids'] ?? [];
            $validTypes = AssetType::query()->whereIn('id', $ids)
                ->where(fn ($query) => $query->where('active', true)->orWhereIn('id', $existingIds))->count();
            if ($validTypes !== count($ids)) {
                throw ValidationException::withMessages(['asset_type_ids' => 'Selecione tipos de equipamento válidos desta empresa.']);
            }

            $kinds = [];
            if ($validated['requires_document']) {
                foreach (ServiceClassification::cases() as $classification) {
                    $kind = $validated['document_kinds'][$classification->value] ?? null;
                    if (! in_array($kind, ['certificate', 'report'], true)) {
                        throw ValidationException::withMessages(['document_kinds.'.$classification->value => 'Selecione o documento esperado.']);
                    }
                    $kinds[$classification->value] = $kind;
                }
                if (in_array('certificate', $kinds, true) && ! $validated['requires_technical_approval']) {
                    throw ValidationException::withMessages(['requires_technical_approval' => 'A publicação de certificado exige aprovação técnica.']);
                }
            }

            $templates = [];
            foreach (['non_accredited' => 'native_template', 'accredited' => 'native_accredited_template'] as $classification => $field) {
                $template = array_key_exists($field, $data) ? ($validated[$field] ?? null) : ($before[$field] ?? null);
                if (($kinds[$classification] ?? null) !== 'certificate') {
                    $template = null;
                }
                if ($template && (! PressureGaugeTemplate::available() || ! $validated['requires_asset'] || count($ids) !== 1)) {
                    throw ValidationException::withMessages([$field => 'O modelo de demonstração exige um serviço de certificado com um tipo de manômetro selecionado.']);
                }
                $templates[$classification] = $template;
            }

            $service->fill(collect($validated)->except(['asset_type_ids', 'document_kinds', 'native_template', 'native_accredited_template'])->all());
            if ($record === null) {
                $service->code = 'SVC-'.Str::uuid();
            }
            $service->save();
            $service->assetTypeLinks()->whereNotIn('asset_type_id', $ids)->delete();
            foreach ($ids as $id) {
                $service->assetTypeLinks()->firstOrCreate(['asset_type_id' => $id]);
            }
            $service->documentDefaults()->whereNotIn('classification', array_keys($kinds))->delete();
            foreach ($kinds as $classification => $kind) {
                $template = $templates[$classification] ?? null;
                $service->documentDefaults()->updateOrCreate(['classification' => $classification], [
                    'document_kind' => $kind, 'generation_mode' => $template ? 'native' : 'imported', 'template_key' => $template,
                ]);
            }

            $after = self::formData($service) + ['code' => $service->code];
            if ($before !== $after) {
                $this->audit->current($actor, $record === null ? 'service.created' : 'service.updated', 'service', $service->id, $before, $after);
            }

            return $service;
        });
    }

    public function changeStatus(User $actor, Service $record, bool $active): Service
    {
        return $this->transaction->run(function () use ($actor, $record, $active) {
            $service = Service::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('update', $service);
            if ($active === $service->active) {
                return $service;
            }
            if ($active) {
                return $this->execute($actor, $service, array_replace(self::formData($service), ['active' => true]));
            }
            $service->update(['active' => false]);
            $this->audit->current($actor, 'service.updated', 'service', $service->id, ['active' => true], ['active' => false]);

            return $service;
        });
    }

    public static function formData(Service $service): array
    {
        return $service->only([
            'name', 'service_category_id', 'commercial_description', 'suggested_price', 'billing_unit',
            'requires_asset', 'requires_document', 'requires_technical_approval', 'active',
        ]) + [
            'execution_modes' => $service->execution_modes->value,
            'compatibility_mode' => $service->compatibility_mode->value,
            'default_classification' => $service->default_classification?->value,
            'asset_type_ids' => $service->assetTypeLinks()->orderBy('asset_type_id')->pluck('asset_type_id')->all(),
            'native_template' => $service->documentDefaults()->where('classification', 'non_accredited')->value('template_key'),
            'native_accredited_template' => $service->documentDefaults()->where('classification', 'accredited')->value('template_key'),
            'document_kinds' => $service->documentDefaults()->orderBy('classification')->get()
                ->mapWithKeys(fn ($default) => [$default->classification->value => $default->document_kind])->all(),
        ];
    }
}
