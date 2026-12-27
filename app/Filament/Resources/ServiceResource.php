<?php

namespace App\Filament\Resources;

use App\Actions\Registrations\CatalogRegistration;
use App\Actions\Registrations\RegistrationContext;
use App\Actions\Services\SaveService;
use App\Enums\ServiceBillingUnit;
use App\Enums\ServiceClassification;
use App\Enums\ServiceCompatibility;
use App\Enums\ServiceExecutionMode;
use App\Filament\Resources\ServiceResource\Pages\ListServices;
use App\Filament\Support\CatalogFields;
use App\Filament\Support\FormErrors;
use App\Filament\Support\Progressive;
use App\Filament\Support\RegistrationActions;
use App\Models\AssetType;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceClassificationPrice;
use App\Services\Certificates\PressureGaugeTemplate;
use App\Services\Interventions\NextIntervention;
use App\Services\Proposals\ProposalTotals;
use App\Services\Tenancy\TenantContext;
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
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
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
        return self::serviceForm($schema);
    }

    public static function serviceForm(Schema $schema, ?RegistrationContext $origin = null, ?int $itemTypeId = null): Schema
    {
        $record = $schema->getRecord();
        $registrations = new RegistrationActions(new CatalogRegistration(Service::class, $record instanceof Service ? $record->id : null, $origin));
        $documentFields = [];
        $priceFields = [];
        foreach (ServiceClassification::cases() as $classification) {
            $priceFields[] = TextInput::make('prices.'.$classification->value)
                ->label($classification->getLabel())->prefix('R$')->inputMode('decimal')->placeholder('Sem preço');
            $documentFields[] = Select::make('document_kinds.'.$classification->value)
                ->label($classification->getLabel())
                ->options(['certificate' => 'Certificado', 'report' => 'Laudo'])
                ->default('certificate')->required()->selectablePlaceholder(false)->live();
        }

        $named = Progressive::after('name');
        $initialCompatibility = $itemTypeId ? ServiceCompatibility::Specific : ServiceCompatibility::All;
        $optionalEquipment = fn (Get $get) => ! $get('requires_asset');
        $registerType = $registrations->assetType(select: function (Select $component, AssetType $type) use ($itemTypeId): void {
            $set = $component->makeSetUtility();
            $set('compatibility_mode', ServiceCompatibility::Specific->value);
            $set('asset_type_ids', $itemTypeId && $itemTypeId !== $type->id ? [$itemTypeId, $type->id] : [$type->id]);
        })->visible(fn (Get $get) => $get->enum('compatibility_mode', ServiceCompatibility::class, isNullable: true) === ServiceCompatibility::All)
            ->modalDescription('Ao selecionar o tipo, a compatibilidade mudará para “Tipos específicos”. O tipo ficará no catálogo mesmo se você descartar o serviço.');

        return $schema->components([
            Section::make('Identificação e atendimento')->icon('heroicon-o-wrench-screwdriver')->compact()->schema([
                TextInput::make('name')->tap(CatalogFields::watch(...))->label('Nome')->required()->maxLength(200)->columnSpanFull(),
                ...CatalogFields::review(Service::class, $origin !== null, canReuse: fn (Service $service) => ! $itemTypeId || $service->acceptsAssetType($itemTypeId)),
                Select::make('service_category_id')->tap(CatalogFields::searchable(...))->tap($named)->label('Categoria')->required()->live()
                    ->belowContent($registrations->serviceCategory())
                    ->options(fn (?Service $record) => ServiceCategory::query()
                        ->where(fn ($query) => $query->where('active', true)->orWhereKey($record?->service_category_id))
                        ->orderBy('name')->get()->mapWithKeys(fn (ServiceCategory $category) => [$category->id => $category->name.($category->active ? '' : ' (inativa)')])->all()),
                Select::make('execution_modes')->tap($named)->label('Modalidade')->options(ServiceExecutionMode::class)->required()->default('both')->selectablePlaceholder(false)->live()
                    ->helperText('Se escolher apenas Externo ou Laboratório, a modalidade ficará fixa nos itens.'),
                Textarea::make('commercial_description')->tap($named)->label('Descrição comercial (opcional)')
                    ->rows(2)->autosize()->maxLength(10000)->columnSpanFull()
                    ->helperText('Este texto será sugerido na proposta. Se deixar em branco, será usado o nome do serviço.'),
                Toggle::make('active')->tap($named)->label('Ativo')->default(true)->visibleOn('create')->hidden($origin !== null),
            ])->columns(2)->columnSpanFull(),
            Section::make('Equipamentos compatíveis')->tap($named)->icon('heroicon-o-cube')->compact()->schema([
                Select::make('compatibility_mode')->label('Compatibilidade')->options(ServiceCompatibility::class)->required()
                    ->default($initialCompatibility->value)->selectablePlaceholder(false)->live()->columnSpanFull()
                    ->belowContent([
                        $registerType,
                        Text::make(fn (Get $get) => $get->enum('', ServiceCompatibility::class, isNullable: true)?->guidance()),
                    ])
                    ->afterStateUpdated(function (Set $set, $state) use ($itemTypeId) {
                        if (! in_array($state, ['specific', ServiceCompatibility::Specific], true)) {
                            $set('asset_type_ids', []);
                        } elseif ($itemTypeId) {
                            $set('asset_type_ids', [$itemTypeId]);
                        }
                    }),
                Select::make('asset_type_ids')->tap(CatalogFields::searchable(...))->label('Tipos de equipamentos')->multiple()->default($itemTypeId ? [$itemTypeId] : [])->live()
                    ->rule(fn () => $itemTypeId ? 'contains:'.$itemTypeId : null)
                    ->validationMessages(['contains' => 'Inclua o tipo de equipamento selecionado no item.'])
                    ->belowContent($registrations->assetType())
                    ->options(fn (?Service $record) => AssetType::query()
                        ->where(fn ($query) => $query->where('active', true)->orWhereIn('id', $record?->assetTypeLinks()->pluck('asset_type_id') ?? []))
                        ->orderBy('name')->get()->mapWithKeys(fn (AssetType $type) => [$type->id => $type->name.($type->active ? '' : ' (inativo)')])->all())
                    ->visible(fn (Get $get) => in_array($get('compatibility_mode'), ['specific', ServiceCompatibility::Specific], true))->required()->columnSpanFull(),
                Toggle::make('requires_asset')->label('Exigir identificação do equipamento na execução')->default(true)->live()->columnSpanFull()
                    ->helperText('Desative para serviços que podem ser realizados sem equipamento, como consultoria. Se a OS indicar um tipo ou equipamento, a identificação será obrigatória.'),
            ])->columns(2)->columnSpanFull(),
            Section::make('Preços sugeridos por classificação')->tap($named)->icon('heroicon-o-banknotes')->compact()
                ->description(fn (?Service $record) => $record?->legacy_price_pending
                    ? 'Preço anterior de '.ProposalTotals::format($record->suggested_price).' sem classificação. Informe o valor na classificação correspondente para concluir a revisão.'
                    : 'Deixe em branco se não houver preço sugerido. Informe R$ 0,00 para sugerir um serviço gratuito.')
                ->schema([
                    Select::make('default_classification')->label('Classificação padrão')->options(ServiceClassification::class)
                        ->placeholder('A confirmar')->helperText('Se o serviço ficar sem padrão, o comercial deverá escolher a classificação ao salvar o item da proposta.'),
                    Select::make('billing_unit')->label('Unidade de cobrança')->enum(ServiceBillingUnit::class)->options(fn (Get $get) => $optionalEquipment($get)
                        ? [ServiceBillingUnit::Unit->value => 'Unidade (por serviço)'] + collect(ServiceBillingUnit::cases())->mapWithKeys(fn ($unit) => [$unit->value => $unit->getLabel()])->all()
                        : ServiceBillingUnit::class)
                        ->default(ServiceBillingUnit::Unit->value)->required()->selectablePlaceholder(false)
                        ->helperText('A mesma unidade vale para todos os preços.'),
                    Grid::make(3)->schema($priceFields)->columnSpanFull(),
                ])->columns(2)->columnSpanFull(),
            Section::make('Periodicidade e próxima intervenção')->tap($named)->hidden($optionalEquipment)->icon('heroicon-o-calendar-days')->compact()
                ->description('O prazo é contado a partir da realização do serviço em cada equipamento, com ou sem certificado. O técnico pode ajustar a data na execução.')
                ->schema([
                    Toggle::make('has_recurrence')->label('Possui periodicidade')->default(false)->live(),
                    Grid::make(4)->visible(fn (Get $get) => (bool) $get('has_recurrence'))->schema([
                        TextInput::make('recurrence_value')->label('Período')->integer()->minValue(1)->maxValue(9999)->required(),
                        Select::make('recurrence_unit')->label('Unidade')->options(NextIntervention::UNITS)->required(),
                        Select::make('recurrence_source')->label('Origem do prazo')->options(NextIntervention::SOURCES)->required()->columnSpan(['lg' => 2]),
                    ]),
                ])->columnSpanFull(),
            Section::make('Documentação técnica')->tap($named)->icon('heroicon-o-document-check')->compact()->schema([
                Toggle::make('requires_document')->label('Exige certificado ou laudo')->default(true)->live(),
                Toggle::make('requires_technical_approval')->label('Exige aprovação técnica')->default(true)
                    ->helperText(fn (Get $get) => $get('requires_document') ? 'Obrigatória quando alguma classificação exige certificado.' : null),
                Section::make('Documento esperado por classificação')
                    ->description('Para usar um modelo nativo, exija a identificação na execução e selecione um único tipo de equipamento.')
                    ->schema([
                        ...$documentFields,
                        Select::make('native_template')->label('Modelo nativo para certificado não acreditado')
                            ->options([PressureGaugeTemplate::KEY => PressureGaugeTemplate::NAME])
                            ->placeholder('Importação de PDF')->columnSpanFull()
                            ->visible(fn (Get $get) => $get('document_kinds.non_accredited') === 'certificate'),
                        Select::make('native_accredited_template')->label('Modelo nativo para certificado acreditado')
                            ->options([PressureGaugeTemplate::ACCREDITED_KEY => 'Manômetro acreditado'])
                            ->placeholder('Importação de PDF')->columnSpanFull()
                            ->visible(fn (Get $get) => $get('document_kinds.accredited') === 'certificate'),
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
        return $table->modifyQueryUsing(fn ($query) => $query->with('category')->withCount('assetTypeLinks')->addSelect([
            'default_price' => ServiceClassificationPrice::query()->select('suggested_price')
                ->whereColumn('service_id', 'services.id')->whereColumn('classification', 'services.default_classification'),
        ]))
            ->columns([
                TextColumn::make('name')->weight('semibold')->label('Serviço')->searchable()->sortable()->wrap()
                    ->description(fn (Service $record) => view('filament.services.mobile-description', ['record' => $record])),
                TextColumn::make('code')->label('Código interno')->searchable()->toggleable(isToggledHiddenByDefault: true)->copyable(),
                TextColumn::make('compatibility_mode')->label('Compatibilidade')->formatStateUsing(fn (Service $record) => $record->equipmentCompatibility() !== ServiceCompatibility::Specific ? $record->equipmentCompatibility()->getLabel() : ($record->asset_type_links_count === 1 ? '1 tipo' : $record->asset_type_links_count.' tipos'))->visibleFrom('lg'),
                TextColumn::make('default_price')->label('Preço do padrão')->formatStateUsing(fn (string $state) => ProposalTotals::format($state))
                    ->description(fn (Service $record) => $record->default_classification?->getLabel() ?? 'A confirmar')
                    ->placeholder('—')->visibleFrom('md')->sortable(),
                TextColumn::make('active')->label('Situação')->badge()->formatStateUsing(fn ($state) => $state ? 'Ativo' : 'Inativo')->color(fn ($state) => $state ? 'success' : 'gray'),
            ])->filters([
                SelectFilter::make('service_category_id')->label('Categoria')->options(fn () => ServiceCategory::query()->orderBy('name')->pluck('name', 'id')),
                SelectFilter::make('execution_modes')->label('Modalidade')->options(ServiceExecutionMode::class),
                SelectFilter::make('active')->label('Situação')->options(['1' => 'Ativo', '0' => 'Inativo']),
                Filter::make('legacy_price_pending')->label('Preço anterior pendente de classificação')->query(fn ($query) => $query->where('legacy_price_pending', true)),
            ])->recordActions([
                ActionGroup::make([
                    EditAction::make()->slideOver()->modalWidth(Width::ThreeExtraLarge)->closeModalByClickingAway(false)->unsavedChangesAlert()
                        ->mutateRecordDataUsing(function (array $data, Service $record): array {
                            $form = SaveService::formData($record);
                            $form['has_recurrence'] = $record->recurrence_value !== null;
                            $form['document_kinds'] = array_replace(array_fill_keys(array_column(ServiceClassification::cases(), 'value'), 'certificate'), $form['document_kinds']);

                            return $form;
                        })
                        ->using(fn (Action $action, Service $record, array $data) => self::save($action, $data, $record)),
                    Action::make('changeStatus')->authorize('update')
                        ->label(fn (Service $record) => $record->active ? 'Desativar' : 'Ativar')
                        ->icon(fn (Service $record) => $record->active ? 'heroicon-o-no-symbol' : 'heroicon-o-check-circle')
                        ->color(fn (Service $record) => $record->active ? 'danger' : 'primary')->requiresConfirmation()
                        ->modalHeading(fn (Service $record) => $record->active ? 'Desativar serviço' : 'Ativar serviço')
                        ->modalDescription(fn (Service $record) => match (true) {
                            ! $record->active => 'O serviço ficará disponível para novos planejamentos.',
                            app(TenantContext::class)->tenant()->usesProfileCertificateApproval() => 'O serviço deixará de ser oferecido para novos planejamentos. O histórico será preservado.',
                            default => 'O serviço deixará de ser oferecido para novos planejamentos. O histórico e as autorizações técnicas serão preservados.',
                        })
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
