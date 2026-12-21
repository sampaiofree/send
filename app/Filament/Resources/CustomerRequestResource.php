<?php

namespace App\Filament\Resources;

use App\Actions\CustomerRequests\RequestRegistration;
use App\Enums\CustomerRequestStatus;
use App\Enums\ServiceExecutionMode;
use App\Filament\Resources\CustomerRequestResource\EquipmentOptions;
use App\Filament\Resources\CustomerRequestResource\Pages;
use App\Filament\Support\EditableItems;
use App\Filament\Support\OptionalSection;
use App\Filament\Support\Progressive;
use App\Filament\Support\RegistrationActions;
use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\Service;
use App\Models\TenantMembership;
use App\Services\Proposals\ProposalTotals;
use App\Services\Tenancy\TenantContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class CustomerRequestResource extends Resource
{
    protected static ?string $model = CustomerRequest::class;

    protected static ?string $modelLabel = 'solicitação';

    protected static ?string $pluralModelLabel = 'Solicitações';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox';

    public static function getEditAuthorizationResponse(Model $record): Response
    {
        return $record->status === CustomerRequestStatus::AwaitingProposal
            ? Gate::inspect('convert', $record)
            : parent::getEditAuthorizationResponse($record);
    }

    public static function form(Schema $schema): Schema
    {
        $record = $schema->getRecord();
        $options = new RegistrationActions(new RequestRegistration($record));
        $equipment = new EquipmentOptions($record);
        $select = fn (Select $component, $livewire, $old, $state) => $livewire->selectEquipment($component, $old, $state);
        $fields = fn (Get $get, $livewire) => $equipment->fields($livewire, $get('asset_type_version_id'));
        $context = app(TenantContext::class);
        $pricing = $record?->status === CustomerRequestStatus::AwaitingProposal;
        $commercial = Gate::allows('create', Proposal::class);
        $generate = $commercial && Gate::allows('generateProposal', CustomerRequest::class);
        $services = Service::query()->where('active', true)->orderBy('name')
            ->get($generate ? ['id', 'name', 'execution_modes', 'requires_asset'] : ['id', 'name'])->keyBy('id');
        $needsProposalType = fn (Get $get) => $pricing && ! $get('asset_id') && ! $get('asset_type_id') && $services->get($get('service_id'))?->requires_asset;
        $suggestion = fn (Get $get) => $services->has($get('service_id')) ? $options->suggestedPrice($get, $record?->id, 'id') : null;

        return $schema->components([
            Section::make('Atendimento')->disabled($pricing)->icon('heroicon-o-user-circle')->compact()->description('Registrado por '.($record?->attendant->user->name ?? $context->actor()->name).' · '.($record?->created_at ?? now())->timezone($context->tenant()->timezone)->format('d/m/Y'))->columns(2)->columnSpanFull()->schema([
                Select::make('customer_id')->label('Cliente')->options(fn () => $options->customers())->searchable()->required()->live()
                    ->columnSpanFull()->disabled($record !== null)->dehydrated()->belowContent($options->customer()->visible(! $record))
                    ->afterStateUpdated($select),
                OptionalSection::make('Contato, local, prazo e observações', 'heroicon-o-calendar-days',
                    ['customer_contact_id', 'customer_location_id', 'desired_date', 'notes'])->tap(Progressive::after('customer_id'))->columns(2)->schema([
                        Select::make('customer_contact_id')->label('Solicitante')->searchable()->disabled(fn (Get $get) => ! $get('customer_id'))
                            ->options(fn (Get $get) => $options->contacts($get('customer_id')))->belowContent($options->contact()->hidden($pricing)),
                        Select::make('customer_location_id')->label('Unidade ou instalação')->searchable()->disabled(fn (Get $get) => ! $get('customer_id'))
                            ->options(fn (Get $get) => $options->locations($get('customer_id')))->belowContent($options->location()->hidden($pricing)),
                        DatePicker::make('desired_date')->label('Data desejada pelo cliente'),
                        Textarea::make('notes')->label('Observações gerais')->rows(2)->maxLength(10000)->columnSpanFull(),
                    ]),
            ]),
            Section::make()->tap(Progressive::after('customer_id'))->compact()->columnSpanFull()->schema([
                EditableItems::make('items')->label('Itens solicitados')->maxItems(100)->addable(! $pricing)->deletable(! $pricing)
                    ->extraAttributes(['class' => $commercial ? 'send-request-items has-prices' : 'send-request-items'])
                    ->viewData([
                        'description' => $pricing ? 'Confira o serviço e o valor unitário de cada item antes de gerar a proposta.' : 'Se não souber o serviço, descreva o que o cliente relatou.',
                        'columns' => [
                            'description' => 'O que o cliente pediu?', 'asset_id' => 'Equipamento', 'quantity' => 'Qtd.', 'service_id' => 'Serviço',
                            ...($commercial ? ['suggested_price' => 'Preço sugerido', 'negotiated_price' => 'Valor negociado', 'line_total' => 'Valor total'] : []),
                            'notes' => 'Observação',
                        ],
                        'requiredColumns' => ['description', 'quantity'],
                        'detailKeys' => ['planned_mode', 'proposal_asset_type_id', 'asset_type_id', 'equipment_data', 'measurement_range', 'tag', 'execution_location', 'calibration_points'],
                    ])
                    ->schema([
                        Hidden::make('id'),
                        Hidden::make('asset_type_version_id'),
                        Textarea::make('description')->disabled($pricing)->label('O que o cliente pediu?')->placeholder('Descreva o pedido')->required(fn (Get $get) => blank($get('service_id')))->rows(1)->autosize()->maxLength(10000),
                        Select::make('asset_id')->label('Equipamento do cliente')->searchable()->live()->placeholder('Selecionar')
                            ->disabled(fn (Get $get) => $pricing || ! $get('../../customer_id'))
                            ->searchPrompt('Busque pelo código, nome, TAG ou número de série')
                            ->getSearchResultsUsing(fn (Get $get, string $search) => $equipment->search($get('../../customer_id'), $search))
                            ->getOptionLabelUsing(fn ($livewire, $value) => $equipment->selected($livewire, $value))
                            ->suffixAction($options->asset('../../customer_id', null, 'asset_type_id')->hidden($pricing)->iconButton()->tooltip('Cadastrar novo equipamento'))
                            ->afterStateUpdated($select),
                        TextInput::make('quantity')->label('Quantidade')->required()->default('1')->inputMode('decimal')->live(debounce: 350, condition: $commercial)
                            ->formatStateUsing(fn ($state) => str_contains((string) $state, '.') ? rtrim(rtrim($state, '0'), '.') : $state)
                            ->disabled(fn (Get $get) => $pricing || filled($get('asset_id')))->dehydrated()->dehydrateStateUsing(fn ($state) => str_replace(',', '.', (string) $state)),
                        Select::make('service_id')->label('Serviço')->placeholder('Selecionar')->options($services->pluck('name', 'id'))->searchable()->live()
                            ->afterStateUpdated(function (Set $set, $old, $state) use ($commercial, $generate) {
                                if ($commercial && (string) $old !== (string) $state) {
                                    $set('negotiated_price', null);
                                    if ($generate) {
                                        $set('planned_mode', null);
                                        $set('proposal_asset_type_id', null);
                                    }
                                }
                            }),
                        ...($commercial ? [
                            TextEntry::make('suggested_price')->label('Preço sugerido')
                                ->state(fn (Get $get) => ($price = $suggestion($get)) !== null ? ProposalTotals::format($price) : '—'),
                            TextInput::make('negotiated_price')->label('Valor negociado')->inputMode('decimal')->live(debounce: 350)
                                ->placeholder('—')->disabled(fn (Get $get) => blank($get('service_id')))
                                ->formatStateUsing(fn ($state) => filled($state) ? str_replace('.', ',', (string) $state) : null)
                                ->dehydrateStateUsing(fn ($state) => filled($state) ? str_replace(',', '.', (string) $state) : null),
                            TextEntry::make('line_total')->label('Valor total')->weight('semibold')
                                ->state(function (Get $get) use ($suggestion) {
                                    $unit = filled($get('negotiated_price')) ? $get('negotiated_price') : $suggestion($get);
                                    $line = ProposalTotals::previewLine(['quantity' => $get('quantity'), 'unit_price' => $unit]);

                                    return $line ? ProposalTotals::format($line['line_total']) : '—';
                                }),
                        ] : []),
                        Textarea::make('notes')->label('Observação')->disabled($pricing)->maxLength(5000)->rows(1)->autosize(),
                        Group::make([
                            ...($generate ? [
                                Select::make('planned_mode')->label('Modalidade na proposta')->columnSpanFull()
                                    ->options(['field' => 'Campo', 'laboratory' => 'Laboratório'])
                                    ->visible(fn (Get $get) => $services->get($get('service_id'))?->execution_modes === ServiceExecutionMode::Both)
                                    ->helperText('Usada apenas ao gerar a proposta agora.'),
                                Select::make('proposal_asset_type_id')->label('Tipo de equipamento na proposta')->columnSpanFull()->searchable()
                                    ->visible($needsProposalType)
                                    ->options(fn () => $options->compatibleTypes(null))->helperText('Usado apenas ao gerar a proposta agora.'),
                            ] : []),
                            Group::make([
                                Select::make('asset_type_id')->hidden($needsProposalType)->label('Tipo de equipamento')->columnSpanFull()->options(fn () => $options->compatibleTypes(null))->searchable()->live()
                                    ->placeholder(fn (Get $get, $livewire) => $options->compatibleTypes(null)->get($livewire->equipmentVersions[$get('asset_type_version_id')] ?? null) ?? 'A identificar')
                                    ->disabled(fn (Get $get) => filled($get('asset_id')))->afterStateUpdated($select),
                                OptionalSection::make('Dados do equipamento', 'heroicon-o-clipboard-document-list', ['equipment_data'])->columns(2)
                                    ->visible(fn (Get $get, $livewire) => filled($fields($get, $livewire)))
                                    ->description('Dados opcionais deste pedido. O cadastro do equipamento será mantido.')
                                    ->schema(function (Section $component, Get $get, $livewire) use ($fields) {
                                        $key = str($component->getStatePath())->after('data.items.')->before('.')->toString();
                                        $suggestions = $livewire->suggestedItems[$key] ?? [];
                                        $definitions = $fields($get, $livewire);
                                        $inputs = AssetResource::technicalFields($definitions, 'equipment_data');
                                        foreach ($inputs as $index => $input) {
                                            if (in_array($definitions[$index]['key'], $suggestions, true)) {
                                                $input->hint('Sugestão do cadastro');
                                            }
                                        }

                                        return $inputs;
                                    }),
                                OptionalSection::make('Instruções do serviço', 'heroicon-o-adjustments-horizontal', ['measurement_range', 'tag', 'execution_location', 'calibration_points'])->tap(Progressive::after(['description', 'service_id']))->columns(2)->schema([
                                    TextInput::make('measurement_range')->label('Faixa informada na solicitação original')->maxLength(255)
                                        ->visible(fn (Get $get, $livewire) => in_array((int) $get('id'), $livewire->legacyRanges, true)),
                                    TextInput::make('tag')->label('TAG do equipamento')->maxLength(255),
                                    TextInput::make('execution_location')->label('Local solicitado para o serviço')->maxLength(255),
                                    Textarea::make('calibration_points')->label('Pontos de calibração')->placeholder('Inclua a faixa solicitada, se houver.')->maxLength(2000)->rows(2)->columnSpanFull(),
                                ]),
                            ])->columns(2)->columnSpanFull()->disabled($pricing),
                        ])->columns(2),
                    ]),
            ]),
        ]);
    }

    public static function visibleStatuses(): Collection
    {
        return collect(CustomerRequestStatus::cases())
            ->reject(fn (CustomerRequestStatus $status) => $status === CustomerRequestStatus::Linked && ! CustomerRequest::query()->where('status', $status)->exists());
    }

    public static function table(Table $table): Table
    {
        $zone = app(TenantContext::class)->tenant()->timezone;

        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'attendant.user'])->withCount('items'))
            ->columns([
                TextColumn::make('customer.legal_name')->label('Cliente')->searchable()->wrap()->weight('semibold')
                    ->description(fn (CustomerRequest $record) => '#'.$record->id.' · '.$record->created_at->timezone($zone)->format('d/m/Y')),
                TextColumn::make('desired_date')->label('Data desejada')->date('d/m/Y')->placeholder('—')->sortable()->visibleFrom('md'),
                TextColumn::make('attendant.user.name')->color('gray')->label('Registrado por')->visibleFrom('lg'),
                TextColumn::make('items_count')->color('gray')->label('Itens')->alignCenter()->visibleFrom('md'),
                TextColumn::make('status')->label('Situação')->badge()->wrap(),
            ])->filters([
                SelectFilter::make('status')->label('Situação')->options(fn () => self::visibleStatuses()
                    ->mapWithKeys(fn (CustomerRequestStatus $status) => [$status->value => $status->getLabel()])->all()),
                SelectFilter::make('customer_id')->label('Cliente')->searchable()->options(fn () => Customer::query()->orderBy('legal_name')->pluck('legal_name', 'id')),
                SelectFilter::make('created_by_membership_id')->label('Registrado por')->searchable()->options(fn () => TenantMembership::query()->where('tenant_id', app(TenantContext::class)->tenantId())->whereIn('id', CustomerRequest::query()->select('created_by_membership_id'))->with('user')->get()->pluck('user.name', 'id')),
                Filter::make('period')->schema([DatePicker::make('from')->label('Registrada a partir de'), DatePicker::make('until')->label('Registrada até')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $date) => $q->where('created_at', '>=', CarbonImmutable::parse($date, $zone)->startOfDay()->utc()))
                        ->when($data['until'] ?? null, fn ($q, $date) => $q->where('created_at', '<', CarbonImmutable::parse($date, $zone)->addDay()->startOfDay()->utc())))
                    ->indicateUsing(fn (array $data) => array_filter(['from' => filled($data['from'] ?? null) ? 'De '.CarbonImmutable::parse($data['from'])->format('d/m/Y') : null, 'until' => filled($data['until'] ?? null) ? 'Até '.CarbonImmutable::parse($data['until'])->format('d/m/Y') : null])),
            ])->searchPlaceholder('Buscar por cliente')->defaultSort('id', 'desc')->paginated([10, 25, 50])->enforcePaginationPageOptions()->loadingSkeleton()
            ->recordUrl(fn (CustomerRequest $record) => self::getUrl('view', ['record' => $record]))
            ->recordActions([ActionGroup::make([
                ViewAction::make()->label('Abrir solicitação'),
                EditAction::make()->label(fn (CustomerRequest $record) => $record->status === CustomerRequestStatus::AwaitingProposal ? 'Editar serviços e valores' : 'Editar rascunho'),
                Action::make('convert')->label('Gerar proposta')->icon('heroicon-o-document-plus')
                    ->authorize('convert')
                    ->url(fn (CustomerRequest $record) => ProposalResource::getUrl('create', ['source_request' => $record->id])),
            ])])
            ->emptyStateHeading('Nenhuma solicitação encontrada')->emptyStateDescription('Confira os filtros ou registre uma nova solicitação.');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListCustomerRequests::route('/'), 'create' => Pages\CreateCustomerRequest::route('/create'), 'view' => Pages\ViewCustomerRequest::route('/{record}'), 'edit' => Pages\EditCustomerRequest::route('/{record}/edit')];
    }
}
