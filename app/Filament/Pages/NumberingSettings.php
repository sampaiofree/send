<?php

namespace App\Filament\Pages;

use App\Actions\Numbering\ConfigureDocumentNumbering;
use App\Actions\Numbering\SaveDocumentSequence;
use App\Enums\DocumentType;
use App\Enums\DocumentYearFormat;
use App\Enums\IssuanceScope;
use App\Filament\Support\FormErrors;
use App\Models\DocumentSequence;
use App\Models\ServiceCase;
use App\Services\Numbering\NumberFormat;
use App\Services\Numbering\NumberingDefaults;
use App\Services\Numbering\SequenceCounters;
use App\Services\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class NumberingSettings extends Page
{
    protected static ?string $slug = 'settings/numbering';

    protected static ?string $title = 'Numeração de documentos';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-hashtag';

    protected string $view = 'filament.numbering.overview';

    public static function canAccess(): bool
    {
        return Gate::allows('viewAny', DocumentSequence::class);
    }

    public function getBreadcrumbs(): array
    {
        return [Overview::getUrl() => 'Visão geral', 'Configurações', 'Numeração de documentos'];
    }

    protected function configurableTypes(): array
    {
        return ServiceCase::enabled()
            ? Arr::except(NumberingDefaults::TYPES, [DocumentType::Proposal->value, DocumentType::WorkOrder->value])
            : NumberingDefaults::TYPES;
    }

    protected function casePreview(Collection $configured): ?array
    {
        if (! ServiceCase::enabled()) {
            return null;
        }

        $tenant = app(TenantContext::class)->tenant();
        $sequence = new DocumentSequence($tenant->service_case_format);
        $counters = app(SequenceCounters::class);
        $year = $counters->year();
        $last = DB::table('service_case_counters')->where('tenant_id', $tenant->id)
            ->where('period_key', NumberFormat::period($sequence, $year))->value('last_allocated') ?? 0;
        try {
            $preview = NumberFormat::display($sequence, $counters->nextAfter($sequence, $last), $year);
        } catch (ValidationException) {
            $preview = 'Contador esgotado';
        }

        // Inherited numbers still require active document routes on issuance.
        $blocked = $configured->except(array_keys($this->configurableTypes()))
            ->reject(fn (Collection $routes) => $routes->contains('active', true))
            ->keys()->map(fn (string $type) => NumberingDefaults::TYPES[$type]);

        return ['number' => $preview, 'annual' => $sequence->reset_annually, 'blocked' => $blocked];
    }

    protected function overview(): Collection
    {
        $sequences = DocumentSequence::query()->whereIn('document_type', array_keys(NumberingDefaults::TYPES))
            ->with(['counters' => fn ($query) => $query->whereIn('period_key', [0, app(SequenceCounters::class)->year()])])
            ->orderBy('issuance_scope')->get()->groupBy(fn ($sequence) => $sequence->document_type->value);

        return collect(NumberingDefaults::TYPES)->map(function ($label, $type) use ($sequences) {
            if ($sequences->has($type)) {
                return $sequences[$type]->whereNotNull('issuance_scope')->where('issuance_paused', false);
            }
            $preset = new DocumentSequence(NumberingDefaults::format(DocumentType::from($type)) + ['active' => true]);
            $preset->issuance_scope = IssuanceScope::Shared;

            return collect([$preset]);
        });
    }

    private function configured(DocumentType $type): Collection
    {
        return DocumentSequence::query()->where('document_type', $type)->whereNotNull('issuance_scope')
            ->withExists(['counters', 'numbers'])->get()->keyBy(fn ($sequence) => $sequence->issuance_scope->value);
    }

    public function configureAction(): Action
    {
        return Action::make('configure')->label('Editar')->icon('heroicon-o-pencil-square')->outlined()->slideOver()->modalWidth(Width::TwoExtraLarge)
            ->closeModalByClickingAway(false)->unsavedChangesAlert()
            ->modalHeading(fn (array $arguments) => 'Numeração · '.NumberingDefaults::TYPES[$this->type($arguments)->value])
            ->modalDescription('As alterações valem para novas emissões. Os números anteriores serão preservados.')
            ->modalSubmitActionLabel('Salvar configuração')
            ->schema(function (array $arguments): array {
                $type = $this->type($arguments);
                $configured = $this->configured($type);
                $fields = [];
                if ($type === DocumentType::Certificate) {
                    $fields[] = Toggle::make('split')->label('Separar a numeração por acreditação')->live()
                        ->helperText('A classificação técnica confirmada determina a sequência usada na emissão.');
                }
                foreach ($type === DocumentType::Certificate ? IssuanceScope::cases() : [IssuanceScope::Shared] as $scope) {
                    $fields[] = Section::make($scope->label())->statePath($scope->value)->columns(2)
                        ->visible(fn (Get $get) => (bool) $get('split') === ($scope !== IssuanceScope::Shared))
                        ->schema($this->formatFields($type, $configured->get($scope->value)));
                }

                return $fields;
            })
            ->fillForm(function (array $arguments): array {
                $type = $this->type($arguments);
                $configured = $this->configured($type);
                $data = ['split' => $configured->where('issuance_paused', false)->contains(fn ($record) => $record->issuance_scope !== IssuanceScope::Shared)];
                foreach (IssuanceScope::cases() as $scope) {
                    $record = $configured->get($scope->value);
                    $defaults = NumberingDefaults::format($type, $scope);
                    $data[$scope->value] = $record ? array_intersect_key($record->attributesToArray(), $defaults) : $defaults;
                }

                return $data;
            })
            ->action(function (array $data, array $arguments, Action $action, ConfigureDocumentNumbering $configure): void {
                try {
                    $configure->execute(Filament::auth()->user(), $this->type($arguments), $data);
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                }
                $action->successNotificationTitle('Numeração configurada')->success();
            });
    }

    private function formatFields(DocumentType $type, ?DocumentSequence $sequence): array
    {
        $used = $sequence?->counters_exists || $sequence?->numbers_exists;

        return [
            TextInput::make('prefix')->label('Prefixo')->maxLength(40)->live(debounce: 350),
            TextInput::make('initial_counter')->label('Número inicial da sequência')->integer()->minValue(1)->maxValue(4294967295)
                ->disabled($sequence !== null)->required()->live(debounce: 350)
                ->helperText($sequence ? 'Use Ajustar contador no menu ao lado de Editar.' : null),
            Select::make('year_format')->label('Formato do ano')->options(DocumentYearFormat::class)
                ->required()->selectablePlaceholder(false)->live(),
            Toggle::make('reset_annually')->label('Reiniciar a numeração a cada ano')->live()->disabled($used)
                ->helperText($used ? 'O período fica fixo após o primeiro uso.' : 'Segue o fuso horário da empresa.'),
            Section::make('Mais opções de formato')->icon('heroicon-o-adjustments-horizontal')->compact()->collapsed(fn (Get $get) => blank($get('suffix')))->columnSpanFull()->columns(2)->schema([
                TextInput::make('padding')->label('Quantidade de dígitos')->integer()->minValue(1)->maxValue(19)->required()->live(debounce: 350),
                TextInput::make('suffix')->label('Sufixo')->maxLength(40)->live(debounce: 350),
            ]),
            Placeholder::make('number_preview')->label('Prévia do próximo número')->columnSpanFull()
                ->content(function (Get $get) use ($sequence, $type): string {
                    $data = ['series_key' => 'preview', 'document_type' => $type, 'active' => true];
                    foreach (array_keys(NumberingDefaults::format($type)) as $field) {
                        $data[$field] = $get($field);
                    }
                    try {
                        $preview = $sequence ? clone $sequence : new DocumentSequence;
                        $preview->fill(SaveDocumentSequence::validateFormat($data));

                        return $this->previewNumber($preview);
                    } catch (ValidationException) {
                        return 'Revise os campos do formato.';
                    }
                })->helperText('A prévia não consome a sequência.'),
        ];
    }

    protected function previewNumber(DocumentSequence $sequence): string
    {
        $counters = app(SequenceCounters::class);
        $year = $counters->year();
        try {
            $next = $sequence->relationLoaded('counters')
                ? $counters->nextAfter($sequence, $sequence->counters->firstWhere('period_key', NumberFormat::period($sequence, $year))?->last_allocated ?? 0)
                : $counters->next($sequence, $year);

            return NumberFormat::display($sequence, $next, $year);
        } catch (ValidationException) {
            return 'Contador esgotado';
        }
    }

    public function adjustCounterAction(): Action
    {
        return Action::make('adjustCounter')->grouped()->icon('heroicon-o-arrow-trending-up')
            ->label(fn (array $arguments) => match ($this->scope($arguments)) {
                IssuanceScope::Shared => 'Ajustar contador',
                IssuanceScope::Accredited => 'Ajustar contador de acreditados',
                IssuanceScope::NonAccredited => 'Ajustar contador de não acreditados',
            })
            ->modalHeading(function (array $arguments): string {
                $scope = $this->scope($arguments);

                return 'Ajustar contador · '.($scope === IssuanceScope::Shared ? NumberingDefaults::TYPES[$this->type($arguments)->value] : $scope->label());
            })
            ->modalDescription('Após o início do período, o contador só pode avançar. Os números pulados ficam indisponíveis.')
            ->modalSubmitActionLabel('Confirmar ajuste')->modalWidth(Width::Large)
            ->closeModalByClickingAway(false)->unsavedChangesAlert()
            ->fillForm(function (array $arguments, SequenceCounters $counters): array {
                $sequence = DocumentSequence::query()->where('document_type', $this->type($arguments))
                    ->where('issuance_scope', $this->scope($arguments))->where('active', true)->where('issuance_paused', false)->firstOrFail();
                $year = $counters->year();
                try {
                    $next = (string) $counters->next($sequence, $year);
                } catch (ValidationException) {
                    $next = null;
                }

                return ['initial_counter' => $sequence->initial_counter, 'next_counter' => $next, 'expected_period' => NumberFormat::period($sequence, $year)];
            })
            ->schema([
                Hidden::make('expected_period')->required(),
                Placeholder::make('period_label')->label('Período do ajuste')
                    ->content(fn (Get $get) => (int) $get('expected_period') === 0 ? 'Contínuo' : (string) $get('expected_period')),
                TextInput::make('initial_counter')->label('Número inicial da sequência')->integer()->required()->minValue(1)->maxValue(4294967295),
                TextInput::make('next_counter')->label('Próximo número do período')->inputMode('numeric')->required()->maxLength(19),
                Textarea::make('reason')->label('Motivo do ajuste')->required()->rows(2)->maxLength(1000),
            ])->action(function (Action $action, array $arguments, array $data, ConfigureDocumentNumbering $configure): void {
                try {
                    $configure->adjustCounter(Filament::auth()->user(), $this->type($arguments), $this->scope($arguments), $data);
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                }
                $action->successNotificationTitle('Contador atualizado')->success();
            });
    }

    private function type(array $arguments): DocumentType
    {
        $type = $arguments['type'] ?? null;
        abort_unless(is_string($type) && isset($this->configurableTypes()[$type]), 403);

        return DocumentType::from($type);
    }

    private function scope(array $arguments): IssuanceScope
    {
        $scope = $arguments['scope'] ?? null;
        abort_unless(is_string($scope) && IssuanceScope::tryFrom($scope), 403);

        return IssuanceScope::from($scope);
    }
}
