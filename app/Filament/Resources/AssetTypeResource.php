<?php

namespace App\Filament\Resources;

use App\Enums\SpecificationType;
use App\Filament\Resources\AssetTypeResource\Pages\CreateAssetType;
use App\Filament\Resources\AssetTypeResource\Pages\EditAssetType;
use App\Filament\Resources\AssetTypeResource\Pages\ListAssetTypes;
use App\Filament\Support\CatalogFields;
use App\Filament\Support\Progressive;
use App\Models\AssetType;
use App\Models\AssetTypeVersion;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;

class AssetTypeResource extends Resource
{
    protected static ?string $model = AssetType::class;

    protected static ?string $slug = 'settings/asset-types';

    protected static ?string $modelLabel = 'tipo de equipamento';

    protected static ?string $pluralModelLabel = 'Tipos de Equipamentos e Instrumentos';

    protected static ?string $navigationLabel = 'Tipos de Equipamentos e Instrumentos';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?string $recordTitleAttribute = 'name';

    private static function identificationFields(bool $quick, bool $editing): array
    {
        $active = Toggle::make('active')->label('Ativo')->default(true);

        return [
            TextInput::make('name')->tap(CatalogFields::watch(...))->label('Nome do tipo de equipamento')->placeholder('Manômetro')->required()->maxLength(160)
                ->when($editing, fn (TextInput $field) => $field->columnSpan(['md' => 3])),
            ...($editing ? [$active->extraFieldWrapperAttributes(['class' => 'send-type-active'])] : []),
            ...CatalogFields::review(AssetType::class, $quick),
            ...($quick || $editing ? [] : [$active]),
            Textarea::make('description')->live(onBlur: true)->tap(Progressive::after('name'))->label('Descrição')->rows(2)->maxLength(10000)->columnSpanFull(),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return self::assetTypeForm($schema);
    }

    public static function assetTypeForm(Schema $schema, bool $quick = false): Schema
    {
        $editing = ! $quick && $schema->getLivewire() instanceof EditAssetType;
        $numeric = fn (Get $get) => in_array($get('type'), ['integer', 'decimal', 'range'], true);
        $reason = Textarea::make('change_reason')->label('Motivo da alteração')->maxLength(10000)->rows(2)->columnSpanFull();

        return $schema->components([
            Section::make('Identificação')->compact()->icon('heroicon-o-cube')->schema(self::identificationFields($quick, $editing))
                ->columns($editing ? ['md' => 4] : ($quick ? 1 : 2))->columnSpanFull()
                ->when($editing, fn (Section $section) => $section->extraAttributes(['class' => 'send-type-identification'])
                    ->afterHeader([Text::make(fn (EditAssetType $livewire) => 'Versão atual · '.$livewire->versionNumber)
                        ->badge()->color('gray')->visible(fn (EditAssetType $livewire) => $livewire->versionNumber !== null)])),
            Section::make($quick ? 'Campos técnicos (opcional)' : 'Campos técnicos')->tap(Progressive::after('name'))->compact()->icon('heroicon-o-adjustments-horizontal')->schema([
                Repeater::make('fields')->label('Campos')->hiddenLabel()->defaultItems(0)->addActionLabel('Adicionar campo')
                    ->when($editing, fn (Repeater $fields) => $fields->truncateItemLabel(false)
                        ->addAction(fn (Action $action) => $action->icon('heroicon-m-plus'))
                        ->expandAction(fn (Action $action) => $action->extraAttributes(['aria-expanded' => 'false']))
                        ->collapseAction(fn (Action $action) => $action->extraAttributes(['aria-expanded' => 'true'])))
                    ->schema([
                        Hidden::make('key'),
                        TextInput::make('label')->label('Nome do campo')->placeholder('Faixa de medição')->required()->maxLength(160)->live(onBlur: true),
                        Select::make('type')->label('Tipo de campo')->options(collect(SpecificationType::cases())->mapWithKeys(fn (SpecificationType $type) => [$type->value => $type->getLabel()])->all())->default('string')->required()->live(),
                        Grid::make($editing ? ['default' => 2, 'md' => 3] : 3)->visible($numeric)->columnSpanFull()->schema([
                            TextInput::make('unit')->label('Unidade de medida')->maxLength(80)->live(onBlur: true)
                                ->when($editing, fn (TextInput $field) => $field->columnSpan(['default' => 2, 'md' => 1])),
                            TextInput::make('min')->label('Valor mínimo'),
                            TextInput::make('max')->label('Valor máximo'),
                            Text::make('Mínimo e máximo são limites opcionais. Informe a faixa de cada equipamento no cadastro ou na solicitação.')
                                ->visible(fn (Get $get) => $get('type') === SpecificationType::Range->value)->size('sm')->columnSpanFull(),
                        ]),
                        TextInput::make('max_length')->label('Limite de caracteres')->integer()->minValue(1)->maxValue(10000)->visible(fn (Get $get) => $get('type') === 'string')->columnSpanFull(),
                        Repeater::make('options')->label('Opções permitidas')->simple(TextInput::make('option')->label('Opção')->required()->maxLength(160))
                            ->defaultItems(0)->addActionLabel('Adicionar opção')->visible(fn (Get $get) => $get('type') === 'select')->columnSpanFull(),
                        Toggle::make('required')->tap(Progressive::after('type'))->label('Obrigatório na conferência e aprovação')->default(false)->live()->columnSpanFull(),
                    ])->columns($editing ? ['md' => 2] : 2)->reorderableWithButtons()
                    ->collapsed(fn (Schema $item) => filled($item->getRawState()['key'] ?? null))
                    ->extraAttributes([
                        'class' => 'send-type-fields',
                        'x-on:invalid.capture' => "\$event.target.dispatchEvent(new CustomEvent('expand', { bubbles: true }))",
                        'x-on:form-validation-error.window' => "\$nextTick(() => \$el.querySelectorAll('[data-validation-error]').forEach(error => error.dispatchEvent(new CustomEvent('expand', { bubbles: true }))))",
                    ])
                    ->itemLabel(function (array $state) use ($editing): string|Htmlable {
                        $type = SpecificationType::tryFrom($state['type'] ?? '');
                        $name = filled($state['label'] ?? null) ? $state['label'] : 'Novo campo';
                        $unit = in_array($type, [SpecificationType::Integer, SpecificationType::Decimal, SpecificationType::Range], true) ? ($state['unit'] ?? null) : null;
                        $required = ($state['required'] ?? false) ? 'Obrigatório na conferência' : null;

                        return $editing
                            ? view('filament.asset-types.field-summary', compact('name', 'type', 'unit', 'required'))
                            : implode(' · ', array_filter([$name, $type?->getLabel(), $unit, $required], filled(...)));
                    })
                    ->maxItems(100),
            ])->columnSpanFull()
                ->when($editing, fn (Section $section) => $section->extraAttributes(['class' => 'send-type-editor'], merge: true)
                    ->afterHeader(fn (Section $component) => [
                        Text::make(fn (Get $get) => (string) count($get('fields') ?? []))->extraAttributes([
                            'data-technical-field-count' => true,
                            'aria-live' => 'polite',
                            'x-text' => 'Object.keys($wire.data.fields ?? {}).length',
                        ]),
                        ...$component->getHeaderActions(),
                    ]))
                ->headerActions($quick ? [] : [
                    Action::make('preview')->label('Prévia do formulário')->icon('heroicon-o-eye')
                        ->when($editing, fn (Action $action) => $action->color('gray'))
                        ->modalHeading('Prévia dos campos técnicos')->modalWidth('lg')->modalSubmitAction(false)->modalCancelActionLabel('Fechar')
                        ->schema(fn (Get $get) => self::previewFields($get('fields') ?? [])),
                ]),
            ...($quick ? [] : [
                $editing
                    ? Section::make('Motivo da alteração (opcional)')->compact()->icon('heroicon-o-document-text')->columnSpanFull()
                        ->description('Somente alterações nos campos técnicos geram uma nova versão. Se informado, o motivo fica registrado nessa versão.')
                        ->schema([$reason->hiddenLabel()])
                    : $reason,
            ]),
        ]);
    }

    public static function previewFields(array $fields): array
    {
        if (! $fields) {
            return [Text::make('Nenhum campo técnico configurado para este tipo.')];
        }

        $components = [];
        foreach (array_values($fields) as $index => $field) {
            $name = 'preview_'.$index;
            $label = AssetTypeVersion::requestTechnicalLabel(($field['label'] ?? null) ?: 'Novo campo');
            $help = ($field['required'] ?? false) ? 'Obrigatório na conferência e aprovação' : null;
            if (($field['type'] ?? null) === SpecificationType::Range->value) {
                $components[] = AssetResource::numericRange($name, ['label' => $label] + $field, $help);

                continue;
            }
            $component = match ($field['type'] ?? 'string') {
                'date' => DatePicker::make($name),
                'integer' => TextInput::make($name)->inputMode('numeric')->suffix($field['unit'] ?? null),
                'decimal' => TextInput::make($name)->inputMode('decimal')->suffix($field['unit'] ?? null),
                'boolean' => Select::make($name)->options(['1' => 'Sim', '0' => 'Não']),
                'select' => Select::make($name)->options(self::previewOptions($field['options'] ?? [])),
                default => TextInput::make($name)->maxLength((int) ($field['max_length'] ?? 10000)),
            };
            if (in_array($field['type'] ?? null, ['integer', 'decimal'], true)) {
                $limits = [];
                if (filled($field['min'] ?? null)) {
                    $limits[] = 'Mínimo: '.$field['min'];
                }
                if (filled($field['max'] ?? null)) {
                    $limits[] = 'Máximo: '.$field['max'];
                }
                $component->belowContent(implode(' · ', $limits));
            }
            $components[] = $component->label($label)->helperText($help);
        }

        return $components;
    }

    private static function previewOptions(array $options): array
    {
        // A simple repeater stores nested items before dehydration.
        $values = collect($options)->map(fn ($item) => is_array($item) ? ($item['option'] ?? null) : $item)
            ->filter(fn ($value) => is_string($value) && $value !== '');

        return $values->mapWithKeys(fn (string $value) => [$value => $value])->all();
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->with('currentVersion'))
            ->columns([
                TextColumn::make('name')->weight('semibold')->label('Tipo')->searchable()->sortable()->wrap()->description(fn (AssetType $record) => 'Versão '.$record->currentVersion?->version_no.($record->description ? ' · '.$record->description : '')),
                TextColumn::make('active')->label('Situação')->badge()->formatStateUsing(fn ($state) => $state ? 'Ativo' : 'Inativo')->color(fn ($state) => $state ? 'success' : 'gray'),
            ])->filters([SelectFilter::make('active')->label('Situação')->options(['1' => 'Ativo', '0' => 'Inativo'])])
            ->recordActions([EditAction::make()->label('Configurar')->iconButton()->tooltip('Configurar')])->defaultSort('name')->loadingSkeleton()
            ->emptyStateHeading('Nenhum tipo cadastrado');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAssetTypes::route('/'),
            'create' => CreateAssetType::route('/create'),
            'edit' => EditAssetType::route('/{record}/edit'),
        ];
    }
}
