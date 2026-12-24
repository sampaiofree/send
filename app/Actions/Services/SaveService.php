<?php

namespace App\Actions\Services;

use App\Enums\ServiceBillingUnit;
use App\Enums\ServiceClassification;
use App\Enums\ServiceCompatibility;
use App\Enums\ServiceExecutionMode;
use App\Models\AssetType;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Catalog\DuplicateCheck;
use App\Services\Certificates\PressureGaugeTemplate;
use App\Services\Interventions\NextIntervention;
use App\Services\Tenancy\TenantContext;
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
            foreach (['recurrence_value', 'recurrence_unit', 'recurrence_source'] as $field) {
                if (isset($data['has_recurrence']) && ! $data['has_recurrence']) {
                    $data[$field] = null;
                } elseif (! array_key_exists($field, $data)) {
                    $data[$field] = $before[$field] ?? null;
                } elseif ($data[$field] === '') {
                    $data[$field] = null;
                }
            }
            foreach (['billing_unit', 'compatibility_mode', 'execution_modes', 'default_classification'] as $field) {
                if (($data[$field] ?? null) instanceof \BackedEnum) {
                    $data[$field] = $data[$field]->value;
                }
            }
            // Older callers can assign a single amount only to an explicit default.
            if (! array_key_exists('prices', $data) && isset($data['suggested_price']) && $data['suggested_price'] !== '') {
                $default = $data['default_classification'] ?? null;
                if (! is_string($default) || ! ServiceClassification::tryFrom($default)) {
                    throw ValidationException::withMessages(['default_classification' => 'Selecione a classificação do preço informado.']);
                }
                $data['prices'] = [$default => $data['suggested_price']];
            }
            if (is_array($data['prices'] ?? null)) {
                foreach ($data['prices'] as $classification => $amount) {
                    if ($amount !== null && ! is_string($amount) && ! is_int($amount)) {
                        throw ValidationException::withMessages(['prices.'.$classification => 'Informe um valor não negativo com até duas casas decimais.']);
                    }
                    $price = str_replace(',', '.', trim((string) $amount));
                    $data['prices'][$classification] = $price === '' ? null : $price;
                }
            }
            $validated = Validator::make($data, [
                'name' => ['required', 'string', 'max:200', 'not_regex:/[<>]/'],
                'service_category_id' => ['required', 'integer'],
                'commercial_description' => ['nullable', 'string', 'max:10000', 'not_regex:/[<>]/'],
                'prices' => ['array:accredited,non_accredited,not_applicable'],
                'prices.*' => ['nullable', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/D'],
                'billing_unit' => ['required', 'string', Rule::enum(ServiceBillingUnit::class)],
                'execution_modes' => ['required', Rule::enum(ServiceExecutionMode::class)],
                'compatibility_mode' => ['required', Rule::enum(ServiceCompatibility::class)],
                'asset_type_ids' => ['present', 'array', 'required_if:compatibility_mode,specific'],
                'asset_type_ids.*' => ['required', 'integer', 'distinct'],
                'default_classification' => ['nullable', Rule::enum(ServiceClassification::class)],
                'requires_document' => ['required', 'boolean'],
                'requires_technical_approval' => ['required', 'boolean'],
                'has_recurrence' => ['sometimes', 'boolean'],
                'recurrence_value' => ['nullable', Rule::requiredIf((bool) ($data['has_recurrence'] ?? false)), 'required_with:recurrence_unit,recurrence_source', 'integer', 'between:1,9999'],
                'recurrence_unit' => ['nullable', 'required_with:recurrence_value', Rule::in(array_keys(NextIntervention::UNITS))],
                'recurrence_source' => ['nullable', 'required_with:recurrence_value', Rule::in(array_keys(NextIntervention::SOURCES))],
                'active' => ['required', 'boolean'],
                'document_kinds' => ['required_if:requires_document,1', 'array:accredited,non_accredited,not_applicable'],
                'native_template' => ['nullable', Rule::in([PressureGaugeTemplate::KEY])],
                'native_accredited_template' => ['nullable', Rule::in([PressureGaugeTemplate::ACCREDITED_KEY])],
            ], [
                'billing_unit' => 'Selecione uma unidade de cobrança válida.',
                'prices.*.regex' => 'Informe um valor não negativo com até duas casas decimais.',
            ])->validate();

            if ($validated['recurrence_unit'] === 'years' && now(app(TenantContext::class)->tenant()->timezone)->year + $validated['recurrence_value'] > 9999) {
                throw ValidationException::withMessages(['recurrence_value' => 'A periodicidade ultrapassa o ano 9999. Informe um período menor.']);
            }

            $category = ServiceCategory::query()->find($validated['service_category_id']);
            if (! $category || (! $category->active && $category->id !== $service->service_category_id)) {
                throw ValidationException::withMessages(['service_category_id' => 'Selecione uma categoria ativa desta empresa.']);
            }
            $ids = array_map('intval', $validated['asset_type_ids']);
            $compatibility = ServiceCompatibility::from($validated['compatibility_mode']);
            if ($compatibility !== ServiceCompatibility::Specific && $ids !== []) {
                throw ValidationException::withMessages(['asset_type_ids' => 'Selecione Tipos específicos para vincular tipos de equipamento.']);
            }
            // Keep the two existing database columns in sync from a single catalog choice.
            $validated['requires_asset'] = $compatibility !== ServiceCompatibility::NotApplicable;
            $validated['compatibility_mode'] = $compatibility === ServiceCompatibility::Specific ? 'specific' : 'all';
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

            $review = DuplicateCheck::verify($service, $validated + ['confirm_duplicates' => $data['confirm_duplicates'] ?? false]);
            $service->fill(collect($validated)->except(['prices', 'asset_type_ids', 'document_kinds', 'native_template', 'native_accredited_template', 'has_recurrence'])->all());
            $prices = $validated['prices'] ?? [];
            if ($service->legacy_price_pending && array_filter($prices, fn ($amount) => $amount !== null)) {
                $service->legacy_price_pending = false;
            }
            if ($record === null) {
                $service->code = 'SVC-'.Str::uuid();
            }
            $service->save();
            foreach ($prices as $classification => $amount) {
                if ($amount === null) {
                    $service->classificationPrices()->where('classification', $classification)->delete();
                } else {
                    $service->classificationPrices()->updateOrCreate(['classification' => $classification], ['suggested_price' => $amount]);
                }
            }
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
                $this->audit->current($actor, $record === null ? 'service.created' : 'service.updated', 'service', $service->id, $before, $after, $review);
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
            'name', 'service_category_id', 'commercial_description', 'billing_unit',
            'requires_asset', 'requires_document', 'requires_technical_approval', 'active',
            'recurrence_value', 'recurrence_unit', 'recurrence_source',
        ]) + [
            'execution_modes' => $service->execution_modes->value,
            'compatibility_mode' => $service->equipmentCompatibility()->value,
            'default_classification' => $service->default_classification?->value,
            'prices' => $service->classificationPrices()->orderBy('classification')->get()
                ->mapWithKeys(fn ($price) => [$price->classification->value => $price->suggested_price])->all(),
            'asset_type_ids' => $service->assetTypeLinks()->orderBy('asset_type_id')->pluck('asset_type_id')->all(),
            'native_template' => $service->documentDefaults()->where('classification', 'non_accredited')->value('template_key'),
            'native_accredited_template' => $service->documentDefaults()->where('classification', 'accredited')->value('template_key'),
            'document_kinds' => $service->documentDefaults()->orderBy('classification')->get()
                ->mapWithKeys(fn ($default) => [$default->classification->value => $default->document_kind])->all(),
        ];
    }
}
