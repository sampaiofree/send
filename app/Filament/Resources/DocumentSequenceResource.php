<?php

namespace App\Filament\Resources;

use App\Actions\Numbering\SaveDocumentSequence;
use App\Enums\DocumentType;
use App\Enums\DocumentYearFormat;
use App\Filament\Resources\DocumentSequenceResource\Pages\ListDocumentSequences;
use App\Filament\Support\FormErrors;
use App\Models\DocumentSequence;
use App\Services\Numbering\NumberFormat;
use App\Services\Numbering\SequenceCounters;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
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
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

class DocumentSequenceResource extends Resource
{
    protected static ?string $model = DocumentSequence::class;

    protected static ?string $slug = 'settings/numbering';

    protected static ?string $modelLabel = 'série documental';

    protected static ?string $pluralModelLabel = 'Numeração de documentos';

    protected static ?string $navigationLabel = 'Numeração de documentos';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-hashtag';

    protected static ?string $recordTitleAttribute = 'series_key';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Série documental')->schema([
                Select::make('document_type')->label('Tipo de documento')->options(DocumentType::class)
                    ->required()->default(DocumentType::Certificate->value)->disabledOn('edit')->live(),
                TextInput::make('series_key')->label('Identificação da série')->required()->maxLength(80)
                    ->placeholder('ex.: demo-accredited')->disabledOn('edit'),
                Toggle::make('active')->label('Ativa')->default(true)->visibleOn('create'),
            ])->columns(2)->columnSpanFull(),
            Section::make('Formato do número')->schema([
                TextInput::make('prefix')->label('Prefixo')->maxLength(40)->live(debounce: 350),
                TextInput::make('suffix')->label('Sufixo')->maxLength(40)->live(debounce: 350),
                TextInput::make('padding')->label('Quantidade de dígitos')->integer()->minValue(1)->maxValue(19)->default(5)->required()->live(debounce: 350),
                Select::make('year_format')->label('Formato do ano')->options(DocumentYearFormat::class)
                    ->default('yyyy')->required()->selectablePlaceholder(false)->live(),
                Toggle::make('reset_annually')->label('Reinício anual')->default(true)->live()
                    ->helperText('O período segue o fuso horário da empresa.'),
                TextInput::make('initial_counter')->label('Contador inicial')->integer()->minValue(1)->maxValue(4294967295)
                    ->default(1)->required()->disabledOn('edit')->live(debounce: 350)
                    ->helperText(fn (?DocumentSequence $record) => $record?->exists ? 'Use Ajustar contador no catálogo para alterar.' : null),
                Placeholder::make('number_preview')->label('Prévia do próximo número')
                    ->content(fn (Get $get, ?DocumentSequence $record) => self::preview($get, $record))
                    ->helperText('A prévia não consome a sequência.')->columnSpanFull(),
            ])->columns(2)->columnSpanFull(),
        ]);
    }

    private static function preview(Get $get, ?DocumentSequence $record): string
    {
        $fields = ['document_type', 'prefix', 'suffix', 'padding', 'year_format', 'reset_annually', 'initial_counter', 'active'];
        $data = [];
        foreach ($fields as $field) {
            $data[$field] = $get($field);
        }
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
        if ($record !== null) {
            $data['document_type'] = $record->document_type->value;
            $data['series_key'] = $record->series_key;
            $data['initial_counter'] = $record->initial_counter;
            $data['active'] = $record->active;
        }
        try {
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
            ->columns([
                TextColumn::make('series_key')->label('Série')->searchable()->sortable()->wrap()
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
                    EditAction::make()->label('Configurar')->slideOver()->modalWidth(Width::TwoExtraLarge)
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
                        ->modalHeading(fn (DocumentSequence $record) => $record->active ? 'Desativar série documental' : 'Ativar série documental')
                        ->modalDescription(fn (DocumentSequence $record) => $record->active ? 'A série deixará de aceitar novas reservas. O contador e o histórico serão preservados.' : 'A série voltará a aceitar novas reservas após a verificação de conflitos.')
                        ->modalSubmitActionLabel(fn (DocumentSequence $record) => $record->active ? 'Desativar' : 'Ativar')
                        ->action(function (DocumentSequence $record, SaveDocumentSequence $save): void {
                            try {
                                $save->changeStatus(Filament::auth()->user(), $record, ! $record->active);
                            } catch (ValidationException) {
                                Notification::make()->danger()->title('Não foi possível alterar a situação')->body('Revise o formato e o contador antes de ativar a série.')->send();

                                return;
                            }
                            Notification::make()->success()->title('Situação atualizada')->send();
                        }),
                ]),
            ])->defaultSort('series_key')->loadingSkeleton()->emptyStateHeading('Nenhuma série documental cadastrada');
    }

    private static function previewNumber(DocumentSequence $record): string
    {
        $counters = app(SequenceCounters::class);
        $year = $counters->year();
        $last = $record->counters->firstWhere('period_key', NumberFormat::period($record, $year))?->last_allocated ?? 0;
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
