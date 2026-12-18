<?php

namespace App\Filament\Resources\DocumentSequenceResource\Pages;

use App\Actions\Numbering\ConfigureDocumentNumbering;
use App\Enums\DocumentType;
use App\Enums\IssuanceScope;
use App\Filament\Resources\DocumentSequenceResource;
use App\Filament\Support\FormErrors;
use App\Models\DocumentSequence;
use App\Services\Numbering\NumberingDefaults;
use App\Services\Numbering\SequenceCounters;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ListDocumentSequences extends ListRecords
{
    protected static string $resource = DocumentSequenceResource::class;

    protected static ?string $title = 'Numeração de documentos';

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', DocumentSequence::class);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.numbering.overview')->viewData(fn () => [
                'types' => NumberingDefaults::TYPES,
                'configured' => $this->overview(),
            ]),
            Section::make('Opções avançadas')->collapsed()
                ->description('Gerencie todas as sequências, ajuste contadores e consulte a situação de cada uma.')
                ->schema([EmbeddedTable::make()]),
        ]);
    }

    private function overview(): Collection
    {
        $sequences = $this->sequences()->groupBy(fn ($sequence) => $sequence->document_type->value);

        return collect(NumberingDefaults::TYPES)->map(function ($label, $type) use ($sequences) {
            if ($sequences->has($type)) {
                return $sequences[$type]->whereNotNull('issuance_scope')->where('issuance_paused', false);
            }
            $preset = new DocumentSequence(NumberingDefaults::format(DocumentType::from($type)) + ['active' => true]);
            $preset->issuance_scope = IssuanceScope::Shared;

            return [$preset];
        });
    }

    private function sequences(): Collection
    {
        return DocumentSequence::query()->whereIn('document_type', array_keys(NumberingDefaults::TYPES))
            ->with(['counters' => fn ($query) => $query->whereIn('period_key', [0, app(SequenceCounters::class)->year()])])
            ->orderBy('issuance_scope')->get();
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
                $options = $this->sequences()->where('document_type', $type)->where('active', true)->keyBy('id');
                $fields = [];
                if ($type === DocumentType::Certificate) {
                    $fields[] = Toggle::make('split')->label('Separar a numeração por acreditação')->live()
                        ->helperText('A classificação técnica confirmada determina a sequência usada na emissão.');
                }
                foreach ($type === DocumentType::Certificate ? IssuanceScope::cases() : [IssuanceScope::Shared] as $scope) {
                    $fields[] = Section::make($scope->label())->statePath($scope->value)->columns(2)
                        ->visible(fn (Get $get) => (bool) $get('split') === ($scope !== IssuanceScope::Shared))
                        ->schema([
                            Select::make('sequence_id')->label('Sequência')->placeholder('Criar nova sequência')
                                ->visible($options->isNotEmpty())->columnSpanFull()->live()
                                ->options($options->map(fn ($record) => DocumentSequenceResource::previewNumber($record)))
                                ->afterStateUpdated(function (Set $set, $state) use ($options, $type, $scope): void {
                                    foreach (self::formatData($type, $scope, $options->get($state)) as $field => $value) {
                                        $set($field, $value);
                                    }
                                }),
                            ...DocumentSequenceResource::formatFields($type, $options),
                        ]);
                }

                return $fields;
            })
            ->fillForm(function (array $arguments): array {
                $type = $this->type($arguments);
                $configured = $this->sequences()->where('document_type', $type)->whereNotNull('issuance_scope');
                $data = ['split' => $configured->where('issuance_paused', false)->contains(fn ($record) => $record->issuance_scope !== IssuanceScope::Shared)];
                foreach (IssuanceScope::cases() as $scope) {
                    $record = $configured->where('active', true)->firstWhere('issuance_scope', $scope);
                    $data[$scope->value] = ['sequence_id' => $record?->id] + self::formatData($type, $scope, $record);
                }

                return $data;
            })
            ->action(function (array $data, array $arguments, Action $action, ConfigureDocumentNumbering $configure): void {
                try {
                    $configure->execute(Filament::auth()->user(), $this->type($arguments), $data);
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getSchema($this->getMountedActionSchemaName()));
                }
                $action->successNotificationTitle('Numeração configurada')->success();
            });
    }

    private function type(array $arguments): DocumentType
    {
        abort_unless(isset(NumberingDefaults::TYPES[$arguments['type'] ?? '']), 403);

        return DocumentType::from($arguments['type']);
    }

    private static function formatData(DocumentType $type, IssuanceScope $scope, ?DocumentSequence $record): array
    {
        $defaults = NumberingDefaults::format($type, $scope);

        return $record ? array_intersect_key($record->attributesToArray(), $defaults) : $defaults;
    }
}
