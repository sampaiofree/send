<?php

namespace App\Filament\Resources;

use App\Actions\Proposals\ProposalRegistration;
use App\Enums\PermissionKey;
use App\Enums\ProposalModelType;
use App\Enums\ServiceExecutionMode;
use App\Filament\Resources\ProposalResource\DraftEditor;
use App\Filament\Resources\ProposalResource\EquipmentLocation;
use App\Filament\Resources\ProposalResource\Pages;
use App\Filament\Support\CaseItemFields;
use App\Filament\Support\CaseItemsSection;
use App\Filament\Support\CaseNavigation;
use App\Filament\Support\CatalogFields;
use App\Filament\Support\EditableItems;
use App\Filament\Support\ItemModes;
use App\Filament\Support\OptionalSection;
use App\Filament\Support\Progressive;
use App\Filament\Support\ProposalCondition;
use App\Filament\Support\ProposalPricingFields;
use App\Filament\Support\RegistrationActions;
use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\ServiceCase;
use App\Services\Proposals\ProposalTotals;
use App\Services\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;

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

        $customerSelected = Progressive::after('customer_id');

        $page = $schema->getLivewire();
        $linked = ! empty($page->linkedCaseId) && ! $page->caseItemsOnly;
        $customerPath = $linked ? $page->getRecord()->customer_id : 'customer_id';
        $contactFields = [
            Select::make('customer_contact_id')->label('Solicitante')->searchable()->disabled(fn (Get $get) => ! $linked && ! $get('customer_id'))
                ->options(fn (Get $get) => $registrations->contacts($linked ? $page->getRecord()->customer_id : $get('customer_id')))->belowContent($registrations->contact($customerPath)),
            Select::make('customer_location_id')->label('Unidade ou instalação')->searchable()->live()->disabled(fn (Get $get) => ! $linked && ! $get('customer_id'))
                ->options(fn (Get $get) => $registrations->locations($linked ? $page->getRecord()->customer_id : $get('customer_id')))->belowContent($registrations->location($customerPath)),
        ];
        if ($linked && $page->caseContactOnly) {
            return $schema->components([
                Section::make('Solicitante e local')->tap(CaseNavigation::editTarget('case-contact'))
                    ->icon('heroicon-o-user-circle')->compact()->columns(2)->columnSpanFull()->schema([
                        Text::make(fn () => $page->getRecord()->customer->legal_name)->columnSpanFull(),
                        Callout::make('Confira o cadastro do cliente')->danger()->columnSpanFull()
                            ->visible(fn () => $page->getErrorBag()->has('data.customer_id'))
                            ->description(fn () => $page->getErrorBag()->first('data.customer_id')),
                        ...$contactFields,
                        ItemModes::defaultMode(),
                    ]),
                View::make('filament.service-cases.item-errors')->viewData(['url' => $page->caseItemsUrl()])
                    ->visible(fn () => $page->getErrorBag()->hasAny(['data.items', 'data.items.*']))->columnSpanFull(),
            ]);
        }
        $embedded = $linked && ! empty($page->proposalCaseId);
        $issueDate = DatePicker::make('issue_date')->tap($customerSelected)->label('Data da proposta')->markAsRequired($linked)
            ->default(fn () => now(app(TenantContext::class)->tenant()->timezone)->toDateString());
        $reviewer = TextInput::make('reviewer_name')->tap($customerSelected)->label('Analisado criticamente por')
            ->default(fn () => app(TenantContext::class)->actor()->name)->maxLength(255);
        $order = TextInput::make('purchase_order_reference')->tap($customerSelected)->label('Ordem de compra do cliente')
            ->hintAction(Action::make('purchaseOrderHelp')
                ->label('Como preencher a ordem de compra do cliente')
                ->icon('heroicon-o-information-circle')->iconButton()->color('gray')
                ->tooltip('Informe o número da ordem de compra emitida pelo cliente, como OC-2026-015. Se ainda não recebeu a ordem, deixe o campo em branco.')
                ->livewireClickHandlerEnabled(false))
            ->maxLength(120)->columnSpan($linked ? 1 : 2);
        [$commercial, $additional] = ProposalCondition::commercialSections($linked ? $order : null, $embedded);
        $header = $linked ? [$issueDate, $reviewer] : [
            Select::make('customer_id')->columnSpan(ServiceCase::navigation() ? 1 : 2)->label('Cliente')->options(fn () => $registrations->customers())->searchable()->required()->live()
                ->disabled(fn ($livewire) => ! isset($livewire->directKey))->dehydrated()
                ->afterStateUpdated(function (Get $get, Set $set, $old, $state) {
                    if ($old && (string) $old !== (string) $state) {
                        $set('customer_contact_id', null);
                        $set('customer_location_id', null);
                        foreach (array_keys($get('items') ?? []) as $key) {
                            $set("items.$key.customer_location_id", null);
                            $set("items.$key.asset_id", null);
                        }
                    }
                })
                ->belowContent($registrations->customer()->visible(fn ($livewire) => isset($livewire->directKey))),
            ...(ServiceCase::navigation() ? [ItemModes::header($registrations->services(), 'proposal')] : []),
            $issueDate,
            $reviewer,
            $order,
            OptionalSection::make('Solicitante e local', 'heroicon-o-map-pin', ['customer_contact_id', 'customer_location_id'])->tap(CaseNavigation::editTarget('case-contact'))->tap($customerSelected)->columns(2)->schema($contactFields),
        ];

        $details = Section::make('Dados da proposta')->icon('heroicon-o-document-text')->compact()->columnSpanFull();
        if ($embedded) {
            $details->columns(['md' => 4])->schema([
                $issueDate, ProposalCondition::validity(compact: true), $reviewer->columnSpan(['md' => 2]),
                $commercial,
            ]);
        } else {
            $details->columns($linked ? 2 : 4)->schema($header);
        }
        if ($linked) {
            $details->tap(CaseNavigation::editTarget('case-proposal-data'));
        }
        $responsibilities = $linked
            ? ProposalCondition::disclosure('case-responsibilities', 'Responsabilidades das partes', 'heroicon-o-users',
                ['supplier_responsibilities', 'customer_responsibilities'])
                ->collapsed(fn (?Proposal $record) => ! $record?->draftRevision?->responsibilityWarning())
            : Section::make('Responsabilidades das partes')->icon('heroicon-o-users')->compact()->columnSpanFull()
                ->collapsed(fn (?Proposal $record) => ! $record?->draftRevision?->responsibilityWarning()
                    && blank($record?->draftRevision?->supplier_responsibilities)
                    && blank($record?->draftRevision?->customer_responsibilities))
                ->extraAlpineAttributes([
                    'x-on:form-validation-error.window' => "\$nextTick(() => \$el.querySelector('[data-validation-error]')?.dispatchEvent(new CustomEvent('expand', { bubbles: true })))",
                ]);
        $notes = $linked
            ? ProposalCondition::disclosure('case-notes', 'Observações', 'heroicon-o-chat-bubble-left-ellipsis', ['notes'])
            : OptionalSection::make('Observações', 'heroicon-o-chat-bubble-left-ellipsis', ['notes']);
        $noteFields = [];
        $internalNotes = empty($page->caseItemsOnly) ? self::requestNotes($page->sourceRequestId ?? $page->originRequestId ?? null) : null;
        if (filled($internalNotes)) {
            $notes->collapsed(false)->columns(2);
            $noteFields[] = TextEntry::make('request_notes')->label(CustomerRequestResource::INTERNAL_NOTES_LABEL)
                ->belowLabel(CustomerRequestResource::INTERNAL_NOTES_HELP)
                ->state($internalNotes)->dehydrated(false)
                ->formatStateUsing(fn (string $state) => new HtmlString(nl2br(e($state))))
                ->extraAttributes(['class' => 'max-h-48 overflow-y-auto wrap-anywhere']);
        }
        $notice = 'O cliente verá este texto no PDF da proposta.';
        $noteFields[] = Textarea::make('notes')->label('Observações da proposta')
            ->belowLabel($embedded ? Text::make($notice)->badge()->color('info')->icon('heroicon-o-eye')
                ->extraAttributes(['class' => 'proposal-public-note']) : $notice)
            ->rows(4)->maxLength(10000);
        $title = fn (Get $get) => 'Título do PDF · '.ProposalModelType::forResponsibilities(
            $get('supplier_responsibilities'), $get('customer_responsibilities'),
        )->pdfTitle();

        return $schema->components([
            $details,
            ...($linked && ! $embedded ? [$commercial] : []),
            Callout::make('Confira a localização dos itens')->warning()->columnSpanFull()
                ->visible(fn (?Proposal $record) => filled($record?->draftRevision?->locationWarning()))
                ->description(fn (?Proposal $record) => $record?->draftRevision?->locationWarning()),
            ...($linked ? [
                View::make('filament.service-cases.proposal-items')->columnSpanFull(),
            ] : [
                self::items($registrations, new EquipmentLocation($schema->getRecord(), $registrations), ! empty($page->caseItemsOnly))->tap($customerSelected),
            ]),
            ...($embedded ? [] : [
                View::make('filament.proposals.totals')->tap($customerSelected)->viewData(fn (Get $get) => ['totals' => ProposalTotals::preview($linked ? $page->proposalBaseline['items'] : ($get('items') ?? []))])->columnSpanFull(),
            ]),
            ...ProposalCondition::textSections($linked),
            $responsibilities->tap($customerSelected)->columns(2)
                ->description($linked ? null : $title)
                ->schema([
                    ...($linked ? [Text::make($title)->columnSpanFull()] : []),
                    Callout::make('Confira as responsabilidades')->warning()->columnSpanFull()
                        ->visible(fn (?Proposal $record) => filled($record?->draftRevision?->responsibilityWarning()))
                        ->description(fn (?Proposal $record) => $record?->draftRevision?->responsibilityWarning()),
                    Text::make('O cliente verá estas informações na proposta e a equipe de execução poderá consultá-las na OS. Não inclua preços ou condições comerciais.')->columnSpanFull(),
                    Textarea::make('supplier_responsibilities')->label('Responsabilidades da empresa')->rows(3)->maxLength(10000)->live(debounce: 400),
                    Textarea::make('customer_responsibilities')->label('Responsabilidades do cliente')->rows(3)->maxLength(10000)->live(debounce: 400),
                ]),
            $additional ?? $commercial->tap($customerSelected),
            $notes->tap($customerSelected)->schema($noteFields),
        ]);
    }

    private static function requestNotes(?int $requestId): ?string
    {
        if (! $requestId || ! CustomerRequestResource::canViewAny()) {
            return null;
        }

        $request = CustomerRequest::find($requestId, ['id', 'tenant_id', 'notes']);

        return $request && Gate::allows('view', $request) ? $request->notes : null;
    }

    private static function items(RegistrationActions $registrations, EquipmentLocation $location, bool $guided): Section
    {
        $services = $registrations->services();
        $services->loadMissing('classificationPrices');
        $pricing = new ProposalPricingFields($services);
        $types = fn (Get $get) => $registrations->compatibleTypes((int) $get('service_id'));

        $serviceSelected = Progressive::after(['service_id', 'source_request_item_id']);

        $main = [
            Hidden::make('id'),
            Hidden::make('source_request_item_id'),
            ...$pricing->metadata(),
            Select::make('service_id')->tap(CatalogFields::searchable(...))->label('Serviço')->options(fn () => $services->pluck('name', 'id'))->required()->live()->columnSpan(2)
                ->belowContent([
                    $registrations->service($guided ? fn (Get $get, $livewire) => $get('asset_id')
                        ? $registrations->assetTypeId($livewire->getRecord()->customer_id, $get('asset_id'))
                        : $get('asset_type_id') : null),
                    Action::make('originItem')->link()->label('Consultar item da solicitação')->openUrlInNewTab()
                        ->visible(fn (Get $get, $livewire) => ! $guided && filled($get('source_request_item_id')) && ($livewire->sourceRequestId ?? $livewire->originRequestId ?? null))
                        ->url(fn (Get $get, $livewire) => CustomerRequestResource::getUrl('view', ['record' => $livewire->sourceRequestId ?? $livewire->originRequestId]).'#item-'.(int) $get('source_request_item_id')),
                ])
                ->afterStateUpdated(function (Set $set, Get $get, $state, $old) use ($services, $pricing, $guided) {
                    $service = $services->get($state);
                    if ($guided && $old && (string) $old !== (string) $state) {
                        $previous = $services->get($old);
                        if ($get('description') === ($previous?->commercial_description ?: $previous?->name)) {
                            $set('description', null);
                        }
                        $set('unit_price', null);
                    }
                    if (! $guided && (blank($get('source_request_item_id')) || (! $get('asset_id') && ! $get('asset_type_id')))) {
                        $set('asset_id', null);
                        $set('asset_type_id', $service?->soleAssetTypeId());
                        $set('kind', $service && ! $service->requires_asset ? 'none' : 'type');
                    }
                    if (ServiceCase::navigation()) {
                        ItemModes::serviceChanged($get, $set, $service, 'proposal');
                    } else {
                        $set('customer_location_id', null);
                        $set('planned_mode', $service?->execution_modes === ServiceExecutionMode::Both ? null : $service?->execution_modes?->value);
                    }
                    if (blank($get('description'))) {
                        $set('description', $service?->commercial_description ?: $service?->name);
                    }
                    $pricing->selectService($service, $set);
                }),
            $pricing->classification(),
            Select::make('planned_mode')->label('Modalidade')->options(function (Get $get) use ($services) {
                $mode = $services->get($get('service_id'))?->execution_modes;

                return ! $mode || $mode === ServiceExecutionMode::Both ? ServiceExecutionMode::SINGLE_OPTIONS : [$mode->value => $mode->getLabel()];
            })->required()->live()->afterStateUpdated(fn (Set $set) => $set('customer_location_id', null)),
        ];
        $equipment = [
            ...($guided ? [] : [ToggleButtons::make('kind')->label('Equipamentos')->options(fn (Get $get) => [
                ...($services->get($get('service_id'))?->requires_asset === false ? ['none' => 'Identificar depois'] : []),
                'type' => 'Por tipo e quantidade', 'asset' => 'Selecionar equipamento',
            ])
                ->icons(CaseItemFields::EQUIPMENT_ICONS)->extraAttributes(['class' => 'send-choice send-equipment-choice'])
                ->default('type')->required()->live()->inline()->columnSpanFull()
                ->visible(fn (Get $get) => filled($get('service_id')))
                ->afterStateUpdated(function (Set $set) {
                    $set('asset_id', null);
                    $set('asset_type_id', null);
                })]),
            Select::make('asset_type_id')->tap(CatalogFields::searchable(...))->label('Tipo de equipamento')->belowContent($registrations->assetType(service: $guided ? null : 'service_id'))->options($guided ? fn () => $registrations->compatibleTypes(null) : $types)
                ->visible(fn (Get $get) => filled($get('service_id')) && $get('kind') === 'type')->columnSpan(2),
            Select::make('asset_id')->tap(CatalogFields::searchable(...))->label('Equipamento do cliente')->live()->options(fn (Get $get, $livewire) => $registrations->assets($guided ? $livewire->getRecord()->customer_id : $get('../../customer_id'), $guided ? null : (int) $get('service_id')))
                ->visible(fn (Get $get) => filled($get('service_id')) && $get('kind') === 'asset')->required()->columnSpan(2)
                ->belowContent($registrations->asset('../../customer_id', $guided ? null : 'service_id'))
                ->afterStateUpdated(fn (Set $set) => $set('quantity', '1')),
            $location->field(),
            ItemModes::location($registrations)
                ->visible(fn (Get $get) => filled($get('service_id')) && $get('planned_mode') === 'field'),
        ];
        $description = TextInput::make('description')->tap($serviceSelected)->label('Descrição comercial')->required()->maxLength(10000)->columnSpanFull();
        $prices = [
            TextInput::make('quantity')->label('Quantidade')->default('1')->required()->inputMode('decimal')->live(onBlur: true)
                ->disabled(fn (Get $get) => $get('kind') === 'asset')->dehydrated()->dehydrateStateUsing(fn ($state) => str_replace(',', '.', (string) $state)),
            TextInput::make('unit_price')->label('Preço unitário')->prefix('R$')->required()->inputMode('decimal')->live(onBlur: true)
                ->formatStateUsing(fn ($state, $livewire) => ! empty($livewire->caseItemsOnly) && filled($state) ? str_replace('.', ',', (string) $state) : $state)
                ->helperText($pricing->hint(...))->afterStateUpdated($pricing->edited(...))
                ->dehydrateStateUsing(fn ($state) => str_replace(',', '.', (string) $state)),
            $pricing->resolution(),
            TextInput::make('discount')->label('Desconto do item')->prefix('R$')->default('0.00')->inputMode('decimal')->live(onBlur: true)
                ->dehydrateStateUsing(fn ($state) => str_replace(',', '.', (string) ($state ?? '0'))),
            Placeholder::make('line_amount')->label('Total do item')->content(function (Get $get): string {
                $line = ProposalTotals::previewLine(['quantity' => $get('quantity'), 'unit_price' => $get('unit_price'), 'discount' => $get('discount')]);

                return $line ? ProposalTotals::format($line['line_total']) : '—';
            }),
        ];
        $notes = [
            Textarea::make('technical_instructions')->label('Instruções técnicas')->rows(3)->maxLength(10000)->columnSpanFull()
                ->helperText('Visíveis no PDF do cliente e na execução da OS. Não inclua valores ou condições comerciais.'),
            Textarea::make('notes')->label('Observações comerciais')->rows(2)->maxLength(10000)->columnSpanFull()
                ->helperText('Visíveis no PDF do cliente. Não serão enviadas à OS.'),
        ];
        if (ServiceCase::navigation()) {
            array_pop($main); // The legacy repeater edits planned_mode directly.

            return CaseItemsSection::make()->compact()->columnSpanFull()->schema([
                EditableItems::make('items')->label(CaseItemsSection::TITLE)->minItems(1)->maxItems(100)->columns(2)
                    ->itemTable('proposal', $services, [
                        ...$main, ...ItemModes::fields($services, 'proposal'), ...$equipment, $description,
                        ...$prices, ...$notes,
                    ], ['quantity' => 'Qtd.', 'unit_price' => 'Preço unitário', 'line_amount' => 'Total'], $guided ? $registrations : null),
            ]);
        }

        return Section::make('Itens e serviços')->icon('heroicon-o-queue-list')->compact()->columnSpanFull()->schema([
            Repeater::make('items')->hiddenLabel()->defaultItems(1)->minItems(1)->maxItems(100)->reorderable(false)->addActionLabel('Adicionar item')
                ->collapsible()
                ->itemLabel($registrations->serviceItemLabel(...))
                ->schema([
                    ...$main, ...$equipment, $description,
                    Grid::make(4)->tap($serviceSelected)->columnSpanFull()->schema($prices),
                    ...$notes,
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

    public static function workStatuses(): array
    {
        $statuses = [];
        if (self::canCreate()) {
            $statuses['draft'] = 'Em elaboração';
        }
        if (Gate::allows(PermissionKey::ProposalsRecordDecision->value)) {
            $statuses['awaiting_approval'] = 'Aguardando aceite';
        }

        return $statuses;
    }

    public static function filterStatus(Builder $query, string $status): Builder
    {
        if ($status === 'cancelled') {
            return $query->whereNotNull('cancelled_at');
        }

        if ($status === 'action_required' && ! self::canCreate()) {
            return $query->whereRaw('1 = 0');
        }

        $statuses = match ($status) {
            'action_required' => ['draft', 'rejected', 'awaiting_approval'],
            'pending' => array_keys(self::workStatuses()),
            'expired' => ['awaiting_approval'],
            default => [$status],
        };

        return $query->whereNull('cancelled_at')->whereHas('latestRevision', function (Builder $revision) use ($statuses, $status) {
            $revision->whereIn('status', $statuses);
            if (in_array('awaiting_approval', $statuses, true)) {
                $today = now(app(TenantContext::class)->tenant()->timezone)->toDateString();
                $revision->where(fn (Builder $validity) => $validity->where('status', '<>', 'awaiting_approval')
                    ->orWhere('valid_until', in_array($status, ['action_required', 'expired'], true) ? '<' : '>=', $today));
            }
        });
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'number', 'latestRevision' => fn ($revision) => $revision
            ->withExists(['items as unpriced_items_exists' => fn ($items) => $items->whereNull('unit_price')])])->withExists('draftRevision'))
            ->columns([
                TextColumn::make('number.display_number')->label('Número')->placeholder(fn (Proposal $record) => $record->isCancelled() ? '—' : 'Rascunho')->weight('semibold')->searchable()->visibleFrom('md'),
                TextColumn::make('customer.legal_name')->label('Cliente')->weight('semibold')->searchable()->wrap()
                    ->description(fn (Proposal $record) => view('filament.proposals.mobile-description', [
                        'cancelled' => $record->isCancelled(), 'revision' => $record->latestRevision, 'current' => $record->current_revision_id, 'number' => $record->number?->display_number, 'total' => $record->latestRevision->hasPendingPrices() ? 'A definir' : ProposalTotals::format($record->latestRevision->grand_total),
                    ])),
                TextColumn::make('latestRevision.model_type')->label('Modelo da proposta')->badge()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('latestRevision.issue_date')->label('Data')->date('d/m/Y')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('latestRevision.valid_until')->label('Validade')->date('d/m/Y')->placeholder('—')->visibleFrom('md'),
                TextColumn::make('latestRevision.grand_total')->label('Valor')->formatStateUsing(fn (Proposal $record, $state) => $record->latestRevision->hasPendingPrices() ? 'A definir' : ProposalTotals::format($state))->weight('semibold')->alignEnd()->visibleFrom('md'),
                TextColumn::make('latestRevision.status')->label('Situação')->badge()
                    ->formatStateUsing(fn (Proposal $record) => $record->statusLabel())->color(fn (Proposal $record) => $record->statusColor()),
            ])->filters([
                SelectFilter::make('customer_id')->label('Cliente')->searchable()->options(fn () => Customer::query()->orderBy('legal_name')->pluck('legal_name', 'id')),
                SelectFilter::make('status')->label('Situação')->options(fn () => [
                    ...self::canCreate() ? ['action_required' => 'Pendentes de ação'] : [],
                    ...count(self::workStatuses()) > 1 ? ['pending' => 'Em elaboração ou aguardando aceite'] : [],
                    'draft' => 'Rascunho', 'awaiting_approval' => 'Aguardando aprovação', 'approved' => 'Aprovada', 'rejected' => 'Recusada', 'expired' => 'Vencida', 'cancelled' => 'Cancelada',
                ])
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $value) => self::filterStatus($q, $value))),
                SelectFilter::make('model_type')->label('Modelo da proposta')->options(ProposalModelType::class)->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $value) => $q->whereHas('latestRevision', fn ($revision) => $revision->where('model_type', $value)))),
            ])->searchPlaceholder('Número ou cliente')->defaultSort('id', 'desc')->paginated([10, 25, 50])->enforcePaginationPageOptions()->loadingSkeleton()
            ->recordUrl(fn (Proposal $record) => self::getUrl('view', ['record' => $record]))
            ->recordActions([ActionGroup::make([ViewAction::make()->label('Abrir proposta'), DraftEditor::action()])])
            ->emptyStateHeading('Nenhuma proposta encontrada')->emptyStateDescription('Gere uma proposta a partir de uma solicitação ou ajuste os filtros.');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListProposals::route('/'), 'create' => Pages\CreateProposal::route('/create'), 'view' => Pages\ViewProposal::route('/{record}'), 'case-edit' => Pages\EditCaseProposal::route('/{record}/atendimento'), 'edit' => Pages\EditProposal::route('/{record}/edit')];
    }
}
