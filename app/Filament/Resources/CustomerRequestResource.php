<?php

namespace App\Filament\Resources;

use App\Actions\CustomerRequests\RequestRegistration;
use App\Enums\CustomerRequestStatus;
use App\Filament\Resources\CustomerRequestResource\EquipmentOptions;
use App\Filament\Resources\CustomerRequestResource\Pages;
use App\Filament\Support\OptionalSection;
use App\Filament\Support\Progressive;
use App\Filament\Support\RegistrationActions;
use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\Service;
use App\Models\TenantMembership;
use App\Services\Tenancy\TenantContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CustomerRequestResource extends Resource
{
    protected static ?string $model = CustomerRequest::class;

    protected static ?string $modelLabel = 'solicitação';

    protected static ?string $pluralModelLabel = 'Solicitações';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox';

    public static function form(Schema $schema): Schema
    {
        $record = $schema->getRecord();
        $options = new RegistrationActions(new RequestRegistration($record));
        $equipment = new EquipmentOptions($record);
        $select = fn (Select $component, $livewire, $old, $state) => $livewire->selectEquipment($component, $old, $state);
        $fields = fn (Get $get, $livewire) => $equipment->fields($livewire, $get('asset_type_version_id'));
        $context = app(TenantContext::class);
        $services = Service::query()->where('active', true)->orderBy('name')->pluck('name', 'id');

        return $schema->components([
            Section::make('Atendimento')->icon('heroicon-o-user-circle')->compact()->description('Registrado por '.($record?->attendant->user->name ?? $context->actor()->name).' · '.($record?->created_at ?? now())->timezone($context->tenant()->timezone)->format('d/m/Y'))->columns(2)->columnSpanFull()->schema([
                Select::make('customer_id')->label('Cliente')->options(fn () => $options->customers())->searchable()->required()->live()
                    ->columnSpanFull()->disabled($record !== null)->dehydrated()->belowContent($options->customer()->visible(! $record))
                    ->afterStateUpdated($select),
                OptionalSection::make('Contato, local, prazo e observações', 'heroicon-o-calendar-days',
                    ['customer_contact_id', 'customer_location_id', 'desired_date', 'notes'])->tap(Progressive::after('customer_id'))->columns(2)->schema([
                        Select::make('customer_contact_id')->label('Solicitante')->searchable()->disabled(fn (Get $get) => ! $get('customer_id'))
                            ->options(fn (Get $get) => $options->contacts($get('customer_id')))->belowContent($options->contact()),
                        Select::make('customer_location_id')->label('Unidade ou instalação')->searchable()->disabled(fn (Get $get) => ! $get('customer_id'))
                            ->options(fn (Get $get) => $options->locations($get('customer_id')))->belowContent($options->location()),
                        DatePicker::make('desired_date')->label('Data desejada pelo cliente'),
                        Textarea::make('notes')->label('Observações gerais')->rows(2)->maxLength(10000)->columnSpanFull(),
                    ]),
            ]),
            Section::make('Itens solicitados')->tap(Progressive::after('customer_id'))->icon('heroicon-o-inbox')->compact()->description('Se não souber o serviço, descreva o que o cliente relatou. Você pode anexar arquivos após salvar o rascunho.')->columnSpanFull()->schema([
                Repeater::make('items')->label('Itens solicitados')->hiddenLabel()->defaultItems(1)->maxItems(100)->reorderable(false)->collapsible()->addActionLabel('Adicionar item')
                    ->itemLabel(fn (array $state) => $services->get($state['service_id'] ?? null) ?? (filled($state['description'] ?? null) ? str($state['description'])->limit(70)->toString() : 'Necessidade do cliente'))
                    ->schema([
                        Hidden::make('id'),
                        Hidden::make('asset_type_version_id'),
                        Textarea::make('description')->label('O que o cliente pediu?')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Descreva a necessidade ou selecione o serviço. A equipe comercial pode identificar o serviço depois.')->placeholder('Ex.: o aparelho de medir pressão está com defeito.')->required(fn (Get $get) => blank($get('service_id')))->rows(2)->maxLength(10000)->columnSpan(2),
                        TextInput::make('quantity')->label('Quantidade')->required()->default('1')->inputMode('decimal')->disabled(fn (Get $get) => filled($get('asset_id')))->dehydrated()->dehydrateStateUsing(fn ($state) => str_replace(',', '.', (string) $state)),
                        OptionalSection::make('Serviço', 'heroicon-o-wrench-screwdriver', ['service_id'])
                            ->description(fn (Get $get) => $services->get($get('service_id')))
                            ->schema([
                                Select::make('service_id')->label('Serviço solicitado')->placeholder('A identificar')->options($services)->searchable()->live()->columnSpanFull(),
                            ]),
                        OptionalSection::make('Equipamento', 'heroicon-o-cube', ['asset_id', 'asset_type_id', 'asset_type_version_id', 'equipment_data'])
                            ->description(fn (Get $get, $livewire) => $get('asset_id')
                                ? $equipment->selected($livewire, $get('asset_id'))
                                : ($get('asset_type_id') ? $options->compatibleTypes(null)->get($get('asset_type_id')) : null))
                            ->columns(3)->schema([
                                Select::make('asset_type_id')->label('Tipo de equipamento')->options(fn () => $options->compatibleTypes(null))->searchable()->live()
                                    ->placeholder(fn (Get $get, $livewire) => $options->compatibleTypes(null)->get($livewire->equipmentVersions[$get('asset_type_version_id')] ?? null) ?? 'A identificar')
                                    ->disabled(fn (Get $get) => filled($get('asset_id')))->afterStateUpdated($select),
                                Select::make('asset_id')->label('Equipamento do cliente')->searchable()->live()->columnSpan(2)
                                    ->disabled(fn (Get $get) => ! $get('../../customer_id'))
                                    ->searchPrompt('Busque pelo código, nome, TAG ou número de série')
                                    ->getSearchResultsUsing(fn (Get $get, string $search) => $equipment->search($get('../../customer_id'), $search))
                                    ->getOptionLabelUsing(fn ($livewire, $value) => $equipment->selected($livewire, $value))
                                    ->belowContent($options->asset('../../customer_id', null, 'asset_type_id'))
                                    ->afterStateUpdated($select),
                                OptionalSection::make('Dados do equipamento', 'heroicon-o-clipboard-document-list', ['equipment_data'])->columns(3)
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
                            ]),
                        OptionalSection::make('Instruções do serviço', 'heroicon-o-adjustments-horizontal', ['measurement_range', 'tag', 'execution_location', 'calibration_points', 'notes'])->tap(Progressive::after(['description', 'service_id']))->columns(3)->schema([
                            TextInput::make('measurement_range')->label('Faixa informada na solicitação original')->maxLength(255)
                                ->visible(fn (Get $get, $livewire) => in_array((int) $get('id'), $livewire->legacyRanges, true)),
                            TextInput::make('tag')->label('TAG do equipamento')->maxLength(255),
                            TextInput::make('execution_location')->label('Local solicitado para o serviço')->maxLength(255),
                            Textarea::make('calibration_points')->label('Pontos de calibração')->placeholder('Inclua a faixa solicitada, se houver.')->maxLength(2000)->rows(2),
                            Textarea::make('notes')->label('Observações técnicas do item')->maxLength(5000)->rows(2)->columnSpan(2),
                        ]),
                    ])->columns(3),
            ]),
        ]);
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
                SelectFilter::make('status')->label('Situação')->options(CustomerRequestStatus::class),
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
                EditAction::make()->label('Editar rascunho'),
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
