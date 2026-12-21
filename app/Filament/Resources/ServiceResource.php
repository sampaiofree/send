<?php

namespace App\Filament\Resources;

use App\Actions\Services\SaveService;
use App\Enums\ServiceClassification;
use App\Enums\ServiceCompatibility;
use App\Enums\ServiceExecutionMode;
use App\Filament\Resources\ServiceResource\Pages\ListServices;
use App\Filament\Support\FormErrors;
use App\Filament\Support\OptionalSection;
use App\Filament\Support\Progressive;
use App\Models\AssetType;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Services\Certificates\PressureGaugeTemplate;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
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
use Illuminate\Validation\ValidationException;

class ServiceResource extends Resource
{
    protected static ?string $model = Service::class;

    protected static ?string $slug = 'settings/services';

    protected static ?string $modelLabel = 'serviço';

    protected static ?string $pluralModelLabel = 'Catálogo de serviços';

    protected static ?string $navigationLabel = 'Catálogo de serviços';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        $documentFields = [];
        foreach (ServiceClassification::cases() as $classification) {
            $documentFields[] = Select::make('document_kinds.'.$classification->value)
                ->label($classification->getLabel())
                ->options(['certificate' => 'Certificado', 'report' => 'Laudo'])
                ->default('certificate')->required()->selectablePlaceholder(false)->live();
        }

        $named = Progressive::after('name');

        return $schema->components([
            Section::make('Identificação e atendimento')->icon('heroicon-o-wrench-screwdriver')->compact()->schema([
                TextInput::make('code')->label('Código interno')->disabled()->dehydrated(false)->visibleOn('edit')->columnSpanFull(),
                TextInput::make('name')->label('Nome')->required()->maxLength(200)->columnSpanFull(),
                Select::make('service_category_id')->tap($named)->label('Categoria')->required()->searchable()
                    ->options(fn (?Service $record) => ServiceCategory::query()
                        ->where(fn ($query) => $query->where('active', true)->orWhereKey($record?->service_category_id))
                        ->orderBy('name')->get()->mapWithKeys(fn (ServiceCategory $category) => [$category->id => $category->name.($category->active ? '' : ' (inativa)')])->all()),
                Select::make('execution_modes')->tap($named)->label('Modalidade')->options(ServiceExecutionMode::class)->required()->default('both')->selectablePlaceholder(false),
                TextInput::make('suggested_price')->tap($named)->label('Preço sugerido')->prefix('R$')->inputMode('decimal')->placeholder('0,00')
                    ->helperText('Valor de referência para negociação. Use até duas casas decimais.'),
                TextInput::make('billing_unit')->tap($named)->label('Unidade de cobrança')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Indica como o serviço é cobrado, por exemplo, por unidade ou por hora.')->default('unidade')->required()->maxLength(32),
                OptionalSection::make('Descrição comercial do serviço', 'heroicon-o-document-text', ['commercial_description'])->tap($named)->schema([
                    Textarea::make('commercial_description')->label('Descrição comercial do serviço')->hiddenLabel()->rows(3)->maxLength(10000)->columnSpanFull(),
                ]),
                Toggle::make('active')->tap($named)->label('Ativo')->default(true)->visibleOn('create'),
            ])->columns(2)->columnSpanFull(),
            Section::make('Equipamentos compatíveis')->tap($named)->icon('heroicon-o-cube')->compact()->schema([
                Toggle::make('requires_asset')->label('Exige equipamento')->default(true),
                Select::make('compatibility_mode')->label('Compatibilidade')->options(ServiceCompatibility::class)->required()
                    ->default('all')->selectablePlaceholder(false)->live()
                    ->afterStateUpdated(fn (Set $set, $state) => in_array($state, ['all', ServiceCompatibility::All], true) ? $set('asset_type_ids', []) : null),
                Select::make('asset_type_ids')->label('Tipos de equipamentos')->multiple()->searchable()->default([])
                    ->options(fn (?Service $record) => AssetType::query()
                        ->where(fn ($query) => $query->where('active', true)->orWhereIn('id', $record?->assetTypeLinks()->pluck('asset_type_id') ?? []))
                        ->orderBy('name')->get()->mapWithKeys(fn (AssetType $type) => [$type->id => $type->name.($type->active ? '' : ' (inativo)')])->all())
                    ->visible(fn (Get $get) => in_array($get('compatibility_mode'), ['specific', ServiceCompatibility::Specific], true))->required()->columnSpanFull(),
            ])->columns(2)->columnSpanFull(),
            Section::make('Documentação técnica')->tap($named)->icon('heroicon-o-document-check')->compact()->schema([
                Select::make('default_classification')->label('Classificação padrão')->options(ServiceClassification::class)
                    ->placeholder('A confirmar')->helperText('Indicação inicial. A classificação efetiva depende da confirmação e autorização técnica.')->columnSpanFull(),
                Toggle::make('requires_document')->label('Exige certificado ou laudo')->default(true)->live(),
                Toggle::make('requires_technical_approval')->label('Exige aprovação técnica')->default(true),
                Section::make('Documento esperado por classificação')
                    ->schema([
                        ...$documentFields,
                        Select::make('native_template')->label('Modelo nativo para certificado não acreditado')
                            ->options([PressureGaugeTemplate::KEY => PressureGaugeTemplate::NAME.' (Demo)'])
                            ->placeholder('Importação de PDF')->columnSpanFull()
                            ->visible(fn (Get $get) => PressureGaugeTemplate::available() && $get('document_kinds.non_accredited') === 'certificate'),
                        Select::make('native_accredited_template')->label('Modelo nativo para certificado acreditado')
                            ->options([PressureGaugeTemplate::ACCREDITED_KEY => 'Manômetro acreditado (Demo)'])
                            ->placeholder('Importação de PDF')->columnSpanFull()
                            ->visible(fn (Get $get) => PressureGaugeTemplate::available() && $get('document_kinds.accredited') === 'certificate'),
                    ])->visible(fn (Get $get) => (bool) $get('requires_document'))->columns(2)->columnSpanFull(),
            ])->columns(2)->columnSpanFull(),
        ]);
    }

    public static function save(Action $action, array $data, ?Service $record = null): Service
    {
        $data['asset_type_ids'] ??= [];
        $data['active'] ??= $record?->active ?? true;
        try {
            return app(SaveService::class)->execute(Filament::auth()->user(), $record, $data);
        } catch (ValidationException $failure) {
            $livewire = $action->getLivewire();
            throw FormErrors::forSchema($failure, $livewire->getSchema($livewire->getMountedActionSchemaName()));
        }
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->with('category')->withCount('assetTypeLinks'))
            ->columns([
                TextColumn::make('name')->weight('semibold')->label('Serviço')->searchable()->sortable()->wrap()
                    ->description(fn (Service $record) => view('filament.services.mobile-description', ['record' => $record])),
                TextColumn::make('code')->label('Código interno')->searchable()->toggleable(isToggledHiddenByDefault: true)->copyable(),
                TextColumn::make('compatibility_mode')->label('Compatibilidade')->formatStateUsing(fn (Service $record) => $record->compatibility_mode === ServiceCompatibility::All ? 'Sem restrição' : ($record->asset_type_links_count === 1 ? '1 tipo' : $record->asset_type_links_count.' tipos'))->visibleFrom('lg'),
                TextColumn::make('suggested_price')->label('Preço sugerido')->money('BRL')->placeholder('—')->visibleFrom('md')->sortable(),
                TextColumn::make('default_classification')->label('Classificação')->placeholder('A confirmar')->visibleFrom('xl'),
                TextColumn::make('active')->label('Situação')->badge()->formatStateUsing(fn ($state) => $state ? 'Ativo' : 'Inativo')->color(fn ($state) => $state ? 'success' : 'gray'),
            ])->filters([
                SelectFilter::make('service_category_id')->label('Categoria')->options(fn () => ServiceCategory::query()->orderBy('name')->pluck('name', 'id')),
                SelectFilter::make('execution_modes')->label('Modalidade')->options(ServiceExecutionMode::class),
                SelectFilter::make('active')->label('Situação')->options(['1' => 'Ativo', '0' => 'Inativo']),
            ])->recordActions([
                ActionGroup::make([
                    EditAction::make()->slideOver()->modalWidth(Width::ThreeExtraLarge)->closeModalByClickingAway(false)->unsavedChangesAlert()
                        ->mutateRecordDataUsing(function (array $data, Service $record): array {
                            $form = SaveService::formData($record);
                            $form['document_kinds'] = array_replace(array_fill_keys(array_column(ServiceClassification::cases(), 'value'), 'certificate'), $form['document_kinds']);

                            return $form + ['code' => $record->code];
                        })
                        ->using(fn (Action $action, Service $record, array $data) => self::save($action, $data, $record)),
                    Action::make('changeStatus')->authorize('update')
                        ->label(fn (Service $record) => $record->active ? 'Desativar' : 'Ativar')
                        ->icon(fn (Service $record) => $record->active ? 'heroicon-o-no-symbol' : 'heroicon-o-check-circle')
                        ->color(fn (Service $record) => $record->active ? 'danger' : 'primary')->requiresConfirmation()
                        ->modalHeading(fn (Service $record) => $record->active ? 'Desativar serviço' : 'Ativar serviço')
                        ->modalDescription(fn (Service $record) => $record->active ? 'O serviço deixará de ser oferecido para novos planejamentos. O histórico e as autorizações técnicas serão preservados.' : 'O serviço ficará disponível para novos planejamentos.')
                        ->modalSubmitActionLabel(fn (Service $record) => $record->active ? 'Desativar' : 'Ativar')
                        ->action(function (Service $record, SaveService $save): void {
                            try {
                                $save->changeStatus(Filament::auth()->user(), $record, ! $record->active);
                            } catch (ValidationException $failure) {
                                Notification::make()->danger()->title('Não foi possível alterar a situação')->body('Revise e complete o cadastro do serviço antes de ativá-lo.')->send();

                                return;
                            }
                            Notification::make()->success()->title('Situação atualizada')->send();
                        }),
                ]),
            ])->defaultSort('name')->loadingSkeleton()->emptyStateHeading('Nenhum serviço cadastrado');
    }

    public static function getPages(): array
    {
        return ['index' => ListServices::route('/')];
    }
}
