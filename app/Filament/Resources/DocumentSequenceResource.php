<?php

namespace App\Filament\Resources;

use App\Actions\Numbering\ConfigureDocumentNumbering;
use App\Actions\Numbering\SaveDocumentSequence;
use App\Enums\DocumentType;
use App\Enums\DocumentYearFormat;
use App\Filament\Resources\DocumentSequenceResource\Pages\ListDocumentSequences;
use App\Filament\Support\FormErrors;
use App\Models\DocumentSequence;
use App\Services\Numbering\NumberFormat;
use App\Services\Numbering\NumberingDefaults;
use App\Services\Numbering\SequenceCounters;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class DocumentSequenceResource extends Resource
{
    protected static ?string $model = DocumentSequence::class;

    protected static ?string $slug = 'settings/numbering';

    protected static ?string $modelLabel = 'sequência de numeração';

    protected static ?string $pluralModelLabel = 'Numeração de documentos';

    protected static ?string $navigationLabel = 'Numeração de documentos';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-hashtag';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Sequência de numeração')->schema([
                Select::make('document_type')->label('Tipo de documento')->options(DocumentType::class)
                    ->required()->default(DocumentType::Certificate->value)->disabledOn('edit')->live()
                    ->afterStateUpdated(fn (Set $set, $state) => $set('prefix', $state ? NumberingDefaults::format($state)['prefix'] : null)),
                Toggle::make('active')->label('Ativa')->default(true)->visibleOn('create'),
                ...self::formatFields(),
            ])->columns(2)->columnSpanFull(),
        ]);
    }

    public static function formatFields(?DocumentType $type = null, ?Collection $options = null): array
    {
        return [
            TextInput::make('prefix')->label('Prefixo')->default(NumberingDefaults::format($type ?? DocumentType::Certificate)['prefix'])->maxLength(40)->live(debounce: 350),
            TextInput::make('initial_counter')->label('Contador inicial')->integer()->minValue(1)->maxValue(4294967295)
                ->default(1)->disabled(fn (Get $get, ?DocumentSequence $record) => $record?->exists || filled($get('sequence_id')))
                ->required()->live(debounce: 350)
                ->helperText(fn (Get $get, ?DocumentSequence $record) => $record?->exists || filled($get('sequence_id')) ? 'Para alterar, use Ajustar contador nas opções avançadas.' : null),
            Select::make('year_format')->label('Formato do ano')->options(DocumentYearFormat::class)
                ->default('yyyy')->required()->selectablePlaceholder(false)->live(),
            Toggle::make('reset_annually')->label('Reinício anual')->default(true)->live()
                ->helperText('Segue o fuso horário da empresa.'),
            Section::make('Mais opções de formato')->compact()->collapsed()->columnSpanFull()->columns(2)->schema([
                TextInput::make('padding')->label('Quantidade de dígitos')->integer()->minValue(1)->maxValue(19)->default(5)->required()->live(debounce: 350),
                TextInput::make('suffix')->label('Sufixo')->maxLength(40)->live(debounce: 350),
            ]),
            Placeholder::make('number_preview')->label('Prévia do próximo número')
                ->content(fn (Get $get, ?DocumentSequence $record) => self::preview($get, $options?->get($get('sequence_id')) ?? $record, $type))
                ->helperText('A prévia não consome a sequência.')->columnSpanFull(),
        ];
    }

    private static function preview(Get $get, ?DocumentSequence $record, ?DocumentType $type): string
    {
        $fields = ['document_type', 'prefix', 'suffix', 'padding', 'year_format', 'reset_annually', 'initial_counter', 'active'];
        $data = [];
        foreach ($fields as $field) {
            $data[$field] = $get($field);
        }
        $data['document_type'] = $type ?? $data['document_type'];
        $data['series_key'] = 'preview';
        $data['active'] ??= $record?->active ?? true;
        try {
            $validated = SaveDocumentSequence::validateFormat($data);
            $sequence = $record?->exists ? clone $record : new DocumentSequence;
            $sequence->fill($validated);
            $counters = app(SequenceCounters::class);
            $year = $counters->year();

            return NumberFormat::display($sequence, $counters->next($sequence, $year), $year);
        } catch (ValidationException) {
            return 'Revise os campos do formato.';
        }
    }

    public static function save(Action $action, array $data, ?DocumentSequence $record = null): DocumentSequence
    {
        try {
            if ($record === null) {
                return app(ConfigureDocumentNumbering::class)->create(Filament::auth()->user(), $data);
            }
            $data['series_key'] = $record->series_key;
            $data['document_type'] = $record->document_type->value;
            $data['initial_counter'] = $record->initial_counter;
            $data['active'] = $record->active;

            return app(SaveDocumentSequence::class)->execute(Filament::auth()->user(), $record, $data);
        } catch (ValidationException $failure) {
            throw self::formError($action, $failure);
        }
    }

    private static function formError(Action $action, ValidationException $failure): ValidationException
    {
        $livewire = $action->getLivewire();

        return FormErrors::forSchema($failure, $livewire->getSchema($livewire->getMountedActionSchemaName()));
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->with(['counters' => fn ($counters) => $counters->whereIn('period_key', [0, app(SequenceCounters::class)->year()])]))
            ->headerActions([
                CreateAction::make()->label('Nova sequência')->slideOver()->modalWidth(Width::TwoExtraLarge)
                    ->modalDescription('A primeira sequência ativa de um novo tipo será usada automaticamente. Para trocar a sequência em uso, escolha Editar na lista principal.')
                    ->closeModalByClickingAway(false)->unsavedChangesAlert()->createAnother(false)
                    ->using(fn (Action $action, array $data) => self::save($action, $data)),
            ])->columns([
                TextColumn::make('document_type')->label('Documento')->searchable(['prefix', 'suffix'])->sortable()->wrap()
                    ->description(fn (DocumentSequence $record) => view('filament.numbering.mobile-description', ['record' => $record, 'preview' => self::previewNumber($record)])),
                TextColumn::make('number_preview')->label('Próximo número (prévia)')->state(self::previewNumber(...))
                    ->wrap()->visibleFrom('md')->description(fn (DocumentSequence $record) => $record->reset_annually ? 'Reinício anual' : 'Contínua'),
                TextColumn::make('initial_counter')->label('Contador inicial')->visibleFrom('lg'),
                TextColumn::make('active')->label('Situação')->badge()->formatStateUsing(fn ($state) => $state ? 'Ativa' : 'Inativa')->color(fn ($state) => $state ? 'success' : 'gray'),
            ])->filters([
                SelectFilter::make('document_type')->label('Tipo de documento')->options(DocumentType::class),
                SelectFilter::make('active')->label('Situação')->options(['1' => 'Ativa', '0' => 'Inativa']),
            ])->recordActions([
                ActionGroup::make([
                    EditAction::make()->label('Editar formato')->modalHeading('Editar sequência de numeração')->slideOver()->modalWidth(Width::TwoExtraLarge)
                        ->closeModalByClickingAway(false)->unsavedChangesAlert()
                        ->using(fn (Action $action, DocumentSequence $record, array $data) => self::save($action, $data, $record)),
                    Action::make('adjustCounter')->label('Ajustar contador')->icon('heroicon-o-arrow-trending-up')->authorize('update')
                        ->modalHeading('Confirmar ajuste de contador')
                        ->modalDescription('Após inicializar o período, o próximo contador só pode avançar. As reservas e os saltos permanecem ocupados. O contador inicial define a base dos períodos novos.')
                        ->modalSubmitActionLabel('Confirmar ajuste')->modalWidth(Width::Large)
                        ->closeModalByClickingAway(false)->unsavedChangesAlert()
                        ->fillForm(function (DocumentSequence $record): array {
                            $counters = app(SequenceCounters::class);
                            try {
                                $next = (string) $counters->next($record, $counters->year());
                            } catch (ValidationException) {
                                $next = null;
                            }

                            return ['initial_counter' => $record->initial_counter, 'next_counter' => $next, 'expected_period' => NumberFormat::period($record, $counters->year())];
                        })
                        ->schema([
                            Hidden::make('expected_period'),
                            Placeholder::make('period_label')->label('Período do ajuste')
                                ->content(fn (Get $get) => (int) $get('expected_period') === 0 ? 'Contínuo' : (string) $get('expected_period')),
                            TextInput::make('initial_counter')->label('Contador inicial')->integer()->required()->minValue(1)->maxValue(4294967295),
                            TextInput::make('next_counter')->label('Próximo contador do período')->inputMode('numeric')->required()->maxLength(19),
                            Textarea::make('reason')->label('Motivo do ajuste')->required()->rows(2)->maxLength(1000),
                        ])->action(function (Action $action, DocumentSequence $record, array $data, SaveDocumentSequence $save): void {
                            try {
                                $save->adjustCounter(Filament::auth()->user(), $record, $data);
                            } catch (ValidationException $failure) {
                                throw self::formError($action, $failure);
                            }
                            $action->successNotificationTitle('Contador atualizado')->success();
                        }),
                    Action::make('changeStatus')->authorize('update')
                        ->label(fn (DocumentSequence $record) => $record->active ? 'Desativar' : 'Ativar')
                        ->icon(fn (DocumentSequence $record) => $record->active ? 'heroicon-o-no-symbol' : 'heroicon-o-check-circle')
                        ->color(fn (DocumentSequence $record) => $record->active ? 'danger' : 'primary')->requiresConfirmation()
                        ->modalHeading(fn (DocumentSequence $record) => $record->active ? 'Desativar sequência de numeração' : 'Ativar sequência de numeração')
                        ->modalDescription(fn (DocumentSequence $record) => $record->active ? 'A sequência deixará de aceitar novas reservas. O contador e o histórico serão preservados.' : 'A sequência voltará a aceitar novas reservas após a verificação de conflitos.')
                        ->modalSubmitActionLabel(fn (DocumentSequence $record) => $record->active ? 'Desativar' : 'Ativar')
                        ->action(function (DocumentSequence $record, SaveDocumentSequence $save): void {
                            try {
                                $save->changeStatus(Filament::auth()->user(), $record, ! $record->active);
                            } catch (ValidationException) {
                                Notification::make()->danger()->title('Não foi possível alterar a situação')->body('Revise o formato e o contador antes de ativar a sequência.')->send();

                                return;
                            }
                            Notification::make()->success()->title('Situação atualizada')->send();
                        }),
                ]),
            ])->defaultSort('document_type')->loadingSkeleton()->emptyStateHeading('Nenhuma sequência de numeração cadastrada');
    }

    public static function previewNumber(DocumentSequence $record): string
    {
        $counters = app(SequenceCounters::class);
        $year = $counters->year();
        $last = $record->exists ? ($record->counters->firstWhere('period_key', NumberFormat::period($record, $year))?->last_allocated ?? 0) : 0;
        try {
            return NumberFormat::display($record, $counters->nextAfter($record, $last), $year);
        } catch (ValidationException) {
            return 'Contador esgotado';
        }
    }

    public static function getPages(): array
    {
        return ['index' => ListDocumentSequences::route('/')];
    }
}
