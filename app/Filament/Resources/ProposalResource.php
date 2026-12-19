<?php

namespace App\Filament\Resources;

use App\Actions\Proposals\ProposalRegistration;
use App\Enums\ProposalModelType;
use App\Enums\ServiceExecutionMode;
use App\Filament\Resources\ProposalResource\Pages;
use App\Filament\Support\RegistrationActions;
use App\Models\Customer;
use App\Models\Proposal;
use App\Services\Proposals\ProposalTotals;
use App\Services\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class ProposalResource extends Resource
{
    protected static ?string $model = Proposal::class;

    protected static ?string $modelLabel = 'proposta';

    protected static ?string $pluralModelLabel = 'Propostas';

    protected static ?string $navigationLabel = 'Propostas';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    public static function form(Schema $schema): Schema
    {
        $registrations = new RegistrationActions(new ProposalRegistration($schema->getRecord()));

        return $schema->components([
            Hidden::make('registration_key')->default(fn () => (string) Str::uuid())->dehydrated(fn (?Proposal $record) => $record === null),
            Section::make('Dados da proposta')->columns(2)->columnSpanFull()->schema([
                Select::make('customer_id')->label('Cliente')->options(fn () => $registrations->customers())->searchable()->required()->live()
                    ->disabled(fn (?Proposal $record) => $record !== null || filled($schema->getLivewire()->sourceRequestId ?? null))->dehydrated()
                    ->belowContent($registrations->customer()->visible(fn () => ! $schema->getRecord() && blank($schema->getLivewire()->sourceRequestId ?? null)))
                    ->afterStateUpdated(function (Set $set, Get $get) {
                        $set('customer_contact_id', null);
                        $set('customer_location_id', null);
                        foreach (array_keys($get('items') ?? []) as $key) {
                            $set("items.$key.asset_id", null);
                            $set("items.$key.customer_location_id", null);
                        }
                    }),
                ToggleButtons::make('model_type')->label('Modelo')->options(ProposalModelType::class)->default(ProposalModelType::Commercial->value)->inline()->required()->live(),
                Select::make('customer_contact_id')->label('Contato solicitante')->searchable()->disabled(fn (Get $get) => ! $get('customer_id'))
                    ->options(fn (Get $get) => $registrations->contacts($get('customer_id')))->belowContent($registrations->contact()),
                Select::make('customer_location_id')->label('Instalação do cliente')->searchable()->disabled(fn (Get $get) => ! $get('customer_id'))
                    ->options(fn (Get $get) => $registrations->locations($get('customer_id')))->belowContent($registrations->location()),
                DatePicker::make('issue_date')->label('Data da proposta')->default(fn () => now(app(TenantContext::class)->tenant()->timezone)->toDateString()),
                DatePicker::make('valid_until')->label('Válida até'),
            ]),
            self::items($registrations),
            Section::make('Resumo financeiro')->columnSpanFull()->schema([
                View::make('filament.proposals.totals')->viewData(fn (Get $get) => ['totals' => ProposalTotals::preview($get('items') ?? [])])->columnSpanFull(),
            ]),
            Section::make('Escopo e condições')->columns(2)->columnSpanFull()->schema([
                Textarea::make('technical_scope')->label('Escopo dos serviços')->rows(3)->maxLength(10000)->columnSpanFull(),
                Textarea::make('supplier_responsibilities')->label('Responsabilidades da empresa')->rows(3)->maxLength(10000)
                    ->visible(fn (Get $get) => in_array($get('model_type'), ['technical', ProposalModelType::Technical], true))->dehydratedWhenHidden(),
                Textarea::make('customer_responsibilities')->label('Responsabilidades do cliente')->rows(3)->maxLength(10000)
                    ->visible(fn (Get $get) => in_array($get('model_type'), ['technical', ProposalModelType::Technical], true))->dehydratedWhenHidden(),
                Textarea::make('payment_terms')->label('Condições de pagamento')->rows(2)->maxLength(10000),
                Textarea::make('delivery_terms')->label('Prazo de execução ou entrega')->rows(2)->maxLength(10000),
                Section::make('Condições adicionais')->compact()->collapsed()->columns(2)->columnSpanFull()->schema([
                    Textarea::make('freight_terms')->label('Logística e frete')->rows(2)->maxLength(10000),
                    Textarea::make('billing_instructions')->label('Instruções de faturamento')->rows(2)->maxLength(10000),
                    TextInput::make('purchase_order_reference')->label('Referência do pedido ou solicitação')->maxLength(120)->columnSpanFull(),
                    Textarea::make('commercial_conditions')->label('Outras condições comerciais')->rows(2)->maxLength(10000),
                    Textarea::make('notes')->label('Observações')->rows(2)->maxLength(10000),
                ]),
            ]),
        ]);
    }

    private static function items(RegistrationActions $registrations): Section
    {
        $services = $registrations->services();
        $types = fn (Get $get) => $registrations->compatibleTypes((int) $get('service_id'));

        return Section::make('Itens da proposta')->columnSpanFull()->schema([
            Repeater::make('items')->hiddenLabel()->defaultItems(1)->minItems(1)->maxItems(100)->reorderable(false)->addActionLabel('Adicionar item')
                ->itemLabel(fn (array $state) => $services->get($state['service_id'] ?? null)?->name ?? 'Novo item')
                ->schema([
                    Hidden::make('id'),
                    Select::make('service_id')->label('Serviço')->options(fn () => $services->pluck('name', 'id'))->required()->searchable()->live()->columnSpan(2)
                        ->belowContent($registrations->service())
                        ->afterStateUpdated(function (Set $set, Get $get, $state, $livewire) use ($services, $types) {
                            $service = $services->get($state);
                            $compatible = $types($get);
                            if (blank($livewire->sourceRequestId ?? null) || (! $get('asset_id') && ! $get('asset_type_id'))) {
                                $set('asset_id', null);
                                $set('asset_type_id', $compatible->count() === 1 ? $compatible->keys()->first() : null);
                                $set('kind', $service && ! $service->requires_asset ? 'none' : 'type');
                            }
                            $set('planned_mode', $service?->execution_modes === ServiceExecutionMode::Both ? null : $service?->execution_modes?->value);
                            if (blank($get('description'))) {
                                $set('description', $service?->commercial_description ?: $service?->name);
                            }
                            if (blank($get('unit_price'))) {
                                $set('unit_price', $service?->suggested_price);
                            }
                        }),
                    Select::make('planned_mode')->label('Modalidade')->options(function (Get $get) use ($services) {
                        $mode = $services->get($get('service_id'))?->execution_modes;

                        return ! $mode || $mode === ServiceExecutionMode::Both ? ['field' => 'Campo', 'laboratory' => 'Laboratório'] : [$mode->value => $mode->getLabel()];
                    })->required(),
                    ToggleButtons::make('kind')->label('Equipamentos')->options(fn (Get $get) => ['type' => 'Por quantidade', 'asset' => 'Identificado'] + ($services->get($get('service_id'))?->requires_asset === false ? ['none' => 'Sem equipamento'] : []))
                        ->default('type')->required()->live()->inline()->columnSpanFull()
                        ->visible(fn (Get $get) => filled($get('service_id')))
                        ->afterStateUpdated(function (Set $set) {
                            $set('asset_id', null);
                            $set('quantity', '1');
                        }),
                    Select::make('asset_type_id')->label('Tipo de equipamento')->searchable()->options($types)
                        ->visible(fn (Get $get) => filled($get('service_id')) && $get('kind') === 'type')->required()->columnSpan(2),
                    Select::make('asset_id')->label('Equipamento do cliente')->searchable()->options(fn (Get $get) => $registrations->assets($get('../../customer_id'), (int) $get('service_id')))
                        ->visible(fn (Get $get) => filled($get('service_id')) && $get('kind') === 'asset')->required()->columnSpan(2)
                        ->belowContent($registrations->asset('../../customer_id', 'service_id'))
                        ->afterStateUpdated(fn (Set $set) => $set('quantity', '1')),
                    Select::make('customer_location_id')->label('Local do item (opcional)')->searchable()
                        ->options(fn (Get $get) => $registrations->locations($get('../../customer_id')))->placeholder('Herdar endereço da proposta')
                        ->visible(fn (Get $get) => filled($get('service_id'))),
                    TextInput::make('description')->label('Descrição comercial')->required()->maxLength(10000)->columnSpanFull(),
                    TextInput::make('quantity')->label('Quantidade')->default('1')->required()->inputMode('decimal')->live(onBlur: true)
                        ->disabled(fn (Get $get) => $get('kind') === 'asset')->dehydrated()->dehydrateStateUsing(fn ($state) => str_replace(',', '.', (string) $state)),
                    TextInput::make('unit_price')->label('Preço unitário')->prefix('R$')->required()->inputMode('decimal')->live(onBlur: true)
                        ->helperText(fn (Get $get) => ($price = $services->get($get('service_id'))?->suggested_price) !== null ? 'Sugestão '.ProposalTotals::format($price) : null)
                        ->dehydrateStateUsing(fn ($state) => str_replace(',', '.', (string) $state)),
                    TextInput::make('discount')->label('Desconto do item')->prefix('R$')->default('0.00')->inputMode('decimal')->live(onBlur: true)
                        ->dehydrateStateUsing(fn ($state) => str_replace(',', '.', (string) ($state ?? '0'))),
                    Textarea::make('technical_instructions')->label('Instruções técnicas')->rows(3)->maxLength(10000)->columnSpanFull()
                        ->helperText('Visíveis no PDF do cliente e na execução da OS. Não inclua valores ou condições comerciais.'),
                    Textarea::make('notes')->label('Observações comerciais')->rows(2)->maxLength(10000)->columnSpanFull()
                        ->helperText('Visíveis no PDF do cliente. Não serão enviadas à OS.'),
                    Placeholder::make('line_amount')->label('Total do item')->content(function (Get $get): string {
                        $line = ProposalTotals::previewLine(['quantity' => $get('quantity'), 'unit_price' => $get('unit_price'), 'discount' => $get('discount')]);

                        return $line ? ProposalTotals::format($line['line_total']) : '—';
                    }),
                ])->columns(3),
        ]);
    }

    public static function normalize(array $data): array
    {
        $data['items'] ??= [];
        foreach ($data['items'] as &$item) {
            // Filament skips hidden components; the chosen mode determines which reference remains.
            if (($item['kind'] ?? null) !== 'asset') {
                $item['asset_id'] = null;
            }
            if (($item['kind'] ?? null) !== 'type') {
                $item['asset_type_id'] = null;
            }
            if (($item['kind'] ?? null) === 'asset') {
                $item['quantity'] = '1';
            }
        }
        unset($item);

        return $data;
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'number', 'latestRevision']))
            ->columns([
                TextColumn::make('number.display_number')->label('Número')->placeholder('Rascunho')->searchable(),
                TextColumn::make('customer.legal_name')->label('Cliente')->searchable()->wrap(),
                TextColumn::make('latestRevision.model_type')->label('Modelo')->badge()->visibleFrom('md'),
                TextColumn::make('latestRevision.issue_date')->label('Data')->date('d/m/Y')->placeholder('—')->visibleFrom('lg'),
                TextColumn::make('latestRevision.valid_until')->label('Validade')->date('d/m/Y')->placeholder('—')->visibleFrom('md'),
                TextColumn::make('latestRevision.grand_total')->label('Valor')->formatStateUsing(fn ($state) => ProposalTotals::format($state))->weight('semibold')->alignEnd(),
                TextColumn::make('latestRevision.revision_no')->label('Rev.')->formatStateUsing(fn ($state) => str_pad((string) $state, 2, '0', STR_PAD_LEFT))->visibleFrom('lg'),
                TextColumn::make('latestRevision.status')->label('Situação')->badge()
                    ->formatStateUsing(fn (Proposal $record) => $record->latestRevision->statusLabel())->color(fn (Proposal $record) => $record->latestRevision->statusColor()),
            ])->filters([
                SelectFilter::make('customer_id')->label('Cliente')->searchable()->options(fn () => Customer::query()->orderBy('legal_name')->pluck('legal_name', 'id')),
                SelectFilter::make('status')->label('Situação')->options(['draft' => 'Rascunho', 'awaiting_approval' => 'Aguardando aprovação', 'approved' => 'Aprovada', 'rejected' => 'Recusada', 'expired' => 'Vencida'])->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $value) => $q->whereHas('latestRevision', fn ($revision) => $value === 'expired' ? $revision->where('status', 'awaiting_approval')->where('valid_until', '<', now(app(TenantContext::class)->tenant()->timezone)->toDateString()) : $revision->where('status', $value)->when($value === 'awaiting_approval', fn ($q) => $q->where('valid_until', '>=', now(app(TenantContext::class)->tenant()->timezone)->toDateString()))))),
                SelectFilter::make('model_type')->label('Modelo')->options(ProposalModelType::class)->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $value) => $q->whereHas('latestRevision', fn ($revision) => $revision->where('model_type', $value)))),
            ])->searchPlaceholder('Número ou cliente')->defaultSort('id', 'desc')->paginated([10, 25, 50])->enforcePaginationPageOptions()->loadingSkeleton()
            ->recordUrl(fn (Proposal $record) => self::getUrl('view', ['record' => $record]))
            ->recordActions([ActionGroup::make([ViewAction::make()->label('Abrir proposta'), EditAction::make()->label('Editar rascunho')])])
            ->emptyStateHeading('Nenhuma proposta encontrada')->emptyStateDescription('Crie uma proposta ou ajuste os filtros.');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListProposals::route('/'), 'create' => Pages\CreateProposal::route('/create'), 'view' => Pages\ViewProposal::route('/{record}'), 'edit' => Pages\EditProposal::route('/{record}/edit')];
    }
}
