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
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class AssetTypeResource extends Resource
{
    protected static ?string $model = AssetType::class;

    protected static ?string $slug = 'settings/asset-types';

    protected static ?string $modelLabel = 'tipo de equipamento';

    protected static ?string $pluralModelLabel = 'Tipos de Equipamentos e Instrumentos';

    protected static ?string $navigationLabel = 'Tipos de Equipamentos e Instrumentos';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?string $recordTitleAttribute = 'name';

    public static function identificationFields(bool $quick = false): array
    {
        return [
            TextInput::make('name')->tap(CatalogFields::watch(...))->label('Nome do tipo de equipamento')->placeholder('Manômetro')->required()->maxLength(160),
            ...CatalogFields::review(AssetType::class, $quick),
            ...($quick ? [] : [Toggle::make('active')->label('Ativo')->default(true)]),
            Textarea::make('description')->live(onBlur: true)->tap(Progressive::after('name'))->label('Descrição')->rows(2)->maxLength(10000)->columnSpanFull(),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        $numeric = fn (Get $get) => in_array($get('type'), ['integer', 'decimal'], true);

        return $schema->components([
            Section::make('Identificação')->compact()->icon('heroicon-o-cube')->schema(self::identificationFields())->columns(2)->columnSpanFull(),
            Section::make('Campos técnicos')->tap(Progressive::after('name'))->compact()->icon('heroicon-o-adjustments-horizontal')->schema([
                CheckboxList::make('request_attributes')->label('Dados básicos na solicitação')
                    ->options(AssetTypeVersion::REQUEST_ATTRIBUTES)->columns(2)
                    ->helperText('Selecione os dados do cadastro que deseja consultar no primeiro contato. Todos os campos são opcionais na solicitação.'),
                Repeater::make('fields')->label('Campos')->hiddenLabel()->defaultItems(0)->addActionLabel('Adicionar campo')
                    ->schema([
                        Hidden::make('key'),
                        TextInput::make('label')->label('Nome do campo')->placeholder('Faixa de medição')->required()->maxLength(160)->live(onBlur: true),
                        Select::make('type')->label('Tipo de campo')->options(collect(SpecificationType::cases())->mapWithKeys(fn (SpecificationType $type) => [$type->value => $type->getLabel()])->all())->default('string')->required()->live(),
                        TextInput::make('unit')->label('Unidade de medida')->maxLength(80)->visible($numeric),
                        Toggle::make('required')->tap(Progressive::after('type'))->label('Obrigatório na conferência e aprovação')->default(false),
                        Toggle::make('show_in_customer_request')->tap(Progressive::after('type'))->label('Exibir na solicitação')->default(false),
                        TextInput::make('min')->label('Valor mínimo')->visible($numeric),
                        TextInput::make('max')->label('Valor máximo')->visible($numeric),
                        TextInput::make('max_length')->label('Limite de caracteres')->integer()->minValue(1)->maxValue(10000)->visible(fn (Get $get) => $get('type') === 'string'),
                        Repeater::make('options')->label('Opções permitidas')->simple(TextInput::make('option')->label('Opção')->required()->maxLength(160))
                            ->defaultItems(0)->addActionLabel('Adicionar opção')->visible(fn (Get $get) => $get('type') === 'select')->columnSpanFull(),
                    ])->columns(2)->collapsible()->reorderableWithButtons()->itemLabel(fn (array $state) => implode(' · ', array_filter([
                        $state['label'] ?? 'Novo campo',
                        SpecificationType::tryFrom($state['type'] ?? '')?->getLabel(),
                        ($state['required'] ?? false) ? 'Obrigatório na conferência' : null,
                    ])))
                    ->maxItems(100),
            ])->columnSpanFull()->headerActions([
                Action::make('preview')->label('Prévia do formulário')->icon('heroicon-o-eye')
                    ->modalHeading('Prévia dos campos técnicos')->modalWidth('lg')->modalSubmitAction(false)->modalCancelActionLabel('Fechar')
                    ->schema(fn (Get $get) => self::previewFields($get('fields') ?? [], $get('request_attributes') ?? [])),
            ]),
            Textarea::make('change_reason')->label('Motivo da alteração')->maxLength(10000)->rows(2)->columnSpanFull(),
        ]);
    }

    public static function previewFields(array $fields, array $attributes = []): array
    {
        $components = [];
        foreach (array_intersect_key(AssetTypeVersion::REQUEST_ATTRIBUTES, array_flip($attributes)) as $key => $label) {
            $components[] = TextInput::make('preview_'.$key)->label($label)->hint('Na solicitação');
        }
        foreach (array_values($fields) as $index => $field) {
            $name = 'preview_'.$index;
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
            $components[] = $component->label(($field['label'] ?? null) ?: 'Novo campo')->hint(($field['show_in_customer_request'] ?? false) ? 'Na solicitação' : null)
                ->helperText(($field['required'] ?? false) ? 'Obrigatório na conferência e aprovação' : null);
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
